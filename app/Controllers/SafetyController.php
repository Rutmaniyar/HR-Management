<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\ReviewQueue;

final class SafetyController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_own_profile');
        $manage = Auth::can('manage_employees');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $teamScope = 'e.deleted_at IS NULL AND (e.id = ? OR e.manager_id = ?)';
        $scopeWhere = $manage ? '' : ' WHERE ' . $teamScope;
        $scopeParams = $manage ? [] : [$employeeId, $employeeId];
        Database::query('UPDATE safety_checks SET status = "overdue" WHERE status = "pending" AND due_date < ?', [date('Y-m-d')]);
        $summary = [
            'open_risks' => $manage
                ? (Database::fetch('SELECT COUNT(*) total FROM risk_assessments WHERE status IN ("open","review_due")')['total'] ?? 0)
                : (Database::fetch('SELECT COUNT(*) total FROM risk_assessments ra INNER JOIN employees e ON e.id = ra.owner_employee_id WHERE ra.status IN ("open","review_due") AND ' . $teamScope, $scopeParams)['total'] ?? 0),
            'open_events' => $manage
                ? (Database::fetch('SELECT COUNT(*) total FROM safety_events WHERE status <> "closed"')['total'] ?? 0)
                : (Database::fetch('SELECT COUNT(*) total FROM safety_events se INNER JOIN employees e ON e.id = se.employee_id WHERE se.status <> "closed" AND ' . $teamScope, $scopeParams)['total'] ?? 0),
            'overdue_checks' => $manage
                ? (Database::fetch('SELECT COUNT(*) total FROM safety_checks WHERE status = "overdue"')['total'] ?? 0)
                : (Database::fetch('SELECT COUNT(*) total FROM safety_checks sc INNER JOIN employees e ON e.id = sc.assigned_to_employee_id WHERE sc.status = "overdue" AND ' . $teamScope, $scopeParams)['total'] ?? 0),
            'expiring_certificates' => $manage
                ? (Database::fetch('SELECT COUNT(*) total FROM safety_certifications WHERE expiry_date BETWEEN ? AND DATE_ADD(?, INTERVAL 60 DAY)', [date('Y-m-d'), date('Y-m-d')])['total'] ?? 0)
                : (Database::fetch('SELECT COUNT(*) total FROM safety_certifications sc INNER JOIN employees e ON e.id = sc.employee_id WHERE sc.expiry_date BETWEEN ? AND DATE_ADD(?, INTERVAL 60 DAY) AND ' . $teamScope, [date('Y-m-d'), date('Y-m-d'), ...$scopeParams])['total'] ?? 0),
        ];
        $risks = $manage
            ? Database::fetchAll('SELECT ra.*, e.legal_name AS owner_name FROM risk_assessments ra LEFT JOIN employees e ON e.id = ra.owner_employee_id ORDER BY FIELD(ra.risk_level,"critical","high","medium","low"), ra.review_date')
            : Database::fetchAll('SELECT ra.*, e.legal_name AS owner_name FROM risk_assessments ra INNER JOIN employees e ON e.id = ra.owner_employee_id WHERE ' . $teamScope . ' ORDER BY FIELD(ra.risk_level,"critical","high","medium","low"), ra.review_date', $scopeParams);
        $events = $manage
            ? Database::fetchAll('SELECT se.*, e.legal_name FROM safety_events se LEFT JOIN employees e ON e.id = se.employee_id ORDER BY se.occurred_at DESC LIMIT 100')
            : Database::fetchAll('SELECT se.*, e.legal_name FROM safety_events se INNER JOIN employees e ON e.id = se.employee_id WHERE ' . $teamScope . ' ORDER BY se.occurred_at DESC LIMIT 100', $scopeParams);
        $checks = Database::fetchAll('SELECT sc.*, e.legal_name AS assignee_name FROM safety_checks sc LEFT JOIN employees e ON e.id = sc.assigned_to_employee_id' . $scopeWhere . ' ORDER BY FIELD(sc.status,"overdue","pending","completed","cancelled"), sc.due_date LIMIT 100', $scopeParams);
        $certifications = Database::fetchAll('SELECT sc.*, e.legal_name FROM safety_certifications sc INNER JOIN employees e ON e.id = sc.employee_id' . $scopeWhere . ' ORDER BY sc.expiry_date IS NULL, sc.expiry_date LIMIT 100', $scopeParams);
        $roles = Database::fetchAll('SELECT sr.*, e.legal_name FROM safety_roles sr INNER JOIN employees e ON e.id = sr.employee_id' . $scopeWhere . ' ORDER BY sr.effective_to IS NOT NULL, sr.role_name, e.legal_name', $scopeParams);
        $employees = $manage ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name') : [];
        $reviewPage = max(1, min(1000000, (int) Request::input('reviews', 1)));
        $reviews = $manage ? ReviewQueue::page(true, $reviewPage) : [];
        $owners = $manage ? ReviewQueue::owners(true) : [];
        $this->render('safety/index', compact('reviewPage', 'reviews', 'owners', 'manage', 'summary', 'employees', 'risks', 'events', 'checks', 'certifications', 'roles') + ['title' => 'Health and safety']);
    }

    public function createRisk(): void
    {
        $this->requirePermission('manage_employees');
        $title = trim((string) Request::input('title'));
        $area = trim((string) Request::input('area'));
        $hazard = trim((string) Request::input('hazard'));
        $controls = trim((string) Request::input('controls'));
        $level = (string) Request::input('risk_level');
        $owner = Request::input('owner_employee_id') !== '' ? (int) Request::input('owner_employee_id') : null;
        $review = trim((string) Request::input('review_date'));
        if ($title === '' || mb_strlen($title) > 190 || $area === '' || mb_strlen($area) > 190 || $hazard === '' || mb_strlen($hazard) > 10000 || $controls === '' || mb_strlen($controls) > 10000 || !in_array($level, ['low', 'medium', 'high', 'critical'], true) || ($review !== '' && !Validator::date($review)) || ($owner && !$this->employeeExists($owner))) {
            $this->fail('Complete the risk assessment with a valid title, area, hazard, controls, owner, and review date.');
        }
        Database::query(
            'INSERT INTO risk_assessments (title, area, hazard, risk_level, controls, owner_employee_id, review_date, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [$title, $area, $hazard, $level, $controls, $owner, $review ?: null, Auth::user()['id']]
        );
        ActivityLogger::log($owner, 'risk_assessment_created', 'title', null, $title);
        $this->success('Risk assessment created.');
    }

    public function reportEvent(): void
    {
        $this->requirePermission('view_own_profile');
        $type = (string) Request::input('event_type');
        $occurred = $this->normaliseDateTime('occurred_at');
        $location = trim((string) Request::input('location'));
        $description = trim((string) Request::input('description'));
        $severity = (string) Request::input('severity');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        if (!in_array($type, ['accident', 'incident', 'hazard', 'near_miss'], true) || !$occurred || mb_strlen($location) > 190 || $description === '' || mb_strlen($description) > 10000 || !in_array($severity, ['low', 'medium', 'high', 'critical'], true)) {
            $this->fail('Enter a valid safety event, occurrence time, severity, and description.');
        }
        Database::query(
            'INSERT INTO safety_events (event_type, occurred_at, location, description, severity, employee_id, reported_by, followup_due, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [$type, $occurred, $location ?: null, $description, $severity, $employeeId ?: null, Auth::user()['id'], date('Y-m-d')]
        );
        ActivityLogger::log($employeeId ?: null, 'safety_event_reported', 'event_type', null, $type);
        $this->success('Safety event reported.');
    }

    public function addCertification(): void
    {
        $this->requirePermission('manage_employees');
        $employeeId = (int) Request::input('employee_id');
        $title = trim((string) Request::input('title'));
        $issuer = trim((string) Request::input('issuer'));
        $issue = trim((string) Request::input('issue_date'));
        $expiry = trim((string) Request::input('expiry_date'));
        if (!$this->employeeExists($employeeId) || $title === '' || mb_strlen($title) > 190 || mb_strlen($issuer) > 190 || ($issue !== '' && !Validator::date($issue)) || ($expiry !== '' && !Validator::date($expiry)) || ($issue && $expiry && $expiry < $issue)) {
            $this->fail('Enter a valid employee, certification, issuer, and date range.');
        }
        Database::query('INSERT INTO safety_certifications (employee_id, title, issuer, issue_date, expiry_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', [$employeeId, $title, $issuer ?: null, $issue ?: null, $expiry ?: null]);
        $this->success('Safety certification recorded.');
    }

    public function addRole(): void
    {
        $this->requirePermission('manage_employees');
        $employeeId = (int) Request::input('employee_id');
        $role = trim((string) Request::input('role_name'));
        $from = trim((string) Request::input('effective_from'));
        $to = trim((string) Request::input('effective_to'));
        if (!$this->employeeExists($employeeId) || $role === '' || mb_strlen($role) > 120 || !Validator::date($from) || ($to !== '' && (!Validator::date($to) || $to < $from))) {
            $this->fail('Enter a valid employee, safety role, and effective dates.');
        }
        Database::query('INSERT INTO safety_roles (employee_id, role_name, effective_from, effective_to, created_at) VALUES (?, ?, ?, ?, NOW())', [$employeeId, $role, $from, $to ?: null]);
        $this->success('Safety role assigned.');
    }

    public function createCheck(): void
    {
        $this->requirePermission('manage_employees');
        $title = trim((string) Request::input('title'));
        $frequency = (string) Request::input('frequency');
        $due = trim((string) Request::input('due_date'));
        $employeeId = Request::input('assigned_to_employee_id') !== '' ? (int) Request::input('assigned_to_employee_id') : null;
        if ($title === '' || mb_strlen($title) > 190 || !in_array($frequency, ['once', 'daily', 'weekly', 'monthly', 'quarterly', 'annual'], true) || !Validator::date($due) || ($employeeId && !$this->employeeExists($employeeId))) {
            $this->fail('Enter a valid check title, frequency, due date, and assignee.');
        }
        Database::query('INSERT INTO safety_checks (title, frequency, due_date, assigned_to_employee_id, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', [$title, $frequency, $due, $employeeId, Auth::user()['id']]);
        $this->success('Safety check scheduled.');
    }

    public function completeCheck(): void
    {
        $this->requirePermission('view_own_profile');
        $id = (int) Request::input('id');
        $notes = trim((string) Request::input('notes'));
        $check = Database::fetch('SELECT * FROM safety_checks WHERE id = ?', [$id]);
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        if (!$check || (!Auth::can('manage_employees') && ($employeeId <= 0 || (int) ($check['assigned_to_employee_id'] ?? 0) !== $employeeId)) || mb_strlen($notes) > 5000) {
            $this->abort(403, 'You cannot complete this safety check.');
        }
        $updated = Database::query(
            'UPDATE safety_checks SET status = "completed", notes = ?, completed_at = NOW(), updated_at = NOW()
             WHERE id = ? AND status IN ("pending", "overdue") AND (assigned_to_employee_id = ? OR ? = 1)',
            [$notes ?: null, $id, $employeeId, (int) Auth::can('manage_employees')]
        )->rowCount();
        if ($updated !== 1) {
            $this->fail('This safety check is no longer pending.');
        }
        ActivityLogger::log($employeeId ?: null, 'safety_check_completed', 'check_id', null, $id);
        $this->success('Safety check completed.');
    }

    private function normaliseDateTime(string $field): ?string
    {
        $value = trim((string) Request::input($field));
        return Validator::dateTime($value) ? Validator::sqlDateTime($value) : null;
    }

    public function updateReview(): void
    {
        $this->requirePermission('manage_employees');
        try {
            ReviewQueue::update(true, Request::post());
        } catch (\DomainException $exception) {
            $this->fail($exception->getMessage());
        }
        flash('success', Request::input('action') === 'close' ? 'Review closed.' : 'Assignment saved.');
        redirect('safety?reviews=' . max(1, (int) Request::input('reviews', 1)) . '#reviews');
    }

    private function employeeExists(int $id): bool
    {
        return $id > 0 && Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$id]) !== null;
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('safety');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('safety');
    }
}
