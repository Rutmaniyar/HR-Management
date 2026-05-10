<?php

namespace App\Core;

final class Encryption
{
    public static function encrypt(string $plainText): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipherText = openssl_encrypt($plainText, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipherText === false) {
            throw new \RuntimeException('Encryption failed.');
        }

        return 'v1:' . base64_encode($iv . $tag . $cipherText);
    }

    public static function decrypt(?string $payload): string
    {
        if ($payload === null || $payload === '') {
            return '';
        }

        if (!str_starts_with($payload, 'v1:')) {
            return base64_decode($payload, true) ?: '';
        }

        $decoded = base64_decode(substr($payload, 3), true);
        if ($decoded === false || strlen($decoded) < 28) {
            throw new \RuntimeException('Encrypted payload is invalid.');
        }

        $iv = substr($decoded, 0, 12);
        $tag = substr($decoded, 12, 16);
        $cipherText = substr($decoded, 28);
        $plainText = openssl_decrypt($cipherText, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plainText === false) {
            throw new \RuntimeException('Decryption failed.');
        }

        return $plainText;
    }

    public static function ensureKeyFile(): void
    {
        $file = BASE_PATH . '/config/app.key.php';
        if (is_file($file)) {
            return;
        }

        $key = base64_encode(random_bytes(32));
        $content = "<?php\n\nreturn '" . $key . "';\n";
        if (@file_put_contents($file, $content) === false) {
            throw new \RuntimeException('Could not write config/app.key.php.');
        }
    }

    private static function key(): string
    {
        $file = BASE_PATH . '/config/app.key.php';
        if (!is_file($file)) {
            self::ensureKeyFile();
        }

        $encoded = require $file;
        $key = base64_decode((string) $encoded, true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Application encryption key is invalid.');
        }

        return $key;
    }
}
