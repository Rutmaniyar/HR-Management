<?php

namespace App\Core;

final class Auth
{
    private static ?array $cachedUser = null;
    private static ?array $cachedPermissions = null;

    public static function attempt(string $email, string $password): bool
    {
        $email = strtolower(trim($email));
        self::pruneAttempts();

        if (self::tooManyAttempts($email)) {
            return false;
        }

        $user = Database::fetch('SELECT id, email, password_hash FROM users WHERE email = ? AND status = "active" AND deleted_at IS NULL LIMIT 1', [$email]);
        $ok = $user && password_verify($password, $user['password_hash']);

        Database::query(
            'INSERT INTO login_attempts (email, ip_address, success, attempted_at) VALUES (?, ?, ?, NOW())',
            [$email, Request::ip(), $ok ? 1 : 0]
        );

        if (!$ok) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::query('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        self::$cachedUser = null;
        self::$cachedPermissions = null;
        Database::query('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        return true;
    }

    public static function check(): bool
    {
        return isset($_SESSION['user_id']) && self::user() !== null;
    }

    public static function user(): ?array
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }

        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        self::$cachedUser = Database::fetch(
            'SELECT u.id, u.name, u.email, u.status, u.email_verified_at, u.last_login_at,
                    e.id AS employee_id, e.employee_number, e.legal_name, e.manager_id
             FROM users u
             LEFT JOIN employees e ON e.user_id = u.id AND e.deleted_at IS NULL
             WHERE u.id = ? AND u.status = "active" AND u.deleted_at IS NULL LIMIT 1',
            [$_SESSION['user_id']]
        );

        return self::$cachedUser;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }

        $permissions = self::permissions();
        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    public static function permissions(): array
    {
        if (self::$cachedPermissions !== null) {
            return self::$cachedPermissions;
        }

        $user = self::user();
        if (!$user) {
            return [];
        }

        $roles = self::roles();

        foreach ($roles as $role) {
            if ($role === 'company_admin') {
                return self::$cachedPermissions = ['*'];
            }
        }

        $rows = Database::fetchAll(
            'SELECT DISTINCT p.slug
             FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             INNER JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = ?',
            [$user['id']]
        );

        return self::$cachedPermissions = array_column($rows, 'slug');
    }

    public static function roles(): array
    {
        $user = self::user();
        if (!$user) {
            return [];
        }

        $rows = Database::fetchAll(
            'SELECT r.slug FROM roles r INNER JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ?',
            [$user['id']]
        );
        return array_column($rows, 'slug');
    }

    public static function hasRole(string $role): bool
    {
        return in_array($role, self::roles(), true);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    private static function tooManyAttempts(string $email): bool
    {
        $row = Database::fetch(
            'SELECT COUNT(*) AS attempts
             FROM login_attempts
             WHERE email = ? AND ip_address = ? AND success = 0 AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$email, Request::ip()]
        );
        return (int) ($row['attempts'] ?? 0) >= 8;
    }

    private static function pruneAttempts(): void
    {
        Database::query('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}
