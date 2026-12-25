<?php
declare(strict_types=1);

namespace App\Core;

// Isolated mail sink. Never send test messages to actual mailboxes.
final class Mailer
{
    public static array $mail = [];
    public static bool $deliver = true;
    public static function send(string $email, string $subject, string $body): bool
    {
        self::$mail[$email] = $body;
        return self::$deliver;
    }
}

use App\Services\AccountSecurity;
use OTPHP\TOTP;
use PDO;
use RuntimeException;
use DomainException;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
foreach (['Core/Validator', 'Core/Auth', 'Core/Database', 'Core/Request', 'Core/Encryption', 'Services/ActivityLogger', 'Services/AccountSecurity'] as $file) {
    require_once $root . '/app/' . $file . '.php';
}
function check(bool $result, string $name): void
{
    if (!$result) {
        throw new RuntimeException($name);
    }
}
function reject(callable $callback): void
{
    try {
        $callback();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Expected a rejected request');
}
check(Validator::strongPassword('A long safe phrase for testing'), 'Passphrase');
check(!Validator::strongPassword(str_repeat('abC!', 19)), 'Hash length limit');
check(!Validator::strongPassword("Pass123\0xxxxxxxxxxxxx"), 'Null byte rejection');
$otp = TOTP::create();
$now = 1750000000;
$step = intdiv($now, 30);
check(AccountSecurity::matchStep($otp->getSecret(), $otp->at($now), $now, 0) === $step, 'TOTP');
check(AccountSecurity::matchStep($otp->getSecret(), $otp->at($now), $now, $step) === null, 'TOTP replay');
if (!getenv('IDENTITY_TEST_PORT')) {
    echo "Account unit checks passed. Supply IDENTITY_TEST_PORT for disposable MariaDB tests.\n";
    exit;
}
$port = (int) getenv('IDENTITY_TEST_PORT');
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', getenv('IDENTITY_TEST_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec('CREATE DATABASE IF NOT EXISTS identity_test');
$pdo->exec('USE identity_test');
(new \ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
foreach ([
    'users (id INT PRIMARY KEY, email VARCHAR(190) UNIQUE, name TEXT, password_hash TEXT, auth_version INT, status TEXT, deleted_at DATETIME, email_verified_at DATETIME, last_login_at DATETIME, updated_at DATETIME)',
    'employees (id INT, user_id INT, deleted_at DATETIME, employee_number TEXT, legal_name TEXT, manager_id INT)',
    'login_attempts (email VARCHAR(190), ip_address VARCHAR(64), success INT, attempted_at DATETIME)',
    'password_resets (email VARCHAR(190), used_at DATETIME)',
    'activity_logs (employee_id INT, user_id INT, action_type TEXT, field_name TEXT, old_value TEXT, new_value TEXT, note TEXT, ip_address TEXT, created_at DATETIME)',
    'account_factors (user_id INT PRIMARY KEY, secret_ciphertext TEXT, recovery_hashes TEXT, last_step BIGINT)',
] as $table) {
    $pdo->exec("CREATE TEMPORARY TABLE $table ENGINE=InnoDB");
}
define('BASE_PATH', sys_get_temp_dir() . '/openhr-auth-' . bin2hex(random_bytes(12)));
mkdir(BASE_PATH . '/config', 0700, true);
session_start();
try {
    $email = 'first@example.invalid';
    $new = 'second@example.invalid';
    $password = bin2hex(random_bytes(20));
    Database::query('INSERT INTO users (id, email, password_hash, auth_version, status) VALUES (1,?,?,0,"active")', [$email,password_hash($password, PASSWORD_DEFAULT)]);
    Database::query('INSERT INTO password_resets (email) VALUES (?), (?)', [$email, $new]);
    check(Auth::attempt($email, $password), 'Initial login');
    $user = Auth::user();
    Mailer::$deliver = false;
    reject(fn () => AccountSecurity::requestEmail($user, $new, ''));
    check(!isset($_SESSION['pending_email']), 'Failed delivery');
    Mailer::$deliver = true;
    unset($_SESSION['email_sent_at']);
    AccountSecurity::requestEmail($user, $new, '');
    preg_match('/code: ([a-f0-9]+)/', Mailer::$mail[$email], $oldCode);
    preg_match('/code: ([a-f0-9]+)/', Mailer::$mail[$new], $newCode);
    $_SESSION['pending_email']['until'] = time() - 1;
    reject(fn () => AccountSecurity::confirmEmail($user, $oldCode[1], $newCode[1]));
    check(!isset($_SESSION['pending_email']), 'Expired challenge removed');
    unset($_SESSION['email_sent_at']);
    AccountSecurity::requestEmail($user, $new, '');
    preg_match('/code: ([a-f0-9]+)/', Mailer::$mail[$email], $oldCode);
    preg_match('/code: ([a-f0-9]+)/', Mailer::$mail[$new], $newCode);
    // Another account claims the target address while the codes are in transit.
    Database::query('INSERT INTO users (id,email,password_hash,auth_version,status) VALUES (2,?,?,0,"active")', [$new,password_hash($password, PASSWORD_DEFAULT)]);
    reject(fn () => AccountSecurity::confirmEmail($user, $oldCode[1], $newCode[1]));
    check(!isset($_SESSION['pending_email']), 'Claim conflict invalidates both codes');
    check((int) Database::fetch('SELECT auth_version FROM users WHERE id=1')['auth_version'] === 0, 'Failed claim rolls back session revocation');
    Database::query('DELETE FROM users WHERE id=2');
    unset($_SESSION['email_sent_at']);
    AccountSecurity::requestEmail($user, $new, '');
    preg_match('/code: ([a-f0-9]+)/', Mailer::$mail[$email], $oldCode);
    preg_match('/code: ([a-f0-9]+)/', Mailer::$mail[$new], $newCode);
    reject(fn () => AccountSecurity::confirmEmail($user, $oldCode[1], ''));
    check(Database::fetch('SELECT email FROM users')['email'] === $email, 'One inbox cannot confirm');
    AccountSecurity::confirmEmail($user, $oldCode[1], $newCode[1]);
    reject(fn () => AccountSecurity::confirmEmail($user, $oldCode[1], $newCode[1]));
    check(!Database::fetch('SELECT email FROM password_resets WHERE used_at IS NULL'), 'Invalidate resets');
    check(Auth::attempt($new, $password) && $_SESSION['auth_version'] === 1, 'Login moved');
    $user = Auth::user();
    AccountSecurity::startSetup($user, '');
    $key = Encryption::decrypt($_SESSION['setup']['secret']);
    $code = TOTP::create($key)->at(time());
    AccountSecurity::finishSetup($user, $code);
    $codes = $_SESSION['recovery_once'];
    $factor = Database::fetch('SELECT * FROM account_factors');
    check(count($codes) === 8 && !str_contains($factor['secret_ciphertext'], $key) && !str_contains($factor['recovery_hashes'], $codes[0]), 'Storage');
    check(!Auth::attempt($new, $password) && !Auth::check(), 'No access until second factor');
    check(!Auth::verifyChallenge($code), 'Reject reuse');
    check(Auth::verifyChallenge($codes[0]) && Auth::check(), 'Recovery');
    check(!Auth::attempt($new, $password) && !Auth::verifyChallenge($codes[0]), 'One-use recovery');
    check(Auth::verifyChallenge(TOTP::create($key)->at(time()+30)), 'App sign in');
    check(!Auth::attempt($new, $password), 'Pending');
    Database::query('UPDATE users SET auth_version = auth_version + 1 WHERE id = 1');
    check(!Auth::verifyChallenge($codes[1]), 'Revocation');
    for ($i=0; $i<5; ++$i) {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.' . $i;
        Auth::recordAttempt($new, false);
    }
    check(!Auth::allowAttempt($new), 'Account limit');
    for ($i=0; $i<20; ++$i) {
        Auth::recordAttempt("test$i@example.invalid", false);
    }
    check(!Auth::allowAttempt('unrelated@example.invalid'), 'IP limit');
    echo "Account security checks passed with temporary tables and stub mail.\n";
} finally {
    session_destroy();
    if (is_file(BASE_PATH . '/config/app.key.php')) {
        unlink(BASE_PATH . '/config/app.key.php');
    }
    rmdir(BASE_PATH . '/config');
    rmdir(BASE_PATH);
}
