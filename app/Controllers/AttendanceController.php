<?php

namespace App\Controllers;

use App\Core\TimeStorage;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\AttendanceService;
use App\Services\ExportService;

final class AttendanceController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_attendance');
        $user = Auth::user();
        [$where, $params, $all, $employeeId, $from, $to, $missing] = $this->filters($user);
        $filters = ['from' => $from, 'to' => $to, 'employee_id' => $employeeId, 'missing' => (int) $missing];
        $page = max(1, (int) Request::input('page', 1));
        $total = (int) Database::fetch("SELECT COUNT(*) AS total FROM attendance_records a WHERE {$where}", $params)['total'];
        $pages = max(1, (int) ceil($total / 50));
        $page = min($page, $pages);
        $offset = ($page - 1) * 50;
        $records = Database::fetchAll(
            "SELECT a.*, e.legal_name, e.employee_number
             FROM attendance_records a
             INNER JOIN employees e ON e.id = a.employee_id
             WHERE {$where}
             ORDER BY a.attendance_date DESC, e.legal_name, a.id DESC LIMIT 50 OFFSET {$offset}",
            $params
        );
        $employees = $all ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name') : [];
        $openAttendance = $user['employee_id'] ? AttendanceService::openRecord((int) $user['employee_id']) : null;
        $geolocation = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "attendance_geolocation" LIMIT 1');
        $geolocationMode = in_array($geolocation['setting_value'] ?? null, ['disabled', 'optional', 'required'], true)
            ? $geolocation['setting_value']
            : 'optional';

        $this->render('attendance/index', compact('filters', 'page', 'pages', 'total', 'missing', 'records', 'employees', 'employeeId', 'from', 'to', 'openAttendance', 'all', 'geolocationMode') + ['title' => 'Attendance']);
    }

    public function clockIn(): void
    {
        $this->requirePermission('clock_attendance');
        Csrf::requireValid();
        $user = Auth::user();
        if (!$user['employee_id']) {
            flash('error', 'No employee profile is linked to your account.');
            redirect('dashboard');
        }
        $employeeId = (int) $user['employee_id'];

        $latitude = is_scalar(Request::input('latitude')) ? trim((string) Request::input('latitude')) : '';
        $longitude = is_scalar(Request::input('longitude')) ? trim((string) Request::input('longitude')) : '';
        $accuracy = is_scalar(Request::input('location_accuracy')) ? trim((string) Request::input('location_accuracy')) : '';
        $locationSupplied = $latitude !== '' || $longitude !== '' || $accuracy !== '';
        $validLocation = !$locationSupplied
            || (is_numeric($latitude) && is_numeric($longitude)
                && (float) $latitude >= -90 && (float) $latitude <= 90
                && (float) $longitude >= -180 && (float) $longitude <= 180
                && ($accuracy === '' || (is_numeric($accuracy) && (float) $accuracy >= 0)));
        $geolocationSetting = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "attendance_geolocation" LIMIT 1');
        if (!$validLocation || (($geolocationSetting['setting_value'] ?? 'optional') === 'required' && !$locationSupplied)) {
            flash('error', 'Location is required to clock in. Allow location access, then try again.');
            redirect('attendance');
        }

        $now = TimeStorage::now();
        $attendanceDate = TimeStorage::local($now, 'Y-m-d');
        $flags = AttendanceService::flagsForClockIn($now);
        try {
            Database::transaction(function () use ($employeeId, $now, $attendanceDate, $flags, $latitude, $longitude, $accuracy): void {
                Database::query('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$employeeId]);
                if (AttendanceService::openRecord($employeeId)) {
                    throw new \InvalidArgumentException('open_clock_in');
                }

                Database::query(
                    'INSERT INTO attendance_records
                     (employee_id, attendance_date, clock_in_at, ip_address, user_agent, latitude, longitude, location_accuracy, late_arrival, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [
                        $employeeId,
                        $attendanceDate,
                        $now,
                        Request::ip(),
                        Request::userAgent(),
                        $latitude !== '' ? (float) $latitude : null,
                        $longitude !== '' ? (float) $longitude : null,
                        $accuracy !== '' ? (float) $accuracy : null,
                        $flags['late_arrival'],
                    ]
                );
                ActivityLogger::log($employeeId, 'clock_in', 'clock_in_at', null, $now);
            });
        } catch (\InvalidArgumentException $exception) {
            if ($exception->getMessage() === 'open_clock_in') {
                flash('warning', 'You already have an open clock-in session.');
                redirect('attendance');
            }

            throw $exception;
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                flash('warning', 'You already have an open clock-in session.');
                redirect('attendance');
            }

            throw $exception;
        }
        flash('success', 'Clocked in at ' . TimeStorage::local($now, 'H:i') . '.');
        redirect('attendance');
    }

    public function clockOut(): void
    {
        $this->requirePermission('clock_attendance');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = (int) ($user['employee_id'] ?? 0);
        if (!$employeeId) {
            flash('warning', 'No open clock-in session found.');
            redirect('attendance');
        }

        $now = TimeStorage::now();
        $endSetting = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "workday_end" LIMIT 1');
        $early = TimeStorage::local($now, 'H:i') < ($endSetting['setting_value'] ?? '17:00') ? 1 : 0;
        $clockedOut = Database::transaction(function () use ($employeeId, $now, $early): bool {
            $open = Database::fetch(
                'SELECT * FROM attendance_records WHERE employee_id = ? AND clock_out_at IS NULL AND missing_checkout = 0 AND deleted_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE',
                [$employeeId]
            );
            if (!$open) {
                return false;
            }
            $minutes = AttendanceService::totalMinutes($open['clock_in_at'], $now);
            Database::query(
                'UPDATE attendance_records SET clock_out_at = ?, total_minutes = ?, early_leaving = ?, missing_checkout = 0, updated_at = NOW() WHERE id = ?',
                [$now, $minutes, $early, $open['id']]
            );
            ActivityLogger::log($employeeId, 'clock_out', 'clock_out_at', null, $now);
            return true;
        });
        if (!$clockedOut) {
            flash('warning', 'No open clock-in session found.');
            redirect('attendance');
        }
        flash('success', 'Clock-out recorded.');
        redirect('attendance');
    }

    public function correct(): void
    {
        $this->requirePermission('correct_attendance');
        Csrf::requireValid();
        $user = Auth::user();
        $id = (int) Request::input('attendance_record_id');
        $record = Database::fetch('SELECT * FROM attendance_records WHERE id = ?', [$id]);
        if (!$record) {
            flash('error', 'Attendance record not found.');
            redirect('attendance');
        }

        $clockInInput = is_scalar(Request::input('clock_in_at')) ? trim((string) Request::input('clock_in_at')) : '';
        $clockOutInput = is_scalar(Request::input('clock_out_at')) ? trim((string) Request::input('clock_out_at')) : '';
        $reason = is_scalar(Request::input('reason')) ? trim((string) Request::input('reason')) : '';
        if (($clockInInput !== '' && !Validator::dateTime($clockInInput))
            || ($clockOutInput !== '' && !Validator::dateTime($clockOutInput))) {
            flash('error', 'Enter valid clock-in and clock-out times.');
            redirect('attendance');
        }
        if ($clockInInput === '' && $clockOutInput !== '') {
            flash('error', 'Clock-in time is required when a clock-out time is provided.');
            redirect('attendance');
        }
        $clockIn = $clockInInput !== '' ? Validator::sqlDateTime($clockInInput) : null;
        $clockOut = $clockOutInput !== '' ? Validator::sqlDateTime($clockOutInput) : null;
        if ($clockIn !== null && TimeStorage::local($clockIn, 'Y-m-d') !== $record['attendance_date']) {
            flash('error', 'Corrected clock-in must remain on the record date. Add a manual entry for another date.');
            redirect('attendance');
        }
        if ($clockIn !== null && $clockOut !== null && ($clockOut <= $clockIn || AttendanceService::totalMinutes($clockIn, $clockOut) < 1 || AttendanceService::totalMinutes($clockIn, $clockOut) > 1440)) {
            flash('error', 'Clock-out must be later than clock-in and no more than 24 hours after it.');
            redirect('attendance');
        }
        if ($reason === '' || mb_strlen($reason) > 2000) {
            flash('error', 'Correction reason is required and must be 2,000 characters or fewer.');
            redirect('attendance');
        }
        $minutes = ($clockIn && $clockOut) ? AttendanceService::totalMinutes($clockIn, $clockOut) : null;
        $missingCheckout = ($clockOut === null && ($clockIn === null || $record['attendance_date'] < date('Y-m-d'))) ? 1 : 0;

        try {
            Database::transaction(function () use ($id, $record, $clockIn, $clockOut, $minutes, $missingCheckout, $reason, $user): void {
                $employeeId = (int) $record['employee_id'];
                Database::query('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$employeeId]);

                if ($clockOut === null && $missingCheckout === 0) {
                    $open = Database::fetch(
                        'SELECT id FROM attendance_records WHERE employee_id = ? AND id <> ? AND clock_out_at IS NULL AND missing_checkout = 0 AND deleted_at IS NULL LIMIT 1',
                        [$employeeId, $id]
                    );
                    if ($open) {
                        throw new \InvalidArgumentException('open_clock_in');
                    }
                }
                if ($clockIn !== null && $clockOut !== null) {
                    $overlap = Database::fetch(
                        'SELECT id FROM attendance_records
                         WHERE employee_id = ? AND id <> ? AND deleted_at IS NULL AND clock_in_at IS NOT NULL
                           AND clock_in_at < ? AND COALESCE(clock_out_at, ?) > ? LIMIT 1',
                        [$employeeId, $id, $clockOut, $clockOut, $clockIn]
                    );
                    if ($overlap) {
                        throw new \DomainException('overlap');
                    }
                }

                Database::query(
                    'UPDATE attendance_records SET clock_in_at = ?, clock_out_at = ?, total_minutes = ?, missing_checkout = ?, corrected_by = ?, correction_reason = ?, updated_at = NOW() WHERE id = ?',
                    [$clockIn, $clockOut, $minutes, $missingCheckout, $user['id'], $reason, $id]
                );
                Database::query(
                    'INSERT INTO attendance_corrections (attendance_record_id, corrected_by, old_clock_in_at, new_clock_in_at, old_clock_out_at, new_clock_out_at, reason, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                    [$id, $user['id'], $record['clock_in_at'], $clockIn, $record['clock_out_at'], $clockOut, $reason]
                );
                ActivityLogger::log((int) $record['employee_id'], 'attendance_corrected', 'attendance_record', $record, ['clock_in_at' => $clockIn, 'clock_out_at' => $clockOut, 'missing_checkout' => $missingCheckout], $reason);
            });
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'overlap') {
                flash('error', 'This correction overlaps another attendance record for the employee.');
                redirect('attendance');
            }
            throw $exception;
        } catch (\InvalidArgumentException $exception) {
            if ($exception->getMessage() === 'open_clock_in') {
                flash('warning', 'This employee already has an open clock-in session.');
                redirect('attendance');
            }

            throw $exception;
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                flash('warning', 'This employee already has an open clock-in session.');
                redirect('attendance');
            }

            throw $exception;
        }
        flash('success', 'Attendance correction saved.');
        redirect('attendance');
    }

    public function manual(): void
    {
        $this->requirePermission('correct_attendance');
        Csrf::requireValid();
        $employeeId = (int) Request::input('employee_id');
        $clockInInput = trim((string) Request::input('clock_in_at'));
        $clockOutInput = trim((string) Request::input('clock_out_at'));
        $reason = trim((string) Request::input('reason'));
        if (!Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId])
            || !Validator::dateTime($clockInInput) || !Validator::dateTime($clockOutInput)
            || $clockOutInput <= $clockInInput || $reason === '' || mb_strlen($reason) > 2000) {
            flash('error', 'Select an employee and enter a valid clock-in, clock-out, and reason. Clock-out must be later.');
            redirect('attendance');
        }
        $clockIn = Validator::sqlDateTime($clockInInput);
        $clockOut = Validator::sqlDateTime($clockOutInput);
        $minutes = AttendanceService::totalMinutes($clockIn, $clockOut);
        if ($minutes < 1 || $minutes > 1440) {
            flash('error', 'A manual attendance entry must be longer than zero and no more than 24 hours.');
            redirect('attendance');
        }
        $flags = AttendanceService::flagsForPeriod($clockIn, $clockOut);
        try {
            Database::transaction(function () use ($employeeId, $clockIn, $clockOut, $minutes, $reason, $flags): void {
                Database::query('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$employeeId]);
                $overlap = Database::fetch(
                    'SELECT id FROM attendance_records
                     WHERE employee_id = ? AND deleted_at IS NULL AND clock_in_at IS NOT NULL
                       AND clock_in_at < ? AND COALESCE(clock_out_at, ?) > ? LIMIT 1',
                    [$employeeId, $clockOut, $clockOut, $clockIn]
                );
                if ($overlap) {
                    throw new \DomainException('overlap');
                }
                $id = Database::insert(
                    'INSERT INTO attendance_records
                     (employee_id, attendance_date, clock_in_at, clock_out_at, total_minutes, late_arrival, early_leaving,
                      corrected_by, correction_reason, ip_address, user_agent, created_at, updated_at)
                     VALUES (?, DATE(?), ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [$employeeId, TimeStorage::local($clockIn, 'Y-m-d'), $clockIn, $clockOut, $minutes, $flags['late_arrival'], $flags['early_leaving'], Auth::user()['id'], $reason, Request::ip(), Request::userAgent()]
                );
                ActivityLogger::log($employeeId, 'attendance_added_manually', 'attendance_record_id', null, $id, $reason);
            });
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'overlap') {
                flash('error', 'This entry overlaps an existing attendance record for the employee.');
                redirect('attendance');
            }
            throw $exception;
        }
        flash('success', 'Manual attendance entry added.');
        redirect('attendance?employee_id=' . $employeeId . '&from=' . TimeStorage::local($clockIn, 'Y-m-d') . '&to=' . TimeStorage::local($clockIn, 'Y-m-d'));
    }

    public function export(): void
    {
        $this->requirePermission('view_attendance');
        $user = Auth::user();
        [$where, $params] = $this->filters($user, true);
        $records = ExportService::batches(
            "SELECT e.employee_number, e.legal_name, a.attendance_date, a.clock_in_at, a.clock_out_at, a.total_minutes, a.late_arrival, a.early_leaving, a.missing_checkout
             FROM attendance_records a INNER JOIN employees e ON e.id = a.employee_id
             WHERE {$where} ORDER BY a.attendance_date DESC, e.legal_name, a.id DESC",
            $params
        );
        ExportService::csv('attendance.csv', ['employee_number', 'legal_name', 'attendance_date', 'clock_in_at', 'clock_out_at', 'total_minutes', 'late_arrival', 'early_leaving', 'missing_checkout'], $records);
    }

    private function filters(array $user, bool $export = false): array
    {
        $all = Auth::can('correct_attendance') || Auth::can('manage_employees');
        if (!$all && !$user['employee_id']) {
            $this->abort(403, 'No employee profile is linked to your account.');
        }
        $employeeId = $all ? Request::input('employee_id') : $user['employee_id'];
        if ($employeeId !== null && $employeeId !== '' && !filter_var($employeeId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            $this->abort(400, 'Choose a valid employee.');
        }
        $missing = Request::input('missing') === '1';
        $from = is_scalar(Request::input('from')) ? trim((string) Request::input('from')) : date('Y-m-01');
        $to = is_scalar(Request::input('to')) ? trim((string) Request::input('to')) : date('Y-m-d');
        if (!Validator::date($from) || !Validator::date($to) || $to < $from) {
            if ($export) {
                $this->abort(400, 'Choose a valid date range before exporting.');
            }
            $from = date('Y-m-01');
            $to = date('Y-m-d');
            flash('warning', 'Invalid attendance date range; showing the current month.');
        } elseif ((new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days > 366) {
            if ($export) {
                $this->abort(400, 'Export at most one year at a time.');
            }
            $from = (new \DateTimeImmutable($to))->modify('-366 days')->format('Y-m-d');
            flash('warning', 'Attendance results are limited to one year at a time.');
        }

        $where = 'a.deleted_at IS NULL AND a.attendance_date BETWEEN ? AND ?';
        $params = [$from, $to];
        if ($missing) {
            $where .= ' AND a.missing_checkout = 1';
        }
        if ($employeeId) {
            $where .= ' AND a.employee_id = ?';
            $params[] = $employeeId;
        }

        return [$where, $params, $all, $employeeId, $from, $to, $missing];
    }
}
