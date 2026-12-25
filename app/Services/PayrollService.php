<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;

final class PayrollService
{
    public static function createPeriod(array $data, int $createdBy): int
    {
        $name = is_scalar($data['name'] ?? null) ? trim((string) $data['name']) : '';
        $start = is_scalar($data['start_date'] ?? null) ? trim((string) $data['start_date']) : '';
        $end = is_scalar($data['end_date'] ?? null) ? trim((string) $data['end_date']) : '';
        $payDate = is_scalar($data['pay_date'] ?? null) ? trim((string) $data['pay_date']) : '';
        if ($name === '' || mb_strlen($name) > 160) {
            throw new \InvalidArgumentException('Name is required and must be 160 characters or fewer.');
        }
        if (!Validator::date($start) || !Validator::date($end) || $end < $start) {
            throw new \InvalidArgumentException('Enter a valid date range with the end on or after the start.');
        }
        if ($payDate !== '' && !Validator::date($payDate)) {
            throw new \InvalidArgumentException('Enter a valid pay date.');
        }

        return Database::transaction(function () use ($name, $start, $end, $payDate, $createdBy): int {
            $periodId = Database::insert(
                'INSERT INTO payroll_periods (name, start_date, end_date, pay_date, status, created_at, updated_at) VALUES (?, ?, ?, ?, "open", NOW(), NOW())',
                [$name, $start, $end, $payDate ?: null]
            );

            ActivityLogger::log(null, 'payroll_period_created', 'payroll_period_id', null, $periodId, 'Created by user #' . $createdBy);

            return $periodId;
        });
    }

    public static function run(int $periodId, int $createdBy): int
    {
        return Database::transaction(function () use ($periodId, $createdBy): int {
            $period = Database::fetch('SELECT * FROM payroll_periods WHERE id = ? FOR UPDATE', [$periodId]);
            if (!$period) {
                throw new \InvalidArgumentException('Select a valid payroll period.');
            }
            if ($period['status'] !== 'open') {
                throw new \InvalidArgumentException('This payroll period is no longer open.');
            }
            if (Database::fetch('SELECT id FROM payroll_runs WHERE payroll_period_id = ? AND status != "cancelled" LIMIT 1', [$periodId])) {
                throw new \InvalidArgumentException('Payroll has already been generated for this period.');
            }

            $assignments = Database::fetchAll(
                'SELECT ess.employee_id, ess.base_salary, e.legal_name
                 FROM employee_salary_structures ess
                 INNER JOIN employees e ON e.id = ess.employee_id
                 WHERE ess.status = "active" AND e.deleted_at IS NULL
                   AND ess.effective_from <= ?
                   AND (ess.effective_to IS NULL OR ess.effective_to >= ?)
                 ORDER BY ess.employee_id, ess.effective_from DESC, ess.id DESC',
                [$period['end_date'], $period['start_date']]
            );
            if (!$assignments) {
                throw new \InvalidArgumentException('No active salary assignments cover this payroll period.');
            }

            $runId = Database::insert(
                'INSERT INTO payroll_runs (payroll_period_id, status, created_by, created_at, updated_at)
                 VALUES (?, "draft", ?, NOW(), NOW())',
                [$periodId, $createdBy]
            );

            $processed = [];
            foreach ($assignments as $assignment) {
                if (isset($processed[$assignment['employee_id']])) {
                    continue;
                }
                $processed[$assignment['employee_id']] = true;
                $gross = (float) $assignment['base_salary'];
                $deductions = 0.0;
                $net = $gross - $deductions;
                $payslipId = Database::insert(
                    'INSERT INTO payslips
                     (payroll_run_id, employee_id, gross_pay, total_deductions, net_pay, status, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, "draft", NOW(), NOW())',
                    [$runId, $assignment['employee_id'], $gross, $deductions, $net]
                );
                Database::query(
                    'INSERT INTO payslip_items (payslip_id, type, label, amount, created_at)
                     VALUES (?, "earning", "Base Salary", ?, NOW())',
                    [$payslipId, $gross]
                );
                ActivityLogger::log((int) $assignment['employee_id'], 'payslip_generated', 'net_pay', null, $net, 'Payroll run #' . $runId);
            }

            Database::query('UPDATE payroll_periods SET status = "processing", updated_at = NOW() WHERE id = ?', [$periodId]);

            return $runId;
        });
    }

    public static function dualControl(bool $lock = false): bool
    {
        $policy = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "payroll_dual_control"' . ($lock ? ' FOR UPDATE' : ''));
        return $policy && $policy['setting_value'] !== '0';
    }

    public static function setPolicy(bool $dual, string $reason): void
    {
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw new \InvalidArgumentException('Provide an approval reason of up to 300 characters.');
        }
        Database::transaction(function () use ($dual, $reason): void {
            $before = self::dualControl(true);
            Database::query('INSERT INTO system_settings (setting_key, setting_value) VALUES ("payroll_dual_control", ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [(int) $dual]);
            ActivityLogger::log(null, 'payroll_policy_changed', 'dual_control', (int) $before, (int) $dual, $reason);
        });
    }

    public static function publish(int $runId, int $approvedBy): void
    {
        Database::transaction(function () use ($runId, $approvedBy): void {
            $run = Database::fetch('SELECT id, payroll_period_id, status, created_by FROM payroll_runs WHERE id = ? FOR UPDATE', [$runId]);
            if (!$run || $run['status'] !== 'draft') {
                throw new \InvalidArgumentException('Select a draft payroll run to publish.');
            }
            $dual = self::dualControl(true);
            if ($dual && (!$run['created_by'] || (int) $run['created_by'] === $approvedBy)) {
                throw new \InvalidArgumentException('A different payroll officer must publish this draft.');
            }
            $slips = Database::fetch('SELECT COUNT(*) AS total, SUM(status <> "draft") AS non_draft, SUM(gross_pay - total_deductions <> net_pay) AS errors FROM payslips WHERE payroll_run_id = ?', [$runId]);
            if ((int) $slips['errors'] > 0) {
                throw new \InvalidArgumentException('Gross pay less deductions must match net pay for every payslip.');
            }
            if ((int) $slips['total'] === 0 || (int) $slips['non_draft'] !== 0) {
                throw new \InvalidArgumentException('This run has no complete set of draft payslips to publish.');
            }

            Database::query('UPDATE payslips SET status = "published", published_at = NOW(), updated_at = NOW() WHERE payroll_run_id = ?', [$runId]);
            Database::query('UPDATE payroll_runs SET status = "approved", approved_by = ?, approved_at = NOW(), updated_at = NOW() WHERE id = ?', [$approvedBy, $runId]);
            Database::query('UPDATE payroll_periods SET status = "closed", updated_at = NOW() WHERE id = ?', [$run['payroll_period_id']]);
            ActivityLogger::log(null, 'payroll_run_published', 'payroll_run_id', null, $runId, $dual ? 'Dual approval' : 'Single operator permitted');
        });
    }
}
