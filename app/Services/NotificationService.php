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
        $lock = 'hr-expiry-' . Database::fetch('SELECT MD5(DATABASE()) AS dbkey')['dbkey'];
        if (!(int) Database::fetch('SELECT GET_LOCK(?, 0) AS acquired', [$lock])['acquired']) {
            return 0;
        }
        try {
            return self::processReminders();
        } finally {
            Database::query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private static function processReminders(): int
    {
        $setting = Database::fetch('SELECT setting_value FROM notification_settings WHERE setting_key = "document_expiry_intervals" LIMIT 1');
        $intervals = array_unique(array_filter(array_map('intval', explode(',', $setting['setting_value'] ?? '90,60,30,7,0')), static fn (int $days): bool => $days >= 0));
        sort($intervals);
        $emailSetting = Database::fetch('SELECT setting_value FROM notification_settings WHERE setting_key = "email_document_expiry" LIMIT 1');
        $emailEnabled = ($emailSetting['setting_value'] ?? '1') === '1';
        Database::query('UPDATE document_expiry_notifications n JOIN employee_documents d ON d.id=n.employee_document_id
            SET n.status="resolved", n.resolved_at=NOW() WHERE n.status!="resolved" AND
            (d.deleted_at IS NOT NULL OR d.expiry_date IS NULL OR (n.expiry_snapshot IS NOT NULL AND n.expiry_snapshot<>d.expiry_date))');
        $count = 0;
        // Pick only the most urgent elapsed threshold. Include overdue records after missed jobs.
        $lastId = 0;
        do {
            $documents = Database::fetchAll(
                'SELECT d.id, d.visibility, d.employee_id, d.document_type_id, d.expiry_date,
                        dt.name AS document_type_name, e.user_id, e.manager_id, DATEDIFF(d.expiry_date,?) AS remaining
                 FROM employee_documents d JOIN document_types dt ON dt.id=d.document_type_id
                 JOIN employees e ON e.id=d.employee_id
                 WHERE d.id > ? AND d.deleted_at IS NULL AND e.deleted_at IS NULL
                 AND d.expiry_date <= DATE_ADD(?, INTERVAL ? DAY)
                 ORDER BY d.id LIMIT 200', [date('Y-m-d'), $lastId, date('Y-m-d'), max($intervals ?: [0])]
            );
            foreach ($documents as $document) {
                $lastId = $document['id'];
                foreach ($intervals as $days) {
                    if ($document['remaining'] > $days) {
                        continue;
                    }
                    $count += Database::transaction(static function () use ($document, $days, $emailEnabled): int {
                        $existing = Database::fetch(
                            'SELECT id,expiry_snapshot FROM document_expiry_notifications WHERE employee_document_id=? AND reminder_days=? FOR UPDATE',
                            [$document['id'], $days]
                        );
                        if ($existing && (!$existing['expiry_snapshot'] || $existing['expiry_snapshot'] === $document['expiry_date'])) {
                            if (!$existing['expiry_snapshot']) {
                                Database::query('UPDATE document_expiry_notifications SET expiry_snapshot=? WHERE id=?', [$document['expiry_date'], $existing['id']]);
                            }
                            return 0;
                        }
                        Database::query('UPDATE document_expiry_notifications SET status="resolved", resolved_at=NOW() WHERE employee_document_id=? AND status!="resolved"', [$document['id']]);
                        if ($existing) {
                            $id = $existing['id'];
                            Database::query('DELETE FROM reminder_deliveries WHERE reminder_id=?', [$id]);
                            Database::query('UPDATE document_expiry_notifications SET expiry_snapshot=?,status="open",created_at=NOW(),resolved_at=NULL,resolved_by=NULL WHERE id=?', [$document['expiry_date'], $id]);
                        } else {
                            $id = Database::insert('INSERT INTO document_expiry_notifications (employee_id,employee_document_id,document_type_id,reminder_days,status,expiry_snapshot) VALUES (?,?,?,?,"open",?)',
                                [$document['employee_id'], $document['id'], $document['document_type_id'], $days, $document['expiry_date']]);
                        }
                        foreach (self::documentRecipients($document) as $recipient) {
                            self::notify((int) $recipient['user_id'], null, 'Document expiry reminder',
                                !empty($recipient['generic']) ? 'A team member has an upcoming or overdue document review. Contact HR.' : $document['document_type_name'] . ' expires on ' . $document['expiry_date'],
                                $document['remaining'] <= 0 ? 'danger' : 'warning');
                            if ($emailEnabled && $recipient['email']) {
                                Database::query('INSERT INTO reminder_deliveries (reminder_id,user_id,next_try) VALUES (?,?,NOW())', [$id,$recipient['user_id']]);
                            }
                        }
                        return 1;
                    });
                    break;
                }
            }
        } while (count($documents) === 200);
        if ($emailEnabled) {
            self::deliverMail();
        }
        return $count;
    }

    private static function deliverMail(): void
    {
        $pending = Database::fetchAll(
            'SELECT q.reminder_id, q.user_id AS recipient, d.visibility, d.expiry_date, e.user_id, e.manager_id
             FROM reminder_deliveries q JOIN document_expiry_notifications n ON n.id=q.reminder_id
             JOIN employee_documents d ON d.id=n.employee_document_id JOIN employees e ON e.id=d.employee_id
             WHERE q.sent_at IS NULL AND q.next_try<=NOW() AND q.attempts<5 AND n.status!="resolved"
             AND d.expiry_date=n.expiry_snapshot AND d.deleted_at IS NULL AND e.deleted_at IS NULL
             ORDER BY q.next_try,q.reminder_id LIMIT 50'
        );
        foreach ($pending as $document) {
            $key = [$document['reminder_id'], $document['recipient']];
            $recipient = self::documentRecipients($document)[$document['recipient']] ?? null;
            if (!$recipient) {
                Database::query('DELETE FROM reminder_deliveries WHERE reminder_id=? AND user_id=?', $key);
                continue;
            }
            Database::query('UPDATE reminder_deliveries SET next_try=DATE_ADD(NOW(),INTERVAL 30 MINUTE), attempts=attempts+1 WHERE reminder_id=? AND user_id=?', $key);
            if (Mailer::send($recipient['email'], 'Document expiry reminder', !empty($recipient['generic']) ? 'A team member needs a document review. Contact HR.' : 'A document has an expiry date of ' . $document['expiry_date'] . '. Sign in to review your notifications.')) {
                Database::query('UPDATE reminder_deliveries SET sent_at=NOW() WHERE reminder_id=? AND user_id=?', $key);
            }
        }
    }

    private static function documentRecipients(array $document): array
    {
        $recipients = [];
        $visibility = $document['visibility'] ?? 'hr_admin';
        if ($visibility === 'employee' && !empty($document['user_id'])) {
            $recipients[(int) $document['user_id']] = Database::fetch('SELECT id AS user_id, email FROM users WHERE id = ? AND status = "active" AND deleted_at IS NULL', [$document['user_id']]);
        }

        if (in_array($visibility, ['employee','manager'], true) && !empty($document['manager_id'])) {
            $manager = Database::fetch('SELECT u.id AS user_id, u.email FROM employees e INNER JOIN users u ON u.id = e.user_id WHERE e.id = ? AND e.deleted_at IS NULL AND u.status = "active" AND u.deleted_at IS NULL', [$document['manager_id']]);
            if ($manager) {
                $manager['generic'] = $visibility === 'employee';
                $recipients[(int) $manager['user_id']] = $manager;
            }
        }

        $roles = match ($visibility) {
            'admin_only' => ['company_admin'],
            'payroll' => ['company_admin', 'hr_manager', 'payroll_officer'],
            default => ['company_admin', 'hr_manager'],
        };
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $roleRecipients = Database::fetchAll(
            "SELECT DISTINCT u.id AS user_id, u.email
             FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE r.slug IN ({$placeholders}) AND u.status = 'active' AND u.deleted_at IS NULL",
            $roles
        );
        foreach ($roleRecipients as $recipient) {
            $recipients[(int) $recipient['user_id']] = $recipient;
        }

        return array_filter($recipients);
    }
}
