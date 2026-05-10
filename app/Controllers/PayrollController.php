<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Services\PayrollService;

final class PayrollController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('manage_payroll');
        $periods = Database::fetchAll('SELECT * FROM payroll_periods ORDER BY start_date DESC');
        $runs = Database::fetchAll(
            'SELECT pr.*, pp.name AS period_name, u.name AS creator
             FROM payroll_runs pr
             INNER JOIN payroll_periods pp ON pp.id = pr.payroll_period_id
             LEFT JOIN users u ON u.id = pr.created_by
             ORDER BY pr.created_at DESC'
        );
        $payslips = Database::fetchAll(
            'SELECT ps.*, e.legal_name, pp.name AS period_name
             FROM payslips ps
             INNER JOIN payroll_runs pr ON pr.id = ps.payroll_run_id
             INNER JOIN payroll_periods pp ON pp.id = pr.payroll_period_id
             INNER JOIN employees e ON e.id = ps.employee_id
             ORDER BY ps.created_at DESC LIMIT 100'
        );
        $this->render('payroll/index', compact('periods', 'runs', 'payslips') + ['title' => 'Payroll']);
    }

    public function storePeriod(): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        $user = Auth::user();
        PayrollService::createPeriod(Request::post(), (int) $user['id']);
        flash('success', 'Payroll period created.');
        redirect('payroll');
    }

    public function run(): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        $user = Auth::user();
        $runId = PayrollService::run((int) Request::input('payroll_period_id'), (int) $user['id']);
        flash('success', 'Payroll run #' . $runId . ' generated.');
        redirect('payroll');
    }

    public function payslip(string $id): void
    {
        $this->requirePermission('view_payslips');
        $payslip = Database::fetch(
            'SELECT ps.*, e.legal_name, e.employee_number, pp.name AS period_name, pp.start_date, pp.end_date, pp.pay_date
             FROM payslips ps
             INNER JOIN employees e ON e.id = ps.employee_id
             INNER JOIN payroll_runs pr ON pr.id = ps.payroll_run_id
             INNER JOIN payroll_periods pp ON pp.id = pr.payroll_period_id
             WHERE ps.id = ?',
            [(int) $id]
        );
        $items = Database::fetchAll('SELECT * FROM payslip_items WHERE payslip_id = ? ORDER BY type, id', [(int) $id]);
        if (!$payslip) {
            http_response_code(404);
            exit('Payslip not found.');
        }
        $user = Auth::user();
        if (!Auth::can('manage_payroll') && (int) ($user['employee_id'] ?? 0) !== (int) $payslip['employee_id']) {
            http_response_code(403);
            exit('Forbidden');
        }
        $this->render('payroll/payslip', compact('payslip', 'items') + ['title' => 'Payslip']);
    }
}
