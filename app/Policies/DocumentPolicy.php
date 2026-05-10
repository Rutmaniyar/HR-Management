<?php

namespace App\Policies;

use App\Core\Auth;

final class DocumentPolicy
{
    private const VISIBILITIES = ['employee', 'manager', 'hr_admin', 'payroll', 'admin_only'];

    public static function allowedUploadVisibilities(): array
    {
        if (Auth::hasRole('company_admin')) {
            return self::VISIBILITIES;
        }

        if (Auth::can('manage_documents') || Auth::can('manage_employees')) {
            return ['employee', 'manager', 'hr_admin', 'payroll'];
        }

        if (Auth::can('manage_payroll')) {
            return ['employee', 'payroll'];
        }

        if (Auth::can('view_employees')) {
            return ['employee', 'manager'];
        }

        return ['employee'];
    }

    public static function normalizeVisibility(?string $visibility): string
    {
        $visibility = in_array($visibility, self::VISIBILITIES, true) ? $visibility : 'employee';
        $allowed = self::allowedUploadVisibilities();

        return in_array($visibility, $allowed, true) ? $visibility : $allowed[0];
    }

    public static function visibilityFilterSql(string $documentAlias = 'd', string $employeeAlias = 'e'): array
    {
        if (Auth::hasRole('company_admin')) {
            return ['1 = 1', []];
        }

        $clauses = [];
        $params = [];
        $user = Auth::user();
        $employeeId = (int) ($user['employee_id'] ?? 0);

        if (Auth::can('manage_documents') || Auth::can('manage_employees')) {
            $clauses[] = "{$documentAlias}.visibility IN ('employee','manager','hr_admin','payroll')";
        }

        if (Auth::can('manage_payroll')) {
            $clauses[] = "{$documentAlias}.visibility = 'payroll'";
        }

        if ($employeeId > 0) {
            $clauses[] = "({$documentAlias}.employee_id = ? AND {$documentAlias}.visibility = 'employee')";
            $params[] = $employeeId;
            $clauses[] = "({$employeeAlias}.manager_id = ? AND {$documentAlias}.visibility = 'manager')";
            $params[] = $employeeId;
        }

        if (!$clauses) {
            return ['1 = 0', []];
        }

        return ['(' . implode(' OR ', $clauses) . ')', $params];
    }

    public static function canView(array $document): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        $visibility = $document['visibility'] ?? 'hr_admin';
        if (!in_array($visibility, self::VISIBILITIES, true)) {
            $visibility = 'hr_admin';
        }

        if (Auth::hasRole('company_admin')) {
            return true;
        }

        if ($visibility === 'admin_only') {
            return false;
        }

        if ((Auth::can('manage_documents') || Auth::can('manage_employees'))
            && in_array($visibility, ['employee', 'manager', 'hr_admin', 'payroll'], true)
        ) {
            return true;
        }

        if ($visibility === 'payroll' && Auth::can('manage_payroll')) {
            return true;
        }

        $employeeId = (int) ($user['employee_id'] ?? 0);
        if ($employeeId <= 0) {
            return false;
        }

        if ($visibility === 'employee' && (int) $document['employee_id'] === $employeeId) {
            return true;
        }

        return $visibility === 'manager' && (int) ($document['manager_id'] ?? 0) === $employeeId;
    }
}
