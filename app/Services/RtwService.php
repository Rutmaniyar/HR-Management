<?php

namespace App\Services;

use App\Core\TimeStorage;
use App\Core\Database;
use App\Core\Encryption;
use App\Core\Mailer;
use App\Support\FeatureRegistry;
use DateTimeImmutable;
use RuntimeException;

final class RtwService
{
    public const IMMIGRATION_REASONS = [
        'DRIVING_LICENCE' => 'Driving licence',
        'LOAN' => 'Student loan',
        'EDUCATION_OR_TRAINING' => 'Education or training',
        'TRAVEL' => 'Travel',
        'HEALTH_INSURANCE_CARD' => 'Health insurance card',
        'PERSONAL_FINANCE' => 'Personal finance',
        'HOMELESSNESS_ASSISTANCE_OR_COUNCIL_HOUSING' => 'Housing assistance',
        'OTHER' => 'Other',
    ];

    public static function settings(): array
    {
        return Database::fetch('SELECT * FROM rtw_settings WHERE id = 1')
            ?? throw new RuntimeException('Right to Work setup is incomplete. Run the database migration.');
    }

    public static function saveSettings(array $input): void
    {
        $value = static fn (string $key): string => is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
        $name = $value('provider_name');
        $apiUrl = RtwCheckerClient::validBaseUrl($value('api_base_url'));
        $appUrl = rtrim($value('app_base_url'), '/');
        $appParts = parse_url($appUrl);
        $appHost = strtolower((string) ($appParts['host'] ?? ''));
        $local = in_array($appHost, ['localhost', '127.0.0.1'], true);
        if ($name === '' || mb_strlen($name) > 80 || !is_array($appParts)
            || !in_array($appParts['scheme'] ?? '', $local ? ['http', 'https'] : ['https'], true)
            || $appHost === '' || isset($appParts['user']) || isset($appParts['pass'])
            || isset($appParts['query']) || isset($appParts['fragment'])) {
            throw new RuntimeException('Enter a provider name and a valid HTTPS app URL (HTTP is allowed only for localhost).');
        }
        $limit = filter_var($value('monthly_limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        $outside = filter_var($value('external_used_count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000]]);
        if ($limit === false || $outside === false || $outside > $limit) {
            throw new RuntimeException('Enter a valid monthly limit and checks already used outside OpenHR.');
        }
        $current = self::settings();
        $key = $value('api_key');
        if ($key !== '' && (strlen($key) > 255 || preg_match('/[\r\n]/', $key))) {
            throw new RuntimeException('Enter a valid API key.');
        }
        $encrypted = $value('clear_api_key') === '1' ? null : ($key !== '' ? Encryption::encrypt($key) : $current['api_key_encrypted']);
        Database::query(
            'UPDATE rtw_settings SET provider_name = ?, api_base_url = ?, api_key_encrypted = ?, app_base_url = ?, monthly_limit = ?, external_used_month = ?, external_used_count = ?, updated_at = NOW() WHERE id = 1',
            [$name, $apiUrl, $encrypted, $appUrl, $limit, date('Y-m'), $outside]
        );
    }

    public static function usage(): array
    {
        $settings = self::settings();
        $month = date('Y-m');
        $used = Database::fetch('SELECT reserved_checks FROM rtw_monthly_usage WHERE usage_month = ?', [$month]);
        $reserved = (int) ($used['reserved_checks'] ?? 0);
        $outside = $settings['external_used_month'] === $month ? (int) $settings['external_used_count'] : 0;
        $limit = (int) $settings['monthly_limit'];
        return ['month' => $month, 'limit' => $limit, 'reserved' => $reserved, 'outside' => $outside, 'remaining' => max(0, $limit - $reserved - $outside)];
    }

    public static function submitCode(int $employeeId, string $type, string $code, string $issuedOn, ?int $userId = null, array $options = []): int
    {
        if (!FeatureRegistry::enabled('rtw_automated')) {
            throw new RuntimeException('Automated checks are paused. Ask HR to record manual Right to Work evidence.');
        }
        if (!in_array($type, ['rtw', 'immigration'], true)) {
            throw new RuntimeException('Select a valid check type.');
        }
        $code = strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
        $prefix = $type === 'rtw' ? 'W' : 'S';
        if (!preg_match('/^' . $prefix . '[A-Z0-9]{7,10}$/D', $code)) {
            throw new RuntimeException('Enter an 8-11 character ' . $prefix . '-prefixed share code.');
        }
        $issued = self::date($issuedOn);
        $today = new DateTimeImmutable('today');
        if ($issued > $today || $issued->modify('+90 days') < $today) {
            throw new RuntimeException('The share code issue date must be within the last 90 days. Ask for a new code if it has expired.');
        }
        $employee = Database::fetch(
            'SELECT e.legal_name, p.birthday FROM employees e LEFT JOIN employee_personal_details p ON p.employee_id = e.id WHERE e.id = ? AND e.deleted_at IS NULL',
            [$employeeId]
        );
        if (!$employee) {
            throw new RuntimeException('Employee not found.');
        }
        if (!$employee['birthday']) {
            throw new RuntimeException('HR must add the employee date of birth before a share code can be submitted.');
        }
        $parts = preg_split('/\s+/u', trim((string) $employee['legal_name'])) ?: [];
        $defaultSurname = count($parts) > 1 ? (string) array_pop($parts) : '';
        $forename = trim((string) ($options['forename'] ?? implode(' ', $parts)));
        $surname = trim((string) ($options['surname'] ?? $defaultSurname));
        if ($forename === '' || $surname === '' || mb_strlen($forename) > 120 || mb_strlen($surname) > 120) {
            throw new RuntimeException('HR must confirm separate forename and surname for this check.');
        }
        $jobTitle = trim((string) ($options['checker_job_title'] ?? ''));
        $reason = trim((string) ($options['check_reason'] ?? ''));
        $other = trim((string) ($options['check_reason_other'] ?? ''));
        if ($type === 'immigration' && ($jobTitle === '' || mb_strlen($jobTitle) > 120
            || !isset(self::IMMIGRATION_REASONS[$reason]) || ($reason === 'OTHER' && ($other === '' || mb_strlen($other) > 190)))) {
            throw new RuntimeException('Enter the checker job title and a valid immigration check reason.');
        }
        return Database::transaction(function () use ($employeeId, $type, $code, $issued, $forename, $surname, $jobTitle, $reason, $other, $userId): int {
            Database::query(
                'UPDATE rtw_checks SET status = "superseded", updated_at = NOW() WHERE employee_id = ? AND check_type = ? AND status = "queued"',
                [$employeeId, $type]
            );
            $id = Database::insert(
                'INSERT INTO rtw_checks (employee_id, check_type, status, forename, surname, share_code_encrypted, code_issued_on, code_expires_on, checker_job_title, check_reason, check_reason_other, submitted_by, created_at, updated_at)
                 VALUES (?, ?, "queued", ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$employeeId, $type, $forename, $surname, Encryption::encrypt($code), $issued->format('Y-m-d'), $issued->modify('+90 days')->format('Y-m-d'), $jobTitle ?: null, $reason ?: null, $other ?: null, $userId]
            );
            ActivityLogger::log($employeeId, $type . '_code_submitted', 'check_id', null, $id);
            return $id;
        });
    }

    public static function recordManual(int $employeeId, array $file, string $checkedOn, string $expiresOn, int $userId): int
    {
        if (!Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId])) {
            throw new RuntimeException('Employee not found.');
        }
        $checked = self::date($checkedOn);
        if ($checked > new DateTimeImmutable('today')) {
            throw new RuntimeException('A manual check date cannot be in the future.');
        }
        $expiry = $expiresOn !== '' ? self::date($expiresOn) : null;
        if ($expiry && $expiry < $checked) {
            throw new RuntimeException('Permission expiry cannot be before the check date.');
        }
        $type = Database::fetch('SELECT id FROM document_types WHERE slug = "right-to-work-evidence" AND status = "active" LIMIT 1');
        if (!$type) {
            throw new RuntimeException('Right to Work document type is missing. Run the database migration.');
        }
        $id = Database::insert(
            'INSERT INTO rtw_checks (employee_id, check_type, status, provider_name, submitted_by, checked_at, permission_expires_on, created_at, updated_at)
             VALUES (?, "manual", "needs_attention", "Manual document check", ?, ?, ?, NOW(), NOW())',
            [$employeeId, $userId, TimeStorage::fromLocal($checked->format('Y-m-d') . ' 12:00:00'), $expiry?->format('Y-m-d')]
        );
        try {
            $documentId = DocumentService::store($file, $employeeId, (int) $type['id'], [
                'issue_date' => $checked->format('Y-m-d'),
                'expiry_date' => $expiry?->format('Y-m-d'),
                'visibility' => 'employee',
                'uploaded_by' => $userId,
            ]);
            Database::query('UPDATE rtw_checks SET status = "manual_recorded", evidence_document_id = ?, updated_at = NOW() WHERE id = ?', [$documentId, $id]);
            ActivityLogger::log($employeeId, 'rtw_manual_check_recorded', 'check_id', null, $id);
            return $id;
        } catch (\Throwable $exception) {
            Database::query('UPDATE rtw_checks SET error_summary = "Manual evidence upload failed.", updated_at = NOW() WHERE id = ?', [$id]);
            throw $exception;
        }
    }

    public static function hasActivationEvidence(int $employeeId): bool
    {
        $latest = Database::fetch(
            'SELECT c.status, c.check_type, c.permission_expires_on, d.deleted_at AS document_deleted_at, c.evidence_document_id
             FROM rtw_checks c LEFT JOIN employee_documents d ON d.id = c.evidence_document_id
             WHERE c.employee_id = ? AND c.check_type IN ("rtw", "manual")
               AND c.status NOT IN ("queued", "processing", "superseded")
             ORDER BY c.id DESC LIMIT 1',
            [$employeeId]
        );
        if (!$latest || !in_array($latest['status'], ['accepted', 'manual_recorded'], true)
            || ($latest['permission_expires_on'] && $latest['permission_expires_on'] < date('Y-m-d'))) {
            return false;
        }
        return $latest['check_type'] !== 'manual' || ($latest['evidence_document_id'] && !$latest['document_deleted_at']);
    }

    public static function sendDueRequests(int $max = 20): int
    {
        if (!FeatureRegistry::enabled('rtw_automated')) {
            return 0;
        }
        $settings = self::settings();
        $base = rtrim((string) $settings['app_base_url'], '/');
        if ($base === '' || !$settings['api_key_encrypted']) {
            return 0;
        }
        $employees = Database::fetchAll(
            'SELECT e.id, e.user_id, e.work_email, c.personal_email, u.status AS login_status
             FROM employees e
             INNER JOIN employee_personal_details p ON p.employee_id = e.id AND p.birthday IS NOT NULL
             LEFT JOIN employee_contact_details c ON c.employee_id = e.id
             LEFT JOIN users u ON u.id = e.user_id AND u.deleted_at IS NULL
             LEFT JOIN rtw_checks latest ON latest.id = (SELECT x.id FROM rtw_checks x WHERE x.employee_id = e.id AND x.check_type IN ("rtw", "manual") ORDER BY x.id DESC LIMIT 1)
             LEFT JOIN rtw_reminders reminder ON reminder.id = (SELECT r.id FROM rtw_reminders r WHERE r.employee_id = e.id ORDER BY r.id DESC LIMIT 1)
             WHERE e.deleted_at IS NULL AND e.employment_status IN ("active", "onboarding", "probation", "suspended")
               AND (latest.id IS NULL OR latest.check_type != "manual")
               AND (latest.id IS NULL OR latest.created_at <= DATE_SUB(NOW(), INTERVAL 2 MONTH) OR latest.status IN ("rejected", "not_found", "expired", "needs_attention"))
               AND (reminder.id IS NULL OR (reminder.email_status = "sent" AND reminder.attempted_at <= DATE_SUB(NOW(), INTERVAL 2 MONTH))
                    OR (reminder.email_status != "sent" AND reminder.attempted_at <= DATE_SUB(NOW(), INTERVAL 1 DAY)))
             ORDER BY COALESCE(latest.created_at, "1900-01-01"), e.id LIMIT ' . max(1, min($max, 100))
        );
        $count = 0;
        foreach ($employees as $employee) {
            $email = trim((string) ($employee['work_email'] ?: $employee['personal_email']));
            $status = 'no_address';
            if (!$employee['user_id'] || $employee['login_status'] !== 'active') {
                $status = 'no_login';
            } elseif ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $body = "Please sign in to OpenHR and update your Right to Work share code.\n\nSign in: {$base}/login\nThen open Self-service and enter a new W-prefixed code in your information panel.\n\nIf you cannot obtain a W-code, contact HR for a manual document check. Do not reply with your code by email.";
                try {
                    $status = Mailer::send($email, 'Update your Right to Work share code', $body) ? 'sent' : 'failed';
                } catch (\Throwable) {
                    $status = 'failed';
                    app_log('RTW reminder failed for employee #' . $employee['id'] . '.');
                }
            }
            Database::query('INSERT INTO rtw_reminders (employee_id, attempted_at, sent_at, email_status) VALUES (?, NOW(), ?, ?)', [$employee['id'], $status === 'sent' ? TimeStorage::now() : null, $status]);
            $sent = $status === 'sent';
            if ($sent) {
                try {
                    NotificationService::notify((int) $employee['user_id'], (int) $employee['id'], 'Right to Work code requested', 'Sign in and enter a new W-prefixed share code in Self-service.', 'warning');
                } catch (\Throwable) {
                    app_log('RTW in-app notification failed for employee #' . $employee['id'] . '.');
                }
                $count++;
            }
        }
        return $count;
    }

    public static function processQueue(int $max = 3, ?RtwCheckerClient $client = null): int
    {
        if (!FeatureRegistry::enabled('rtw_automated')) {
            return 0;
        }
        Database::query('UPDATE rtw_checks SET status = "needs_attention", error_summary = "Processing was interrupted. HR should review before retrying.", updated_at = NOW() WHERE status = "processing" AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)');
        Database::query('UPDATE rtw_checks SET status = "expired", error_summary = "Share code expired before it could be checked.", updated_at = NOW() WHERE status = "queued" AND code_expires_on < ?', [date('Y-m-d')]);
        Database::query(
            'UPDATE rtw_checks c LEFT JOIN employee_personal_details p ON p.employee_id = c.employee_id
             SET c.status = "needs_attention", c.error_summary = "Employee date of birth is missing.", c.updated_at = NOW()
             WHERE c.status = "queued" AND p.birthday IS NULL'
        );
        $settings = self::settings();
        if (!$settings['api_key_encrypted']) {
            return 0;
        }
        $company = Database::fetch('SELECT company_name FROM company_settings ORDER BY id LIMIT 1');
        if (!$company || trim((string) $company['company_name']) === '') {
            return 0;
        }
        $client ??= new RtwCheckerClient($settings['api_base_url'], Encryption::decrypt($settings['api_key_encrypted']));
        $done = 0;
        for ($i = 0; $i < max(1, min($max, 10)); $i++) {
            $check = self::claimNext();
            if (!$check) {
                break;
            }
            try {
                $payload = [
                    'code' => Encryption::decrypt($check['share_code_encrypted']),
                    'dob' => (new DateTimeImmutable($check['birthday']))->format('d-m-Y'),
                    'forename' => $check['forename'],
                    'surname' => $check['surname'],
                    'company_name' => $company['company_name'],
                ];
                if ($check['check_type'] === 'immigration') {
                    $payload += ['checker_job_title' => $check['checker_job_title'], 'check_reason' => $check['check_reason']];
                    if ($check['check_reason'] === 'OTHER') {
                        $payload['check_reason_other'] = $check['check_reason_other'];
                    }
                }
                $result = $client->check($check['check_type'], $payload);
                self::saveResult($check, $result, $settings['provider_name']);
            } catch (\Throwable $exception) {
                $message = $exception->getMessage();
                $safeDetail = get_class($exception) === RuntimeException::class
                    && (preg_match('/^Provider returned HTTP [1-5][0-9]{2}\.$/D', $message) === 1
                        || in_array($message, [
                            'Provider response exceeded the size limit.',
                            'Provider returned an invalid response.',
                            'PHP cURL is required for Right to Work checks.',
                            'Provider hostname did not resolve to a public address.',
                            'Provider connection failed.',
                            'Provider timed out. Confirm whether the check completed with the provider.',
                            'Provider PDF was invalid or exceeded 10 MB.',
                            'Could not create private PDF directory.',
                            'Could not save provider PDF.',
                        ], true)) ? $message : null;
                app_log('RTW check #' . $check['id'] . ' failed (' . get_class($exception) . ')' . ($safeDetail ? ': ' . $safeDetail : '.'));
                Database::query('UPDATE rtw_checks SET status = "needs_attention", error_summary = ?, updated_at = NOW() WHERE id = ?', [
                    $safeDetail ? $safeDetail . ' HR should review before retrying.' : 'The provider check could not be completed. HR should review before retrying.',
                    $check['id'],
                ]);
            }
            $done++;
        }
        return $done;
    }

    private static function claimNext(): ?array
    {
        return Database::transaction(static function (): ?array {
            $month = date('Y-m');
            Database::query('INSERT IGNORE INTO rtw_monthly_usage (usage_month, reserved_checks) VALUES (?, 0)', [$month]);
            $usage = Database::fetch('SELECT reserved_checks FROM rtw_monthly_usage WHERE usage_month = ? FOR UPDATE', [$month]);
            $settings = self::settings();
            $outside = $settings['external_used_month'] === $month ? (int) $settings['external_used_count'] : 0;
            if ((int) $usage['reserved_checks'] + $outside >= (int) $settings['monthly_limit']) {
                return null;
            }
            $check = Database::fetch(
                'SELECT c.*, p.birthday FROM rtw_checks c
                 INNER JOIN employee_personal_details p ON p.employee_id = c.employee_id
                 INNER JOIN employees e ON e.id = c.employee_id
                 WHERE c.status = "queued" AND c.code_expires_on >= ? AND p.birthday IS NOT NULL AND e.deleted_at IS NULL
                 ORDER BY c.code_expires_on ASC, c.created_at ASC, c.id ASC LIMIT 1 FOR UPDATE', [date('Y-m-d')]
            );
            if (!$check) {
                return null;
            }
            Database::query('UPDATE rtw_monthly_usage SET reserved_checks = reserved_checks + 1, updated_at = NOW() WHERE usage_month = ?', [$month]);
            Database::query('UPDATE rtw_checks SET status = "processing", quota_month = ?, updated_at = NOW() WHERE id = ?', [$month, $check['id']]);
            return $check;
        });
    }

    private static function saveResult(array $check, array $result, string $provider): void
    {
        $outcome = strtoupper((string) $result['outcome']);
        $status = match ($outcome) {
            'ACCEPTED' => 'accepted',
            'REJECTED' => 'rejected',
            'NOT_FOUND' => 'not_found',
            'SHARE_CODE_EXPIRED' => 'expired',
            default => 'needs_attention',
        };
        $pdfPath = null;
        $pdfHash = null;
        if (!empty($result['pdf']) && is_string($result['pdf'])) {
            [$pdfPath, $pdfHash] = self::storePdf((int) $check['id'], $result['pdf']);
        } elseif ($status === 'accepted') {
            $status = 'needs_attention';
        }
        $details = is_array($result['govuk_check_details'] ?? null) ? $result['govuk_check_details'] : [];
        $permissionExpiry = self::providerDate((string) ($result['expiry_date'] ?? ''));
        if ($status === 'accepted' && $permissionExpiry !== null && $permissionExpiry < date('Y-m-d')) {
            $status = 'needs_attention';
        }
        try {
            Database::query(
                'UPDATE rtw_checks SET status = ?, provider_name = ?, provider_outcome = ?, reference_number = ?, result_name = ?, permission_expires_on = ?, checked_at = NOW(), pdf_path = ?, pdf_sha256 = ?, error_summary = ?, updated_at = NOW() WHERE id = ?',
                [$status, $provider, $outcome, mb_substr((string) ($details['reference_number'] ?? ''), 0, 120) ?: null,
                 mb_substr((string) ($result['name'] ?? ''), 0, 190) ?: null, $permissionExpiry, $pdfPath, $pdfHash,
                 $status === 'needs_attention' ? ($outcome === 'SHARE_CODE_LOCKED' ? 'Share code is temporarily locked. HR should retry after 10 minutes.' : 'Provider result needs HR review or the PDF was missing.') : null,
                 $check['id']]
            );
        } catch (\Throwable $exception) {
            if ($pdfPath !== null) {
                @unlink(base_path($pdfPath));
            }
            throw $exception;
        }
        ActivityLogger::log((int) $check['employee_id'], $check['check_type'] . '_check_completed', 'check_id', null, $check['id'], $status);
    }

    private static function storePdf(int $checkId, string $encoded): array
    {
        $encoded = preg_replace('#^data:application/pdf;base64,#i', '', trim($encoded)) ?? '';
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || strlen($bytes) < 8 || strlen($bytes) > 10 * 1024 * 1024 || !str_starts_with($bytes, '%PDF-')) {
            throw new RuntimeException('Provider PDF was invalid or exceeded 10 MB.');
        }
        $relativeDir = 'storage/uploads/rtw/' . date('Y/m');
        $dir = base_path($relativeDir);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create private PDF directory.');
        }
        $name = $checkId . '-' . bin2hex(random_bytes(12)) . '.pdf';
        $path = $dir . '/' . $name;
        if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) {
            @unlink($path);
            throw new RuntimeException('Could not save provider PDF.');
        }
        @chmod($path, 0640);
        return [$relativeDir . '/' . $name, hash('sha256', $bytes)];
    }

    private static function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new RuntimeException('Enter a valid date.');
        }
        return $parsed;
    }

    private static function providerDate(string $value): ?string
    {
        foreach (['!d/m/Y', '!d-m-Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date && $date->format(substr($format, 1)) === $value) {
                return $date->format('Y-m-d');
            }
        }
        return null;
    }
}
