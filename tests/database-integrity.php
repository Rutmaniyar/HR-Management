<?php

declare(strict_types=1);

$db = require dirname(__DIR__) . '/config/database.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['host'], $db['port'] ?? '3306', $db['database'], $db['charset'] ?? 'utf8mb4'),
    $db['username'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$issues = [];
$foreignKeys = $pdo->query(
    'SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
     FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL'
)->fetchAll();
$identifier = static fn (string $name): string => '`' . str_replace('`', '``', $name) . '`';
foreach ($foreignKeys as $key) {
    $table = $identifier($key['TABLE_NAME']);
    $column = $identifier($key['COLUMN_NAME']);
    $parent = $identifier($key['REFERENCED_TABLE_NAME']);
    $parentColumn = $identifier($key['REFERENCED_COLUMN_NAME']);
    $count = (int) $pdo->query("SELECT COUNT(*) FROM {$table} child LEFT JOIN {$parent} parent ON child.{$column} = parent.{$parentColumn} WHERE child.{$column} IS NOT NULL AND parent.{$parentColumn} IS NULL")->fetchColumn();
    if ($count) {
        $issues[] = "{$key['TABLE_NAME']}.{$key['COLUMN_NAME']}: {$count} orphaned rows";
    }
}

$invariants = [
    'closed attendance duration' => 'SELECT COUNT(*) FROM attendance_records WHERE clock_out_at IS NOT NULL AND (clock_out_at < clock_in_at OR total_minutes <> TIMESTAMPDIFF(MINUTE, clock_in_at, clock_out_at))',
    'leave allocation values' => 'SELECT COUNT(*) FROM leave_allocations WHERE allocated_days < 0 OR used_days < 0 OR period_end < period_start',
    'payroll period dates' => 'SELECT COUNT(*) FROM payroll_periods WHERE end_date < start_date OR pay_date < end_date',
    'payslip arithmetic' => 'SELECT COUNT(*) FROM payslips WHERE ABS(net_pay - (gross_pay - total_deductions)) > 0.01',
    'shift dates' => 'SELECT COUNT(*) FROM shifts WHERE ends_at <= starts_at',
    'time-entry dates' => 'SELECT COUNT(*) FROM time_entries WHERE ended_at <= started_at',
];
foreach ($invariants as $label => $sql) {
    $count = (int) $pdo->query($sql)->fetchColumn();
    if ($count) {
        $issues[] = "{$label}: {$count} invalid rows";
    }
}

$triggers = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()')->fetchColumn();
if ($issues) {
    fwrite(STDERR, "Database integrity failed:\n- " . implode("\n- ", $issues) . "\n");
    exit(1);
}
echo 'Database integrity passed (' . count($foreignKeys) . ' foreign keys, ' . count($invariants) . " value checks, {$triggers} SQL triggers).\n";
