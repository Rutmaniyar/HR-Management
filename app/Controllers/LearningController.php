<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;

final class LearningController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('view_own_profile');
        $manage = Auth::can('manage_employees');
        $admin = Auth::hasRole('company_admin');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $courses = Database::fetchAll('SELECT * FROM learning_courses WHERE status = "active" ORDER BY title');
        $playlists = Database::fetchAll(
            'SELECT lp.*, d.name AS department_name, des.name AS designation_name, COUNT(lpc.learning_course_id) AS course_count
             FROM learning_playlists lp LEFT JOIN departments d ON d.id = lp.department_id
             LEFT JOIN designations des ON des.id = lp.designation_id
             LEFT JOIN learning_playlist_courses lpc ON lpc.learning_playlist_id = lp.id
             GROUP BY lp.id ORDER BY lp.title'
        );
        $assignments = Database::fetchAll(
            'SELECT la.*, lc.title AS course_title, lc.required_score, e.legal_name, e.manager_id, lp.title AS playlist_title,
                    CASE WHEN la.status = "completed" THEN DATE_ADD(DATE(la.completed_at), INTERVAL renewal.months_valid MONTH) END AS renew_on,
                    (SELECT next_course.title FROM learning_playlist_courses here
                     JOIN learning_playlist_courses following ON following.learning_playlist_id = here.learning_playlist_id AND following.sort_order > here.sort_order
                     JOIN learning_courses next_course ON next_course.id = following.learning_course_id AND next_course.status = "active"
                     WHERE here.learning_playlist_id = la.learning_playlist_id AND here.learning_course_id = la.learning_course_id
                     ORDER BY following.sort_order LIMIT 1) AS next_lesson
             FROM learning_assignments la INNER JOIN learning_courses lc ON lc.id = la.learning_course_id
             INNER JOIN employees e ON e.id = la.employee_id LEFT JOIN learning_playlists lp ON lp.id = la.learning_playlist_id LEFT JOIN course_renewals renewal ON renewal.course_id = la.learning_course_id'
            . ($manage ? '' : ' WHERE la.employee_id = ? OR e.manager_id = ?')
            . ' ORDER BY FIELD(la.status,"in_progress","assigned","failed","completed"), la.progress_percent = 100 DESC, la.due_date IS NULL, la.due_date LIMIT 200',
            $manage ? [] : [$employeeId, $employeeId]
        );
        $employees = $manage ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name') : [];
        $departments = $manage ? Database::fetchAll('SELECT id, name FROM departments WHERE status = "active" ORDER BY name') : [];
        $designations = $manage ? Database::fetchAll('SELECT id, name FROM designations WHERE status = "active" ORDER BY name') : [];
        $this->render('learning/index', compact('manage', 'admin', 'employeeId', 'courses', 'playlists', 'assignments', 'employees', 'departments', 'designations') + ['title' => 'Learning']);
    }

    public function createCourse(): void
    {
        $this->requirePermission('manage_employees');
        $title = trim((string) Request::input('title'));
        $description = trim((string) Request::input('description'));
        $duration = Request::input('duration_minutes') !== '' ? filter_var(Request::input('duration_minutes'), FILTER_VALIDATE_INT) : null;
        $score = Request::input('required_score') !== '' ? filter_var(Request::input('required_score'), FILTER_VALIDATE_FLOAT) : null;
        if ($title === '' || mb_strlen($title) > 190 || mb_strlen($description) > 10000 || ($duration !== null && ($duration === false || $duration < 1 || $duration > 100000)) || ($score !== null && ($score === false || $score < 0 || $score > 100))) {
            $this->fail('Enter a valid course title, duration, and required score.');
        }
        $months = Request::input('months_valid', '');
        if ($months !== '' && !filter_var($months, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]])) {
            $this->fail('Enter a renewal period of 1 to 120 months or leave it blank.');
        }
        Database::transaction(function () use ($title, $description, $duration, $score, $months): void {
            $courseId = Database::insert('INSERT INTO learning_courses (title, description, duration_minutes, required_score, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', [$title, $description ?: null, $duration, $score, Auth::user()['id']]);
            if ($months !== '') {
                Database::query('INSERT INTO course_renewals (course_id, months_valid) VALUES (?, ?)', [$courseId, $months]);
            }
        });
        ActivityLogger::log(null, 'learning_course_created', 'title', null, $title);
        $this->success('Course created.');
    }

    public function createPlaylist(): void
    {
        $this->requirePermission('manage_employees');
        $title = trim((string) Request::input('title'));
        $description = trim((string) Request::input('description'));
        $departmentId = Validator::optionalId(Request::input('department_id'));
        $designationId = Validator::optionalId(Request::input('designation_id'));
        $courseIds = array_values(array_unique(array_map('intval', array_filter((array) Request::input('course_ids', []), 'is_scalar'))));
        if ($title === '' || mb_strlen($title) > 190 || mb_strlen($description) > 10000 || !$courseIds || count($courseIds) > 100 || $departmentId === false || $designationId === false || ($departmentId !== null && !Database::fetch('SELECT id FROM departments WHERE id = ? AND status = "active"', [$departmentId])) || ($designationId !== null && !Database::fetch('SELECT id FROM designations WHERE id = ? AND status = "active"', [$designationId]))) {
            $this->fail('Enter a playlist title, at least one course, and valid allocation filters.');
        }
        $validCourses = Database::fetchAll('SELECT id FROM learning_courses WHERE status = "active" AND id IN (' . implode(',', array_fill(0, count($courseIds), '?')) . ')', $courseIds);
        if (count($validCourses) !== count($courseIds)) {
            $this->fail('One or more selected courses are unavailable.');
        }
        Database::transaction(function () use ($title, $description, $departmentId, $designationId, $courseIds): void {
            $playlistId = Database::insert(
                'INSERT INTO learning_playlists (title, description, department_id, designation_id, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                [$title, $description ?: null, $departmentId, $designationId, Auth::user()['id']]
            );
            foreach ($courseIds as $index => $courseId) {
                Database::query('INSERT INTO learning_playlist_courses (learning_playlist_id, learning_course_id, sort_order) VALUES (?, ?, ?)', [$playlistId, $courseId, $index]);
            }
            $where = ['deleted_at IS NULL'];
            $params = [];
            if ($departmentId) {
                $where[] = 'department_id = ?';
                $params[] = $departmentId;
            }
            if ($designationId) {
                $where[] = 'designation_id = ?';
                $params[] = $designationId;
            }
            $employees = Database::fetchAll('SELECT id FROM employees WHERE ' . implode(' AND ', $where), $params);
            foreach ($employees as $employee) {
                foreach ($courseIds as $courseId) {
                    Database::query(
                        'INSERT IGNORE INTO learning_assignments (learning_course_id, employee_id, learning_playlist_id, assigned_at, status, assigned_by) VALUES (?, ?, ?, NOW(), "assigned", ?)',
                        [$courseId, $employee['id'], $playlistId, Auth::user()['id']]
                    );
                }
            }
        });
        ActivityLogger::log(null, 'learning_playlist_created', 'title', null, $title);
        $this->success('Playlist created and allocated.');
    }

    public function assignCourse(): void
    {
        $this->requirePermission('manage_employees');
        $courseId = (int) Request::input('learning_course_id');
        $employeeId = (int) Request::input('employee_id');
        $due = trim((string) Request::input('due_date'));
        if (!Database::fetch('SELECT id FROM learning_courses WHERE id = ? AND status = "active"', [$courseId]) || !Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId]) || ($due !== '' && !Validator::date($due))) {
            $this->fail('Select a valid employee, course, and due date.');
        }
        if (Database::fetch('SELECT id FROM learning_assignments WHERE learning_course_id = ? AND employee_id = ? AND status IN ("assigned","in_progress")', [$courseId, $employeeId])) {
            $this->fail('That employee already has an active assignment for this course.');
        }
        Database::query(
            'INSERT INTO learning_assignments (learning_course_id, employee_id, due_date, status, assigned_by, assigned_at) VALUES (?, ?, ?, "assigned", ?, NOW())',
            [$courseId, $employeeId, $due ?: null, Auth::user()['id']]
        );
        ActivityLogger::log($employeeId, 'learning_course_assigned', 'course_id', null, $courseId);
        $this->success('Course assigned.');
    }

    public function updateProgress(): void
    {
        $this->requirePermission('view_own_profile');
        $id = (int) Request::input('id');
        $progress = filter_var(Request::input('progress_percent'), FILTER_VALIDATE_INT);
        $scoreInput = Request::input('score');
        $score = $scoreInput !== null && $scoreInput !== '' ? filter_var($scoreInput, FILTER_VALIDATE_FLOAT) : null;
        $user = Auth::user();
        if ($progress === false || $progress < 0 || $progress > 100 || ($score !== null && ($score === false || $score < 0 || $score > 100))) {
            $this->fail('Progress and assessment scores must be from 0 to 100.');
        }
        try {
            $verified = Database::transaction(function () use ($id, $progress, $score, $user): bool {
                $assignment = Database::fetch(
                    'SELECT la.*, lc.required_score, e.manager_id FROM learning_assignments la
                     INNER JOIN learning_courses lc ON lc.id = la.learning_course_id
                     INNER JOIN employees e ON e.id = la.employee_id WHERE la.id = ? FOR UPDATE',
                    [$id]
                );
                $employeeId = (int) ($user['employee_id'] ?? 0);
                $manage = Auth::can('manage_employees');
                $own = $employeeId > 0 && (int) ($assignment['employee_id'] ?? 0) === $employeeId;
                $canVerify = $manage && (!$own || Auth::hasRole('company_admin'));
                $manager = $employeeId > 0 && !$own && (int) ($assignment['manager_id'] ?? 0) === $employeeId;
                if (!$assignment || (!$canVerify && !$own && !$manager)) {
                    throw new \DomainException('forbidden');
                }
                if (!$canVerify && $manager && ($progress !== 100 || (int) $assignment['progress_percent'] !== 100 || $assignment['status'] !== 'in_progress')) {
                    throw new \DomainException('not_ready');
                }
                if (!$canVerify && $own && ($score !== null || !in_array($assignment['status'], ['assigned', 'in_progress'], true))) {
                    throw new \DomainException('self_report_only');
                }
                $verified = $canVerify ? $progress === 100 : $manager;
                if ($verified && $assignment['required_score'] !== null && $score === null) {
                    throw new \DomainException('score_required');
                }
                // ponytail: 100% in_progress means awaiting verification; add a distinct status if review gains more stages.
                $status = $verified
                    ? ($score !== null && $assignment['required_score'] !== null && $score < (float) $assignment['required_score'] ? 'failed' : 'completed')
                    : ($progress > 0 ? 'in_progress' : 'assigned');
                Database::query(
                    'UPDATE learning_assignments SET progress_percent = ?, score = ?, status = ?, completed_at = IF(? IN ("completed","failed"), NOW(), NULL), updated_at = NOW() WHERE id = ?',
                    [$progress, $canVerify ? $score : null, $status, $status, $id]
                );
                ActivityLogger::log(
                    (int) $assignment['employee_id'],
                    $verified ? 'learning_result_verified' : 'learning_progress_updated',
                    $verified ? 'learning_assignment_id' : 'progress_percent',
                    $verified ? $id : $assignment['progress_percent'],
                    $verified ? $status : $progress,
                    $verified ? 'Assessment score: ' . ($score === null ? 'Not assessed' : $score) : 'Assignment #' . $id
                );
                return $verified;
            });
        } catch (\DomainException $exception) {
            if ($exception->getMessage() === 'forbidden') {
                $this->abort(403, 'You cannot update this learning assignment.');
            }
            $this->fail(match ($exception->getMessage()) {
                'not_ready' => 'The employee must submit 100% progress before their manager can verify the result.',
                'score_required' => 'Enter an assessment score to verify this course.',
                default => 'Employees can submit progress, but only their manager or HR can verify a result. Contact HR to reopen a decided assignment.',
            });
        }
        $this->success($verified ? 'Learning result verified.' : ($progress === 100 ? 'Progress submitted for manager or HR verification.' : 'Learning progress updated.'));
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('learning');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('learning');
    }
}
