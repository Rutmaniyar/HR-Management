<?php

namespace App\Controllers;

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
            http_response_code(403);
            exit('Forbidden');
        }
        $summary = [
            'employees' => Database::fetch('SELECT COUNT(*) AS total FROM employees WHERE deleted_at IS NULL')['total'] ?? 0,
            'active' => Database::fetch('SELECT COUNT(*) AS total FROM employees WHERE employment_status = "active" AND deleted_at IS NULL')['total'] ?? 0,
            'late_month' => Database::fetch('SELECT COUNT(*) AS total FROM attendance_records WHERE late_arrival = 1 AND attendance_date >= DATE_FORMAT(CURDATE(), "%Y-%m-01")')['total'] ?? 0,
            'payroll_net' => Database::fetch('SELECT COALESCE(SUM(net_pay),0) AS total FROM payslips WHERE created_at >= DATE_FORMAT(CURDATE(), "%Y-%m-01")')['total'] ?? 0,
        ];
        $expiring = Database::fetchAll(
            'SELECT e.legal_name, dt.name AS document_type, d.expiry_date
             FROM employee_documents d
             INNER JOIN employees e ON e.id = d.employee_id
             INNER JOIN document_types dt ON dt.id = d.document_type_id
             WHERE d.deleted_at IS NULL AND d.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)
             ORDER BY d.expiry_date ASC'
        );
        $this->render('reports/index', compact('summary', 'expiring') + ['title' => 'Reports']);
    }

    public function export(): void
    {
        $this->requirePermission('view_reports');
        if (!Auth::can('manage_employees') && !Auth::can('manage_payroll')) {
            http_response_code(403);
            exit('Forbidden');
        }
        $type = Request::input('type', 'employees');
        if ($type === 'payroll') {
            $rows = Database::fetchAll('SELECT e.employee_number, e.legal_name, ps.gross_pay, ps.total_deductions, ps.net_pay, ps.status FROM payslips ps INNER JOIN employees e ON e.id = ps.employee_id ORDER BY ps.created_at DESC');
            ExportService::csv('payroll.csv', ['employee_number', 'legal_name', 'gross_pay', 'total_deductions', 'net_pay', 'status'], $rows);
        }
        $rows = Database::fetchAll('SELECT employee_number, legal_name, work_email, employment_status, joining_date FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        ExportService::csv('employees.csv', ['employee_number', 'legal_name', 'work_email', 'employment_status', 'joining_date'], $rows);
    }
}
