<?php

namespace App\Services;

use App\Core\Database;

final class PayrollService
{
    public static function createPeriod(array $data, int $createdBy): int
    {
        return Database::transaction(function () use ($data, $createdBy): int {
            $periodId = Database::insert(
                'INSERT INTO payroll_periods (name, start_date, end_date, pay_date, status, created_at, updated_at) VALUES (?, ?, ?, ?, "open", NOW(), NOW())',
                [$data['name'] ?? null, $data['start_date'] ?? null, $data['end_date'] ?? null, $data['pay_date'] ?? null]
            );

            ActivityLogger::log(null, 'payroll_period_created', 'payroll_period_id', null, $periodId, 'Created by user #' . $createdBy);

            return $periodId;
        });
    }

    public static function run(int $periodId, int $createdBy): int
    {
        return Database::transaction(function () use ($periodId, $createdBy): int {
            $runId = Database::insert(
                'INSERT INTO payroll_runs (payroll_period_id, status, created_by, created_at, updated_at)
                 VALUES (?, "draft", ?, NOW(), NOW())',
                [$periodId, $createdBy]
            );

            $assignments = Database::fetchAll(
                'SELECT ess.employee_id, ess.base_salary, e.legal_name
                 FROM employee_salary_structures ess
                 INNER JOIN employees e ON e.id = ess.employee_id
                 WHERE ess.status = "active" AND e.deleted_at IS NULL'
            );

            foreach ($assignments as $assignment) {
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

            return $runId;
        });
    }
}
