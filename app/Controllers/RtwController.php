<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Services\ActivityLogger;
use App\Services\RtwService;
use App\Services\PrivateStorage;
use App\Support\FeatureRegistry;
use RuntimeException;

final class RtwController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('manage_employees');
        $admin = true;
        $automated = FeatureRegistry::enabled('rtw_automated');
        $employeeId = (int) self::field('employee_id');
        $employee = $employeeId > 0 ? Database::fetch('SELECT id, legal_name, employee_number, employment_status FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]) : null;
        if ($employeeId > 0 && !$employee) {
            $this->abort(404, 'Employee not found.');
        }
        $history = $employee ? Database::fetchAll(
            'SELECT * FROM rtw_checks WHERE employee_id = ? ORDER BY id DESC LIMIT 30',
            [$employeeId]
        ) : [];
        $search = mb_substr(self::field('q'), 0, 100);
        $employees = $admin ? Database::fetchAll(
            'SELECT e.id, e.user_id, u.status AS login_status, e.legal_name, e.employee_number, e.work_email, p.birthday, c.status AS latest_status, c.check_type AS latest_type, c.checked_at AS latest_checked_at,
                    r.email_status AS reminder_email_status, r.attempted_at AS last_reminded_at
             FROM employees e
             LEFT JOIN users u ON u.id = e.user_id AND u.deleted_at IS NULL
             LEFT JOIN employee_personal_details p ON p.employee_id = e.id
             LEFT JOIN rtw_checks c ON c.id = (SELECT x.id FROM rtw_checks x WHERE x.employee_id = e.id AND x.check_type IN ("rtw", "manual") ORDER BY x.id DESC LIMIT 1)
             LEFT JOIN rtw_reminders r ON r.id = (SELECT x.id FROM rtw_reminders x WHERE x.employee_id = e.id ORDER BY x.id DESC LIMIT 1)
             WHERE e.deleted_at IS NULL AND e.employment_status IN ("active", "onboarding", "probation", "suspended")
               AND (? = "" OR e.legal_name LIKE ? OR e.employee_number LIKE ?)
             ORDER BY e.legal_name LIMIT 100',
            [$search, '%' . $search . '%', '%' . $search . '%']
        ) : [];
        $settings = $automated ? RtwService::settings() : null;
        $usage = $automated ? RtwService::usage() : null;
        $queueCount = $automated ? (int) (Database::fetch('SELECT COUNT(*) AS total FROM rtw_checks WHERE status = "queued"')['total'] ?? 0) : 0;
        $this->render('rtw/index', compact('admin', 'automated', 'employee', 'history', 'employees', 'settings', 'usage', 'queueCount', 'search') + ['title' => 'Right to work']);
    }

    public function saveSettings(): void
    {
        $this->requirePermission('manage_settings');
        try {
            RtwService::saveSettings(Request::post());
            ActivityLogger::log(null, 'rtw_settings_updated', null, null, null);
            flash('success', 'Right to Work integration settings saved. The API key is not displayed after saving.');
        } catch (RuntimeException $exception) {
            flash('error', $exception->getMessage());
        }
        redirect('right-to-work');
    }

    public function submit(): void
    {
        $this->requireLogin();
        $admin = Auth::can('manage_employees') && self::field('own_submission') !== '1';
        $ownId = (int) (Auth::user()['employee_id'] ?? 0);
        $employeeId = $admin ? (int) self::field('employee_id') : $ownId;
        $type = self::field('check_type') ?: 'rtw';
        if ($employeeId <= 0 || ($type === 'immigration' && !$admin)) {
            $this->abort(403, 'You cannot submit this check.');
        }
        try {
            $options = $admin ? [
                'forename' => self::field('forename'),
                'surname' => self::field('surname'),
                'checker_job_title' => self::field('checker_job_title'),
                'check_reason' => self::field('check_reason'),
                'check_reason_other' => self::field('check_reason_other'),
            ] : [];
            $options = array_filter($options, static fn ($value): bool => is_string($value) && trim($value) !== '');
            RtwService::submitCode($employeeId, $type, self::field('share_code'), self::field('code_issued_on'), (int) Auth::user()['id'], $options);
            flash('success', 'Share code submitted. The check is queued; HR can see its status here.');
        } catch (RuntimeException $exception) {
            flash('error', $exception->getMessage());
        }
        redirect($admin ? 'right-to-work?employee_id=' . $employeeId : 'self-service');
    }

    public function recordManual(): void
    {
        $this->requirePermission('manage_employees');
        $employeeId = (int) self::field('employee_id');
        try {
            RtwService::recordManual($employeeId, Request::file('evidence') ?? [], self::field('checked_on'), self::field('permission_expires_on'), (int) Auth::user()['id']);
            flash('success', 'Manual Right to Work evidence recorded. The employee can download it from their record.');
        } catch (RuntimeException $exception) {
            flash('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            app_log('RTW manual evidence failed: ' . $exception->getMessage());
            flash('error', 'Manual evidence could not be saved. Check the file and try again.');
        }
        redirect('right-to-work?employee_id=' . $employeeId);
    }

    public function sendRequests(): void
    {
        $this->requirePermission('manage_employees');
        $count = RtwService::sendDueRequests(3);
        flash('success', $count . ' Right to Work reminder ' . ($count === 1 ? 'email was' : 'emails were') . ' sent. Missing accounts or addresses are shown below.');
        redirect('right-to-work');
    }

    public function retry(): void
    {
        $this->requirePermission('manage_employees');
        $id = (int) self::field('id');
        $check = Database::fetch('SELECT id, employee_id FROM rtw_checks WHERE id = ? AND status = "needs_attention" AND share_code_encrypted IS NOT NULL AND code_expires_on >= ?', [$id, date('Y-m-d')]);
        if (!$check) {
            flash('error', 'This check cannot be retried. Ask for a new share code if it has expired.');
            redirect('right-to-work');
        }
        $updated = Database::query('UPDATE rtw_checks SET status = "queued", error_summary = NULL, updated_at = NOW()
            WHERE id = ? AND status = "needs_attention" AND share_code_encrypted IS NOT NULL AND code_expires_on >= ?', [$id, date('Y-m-d')]);
        if (!$updated->rowCount()) {
            flash('error', 'The check changed. Review its latest status before retrying.');
            redirect('right-to-work?employee_id=' . $check['employee_id']);
        }
        ActivityLogger::log((int) $check['employee_id'], 'rtw_check_requeued', 'check_id', $id, $id);
        $ready = !empty(RtwService::settings()['api_key_encrypted']) && RtwService::usage()['remaining'] > 0;
        flash($ready ? 'success' : 'warning', $ready
            ? 'Check requeued. A retry may use another monthly check.'
            : 'Check queued. The worker will wait for a provider key and available allowance. Replace the share code if it expires first.');
        redirect('right-to-work?employee_id=' . $check['employee_id']);
    }

    public function download(string $id): void
    {
        $this->requireLogin();
        $check = Database::fetch('SELECT id, employee_id, pdf_path, pdf_sha256 FROM rtw_checks WHERE id = ?', [(int) $id]);
        if (!$check || !$check['pdf_path']) {
            $this->abort(404, 'The check PDF is not available.');
        }
        if (!Auth::can('manage_employees') && (int) (Auth::user()['employee_id'] ?? 0) !== (int) $check['employee_id']) {
            $this->abort(403, 'You can only download your own Right to Work PDF.');
        }
        $path = PrivateStorage::file($check['pdf_path'], 'rtw');
        if (!$path
            || ($check['pdf_sha256'] && !hash_equals($check['pdf_sha256'], hash_file('sha256', $path)))) {
            $this->abort(404, 'The PDF file is unavailable or failed its integrity check.');
        }
        ActivityLogger::log((int) $check['employee_id'], 'rtw_pdf_downloaded', 'check_id', null, $check['id']);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="right-to-work-check-' . (int) $check['id'] . '.pdf"');
        header('Cache-Control: no-store, private');
        readfile($path);
        exit;
    }

    private static function field(string $name): string
    {
        $value = Request::input($name, '');
        return is_scalar($value) ? trim((string) $value) : '';
    }

}
