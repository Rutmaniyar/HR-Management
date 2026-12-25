<?php

namespace App\Controllers;

use App\Core\TimeStorage;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\ShiftReview;

final class SchedulingController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_attendance');
        $user = Auth::user();
        $manage = Auth::can('correct_attendance');
        $employeeId = (int) ($user['employee_id'] ?? 0);
        $shifts = Database::fetchAll(
            'SELECT s.*, e.legal_name, pr.name AS pay_rate_name, pr.hourly_amount, st.name AS template_name
             FROM shifts s INNER JOIN employees e ON e.id = s.employee_id
             LEFT JOIN pay_rates pr ON pr.id = s.pay_rate_id LEFT JOIN shift_templates st ON st.id = s.shift_template_id'
            . ($manage ? '' : ' WHERE s.employee_id = ?') . ' ORDER BY s.starts_at DESC LIMIT 150',
            $manage ? [] : [$employeeId]
        );
        $swaps = Database::fetchAll(
            'SELECT ssr.*, s.starts_at, s.ends_at, pr.hourly_amount, pr.multiplier,
                    EXISTS(SELECT 1 FROM shifts conflict WHERE conflict.employee_id = ssr.target_employee_id
                        AND conflict.status IN ("planned","published") AND conflict.id <> s.id
                        AND conflict.starts_at < s.ends_at AND conflict.ends_at > s.starts_at) AS overlap_found,
                    requester.legal_name AS requester_name, target.legal_name AS target_name
             FROM shift_swap_requests ssr INNER JOIN shifts s ON s.id = ssr.shift_id
             INNER JOIN employees requester ON requester.id = ssr.requested_by_employee_id
             LEFT JOIN employees target ON target.id = ssr.target_employee_id
             LEFT JOIN shift_templates st ON st.id = s.shift_template_id
             LEFT JOIN pay_rates pr ON pr.id = COALESCE(s.pay_rate_id, st.pay_rate_id)'
            . ($manage ? '' : ' WHERE ssr.requested_by_employee_id = ? OR ssr.target_employee_id = ?')
            . ' ORDER BY ssr.created_at DESC LIMIT 100',
            $manage ? [] : [$employeeId, $employeeId]
        );
        $entries = Database::fetchAll(
            'SELECT te.*, e.legal_name, wp.name AS project_name FROM time_entries te INNER JOIN employees e ON e.id = te.employee_id
             LEFT JOIN work_projects wp ON wp.id = te.work_project_id'
            . ($manage ? '' : ' WHERE te.employee_id = ?') . ' ORDER BY te.work_date DESC, te.started_at DESC LIMIT 150',
            $manage ? [] : [$employeeId]
        );
        $projects = Database::fetchAll(
            'SELECT wp.*, d.name AS department_name,
                    COALESCE(SUM(CASE WHEN te.status <> "rejected" THEN te.total_minutes ELSE 0 END), 0) AS logged_minutes
             FROM work_projects wp LEFT JOIN departments d ON d.id = wp.department_id
             LEFT JOIN time_entries te ON te.work_project_id = wp.id
             GROUP BY wp.id ORDER BY FIELD(wp.status,"active","completed","archived"), wp.name'
        );
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $departments = $manage ? Database::fetchAll('SELECT id, name FROM departments WHERE status = "active" ORDER BY name') : [];
        $rates = Database::fetchAll('SELECT * FROM pay_rates WHERE status = "active" ORDER BY name');
        $templates = Database::fetchAll('SELECT st.*, pr.name AS pay_rate_name FROM shift_templates st LEFT JOIN pay_rates pr ON pr.id = st.pay_rate_id WHERE st.status = "active" ORDER BY st.name');
        $this->render('scheduling/index', compact('manage', 'employeeId', 'employees', 'departments', 'rates', 'templates', 'shifts', 'swaps', 'entries', 'projects') + ['title' => 'Rotas and scheduling']);
    }

    public function createProject(): void
    {
        $this->requirePermission('correct_attendance');
        $name = trim((string) Request::input('name'));
        $code = strtoupper(trim((string) Request::input('code')));
        $departmentId = Validator::optionalId(Request::input('department_id'));
        $budget = Request::input('budget_hours') === null || Request::input('budget_hours') === '' ? null : filter_var(Request::input('budget_hours'), FILTER_VALIDATE_FLOAT);
        $starts = trim((string) Request::input('starts_on'));
        $ends = trim((string) Request::input('ends_on'));
        if ($name === '' || mb_strlen($name) > 190 || mb_strlen($code) > 80 || ($code !== '' && !preg_match('/^[A-Z0-9_-]+$/', $code))
            || $departmentId === false || ($departmentId !== null && !Database::fetch('SELECT id FROM departments WHERE id = ? AND status = "active"', [$departmentId]))
            || ($budget !== null && ($budget === false || $budget <= 0 || $budget > 10000000))
            || ($starts !== '' && !Validator::date($starts)) || ($ends !== '' && !Validator::date($ends)) || ($starts !== '' && $ends !== '' && $ends < $starts)) {
            $this->fail('Enter a valid project name, code, budget, department, and date range.');
        }
        try {
            Database::query(
                'INSERT INTO work_projects (name, code, department_id, budget_hours, starts_on, ends_on, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$name, $code ?: null, $departmentId, $budget, $starts ?: null, $ends ?: null, Auth::user()['id']]
            );
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $this->fail('That project code is already in use.');
            }
            throw $exception;
        }
        ActivityLogger::log(null, 'work_project_created', 'name', null, $name);
        $this->success('Project created.');
    }

    public function createPayRate(): void
    {
        $this->requirePermission('correct_attendance');
        $name = trim((string) Request::input('name'));
        $amount = filter_var(Request::input('hourly_amount'), FILTER_VALIDATE_FLOAT);
        $multiplier = filter_var(Request::input('multiplier', 1), FILTER_VALIDATE_FLOAT);
        if ($name === '' || mb_strlen($name) > 120 || $amount === false || $amount < 0 || $amount > 9999999 || $multiplier === false || $multiplier <= 0 || $multiplier > 10) {
            $this->fail('Enter a valid pay-rate name, hourly amount, and multiplier.');
        }
        try {
            Database::query('INSERT INTO pay_rates (name, hourly_amount, multiplier, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())', [$name, $amount, $multiplier]);
        } catch (\Throwable) {
            $this->fail('That pay-rate name is already in use.');
        }
        $this->success('Pay rate created.');
    }

    public function createTemplate(): void
    {
        $this->requirePermission('correct_attendance');
        $name = trim((string) Request::input('name'));
        $start = trim((string) Request::input('start_time'));
        $end = trim((string) Request::input('end_time'));
        $location = trim((string) Request::input('location'));
        $rateId = Validator::optionalId(Request::input('pay_rate_id'));
        if ($name === '' || mb_strlen($name) > 120 || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end) || $start === $end || mb_strlen($location) > 190 || $rateId === false || ($rateId !== null && !$this->rateExists($rateId))) {
            $this->fail('Enter a valid shift template. Start and end times must differ.');
        }
        try {
            Database::query('INSERT INTO shift_templates (name, start_time, end_time, location, pay_rate_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', [$name, $start, $end, $location ?: null, $rateId]);
        } catch (\Throwable) {
            $this->fail('That shift template name is already in use.');
        }
        $this->success('Shift template created.');
    }

    public function createShift(): void
    {
        $this->requirePermission('correct_attendance');
        $employeeId = (int) Request::input('employee_id');
        $templateId = Validator::optionalId(Request::input('shift_template_id'));
        $rateId = Validator::optionalId(Request::input('pay_rate_id'));
        $starts = $this->normaliseDateTime('starts_at');
        $ends = $this->normaliseDateTime('ends_at');
        $location = trim((string) Request::input('location'));
        $notes = trim((string) Request::input('notes'));
        if (!$this->employeeExists($employeeId) || !$starts || !$ends || $ends <= $starts || $templateId === false || ($templateId !== null && !$this->templateExists($templateId)) || $rateId === false || ($rateId !== null && !$this->rateExists($rateId)) || mb_strlen($location) > 190 || mb_strlen($notes) > 5000) {
            $this->fail('Enter a valid employee, shift period, location, and pay rate.');
        }
        try {
            Database::transaction(function () use ($employeeId, $templateId, $rateId, $starts, $ends, $location, $notes): void {
                ShiftReview::requireAvailability($employeeId, $starts, $ends);
                Database::query(
                    'INSERT INTO shifts (employee_id, shift_template_id, pay_rate_id, starts_at, ends_at, location, status, notes, created_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, "published", ?, ?, NOW(), NOW())',
                    [$employeeId, $templateId, $rateId, $starts, $ends, $location ?: null, $notes ?: null, Auth::user()['id']]
                );
                ActivityLogger::log($employeeId, 'shift_scheduled', 'starts_at', null, $starts);
            });
        } catch (\DomainException $exception) {
            $this->fail($exception->getMessage());
        }
        $this->success('Shift published.');
    }

    public function requestSwap(): void
    {
        $this->requirePermission('view_attendance');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $shiftId = (int) Request::input('shift_id');
        $targetId = Validator::optionalId(Request::input('target_employee_id'));
        $note = trim((string) Request::input('note'));
        if ($targetId === false || $targetId === $employeeId || mb_strlen($note) > 5000) {
            $this->fail('Select one of your published shifts and a valid colleague.');
        }
        try {
            Database::transaction(function () use ($shiftId, $employeeId, $targetId, $note): void {
                $shift = Database::fetch('SELECT id FROM shifts WHERE id=? AND employee_id=? AND status="published" FOR UPDATE', [$shiftId, $employeeId]);
                if (!$shift || ($targetId !== null && !$this->employeeExists($targetId))) {
                    throw new \DomainException('Select one of your published shifts and a valid colleague.');
                }
                Database::query(
                    'INSERT INTO shift_swap_requests (shift_id, requested_by_employee_id, target_employee_id, note, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
                    [$shiftId, $employeeId, $targetId, $note ?: null]
                );
                ActivityLogger::log($employeeId, 'shift_swap_requested', 'shift_id', null, $shiftId);
            });
        } catch (\DomainException $exception) {
            $this->fail($exception->getMessage());
        }
        $this->success('Shift swap requested.');
    }

    public function decideSwap(): void
    {
        $this->requirePermission('correct_attendance');
        $id = (int) Request::input('id');
        $decision = (string) Request::input('decision');
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            $this->fail('Choose approve or reject.');
        }
        try {
            Database::transaction(function () use ($id, $decision): void {
                // Lock the parent first. Approval cancels sibling requests for this shift.
                $shiftId = Database::fetch('SELECT shift_id FROM shift_swap_requests WHERE id=?', [$id])['shift_id'] ?? null;
                $shift = Database::fetch('SELECT employee_id, status, starts_at, ends_at FROM shifts WHERE id=? FOR UPDATE', [$shiftId]);
                $swap = Database::fetch('SELECT * FROM shift_swap_requests WHERE id=? AND shift_id=? FOR UPDATE', [$id, $shiftId]);
                if (!$swap || $swap['status'] !== 'pending' || ($decision === 'approved' && !$swap['target_employee_id'])) {
                    throw new \DomainException('This swap cannot be decided. Approved swaps need a target employee.');
                }
                if ($decision === 'approved') {
                    if (!$shift || $shift['status'] !== 'published' || (int) $shift['employee_id'] !== (int) $swap['requested_by_employee_id'] || !$this->employeeExists((int) $swap['target_employee_id'])) {
                        throw new \DomainException('This shift is no longer available to swap.');
                    }
                    ShiftReview::requireAvailability((int) $swap['target_employee_id'], $shift['starts_at'], $shift['ends_at']);
                    Database::query('UPDATE shifts SET employee_id = ?, updated_at = NOW() WHERE id = ?', [$swap['target_employee_id'], $swap['shift_id']]);
                    Database::query('UPDATE shift_swap_requests SET status = "cancelled", updated_at = NOW() WHERE shift_id = ? AND id <> ? AND status = "pending"', [$swap['shift_id'], $id]);
                }
                Database::query('UPDATE shift_swap_requests SET status = ?, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?', [$decision, Auth::user()['id'], $id]);
                ActivityLogger::log((int) $swap['requested_by_employee_id'], 'shift_swap_' . $decision, 'swap_id', null, $id);
            });
        } catch (\DomainException $exception) {
            $this->fail($exception->getMessage());
        }
        $this->success('Shift swap ' . $decision . '.');
    }

    public function logTime(): void
    {
        $this->requirePermission('view_attendance');
        $manage = Auth::can('correct_attendance');
        $employeeId = $manage && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) (Auth::user()['employee_id'] ?? 0);
        $starts = $this->normaliseDateTime('started_at');
        $ends = $this->normaliseDateTime('ended_at');
        $projectId = Validator::optionalId(Request::input('work_project_id'));
        $note = trim((string) Request::input('note'));
        if (!$this->employeeExists($employeeId) || !$starts || !$ends || $ends <= $starts || $projectId === false
            || ($projectId !== null && !Database::fetch('SELECT id FROM work_projects WHERE id = ? AND status = "active"', [$projectId])) || mb_strlen($note) > 500) {
            $this->fail('Enter a valid employee, project, and time period.');
        }
        $minutes = intdiv(TimeStorage::timestamp($ends) - TimeStorage::timestamp($starts), 60);
        if ($minutes <= 0 || $minutes > 24 * 60) {
            $this->fail('A time entry must be longer than zero and no more than 24 hours.');
        }
        Database::query(
            'INSERT INTO time_entries (employee_id, work_project_id, work_date, started_at, ended_at, total_minutes, source, status, note, approved_by, created_at, updated_at)
             VALUES (?, ?, DATE(?), ?, ?, ?, "manual", ?, ?, ?, NOW(), NOW())',
            [$employeeId, $projectId, TimeStorage::local($starts, 'Y-m-d'), $starts, $ends, $minutes, $manage ? 'approved' : 'submitted', $note ?: null, $manage ? Auth::user()['id'] : null]
        );
        ActivityLogger::log($employeeId, 'time_entry_created', 'minutes', null, $minutes);
        $this->success('Time entry saved.');
    }

    public function decideTime(): void
    {
        $this->requirePermission('correct_attendance');
        $id = (int) Request::input('id');
        $status = (string) Request::input('status');
        if (!in_array($status, ['approved', 'rejected'], true) || !Database::fetch('SELECT id FROM time_entries WHERE id = ? AND status = "submitted"', [$id])) {
            $this->fail('Choose a submitted time entry and a valid decision.');
        }
        if (Database::query('UPDATE time_entries SET status = ?, approved_by = ?, updated_at = NOW() WHERE id = ? AND status = "submitted"', [$status, Auth::user()['id'], $id])->rowCount() !== 1) {
            $this->fail('This time entry has already been reviewed.');
        }
        $this->success('Time entry ' . $status . '.');
    }

    private function normaliseDateTime(string $field): ?string
    {
        $value = trim((string) Request::input($field));
        return Validator::dateTime($value) ? Validator::sqlDateTime($value) : null;
    }

    private function employeeExists(int $id): bool
    {
        return $id > 0 && Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$id]) !== null;
    }

    private function rateExists(int $id): bool
    {
        return Database::fetch('SELECT id FROM pay_rates WHERE id = ? AND status = "active"', [$id]) !== null;
    }

    private function templateExists(int $id): bool
    {
        return Database::fetch('SELECT id FROM shift_templates WHERE id = ? AND status = "active"', [$id]) !== null;
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('scheduling');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('scheduling');
    }
}
