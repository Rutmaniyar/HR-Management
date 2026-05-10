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
        $this->render('documents/index', compact('documents', 'employees', 'documentTypes', 'employeeId', 'all', 'visibilityOptions') + ['title' => 'Documents']);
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
            http_response_code(403);
            exit('Forbidden');
        }

        try {
            DocumentService::store(Request::file('document') ?? [], $employeeId, (int) Request::input('document_type_id'), [
                'issue_date' => Request::input('issue_date'),
                'expiry_date' => Request::input('expiry_date'),
                'visibility' => Request::input('visibility', 'hr_admin'),
                'uploaded_by' => $user['id'],
            ]);
            flash('success', 'Document uploaded.');
        } catch (\Throwable) {
            flash('error', 'Document could not be uploaded. Check file type, file size, and required fields.');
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
            http_response_code(404);
            exit('Document not found.');
        }
        if (!DocumentPolicy::canView($document)) {
            http_response_code(403);
            exit('Forbidden');
        }

        $path = realpath(base_path($document['file_path']));
        $allowedRoot = realpath(base_path('storage/uploads'));
        if (!$path || !$allowedRoot || !str_starts_with($path, $allowedRoot . DIRECTORY_SEPARATOR) || !is_file($path)) {
            http_response_code(404);
            exit('File missing.');
        }
        ActivityLogger::log((int) $document['employee_id'], 'document_downloaded', 'document_id', null, $document['id']);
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
             WHERE d.id = ?',
            [$id]
        );
        if ($document) {
            if (!DocumentPolicy::canView($document)) {
                http_response_code(403);
                exit('Forbidden');
            }
            Database::query('UPDATE employee_documents SET deleted_at = NOW(), updated_at = NOW() WHERE id = ?', [$id]);
            ActivityLogger::log((int) $document['employee_id'], 'document_deleted', 'document_id', $id, null, Request::input('reason'));
        }
        flash('success', 'Document deleted.');
        redirect('documents');
    }
}
