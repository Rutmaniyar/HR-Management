<?php

namespace App\Services;

use App\Core\Database;

final class ShiftReview
{
    public static function minutes(string $start, string $end): int
    {
        $from = new \DateTimeImmutable($start);
        $to = new \DateTimeImmutable($end);
        return (int) floor(($to->getTimestamp() - $from->getTimestamp()) / 60);
    }

    public static function cost(array $shift): ?float
    {
        if ($shift['hourly_amount'] === null) {
            return null;
        }
        return round(self::minutes($shift['starts_at'], $shift['ends_at']) / 60
            * (float) $shift['hourly_amount'] * (float) $shift['multiplier'], 2);
    }

    // Call inside the shift-write transaction. Serialise against other assignments to this person.
    public static function requireAvailability(int $employee, string $start, string $end): void
    {
        if (!Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$employee])) {
            throw new \DomainException('Choose an available employee.');
        }
        if (Database::fetch('SELECT id FROM shifts WHERE employee_id = ? AND status IN ("planned","published")
                AND starts_at < ? AND ends_at > ? LIMIT 1 FOR UPDATE', [$employee, $end, $start])) {
            throw new \DomainException('This person already has an overlapping shift. Choose another time or employee.');
        }
    }
}
