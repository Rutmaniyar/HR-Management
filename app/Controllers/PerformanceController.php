<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Encryption;
use App\Core\Validator;
use App\Services\ActivityLogger;
use App\Services\PerformanceService;

final class PerformanceController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('self_appraisal');
        $user = Auth::user();
        $all = Auth::can('manage_performance');
        $employeeId = $all ? (Request::input('employee_id') ?: null) : (int) ($user['employee_id'] ?? 0);
        $where = '1=1';
        $params = [];
        if (!$all || $employeeId) {
            $where .= ' AND pg.employee_id = ?';
            $params[] = $employeeId;
        }
        $goals = Database::fetchAll(
            "SELECT pg.*, e.legal_name FROM performance_goals pg INNER JOIN employees e ON e.id = pg.employee_id WHERE {$where} ORDER BY pg.due_date ASC, pg.created_at DESC",
            $params
        );
        $cycles = Database::fetchAll('SELECT * FROM appraisal_cycles WHERE status IN ("open", "review") ORDER BY start_date DESC');
        $appraisalWhere = $all ? '1=1' : 'a.employee_id = ?';
        $appraisalParams = $all ? [] : [$user['employee_id'] ?: 0];
        $appraisals = Database::fetchAll(
            "SELECT a.*, e.legal_name, ac.name AS cycle_name
             FROM appraisals a
             INNER JOIN employees e ON e.id = a.employee_id
             INNER JOIN appraisal_cycles ac ON ac.id = a.appraisal_cycle_id
             WHERE {$appraisalWhere}
             ORDER BY a.updated_at DESC LIMIT 100",
            $appraisalParams
        );
        $companyGoals = Database::fetchAll('SELECT * FROM company_goals' . ($all ? '' : ' WHERE status IN ("active","achieved")') . ' ORDER BY FIELD(status,"active","draft","achieved","cancelled"), due_date IS NULL, due_date');
        $deliverables = Database::fetchAll(
            'SELECT d.*, e.legal_name, cg.title AS company_goal_title FROM deliverables d
             INNER JOIN employees e ON e.id = d.employee_id LEFT JOIN company_goals cg ON cg.id = d.company_goal_id'
            . ($all ? '' : ' WHERE d.employee_id = ?') . ' ORDER BY FIELD(d.status,"blocked","in_progress","not_started","completed"), d.due_date IS NULL, d.due_date',
            $all ? [] : [(int) ($user['employee_id'] ?? 0)]
        );
        $oneToOnes = Database::fetchAll(
            'SELECT oto.*, prep.encrypted_note, employee.legal_name AS employee_name, manager.legal_name AS manager_name
             FROM one_to_ones oto INNER JOIN employees employee ON employee.id = oto.employee_id
             INNER JOIN employees manager ON manager.id = oto.manager_id
             LEFT JOIN meeting_preparation prep ON prep.meeting_id = oto.id AND prep.author_id = ?'
            . ($all ? '' : ' WHERE oto.employee_id = ? OR (oto.manager_id = ? AND employee.manager_id = oto.manager_id)')
            . ' ORDER BY FIELD(oto.status,"scheduled","completed","cancelled"), oto.scheduled_at DESC LIMIT 150',
            $all ? [$user['id']] : [$user['id'], (int) ($user['employee_id'] ?? 0), (int) ($user['employee_id'] ?? 0)]
        );
        $employees = $all ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name') : [];
        $this->render('performance/index', compact('goals', 'cycles', 'appraisals', 'companyGoals', 'deliverables', 'oneToOnes', 'employees', 'all') + ['title' => 'Performance']);
    }

    public function storeGoal(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = (int) Request::input('employee_id');
        $title = is_scalar(Request::input('title')) ? trim((string) Request::input('title')) : '';
        $description = is_scalar(Request::input('description')) ? trim((string) Request::input('description')) : '';
        $metric = is_scalar(Request::input('metric')) ? trim((string) Request::input('metric')) : '';
        $target = is_scalar(Request::input('target_value')) ? trim((string) Request::input('target_value')) : '';
        $dueDate = is_scalar(Request::input('due_date')) ? trim((string) Request::input('due_date')) : '';
        if (!Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId])) {
            flash('error', 'Select a valid employee.');
            redirect('performance');
        }
        if ($title === '' || mb_strlen($title) > 190 || mb_strlen($metric) > 190 || mb_strlen($target) > 120 || mb_strlen($description) > 10000) {
            flash('error', 'Enter a goal title of 190 characters or fewer and shorten any overlong goal details.');
            redirect('performance');
        }
        if ($dueDate !== '' && !Validator::date($dueDate)) {
            flash('error', 'Enter a valid goal due date.');
            redirect('performance');
        }
        Database::query(
            'INSERT INTO performance_goals (employee_id, title, description, metric, target_value, due_date, status, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, "active", ?, NOW(), NOW())',
            [$employeeId, $title, $description ?: null, $metric ?: null, $target ?: null, $dueDate ?: null, $user['id']]
        );
        ActivityLogger::log($employeeId, 'performance_goal_created', 'title', null, $title);
        flash('success', 'Goal created.');
        redirect('performance');
    }

    public function storeCycle(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        try {
            PerformanceService::createCycle(Request::post());
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('performance');
        }
        flash('success', 'Appraisal cycle created.');
        redirect('performance');
    }

    public function storeAppraisal(): void
    {
        $this->requirePermission('self_appraisal');
        Csrf::requireValid();
        $user = Auth::user();
        $all = Auth::can('manage_performance');
        $employeeId = $all && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) $user['employee_id'];
        $cycleId = (int) Request::input('appraisal_cycle_id');
        $cycle = Database::fetch('SELECT id FROM appraisal_cycles WHERE id = ? AND status IN ("open", "review")', [$cycleId]);
        $employee = Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]);
        if (!$cycle || !$employee) {
            flash('error', 'Select a valid employee and an appraisal cycle that is open or in review.');
            redirect('performance');
        }
        $selfReview = is_scalar(Request::input('self_review')) ? trim((string) Request::input('self_review')) : '';
        $managerReview = $all && is_scalar(Request::input('manager_review')) ? trim((string) Request::input('manager_review')) : '';
        $hrReview = $all && is_scalar(Request::input('hr_review')) ? trim((string) Request::input('hr_review')) : '';
        if (max(mb_strlen($selfReview), mb_strlen($managerReview), mb_strlen($hrReview)) > 10000) {
            flash('error', 'Each review must be 10,000 characters or fewer.');
            redirect('performance');
        }
        $rating = null;
        if ($all && Request::input('rating') !== null && Request::input('rating') !== '') {
            $rating = filter_var(Request::input('rating'), FILTER_VALIDATE_FLOAT);
            if ($rating === false || (float) $rating < 0 || (float) $rating > 5) {
                flash('error', 'Rating must be between 0 and 5.');
                redirect('performance');
            }
            $rating = (float) $rating;
        }
        $status = $all && in_array(Request::input('status'), ['self_review', 'manager_review', 'hr_review', 'completed'], true)
            ? (string) Request::input('status')
            : 'manager_review';

        Database::transaction(function () use ($employeeId, $cycleId, $all, $selfReview, $managerReview, $hrReview, $rating, $status, $user): void {
            $existing = Database::fetch('SELECT id, status FROM appraisals WHERE employee_id = ? AND appraisal_cycle_id = ? FOR UPDATE', [$employeeId, $cycleId]);
            if ($existing && !$all) {
                Database::query(
                    'UPDATE appraisals SET self_review = ?, status = IF(status = "self_review", "manager_review", status), submitted_at = NOW(), updated_at = NOW() WHERE id = ?',
                    [$selfReview ?: null, $existing['id']]
                );
            } elseif ($existing) {
                Database::query(
                    'UPDATE appraisals SET self_review = ?, manager_review = ?, hr_review = ?, rating = ?, status = ?, submitted_at = NOW(), reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW() WHERE id = ?',
                    [$selfReview ?: null, $managerReview ?: null, $hrReview ?: null, $rating, $status, $user['id'], $existing['id']]
                );
            } elseif ($all) {
                Database::query(
                    'INSERT INTO appraisals (appraisal_cycle_id, employee_id, self_review, manager_review, hr_review, rating, status, submitted_at, reviewed_by, reviewed_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), NOW(), NOW())',
                    [$cycleId, $employeeId, $selfReview ?: null, $managerReview ?: null, $hrReview ?: null, $rating, $status, $user['id']]
                );
            } else {
                Database::query(
                    'INSERT INTO appraisals (appraisal_cycle_id, employee_id, self_review, status, submitted_at, created_at, updated_at)
                     VALUES (?, ?, ?, "manager_review", NOW(), NOW(), NOW())',
                    [$cycleId, $employeeId, $selfReview ?: null]
                );
            }
        });
        ActivityLogger::log($employeeId, 'appraisal_updated', 'cycle_id', null, $cycleId);
        flash('success', 'Appraisal saved.');
        redirect('performance');
    }

    public function storeCompanyGoal(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        $title = trim((string) Request::input('title'));
        $description = trim((string) Request::input('description'));
        $metric = trim((string) Request::input('metric'));
        $target = trim((string) Request::input('target_value'));
        $due = trim((string) Request::input('due_date'));
        if ($title === '' || mb_strlen($title) > 190 || mb_strlen($description) > 10000 || mb_strlen($metric) > 190 || mb_strlen($target) > 120 || ($due !== '' && !Validator::date($due))) {
            flash('error', 'Enter a valid company goal and due date.');
            redirect('performance');
        }
        Database::query(
            'INSERT INTO company_goals (title, description, metric, target_value, due_date, status, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, "active", ?, NOW(), NOW())',
            [$title, $description ?: null, $metric ?: null, $target ?: null, $due ?: null, Auth::user()['id']]
        );
        ActivityLogger::log(null, 'company_goal_created', 'title', null, $title);
        flash('success', 'Company goal created.');
        redirect('performance');
    }

    public function storeDeliverable(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        $employeeId = (int) Request::input('employee_id');
        $companyGoalId = Request::input('company_goal_id') !== '' ? (int) Request::input('company_goal_id') : null;
        $title = trim((string) Request::input('title'));
        $due = trim((string) Request::input('due_date'));
        $notes = trim((string) Request::input('notes'));
        if (!Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]) || ($companyGoalId && !Database::fetch('SELECT id FROM company_goals WHERE id = ?', [$companyGoalId])) || $title === '' || mb_strlen($title) > 190 || ($due !== '' && !Validator::date($due)) || mb_strlen($notes) > 10000) {
            flash('error', 'Enter a valid employee, deliverable, company goal, and due date.');
            redirect('performance');
        }
        Database::query(
            'INSERT INTO deliverables (employee_id, company_goal_id, title, due_date, notes, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [$employeeId, $companyGoalId, $title, $due ?: null, $notes ?: null, Auth::user()['id']]
        );
        ActivityLogger::log($employeeId, 'deliverable_created', 'title', null, $title);
        flash('success', 'Deliverable assigned.');
        redirect('performance');
    }

    public function updateDeliverable(): void
    {
        $this->requirePermission('self_appraisal');
        Csrf::requireValid();
        $id = (int) Request::input('id');
        $progress = filter_var(Request::input('progress_percent'), FILTER_VALIDATE_INT);
        $status = (string) Request::input('status');
        $deliverable = Database::fetch('SELECT * FROM deliverables WHERE id = ?', [$id]);
        if (!$deliverable || (!Auth::can('manage_performance') && (int) $deliverable['employee_id'] !== (int) (Auth::user()['employee_id'] ?? 0))) {
            $this->abort(403, 'You cannot update this deliverable.');
        }
        if ($progress === false || $progress < 0 || $progress > 100 || !in_array($status, ['not_started', 'in_progress', 'blocked', 'completed'], true)) {
            flash('error', 'Choose a valid status and progress from 0 to 100.');
            redirect('performance');
        }
        if ($status === 'completed') {
            $progress = 100;
        }
        Database::query('UPDATE deliverables SET progress_percent = ?, status = ?, updated_at = NOW() WHERE id = ?', [$progress, $status, $id]);
        ActivityLogger::log((int) $deliverable['employee_id'], 'deliverable_updated', 'progress_percent', $deliverable['progress_percent'], $progress);
        flash('success', 'Deliverable updated.');
        redirect('performance');
    }

    public function storeOneToOne(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        $employeeId = (int) Request::input('employee_id');
        $managerId = (int) Request::input('manager_id');
        $scheduled = trim((string) Request::input('scheduled_at'));
        $notes = trim((string) Request::input('notes'));
        $private = trim((string) Request::input('preparation'));
        if (mb_strlen($private) > 10000) {
            flash('error', 'Private preparation must be at most 10,000 characters.');
            redirect('performance');
        }
        if ($employeeId === $managerId || !Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]) || !Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$managerId]) || !Validator::dateTime($scheduled) || mb_strlen($notes) > 10000) {
            flash('error', 'Choose different, valid employee and manager records and enter a meeting time.');
            redirect('performance');
        }
        Database::transaction(function () use ($employeeId, $managerId, $scheduled, $notes, $private): void {
            $meetingId = Database::insert(
                'INSERT INTO one_to_ones (employee_id, manager_id, scheduled_at, notes, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                [$employeeId, $managerId, Validator::sqlDateTime($scheduled), $notes ?: null, Auth::user()['id']]
            );
            if ($private !== '') {
                Database::query('INSERT INTO meeting_preparation (meeting_id, author_id, encrypted_note) VALUES (?, ?, ?)',
                    [$meetingId, Auth::user()['id'], Encryption::encrypt($private)]);
            }
            ActivityLogger::log($employeeId, 'one_to_one_scheduled', 'manager_id', null, $managerId);
        });
        flash('success', 'One-to-one scheduled.');
        redirect('performance');
    }

    public function completeOneToOne(): void
    {
        $this->requirePermission('self_appraisal');
        Csrf::requireValid();
        $id = (int) Request::input('id');
        $actions = trim((string) Request::input('action_items'));
        $meeting = Database::fetch('SELECT m.*, e.manager_id AS current_manager FROM one_to_ones m JOIN employees e ON e.id = m.employee_id WHERE m.id = ?', [$id]);
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        if (!$meeting || (!Auth::can('manage_performance') && $employeeId !== (int) $meeting['employee_id']
            && ($employeeId !== (int) $meeting['manager_id'] || $employeeId !== (int) $meeting['current_manager'])) || mb_strlen($actions) > 10000) {
            $this->abort(403, 'You cannot complete this one-to-one.');
        }
        $updated = Database::query('UPDATE one_to_ones SET status = "completed", action_items = ?, completed_at = NOW(), updated_at = NOW() WHERE id = ? AND status = "scheduled"', [$actions ?: null, $id])->rowCount();
        if ($updated !== 1) {
            flash('error', 'This one-to-one is no longer scheduled.');
            redirect('performance');
        }
        ActivityLogger::log((int) $meeting['employee_id'], 'one_to_one_completed', 'meeting_id', null, $id);
        flash('success', 'One-to-one completed.');
        redirect('performance');
    }
}
