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
        $dual = PayrollService::dualControl();
        $periods = Database::fetchAll('SELECT * FROM payroll_periods ORDER BY start_date DESC');
        $openPeriods = array_values(array_filter($periods, static fn (array $period): bool => $period['status'] === 'open'));
        $runs = Database::fetchAll(
            'SELECT pr.*, pp.name AS period_name, u.name AS creator,
                    totals.people, totals.gross, totals.deductions, totals.net,
                    CASE WHEN pr.status = "draft" THEN (
                        SELECT COUNT(*) FROM employees e WHERE e.deleted_at IS NULL AND e.employment_status = "active"
                        AND e.joining_date <= pp.end_date AND NOT EXISTS (
                            SELECT 1 FROM payslips p WHERE p.employee_id = e.id AND p.payroll_run_id = pr.id
                        )
                    ) ELSE NULL END AS missing
             FROM payroll_runs pr
             INNER JOIN payroll_periods pp ON pp.id = pr.payroll_period_id
             LEFT JOIN users u ON u.id = pr.created_by
             LEFT JOIN (
                 SELECT payroll_run_id, COUNT(*) people, SUM(gross_pay) gross, SUM(total_deductions) deductions, SUM(net_pay) net
                 FROM payslips GROUP BY payroll_run_id
             ) totals ON totals.payroll_run_id = pr.id
             ORDER BY pp.end_date DESC, pr.id DESC'
        );
        $payslips = Database::fetchAll(
            'SELECT ps.*, e.legal_name, pp.name AS period_name
             FROM payslips ps
             INNER JOIN payroll_runs pr ON pr.id = ps.payroll_run_id
             INNER JOIN payroll_periods pp ON pp.id = pr.payroll_period_id
             INNER JOIN employees e ON e.id = ps.employee_id
             ORDER BY ps.created_at DESC LIMIT 100'
        );
        $this->render('payroll/index', compact('dual', 'periods', 'openPeriods', 'runs', 'payslips') + ['title' => 'Payroll']);
    }

    public function storePeriod(): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        $user = Auth::user();
        try {
            PayrollService::createPeriod(Request::post(), (int) $user['id']);
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('payroll');
        } catch (\Throwable $exception) {
            app_log('Payroll period creation failed: ' . $exception->getMessage());
            flash('error', 'Payroll period could not be created. Its dates may already be in use.');
            redirect('payroll');
        }
        flash('success', 'Payroll period created.');
        redirect('payroll');
    }

    public function run(): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        $user = Auth::user();
        try {
            $runId = PayrollService::run((int) Request::input('payroll_period_id'), (int) $user['id']);
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('payroll');
        } catch (\Throwable $exception) {
            app_log('Payroll run failed: ' . $exception->getMessage());
            flash('error', 'Payroll could not be generated. No changes were saved.');
            redirect('payroll');
        }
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
        if (!$payslip) {
            $this->abort(404, 'That payslip could not be found.');
        }
        $user = Auth::user();
        if (!Auth::can('manage_payroll')) {
            if (!in_array($payslip['status'], ['published', 'paid'], true)) {
                $this->abort(404, 'That payslip is not available yet.');
            }
            if ((int) ($user['employee_id'] ?? 0) !== (int) $payslip['employee_id']) {
                $this->abort(403, 'You can only open payslips issued to your own employee record.');
            }
        }
        $items = Database::fetchAll('SELECT * FROM payslip_items WHERE payslip_id = ? ORDER BY type, id', [(int) $id]);
        $this->render('payroll/payslip', compact('payslip', 'items') + ['title' => 'Payslip']);
    }

    public function approvalPolicy(): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        if (!Auth::hasRole('company_admin')) {
            $this->abort(403, 'Only a company administrator may change approval policy.');
        }
        try {
            $mode = Request::input('mode');
            if (!in_array($mode, ['dual', 'single'], true)) {
                throw new \InvalidArgumentException('Choose an approval policy.');
            }
            PayrollService::setPolicy($mode === 'dual', trim((string) Request::input('reason')));
            flash('success', 'Payroll approval policy saved and logged.');
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
        }
        redirect('payroll');
    }

    public function publish(): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        try {
            PayrollService::publish((int) Request::input('payroll_run_id'), (int) Auth::user()['id']);
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('payroll');
        } catch (\Throwable $exception) {
            app_log('Payroll publication failed: ' . $exception->getMessage());
            flash('error', 'Payroll could not be published. No changes were saved.');
            redirect('payroll');
        }
        flash('success', 'Payroll run published. Its payslips are now available to employees.');
        redirect('payroll');
    }
}
