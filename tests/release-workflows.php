<?php
declare(strict_types=1);

// Intentionally leaves synthetic rows. Run last on a disposable wizard install only.
namespace App\Core;
use App\Services\{RuntimeGrants, NotificationService, ActivityLogger};

final class Mailer
{
    public static int $calls = 0;
    public static function send(string $to, string $subject, string $body): bool
    {
        return ++self::$calls !== 1;
    }
}
function verify(bool $ok, string $label): void
{
    if (!$ok) {
        throw new \RuntimeException($label);
    }
}
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable') {
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$config = require BASE_PATH . '/config/database.php';
verify($config['host'] === '127.0.0.1' && preg_match('/^openhr_pilot[0-9]+$/D', $config['database'])
    && (int) $config['port'] === 33918, 'Refusing non-test database');
$db = Database::connection();
$one = fn ($sql) => $db->query($sql)->fetchColumn();
$admin = (int) $one("SELECT id FROM users WHERE email='admin@openhr.test'");
verify($admin > 0, 'Missing test admin');
$user = 'qa_' . bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(20));
$db->exec("CREATE USER '$user'@'127.0.0.1' IDENTIFIED BY '$password'");
try {
    foreach (RuntimeGrants::statements($db, $user, '127.0.0.1') as $sql) {
        $db->exec($sql);
    }
    $restricted = new \PDO('mysql:host=127.0.0.1;port=33918;dbname='.$config['database'], $user, $password);
    $restricted->exec("INSERT INTO activity_logs(action_type) VALUES('qa_insert')");
    foreach (["UPDATE activity_logs SET note='test' WHERE 0", "DELETE FROM activity_logs WHERE 0",
        "DELETE FROM employees WHERE 0", "DELETE FROM users WHERE 0"] as $sql) {
        try {
            $restricted->exec($sql);
            throw new \RuntimeException('Excess privilege: '.$sql);
        } catch (\PDOException $error) {
            verify($error->errorInfo[1] === 1142, 'Unexpected grants error');
        }
    }
} finally {
    $db->exec("DROP USER '$user'@'127.0.0.1'");
}
ActivityLogger::log(null,'employee_updated','legal_name','before','after','Correction reference');
$row = Database::fetch('SELECT * FROM activity_logs ORDER BY id DESC LIMIT 1');
verify(!$row['old_value'] && !$row['new_value'] && $row['note']==='Correction reference','Redaction');
echo "Runtime grant denials and correction history passed.\n";
$employee = (int) $one("SELECT id FROM employees WHERE employee_number='DEMO001'");
$manager = (int) $one("SELECT id FROM employees WHERE employee_number='DEMO003'");
verify($employee && $manager, 'Missing demo team');
$db->exec("UPDATE employees SET manager_id=$manager WHERE id=$employee");
$db->exec("UPDATE employee_documents SET deleted_at=NOW()");
$db->exec("INSERT INTO employee_documents(employee_id,document_type_id,original_file_name,stored_file_name,file_path,file_size,mime_type,expiry_date,visibility)
    SELECT $employee,id,'example.pdf','example.pdf','example.pdf',100,'application/pdf',CURDATE()+INTERVAL 29 DAY,'employee' FROM document_types LIMIT 1");
$id = (int) $db->lastInsertId();
$db->exec("UPDATE notification_settings SET setting_value='1' WHERE setting_key='email_document_expiry'");
$run = fn () => NotificationService::createDocumentExpiryReminders();
verify($run() === 1 && Mailer::$calls >= 3, 'Catch-up recipients');
$first = Mailer::$calls;
verify($run() === 0 && Mailer::$calls === $first,'Deduplication');
$db->exec('UPDATE reminder_deliveries SET next_try=NOW() WHERE sent_at IS NULL');
verify($run() === 0 && Mailer::$calls === $first+1, 'Retry only failed recipient');
$db->exec("UPDATE employee_documents SET expiry_date=CURDATE()+INTERVAL 365 DAY WHERE id=$id");
verify($run() === 0 && $one("SELECT status FROM document_expiry_notifications WHERE employee_document_id=$id")==='resolved','Renewal');
$db->exec("UPDATE employee_documents SET expiry_date=CURDATE()+INTERVAL 28 DAY WHERE id=$id");
verify($run()===1 && $run()===0,'New cycle');
echo "Reminder catch-up, deduplication, retry and renewal passed.\n";
$token = 'openhr_'.bin2hex(random_bytes(24));
Database::query("INSERT INTO api_tokens(name,token_prefix,token_hash,scopes,created_by) VALUES ('QA','qa',?,'employees:read,attendance:read,leave:read',?)",[hash('sha256',$token),$admin]);
$tokenId = (int) $db->lastInsertId();
try {
    $db->beginTransaction();
    for ($i=1;$i<=501;$i++) {
        $db->exec("INSERT INTO employees(employee_number,legal_name) VALUES('PAGE$i','Repeated name')");
    }
    foreach ([0,1,2] as $days) {
        $db->exec("INSERT INTO attendance_records(employee_id,attendance_date,late_arrival,clock_in_at,clock_out_at)
            SELECT id,CURDATE()-INTERVAL $days DAY,1,CURDATE()-INTERVAL $days DAY,CURDATE()-INTERVAL $days DAY+INTERVAL 1 HOUR FROM employees WHERE employee_number LIKE 'PAGE%'");
        $db->exec("INSERT INTO leave_requests(employee_id,leave_type_id,start_date,end_date,total_days)
            SELECT id,(SELECT MIN(id) FROM leave_types),CURDATE()-INTERVAL $days DAY,CURDATE()-INTERVAL $days DAY,1 FROM employees WHERE employee_number LIKE 'PAGE%'");
    }
    $db->commit();
    foreach (['limit=501','limit=0','cursor=invalid','cursor=999999999'] as $query) {
        $curl = curl_init('http://127.0.0.1:18918/api/v1/employees?'.$query);
        curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token], CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
        curl_exec($curl);
        verify(curl_getinfo($curl,CURLINFO_HTTP_CODE)===400,'Bad page accepted');
    }
    foreach (['employees'=>500,'attendance'=>1000,'leave'=>1000] as $feed=>$limit) {
        $cursor = 0;
        $seen = [];
        do {
            $curl = curl_init("http://127.0.0.1:18918/api/v1/$feed?limit=$limit&cursor=$cursor");
            curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token], CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
            $page = json_decode(curl_exec($curl),true);
            verify(curl_getinfo($curl,CURLINFO_HTTP_CODE)===200 && isset($page['data']) && count($page['data'])<=$limit, "$feed response");
            foreach ($page['data'] as $item) {
                if (str_starts_with($item['employee_number'],'PAGE')) {
                    $key = json_encode($item);
                    verify(!isset($seen[$key]), "$feed duplicate");
                    $seen[$key] = true;
                }
            }
            $cursor = $page['next_cursor'];
        } while ($cursor);
        verify(count($seen)===($limit===500?501:1503), "$feed incomplete");
        echo "$feed pages passed.\n";
    }
} finally {
    $db->exec("DELETE FROM api_tokens WHERE id=$tokenId");
}
// Cross the old 5,000-row CSV cutoff after verifying the API fixture.
for ($day=3; $day<=10; $day++) {
    $db->exec("INSERT INTO attendance_records(employee_id,attendance_date,clock_in_at,clock_out_at)
        SELECT id,CURDATE()-INTERVAL $day DAY,CURDATE()-INTERVAL $day DAY,CURDATE()-INTERVAL $day DAY+INTERVAL 1 HOUR
        FROM employees WHERE employee_number LIKE 'PAGE%'");
}
$db->exec("INSERT INTO attendance_records(employee_id,attendance_date,clock_in_at,missing_checkout)
    SELECT id,CURDATE()-INTERVAL 11 DAY,CURDATE()-INTERVAL 11 DAY,1 FROM employees WHERE employee_number='PAGE1'");
