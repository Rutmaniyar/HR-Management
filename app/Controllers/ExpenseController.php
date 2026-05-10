<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Security;
use App\Services\ActivityLogger;
use App\Support\ReferenceData;

final class ExpenseController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('request_expenses');
        $user = Auth::user();
        $all = Auth::can('manage_expenses');
        $canApprove = Auth::can('approve_expenses');
        $where = 'ec.deleted_at IS NULL';
        $params = [];
        if ($all) {
            // HR/admin view.
        } elseif ($canApprove) {
            $where .= ' AND (ec.employee_id = ? OR e.manager_id = ?)';
            $params[] = $user['employee_id'] ?: 0;
            $params[] = $user['employee_id'] ?: 0;
        } else {
            $where .= ' AND ec.employee_id = ?';
            $params[] = $user['employee_id'] ?: 0;
        }
        $claims = Database::fetchAll(
            "SELECT ec.*, e.legal_name
             FROM expense_claims ec
             INNER JOIN employees e ON e.id = ec.employee_id
             WHERE {$where}
             ORDER BY ec.created_at DESC",
            $params
        );
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $currencies = ReferenceData::currencies();
        $this->render('expenses/index', compact('claims', 'employees', 'all', 'currencies') + ['title' => 'Expenses']);
    }

    public function store(): void
    {
        $this->requirePermission('request_expenses');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = Auth::can('manage_expenses') && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) $user['employee_id'];
        $amount = (float) Request::input('amount', 0);
        $claimNumber = 'EXP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $receiptPath = null;

        try {
            $receiptPath = $this->storeReceipt(Request::file('receipt'));
            $currency = ReferenceData::optionValue(strtoupper((string) Request::input('currency', 'GBP')), ReferenceData::currencies(), 'GBP');
            Database::transaction(function () use ($employeeId, $claimNumber, $amount, $receiptPath, $currency): void {
                $claimId = Database::insert(
                    'INSERT INTO expense_claims (employee_id, claim_number, title, claim_date, currency, total_amount, status, submitted_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, "submitted", NOW(), NOW(), NOW())',
                    [$employeeId, $claimNumber, Request::input('title'), Request::input('claim_date'), $currency, $amount]
                );
                Database::query(
                    'INSERT INTO expense_claim_items (expense_claim_id, category, description, expense_date, amount, receipt_path, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [$claimId, Request::input('category'), Request::input('description'), Request::input('claim_date'), $amount, $receiptPath]
                );
                ActivityLogger::log($employeeId, 'expense_submitted', 'claim_number', null, $claimNumber);
            });
        } catch (\Throwable) {
            if ($receiptPath && is_file(base_path($receiptPath))) {
                @unlink(base_path($receiptPath));
            }
            flash('error', 'Expense claim could not be submitted. Check the form and receipt file.');
            redirect('expenses');
        }

        flash('success', 'Expense claim submitted.');
        redirect('expenses');
    }

    public function approve(): void
    {
        $this->requirePermission('approve_expenses');
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('id');
        $status = Request::input('decision') === 'reject' ? 'rejected' : 'hr_approved';
        $claim = Database::fetch(
            'SELECT ec.*, e.manager_id FROM expense_claims ec INNER JOIN employees e ON e.id = ec.employee_id WHERE ec.id = ?',
            [$id]
        );
        if ($claim) {
            if (!Auth::can('manage_expenses') && (int) ($claim['manager_id'] ?? 0) !== (int) ($user['employee_id'] ?? 0)) {
                http_response_code(403);
                exit('Forbidden');
            }
            Database::query(
                'UPDATE expense_claims SET status = ?, approved_by = ?, approved_at = NOW(), reimbursement_status = ?, notes = ?, updated_at = NOW() WHERE id = ?',
                [$status, $user['id'], $status === 'hr_approved' ? 'ready' : 'not_ready', Request::input('note'), $id]
            );
            ActivityLogger::log((int) $claim['employee_id'], 'expense_' . $status, 'claim_number', $claim['claim_number'], $status, Request::input('note'));
        }
        flash('success', 'Expense claim updated.');
        redirect('expenses');
    }

    private function storeReceipt(?array $file): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Receipt upload failed.');
        }
        $maxBytes = (int) Config::get('upload_max_mb', 10) * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            throw new \RuntimeException('Receipt is too large.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, Config::get('allowed_upload_mimes', []), true)) {
            throw new \RuntimeException('Receipt file type is not allowed.');
        }
        $dir = base_path('storage/uploads/expenses/' . date('Y/m'));
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $extension = Security::extensionForMime($mime);
        if ($extension === null) {
            throw new \RuntimeException('Receipt file type is not allowed.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new \RuntimeException('Could not store uploaded receipt.');
        }

        return 'storage/uploads/expenses/' . date('Y/m') . '/' . $name;
    }
}
