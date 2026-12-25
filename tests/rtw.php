<?php

declare(strict_types=1);

$root = dirname(__DIR__);
ini_set('session.save_path', $root . '/storage/sessions');
require $root . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Encryption;
use App\Services\RtwCheckerClient;
use App\Services\RtwService;
use App\Support\FeatureRegistry;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$assert(session_status() === PHP_SESSION_NONE, 'CLI bootstrap unexpectedly started a session.');
$rejects = static function (callable $action) use ($assert): void {
    try {
        $action();
    } catch (RuntimeException) {
        return;
    }
    $assert(false, 'Invalid input was accepted.');
};

$rejects(static fn () => RtwCheckerClient::validBaseUrl('http://127.0.0.1'));
$rejects(static fn () => RtwCheckerClient::validBaseUrl('https://localhost'));
$rejects(static fn () => RtwCheckerClient::validBaseUrl('https://example.com?key=secret'));

$calls = [];
$client = new RtwCheckerClient('https://app.ukrtwchecker.co.uk', 'test-only-key',
    static function (string $url, array $headers, string $json) use (&$calls): array {
        $calls[] = [$url, $headers, json_decode($json, true, 512, JSON_THROW_ON_ERROR)];
        return [200, json_encode(['status' => [
            'outcome' => 'ACCEPTED',
            'pdf' => base64_encode("%PDF-1.4\nmock provider check\n%%EOF\n"),
            'govuk_check_details' => ['reference_number' => 'TEST-REFERENCE'],
        ]], JSON_THROW_ON_ERROR)];
    }
);
$assert($client->check('rtw', ['code' => 'W1234567'])['outcome'] === 'ACCEPTED', 'Mock provider response failed.');
$assert($calls[0][0] === 'https://app.ukrtwchecker.co.uk/v2/rtw' && $calls[0][2]['include_pdf'] === true, 'RTW request contract failed.');
$client->check('immigration', ['code' => 'S1234567']);
$assert($calls[1][0] === 'https://app.ukrtwchecker.co.uk/immigration', 'Immigration endpoint failed.');
$failedClient = new RtwCheckerClient('https://app.ukrtwchecker.co.uk', 'test-only-key', static fn (): array => [422, '{}']);

$queued = (int) (Database::fetch('SELECT COUNT(*) AS total FROM rtw_checks WHERE status = "queued"')['total'] ?? 0);
$assert($queued === 0, 'Queue test requires no existing queued checks.');
$employee = Database::fetch('SELECT e.id, e.legal_name, e.employee_number FROM employees e INNER JOIN employee_personal_details p ON p.employee_id = e.id WHERE e.deleted_at IS NULL AND p.birthday IS NOT NULL AND e.legal_name LIKE "% %" ORDER BY e.id LIMIT 1');
$company = Database::fetch('SELECT company_name FROM company_settings ORDER BY id LIMIT 1');
$assert($employee !== null && trim((string) ($company['company_name'] ?? '')) !== '', 'Queue test needs an employee with DOB and a company name.');

$pdfPath = null;
try {
    Database::transaction(static function () use ($assert, $rejects, $employee, $client, $failedClient, &$calls, &$pdfPath): void {
        $usage = RtwService::usage();
        Database::query('UPDATE rtw_settings SET api_key_encrypted = ?, monthly_limit = ?, external_used_count = 0, external_used_month = ? WHERE id = 1',
            [Encryption::encrypt('test-only-key'), $usage['reserved'] + 3, $usage['month']]);
        $employeeId = (int) $employee['id'];
        $rejects(static fn () => RtwService::submitCode($employeeId, 'rtw', 'R1234567', date('Y-m-d')));
        $rejects(static fn () => RtwService::submitCode($employeeId, 'immigration', 'W1234567', date('Y-m-d')));
        $rejects(static fn () => RtwService::submitCode($employeeId, 'rtw', 'W1234567', date('Y-m-d', strtotime('-91 days'))));

        $checkId = RtwService::submitCode($employeeId, 'rtw', 'W1234567', date('Y-m-d'));
        Database::query('INSERT INTO feature_settings (feature_key, enabled) VALUES ("rtw_automated", 0) ON DUPLICATE KEY UPDATE enabled = 0');
        FeatureRegistry::reset();
        $assert(!FeatureRegistry::enabled('rtw_automated'), 'Automation switch did not turn off.');
        $assert(RtwService::processQueue(1, $client) === 0 && RtwService::sendDueRequests(1) === 0, 'Disabled automation still performed work.');
        $assert(Database::fetch('SELECT status FROM rtw_checks WHERE id = ?', [$checkId])['status'] === 'queued', 'Disabled automation changed a queued check.');
        $rejects(static fn () => RtwService::submitCode($employeeId, 'rtw', 'W7654321', date('Y-m-d')));
        $admin = true;
        $automated = false;
        $history = [];
        $employees = [];
        $settings = $usage = null;
        $queueCount = 0;
        $search = '';
        ob_start();
        require BASE_PATH . '/app/Views/rtw/index.php';
        $disabledHtml = ob_get_clean();
        $assert(str_contains($disabledHtml, 'Record manual evidence') && str_contains($disabledHtml, 'Check history')
            && !str_contains($disabledHtml, 'right-to-work/submit') && !str_contains($disabledHtml, 'Provider and monthly allowance'), 'Disabled RTW page exposed automated controls or hid manual history.');
        Database::query('UPDATE feature_settings SET enabled = 1 WHERE feature_key = "rtw_automated"');
        FeatureRegistry::reset();
        $assert(RtwService::processQueue(1, $failedClient) === 1, 'Failed provider check was not processed.');
        $failed = Database::fetch('SELECT status, error_summary, pdf_path FROM rtw_checks WHERE id = ?', [$checkId]);
        $assert($failed['status'] === 'needs_attention' && str_contains($failed['error_summary'], 'Provider returned HTTP 422.')
            && $failed['pdf_path'] === null, 'Provider error was not safely recorded.');
        $timeout = new RtwCheckerClient('https://app.ukrtwchecker.co.uk', 'test-only-key', static function (): array {
            throw new RuntimeException('Provider timed out. Confirm whether the check completed with the provider.');
        });
        Database::query('UPDATE rtw_checks SET status = "queued" WHERE id = ?', [$checkId]);
        $assert(RtwService::processQueue(1, $timeout) === 1, 'Timed-out check was not processed.');
        $failed = Database::fetch('SELECT status, error_summary FROM rtw_checks WHERE id = ?', [$checkId]);
        $assert($failed['status'] === 'needs_attention' && str_contains($failed['error_summary'], 'Provider timed out.'),
            'Timeout should require manual review before another provider attempt.');
        Database::query('UPDATE rtw_checks SET status = "queued" WHERE id = ?', [$checkId]);
        $assert(RtwService::processQueue(1, $client) === 1, 'Queued check was not processed.');
        $check = Database::fetch('SELECT status, pdf_path, pdf_sha256 FROM rtw_checks WHERE id = ?', [$checkId]);
        $assert($check['status'] === 'accepted' && $check['pdf_path'] !== null, 'Accepted check or PDF missing.');
        $pdfPath = $check['pdf_path'];
        $assert(hash_file('sha256', base_path($pdfPath)) === $check['pdf_sha256'], 'Stored PDF integrity failed.');
        $assert(RtwService::hasActivationEvidence($employeeId), 'Accepted check did not qualify as activation evidence.');

        $immigrationId = RtwService::submitCode($employeeId, 'immigration', 'S1234567', date('Y-m-d'), null,
            ['checker_job_title' => 'HR manager', 'check_reason' => 'TRAVEL']);
        $assert(RtwService::processQueue(1, $client) === 0, 'Monthly quota was exceeded.');
        $assert(Database::fetch('SELECT status FROM rtw_checks WHERE id = ?', [$immigrationId])['status'] === 'queued', 'Excess check was not queued.');
        $assert(RtwService::usage()['remaining'] === 0 && count($calls) === 3, 'Monthly quota accounting failed.');
        Database::query('INSERT INTO rtw_checks (employee_id, check_type, status, checked_at) VALUES (?, "rtw", "rejected", NOW())', [$employeeId]);
        $assert(!RtwService::hasActivationEvidence($employeeId), 'A newer rejected check must block activation.');
        throw new RuntimeException('rollback-test');
    });
} catch (RuntimeException $exception) {
    if ($exception->getMessage() !== 'rollback-test') {
        throw $exception;
    }
} finally {
    FeatureRegistry::reset();
    if ($pdfPath !== null) {
        $path = realpath(base_path($pdfPath));
        $privateRoot = realpath(base_path('storage/uploads/rtw'));
        if ($path && $privateRoot && str_starts_with($path, $privateRoot . DIRECTORY_SEPARATOR)) {
            unlink($path);
        }
    }
}

echo "Right to Work contract, validation, queue, quota and private PDF checks passed.\n";
