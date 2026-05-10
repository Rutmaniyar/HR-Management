<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Services\ActivityLogger;
use App\Services\AttendanceService;
use App\Services\ExportService;

final class AttendanceController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_attendance');
        $user = Auth::user();
        $all = Auth::can('correct_attendance') || Auth::can('manage_employees');
        $employeeId = $all ? (Request::input('employee_id') ?: null) : $user['employee_id'];
        $from = Request::input('from', date('Y-m-01'));
        $to = Request::input('to', date('Y-m-d'));

        $where = 'a.deleted_at IS NULL AND a.attendance_date BETWEEN ? AND ?';
        $params = [$from, $to];
        if ($employeeId) {
            $where .= ' AND a.employee_id = ?';
            $params[] = $employeeId;
        }

        $records = Database::fetchAll(
            "SELECT a.*, e.legal_name, e.employee_number
             FROM attendance_records a
             INNER JOIN employees e ON e.id = a.employee_id
             WHERE {$where}
             ORDER BY a.attendance_date DESC, e.legal_name",
            $params
        );
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $openAttendance = $user['employee_id'] ? AttendanceService::openRecord((int) $user['employee_id']) : null;

        $this->render('attendance/index', compact('records', 'employees', 'employeeId', 'from', 'to', 'openAttendance', 'all') + ['title' => 'Attendance']);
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

        $now = date('Y-m-d H:i:s');
        $flags = AttendanceService::flagsForClockIn($now);
        try {
            Database::transaction(function () use ($employeeId, $now, $flags): void {
                Database::query('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$employeeId]);
                if (AttendanceService::openRecord($employeeId)) {
                    throw new \InvalidArgumentException('open_clock_in');
                }

                Database::query(
                    'INSERT INTO attendance_records
                     (employee_id, attendance_date, clock_in_at, ip_address, user_agent, latitude, longitude, location_accuracy, late_arrival, created_at, updated_at)
                     VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [
                        $employeeId,
                        $now,
                        Request::ip(),
                        Request::userAgent(),
                        Request::input('latitude') ?: null,
                        Request::input('longitude') ?: null,
                        Request::input('location_accuracy') ?: null,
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
        flash('success', 'Clocked in.');
        redirect('attendance');
    }

    public function clockOut(): void
    {
        $this->requirePermission('clock_attendance');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = (int) ($user['employee_id'] ?? 0);
        $open = $employeeId ? AttendanceService::openRecord($employeeId) : null;
        if (!$open) {
            flash('warning', 'No open clock-in session found.');
            redirect('attendance');
        }

        $now = date('Y-m-d H:i:s');
        $endSetting = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "workday_end" LIMIT 1');
        $early = date('H:i', strtotime($now)) < ($endSetting['setting_value'] ?? '17:00') ? 1 : 0;
        $minutes = AttendanceService::totalMinutes($open['clock_in_at'], $now);
        Database::query(
            'UPDATE attendance_records SET clock_out_at = ?, total_minutes = ?, early_leaving = ?, missing_checkout = 0, updated_at = NOW() WHERE id = ? AND clock_out_at IS NULL AND missing_checkout = 0',
            [$now, $minutes, $early, $open['id']]
        );
        ActivityLogger::log($employeeId, 'clock_out', 'clock_out_at', null, $now);
        flash('success', 'Clocked out.');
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

        $clockIn = Request::input('clock_in_at') ?: null;
        $clockOut = Request::input('clock_out_at') ?: null;
        $reason = Request::input('reason');
        $minutes = ($clockIn && $clockOut) ? AttendanceService::totalMinutes($clockIn, $clockOut) : null;
        $missingCheckout = ($clockOut === null && $record['attendance_date'] < date('Y-m-d')) ? 1 : 0;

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
        flash('success', 'Attendance corrected.');
        redirect('attendance');
    }

    public function export(): void
    {
        $this->requirePermission('view_attendance');
        $user = Auth::user();
        $all = Auth::can('correct_attendance') || Auth::can('manage_employees') || Auth::can('manage_payroll');
        $where = 'a.deleted_at IS NULL';
        $params = [];
        if (!$all) {
            $where .= ' AND a.employee_id = ?';
            $params[] = $user['employee_id'] ?: 0;
        }
        $records = Database::fetchAll(
            "SELECT e.employee_number, e.legal_name, a.attendance_date, a.clock_in_at, a.clock_out_at, a.total_minutes, a.late_arrival, a.early_leaving, a.missing_checkout
             FROM attendance_records a INNER JOIN employees e ON e.id = a.employee_id
             WHERE {$where} ORDER BY a.attendance_date DESC LIMIT 5000",
            $params
        );
        ExportService::csv('attendance.csv', ['employee_number', 'legal_name', 'attendance_date', 'clock_in_at', 'clock_out_at', 'total_minutes', 'late_arrival', 'early_leaving', 'missing_checkout'], $records);
    }
}
