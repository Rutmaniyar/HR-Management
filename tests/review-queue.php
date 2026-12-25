<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\MigrationRunner;
use App\Services\ReviewQueue;

if (PHP_SAPI !== 'cli' || !getenv('OPENHR_REVIEW_TEST_PORT')) {
    fwrite(STDERR, "Set OPENHR_REVIEW_TEST_PORT and OPENHR_REVIEW_TEST_PASSWORD for a disposable local server.\n");
    exit(2);
}
$root = dirname(__DIR__);
foreach (['Core/Database', 'Core/Request', 'Core/Validator', 'Core/Auth', 'Services/ActivityLogger', 'Services/MigrationRunner', 'Services/ReviewQueue'] as $file) {
    require_once "$root/app/$file.php";
}
$port = (int) getenv('OPENHR_REVIEW_TEST_PORT');
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', getenv('OPENHR_REVIEW_TEST_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$db = 'openhr_reviews_' . bin2hex(random_bytes(8));
$pdo->exec("CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
function expectReview(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}
function rejectReview(bool $safety, array $data): void
{
    try {
        ReviewQueue::update($safety, $data);
    } catch (DomainException $exception) {
        return;
    }
    throw new RuntimeException('Expected rejection for ' . $data['kind']);
}

try {
    $pdo->exec("USE $db");
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
    foreach (explode(';', file_get_contents("$root/database/schema.sql")) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }
    MigrationRunner::run($pdo, "$root/database/migrations");
    $pdo->exec('INSERT IGNORE INTO roles(name,slug) VALUES ("Admin","company_admin"),("Manager","hr_manager")');
    foreach (['company_admin', 'company_admin', 'hr_manager'] as $index => $role) {
        $id = $index + 1;
        Database::query('INSERT INTO users(id,name,email,password_hash,status) VALUES (?, ?, ?, "unusable", "active")', [$id,"User$id","test$id@example.invalid"]);
        Database::query('INSERT INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE slug=?', [$id, $role]);
        Database::query('INSERT INTO employees(id,employee_number,user_id,legal_name,employment_status) VALUES (?,?,?,?,"active")', [$id, "EMP-$id",$id,"User$id"]);
    }
    $_SESSION = ['user_id'=>1,'auth_version'=>(int) $pdo->query('SELECT auth_version FROM users WHERE id=1')->fetchColumn()];
    $pdo->exec('INSERT INTO employee_tasks(employee_id, title, assigned_to, due_date) VALUES (1,"New task",2,CURDATE())');
    $pdo->exec('INSERT INTO sickness_records(employee_id,start_date,end_date,total_days,review_owner,review_due) VALUES (1,CURDATE(),CURDATE(),1,2,CURDATE())');
    $pdo->exec('INSERT INTO custom_field_definitions(name,field_key) VALUES ("Field","field")');
    $pdo->exec('INSERT INTO employee_custom_field_values(employee_id,custom_field_id,value_text,review_owner,review_due) VALUES (1,1,"private-value",2,CURDATE())');
    $pdo->exec('INSERT INTO safety_checks(title, due_date, assigned_to_employee_id) VALUES ("Check",CURDATE(),2)');
    $pdo->exec('INSERT INTO safety_events(event_type,occurred_at,description,followup_owner) VALUES ("incident", NOW(), "private-description",2)');
    $pdo->exec('INSERT INTO safety_certifications(employee_id,title,expiry_date,renewal_owner) VALUES (1,"Training",CURDATE(),2)');
    $pdo->exec('INSERT INTO risk_assessments(title,area,hazard,controls,owner_employee_id) VALUES ("Risk","Work","Obstacle","Signage",2)');
    expectReview(count(ReviewQueue::page(true, 1)) === 4, 'Four safety item types');
    expectReview(count(ReviewQueue::page(false, 1)) === 3, 'Three HR item types');
    expectReview(!str_contains(json_encode(ReviewQueue::page(false, 1)), 'private-value'), 'Hidden value');
    $request = ['id'=>1,'employee_id'=>1,'previous_owner'=>2,'due'=>'2027-01-10','owner'=>1];
    ReviewQueue::update(true, ['kind'=>'check'] + $request);
    rejectReview(true, ['kind'=>'check'] + $request);
    rejectReview(false, ['kind'=>'event'] + $request);
    rejectReview(true, ['kind'=>'risk','owner'=>999] + $request);
    rejectReview(false, ['kind'=>'return','due'=>'2027-02-31'] + $request);
    foreach (['event', 'certificate', 'field'] as $kind) {
        $close = ['kind'=>$kind,'action'=>'close'] + $request;
        ReviewQueue::update($kind !== 'field', $close);
        rejectReview($kind !== 'field', $close);
    }
    $pdo->exec('UPDATE employees SET employment_status="terminated" WHERE id=2');
    ReviewQueue::handover(2, 2);
    foreach ([true,false] as $safety) {
        $remaining = ReviewQueue::page($safety, 1);
        expectReview(count($remaining) === 2, 'Preserve closed items');
        foreach ($remaining as $row) {
            expectReview((int) $row['owner_id'] === 1, 'Open items transferred');
        }
    }
    expectReview((int) $pdo->query('SELECT COUNT(*) FROM activity_logs WHERE action_type="review_closed"')->fetchColumn() === 3, 'No duplicate closures');
    echo "Review ownership, stale decisions, transfer and privacy checks passed.\n";
} finally {
    $pdo->exec("DROP DATABASE $db");
}
