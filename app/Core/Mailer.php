<?php

namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;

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
            app_log('SMTP delivery failed (' . $exception::class . ').');
            return false;
        }
    }

    private static function smtp(array $settings, string $to, string $subject, string $body): bool
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = trim((string) $settings['host']);
        $mail->Port = (int) ($settings['port'] ?: 587);
        $mail->Timeout = 10;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->SMTPSecure = match ($settings['encryption']) {
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,
            'tls' => PHPMailer::ENCRYPTION_STARTTLS,
            'none' => '',
            default => throw new \InvalidArgumentException('Unsupported SMTP encryption.'),
        };
        if (!empty($settings['username'])) {
            $mail->SMTPAuth = true;
            $mail->Username = $settings['username'];
            $mail->Password = Encryption::decrypt($settings['password_encrypted'] ?? '');
        }
        $mail->setFrom(Security::headerSafeAddress($settings['from_email'] ?: $settings['username']), $settings['from_name'] ?: 'HR System');
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $body;
        return $mail->send();
    }
}
