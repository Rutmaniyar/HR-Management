<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\AccountSecurity;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect('dashboard');
        }
        $this->render('auth/login', ['title' => 'Login']);
    }

    public function login(): void
    {
        Csrf::requireValid();
        unset($_SESSION['challenge']);
        $email = (string) Request::input('email', '');
        $password = (string) Request::input('password', '');

        if (Auth::attempt($email, $password)) {
            flash('success', 'Signed in successfully.');
            redirect('dashboard');
        }

        if (isset($_SESSION['challenge'])) {
            redirect('login/verify');
        }
        flash('error', 'We could not sign you in. Check your email and password, or wait a few minutes before trying again.');
        redirect('login');
    }

    public function logout(): void
    {
        Csrf::requireValid();
        Auth::logout();
        redirect('login');
    }

    public function verifyLogin(): void
    {
        if (Request::method() === 'POST') {
            Csrf::requireValid();
            if (Auth::verifyChallenge(trim((string) ($_POST['code'] ?? '')))) {
                flash('success', 'Signed in successfully.');
                redirect('dashboard');
            }
            flash('error', 'The code was not accepted. Use a fresh code or sign in again.');
            redirect('login/verify');
        }
        if (($_SESSION['challenge']['until'] ?? 0) <= time() || $_SESSION['challenge']['tries'] < 1) {
            unset($_SESSION['challenge']);
            redirect('login');
        }
        $this->render('auth/verify', ['title' => 'Verify sign-in']);
    }

    public function profile(): void
    {
        $this->requireLogin();
        $user = Auth::user();
        foreach (['setup', 'pending_email'] as $key) {
            if (($_SESSION[$key]['until'] ?? 0) <= time() || $_SESSION[$key]['tries'] < 1) {
                unset($_SESSION[$key]);
            }
        }
        $codes = $_SESSION['recovery_once'] ?? [];
        unset($_SESSION['recovery_once']);
        $this->render('auth/profile', [
            'user' => $user, 'title' => 'Profile', 'codes' => $codes,
            'factor' => AccountSecurity::enrolled($user['id']),
            'setupKey' => \App\Core\Encryption::decrypt($_SESSION['setup']['secret'] ?? null),
            'pending' => $_SESSION['pending_email']['email'] ?? '',
        ]);
    }

    public function updateProfile(): void
    {
        $this->requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 160) {
            flash('error', 'Enter a display name of up to 160 characters.');
            redirect('profile');
        }
        Database::transaction(function () use ($user, $name) {
            Database::query('UPDATE users SET name = ?, updated_at = NOW() WHERE id = ?', [$name, $user['id']]);
            ActivityLogger::log($user['employee_id'], 'display_name_updated');
        });
        flash('success', 'Display name updated.');
        redirect('profile');
    }

    public function security(): void
    {
        $this->requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $action = $_POST['action'] ?? '';
        $code = trim((string) ($_POST['code'] ?? ''));
        try {
            if (in_array($action, ['email', 'setup'], true)
                && !Auth::reauthenticate($user, (string) ($_POST['current_password'] ?? ''))) {
                throw new \DomainException('Check your current password or wait before trying again.');
            }
            switch ($action) {
                case 'email':
                    AccountSecurity::requestEmail($user, strtolower(trim((string) ($_POST['new_email'] ?? ''))), $code);
                    flash('success', 'Check both inboxes. Enter the codes here within 15 minutes.');
                    break;
                case 'confirm_email':
                    AccountSecurity::confirmEmail($user, trim((string) ($_POST['old_code'] ?? '')), trim((string) ($_POST['new_code'] ?? '')));
                    flash('success', 'Sign-in email updated. Other sessions have ended.');
                    break;
                case 'cancel_email':
                    unset($_SESSION['pending_email']);
                    flash('success', 'Email change cancelled.');
                    break;
                case 'setup':
                    AccountSecurity::startSetup($user, $code);
                    break;
                case 'enable':
                    AccountSecurity::finishSetup($user, $code);
                    flash('success', 'Authenticator verified. Save your recovery codes now.');
                    break;
                case 'cancel_setup':
                    unset($_SESSION['setup']);
                    break;
                default:
                    throw new \DomainException('Choose an account action.');
            }
        } catch (\DomainException $e) {
            flash('error', $e->getMessage());
        }
        redirect('profile');
    }

    public function changePassword(): void
    {
        $this->requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        $new = (string) ($_POST['password'] ?? '');
        try {
            if (!Auth::reauthenticate($user, (string) ($_POST['current_password'] ?? ''))) {
                throw new \DomainException('Check your current password or wait before trying again.');
            }
            if (!Validator::strongPassword($new) || $new !== ($_POST['password_confirmation'] ?? null)) {
                throw new \DomainException('Check the password requirements and enter the same password twice.');
            }
            AccountSecurity::commitChange($user, function () use ($new, $user) {
                Database::query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
                ActivityLogger::log($user['employee_id'], 'password_changed');
            });
            flash('success', 'Password changed. Other sessions have ended.');
        } catch (\DomainException $e) {
            flash('error', $e->getMessage());
        }
        redirect('profile');
    }

    public function forgot(): void
    {
        $this->render('auth/password', ['mode' => 'forgot', 'title' => 'Password Reset']);
    }

    public function sendReset(): void
    {
        Csrf::requireValid();
        $email = strtolower(trim((string) Request::input('email', '')));
        $user = Database::fetch('SELECT id FROM users WHERE email = ? AND status = "active" AND deleted_at IS NULL', [$email]);

        if ($user) {
            $resetBase = absolute_url('password/reset');
            if ($resetBase === '') {
                app_log('Password reset was not sent: public URL is not configured.');
                flash('success', 'If an active account matches that email, a reset link will arrive shortly.');
                redirect('login');
            }
            $recent = Database::fetch(
                'SELECT COUNT(*) AS total FROM password_resets WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)',
                [$email]
            );
            if ((int) ($recent['total'] ?? 0) >= 3) {
                flash('success', 'If an active account matches that email, a reset link will arrive shortly.');
                redirect('login');
            }

            $token = bin2hex(random_bytes(32));
            Database::query(
                'INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())',
                [$email, hash('sha256', $token)]
            );
            $resetId = Database::connection()->lastInsertId();
            $resetUrl = $resetBase . '?email=' . urlencode($email) . '&token=' . urlencode($token);
            $sent = Mailer::send($email, 'Password reset', "Use this link to reset your password:\n\n" . $resetUrl . "\n\nThis link expires in 1 hour.");
            if (!$sent) {
                Database::query('DELETE FROM password_resets WHERE id = ?', [$resetId]);
                app_log('Password reset email delivery failed for user ID ' . $user['id'] . '.');
            }
        }

        flash('success', 'If an active account matches that email, a reset link will arrive shortly.');
        redirect('login');
    }

    public function reset(): void
    {
        $email = strtolower(trim((string) Request::input('email', '')));
        $token = (string) Request::input('token', '');
        $reset = $email !== '' && $token !== '' ? Database::fetch(
            'SELECT id FROM password_resets WHERE email = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [$email, hash('sha256', $token)]
        ) : null;
        if (!$reset) {
            $this->abort(404, 'This password reset link is invalid or has expired. Request a new link to continue.');
        }
        $this->render('auth/password', [
            'mode' => 'reset',
            'email' => $email,
            'token' => $token,
            'title' => 'Password Reset',
        ]);
    }

    public function performReset(): void
    {
        Csrf::requireValid();
        $email = strtolower(trim((string) Request::input('email', '')));
        $tokenHash = hash('sha256', (string) Request::input('token', ''));
        $password = (string) Request::input('password', '');

        $reset = Database::fetch(
            'SELECT id FROM password_resets WHERE email = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [$email, $tokenHash]
        );
        if (!$reset) {
            flash('error', 'This reset link is invalid or has expired. Request a new link to continue.');
            redirect('password/forgot');
        }
        if (!Validator::strongPassword($password) || $password !== Request::input('password_confirmation')) {
            flash('error', 'Check the password requirements and enter the same password twice.');
            redirect('password/reset?email=' . urlencode($email) . '&token=' . urlencode((string) Request::input('token', '')));
        }

        try {
            Database::transaction(function () use ($email, $password, $tokenHash): void {
                $reset = Database::fetch(
                    'SELECT id FROM password_resets WHERE email = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1 FOR UPDATE',
                    [$email, $tokenHash]
                );
                if (!$reset) {
                    throw new \DomainException('invalid_reset');
                }
                $updated = Database::query('UPDATE users SET password_hash = ?, auth_version = auth_version + 1, updated_at = NOW() WHERE email = ? AND status = "active" AND deleted_at IS NULL', [password_hash($password, PASSWORD_DEFAULT), $email]);
                if ($updated->rowCount() !== 1) {
                    throw new \DomainException('invalid_reset');
                }
                Database::query('UPDATE password_resets SET used_at = NOW() WHERE email = ? AND used_at IS NULL', [$email]);
            });
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'invalid_reset') {
                flash('error', 'This reset link is invalid or has expired. Request a new link to continue.');
                redirect('password/forgot');
            }
            throw $exception;
        }

        flash('success', 'Password reset complete. You can sign in now.');
        redirect('login');
    }
}
