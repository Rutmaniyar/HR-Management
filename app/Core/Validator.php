<?php

namespace App\Core;

final class Validator
{
    public static function required(array $data, array $fields): array
    {
        $errors = [];
        foreach ($fields as $field) {
            if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
            }
        }
        return $errors;
    }

    public static function strongPassword(string $password): bool
    {
        if (strlen($password) > 72 || str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8')) {
            return false;
        }
        $length = mb_strlen(trim($password), 'UTF-8');
        if (count(array_unique(mb_str_split($password))) < 5) {
            return false;
        }
        return $length >= 15 || ($length >= 10
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[a-z]/', $password)
            && preg_match('/[0-9]/', $password)
            && preg_match('/[^A-Za-z0-9]/', $password));
    }

    public static function date(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    // Use after dateTime() validation. Browser controls may include seconds.
    public static function sqlDateTime(string $value): string
    {
        return TimeStorage::fromLocal($value);
    }

    public static function dateTime(string $value): bool
    {
        foreach (['!Y-m-d\\TH:i', '!Y-m-d\\TH:i:s', '!Y-m-d H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && $date->format(substr($format, 1)) === $value) {
                return true;
            }
        }

        return false;
    }

    public static function optionalId(mixed $value): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }
}
