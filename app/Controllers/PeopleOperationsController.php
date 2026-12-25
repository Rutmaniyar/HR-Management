<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\ReviewQueue;

final class PeopleOperationsController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_own_profile');
        $user = Auth::user();
        $manage = Auth::can('manage_employees');
        $employeeId = (int) ($user['employee_id'] ?? 0);
        $scope = $manage ? '' : ' WHERE e.id = ?';
        $params = $manage ? [] : [$employeeId];

        $sickness = Database::fetchAll(
            'SELECT sr.*, e.legal_name FROM sickness_records sr INNER JOIN employees e ON e.id = sr.employee_id'
            . ($manage ? '' : ' WHERE sr.employee_id = ?') . ' ORDER BY sr.start_date DESC LIMIT 100',
            $manage ? [] : [$employeeId]
        );
        $triggers = $manage ? Database::fetchAll(
            'SELECT e.id, e.legal_name, COUNT(sr.id) AS occurrences, COALESCE(SUM(sr.total_days),0) AS days_absent
             FROM employees e INNER JOIN sickness_records sr ON sr.employee_id = e.id AND sr.start_date >= DATE_SUB(?, INTERVAL 180 DAY)
             WHERE e.deleted_at IS NULL GROUP BY e.id, e.legal_name
             HAVING occurrences >= 3 OR days_absent >= 10 ORDER BY occurrences DESC, days_absent DESC', [date('Y-m-d')]
        ) : [];
        $templates = Database::fetchAll(
            'SELECT wt.*, COUNT(ws.id) AS step_count FROM workflow_templates wt
             LEFT JOIN workflow_steps ws ON ws.workflow_template_id = wt.id
             GROUP BY wt.id ORDER BY wt.name'
        );
        $tasks = Database::fetchAll(
            'SELECT et.*, e.legal_name, wt.name AS workflow_name
             FROM employee_tasks et INNER JOIN employees e ON e.id = et.employee_id
             LEFT JOIN workflow_templates wt ON wt.id = et.workflow_template_id'
            . ($manage ? '' : ' WHERE et.employee_id = ? OR et.assigned_to = ?')
            . ' ORDER BY (et.status = "completed"), et.due_date IS NULL, et.due_date, et.created_at DESC LIMIT 150',
            $manage ? [] : [$employeeId, $user['id']]
        );
        $fields = Database::fetchAll('SELECT * FROM custom_field_definitions WHERE status = "active" ORDER BY name');
        $values = $manage ? Database::fetchAll(
            'SELECT ecv.*, e.legal_name, cfd.name AS field_name FROM employee_custom_field_values ecv
             INNER JOIN employees e ON e.id = ecv.employee_id
             INNER JOIN custom_field_definitions cfd ON cfd.id = ecv.custom_field_id
             ORDER BY e.legal_name, cfd.name'
        ) : Database::fetchAll(
            'SELECT ecv.*, e.legal_name, cfd.name AS field_name FROM employee_custom_field_values ecv
             INNER JOIN employees e ON e.id = ecv.employee_id
             INNER JOIN custom_field_definitions cfd ON cfd.id = ecv.custom_field_id
             WHERE ecv.employee_id = ? ORDER BY cfd.name',
            [$employeeId]
        );
        $employees = $manage ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name') : [];

        $reviewPage = max(1, min(1000000, (int) Request::input('reviews', 1)));
        $reviews = $manage ? ReviewQueue::page(false, $reviewPage) : [];
        $owners = $manage ? ReviewQueue::owners(false) : [];
        $this->render('people-operations/index', compact('reviewPage', 'reviews', 'owners', 'manage', 'employees', 'sickness', 'triggers', 'templates', 'tasks', 'fields', 'values') + ['title' => 'People operations']);
    }

    public function recordSickness(): void
    {
        $this->requirePermission('manage_employees');
        $employeeId = (int) Request::input('employee_id');
        $start = trim((string) Request::input('start_date'));
        $end = trim((string) Request::input('end_date'));
        $reason = trim((string) Request::input('reason'));
        if (!$this->employeeExists($employeeId) || !Validator::date($start) || !Validator::date($end) || $end < $start || mb_strlen($reason) > 255) {
            $this->fail('Enter a valid employee, date range, and reason.');
        }
        $days = (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days + 1;
        Database::query(
            'INSERT INTO sickness_records (employee_id, start_date, end_date, total_days, reason, recorded_by, review_owner, review_due, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(?, INTERVAL 1 DAY), NOW(), NOW())',
            [$employeeId, $start, $end, $days, $reason ?: null, Auth::user()['id'], Auth::user()['id'], $end]
        );
        ActivityLogger::log($employeeId, 'sickness_recorded', 'date_range', null, $start . ' to ' . $end);
        $this->success('Sickness absence recorded.');
    }

    public function completeReturnToWork(): void
    {
        $this->requirePermission('manage_employees');
        $id = (int) Request::input('id');
        $record = Database::fetch('SELECT employee_id FROM sickness_records WHERE id = ?', [$id]);
        if (!$record) {
            $this->fail('Sickness record not found.');
        }
        if (Database::query('UPDATE sickness_records SET return_to_work_completed = 1, updated_at = NOW() WHERE id = ? AND return_to_work_completed = 0', [$id])->rowCount() !== 1) {
            $this->fail('This return-to-work check was already completed.');
        }
        ActivityLogger::log((int) $record['employee_id'], 'return_to_work_completed', 'sickness_record_id', null, $id);
        $this->success('Return-to-work check completed.');
    }

    public function createWorkflow(): void
    {
        $this->requirePermission('manage_employees');
        $name = trim((string) Request::input('name'));
        $category = (string) Request::input('category');
        $description = trim((string) Request::input('description'));
        $steps = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) Request::input('steps')) ?: [])));
        if ($name === '' || mb_strlen($name) > 190 || !in_array($category, ['onboarding', 'offboarding', 'general'], true) || mb_strlen($description) > 5000 || !$steps || count($steps) > 50) {
            $this->fail('Enter a workflow name and between 1 and 50 steps.');
        }
        Database::transaction(function () use ($name, $category, $description, $steps): void {
            $templateId = Database::insert(
                'INSERT INTO workflow_templates (name, category, description, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())',
                [$name, $category, $description ?: null, Auth::user()['id']]
            );
            foreach ($steps as $index => $step) {
                Database::query(
                    'INSERT INTO workflow_steps (workflow_template_id, title, due_offset_days, sort_order, created_at) VALUES (?, ?, ?, ?, NOW())',
                    [$templateId, mb_substr($step, 0, 190), $index, $index]
                );
            }
        });
        ActivityLogger::log(null, 'workflow_created', 'name', null, $name);
        $this->success('Workflow template created.');
    }

    public function assignWorkflow(): void
    {
        $this->requirePermission('manage_employees');
        $templateId = (int) Request::input('workflow_template_id');
        $employeeId = (int) Request::input('employee_id');
        $start = trim((string) Request::input('start_date', date('Y-m-d')));
        $template = Database::fetch('SELECT id FROM workflow_templates WHERE id = ? AND status = "active"', [$templateId]);
        $steps = Database::fetchAll('SELECT * FROM workflow_steps WHERE workflow_template_id = ? ORDER BY sort_order, id', [$templateId]);
        if (!$template || !$steps || !$this->employeeExists($employeeId) || !Validator::date($start)) {
            $this->fail('Select a valid workflow, employee, and start date.');
        }
        Database::transaction(function () use ($templateId, $employeeId, $start, $steps): void {
            foreach ($steps as $step) {
                $due = (new \DateTimeImmutable($start))->modify(((int) $step['due_offset_days']) . ' days')->format('Y-m-d');
                Database::query(
                    'INSERT INTO employee_tasks (employee_id, workflow_template_id, title, due_date, assigned_to, created_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [$employeeId, $templateId, $step['title'], $due, Auth::user()['id'], Auth::user()['id']]
                );
            }
        });
        ActivityLogger::log($employeeId, 'workflow_assigned', 'workflow_template_id', null, $templateId);
        $this->success('Workflow assigned.');
    }

    public function updateTask(): void
    {
        $this->requirePermission('view_own_profile');
        $id = (int) Request::input('id');
        $status = (string) Request::input('status');
        if (!in_array($status, ['pending', 'in_progress', 'completed', 'cancelled'], true)) {
            $this->fail('Choose a valid task status.');
        }
        $task = Database::fetch('SELECT * FROM employee_tasks WHERE id = ?', [$id]);
        $user = Auth::user();
        if (!$task || (!Auth::can('manage_employees') && (int) $task['employee_id'] !== (int) ($user['employee_id'] ?? 0) && (int) ($task['assigned_to'] ?? 0) !== (int) $user['id'])) {
            $this->abort(403, 'You cannot update this task.');
        }
        Database::query(
            'UPDATE employee_tasks SET status = ?, completed_at = IF(? = "completed", NOW(), NULL), updated_at = NOW() WHERE id = ?',
            [$status, $status, $id]
        );
        ActivityLogger::log((int) $task['employee_id'], 'employee_task_updated', 'status', $task['status'], $status);
        $this->success('Task updated.');
    }

    public function createCustomField(): void
    {
        $this->requirePermission('manage_employees');
        $name = trim((string) Request::input('name'));
        $type = (string) Request::input('field_type');
        $options = trim((string) Request::input('options_text'));
        $key = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', $name), '_'));
        if ($name === '' || mb_strlen($name) > 120 || $key === '' || !in_array($type, ['text', 'number', 'date', 'select'], true) || ($type === 'select' && $options === '')) {
            $this->fail('Enter a valid field name, type, and options for select fields.');
        }
        try {
            Database::query(
                'INSERT INTO custom_field_definitions (name, field_key, field_type, options_text, is_required, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$name, $key, $type, $options ?: null, Request::input('is_required') ? 1 : 0, Auth::user()['id']]
            );
        } catch (\Throwable) {
            $this->fail('That custom field already exists.');
        }
        $this->success('Custom employee field created.');
    }

    public function saveCustomValue(): void
    {
        $this->requirePermission('manage_employees');
        $employeeId = (int) Request::input('employee_id');
        $fieldId = (int) Request::input('custom_field_id');
        $value = trim((string) Request::input('value'));
        $field = Database::fetch('SELECT * FROM custom_field_definitions WHERE id = ? AND status = "active"', [$fieldId]);
        if (!$field || !$this->employeeExists($employeeId) || mb_strlen($value) > 5000 || !$this->validCustomValue($field, $value)) {
            $this->fail('Enter a value that matches the selected custom field.');
        }
        $reviewDue = trim((string) Request::input('review_due', ''));
        if ($reviewDue !== '' && !Validator::date($reviewDue)) {
            $this->fail('Choose a valid follow-up date.');
        }
        Database::query(
            'INSERT INTO employee_custom_field_values (employee_id, custom_field_id, value_text, updated_by, review_owner, review_due, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE value_text = VALUES(value_text), updated_by = VALUES(updated_by),
                 review_owner = COALESCE(VALUES(review_owner), review_owner), review_due = COALESCE(VALUES(review_due), review_due), updated_at = NOW()',
            [$employeeId, $fieldId, $value === '' ? null : $value, Auth::user()['id'], $reviewDue ? Auth::user()['id'] : null, $reviewDue ?: null]
        );
        ActivityLogger::log($employeeId, 'custom_field_updated', $field['field_key']);
        $this->success('Custom field value saved.');
    }

    private function validCustomValue(array $field, string $value): bool
    {
        if ($value === '') {
            return !(bool) $field['is_required'];
        }
        return match ($field['field_type']) {
            'number' => filter_var($value, FILTER_VALIDATE_FLOAT) !== false,
            'date' => Validator::date($value),
            'select' => in_array($value, array_map('trim', explode(',', (string) $field['options_text'])), true),
            default => true,
        };
    }

    public function updateReview(): void
    {
        $this->requirePermission('manage_employees');
        try {
            ReviewQueue::update(false, Request::post());
        } catch (\DomainException $exception) {
            $this->fail($exception->getMessage());
        }
        flash('success', Request::input('action') === 'close' ? 'Review closed.' : 'Assignment saved.');
        redirect('people-operations?reviews=' . max(1, (int) Request::input('reviews', 1)) . '#reviews');
    }

    private function employeeExists(int $id): bool
    {
        return $id > 0 && Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$id]) !== null;
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('people-operations');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('people-operations');
    }
}
