<?php

namespace App\Controllers;

use App\Core\TimeStorage;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Services\ExportService;

final class ReportController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_reports');
        if (!Auth::can('manage_employees') && !Auth::can('manage_payroll')) {
            $this->abort(403, 'Reports are available to HR and payroll administrators.');
        }
        $hr = Auth::can('manage_employees');
        $payroll = Auth::can('manage_payroll') && \App\Support\FeatureRegistry::enabled('payroll');
        $summary = [
            'employees' => Database::fetch('SELECT COUNT(*) AS total FROM employees WHERE deleted_at IS NULL')['total'] ?? 0,
            'active' => Database::fetch('SELECT COUNT(*) AS total FROM employees WHERE employment_status = "active" AND deleted_at IS NULL')['total'] ?? 0,
            'late_month' => Database::fetch('SELECT COUNT(*) AS total FROM attendance_records WHERE late_arrival = 1 AND attendance_date >= ?', [date('Y-m-01')])['total'] ?? 0,
            'payroll_net' => $payroll ? (Database::fetch('SELECT COALESCE(SUM(net_pay),0) AS total FROM payslips WHERE created_at >= ?', [TimeStorage::fromLocal(date('Y-m-01 00:00:00'))])['total'] ?? 0) : null,
        ];
        $expiring = $hr && \App\Support\FeatureRegistry::enabled('documents') ? Database::fetchAll(
            'SELECT e.legal_name, dt.name AS document_type, d.expiry_date
             FROM employee_documents d
             INNER JOIN employees e ON e.id = d.employee_id
             INNER JOIN document_types dt ON dt.id = d.document_type_id
             WHERE d.deleted_at IS NULL AND e.deleted_at IS NULL AND (? = 1 OR d.visibility <> "admin_only") AND d.expiry_date BETWEEN ? AND DATE_ADD(?, INTERVAL 90 DAY)
             ORDER BY d.expiry_date ASC, d.id LIMIT 100', [(int) Auth::hasRole('company_admin'), date('Y-m-d'), date('Y-m-d')]
        ) : [];
        $demographics = $hr ? $this->demographics() : [];
        $signals = 'SELECT e.id, e.legal_name,
                    COALESCE(a.minutes_28d,0) AS minutes_28d, COALESCE(a.late_28d,0) AS late_28d,
                    COALESCE(s.sick_days_90d,0) AS sick_days_90d,
                    ((COALESCE(a.minutes_28d,0) > 10080) + (COALESCE(a.late_28d,0) >= 3) + (COALESCE(s.sick_days_90d,0) >= 3)) AS risk_signals
             FROM employees e
             LEFT JOIN (SELECT employee_id, SUM(total_minutes) AS minutes_28d, SUM(late_arrival) AS late_28d FROM attendance_records WHERE deleted_at IS NULL AND attendance_date >= DATE_SUB(?, INTERVAL 28 DAY) GROUP BY employee_id) a ON a.employee_id = e.id
             LEFT JOIN (SELECT employee_id, SUM(total_days) AS sick_days_90d FROM sickness_records WHERE start_date >= DATE_SUB(?, INTERVAL 90 DAY) GROUP BY employee_id) s ON s.employee_id = e.id
             WHERE e.deleted_at IS NULL
             HAVING risk_signals > 0';
        $burnout = $hr ? Database::fetchAll($signals . ' ORDER BY risk_signals DESC, minutes_28d DESC, e.id LIMIT 100', [date('Y-m-d'), date('Y-m-d')]) : [];
        $summary['burnout_flags'] = $hr ? (int) Database::fetch("SELECT COUNT(*) AS total FROM ($signals) AS flagged", [date('Y-m-d'), date('Y-m-d')])['total'] : 0;
        $this->render('reports/index', compact('summary', 'expiring', 'demographics', 'burnout', 'hr', 'payroll') + ['title' => 'Reports']);
    }

    private function demographics(): array
    {
        $demographics = [
            'gender' => Database::fetchAll('SELECT COALESCE(NULLIF(gender,""),"Not recorded") AS label, COUNT(*) AS total FROM employee_personal_details epd INNER JOIN employees e ON e.id = epd.employee_id WHERE e.deleted_at IS NULL GROUP BY label ORDER BY total DESC'),
            'nationality' => Database::fetchAll('SELECT COALESCE(NULLIF(nationality,""),"Not recorded") AS label, COUNT(*) AS total FROM employee_immigration_details eid INNER JOIN employees e ON e.id = eid.employee_id WHERE e.deleted_at IS NULL GROUP BY label ORDER BY total DESC'),
            'employment_type' => Database::fetchAll('SELECT COALESCE(NULLIF(employment_type,""),"Not recorded") AS label, COUNT(*) AS total FROM employees WHERE deleted_at IS NULL GROUP BY label ORDER BY total DESC'),
        ];
        foreach ($demographics as $key => $groups) {
            $demographics[$key] = array_filter($groups, static fn ($g) => (int) $g['total'] >= 5);
        }
        return $demographics;
    }

    public function export(): void
    {
        $this->requirePermission('view_reports');
        if (!Auth::can('manage_employees') && !Auth::can('manage_payroll')) {
            $this->abort(403, 'Report exports are available to HR and payroll administrators.');
        }
        $type = Request::input('type', 'employees');
        if ($type === 'payroll') {
            if (!\App\Support\FeatureRegistry::enabled('payroll')) {
                $this->abort(403, 'Payroll is disabled.');
            }
            $this->requirePermission('manage_payroll');
            $rows = ExportService::batches('SELECT e.employee_number, e.legal_name, ps.gross_pay, ps.total_deductions, ps.net_pay, ps.status FROM payslips ps INNER JOIN employees e ON e.id = ps.employee_id ORDER BY ps.created_at DESC, ps.id DESC');
            ExportService::csv('payroll.csv', ['employee_number', 'legal_name', 'gross_pay', 'total_deductions', 'net_pay', 'status'], $rows);
        }
        if ($type === 'demographics') {
            $this->requirePermission('manage_employees');
            $rows = [];
            foreach ($this->demographics() as $field => $groups) {
                foreach ($groups as $group) {
                    $rows[] = ['field' => $field] + $group;
                }
            }
            ExportService::csv('workforce-demographics.csv', ['field', 'label', 'total'], $rows);
        }
        if ($type === 'burnout') {
            $this->requirePermission('manage_employees');
            $rows = ExportService::batches(
                'SELECT e.employee_number, e.legal_name, COALESCE(a.minutes_28d,0) AS minutes_28d, COALESCE(a.late_28d,0) AS late_28d, COALESCE(s.sick_days_90d,0) AS sick_days_90d
                 FROM employees e
                 LEFT JOIN (SELECT employee_id, SUM(total_minutes) AS minutes_28d, SUM(late_arrival) AS late_28d FROM attendance_records WHERE deleted_at IS NULL AND attendance_date >= DATE_SUB(?, INTERVAL 28 DAY) GROUP BY employee_id) a ON a.employee_id = e.id
                 LEFT JOIN (SELECT employee_id, SUM(total_days) AS sick_days_90d FROM sickness_records WHERE start_date >= DATE_SUB(?, INTERVAL 90 DAY) GROUP BY employee_id) s ON s.employee_id = e.id
                 WHERE e.deleted_at IS NULL ORDER BY e.legal_name, e.id', [date('Y-m-d'), date('Y-m-d')]
            );
            ExportService::csv('burnout-indicators.csv', ['employee_number', 'legal_name', 'minutes_28d', 'late_28d', 'sick_days_90d'], $rows);
        }
        $rows = ExportService::batches('SELECT employee_number, legal_name, work_email, employment_status, joining_date FROM employees WHERE deleted_at IS NULL ORDER BY legal_name, id');
        ExportService::csv('employees.csv', ['employee_number', 'legal_name', 'work_email', 'employment_status', 'joining_date'], $rows);
    }
}
