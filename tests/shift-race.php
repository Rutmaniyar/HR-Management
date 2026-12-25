<?php
declare(strict_types=1);

// Both PHP servers use the same disposable installation and storage/sessions directory.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable') {
    exit(2);
}
$base = dirname(__DIR__);
$config = require "$base/config/database.php";
if ($config['host'] !== '127.0.0.1' || (int) $config['port'] !== 33918 || !preg_match('/^openhr_pilot[0-9]+$/D', $config['database'])) {
    exit(2);
}
$db = new PDO('mysql:host=127.0.0.1;port=33918;dbname='.$config['database'], $config['username'], $config['password']);
session_save_path("$base/storage/sessions");
session_name('hr_system_session');
$requests = [];
$agent = 'OpenHR-Scheduling-QA';
foreach (['admin@openhr.test','qa-hr@openhr.test'] as $index=>$email) {
    $user = $db->query('SELECT id,auth_version FROM users WHERE email='.$db->quote($email))->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        throw new RuntimeException('Missing fixture reviewer');
    }
    session_id(bin2hex(random_bytes(16)));
    session_start();
    $_SESSION = [
        'user_id'=>(int) $user['id'], 'auth_version'=>(int) $user['auth_version'],
        '_csrf'=>bin2hex(random_bytes(32)), '_fingerprint'=>hash('sha256',$agent),
        '_created'=>time(), '_last_activity'=>time(),
    ];
    $requests[] = [18918+$index, session_id(), $_SESSION['_csrf']];
    session_write_close();
}
$post = static function (string $path, array $forms) use ($requests, $agent): void {
    $multi = curl_multi_init();
    $handles = [];
    foreach ($forms as $i=>$form) {
        [$port,$session,$csrf] = $requests[$i];
        $handle = curl_init("http://127.0.0.1:$port/scheduling/$path");
        curl_setopt_array($handle, [
            CURLOPT_USERAGENT=>$agent, CURLOPT_COOKIE=>"hr_system_session=$session",
            CURLOPT_POSTFIELDS=>http_build_query(['_csrf'=>$csrf]+$form),
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10,
        ]);
        curl_multi_add_handle($multi,$handle);
        $handles[] = $handle;
    }
    do {
        $result = curl_multi_exec($multi,$running);
        if ($result !== CURLM_OK) {
            throw new RuntimeException('Concurrent request error');
        }
        if ($running) {
            curl_multi_select($multi,0.2);
        }
    } while ($running);
    foreach ($handles as $handle) {
        $status = curl_getinfo($handle,CURLINFO_HTTP_CODE);
        if ($status !== 302 || !str_ends_with(curl_getinfo($handle,CURLINFO_REDIRECT_URL),'/scheduling')) {
            throw new RuntimeException("Unexpected response for $path ($status)");
        }
        curl_multi_remove_handle($multi,$handle);
    }
};
$employees = $db->query("SELECT id FROM employees WHERE employee_number IN ('DEMO001','DEMO002','DEMO003') ORDER BY employee_number")->fetchAll(PDO::FETCH_COLUMN);
if (count($employees)!==3) {
    throw new RuntimeException('Missing demo team');
}
[$owner,$a,$b] = array_map('intval',$employees);
foreach ([true,false] as $same) {
    $day = $same ? '2036-01-11' : '2036-01-12';
    $db->exec("INSERT INTO shifts (employee_id,starts_at,ends_at) VALUES ($owner,'$day 09:00:00','$day 17:00:00')");
    $shift = (int) $db->lastInsertId();
    $ids = [];
    foreach ([$a,$b] as $target) {
        $db->exec("INSERT INTO shift_swap_requests (shift_id,requested_by_employee_id,target_employee_id) VALUES($shift,$owner,$target)");
        $ids[] = (int) $db->lastInsertId();
    }
    $post('swaps/decide',[
        ['id'=>$ids[0],'decision'=>'approved'],
        ['id'=>$ids[$same ? 0 : 1],'decision'=>'approved'],
    ]);
    $states = $db->query("SELECT status FROM shift_swap_requests WHERE shift_id=$shift ORDER BY status")->fetchAll(PDO::FETCH_COLUMN);
    sort($states);
    $match = $db->query("SELECT COUNT(*) FROM shifts s JOIN shift_swap_requests r ON s.id=r.shift_id
        JOIN activity_logs l ON l.new_value=r.id AND l.action_type='shift_swap_approved'
        WHERE s.id=$shift AND s.employee_id=r.target_employee_id AND r.status='approved'")->fetchColumn();
    if ($states!==['approved','cancelled'] || (int) $match!==1) {
        throw new RuntimeException('Conflicting, stale or missing swap outcome');
    }
}
if ($db->query('SELECT timezone FROM company_settings ORDER BY id LIMIT 1')->fetchColumn() !== 'Europe/London') {
    throw new RuntimeException('Clock-change fixtures require Europe/London');
}
foreach (['2026-03-29'=>180,'2026-10-25'=>300] as $day=>$minutes) {
    $marker = bin2hex(random_bytes(8));
    $post('time',[['employee_id'=>$owner,'started_at'=>$day.'T00:00:00','ended_at'=>$day.'T04:00','note'=>$marker]]);
    if ((int) $db->query("SELECT total_minutes FROM time_entries WHERE note='$marker'")->fetchColumn()!==$minutes) {
        throw new RuntimeException("Incorrect clock-change duration $day");
    }
}
echo "Simultaneous same and competing swaps and London clock-change submissions passed.\n";
