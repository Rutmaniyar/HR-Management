<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(2);
}

use App\Services\LicenseService;
require dirname(__DIR__) . '/app/Services/LicenseService.php';
$script = dirname(__DIR__) . '/tools/licensing/publish.php';
$tmp = sys_get_temp_dir() . '/openhr-license-' . bin2hex(random_bytes(10));
$dir = "$tmp/licenses";
$id = 'qa_A1-123456';
$path = "$dir/$id.json";
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$start = static function (array $args) use ($script): array {
    $process = proc_open([PHP_BINARY, $script, ...$args], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start publisher.');
    }
    return [$process, $pipes];
};
$finish = static function (array $job, bool $success = true) use ($check): void {
    [$process, $pipes] = $job;
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $check($code === ($success ? 0 : 1), "Unexpected exit $code. $output");
    $check(!str_contains($output, 'PRIVATE KEY'), 'Key material in logs.');
};
$check(mkdir($tmp, 0700), 'Could not create isolated directory.');
try {
    mkdir($dir, 0700);
    putenv("OPENHR_LICENSE_DIRECTORY=$dir");
    putenv("OPENHR_LICENSE_PRIVATE_KEY_FILE=$tmp/key.pem");
    $options = ['private_key_bits'=>2048, 'private_key_type'=>OPENSSL_KEYTYPE_RSA];
    if (is_file('C:/xampp/apache/conf/openssl.cnf')) {
        $options['config'] = 'C:/xampp/apache/conf/openssl.cnf';
    }
    $key = openssl_pkey_new($options);
    $check(openssl_pkey_export_to_file($key, "$tmp/key.pem", null, $options), 'Key export failed.');
    $public = openssl_pkey_get_details($key)['key'];
    $verify = static function (string $status) use ($check, $path, $id, $public): int {
        $outer = json_decode(file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
        $bytes = base64_decode($outer['payload'], true);
        $sig = base64_decode($outer['signature'], true);
        $check(openssl_verify($bytes, $sig, $public, OPENSSL_ALGO_SHA256) === 1, 'Invalid signature.');
        $license = json_decode($bytes, true, 8, JSON_THROW_ON_ERROR);
        $check($license['installation'] === $id && $license['status'] === $status
            && is_int($license['issued_at']) && is_int($license['expires_at'])
            && $license['issued_at'] <= time() && $license['expires_at'] > time(), 'Invalid claims.');
        return $license['expires_at'];
    };
    foreach ([['issue', '../escape', '1'], ['issue', 'short', '1'], ['issue', str_repeat('A',81), '1'],
        ['issue', $id, '0'], ['renew', $id, '5'], ['suspend', $id], ['invalid', $id]] as $args) {
        $finish($start($args), false);
    }
    $finish($start(['issue', $id, '30']));
    $expiry = $verify('active');
    $original = file_get_contents($path);
    define('BASE_PATH', $tmp);
    mkdir("$tmp/storage", 0700);
    putenv("OPENHR_LICENSE_ID=$id");
    putenv("OPENHR_LICENSE_URL=https://licenses.example.org/$id.json");
    putenv("OPENHR_LICENSE_PUBLIC_KEY_PEM=$public");
    $check(!LicenseService::writable(), 'No signed cache.');
    LicenseService::accept($original);
    touch("$tmp/storage/license.json", time()-259201);
    clearstatcache();
    $check(!LicenseService::writable(), 'Stale cache.');
    LicenseService::accept($original);
    $check(LicenseService::writable(), 'Active license.');
    $finish($start(['issue', $id, '90']), false);
    $check(file_get_contents($path) === $original, 'Duplicate issue altered license.');
    $finish($start(['suspend', $id]));
    $check($verify('suspended') === $expiry, 'Suspension changed expiry.');
    LicenseService::accept(file_get_contents($path));
    $check(!LicenseService::writable(), 'Suspended license.');
    try {
        LicenseService::accept($original);
        throw new LogicException('Replay accepted.');
    } catch (RuntimeException) {}
    $one = $start(['renew', $id, '3']);
    $two = $start(['renew', $id, '7']);
    $finish($one);
    $finish($two);
    $check($verify('suspended') === $expiry + 10 * 86400, 'Lost concurrent renewal.');
    $finish($start(['reactivate', $id]));
    $check($verify('active') === $expiry + 10 * 86400, 'Reactivation changed expiry.');
    LicenseService::accept(file_get_contents($path));
    $check(LicenseService::writable(), 'Reactivated.');
    $other = 'other_123';
    file_put_contents("$dir/$other.json", $original);
    $finish($start(['renew', $other, '5']), false);
    $bad = json_decode($original, true);
    $bad['payload'] = base64_encode('{}');
    $bad = json_encode($bad);
    file_put_contents($path, $bad);
    $finish($start(['suspend', $id]), false);
    $check(file_get_contents($path) === $bad, 'Tampered license overwritten.');
    $expired = json_encode(['installation'=>$id, 'status'=>'suspended', 'issued_at'=>time()-86400, 'expires_at'=>time()-1]);
    openssl_sign($expired, $signature, $key, OPENSSL_ALGO_SHA256);
    file_put_contents($path, json_encode(['payload'=>base64_encode($expired), 'signature'=>base64_encode($signature)]));
    $finish($start(['reactivate', $id]), false);
    $finish($start(['suspend', $id]), false);
    $startTime = time();
    $finish($start(['renew', $id, '1']));
    $check($verify('suspended') >= $startTime + 86400, 'Expired renewal lost time.');
    $check(!glob("$dir/.license-*"), 'Temporary publication file left behind.');
    echo "License signatures, status changes, concurrent renewal, expiry and tamper checks passed.\n";
} finally {
    foreach (new FilesystemIterator($dir) as $file) {
        unlink($file->getPathname());
    }
    rmdir($dir);
    if (is_file("$tmp/key.pem")) {
        unlink("$tmp/key.pem");
    }
    if (is_dir("$tmp/storage")) {
        foreach (new FilesystemIterator("$tmp/storage") as $file) unlink($file->getPathname());
        rmdir("$tmp/storage");
    }
    rmdir($tmp);
}
