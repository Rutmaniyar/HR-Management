<?php

namespace App\Services;

use App\Core\TimeStorage;
use App\Core\Database;

final class AttendanceService
{
    public static function openRecord(int $employeeId): ?array
    {
        return Database::fetch(
            'SELECT * FROM attendance_records WHERE employee_id = ? AND clock_out_at IS NULL AND missing_checkout = 0 AND deleted_at IS NULL ORDER BY id DESC LIMIT 1',
            [$employeeId]
        );
    }

    public static function flagsForClockIn(string $clockInAt): array
    {
        $setting = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "workday_start" LIMIT 1');
        $start = $setting['setting_value'] ?? '09:00';
        $clock = TimeStorage::local($clockInAt, 'H:i');
        return ['late_arrival' => $clock > $start ? 1 : 0];
    }

    public static function totalMinutes(string $clockInAt, string $clockOutAt): int
    {
        return max(0, (int) floor((TimeStorage::timestamp($clockOutAt) - TimeStorage::timestamp($clockInAt)) / 60));
    }

    public static function flagsForPeriod(string $clockInAt, string $clockOutAt): array
    {
        $endSetting = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "workday_end" LIMIT 1');
        return self::flagsForClockIn($clockInAt) + [
            'early_leaving' => TimeStorage::local($clockOutAt, 'H:i') < ($endSetting['setting_value'] ?? '17:00') ? 1 : 0,
        ];
    }
}
