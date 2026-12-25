<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Services\ActivityLogger;

final class EngagementController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('self_appraisal');
        $manage = Auth::can('manage_performance');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $surveys = Database::fetchAll(
            'SELECT s.*, COUNT(sr.id) AS response_count,
                    ROUND(AVG(sr.score),1) AS average_score,
                    ROUND(100 * (SUM(CASE WHEN sr.score >= 9 THEN 1 ELSE 0 END) - SUM(CASE WHEN sr.score <= 6 THEN 1 ELSE 0 END)) / NULLIF(COUNT(sr.score),0),1) AS enps_score
             FROM surveys s LEFT JOIN survey_responses sr ON sr.survey_id = s.id'
            . ($manage ? '' : ' WHERE s.status = "open" AND (s.opens_at IS NULL OR s.opens_at <= NOW()) AND (s.closes_at IS NULL OR s.closes_at >= NOW())')
            . ' GROUP BY s.id ORDER BY FIELD(s.status,"open","draft","closed"), s.created_at DESC'
        );
        $responded = $employeeId ? array_fill_keys(array_column(Database::fetchAll('SELECT survey_id FROM survey_responses WHERE employee_id = ? UNION SELECT survey_id FROM survey_participations WHERE employee_id = ?', [$employeeId, $employeeId]), 'survey_id'), true) : [];
        $posts = Database::fetchAll(
            'SELECT ep.*, e.legal_name FROM engagement_posts ep INNER JOIN employees e ON e.id = ep.employee_id
             WHERE ep.status <> "archived" ORDER BY ep.created_at DESC LIMIT 100'
        );
        $this->render('engagement/index', compact('manage', 'surveys', 'responded', 'posts') + ['title' => 'Engagement']);
    }

    public function createSurvey(): void
    {
        $this->requirePermission('manage_performance');
        $title = trim((string) Request::input('title'));
        $type = (string) Request::input('survey_type');
        $question = trim((string) Request::input('question'));
        $options = trim((string) Request::input('options_text'));
        $opens = $this->dateTimeOrNull('opens_at');
        $closes = $this->dateTimeOrNull('closes_at');
        $status = (string) Request::input('status');
        if ($title === '' || mb_strlen($title) > 190 || $question === '' || mb_strlen($question) > 5000
            || !in_array($type, ['enps', 'poll', 'survey'], true) || !in_array($status, ['draft', 'open'], true)
            || ($type === 'poll' && count(array_filter(array_map('trim', explode(',', $options)))) < 2)
            || ($opens && $closes && $closes <= $opens)) {
            $this->fail('Review the title, question, options, dates, and status. Polls need at least two comma-separated options.');
        }
        Database::query(
            'INSERT INTO surveys (title, survey_type, question, options_text, anonymous, opens_at, closes_at, status, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [$title, $type, $question, $options ?: null, Request::input('anonymous') ? 1 : 0, $opens, $closes, $status, Auth::user()['id']]
        );
        ActivityLogger::log(null, 'survey_created', 'title', null, $title);
        $this->success('Survey created.');
    }

    public function respond(): void
    {
        $this->requirePermission('self_appraisal');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $surveyId = (int) Request::input('survey_id');
        $survey = Database::fetch(
            'SELECT * FROM surveys WHERE id = ? AND status = "open" AND (opens_at IS NULL OR opens_at <= NOW()) AND (closes_at IS NULL OR closes_at >= NOW())',
            [$surveyId]
        );
        if (!$employeeId || !$survey) {
            $this->fail('This survey is not available.');
        }
        $score = null;
        $option = null;
        $comment = trim((string) Request::input('comment'));
        if (mb_strlen($comment) > 5000) {
            $this->fail('Survey comment must be 5,000 characters or fewer.');
        }
        if ($survey['survey_type'] === 'enps') {
            $score = filter_var(Request::input('score'), FILTER_VALIDATE_INT);
            if ($score === false || $score < 0 || $score > 10) {
                $this->fail('Choose an eNPS score from 0 to 10.');
            }
        } elseif ($survey['survey_type'] === 'poll') {
            $option = trim((string) Request::input('option_value'));
            $options = array_map('trim', explode(',', (string) $survey['options_text']));
            if (!in_array($option, $options, true)) {
                $this->fail('Choose a valid poll option.');
            }
        } elseif ($comment === '') {
            $this->fail('Enter your response.');
        }
        $anonymous = (int) $survey['anonymous'] === 1;
        try {
            Database::transaction(function () use ($anonymous, $surveyId, $employeeId, $score, $option, $comment): void {
                if ($anonymous) {
                    Database::query('INSERT INTO survey_participations (survey_id, employee_id) VALUES (?, ?)', [$surveyId, $employeeId]);
                }
                Database::query(
                    'INSERT INTO survey_responses (survey_id, employee_id, score, option_value, comment, created_at) VALUES (?, ?, ?, ?, ?, CASE WHEN ? = 1 THEN NULL ELSE NOW() END)',
                    [$surveyId, $anonymous ? null : $employeeId, $score, $option, $comment ?: null, $anonymous ? 1 : 0]
                );
            });
        } catch (\PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $this->fail('You have already responded to this survey.');
            }
            throw $exception;
        }
        if (!$anonymous) {
            ActivityLogger::log($employeeId, 'survey_responded', 'survey_id', null, $surveyId);
        }
        $this->success('Response submitted.');
    }

    public function createPost(): void
    {
        $this->requirePermission('self_appraisal');
        $employeeId = (int) (Auth::user()['employee_id'] ?? 0);
        $type = (string) Request::input('post_type');
        $title = trim((string) Request::input('title'));
        $body = trim((string) Request::input('body'));
        if (!$employeeId || !in_array($type, ['recognition', 'idea'], true) || $title === '' || mb_strlen($title) > 190 || $body === '' || mb_strlen($body) > 5000) {
            $this->fail('Enter a valid recognition or idea with a title and message.');
        }
        Database::query(
            'INSERT INTO engagement_posts (employee_id, post_type, title, body, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
            [$employeeId, $type, $title, $body, $type === 'idea' ? 'under_review' : 'published']
        );
        ActivityLogger::log($employeeId, 'engagement_' . $type . '_created', 'title', null, $title);
        $this->success($type === 'idea' ? 'Idea submitted.' : 'Recognition shared.');
    }

    public function updatePost(): void
    {
        $this->requirePermission('manage_performance');
        $id = (int) Request::input('id');
        $status = (string) Request::input('status');
        if (!in_array($status, ['published', 'under_review', 'implemented', 'archived'], true) || !Database::fetch('SELECT id FROM engagement_posts WHERE id = ?', [$id])) {
            $this->fail('Choose a valid engagement item and status.');
        }
        Database::query('UPDATE engagement_posts SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
        $this->success('Engagement item updated.');
    }

    private function dateTimeOrNull(string $field): ?string
    {
        $value = trim((string) Request::input($field));
        if ($value === '') {
            return null;
        }
        if (!Validator::dateTime($value)) {
            $this->fail('Enter valid survey dates and times.');
        }
        return Validator::sqlDateTime($value);
    }

    private function fail(string $message): never
    {
        flash('error', $message);
        redirect('engagement');
    }

    private function success(string $message): never
    {
        flash('success', $message);
        redirect('engagement');
    }
}
