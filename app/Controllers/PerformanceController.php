<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Services\ActivityLogger;
use App\Services\PerformanceService;

final class PerformanceController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('self_appraisal');
        $user = Auth::user();
        $all = Auth::can('manage_performance');
        $employeeId = $all ? (Request::input('employee_id') ?: null) : $user['employee_id'];
        $where = '1=1';
        $params = [];
        if ($employeeId) {
            $where .= ' AND pg.employee_id = ?';
            $params[] = $employeeId;
        }
        $goals = Database::fetchAll(
            "SELECT pg.*, e.legal_name FROM performance_goals pg INNER JOIN employees e ON e.id = pg.employee_id WHERE {$where} ORDER BY pg.due_date ASC, pg.created_at DESC",
            $params
        );
        $cycles = Database::fetchAll('SELECT * FROM appraisal_cycles ORDER BY start_date DESC');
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
        $employees = Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name');
        $this->render('performance/index', compact('goals', 'cycles', 'appraisals', 'employees', 'all') + ['title' => 'Performance']);
    }

    public function storeGoal(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = (int) Request::input('employee_id');
        Database::query(
            'INSERT INTO performance_goals (employee_id, title, description, metric, target_value, due_date, status, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, "active", ?, NOW(), NOW())',
            [$employeeId, Request::input('title'), Request::input('description'), Request::input('metric'), Request::input('target_value'), Request::input('due_date'), $user['id']]
        );
        ActivityLogger::log($employeeId, 'performance_goal_created', 'title', null, Request::input('title'));
        flash('success', 'Goal created.');
        redirect('performance');
    }

    public function storeCycle(): void
    {
        $this->requirePermission('manage_performance');
        Csrf::requireValid();
        PerformanceService::createCycle(Request::post());
        flash('success', 'Appraisal cycle created.');
        redirect('performance');
    }

    public function storeAppraisal(): void
    {
        $this->requirePermission('self_appraisal');
        Csrf::requireValid();
        $user = Auth::user();
        $employeeId = Auth::can('manage_performance') && Request::input('employee_id') ? (int) Request::input('employee_id') : (int) $user['employee_id'];
        $cycleId = (int) Request::input('appraisal_cycle_id');
        $existing = Database::fetch('SELECT id FROM appraisals WHERE employee_id = ? AND appraisal_cycle_id = ?', [$employeeId, $cycleId]);
        if ($existing) {
            Database::query(
                'UPDATE appraisals SET self_review = ?, manager_review = ?, hr_review = ?, rating = ?, status = ?, submitted_at = NOW(), reviewed_by = ?, reviewed_at = NOW(), updated_at = NOW() WHERE id = ?',
                [Request::input('self_review'), Request::input('manager_review'), Request::input('hr_review'), Request::input('rating') ?: null, Request::input('status', 'manager_review'), $user['id'], $existing['id']]
            );
        } else {
            Database::query(
                'INSERT INTO appraisals (appraisal_cycle_id, employee_id, self_review, manager_review, hr_review, rating, status, submitted_at, reviewed_by, reviewed_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), NOW(), NOW())',
                [$cycleId, $employeeId, Request::input('self_review'), Request::input('manager_review'), Request::input('hr_review'), Request::input('rating') ?: null, Request::input('status', 'manager_review'), $user['id']]
            );
        }
        ActivityLogger::log($employeeId, 'appraisal_updated', 'cycle_id', null, $cycleId);
        flash('success', 'Appraisal saved.');
        redirect('performance');
    }
}
