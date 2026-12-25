<?php

namespace App\Policies;

use App\Core\Auth;
use App\Support\FeatureRegistry;

final class EmployeePolicy
{
    public static function canAccess(array $employee): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        if (Auth::can('manage_employees') || Auth::can('manage_payroll')) {
            return true;
        }

        $employeeId = (int) ($user['employee_id'] ?? 0);
        return $employeeId > 0 && ($employeeId === (int) $employee['id']
            || $employeeId === (int) ($employee['manager_id'] ?? 0));
    }

    public static function canViewSensitivePersonal(int $employeeId): bool
    {
        return Auth::can('manage_employees') || self::isOwnEmployee($employeeId);
    }

    public static function canViewPayrollDetails(int $employeeId): bool
    {
        return Auth::can('manage_payroll') || self::isOwnEmployee($employeeId);
    }

    public static function canViewActivityLog(): bool
    {
        return FeatureRegistry::enabled('activity_logs') && Auth::can('view_activity_logs');
    }

    public static function isOwnEmployee(int $employeeId): bool
    {
        return (int) (Auth::user()['employee_id'] ?? 0) === $employeeId;
    }
}
