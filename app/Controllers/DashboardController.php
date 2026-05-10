<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\AttendanceService;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $this->requireLogin();
        $user = Auth::user();
        $employeeId = $user['employee_id'] ? (int) $user['employee_id'] : null;
        $globalView = Auth::can('manage_employees') || Auth::can('manage_payroll') || Auth::can('manage_settings');

        if ($globalView) {
            $stats = [
                'employees' => Database::fetch('SELECT COUNT(*) AS total FROM employees WHERE deleted_at IS NULL')['total'] ?? 0,
                'clocked_in' => Database::fetch('SELECT COUNT(*) AS total FROM attendance_records WHERE attendance_date = CURDATE() AND clock_out_at IS NULL AND missing_checkout = 0 AND deleted_at IS NULL')['total'] ?? 0,
                'pending_leave' => Database::fetch('SELECT COUNT(*) AS total FROM leave_requests WHERE status IN ("pending_manager","pending_hr") AND deleted_at IS NULL')['total'] ?? 0,
                'pending_expenses' => Database::fetch('SELECT COUNT(*) AS total FROM expense_claims WHERE status IN ("submitted","manager_approved") AND deleted_at IS NULL')['total'] ?? 0,
                'expiring_documents' => Database::fetch('SELECT COUNT(*) AS total FROM employee_documents WHERE deleted_at IS NULL AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)')['total'] ?? 0,
            ];
        } else {
            $stats = [
                'employees' => $employeeId ? 1 : 0,
                'clocked_in' => $employeeId ? (Database::fetch('SELECT COUNT(*) AS total FROM attendance_records WHERE employee_id = ? AND attendance_date = CURDATE() AND clock_out_at IS NULL AND missing_checkout = 0 AND deleted_at IS NULL', [$employeeId])['total'] ?? 0) : 0,
                'pending_leave' => $employeeId ? (Database::fetch('SELECT COUNT(*) AS total FROM leave_requests WHERE employee_id = ? AND status IN ("pending_manager","pending_hr") AND deleted_at IS NULL', [$employeeId])['total'] ?? 0) : 0,
                'pending_expenses' => $employeeId ? (Database::fetch('SELECT COUNT(*) AS total FROM expense_claims WHERE employee_id = ? AND status IN ("submitted","manager_approved") AND deleted_at IS NULL', [$employeeId])['total'] ?? 0) : 0,
                'expiring_documents' => $employeeId ? (Database::fetch('SELECT COUNT(*) AS total FROM employee_documents WHERE employee_id = ? AND deleted_at IS NULL AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)', [$employeeId])['total'] ?? 0) : 0,
            ];
        }

        $openAttendance = $employeeId ? AttendanceService::openRecord($employeeId) : null;
        $notifications = Database::fetchAll(
            'SELECT * FROM notifications WHERE (user_id = ? OR employee_id = ?) AND resolved_at IS NULL ORDER BY created_at DESC LIMIT 8',
            [$user['id'], $employeeId]
        );
        $activity = $globalView
            ? Database::fetchAll(
                'SELECT al.*, e.legal_name, u.name AS user_name
                 FROM activity_logs al
                 LEFT JOIN employees e ON e.id = al.employee_id
                 LEFT JOIN users u ON u.id = al.user_id
                 ORDER BY al.created_at DESC LIMIT 10'
            )
            : Database::fetchAll(
                'SELECT al.*, e.legal_name, u.name AS user_name
                 FROM activity_logs al
                 LEFT JOIN employees e ON e.id = al.employee_id
                 LEFT JOIN users u ON u.id = al.user_id
                 WHERE al.employee_id = ?
                 ORDER BY al.created_at DESC LIMIT 10',
                [$employeeId]
            );

        $this->render('dashboard/index', compact('stats', 'openAttendance', 'notifications', 'activity', 'user') + ['title' => 'Dashboard']);
    }
}
