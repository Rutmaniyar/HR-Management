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
        $email = (string) Request::input('email', '');
        $password = (string) Request::input('password', '');

        if (Auth::attempt($email, $password)) {
            flash('success', 'Signed in successfully.');
            redirect('dashboard');
        }

        flash('error', 'Invalid credentials or too many attempts. Try again later.');
        redirect('login');
    }

    public function logout(): void
    {
        Csrf::requireValid();
        Auth::logout();
        redirect('login');
    }

    public function profile(): void
    {
        $this->requireLogin();
        $this->render('auth/profile', ['user' => Auth::user(), 'title' => 'Profile']);
    }

    public function updateProfile(): void
    {
        $this->requireLogin();
        Csrf::requireValid();

        $user = Auth::user();
        $name = trim((string) Request::input('name', ''));
        $email = strtolower(trim((string) Request::input('email', '')));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Use a valid name and email address.');
            redirect('profile');
        }

        try {
            Database::transaction(function () use ($user, $name, $email): void {
                Database::query(
                    'UPDATE users SET name = ?, email = ?, updated_at = NOW() WHERE id = ?',
                    [$name, $email, $user['id']]
                );

                if (!empty($user['employee_id'])) {
                    Database::query(
                        'UPDATE employees SET legal_name = ?, work_email = ?, updated_at = NOW() WHERE id = ?',
                        [$name, $email, $user['employee_id']]
                    );
                    ActivityLogger::log((int) $user['employee_id'], 'profile_updated', 'name_email', null, $email);
                }
            });
        } catch (\Throwable) {
            flash('error', 'Profile could not be updated. Check for duplicate email.');
            redirect('profile');
        }

        flash('success', 'Profile updated.');
        redirect('profile');
    }

    public function changePassword(): void
    {
        $this->requireLogin();
        Csrf::requireValid();

        $user = Auth::user();
        $current = (string) Request::input('current_password', '');
        $new = (string) Request::input('password', '');

        $row = Database::fetch('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        if (!$row || !password_verify($current, $row['password_hash'])) {
            flash('error', 'Current password is incorrect.');
            redirect('profile');
        }
        if (!Validator::strongPassword($new)) {
            flash('error', 'New password must be at least 10 characters and include uppercase, lowercase, number, and symbol.');
            redirect('profile');
        }
        if ($new !== Request::input('password_confirmation')) {
            flash('error', 'Password confirmation does not match.');
            redirect('profile');
        }

        Database::query('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        ActivityLogger::log($user['employee_id'] ? (int) $user['employee_id'] : null, 'password_changed', 'password_hash', null, 'changed');
        flash('success', 'Password changed.');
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
            $recent = Database::fetch(
                'SELECT COUNT(*) AS total FROM password_resets WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)',
                [$email]
            );
            if ((int) ($recent['total'] ?? 0) >= 3) {
                flash('success', 'If the account exists, a reset link has been sent.');
                redirect('login');
            }

            $token = bin2hex(random_bytes(32));
            Database::query(
                'INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())',
                [$email, hash('sha256', $token)]
            );
            $resetId = Database::connection()->lastInsertId();
            $resetUrl = absolute_url('password/reset') . '?email=' . urlencode($email) . '&token=' . urlencode($token);
            $sent = Mailer::send($email, 'Password reset', "Use this link to reset your password:\n\n" . $resetUrl . "\n\nThis link expires in 1 hour.");
            if (!$sent) {
                Database::query('DELETE FROM password_resets WHERE id = ?', [$resetId]);
                app_log('Password reset email delivery failed for user ID ' . $user['id'] . '.');
            }
        }

        flash('success', 'If the account exists, a reset link has been sent.');
        redirect('login');
    }

    public function reset(): void
    {
        $this->render('auth/password', [
            'mode' => 'reset',
            'email' => Request::input('email', ''),
            'token' => Request::input('token', ''),
            'title' => 'Password Reset',
        ]);
    }

    public function performReset(): void
    {
        Csrf::requireValid();
        $email = strtolower(trim((string) Request::input('email', '')));
        $tokenHash = hash('sha256', (string) Request::input('token', ''));
        $password = (string) Request::input('password', '');

        if (!Validator::strongPassword($password) || $password !== Request::input('password_confirmation')) {
            flash('error', 'Use a strong password and matching confirmation.');
            redirect('password/reset?email=' . urlencode($email) . '&token=' . urlencode((string) Request::input('token', '')));
        }

        $reset = Database::fetch(
            'SELECT * FROM password_resets WHERE email = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
            [$email, $tokenHash]
        );
        if (!$reset) {
            flash('error', 'Reset link is invalid or expired.');
            redirect('password/forgot');
        }

        Database::transaction(function () use ($email, $password, $reset): void {
            Database::query('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE email = ? AND status = "active" AND deleted_at IS NULL', [password_hash($password, PASSWORD_DEFAULT), $email]);
            Database::query('UPDATE password_resets SET used_at = NOW() WHERE id = ?', [$reset['id']]);
        });

        flash('success', 'Password reset complete. You can sign in now.');
        redirect('login');
    }
}
