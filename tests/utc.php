<?php
declare(strict_types=1);

use App\Core\TimeStorage;
use App\Core\Validator;
use App\Services\AttendanceService;

require __DIR__ . '/../app/Core/TimeStorage.php';
require __DIR__ . '/../app/Core/Validator.php';
require __DIR__ . '/../app/Services/AttendanceService.php';

$check = static function ($expected, $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Time mismatch ' . json_encode([$expected, $actual]));
    }
};

date_default_timezone_set('Europe/London');
putenv('OPENHR_UTC_STORAGE=0');
$check('2026-07-10 00:30:29', Validator::sqlDateTime('2026-07-10T00:30:29'));
putenv('OPENHR_UTC_STORAGE=1');
$check('2026-07-09 23:30:29', Validator::sqlDateTime('2026-07-10T00:30:29'));
$check(false, Validator::dateTime('2026-03-29T01:30'));
$check('2026-07-10', TimeStorage::local('2026-07-09 23:30:29', 'Y-m-d'));
$input = [['clock_in_at' => '2026-07-09 23:30:29', 'attendance_date' => '2026-07-10', 'note' => '2026-07-09 23:30:29']];
$check([['clock_in_at' => '2026-07-10 00:30:29', 'attendance_date' => '2026-07-10', 'note' => '2026-07-09 23:30:29']], TimeStorage::forView($input));
$check('2026-07-09 23:30:29', $input[0]['clock_in_at']);
foreach (['2026-03-29' => 180, '2026-10-25' => 300] as $day => $minutes) {
    $check($minutes, AttendanceService::totalMinutes(TimeStorage::fromLocal("$day 00:00:00"), TimeStorage::fromLocal("$day 04:00:00")));
}
date_default_timezone_set('Asia/Kathmandu');
$check('2026-07-09 18:15:00', Validator::sqlDateTime('2026-07-10T00:00'));
$check('2026-07-10 00:00:00', TimeStorage::local('2026-07-09 18:15:00'));
echo "UTC conversion, calendar, display and DST checks passed.\n";
