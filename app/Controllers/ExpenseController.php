<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Security;
use App\Core\Validator;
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
            "SELECT ec.*, e.legal_name, e.manager_id, mgr.legal_name AS manager_name, reviewer.name AS reviewer,
                    m.distance, m.distance_unit, m.rate
             FROM expense_claims ec
             INNER JOIN employees e ON e.id = ec.employee_id
             LEFT JOIN employees mgr ON mgr.id = e.manager_id
             LEFT JOIN users reviewer ON reviewer.id = ec.approved_by
             LEFT JOIN expense_mileage m ON m.expense_claim_id = ec.id
             WHERE {$where}
             ORDER BY ec.created_at DESC",
            $params
        );
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $currencies = ReferenceData::currencies();
        $policies = Database::fetchAll('SELECT * FROM expense_policies WHERE status = "active" ORDER BY name');
        $summaryWhere = $all ? 'deleted_at IS NULL' : 'deleted_at IS NULL AND employee_id = ?';
        $summaryParams = $all ? [] : [(int) ($user['employee_id'] ?? 0)];
        $summary = Database::fetch(
            'SELECT COUNT(*) AS claims,
                    COALESCE(SUM(status IN ("submitted","manager_approved")),0) AS awaiting_approval,
                    COALESCE(SUM(reimbursement_status = "ready"),0) AS ready
             FROM expense_claims WHERE ' . $summaryWhere,
            $summaryParams
        ) ?? [];
        $currencyTotals = Database::fetchAll('SELECT currency, SUM(total_amount) AS total FROM expense_claims WHERE ' . $summaryWhere . ' GROUP BY currency ORDER BY currency', $summaryParams);
        $this->render('expenses/index', compact('claims', 'employees', 'all', 'currencies', 'policies', 'summary', 'currencyTotals') + ['title' => 'Expenses']);
    }

    public function store(): void
    {
        $this->requirePermission('request_expenses');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = Auth::can('manage_expenses') && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) $user['employee_id'];
        $title = is_scalar(Request::input('title')) ? trim((string) Request::input('title')) : '';
        $claimDate = is_scalar(Request::input('claim_date')) ? trim((string) Request::input('claim_date')) : '';
        $category = is_scalar(Request::input('category')) ? trim((string) Request::input('category')) : '';
        $description = is_scalar(Request::input('description')) ? trim((string) Request::input('description')) : '';
        $amountInput = is_scalar(Request::input('amount')) ? trim((string) Request::input('amount')) : '';
        $amount = filter_var($amountInput, FILTER_VALIDATE_FLOAT);
        $distanceInput = is_scalar(Request::input('mileage_distance')) ? trim((string) Request::input('mileage_distance')) : '';
        $distance = $distanceInput !== '' ? filter_var($distanceInput, FILTER_VALIDATE_FLOAT) : null;
        $distanceUnit = in_array(Request::input('distance_unit'), ['mile', 'kilometre'], true) ? (string) Request::input('distance_unit') : 'mile';
        $startLocation = trim((string) Request::input('start_location'));
        $destination = trim((string) Request::input('destination'));
        $mileagePolicy = $distance !== null ? Database::fetch(
            'SELECT * FROM expense_policies WHERE status = "active" AND mileage_rate IS NOT NULL AND (category IS NULL OR category = "Mileage") ORDER BY category IS NULL, id LIMIT 1'
        ) : null;
        $mileageRate = $mileagePolicy ? (float) $mileagePolicy['mileage_rate'] : null;
        if ($distance !== null && $distance !== false && $distance > 0 && $mileageRate !== null) {
            $amount = round((float) $distance * $mileageRate, 2);
            $amountInput = number_format($amount, 2, '.', '');
            $category = 'Mileage';
        }
        $employee = Database::fetch('SELECT id, manager_id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]);
        $errors = [];
        if (!$employee) {
            $errors[] = 'Select a valid employee.';
        } elseif (!$employee['manager_id']) {
            $errors[] = 'Assign a manager to this employee before submitting expenses.';
        }
        if ($title === '' || mb_strlen($title) > 190) {
            $errors[] = 'Title is required and must be 190 characters or fewer.';
        }
        if (!Validator::date($claimDate)) {
            $errors[] = 'Enter a valid claim date.';
        }
        if ($category === '' || mb_strlen($category) > 120) {
            $errors[] = 'Category is required and must be 120 characters or fewer.';
        }
        if ($amount === false || !is_finite((float) $amount) || (float) $amount <= 0 || (float) $amount > 9999999999.99) {
            $errors[] = 'Amount must be greater than zero.';
        }
        if ($distance !== null && ($distance === false || $distance <= 0 || $distance > 100000 || $mileageRate === null || $startLocation === '' || $destination === '' || mb_strlen($startLocation) > 190 || mb_strlen($destination) > 190)) {
            $errors[] = 'Mileage claims need a positive distance, start, destination, and an active mileage policy.';
        }
        if (mb_strlen($description) > 255) {
            $errors[] = 'Description must be 255 characters or fewer.';
        }
        $old = [
                'employee_id' => $employeeId,
                'title' => $title,
                'claim_date' => $claimDate,
                'currency' => is_scalar(Request::input('currency')) ? (string) Request::input('currency') : 'GBP',
                'category' => $category,
                'amount' => $amountInput,
                'description' => $description,
                'mileage_distance' => $distanceInput,
                'distance_unit' => $distanceUnit,
                'start_location' => $startLocation,
                'destination' => $destination,
            ];
        if ($errors) {
            $_SESSION['_expense_old'] = $old;
            flash('error', implode(' ', $errors));
            redirect('expenses');
        }
        $amount = (float) $amount;
        $claimNumber = 'EXP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $receiptPath = null;

        try {
            $_SESSION['_expense_old'] = $old;
            $receiptPath = $this->storeReceipt(Request::file('receipt'));
            $currency = ReferenceData::optionValue(strtoupper((string) Request::input('currency', 'GBP')), ReferenceData::currencies(), 'GBP');
            Database::transaction(function () use ($employeeId, $claimNumber, $title, $claimDate, $currency, $amount, $category, $description, $receiptPath, $distance, $distanceUnit, $mileageRate, $startLocation, $destination): void {
                // Serialise claim creation and the monthly limit check for each employee.
                Database::query('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$employeeId]);
                if (Database::fetch(
                    'SELECT ec.id FROM expense_claims ec JOIN expense_claim_items i ON i.expense_claim_id = ec.id
                     WHERE ec.employee_id = ? AND ec.claim_date = ? AND ec.currency = ? AND ec.total_amount = ?
                       AND ec.title = ? AND i.category = ? AND COALESCE(i.description,"") = ?
                       AND ec.deleted_at IS NULL AND ec.status NOT IN ("draft","rejected") LIMIT 1',
                    [$employeeId, $claimDate, $currency, $amount, $title, $category, $description]
                )) {
                    throw new \DomainException('A matching claim already exists. Check your claims or describe how this expense differs.');
                }
                $policy = Database::fetch('SELECT * FROM expense_policies WHERE status = "active" AND (category IS NULL OR category = ?) ORDER BY category IS NULL, id LIMIT 1', [$category]);
                if ($policy && $policy['per_claim_limit'] !== null && $amount > (float) $policy['per_claim_limit']) {
                    throw new \DomainException('This claim exceeds the per-claim spending limit of ' . $currency . ' ' . number_format((float) $policy['per_claim_limit'], 2) . '.');
                }
                if ($policy && $policy['monthly_limit'] !== null) {
                    $spent = Database::fetch('SELECT COALESCE(SUM(total_amount),0) total FROM expense_claims WHERE employee_id = ? AND currency = ? AND status NOT IN ("draft","rejected") AND deleted_at IS NULL AND claim_date >= DATE_FORMAT(?, "%Y-%m-01") AND claim_date < DATE_ADD(DATE_FORMAT(?, "%Y-%m-01"), INTERVAL 1 MONTH)', [$employeeId, $currency, $claimDate, $claimDate]);
                    if ((float) ($spent['total'] ?? 0) + $amount > (float) $policy['monthly_limit']) {
                        throw new \DomainException('This claim would exceed the monthly spending limit of ' . $currency . ' ' . number_format((float) $policy['monthly_limit'], 2) . '.');
                    }
                }
                if ($receiptPath !== null && !Auth::can('manage_expenses')) {
                    $used = Database::fetch(
                        'SELECT COUNT(*) AS total FROM expense_claim_items eci
                         INNER JOIN expense_claims ec ON ec.id = eci.expense_claim_id
                         WHERE ec.employee_id = ? AND eci.receipt_path IS NOT NULL',
                        [$employeeId]
                    );
                    if ((int) ($used['total'] ?? 0) >= max(1, (int) Config::get('upload_records_per_employee', 100))) {
                        throw new \DomainException('This employee has reached the retained receipt upload limit. Contact HR.');
                    }
                }
                $claimId = Database::insert(
                    'INSERT INTO expense_claims (employee_id, claim_number, title, claim_date, currency, total_amount, status, submitted_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())',
                    [$employeeId, $claimNumber, $title, $claimDate, $currency, $amount, 'submitted']
                );
                Database::query(
                    'INSERT INTO expense_claim_items (expense_claim_id, category, description, expense_date, amount, receipt_path, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [$claimId, $category, $description ?: null, $claimDate, $amount, $receiptPath]
                );
                if ($distance !== null) {
                    Database::query(
                        'INSERT INTO expense_mileage (expense_claim_id, distance, distance_unit, rate, start_location, destination) VALUES (?, ?, ?, ?, ?, ?)',
                        [$claimId, $distance, $distanceUnit, $mileageRate, $startLocation, $destination]
                    );
                }
                ActivityLogger::log($employeeId, 'expense_submitted', 'claim_number', null, $claimNumber);
            });
        } catch (\DomainException $exception) {
            if ($receiptPath && is_file(base_path($receiptPath))) {
                @unlink(base_path($receiptPath));
            }
            flash('error', $exception->getMessage());
            redirect('expenses');
        } catch (\Throwable $exception) {
            if ($receiptPath && is_file(base_path($receiptPath))) {
                @unlink(base_path($receiptPath));
            }
            app_log('Expense submission failed: ' . $exception->getMessage());
            flash('error', 'Expense claim could not be submitted. Check the form and receipt file.');
            redirect('expenses');
        }

        unset($_SESSION['_expense_old']);
        flash('success', 'Expense claim submitted.');
        redirect('expenses');
    }

    public function createPolicy(): void
    {
        $this->requirePermission('manage_expenses');
        Csrf::requireValid();
        $name = trim((string) Request::input('name'));
        $category = trim((string) Request::input('category'));
        $perClaim = $this->optionalMoney('per_claim_limit');
        $monthly = $this->optionalMoney('monthly_limit');
        $mileage = $this->optionalMoney('mileage_rate', 1000);
        if ($name === '' || mb_strlen($name) > 190 || mb_strlen($category) > 120 || $perClaim === false || $monthly === false || $mileage === false) {
            flash('error', 'Enter a valid policy name and non-negative limits or mileage rate.');
            redirect('expenses');
        }
        Database::query(
            'INSERT INTO expense_policies (name, category, per_claim_limit, monthly_limit, mileage_rate, requires_manager_approval, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [$name, $category ?: null, $perClaim, $monthly, $mileage, 1, Auth::user()['id']]
        );
        ActivityLogger::log(null, 'expense_policy_created', 'name', null, $name);
        flash('success', 'Expense policy created.');
        redirect('expenses');
    }

    public function approve(): void
    {
        $this->requirePermission('approve_expenses');
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('id');
        $decisionInput = Request::input('decision');
        $requestedDecision = is_scalar($decisionInput) ? (string) $decisionInput : '';
        if (!in_array($requestedDecision, ['approve', 'reject'], true)) {
            flash('error', 'Choose approve or reject.');
            redirect('expenses');
        }
        $note = is_scalar(Request::input('note')) ? trim((string) Request::input('note')) : '';
        if ($requestedDecision === 'reject' && $note === '') {
            flash('error', 'Explain what the employee needs to correct before resubmitting.');
            redirect('expenses');
        }
        if (mb_strlen($note) > 2000) {
            flash('error', 'Decision note must be 2,000 characters or fewer.');
            redirect('expenses');
        }
        $resultStatus = null;
        try {
            Database::transaction(function () use ($id, $requestedDecision, $user, $note, &$resultStatus): void {
                $claim = Database::fetch(
                    'SELECT ec.*, e.manager_id FROM expense_claims ec INNER JOIN employees e ON e.id = ec.employee_id WHERE ec.id = ? AND ec.deleted_at IS NULL FOR UPDATE',
                    [$id]
                );
                if (!$claim || !in_array($claim['status'], ['submitted', 'manager_approved'], true)) {
                    throw new \DomainException('already_decided');
                }
                $managerStage = $claim['status'] === 'submitted';
                $managerId = (int) ($user['employee_id'] ?? 0);
                if (($managerStage && !Auth::hasRole('company_admin') && ($managerId <= 0 || (int) ($claim['manager_id'] ?? 0) !== $managerId))
                    || (!$managerStage && !Auth::can('manage_expenses'))) {
                    throw new \DomainException('forbidden');
                }
                $resultStatus = $requestedDecision === 'reject' ? 'rejected' : ($managerStage ? 'manager_approved' : 'hr_approved');
                Database::query(
                    'UPDATE expense_claims SET status = ?, approved_by = ?, approved_at = NOW(), reimbursement_status = ?, notes = ?, updated_at = NOW() WHERE id = ?',
                    [$resultStatus, $user['id'], $resultStatus === 'hr_approved' ? 'ready' : 'not_ready', $note ?: null, $id]
                );
                ActivityLogger::log((int) $claim['employee_id'], 'expense_' . $resultStatus, 'claim_number', $claim['claim_number'], $resultStatus, $note ?: null);
            });
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'forbidden') {
                $this->abort(403, 'Only the assigned manager can review a submitted claim; HR handles the final decision.');
            }
            if ($exception->getMessage() === 'already_decided') {
                flash('warning', 'This expense claim has already been decided.');
                redirect('expenses');
            }
            throw $exception;
        }
        flash('success', $resultStatus === 'manager_approved' ? 'Manager approved. Sent to HR for final review.' : ($resultStatus === 'hr_approved' ? 'Expense claim approved and marked ready for reimbursement.' : 'Expense claim rejected.'));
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

    private function optionalMoney(string $field, float $max = 9999999999.99): float|false|null
    {
        $value = trim((string) Request::input($field));
        if ($value === '') {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        return $number !== false && is_finite((float) $number) && $number >= 0 && $number <= $max ? (float) $number : false;
    }
}
