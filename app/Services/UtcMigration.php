<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/** Offline, single-transaction conversion of the legacy DATETIME fields only. */
final class UtcMigration
{
    // Each entry lists values originally written by PHP, then by the database.
    private const FIELDS = [
        'attendance_records' => [['clock_in_at', 'clock_out_at'], []],
        'attendance_corrections' => [['old_clock_in_at', 'old_clock_out_at', 'new_clock_in_at', 'new_clock_out_at'], []],
        'surveys' => [['opens_at', 'closes_at'], []],
        'shifts' => [['starts_at', 'ends_at'], []],
        'time_entries' => [['started_at', 'ended_at'], []],
        'safety_events' => [['occurred_at'], []],
        'one_to_ones' => [['scheduled_at'], []],
        'api_tokens' => [['expires_at'], []],
        'rtw_settings' => [[], ['last_worker_at']],
        'rtw_checks' => [[], ['checked_at']],
        'rtw_reminders' => [['sent_at'], ['attempted_at']],
        'reminder_deliveries' => [[], ['next_try', 'sent_at']],
        'job_status' => [[], ['started_at', 'completed_at', 'failed_at']],
    ];

    public static function run(PDO $pdo, DateTimeZone $company, DateTimeZone $database, bool $apply): int
    {
        $count = 0;
        $pdo->beginTransaction();
        try {
            $engines = $pdo->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach (['system_settings', ...array_keys(self::FIELDS)] as $table) {
                if (($engines[$table] ?? '') !== 'InnoDB') {
                    throw new RuntimeException("Missing or nontransactional table $table. Check schema migrations.");
                }
            }
            if ($pdo->query("SELECT 1 FROM system_settings WHERE setting_key='openhr_timestamp_storage' FOR UPDATE")->fetchColumn()) {
                throw new RuntimeException('Timestamp mode marker already exists.');
            }
            foreach (self::FIELDS as $table => [$php, $sql]) {
                $keys = match ($table) {
                    'job_status' => ['job'],
                    'reminder_deliveries' => ['reminder_id', 'user_id'],
                    default => ['id'],
                };
                $fields = [...$php, ...$sql];
                $columns = implode(',', [...$keys, ...$fields]) . ($table === 'rtw_checks' ? ',check_type' : '');
                $order = implode(',', $keys);
                $set = implode('=?,', $fields) . '=?';
                if ($pdo->query("SHOW COLUMNS FROM $table WHERE Field='updated_at'")->fetch()) {
                    $set .= ',updated_at=updated_at';
                }
                $where = implode('=? AND ', $keys) . '=?';
                $update = $pdo->prepare("UPDATE $table SET $set WHERE $where");
                for ($offset = 0; ; $offset += 250) {
                    $rows = $pdo->query("SELECT $columns FROM $table ORDER BY $order LIMIT 250 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $row) {
                        $id = array_map(static fn(string $key) => $row[$key], $keys);
                        $values = [];
                        foreach ($fields as $field) {
                            $zone = in_array($field, $php, true) || ($row['check_type'] ?? '') === 'manual' ? $company : $database;
                            $values[] = $row[$field] === null ? null : self::convert($row[$field], $zone, "$table.$field " . implode('/', $id));
                        }
                        if (array_filter($values)) {
                            ++$count;
                            if ($apply) {
                                $update->execute([...$values, ...$id]);
                            }
                        }
                    }
                    if (count($rows) < 250) {
                        break;
                    }
                }
            }
            if ($apply) {
                $pdo->exec("INSERT INTO system_settings (setting_key,setting_value) VALUES ('openhr_timestamp_storage','utc-v1')");
                $pdo->commit();
            } else {
                $pdo->rollBack();
            }
            return $count;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function convert(string $raw, DateTimeZone $zone, string $field): string
    {
        $time = new DateTimeImmutable($raw, $zone);
        $stamp = $time->getTimestamp();
        if ($time->format('Y-m-d H:i:s') !== $raw) {
            throw new RuntimeException("Invalid local time at $field.");
        }
        foreach ($zone->getTransitions($stamp - 86400, $stamp + 86400) ?: [] as $transition) {
            $other = $stamp + $time->getOffset() - $transition['offset'];
            if ($other !== $stamp && $time->setTimestamp($other)->format('Y-m-d H:i:s') === $raw) {
                throw new RuntimeException("Ambiguous local time at $field. Reconcile against original evidence.");
            }
        }
        return gmdate('Y-m-d H:i:s', $stamp);
    }
}
