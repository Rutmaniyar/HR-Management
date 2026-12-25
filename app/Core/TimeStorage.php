<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/** Keep instants separate from company dates (leave days, pay periods, attendance day). */
final class TimeStorage
{
    public static function utc(): bool
    {
        return getenv('OPENHR_UTC_STORAGE') === '1';
    }

    public static function now(?int $timestamp = null): string
    {
        return self::utc() ? gmdate('Y-m-d H:i:s', $timestamp) : date('Y-m-d H:i:s', $timestamp);
    }

    public static function fromLocal(string $value): string
    {
        $date = new DateTimeImmutable($value);
        return self::now($date->getTimestamp());
    }

    public static function timestamp(string $value): int
    {
        return (new DateTimeImmutable($value, self::utc() ? new DateTimeZone('UTC') : null))->getTimestamp();
    }

    public static function local(string $value, string $format = 'Y-m-d H:i:s'): string
    {
        return date($format, self::timestamp($value));
    }

    /** Localize SQL temporal values for HTML only. Input, CSV, API and service data stay untouched. */
    public static function forView(array $data): array
    {
        if (self::utc()) {
            array_walk_recursive($data, static function (&$value, $field): void {
                if (is_string($field) && str_ends_with($field, '_at') && is_string($value)
                    && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $value)) {
                    $value = self::local($value);
                }
            });
        }
        return $data;
    }
}
