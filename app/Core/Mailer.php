<?php

namespace App\Core;

final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        try {
            $to = Security::headerSafeAddress($to);
        } catch (\InvalidArgumentException) {
            return false;
        }

        $settings = Database::fetch('SELECT * FROM smtp_settings ORDER BY id DESC LIMIT 1');
        if (!$settings || empty($settings['host'])) {
            $headers = "From: HR System <no-reply@localhost>\r\nContent-Type: text/plain; charset=UTF-8";
            $sent = @mail($to, $subject, $body, $headers);
            if (!$sent) {
                app_log('Mail send failed: PHP mail() returned false.');
            }
            return $sent;
        }

        try {
            return self::smtp($settings, $to, $subject, $body);
        } catch (\Throwable $exception) {
            app_log('Mail send failed: ' . $exception->getMessage());
            return false;
        }
    }

    private static function smtp(array $settings, string $to, string $subject, string $body): bool
    {
        $host = trim(str_replace(["\r", "\n"], '', (string) $settings['host']));
        $port = (int) ($settings['port'] ?: 587);
        $transportHost = $settings['encryption'] === 'ssl' ? 'ssl://' . $host : $host;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);
        $socket = stream_socket_client($transportHost . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new \RuntimeException($errstr ?: 'SMTP connection failed.');
        }

        self::expect($socket, [220]);
        self::command($socket, 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), [250]);

        if ($settings['encryption'] === 'tls') {
            self::command($socket, 'STARTTLS', [220]);
            stream_context_set_option($socket, 'ssl', 'verify_peer', true);
            stream_context_set_option($socket, 'ssl', 'verify_peer_name', true);
            stream_context_set_option($socket, 'ssl', 'SNI_enabled', true);
            stream_context_set_option($socket, 'ssl', 'peer_name', $host);
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            self::command($socket, 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), [250]);
        }

        if (!empty($settings['username'])) {
            self::command($socket, 'AUTH LOGIN', [334]);
            self::command($socket, base64_encode((string) $settings['username']), [334]);
            self::command($socket, base64_encode(Encryption::decrypt($settings['password_encrypted'] ?? '')), [235]);
        }

        $from = Security::headerSafeAddress($settings['from_email'] ?: $settings['username']);
        $to = Security::headerSafeAddress($to);
        $fromName = $settings['from_name'] ?: 'HR System';
        self::command($socket, 'MAIL FROM:<' . $from . '>', [250]);
        self::command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
        self::command($socket, 'DATA', [354]);
        $headers = [
            'From: ' . self::encodeHeader($fromName) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeHeader($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ];
        fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $body) . "\r\n.\r\n");
        self::expect($socket, [250]);
        self::command($socket, 'QUIT', [221]);
        fclose($socket);
        return true;
    }

    private static function command($socket, string $command, array $codes): void
    {
        fwrite($socket, $command . "\r\n");
        self::expect($socket, $codes);
    }

    private static function expect($socket, array $codes): void
    {
        $line = '';
        do {
            $line = fgets($socket, 515) ?: '';
        } while (isset($line[3]) && $line[3] === '-');

        $code = (int) substr($line, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException('Unexpected SMTP response: ' . trim($line));
        }
    }

    private static function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
}
