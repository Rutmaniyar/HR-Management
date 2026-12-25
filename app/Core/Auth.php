<?php

namespace App\Core;

final class Auth
{
    private static ?array $cachedUser = null;
    private static ?array $cachedRoles = null;
    private static ?array $cachedPermissions = null;

    public static function attempt(string $email, string $password): bool
    {
        $email = strtolower(trim($email));
        self::pruneAttempts();

        if (!self::allowAttempt($email)) {
            return false;
        }
        $user = Database::fetch('SELECT id, email, password_hash, auth_version FROM users WHERE email = ? AND status = "active" AND deleted_at IS NULL LIMIT 1', [$email]);
        $valid = password_verify($password, $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        self::recordAttempt($email, $user && $valid);
        if (!$user || !$valid) {
            return false;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::query('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ? AND auth_version = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id'], $user['auth_version']]);
        }

        if (\App\Services\AccountSecurity::enrolled($user['id'])) {
            self::resetIdentity();
            $_SESSION['challenge'] = ['id' => $user['id'], 'email' => $email, 'version' => $user['auth_version'], 'until' => time() + 300, 'tries' => 5];
            return false;
        }
        self::signIn($user);
        return true;
    }

    private static function resetIdentity(): void
    {
        session_regenerate_id(true);
        $_SESSION = array_intersect_key($_SESSION, array_flip(['_fingerprint', '_last_activity', '_created']));
        self::$cachedUser = null;
        self::$cachedPermissions = null;
        self::$cachedRoles = null;
    }

    private static function signIn(array $user): void
    {
        self::resetIdentity();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['auth_version'] = (int) $user['auth_version'];
        Database::query('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
    }

    public static function verifyChallenge(string $code): bool
    {
        $pending = $_SESSION['challenge'] ?? [];
        if (($pending['until'] ?? 0) <= time() || $pending['tries'] < 1 || !self::allowAttempt($pending['email'])) {
            unset($_SESSION['challenge']);
            return false;
        }
        --$_SESSION['challenge']['tries'];
        $verified = Database::transaction(function () use ($pending, $code) {
            $user = Database::fetch('SELECT id, email, auth_version FROM users WHERE id = ? AND email = ? AND auth_version = ? AND status = "active" AND deleted_at IS NULL FOR UPDATE',
                [$pending['id'], $pending['email'], $pending['version']]);
            if (!$user) {
                return null;
            }
            $method = \App\Services\AccountSecurity::consume($user['id'], $code);
            return $method ? [$user, $method] : null;
        });
        self::recordAttempt($pending['email'], $verified !== null);
        if (!$verified) {
            return false;
        }
        [$user, $method] = $verified;
        self::signIn($user);
        if ($method === 'recovery') {
            \App\Services\ActivityLogger::log(self::user()['employee_id'], 'recovery_code_used');
            Mailer::send($user['email'], 'Recovery code used', 'A single-use recovery code was used to sign in. If this was not you, contact your administrator immediately.');
        }
        return true;
    }

    public static function reauthenticate(array $user, string $password): bool
    {
        if (!self::allowAttempt($user['email'])) {
            return false;
        }
        $row = Database::fetch('SELECT password_hash FROM users WHERE id = ? AND auth_version = ?', [$user['id'], $user['auth_version']]);
        $valid = $row && password_verify($password, $row['password_hash']);
        self::recordAttempt($user['email'], $valid);
        return $valid;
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
            'SELECT u.id, u.name, u.email, u.status, u.email_verified_at, u.last_login_at, u.auth_version,
                    e.id AS employee_id, e.employee_number, e.legal_name, e.manager_id
             FROM users u
             LEFT JOIN employees e ON e.user_id = u.id AND e.deleted_at IS NULL
             WHERE u.id = ? AND u.status = "active" AND u.deleted_at IS NULL LIMIT 1',
            [$_SESSION['user_id']]
        );

        if (self::$cachedUser && (int) ($_SESSION['auth_version'] ?? 0) !== (int) self::$cachedUser['auth_version']) {
            self::logout();
            self::$cachedUser = null;
        }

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

        if (self::$cachedRoles !== null) {
            return self::$cachedRoles;
        }
        $rows = Database::fetchAll(
            'SELECT r.slug FROM roles r INNER JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ?',
            [$user['id']]
        );
        return self::$cachedRoles = array_column($rows, 'slug');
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

    public static function allowAttempt(string $email): bool
    {
        if (strlen($email) > 190 || $email === '') {
            return false;
        }
        $ip = Request::ip();
        $counts = Database::fetch(
            'SELECT SUM(email = ?) AS account_total, SUM(ip_address = ?) AS ip_total,
                    SUM(email = ? AND ip_address = ?) AS pair_total,
                    SUM(email = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)) AS recent_account,
                    SUM(ip_address = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)) AS recent_ip
             FROM login_attempts WHERE success = 0 AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
             AND (email = ? OR ip_address = ?)',
            [$email, $ip, $email, $ip, $email, $ip, $email, $ip]
        );
        return (int) $counts['recent_account'] < 5 && (int) $counts['recent_ip'] < 20
            && (int) $counts['pair_total'] < 8 && (int) $counts['account_total'] < 12 && (int) $counts['ip_total'] < 80;
    }

    public static function recordAttempt(string $email, bool $success): void
    {
        Database::query('INSERT INTO login_attempts (email, ip_address, success, attempted_at) VALUES (?, ?, ?, NOW())',
            [$email, Request::ip(), (int) $success]);
    }

    private static function pruneAttempts(): void
    {
        Database::query('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}
