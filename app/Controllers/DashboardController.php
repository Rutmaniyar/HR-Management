<?php

namespace App\Controllers;

use App\Core\TimeStorage;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\AttendanceService;
use App\Policies\DocumentPolicy;
use App\Support\FeatureRegistry;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $this->requireLogin();
        $user = Auth::user();
        $employeeId = $user['employee_id'] ? (int) $user['employee_id'] : null;
        $globalView = Auth::can('manage_employees');
        $tasks = [];
        $personal = [];
        $jobs = [];
        $clockEnabled = FeatureRegistry::enabled('attendance') && Auth::can('clock_attendance') && $employeeId;
        $openAttendance = $clockEnabled ? AttendanceService::openRecord($employeeId) : null;
        if ($employeeId && FeatureRegistry::enabled('scheduling') && Auth::can('view_attendance')) {
            $shift = Database::fetch('SELECT starts_at, ends_at FROM shifts WHERE employee_id=? AND ends_at>? AND status="published" ORDER BY starts_at LIMIT 1', [$employeeId, TimeStorage::now()]);
            if ($shift) {
                $personal[] = ['Shift', TimeStorage::local($shift['starts_at'], 'D j M, H:i') . ' to ' . TimeStorage::local($shift['ends_at'], 'D H:i'), 'scheduling', 'calendar-week'];
            }
        }
        if (FeatureRegistry::enabled('payroll')) {
            if (Auth::can('manage_payroll')) {
                $period = Database::fetch('SELECT pp.name, pp.status, pp.start_date, pp.end_date, pr.id AS draft_id
                    FROM payroll_periods pp LEFT JOIN payroll_runs pr ON pr.payroll_period_id=pp.id AND pr.status="draft"
                    WHERE pp.status<>"closed" ORDER BY pr.id IS NULL, pp.start_date, pp.id LIMIT 1');
                $detail = 'No open period';
                if ($period) {
                    $detail = $period['name'] . ' · ' . ucfirst($period['status']);
                    $missing = Database::fetch('SELECT COUNT(*) AS total FROM employees e
                        WHERE e.deleted_at IS NULL AND e.employment_status="active" AND e.joining_date<=?
                        AND NOT EXISTS (SELECT 1 FROM employee_salary_structures s WHERE s.employee_id=e.id
                        AND s.status="active" AND s.effective_from<=? AND (s.effective_to IS NULL OR s.effective_to>=?))',
                        [$period['end_date'], $period['end_date'], $period['start_date']])['total'];
                    $detail .= ' · Missing salary assignments ' . $missing;
                    if ($period['draft_id']) {
                        $draft = Database::fetch('SELECT COUNT(*) AS slips, SUM(gross_pay-total_deductions<>net_pay) AS discrepancies
                            FROM payslips WHERE payroll_run_id=?', [$period['draft_id']]);
                        $detail .= ' · Payslips ' . $draft['slips'] . ' · Unbalanced ' . (int) $draft['discrepancies'];
                    }
                }
                $tasks[] = ['Payroll review', $detail, 'payroll', 'wallet2'];
            }
            if ($employeeId && Auth::can('view_payslips')) {
                $slip = Database::fetch('SELECT s.id, p.name FROM payslips s JOIN payroll_runs r ON r.id=s.payroll_run_id JOIN payroll_periods p ON p.id=r.payroll_period_id WHERE s.employee_id=? AND s.status IN ("published","paid") ORDER BY p.end_date DESC, s.id DESC LIMIT 1', [$employeeId]);
                if ($slip) {
                    $personal[] = ['Latest payslip', $slip['name'], 'payroll/payslip/' . $slip['id'], 'file-earmark-text'];
                }
            }
        }
        if (FeatureRegistry::enabled('leave') && Auth::can('request_leave')) {
            if (Auth::can('approve_leave')) {
                $count = Database::fetch('SELECT COUNT(*) AS total FROM leave_requests l JOIN employees e ON e.id=l.employee_id
                    WHERE l.deleted_at IS NULL AND e.deleted_at IS NULL AND
                    ((l.status="pending_manager" AND (e.manager_id=? OR ?=1)) OR (l.status="pending_hr" AND ?=1))',
                    [$employeeId, (int) Auth::hasRole('company_admin'), (int) Auth::can('manage_leave')])['total'];
                $tasks[] = ['Leave requests', $count . ' awaiting review', 'leave', 'calendar2-check'];
                if ($employeeId && $count) {
                    $pending = Database::fetchAll('SELECT l.id,l.start_date,l.end_date,e.legal_name,
                        (SELECT COUNT(DISTINCT o.employee_id) FROM leave_requests o JOIN employees team ON team.id=o.employee_id
                         WHERE team.manager_id=e.manager_id AND team.id<>e.id AND team.deleted_at IS NULL
                         AND o.status="approved" AND o.deleted_at IS NULL AND o.start_date<=l.end_date AND o.end_date>=l.start_date) AS away
                        FROM leave_requests l JOIN employees e ON e.id=l.employee_id
                        WHERE l.deleted_at IS NULL AND e.deleted_at IS NULL AND e.manager_id=? AND l.status="pending_manager"
                        ORDER BY l.start_date,l.id LIMIT 3', [$employeeId]);
                    foreach ($pending as $item) {
                        $tasks[] = [$item['legal_name'], $item['start_date'] . ' to ' . $item['end_date']
                            . ' · Others away ' . $item['away'] . ' · Send to HR or reject', 'leave?request_id=' . $item['id'] . '#request-' . $item['id'], 'calendar2'];
                    }
                }
            }
            if ($employeeId) {
                $request = Database::fetch('SELECT status, start_date FROM leave_requests WHERE employee_id=? AND deleted_at IS NULL AND status IN ("pending_manager","pending_hr","approved") AND end_date>=? ORDER BY start_date LIMIT 1', [$employeeId, date('Y-m-d')]);
                $stage = ['pending_manager'=>'Manager review', 'pending_hr'=>'HR review', 'approved'=>'Approved'];
                $personal[] = ['My leave', $request ? date('j M', strtotime($request['start_date'])) . ' · ' . $stage[$request['status']] : 'Request time off', 'leave','calendar-event'];
            }
        }
        if (FeatureRegistry::enabled('expenses') && Auth::can('request_expenses')) {
            if (Auth::can('approve_expenses')) {
                $count = Database::fetch('SELECT COUNT(*) AS total FROM expense_claims c JOIN employees e ON e.id=c.employee_id
                    WHERE c.deleted_at IS NULL AND e.deleted_at IS NULL AND
                    ((c.status="submitted" AND (e.manager_id=? OR ?=1)) OR (c.status="manager_approved" AND ?=1))',
                    [$employeeId, (int) Auth::hasRole('company_admin'), (int) Auth::can('manage_expenses')])['total'];
                $tasks[] = ['Expense claims', $count . ' awaiting review', 'expenses', 'receipt'];
            }
            if ($employeeId) {
                $mine = Database::fetch('SELECT COUNT(*) AS total FROM expense_claims WHERE employee_id=? AND deleted_at IS NULL AND status IN ("submitted","manager_approved")', [$employeeId])['total'];
                $personal[] = ['My expenses', $mine ? $mine . ' pending' : 'Submit a claim', 'expenses', 'receipt'];
            }
        }
        if (FeatureRegistry::enabled('documents') && Auth::can('view_documents')) {
            [$scope, $params] = DocumentPolicy::visibilityFilterSql('d','e');
            $expiry = Database::fetch("SELECT COUNT(*) AS total, COUNT(CASE WHEN d.expiry_date < ? THEN 1 END) AS expired
                FROM employee_documents d JOIN employees e ON e.id=d.employee_id WHERE d.deleted_at IS NULL AND e.deleted_at IS NULL
                AND d.expiry_date<=? AND $scope", [date('Y-m-d'),date('Y-m-d', strtotime('+30 days')), ...$params]);
            $documents = ['Documents', $expiry['expired'] . ' overdue · ' . ($expiry['total'] - $expiry['expired']) . ' due in 30 days', 'documents', 'folder2-open'];
            if ($globalView || Auth::can('manage_documents')) {
                $tasks[] = $documents;
            } else {
                $personal[] = $documents;
            }
        }
        if (FeatureRegistry::enabled('attendance') && Auth::can('correct_attendance') && Auth::can('view_attendance')) {
            $from = date('Y-m-d', strtotime('-29 days'));
            $to = date('Y-m-d');
            $missing = Database::fetch('SELECT COUNT(*) AS total FROM attendance_records
                WHERE deleted_at IS NULL AND missing_checkout=1 AND attendance_date BETWEEN ? AND ?', [$from, $to])['total'];
            if ($missing) {
                $tasks[] = ['Attendance corrections', $missing . ' missing checkouts in 30 days',
                    'attendance?' . http_build_query(['from'=>$from, 'to'=>$to, 'missing'=>1]), 'clock-history'];
            }
        }
        if (FeatureRegistry::enabled('workflows') && Auth::can('view_own_profile')) {
            $total = Database::fetch('SELECT COUNT(*) AS total FROM employee_tasks WHERE status IN ("pending","in_progress") AND (assigned_to=? OR ?=1)', [$user['id'],(int)$globalView])['total'];
            if ($total || $globalView) {
                $tasks[] = [$globalView ? 'People operations' : 'Assigned to me', $total . ' open tasks', 'people-operations', 'list-check'];
            }
        }
        if (Auth::can('manage_settings')) {
            $jobs = Database::fetchAll('SELECT job,started_at,completed_at,failed_at FROM job_status ORDER BY job');
            $mail = Database::fetch('SELECT COUNT(*) AS total FROM reminder_deliveries q JOIN document_expiry_notifications n ON n.id=q.reminder_id WHERE q.sent_at IS NULL AND n.status!="resolved"')['total'];
            $backups = glob(BASE_PATH . '/storage/backups/*/inventory.enc') ?: [];
            $state = BASE_PATH . '/storage/update-state.json';
            $update = is_readable($state) ? json_decode((string) file_get_contents($state), true) : [];
            $latest = $update['latest_version'] ?? '';
            $current = \App\Core\Config::get('version');
            $health = [$latest ? (version_compare($latest, $current, '>') ? 'Update available · ' . $latest : 'No newer release at last check') : 'Updates have not been checked'];
            if (!getenv('OPENHR_BACKUP_KEY')) {
                $health[] = 'Backup encryption key missing';
            }
            if (getenv('OPENHR_CONTAINER') === '1') {
                $health[0] = 'Releases managed in Coolify';
            } elseif (!getenv('OPENHR_RELEASE_PUBLIC_KEY_PEM')) {
                $health[] = 'Release verification key missing';
            }
            $lastBackup = $backups ? date('j M Y H:i', max(array_map('filemtime', $backups))) : 'No local snapshot';
        }
        $geolocation = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "attendance_geolocation" LIMIT 1');
        $geolocationMode = in_array($geolocation['setting_value'] ?? null, ['disabled', 'optional', 'required'], true)
            ? $geolocation['setting_value']
            : 'optional';
        $notifications = Database::fetchAll(
            'SELECT * FROM notifications WHERE (user_id = ? OR employee_id = ?) AND resolved_at IS NULL ORDER BY created_at DESC LIMIT 8',
            [$user['id'], $employeeId]
        );
        $showActivityLogs = FeatureRegistry::enabled('activity_logs') && Auth::can('view_activity_logs');
        $payrollActivityWhere = Auth::can('manage_payroll')
            ? '' : ' WHERE al.action_type <> "payslip_generated" AND (al.action_type <> "payroll_updated" OR al.employee_id = ?)';
        $payrollActivityParams = Auth::can('manage_payroll') ? [] : [$employeeId ?? 0];
        $activity = !$showActivityLogs ? [] : ($globalView
            ? Database::fetchAll(
                'SELECT al.*, e.legal_name, u.name AS user_name
                 FROM activity_logs al
                 LEFT JOIN employees e ON e.id = al.employee_id
                 LEFT JOIN users u ON u.id = al.user_id
                 ' . $payrollActivityWhere . ' ORDER BY al.created_at DESC LIMIT 10',
                $payrollActivityParams
            )
            : Database::fetchAll(
                'SELECT al.*, e.legal_name, u.name AS user_name
                 FROM activity_logs al
                 LEFT JOIN employees e ON e.id = al.employee_id
                 LEFT JOIN users u ON u.id = al.user_id
                 WHERE al.employee_id = ?' . (Auth::can('manage_payroll') ? '' : ' AND al.action_type <> "payslip_generated"') . '
                ORDER BY al.created_at DESC LIMIT 10',
                [$employeeId]
            ));

        $this->render('dashboard/index', compact('tasks', 'personal', 'jobs', 'clockEnabled', 'openAttendance', 'notifications', 'activity', 'user', 'geolocationMode', 'showActivityLogs') + ['title' => 'Dashboard', 'health'=>$health ?? [], 'mail'=>$mail ?? 0, 'lastBackup'=>$lastBackup ?? null]);
    }
}
