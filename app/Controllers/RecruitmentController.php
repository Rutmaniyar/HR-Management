<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;

final class RecruitmentController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('manage_employees');
        $vacancies = Database::fetchAll(
            'SELECT v.*, d.name AS department_name, des.name AS designation_name, COUNT(c.id) AS candidate_count,
                    SUM(c.status = "shortlisted") AS shortlisted_count
             FROM vacancies v LEFT JOIN departments d ON d.id = v.department_id
             LEFT JOIN designations des ON des.id = v.designation_id LEFT JOIN candidates c ON c.vacancy_id = v.id
             GROUP BY v.id ORDER BY FIELD(v.status,"open","draft","paused","closed"), v.created_at DESC'
        );
        $candidates = Database::fetchAll(
            'SELECT c.*, v.title AS vacancy_title, e.employee_number AS hired_employee_number, matched.id AS match_id, matched.legal_name AS match_name, matched.employee_number AS match_number
             FROM candidates c INNER JOIN vacancies v ON v.id = c.vacancy_id
             LEFT JOIN employees e ON e.id = c.hired_employee_id
             LEFT JOIN employees matched ON matched.work_email = c.email AND matched.deleted_at IS NULL AND c.hired_employee_id IS NULL
             ORDER BY FIELD(c.status,"applied","screening","shortlisted","interview","offer","hired","rejected"), c.created_at DESC LIMIT 250'
        );
        $departments = Database::fetchAll('SELECT id, name FROM departments WHERE status = "active" ORDER BY name');
        $designations = Database::fetchAll('SELECT id, name FROM designations WHERE status = "active" ORDER BY name');
        $this->render('recruitment/index', compact('vacancies', 'candidates', 'departments', 'designations') + ['title' => 'Recruitment']);
    }

    public function createVacancy(): void
    {
        $this->requirePermission('manage_employees');
        $title = trim((string) Request::input('title'));
        $departmentId = Validator::optionalId(Request::input('department_id'));
        $designationId = Validator::optionalId(Request::input('designation_id'));
        $location = trim((string) Request::input('location'));
        $description = trim((string) Request::input('description'));
        $closing = trim((string) Request::input('closing_date'));
        $status = (string) Request::input('status');
        if ($title === '' || mb_strlen($title) > 190 || mb_strlen($location) > 190 || mb_strlen($description) > 10000 || ($closing !== '' && !Validator::date($closing)) || !in_array($status, ['draft', 'open'], true) || $departmentId === false || $designationId === false || ($departmentId !== null && !Database::fetch('SELECT id FROM departments WHERE id = ?', [$departmentId])) || ($designationId !== null && !Database::fetch('SELECT id FROM designations WHERE id = ?', [$designationId]))) {
            $this->fail('Enter a valid vacancy title, location, closing date, and status.');
        }
        Database::query(
            'INSERT INTO vacancies (title, department_id, designation_id, location, description, closing_date, status, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [$title, $departmentId, $designationId, $location ?: null, $description ?: null, $closing ?: null, $status, Auth::user()['id']]
        );
        ActivityLogger::log(null, 'vacancy_created', 'title', null, $title);
        $this->success('Vacancy created.');
    }

    public function addCandidate(): void
    {
        $this->requirePermission('manage_employees');
        $vacancyId = (int) Request::input('vacancy_id');
        $name = trim((string) Request::input('name'));
        $email = strtolower(trim((string) Request::input('email')));
        $phone = trim((string) Request::input('phone'));
        $source = trim((string) Request::input('source'));
        $notes = trim((string) Request::input('notes'));
        if (!Database::fetch('SELECT id FROM vacancies WHERE id = ? AND status IN ("open","paused")', [$vacancyId]) || $name === '' || mb_strlen($name) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || mb_strlen($phone) > 80 || mb_strlen($source) > 120 || mb_strlen($notes) > 10000) {
            $this->fail('Select an active vacancy and enter a valid candidate name and email.');
        }
        try {
            Database::query(
                'INSERT INTO candidates (vacancy_id, name, email, phone, source, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$vacancyId, $name, $email, $phone ?: null, $source ?: null, $notes ?: null]
            );
        } catch (\Throwable) {
            $this->fail('That candidate email is already attached to this vacancy.');
        }
        ActivityLogger::log(null, 'candidate_added', 'email', null, $email);
        $this->success('Candidate added.');
    }

    public function updateCandidate(): void
    {
        $this->requirePermission('manage_employees');
        $id = (int) Request::input('id');
        $status = (string) Request::input('status');
        $note = trim((string) Request::input('note'));
        if (!in_array($status, ['applied', 'screening', 'shortlisted', 'interview', 'offer', 'hired', 'rejected'], true) || mb_strlen($note) > 10000) {
            $this->fail('Choose a valid recruitment stage and note.');
        }
        try {
            Database::transaction(function () use ($id, $status, $note): void {
                $candidate = Database::fetch(
                    'SELECT c.*, v.department_id, v.designation_id FROM candidates c INNER JOIN vacancies v ON v.id = c.vacancy_id WHERE c.id = ? FOR UPDATE',
                    [$id]
                );
                if (!$candidate) {
                    throw new \DomainException('Candidate not found.');
                }
                $employeeId = $candidate['hired_employee_id'];
                if ($employeeId) {
                    if ($status !== 'hired') {
                        throw new \DomainException('This hire is already linked. Manage employment changes in the employee record.');
                    }
                    return;
                }
                if ($status === 'hired' && Request::input('link_employee')) {
                    $match = Database::fetch('SELECT id FROM employees WHERE id = ? AND work_email = ? AND deleted_at IS NULL FOR UPDATE', [(int) Request::input('link_employee'), $candidate['email']]);
                    if (!$match) {
                        throw new \DomainException('The selected employee no longer matches this email. Review the candidate again.');
                    }
                    $employeeId = $match['id'];
                    ActivityLogger::log((int) $employeeId, 'candidate_linked', 'candidate_id', null, $id);
                }
                if ($status === 'hired' && !$employeeId) {
                    if (Database::fetch('SELECT id FROM employees WHERE work_email = ? AND deleted_at IS NULL', [$candidate['email']])) {
                        throw new \DomainException('An employee already uses this candidate email. Link the existing employee instead of creating a duplicate.');
                    }
                    $employeeNumber = 'EMP-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                    $employeeId = Database::insert(
                        'INSERT INTO employees (employee_number, legal_name, work_email, department_id, designation_id, employment_status, onboarding_status, created_by, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, "onboarding", "recruitment_handoff", ?, NOW(), NOW())',
                        [$employeeNumber, $candidate['name'], $candidate['email'], $candidate['department_id'], $candidate['designation_id'], Auth::user()['id']]
                    );
                    $workflow = Database::fetch('SELECT id FROM workflow_templates WHERE category = "onboarding" AND status = "active" ORDER BY id LIMIT 1');
                    if ($workflow) {
                        foreach (Database::fetchAll('SELECT * FROM workflow_steps WHERE workflow_template_id = ? ORDER BY sort_order, id', [$workflow['id']]) as $step) {
                            $due = (new \DateTimeImmutable())->modify(((int) $step['due_offset_days']) . ' days')->format('Y-m-d');
                            Database::query(
                                'INSERT INTO employee_tasks (employee_id, workflow_template_id, title, due_date, created_by, assigned_to, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                                [$employeeId, $workflow['id'], $step['title'], $due, Auth::user()['id'], Auth::user()['id']]
                            );
                        }
                    }
                }
                Database::query('UPDATE candidates SET status = ?, notes = IF(? = "", notes, ?), hired_employee_id = ?, updated_at = NOW() WHERE id = ?', [$status, $note, $note, $employeeId, $id]);
                Database::query('INSERT INTO candidate_stage_history (candidate_id, old_status, new_status, note, changed_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())', [$id, $candidate['status'], $status, $note ?: null, Auth::user()['id']]);
                ActivityLogger::log($employeeId ? (int) $employeeId : null, 'candidate_stage_updated', 'status', $candidate['status'], $status);
            });
        } catch (\DomainException $exception) {
            $this->fail($exception->getMessage());
        }
        $this->success($status === 'hired' ? 'Employee linked. Check onboarding and Right to Work evidence before activation.' : 'Candidate stage updated.');
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('recruitment');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('recruitment');
    }
}
