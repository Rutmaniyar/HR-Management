<?php
declare(strict_types=1);

use App\Services\MigrationRunner;
use App\Services\UtcMigration;

$port = filter_var(getenv('OPENHR_TEST_MYSQL_PORT'), FILTER_VALIDATE_INT);
$password = getenv('OPENHR_TEST_MYSQL_PASSWORD');
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable' || $port < 1024 || $port > 65535
    || !$password || getenv('OPENHR_UTC_STORAGE') === '1') {
    exit(2);
}
$root = dirname(__DIR__);
require "$root/app/Services/MigrationRunner.php";
require "$root/app/Services/UtcMigration.php";
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$run = static fn(bool $apply) => UtcMigration::run($pdo, new DateTimeZone('Europe/London'), new DateTimeZone('Asia/Kathmandu'), $apply);
$check = static function ($expected, $actual): void {
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected result ' . json_encode([$expected, $actual]));
    }
};
$reject = static function (string $reason) use ($run, $pdo): void {
    try {
        $run(true);
    } catch (RuntimeException $e) {
        if (str_contains($e->getMessage(), $reason) && !$pdo->inTransaction()) {
            return;
        }
        throw $e;
    }
    throw new RuntimeException("Expected rejection for $reason");
};
$name = 'qa_utc_' . bin2hex(random_bytes(10));
$pdo->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $pdo->exec("USE $name");
    $pdo->exec(file_get_contents("$root/database/schema.sql"));
    MigrationRunner::run($pdo, "$root/database/migrations");
    $pdo->exec("SET SESSION time_zone = '+00:00'");
    $pdo->exec("INSERT INTO users (name,email,password_hash) VALUES ('One','one@example.invalid','!'),('Two','two@example.invalid','!')");
    $employee = $pdo->prepare("INSERT INTO employees (employee_number,legal_name) VALUES (?, 'Fixture')");
    $local = '2026-07-10 00:30:00';
    $companyUtc = '2026-07-09 23:30:00';
    $dbUtc = '2026-07-09 18:45:00';
    $insert = $pdo->prepare("INSERT INTO attendance_records (employee_id, attendance_date, clock_in_at) VALUES (?, '2026-07-10', ?)");
    for ($i = 1; $i <= 252; ++$i) {
        $employee->execute(["QA$i"]);
        $insert->execute([$i, $i === 252 ? null : $local]);
    }
    $pdo->exec("INSERT INTO rtw_checks (employee_id, check_type, checked_at) VALUES (1,'manual','$local'),(2,'rtw','$local')");
    $pdo->exec("INSERT INTO rtw_reminders (employee_id, attempted_at, sent_at, email_status) VALUES (1,'$local','$local','sent')");
    $pdo->exec("INSERT INTO document_types (name,slug) VALUES ('Test','test')");
    $pdo->exec("INSERT INTO employee_documents (employee_id,document_type_id,original_file_name,stored_file_name,file_path,file_size,mime_type)
        VALUES (1,1,'a','a','a',1,'text/plain')");
    $pdo->exec("INSERT INTO document_expiry_notifications (employee_id,employee_document_id,document_type_id,reminder_days) VALUES (1,1,1,7)");
    $pdo->exec("INSERT INTO reminder_deliveries (reminder_id,user_id,next_try) VALUES (1,1,'$local'),(1,2,'2026-07-11 00:30:00')");
    $pdo->exec("INSERT INTO job_status (job,started_at) VALUES ('test','$local')");
    $marker = static fn() => $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='openhr_timestamp_storage'")->fetchColumn();
    $first = static fn() => $pdo->query('SELECT clock_in_at FROM attendance_records WHERE employee_id=1')->fetchColumn();
    $check(257, $run(false));
    $check(false, $marker());
    $check($local, $first());
    foreach (['2026-03-29 01:30:00' => 'Invalid', '2026-10-25 01:30:00' => 'Ambiguous'] as $bad => $reason) {
        $pdo->exec("UPDATE rtw_checks SET checked_at='$bad' WHERE check_type='manual'");
        $reject("$reason local time at rtw_checks.checked_at");
        $check(false, $marker());
        $check($local, $first());
    }
    $pdo->exec("UPDATE rtw_checks SET checked_at='$local', updated_at=NULL WHERE check_type='manual'");
    $check(257, $run(true));
    $check('utc-v1', $marker());
    $check(251, (int) $pdo->query("SELECT COUNT(*) FROM attendance_records WHERE clock_in_at='$companyUtc' AND attendance_date='2026-07-10' AND clock_out_at IS NULL")->fetchColumn());
    $check(null, $pdo->query('SELECT clock_in_at FROM attendance_records WHERE employee_id=252')->fetchColumn());
    $check([[$companyUtc, null], [$dbUtc, null]], $pdo->query('SELECT checked_at, updated_at FROM rtw_checks ORDER BY id')->fetchAll(PDO::FETCH_NUM));
    $check([$dbUtc, $companyUtc], $pdo->query('SELECT attempted_at,sent_at FROM rtw_reminders')->fetch(PDO::FETCH_NUM));
    $check([$dbUtc, '2026-07-10 18:45:00'], $pdo->query('SELECT next_try FROM reminder_deliveries ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN));
    $check($dbUtc, $pdo->query('SELECT started_at FROM job_status')->fetchColumn());
    $reject('marker already exists');
    $check($companyUtc, $first());
    echo "UTC migration, rollback, pagination and repeat-run checks passed.\n";
} finally {
    $pdo->exec("DROP DATABASE $name");
}
