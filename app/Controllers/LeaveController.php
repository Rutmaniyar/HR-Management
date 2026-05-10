<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Services\ActivityLogger;

final class LeaveController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('request_leave');
        $user = Auth::user();
        $all = Auth::can('manage_leave');
        $canApprove = Auth::can('approve_leave');
        $where = 'lr.deleted_at IS NULL';
        $params = [];
        if ($all) {
            // HR/admin view.
        } elseif ($canApprove) {
            $where .= ' AND (lr.employee_id = ? OR lr.manager_id = ?)';
            $params[] = $user['employee_id'] ?: 0;
            $params[] = $user['employee_id'] ?: 0;
        } else {
            $where .= ' AND lr.employee_id = ?';
            $params[] = $user['employee_id'];
        }
        $requests = Database::fetchAll(
            "SELECT lr.*, e.legal_name, lt.name AS leave_type
             FROM leave_requests lr
             INNER JOIN employees e ON e.id = lr.employee_id
             INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
             WHERE {$where}
             ORDER BY lr.created_at DESC",
            $params
        );
        $leaveTypes = Database::fetchAll('SELECT * FROM leave_types WHERE status = "active" ORDER BY name');
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $balances = $user['employee_id'] ? Database::fetchAll(
            'SELECT la.*, lt.name FROM leave_allocations la INNER JOIN leave_types lt ON lt.id = la.leave_type_id WHERE la.employee_id = ? ORDER BY la.period_start DESC',
            [$user['employee_id']]
        ) : [];
        $this->render('leave/index', compact('requests', 'leaveTypes', 'employees', 'balances', 'all') + ['title' => 'Leave']);
    }

    public function request(): void
    {
        $this->requirePermission('request_leave');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = Auth::can('manage_leave') && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) $user['employee_id'];
        $start = (string) Request::input('start_date');
        $end = (string) Request::input('end_date');
        $days = max(1, (int) floor((strtotime($end) - strtotime($start)) / 86400) + 1);
        $employee = Database::fetch('SELECT manager_id FROM employees WHERE id = ?', [$employeeId]);
        Database::query(
            'INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, manager_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, "pending_manager", ?, NOW(), NOW())',
            [$employeeId, Request::input('leave_type_id'), $start, $end, $days, Request::input('reason'), $employee['manager_id'] ?? null]
        );
        ActivityLogger::log($employeeId, 'leave_requested', 'dates', null, $start . ' to ' . $end, Request::input('reason'));
        flash('success', 'Leave request submitted.');
        redirect('leave');
    }

    public function approve(): void
    {
        $this->requirePermission('approve_leave');
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('id');
        $decision = Request::input('decision') === 'reject' ? 'rejected' : 'approved';
        $request = Database::fetch('SELECT * FROM leave_requests WHERE id = ?', [$id]);
        if (!$request) {
            flash('error', 'Leave request not found.');
            redirect('leave');
        }
        if (!Auth::can('manage_leave') && (int) ($request['manager_id'] ?? 0) !== (int) ($user['employee_id'] ?? 0)) {
            http_response_code(403);
            exit('Forbidden');
        }
        Database::transaction(function () use ($id, $decision, $request, $user): void {
            Database::query(
                'UPDATE leave_requests SET status = ?, hr_decision_by = ?, hr_decision_at = NOW(), decision_note = ?, updated_at = NOW() WHERE id = ?',
                [$decision, $user['id'], Request::input('note'), $id]
            );
            if ($decision === 'approved') {
                Database::query(
                    'UPDATE leave_allocations SET used_days = used_days + ?, updated_at = NOW()
                     WHERE employee_id = ? AND leave_type_id = ? AND period_start <= ? AND period_end >= ? LIMIT 1',
                    [$request['total_days'], $request['employee_id'], $request['leave_type_id'], $request['start_date'], $request['end_date']]
                );
            }
            ActivityLogger::log((int) $request['employee_id'], 'leave_' . $decision, 'leave_request_id', $id, $decision, Request::input('note'));
        });
        flash('success', 'Leave request updated.');
        redirect('leave');
    }
}
