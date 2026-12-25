<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\LicenseService;

final class LeaveController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('request_leave');
        $user = Auth::user();
        $all = Auth::can('manage_leave');
        $this->ensureAnnualAllocations();
        $canApprove = Auth::can('approve_leave');
        $where = 'lr.deleted_at IS NULL';
        $params = [];
        if ($all) {
            // HR/admin view.
        } elseif ($canApprove) {
            $where .= ' AND (lr.employee_id = ? OR e.manager_id = ?)';
            $params[] = $user['employee_id'] ?: 0;
            $params[] = $user['employee_id'] ?: 0;
        } else {
            $where .= ' AND lr.employee_id = ?';
            $params[] = $user['employee_id'];
        }
        $from = "FROM leave_requests lr
             INNER JOIN employees e ON e.id = lr.employee_id
             INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
             WHERE {$where}";
        $pending = "(lr.status IN ('pending_hr','pending_manager'))";
        $created = "COALESCE(lr.created_at, '1000-01-01 00:00:00')";
        $perPage = 50;
        $total = (int) Database::fetch("SELECT COUNT(*) AS total {$from}", $params)['total'];
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        if (isset($_GET['request_id'])) {
            // Count only visible rows ahead of the target in the same pending-first order.
            $id = filter_var($_GET['request_id'], FILTER_VALIDATE_INT);
            $target = $id ? Database::fetch(
                "SELECT {$pending} AS pending, {$created} AS created {$from} AND lr.id = ?",
                [...$params, $id]
            ) : null;
            if (!$target) {
                $this->abort(404, 'Leave request not found.');
            }
            $before = Database::fetch(
                "SELECT COUNT(*) AS total {$from} AND ({$pending}, {$created}, lr.id) > (?, ?, ?)",
                [...$params, $target['pending'], $target['created'], $id]
            );
            $page = intdiv((int) $before['total'], $perPage) + 1;
        }
        $offset = ($page - 1) * $perPage;
        $coverage = ($all || $canApprove) ? "(SELECT COUNT(DISTINCT other.employee_id) FROM leave_requests other
            JOIN employees colleague ON colleague.id=other.employee_id
            WHERE colleague.manager_id=e.manager_id AND colleague.deleted_at IS NULL AND colleague.id<>e.id
            AND other.deleted_at IS NULL AND other.status='approved'
            AND other.start_date<=lr.end_date AND other.end_date>=lr.start_date)" : 'NULL';
        $requests = Database::fetchAll(
            "SELECT lr.*, e.legal_name, e.manager_id AS current_manager_id, lt.name AS leave_type, {$coverage} AS others_away
             {$from}
             ORDER BY {$pending} DESC, {$created} DESC, lr.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        $leaveTypes = Database::fetchAll('SELECT * FROM leave_types WHERE status = "active" ORDER BY name');
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $balances = $user['employee_id'] ? Database::fetchAll(
            'SELECT la.*, lt.name FROM leave_allocations la INNER JOIN leave_types lt ON lt.id = la.leave_type_id WHERE la.employee_id = ? ORDER BY la.period_start DESC',
            [$user['employee_id']]
        ) : [];
        $this->render('leave/index', compact('requests', 'leaveTypes', 'employees', 'balances', 'all', 'page', 'pages') + ['title' => 'Leave']);
    }

    public function request(): void
    {
        $this->requirePermission('request_leave');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = Auth::can('manage_leave') && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) $user['employee_id'];
        $leaveTypeId = (int) Request::input('leave_type_id');
        $start = is_scalar(Request::input('start_date')) ? trim((string) Request::input('start_date')) : '';
        $end = is_scalar(Request::input('end_date')) ? trim((string) Request::input('end_date')) : '';
        $reason = is_scalar(Request::input('reason')) ? trim((string) Request::input('reason')) : '';
        $employee = Database::fetch('SELECT manager_id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]);
        $leaveType = Database::fetch('SELECT * FROM leave_types WHERE id = ? AND status = "active"', [$leaveTypeId]);
        $errors = [];
        if (!$employee) {
            $errors[] = 'Select a valid employee.';
        } elseif (!$employee['manager_id']) {
            $errors[] = 'Assign a manager to this employee before requesting leave.';
        }
        if (!$leaveType) {
            $errors[] = 'Select a valid leave type.';
        }
        if (!Validator::date($start) || !Validator::date($end)) {
            $errors[] = 'Enter valid start and end dates.';
        } elseif ($end < $start) {
            $errors[] = 'End date cannot be before start date.';
        } elseif ((new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days >= 366) {
            $errors[] = 'Leave requests may cover at most 366 calendar days.';
        }
        if (mb_strlen($reason) > 2000) {
            $errors[] = 'Reason must be 2,000 characters or fewer.';
        }
        if (!$errors) {
            $overlap = Database::fetch(
                'SELECT id FROM leave_requests
                 WHERE employee_id = ? AND deleted_at IS NULL
                   AND status IN ("pending_manager", "pending_hr", "approved")
                   AND start_date <= ? AND end_date >= ? LIMIT 1',
                [$employeeId, $end, $start]
            );
            if ($overlap) {
                $errors[] = 'This request overlaps an existing pending or approved leave request.';
            }
        }
        if ($errors) {
            $_SESSION['_leave_old'] = [
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'start_date' => $start,
                'end_date' => $end,
                'reason' => $reason,
            ];
            flash('error', implode(' ', $errors));
            redirect('leave');
        }

        $startDate = new \DateTimeImmutable($start);
        $endDate = new \DateTimeImmutable($end);
        $daysByYear = self::calendarYearDays($startDate, $endDate);
        $days = array_sum($daysByYear);
        foreach (array_keys($daysByYear) as $year) {
            $this->ensureAnnualAllocations($year, $employeeId, $leaveTypeId);
        }
        $autoApproved = $leaveType['auto_approve_max_days'] !== null
            && $days <= (float) $leaveType['auto_approve_max_days'];
        if ($autoApproved && $leaveType['auto_approve_annual_limit'] !== null) {
            foreach ($daysByYear as $year => $yearDays) {
                $yearStart = $year . '-01-01';
                $yearEnd = $year . '-12-31';
                $approvedDays = (float) (Database::fetch(
                    'SELECT COALESCE(SUM(DATEDIFF(LEAST(end_date, ?), GREATEST(start_date, ?)) + 1),0) AS total
                     FROM leave_requests WHERE employee_id = ? AND leave_type_id = ? AND status = "approved" AND deleted_at IS NULL
                       AND start_date <= ? AND end_date >= ?',
                    [$yearEnd, $yearStart, $employeeId, $leaveTypeId, $yearEnd, $yearStart]
                )['total'] ?? 0);
                if ($approvedDays + $yearDays > (float) $leaveType['auto_approve_annual_limit']) {
                    $autoApproved = false;
                    break;
                }
            }
        }
        $status = $autoApproved ? 'approved' : 'pending_manager';
        Database::transaction(function () use ($employeeId, $leaveTypeId, $start, $end, $days, $reason, $employee, $status, $autoApproved): void {
            Database::insert(
                'INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, manager_id, hr_decision_at, decision_note, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, IF(? = "approved", NOW(), NULL), ?, NOW(), NOW())',
                [$employeeId, $leaveTypeId, $start, $end, $days, $reason ?: null, $status, $employee['manager_id'] ?? null, $status, $autoApproved ? 'Auto-approved by leave policy.' : null]
            );
            if ($autoApproved) {
                $this->applyApprovedLeave(['employee_id' => $employeeId, 'leave_type_id' => $leaveTypeId, 'start_date' => $start, 'end_date' => $end, 'total_days' => $days, 'reason' => $reason ?: null], null);
            }
        });
        ActivityLogger::log($employeeId, $autoApproved ? 'leave_auto_approved' : 'leave_requested', 'dates', null, $start . ' to ' . $end, $reason ?: null);
        flash('success', $autoApproved ? 'Leave request auto-approved by policy and the balance was updated.' : 'Leave request submitted.');
        redirect('leave');
    }

    public function saveAutomation(): void
    {
        $this->requirePermission('manage_leave');
        Csrf::requireValid();
        $leaveTypeId = (int) Request::input('leave_type_id');
        $maxDays = $this->optionalDays('auto_approve_max_days', 366);
        $annualLimit = $this->optionalDays('auto_approve_annual_limit', 9999.99);
        if (!Database::fetch('SELECT id FROM leave_types WHERE id = ?', [$leaveTypeId]) || $maxDays === false || $annualLimit === false || ($maxDays !== null && $annualLimit !== null && $annualLimit < $maxDays)) {
            flash('error', 'Enter valid auto-approval limits. The annual threshold must cover at least one maximum-size request.');
            redirect('leave');
        }
        Database::query('UPDATE leave_types SET auto_approve_max_days = ?, auto_approve_annual_limit = ?, updated_at = NOW() WHERE id = ?', [$maxDays, $annualLimit, $leaveTypeId]);
        ActivityLogger::log(null, 'leave_automation_updated', 'leave_type_id', null, $leaveTypeId);
        flash('success', $maxDays === null ? 'Automatic approval disabled for this leave type.' : 'Leave approval automation saved.');
        redirect('leave');
    }

    public function createType(): void
    {
        $this->requirePermission('manage_leave');
        Csrf::requireValid();
        $name = is_scalar(Request::input('name')) ? trim((string) Request::input('name')) : '';
        $code = is_scalar(Request::input('code')) ? strtoupper(trim((string) Request::input('code'))) : '';
        $days = is_scalar(Request::input('annual_days')) ? trim((string) Request::input('annual_days')) : '';
        $_SESSION['_leave_type_old'] = ['name' => $name, 'code' => $code, 'annual_days' => $days, 'paid' => Request::input('paid') ? 1 : 0];
        if ($name === '' || mb_strlen($name) > 120 || ($code !== '' && !preg_match('/^[A-Z0-9_-]{1,40}$/', $code))
            || !preg_match('/^(?:\d{1,3})(?:\.\d{1,2})?$/', $days) || (float) $days > 366) {
            flash('error', 'Enter a leave type name, an optional code of up to 40 letters or numbers, and 0–366 annual days.');
            redirect('leave#new-leave-type');
        }
        try {
            Database::query(
                'INSERT INTO leave_types (name, code, paid, annual_days, requires_attachment, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, "active", NOW(), NOW())',
                [$name, $code ?: null, Request::input('paid') ? 1 : 0, (float) $days, 0]
            );
        } catch (\Throwable $exception) {
            app_log('Leave type creation failed: ' . $exception->getMessage());
            flash('error', 'Leave type could not be added. Its name or code may already be in use.');
            redirect('leave#new-leave-type');
        }
        $this->ensureAnnualAllocations();
        unset($_SESSION['_leave_type_old']);
        ActivityLogger::log(null, 'leave_type_created', 'name', null, $name);
        flash('success', 'Leave type added. Its annual allowances are now available.');
        redirect('leave');
    }

    public function approve(): void
    {
        $this->requirePermission('approve_leave');
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('id');
        $decisionInput = Request::input('decision');
        $requestedDecision = is_scalar($decisionInput) ? (string) $decisionInput : '';
        if (!in_array($requestedDecision, ['approve', 'reject'], true)) {
            flash('error', 'Choose approve or reject.');
            redirect('leave');
        }
        $note = is_scalar(Request::input('note')) ? trim((string) Request::input('note')) : '';
        if (mb_strlen($note) > 2000) {
            flash('error', 'Decision note must be 2,000 characters or fewer.');
            redirect('leave');
        }
        $resultStatus = null;
        try {
            Database::transaction(function () use ($id, $requestedDecision, $user, $note, &$resultStatus): void {
                $locked = Database::fetch('SELECT lr.*, e.manager_id AS current_manager_id FROM leave_requests lr INNER JOIN employees e ON e.id = lr.employee_id WHERE lr.id = ? AND lr.deleted_at IS NULL FOR UPDATE', [$id]);
                if (!$locked || !in_array($locked['status'], ['pending_manager', 'pending_hr'], true)) {
                    throw new \DomainException('already_decided');
                }
                $managerStage = $locked['status'] === 'pending_manager';
                $managerId = (int) ($user['employee_id'] ?? 0);
                if (($managerStage && !Auth::hasRole('company_admin') && ($managerId <= 0 || (int) ($locked['current_manager_id'] ?? 0) !== $managerId))
                    || (!$managerStage && !Auth::can('manage_leave'))) {
                    throw new \DomainException('forbidden');
                }
                $resultStatus = $requestedDecision === 'reject' ? 'rejected' : ($managerStage ? 'pending_hr' : 'approved');
                if ($managerStage) {
                    Database::query(
                        'UPDATE leave_requests SET status = ?, manager_decision_by = ?, manager_decision_at = NOW(), decision_note = ?, updated_at = NOW() WHERE id = ?',
                        [$resultStatus, $user['id'], $note ?: null, $id]
                    );
                } else {
                    Database::query(
                        'UPDATE leave_requests SET status = ?, hr_decision_by = ?, hr_decision_at = NOW(), decision_note = ?, updated_at = NOW() WHERE id = ?',
                        [$resultStatus, $user['id'], $note ?: null, $id]
                    );
                    if ($resultStatus === 'approved') {
                        $this->applyApprovedLeave($locked, (int) $user['id']);
                    }
                }
                ActivityLogger::log((int) $locked['employee_id'], 'leave_' . $resultStatus, 'leave_request_id', $id, $resultStatus, $note ?: null);
            });
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'forbidden') {
                $this->abort(403, 'Only the assigned manager can review a new request; HR handles the final decision.');
            }
            if ($exception->getMessage() === 'already_decided') {
                flash('warning', 'This leave request has already been decided.');
                redirect('leave');
            }
            throw $exception;
        }
        flash('success', $resultStatus === 'pending_hr' ? 'Manager approved. Sent to HR for final review.' : ($resultStatus === 'approved' ? 'Leave request approved and balance updated.' : 'Leave request rejected.'));
        redirect('leave');
    }

    private function ensureAnnualAllocations(?int $year = null, ?int $employeeId = null, ?int $leaveTypeId = null): void
    {
        if (!LicenseService::writable()) {
            return;
        }
        $year ??= (int) date('Y');
        $start = $year . '-01-01';
        $end = $year . '-12-31';
        $sql = 'INSERT IGNORE INTO leave_allocations (employee_id, leave_type_id, period_start, period_end, allocated_days, used_days, created_at, updated_at)
             SELECT e.id, lt.id, ?, ?, lt.annual_days, 0, NOW(), NOW()
             FROM employees e CROSS JOIN leave_types lt
             WHERE e.deleted_at IS NULL AND e.employment_status IN ("active","onboarding","probation")
               AND lt.status = "active" AND lt.annual_days > 0';
        $params = [$start, $end];
        if ($employeeId !== null) {
            $sql .= ' AND e.id = ?';
            $params[] = $employeeId;
        }
        if ($leaveTypeId !== null) {
            $sql .= ' AND lt.id = ?';
            $params[] = $leaveTypeId;
        }
        Database::query($sql, $params);
    }

    private function applyApprovedLeave(array $request, ?int $userId): void
    {
        $leaveType = Database::fetch('SELECT code, name, annual_days FROM leave_types WHERE id = ?', [$request['leave_type_id']]);
        foreach (self::calendarYearDays(new \DateTimeImmutable($request['start_date']), new \DateTimeImmutable($request['end_date'])) as $year => $yearDays) {
            $this->ensureAnnualAllocations($year, (int) $request['employee_id'], (int) $request['leave_type_id']);
            $updated = Database::query(
                'UPDATE leave_allocations SET used_days = used_days + ?, updated_at = NOW()
                 WHERE employee_id = ? AND leave_type_id = ? AND period_start = ? AND period_end = ? LIMIT 1',
                [$yearDays, $request['employee_id'], $request['leave_type_id'], $year . '-01-01', $year . '-12-31']
            )->rowCount();
            if ($updated !== 1 && (float) ($leaveType['annual_days'] ?? 0) > 0) {
                throw new \RuntimeException('An annual leave allocation is missing.');
            }
        }
        if ($leaveType && (strtoupper((string) $leaveType['code']) === 'SL' || stripos((string) $leaveType['name'], 'sick') !== false)
            && !Database::fetch('SELECT id FROM sickness_records WHERE employee_id = ? AND start_date = ? AND end_date = ?', [$request['employee_id'], $request['start_date'], $request['end_date']])) {
            Database::query(
                'INSERT INTO sickness_records (employee_id, start_date, end_date, total_days, reason, recorded_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$request['employee_id'], $request['start_date'], $request['end_date'], $request['total_days'], $request['reason'], $userId]
            );
        }
    }

    private static function calendarYearDays(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $days = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $segmentEnd->modify('+1 day')) {
            $year = (int) $cursor->format('Y');
            $yearEnd = new \DateTimeImmutable($year . '-12-31');
            $segmentEnd = $end < $yearEnd ? $end : $yearEnd;
            $days[$year] = (int) $cursor->diff($segmentEnd)->days + 1;
        }
        return $days;
    }

    private function optionalDays(string $field, float $max): float|false|null
    {
        $value = trim((string) Request::input($field));
        if ($value === '') {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        return $number !== false && is_finite((float) $number) && $number > 0 && $number <= $max ? (float) $number : false;
    }
}
