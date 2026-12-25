<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Encryption;
use App\Core\Mailer;
use OTPHP\TOTP;
use DomainException;

final class AccountSecurity
{
    public static function enrolled(int $id): bool
    {
        return Database::fetch('SELECT user_id FROM account_factors WHERE user_id = ?', [$id]) !== null;
    }

    public static function matchStep(string $secret, string $code, int $now, int $last): ?int
    {
        if (!preg_match('/^\d{6}$/D', $code)) {
            return null;
        }
        $totp = TOTP::create($secret);
        $step = intdiv($now, 30);
        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if ($candidate > $last && hash_equals($totp->at($candidate * 30), $code)) {
                return $candidate;
            }
        }
        return null;
    }

    // Called inside a transaction. A concurrent request cannot reuse a consumed code.
    public static function consume(int $id, string $code): ?string
    {
        $factor = Database::fetch('SELECT * FROM account_factors WHERE user_id = ? FOR UPDATE', [$id]);
        if (!$factor) {
            return null;
        }
        $step = self::matchStep(Encryption::decrypt($factor['secret_ciphertext']), $code, time(), (int) $factor['last_step']);
        if ($step !== null) {
            Database::query('UPDATE account_factors SET last_step = ? WHERE user_id = ?', [$step, $id]);
            return 'authenticator';
        }
        $hashes = json_decode($factor['recovery_hashes'], true, 512, JSON_THROW_ON_ERROR);
        $key = array_search(hash('sha256', strtolower($code)), $hashes, true);
        if ($key === false) {
            return null;
        }
        unset($hashes[$key]);
        Database::query('UPDATE account_factors SET recovery_hashes = ? WHERE user_id = ?', [json_encode(array_values($hashes)), $id]);
        return 'recovery';
    }

    public static function startSetup(array $user, string $existing): void
    {
        self::verifyExisting($user, $existing);
        $_SESSION['setup'] = [
            'secret' => Encryption::encrypt(TOTP::create()->getSecret()),
            'until' => time() + 600,
            'tries' => 5,
        ];
    }

    private static function verifyExisting(array $user, string $code): void
    {
        if (!self::enrolled($user['id'])) {
            return;
        }
        if (!Auth::allowAttempt($user['email'])) {
            throw new DomainException('Please wait before trying again.');
        }
        $method = Database::transaction(fn () => self::consume($user['id'], $code));
        Auth::recordAttempt($user['email'], $method !== null);
        if (!$method) {
            throw new DomainException('Enter a fresh authenticator code or an unused recovery code.');
        }
        if ($method === 'recovery') {
            ActivityLogger::log($user['employee_id'], 'recovery_code_used');
        }
    }

    public static function finishSetup(array $user, string $code): void
    {
        $pending = $_SESSION['setup'] ?? [];
        if (($pending['until'] ?? 0) <= time() || $pending['tries'] < 1) {
            unset($_SESSION['setup']);
            throw new DomainException('Start authenticator setup again.');
        }
        --$_SESSION['setup']['tries'];
        $step = self::matchStep(Encryption::decrypt($pending['secret']), $code, time(), 0);
        if (!$step) {
            throw new DomainException('Enter a fresh six-digit code from your new authenticator.');
        }
        $codes = array_map(fn () => bin2hex(random_bytes(10)), range(1, 8));
        $hashes = json_encode(array_map(fn ($value) => hash('sha256', $value), $codes));
        self::commitChange($user, function () use ($user, $pending, $step, $hashes) {
            Database::query('DELETE FROM account_factors WHERE user_id = ?', [$user['id']]);
            Database::query('INSERT INTO account_factors (user_id, secret_ciphertext, recovery_hashes, last_step) VALUES (?, ?, ?, ?)',
                [$user['id'], $pending['secret'], $hashes, $step]);
            ActivityLogger::log($user['employee_id'], 'authenticator_configured');
        });
        $_SESSION['recovery_once'] = $codes;
        Mailer::send($user['email'], 'Authenticator updated', 'An authenticator was set up on your account. If this was not you, contact your administrator immediately.');
    }

    public static function requestEmail(array $user, string $email, string $code): void
    {
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !strcasecmp($user['email'], $email)) {
            throw new DomainException('Enter a different, valid email address.');
        }
        if (($_SESSION['email_sent_at'] ?? 0) > time() - 60) {
            throw new DomainException('Wait one minute before requesting more codes.');
        }
        self::verifyExisting($user, $code);
        unset($_SESSION['pending_email']);
        $_SESSION['email_sent_at'] = time();
        $old = bin2hex(random_bytes(6));
        $new = bin2hex(random_bytes(6));
        $notice = ' Enter this code only on your own profile within 15 minutes. Do not share it. If you did not request this, contact your administrator.';
        if (!Mailer::send($user['email'], 'Confirm a sign-in email change', "Request to change your sign-in address to $email. Current mailbox code: $old." . $notice)
            || !Mailer::send($email, 'Verify your new sign-in address', "New mailbox code: $new." . $notice)) {
            throw new DomainException('Both messages must be delivered. Check your address or ask your administrator to check mail delivery.');
        }
        $_SESSION['pending_email'] = [
            'email' => $email, 'old' => hash('sha256', $old), 'new' => hash('sha256', $new),
            'until' => time() + 900, 'tries' => 5,
        ];
        ActivityLogger::log($user['employee_id'], 'email_change_requested');
    }

    public static function confirmEmail(array $user, string $old, string $new): void
    {
        $pending = $_SESSION['pending_email'] ?? [];
        if (($pending['until'] ?? 0) <= time() || $pending['tries'] < 1) {
            unset($_SESSION['pending_email']);
            throw new DomainException('Request a new pair of email codes.');
        }
        --$_SESSION['pending_email']['tries'];
        if (!hash_equals($pending['old'], hash('sha256', $old)) || !hash_equals($pending['new'], hash('sha256', $new))) {
            throw new DomainException('Check both email codes and try again.');
        }
        $email = $pending['email'];
        try {
            self::commitChange($user, function () use ($user, $email) {
                Database::query('UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?', [$email, $user['id']]);
                Database::query('UPDATE password_resets SET used_at = NOW() WHERE email = ? AND used_at IS NULL', [$email]);
                ActivityLogger::log($user['employee_id'], 'sign_in_email_changed');
            });
        } catch (\PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
            unset($_SESSION['pending_email']);
            throw new DomainException('That sign-in address is unavailable. Choose a different address.');
        }
        Mailer::send($user['email'], 'Sign-in email changed', 'Your sign-in email changed. Contact your administrator immediately if you did not request this.');
    }

    public static function commitChange(array $user, callable $change): void
    {
        Database::transaction(function () use ($user, $change) {
            $updated = Database::query('UPDATE users SET auth_version = auth_version + 1, updated_at = NOW()
                WHERE id = ? AND auth_version = ? AND email = ? AND status = "active" AND deleted_at IS NULL',
                [$user['id'], $user['auth_version'], $user['email']]);
            if ($updated->rowCount() !== 1) {
                throw new DomainException('Your account changed. Sign in again.');
            }
            Database::query('UPDATE password_resets SET used_at = NOW() WHERE email = ? AND used_at IS NULL', [$user['email']]);
            $change();
        });
        session_regenerate_id(true);
        $_SESSION['auth_version'] = (int) $user['auth_version'] + 1;
        unset($_SESSION['pending_email'], $_SESSION['setup'], $_SESSION['_csrf']);
    }
}
