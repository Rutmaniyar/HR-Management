<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\PayrollService;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable') {
    exit(2);
}
$config = require dirname(__DIR__) . '/config/database.php';
if ($config['host'] !== '127.0.0.1' || (int) $config['port'] !== 33918 || !preg_match('/^openhr_pilot[0-9]+$/D', $config['database'])) {
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$admin = (int) Database::fetch("SELECT id FROM users WHERE email='admin@openhr.test'")['id'];
if (isset($argv[2])) {
    try {
        PayrollService::publish((int) $argv[2], $admin);
        echo 'published';
    } catch (InvalidArgumentException $e) {
        echo $e->getMessage() === 'Select a draft payroll run to publish.' ? 'stale' : 'error';
    }
    exit;
}
$employee = Database::fetch("SELECT id,user_id FROM employees WHERE employee_number='DEMO002'");
$period = Database::insert("INSERT INTO payroll_periods(name,start_date,end_date) VALUES('QA concurrency','2034-03-01','2034-03-31')");
$run = Database::insert('INSERT INTO payroll_runs(payroll_period_id,created_by) VALUES(?,?)',[$period,$employee['user_id']]);
Database::query('INSERT INTO payslips(payroll_run_id,employee_id,gross_pay,total_deductions,net_pay) VALUES (?,?,3000,450,2550)',[$run,$employee['id']]);
$prior = PayrollService::dualControl();
PayrollService::setPolicy(true,'QA two-person review');
try {
    PayrollService::publish($run,(int) $employee['user_id']);
    throw new RuntimeException('Preparer published own run');
} catch (InvalidArgumentException $e) {
    if (!str_contains($e->getMessage(),'different payroll officer')) {
        throw $e;
    }
}
$workers = [];
Database::transaction(function () use ($run, &$workers) {
    Database::fetch('SELECT id FROM payroll_runs WHERE id=? FOR UPDATE', [$run]);
    for ($i=0;$i<2;$i++) {
        $process = proc_open([PHP_BINARY,__FILE__,'--disposable',(string) $run], [1=>['pipe','w']], $pipes);
        $workers[] = [$process,$pipes[1]];
    }
    usleep(350000);
});
$outcomes = [];
foreach ($workers as [$process,$stdout]) {
    $outcomes[] = stream_get_contents($stdout);
    fclose($stdout);
    if (proc_close($process)) {
        throw new RuntimeException('Worker error');
    }
}
sort($outcomes);
PayrollService::setPolicy($prior,'QA reset');
$events = Database::fetch("SELECT COUNT(*) AS total FROM activity_logs WHERE action_type='payroll_run_published' AND new_value=?",[$run]);
if ($outcomes !== ['published','stale'] || (int) $events['total'] !== 1) {
    throw new RuntimeException('Publication was not unique');
}
echo "Preparer denial and simultaneous payroll publication passed.\n";
