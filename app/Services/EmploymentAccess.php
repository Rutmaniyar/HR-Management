<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use InvalidArgumentException;

final class EmploymentAccess
{
    public const INACTIVE = ['resigned', 'terminated', 'inactive', 'suspended'];

    /** Call from the employment transaction so the account cannot outlive a failed change. */
    public static function offboard(int $employeeId, ?int $userId, string $status): void
    {
        if (!in_array($status, self::INACTIVE, true)) {
            throw new InvalidArgumentException('Choose a valid exit status.');
        }
        if ($userId) {
            if ($userId === (int) Auth::user()['id']) {
                throw new InvalidArgumentException('Another authorised administrator must complete your exit.');
            }
            $user = Database::fetch('SELECT email FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $admin = Database::fetch('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.slug="company_admin"', [$userId]);
            if (!$user || ($admin && !Auth::hasRole('company_admin'))) {
                throw new InvalidArgumentException('A company administrator must review this account before exit.');
            }
            Database::query('UPDATE users SET status = "inactive", auth_version = auth_version + 1, updated_at = NOW() WHERE id = ?', [$userId]);
            Database::query('UPDATE api_tokens SET revoked_at = NOW() WHERE created_by = ? AND revoked_at IS NULL', [$userId]);
            Database::query('UPDATE password_resets SET used_at = NOW() WHERE email = ? AND used_at IS NULL', [$user['email']]);
            if ($status !== 'suspended') {
                Database::query('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
            }
            ActivityLogger::log($employeeId, 'employment_access_revoked', 'employment_status', null, $status);
        }
        ReviewQueue::handover($employeeId, $userId);
    }

    public static function checkManager(int $employeeId, ?int $managerId): void
    {
        $seen = [$employeeId => true];
        while ($managerId !== null) {
            if (isset($seen[$managerId])) {
                throw new InvalidArgumentException('Choose a manager outside this employee’s reporting line.');
            }
            $manager = Database::fetch(
                'SELECT manager_id FROM employees WHERE id = ? AND deleted_at IS NULL AND employment_status IN ("active","probation","onboarding") FOR UPDATE',
                [$managerId]
            );
            if (!$manager) {
                throw new InvalidArgumentException('Choose an available manager.');
            }
            $seen[$managerId] = true;
            $managerId = $manager['manager_id'] === null ? null : (int) $manager['manager_id'];
        }
    }
}
