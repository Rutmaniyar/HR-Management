<?php

namespace App\Services;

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
        $clock = date('H:i', strtotime($clockInAt));
        return ['late_arrival' => $clock > $start ? 1 : 0];
    }

    public static function totalMinutes(string $clockInAt, string $clockOutAt): int
    {
        return max(0, (int) floor((strtotime($clockOutAt) - strtotime($clockInAt)) / 60));
    }
}
