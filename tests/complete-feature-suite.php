<?php

declare(strict_types=1);

$root = dirname(__DIR__);
ini_set('session.save_path', $root . '/storage/sessions');
require $root . '/app/bootstrap.php';

use App\Core\Database;
use App\Support\FeatureRegistry;

$fail = static function (string $message): never {
    fwrite(STDERR, $message . "\n");
    exit(1);
};

$requiredTables = [
    'feature_settings', 'custom_field_definitions', 'employee_custom_field_values', 'sickness_records',
    'workflow_templates', 'workflow_steps', 'employee_tasks', 'surveys', 'survey_responses', 'engagement_posts',
    'pay_rates', 'shift_templates', 'shifts', 'shift_swap_requests', 'work_projects', 'time_entries',
    'risk_assessments', 'safety_events', 'safety_roles', 'safety_certifications', 'safety_checks',
    'learning_courses', 'learning_playlists', 'learning_playlist_courses', 'learning_assignments',
    'vacancies', 'candidates', 'candidate_stage_history', 'company_documents', 'document_acknowledgements',
    'company_goals', 'deliverables', 'one_to_ones', 'expense_policies', 'expense_mileage', 'api_tokens',
];

$available = array_fill_keys(array_column(Database::fetchAll('SHOW TABLES'), array_key_first(Database::fetch('SHOW TABLES') ?? [])), true);
foreach ($requiredTables as $table) {
    if (!isset($available[$table])) {
        $fail('Missing feature table: ' . $table);
    }
}

$features = FeatureRegistry::definitions();
foreach (['workflows', 'surveys', 'scheduling', 'safety', 'learning', 'recruitment', 'integrations', 'api', 'activity_logs'] as $key) {
    if (empty($features[$key]['available'])) {
        $fail('Implemented feature is not available in feature control: ' . $key);
    }
}
foreach (['xero', 'ai_receipts'] as $key) {
    if (!isset($features[$key]) || $features[$key]['available'] || $features[$key]['default'] || empty($features[$key]['note'])) {
        $fail('External feature must remain disabled with setup guidance: ' . $key);
    }
}

$routes = file_get_contents($root . '/routes/web.php');
foreach (['people-operations', 'engagement', 'scheduling', 'safety', 'learning', 'recruitment', 'integrations', 'api/v1/employees'] as $route) {
    if (!str_contains($routes, "'/{$route}")) {
        $fail('Missing feature route: ' . $route);
    }
}

$pdo = Database::connection();
$pdo->beginTransaction();
try {
    $employees = Database::fetchAll('SELECT id FROM employees WHERE deleted_at IS NULL ORDER BY id LIMIT 2');
    $user = Database::fetch('SELECT id FROM users WHERE status = "active" ORDER BY id LIMIT 1');
    if (count($employees) < 2 || !$user) {
        $fail('Feature integration check needs two employees and one active user.');
    }
    [$employeeA, $employeeB] = [(int) $employees[0]['id'], (int) $employees[1]['id']];
    $userId = (int) $user['id'];
    $suffix = bin2hex(random_bytes(4));

    $fieldId = Database::insert('INSERT INTO custom_field_definitions (name, field_key, created_by) VALUES (?, ?, ?)', ['Test field', 'test_' . $suffix, $userId]);
    Database::query('INSERT INTO employee_custom_field_values (employee_id, custom_field_id, value_text, updated_by) VALUES (?, ?, ?, ?)', [$employeeA, $fieldId, 'Value', $userId]);
    $workflowId = Database::insert('INSERT INTO workflow_templates (name, category, created_by) VALUES (?, "onboarding", ?)', ['Test workflow ' . $suffix, $userId]);
    Database::query('INSERT INTO workflow_steps (workflow_template_id, title) VALUES (?, "Welcome")', [$workflowId]);
    Database::query('INSERT INTO employee_tasks (employee_id, workflow_template_id, title, created_by) VALUES (?, ?, "Welcome", ?)', [$employeeA, $workflowId, $userId]);

    $surveyId = Database::insert('INSERT INTO surveys (title, survey_type, question, status, created_by) VALUES (?, "enps", "Recommend us?", "open", ?)', ['Test survey ' . $suffix, $userId]);
    Database::query('INSERT INTO survey_responses (survey_id, employee_id, score) VALUES (?, ?, 9)', [$surveyId, $employeeA]);
    Database::query('INSERT INTO engagement_posts (employee_id, post_type, title, body) VALUES (?, "idea", "Test idea", "Test body")', [$employeeA]);

    $rateId = Database::insert('INSERT INTO pay_rates (name, hourly_amount) VALUES (?, 20)', ['Test rate ' . $suffix]);
    $projectId = Database::insert('INSERT INTO work_projects (name, code, budget_hours, created_by) VALUES (?, ?, 40, ?)', ['Test project ' . $suffix, 'TEST-' . strtoupper($suffix), $userId]);
    $templateId = Database::insert('INSERT INTO shift_templates (name, start_time, end_time, pay_rate_id) VALUES (?, "09:00", "17:00", ?)', ['Test shift ' . $suffix, $rateId]);
    $shiftId = Database::insert('INSERT INTO shifts (employee_id, shift_template_id, pay_rate_id, starts_at, ends_at, created_by) VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 8 HOUR), ?)', [$employeeA, $templateId, $rateId, $userId]);
    Database::query('INSERT INTO shift_swap_requests (shift_id, requested_by_employee_id, target_employee_id) VALUES (?, ?, ?)', [$shiftId, $employeeA, $employeeB]);
    Database::query('INSERT INTO time_entries (employee_id, work_project_id, work_date, started_at, ended_at, total_minutes) VALUES (?, ?, CURDATE(), NOW(), DATE_ADD(NOW(), INTERVAL 1 HOUR), 60)', [$employeeA, $projectId]);

    Database::query('INSERT INTO risk_assessments (title, area, hazard, risk_level, controls, owner_employee_id, created_by) VALUES ("Test risk", "Office", "Trip", "low", "Remove hazard", ?, ?)', [$employeeA, $userId]);
    Database::query('INSERT INTO safety_events (event_type, occurred_at, description, employee_id, reported_by) VALUES ("near_miss", NOW(), "Test event", ?, ?)', [$employeeA, $userId]);
    Database::query('INSERT INTO safety_roles (employee_id, role_name, effective_from) VALUES (?, "Tester", CURDATE())', [$employeeA]);
    Database::query('INSERT INTO safety_certifications (employee_id, title) VALUES (?, "Test certificate")', [$employeeA]);
    Database::query('INSERT INTO safety_checks (title, due_date, assigned_to_employee_id, created_by) VALUES ("Test check", CURDATE(), ?, ?)', [$employeeA, $userId]);

    $courseId = Database::insert('INSERT INTO learning_courses (title, created_by) VALUES (?, ?)', ['Test course ' . $suffix, $userId]);
    $playlistId = Database::insert('INSERT INTO learning_playlists (title, created_by) VALUES (?, ?)', ['Test playlist ' . $suffix, $userId]);
    Database::query('INSERT INTO learning_playlist_courses (learning_playlist_id, learning_course_id) VALUES (?, ?)', [$playlistId, $courseId]);
    Database::query('INSERT INTO learning_assignments (learning_course_id, employee_id, learning_playlist_id, assigned_by) VALUES (?, ?, ?, ?)', [$courseId, $employeeA, $playlistId, $userId]);

    $vacancyId = Database::insert('INSERT INTO vacancies (title, status, created_by) VALUES (?, "open", ?)', ['Test vacancy ' . $suffix, $userId]);
    $candidateId = Database::insert('INSERT INTO candidates (vacancy_id, name, email) VALUES (?, "Test Candidate", ?)', [$vacancyId, 'candidate-' . $suffix . '@example.test']);
    Database::query('INSERT INTO candidate_stage_history (candidate_id, old_status, new_status, changed_by) VALUES (?, "applied", "shortlisted", ?)', [$candidateId, $userId]);

    $documentId = Database::insert('INSERT INTO company_documents (title, original_file_name, file_path, file_size, mime_type, requires_acknowledgement, uploaded_by) VALUES (?, "test.pdf", "storage/uploads/test.pdf", 1, "application/pdf", 1, ?)', ['Test policy ' . $suffix, $userId]);
    Database::query('INSERT INTO document_acknowledgements (company_document_id, employee_id, signature_name) VALUES (?, ?, "Test Employee")', [$documentId, $employeeA]);

    $goalId = Database::insert('INSERT INTO company_goals (title, created_by) VALUES (?, ?)', ['Test goal ' . $suffix, $userId]);
    Database::query('INSERT INTO deliverables (employee_id, company_goal_id, title, created_by) VALUES (?, ?, "Test deliverable", ?)', [$employeeA, $goalId, $userId]);
    Database::query('INSERT INTO one_to_ones (employee_id, manager_id, scheduled_at, created_by) VALUES (?, ?, NOW(), ?)', [$employeeA, $employeeB, $userId]);
    Database::query('INSERT INTO expense_policies (name, mileage_rate, created_by) VALUES (?, 0.45, ?)', ['Test expense policy ' . $suffix, $userId]);
    Database::query('INSERT INTO api_tokens (name, token_prefix, token_hash, scopes, created_by) VALUES (?, "openhr_test", ?, "employees:read", ?)', ['Test token ' . $suffix, hash('sha256', 'openhr_' . str_repeat('a', 48) . $suffix), $userId]);

    foreach (['employee_tasks', 'survey_responses', 'shifts', 'time_entries', 'safety_events', 'learning_assignments', 'candidates', 'document_acknowledgements', 'deliverables', 'api_tokens'] as $table) {
        if ((int) (Database::fetch('SELECT COUNT(*) total FROM ' . $table)['total'] ?? 0) < 1) {
            $fail('Feature relation check failed for ' . $table);
        }
    }
    $pdo->rollBack();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fail('Feature integration check failed: ' . $exception->getMessage());
}

echo "Complete feature suite checks passed.\n";
