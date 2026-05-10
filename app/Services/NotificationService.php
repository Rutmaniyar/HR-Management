<?php

namespace App\Services;

use App\Core\Mailer;
use App\Core\Database;

final class NotificationService
{
    public static function notify(?int $userId, ?int $employeeId, string $title, string $body, string $type = 'info'): void
    {
        Database::query(
            'INSERT INTO notifications (user_id, employee_id, type, title, body, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$userId, $employeeId, $type, $title, $body]
        );
    }

    public static function createDocumentExpiryReminders(): int
    {
        $setting = Database::fetch('SELECT setting_value FROM notification_settings WHERE setting_key = "document_expiry_intervals" LIMIT 1');
        $intervals = array_filter(array_map('intval', explode(',', $setting['setting_value'] ?? '90,60,30,7,0')));
        $count = 0;

        foreach ($intervals as $days) {
            $documents = Database::fetchAll(
                'SELECT d.*, dt.name AS document_type_name, e.user_id, e.manager_id
                 FROM employee_documents d
                 INNER JOIN document_types dt ON dt.id = d.document_type_id
                 INNER JOIN employees e ON e.id = d.employee_id
                 WHERE d.deleted_at IS NULL
                   AND d.expiry_date IS NOT NULL
                   AND DATEDIFF(d.expiry_date, CURDATE()) = ?',
                [$days]
            );

            foreach ($documents as $document) {
                $existing = Database::fetch(
                    'SELECT id FROM document_expiry_notifications
                     WHERE employee_document_id = ? AND reminder_days = ? AND status != "resolved" LIMIT 1',
                    [$document['id'], $days]
                );
                if ($existing) {
                    continue;
                }

                Database::query(
                    'INSERT INTO document_expiry_notifications
                     (employee_id, employee_document_id, document_type_id, reminder_days, status, created_at)
                     VALUES (?, ?, ?, ?, "open", NOW())',
                    [$document['employee_id'], $document['id'], $document['document_type_id'], $days]
                );

                $recipients = self::documentRecipients($document);
                foreach ($recipients as $recipient) {
                    self::notify(
                        $recipient['user_id'] ? (int) $recipient['user_id'] : null,
                        (int) $document['employee_id'],
                        'Document expiry reminder',
                        $document['document_type_name'] . ' expires on ' . $document['expiry_date'],
                        $days <= 0 ? 'danger' : 'warning'
                    );
                    if (!empty($recipient['email'])) {
                        Mailer::send(
                            $recipient['email'],
                            'Document expiry reminder',
                            $document['document_type_name'] . ' for employee #' . $document['employee_id'] . ' expires on ' . $document['expiry_date'] . '.'
                        );
                    }
                }
                $count++;
            }
        }

        return $count;
    }

    private static function documentRecipients(array $document): array
    {
        $recipients = [];
        if (!empty($document['user_id'])) {
            $recipients[(int) $document['user_id']] = Database::fetch('SELECT id AS user_id, email FROM users WHERE id = ?', [$document['user_id']]);
        }

        if (!empty($document['manager_id'])) {
            $manager = Database::fetch('SELECT u.id AS user_id, u.email FROM employees e INNER JOIN users u ON u.id = e.user_id WHERE e.id = ?', [$document['manager_id']]);
            if ($manager) {
                $recipients[(int) $manager['user_id']] = $manager;
            }
        }

        $roleRecipients = Database::fetchAll(
            'SELECT DISTINCT u.id AS user_id, u.email
             FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE r.slug IN ("company_admin", "hr_manager") AND u.status = "active"'
        );
        foreach ($roleRecipients as $recipient) {
            $recipients[(int) $recipient['user_id']] = $recipient;
        }

        return array_filter($recipients);
    }
}
