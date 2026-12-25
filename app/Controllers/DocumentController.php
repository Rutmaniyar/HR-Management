<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Security;
use App\Policies\DocumentPolicy;
use App\Services\ActivityLogger;
use App\Services\DocumentService;
use App\Services\PrivateStorage;

final class DocumentController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_documents');
        $user = Auth::user();
        $all = Auth::can('manage_documents') || Auth::can('manage_employees');
        $canViewManagedDocuments = Auth::can('view_employees');
        $employeeId = ($all || $canViewManagedDocuments) ? (Request::input('employee_id') ?: null) : $user['employee_id'];
        $where = 'd.deleted_at IS NULL';
        $params = [];
        if ($employeeId) {
            $where .= ' AND d.employee_id = ?';
            $params[] = $employeeId;
        } elseif (!$all && !$canViewManagedDocuments) {
            $where .= ' AND 1 = 0';
        }
        [$visibilitySql, $visibilityParams] = DocumentPolicy::visibilityFilterSql('d', 'e');
        $where .= ' AND ' . $visibilitySql;
        $params = array_merge($params, $visibilityParams);

        $documents = Database::fetchAll(
            "SELECT d.*, e.legal_name, e.employee_number, dt.name AS document_type
             FROM employee_documents d
             INNER JOIN employees e ON e.id = d.employee_id
             INNER JOIN document_types dt ON dt.id = d.document_type_id
             WHERE {$where}
             ORDER BY COALESCE(d.expiry_date, d.uploaded_at) ASC",
            $params
        );
        if ($all) {
            $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        } elseif ($canViewManagedDocuments) {
            $employees = Database::fetchAll(
                'SELECT id, legal_name FROM employees WHERE deleted_at IS NULL AND (id = ? OR manager_id = ?) ORDER BY legal_name',
                [$user['employee_id'] ?: 0, $user['employee_id'] ?: 0]
            );
        } else {
            $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE id = ? AND deleted_at IS NULL', [$user['employee_id']]);
        }
        $documentTypes = Database::fetchAll('SELECT * FROM document_types WHERE status = "active" ORDER BY name');
        $visibilityOptions = DocumentPolicy::allowedUploadVisibilities();
        $companyDocuments = Database::fetchAll(
            'SELECT cd.*, u.name AS uploaded_by_name, COUNT(da.employee_id) AS acknowledgement_count,
                    MAX(CASE WHEN da.employee_id = ? THEN 1 ELSE 0 END) AS acknowledged_by_me
             FROM company_documents cd LEFT JOIN users u ON u.id = cd.uploaded_by
             LEFT JOIN document_acknowledgements da ON da.company_document_id = cd.id
             WHERE cd.deleted_at IS NULL AND (cd.status = "published" OR ? = 1)
             GROUP BY cd.id ORDER BY cd.published_at DESC',
            [(int) ($user['employee_id'] ?? 0), Auth::can('manage_documents') ? 1 : 0]
        );
        $this->render('documents/index', compact('documents', 'companyDocuments', 'employees', 'documentTypes', 'employeeId', 'all', 'visibilityOptions') + ['title' => 'Documents']);
    }

    public function store(): void
    {
        $this->requirePermission('upload_documents');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = (int) Request::input('employee_id');
        $managedEmployee = Database::fetch(
            'SELECT id FROM employees WHERE id = ? AND manager_id = ? AND deleted_at IS NULL',
            [$employeeId, $user['employee_id'] ?: 0]
        );
        if (!Auth::can('manage_documents')
            && !Auth::can('manage_employees')
            && (int) $user['employee_id'] !== $employeeId
            && !$managedEmployee
        ) {
            $this->abort(403, 'You can only upload documents for yourself or employees you manage.');
        }

        try {
            DocumentService::store(Request::file('document') ?? [], $employeeId, (int) Request::input('document_type_id'), [
                'issue_date' => Request::input('issue_date'),
                'expiry_date' => Request::input('expiry_date'),
                'visibility' => Request::input('visibility', 'hr_admin'),
                'uploaded_by' => $user['id'],
            ]);
            flash('success', 'Document uploaded and access settings applied.');
        } catch (\RuntimeException $exception) {
            flash('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            app_log('Document upload failed: ' . $exception->getMessage());
            flash('error', 'Document could not be uploaded. Check the form and try again.');
        }
        redirect('documents?employee_id=' . $employeeId);
    }

    public function download(): void
    {
        $this->requirePermission('view_documents');
        $id = (int) Request::input('id');
        $document = Database::fetch(
            'SELECT d.*, dt.is_sensitive, e.manager_id
             FROM employee_documents d
             INNER JOIN document_types dt ON dt.id = d.document_type_id
             INNER JOIN employees e ON e.id = d.employee_id
             WHERE d.id = ? AND d.deleted_at IS NULL',
            [$id]
        );
        if (!$document) {
            $this->abort(404, 'That document could not be found.');
        }
        if (!DocumentPolicy::canView($document)) {
            $this->abort(403, 'You do not have access to this document.');
        }

        $path = PrivateStorage::file($document['file_path'], 'documents');
        if (!$path) {
            $this->abort(404, 'The document record exists, but its file is no longer available.');
        }
        ActivityLogger::log((int) $document['employee_id'], 'document_downloaded', 'document_id', null, $document['id']);
        header('Cache-Control: no-store, private');
        header('Content-Type: ' . $document['mime_type']);
        header('Content-Length: ' . filesize($path));
        $downloadName = Security::safeFilename($document['original_file_name'], 'document');
        header('Content-Disposition: attachment; filename="' . addcslashes($downloadName, '"\\') . '"');
        readfile($path);
        exit;
    }

    public function delete(): void
    {
        $this->requirePermission('manage_documents');
        Csrf::requireValid();
        $id = (int) Request::input('id');
        $document = Database::fetch(
            'SELECT d.*, e.manager_id
             FROM employee_documents d
             INNER JOIN employees e ON e.id = d.employee_id
             WHERE d.id = ? AND d.deleted_at IS NULL',
            [$id]
        );
        if (!$document) {
            flash('error', 'Document not found or already deleted.');
            redirect('documents');
        }
        if (!DocumentPolicy::canView($document)) {
            $this->abort(403, 'You do not have access to delete this document.');
        }
        Database::transaction(static function () use ($id, $document): void {
            $changed = Database::query('UPDATE employee_documents SET deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($changed->rowCount()) {
                ActivityLogger::log((int) $document['employee_id'], 'document_deleted', 'document_id', $id, null, Request::input('reason'));
            }
        });
        flash('success', 'Document deleted and removed from the employee record.');
        redirect('documents');
    }

    public function storeCompany(): void
    {
        $this->requirePermission('manage_documents');
        Csrf::requireValid();
        try {
            DocumentService::storeCompany(Request::file('document') ?? [], [
                'title' => Request::input('title'),
                'category' => Request::input('category'),
                'version' => Request::input('version'),
                'replaces_id' => (int) Request::input('replaces_id'),
                'requires_acknowledgement' => Request::input('requires_acknowledgement'),
                'uploaded_by' => Auth::user()['id'],
            ]);
            flash('success', 'Company document published.');
        } catch (\RuntimeException $exception) {
            flash('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            app_log('Company document upload failed: ' . $exception->getMessage());
            flash('error', 'Company document could not be published.');
        }
        redirect('documents');
    }

    public function downloadCompany(): void
    {
        $this->requirePermission('view_documents');
        $id = (int) Request::input('id');
        $document = Database::fetch('SELECT * FROM company_documents WHERE id = ? AND deleted_at IS NULL AND (status = "published" OR ? = 1)', [$id, Auth::can('manage_documents') ? 1 : 0]);
        if (!$document) {
            $this->abort(404, 'Company document not found.');
        }
        $path = PrivateStorage::file($document['file_path'], 'company-documents');
        if (!$path || ($document['content_sha256'] && !hash_equals($document['content_sha256'], (string) hash_file('sha256', $path)))) {
            $this->abort(404, 'The company document file is no longer available.');
        }
        ActivityLogger::log((int) (Auth::user()['employee_id'] ?? 0) ?: null, 'company_document_downloaded', 'document_id', null, $id);
        header('Cache-Control: no-store, private');
        header('Content-Type: ' . $document['mime_type']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . addcslashes(Security::safeFilename($document['original_file_name'], 'company-document'), '"\\') . '"');
        readfile($path);
        exit;
    }

    public function acknowledgeCompany(): void
    {
        $this->requirePermission('view_documents');
        Csrf::requireValid();
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $id = (int) Request::input('id');
        $signature = trim((string) Request::input('signature_name'));
        if (!$employeeId || $signature === '' || mb_strlen($signature) > 190) {
            flash('error', 'Enter your name to acknowledge an available company document.');
            redirect('documents');
        }
        $accepted = Database::transaction(static function () use ($employeeId, $id, $signature): bool {
            $document = Database::fetch('SELECT file_path, content_sha256 FROM company_documents WHERE id = ? AND status = "published" AND requires_acknowledgement = 1 AND deleted_at IS NULL FOR UPDATE', [$id]);
            $path = $document ? PrivateStorage::file($document['file_path'], 'company-documents') : null;
            if (!$path || ($document['content_sha256'] && !hash_equals($document['content_sha256'], (string) hash_file('sha256', $path)))) {
                return false;
            }
            if (!Database::fetch('SELECT employee_id FROM document_acknowledgements WHERE company_document_id = ? AND employee_id = ?', [$id, $employeeId])) {
                Database::query(
                    'INSERT INTO document_acknowledgements (company_document_id, employee_id, signature_name, ip_address, acknowledged_at)
                     VALUES (?, ?, ?, ?, NOW())',
                    [$id, $employeeId, $signature, Request::ip()]
                );
                ActivityLogger::log($employeeId, 'company_document_acknowledged', 'document_id', null, $id);
            }
            return true;
        });
        flash($accepted ? 'success' : 'error', $accepted ? 'Document acknowledged and signature recorded.' : 'That version is no longer available for acknowledgement. Check the latest document.');
        redirect('documents');
    }
}
