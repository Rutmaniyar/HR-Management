<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Policies\DocumentPolicy;
use App\Policies\EmployeePolicy;
use App\Services\ActivityLogger;
use App\Services\RtwService;
use App\Services\ReviewQueue;
use App\Services\EmploymentAccess;
use App\Support\ReferenceData;
use App\Support\FeatureRegistry;
use Throwable;

final class EmployeeController extends Controller
{
    public function index(): void
    {
        $user = Auth::user();
        $global = Auth::can('manage_employees') || Auth::can('manage_payroll');
        $where = 'e.deleted_at IS NULL';
        $params = [];
        if (!$global) {
            $where .= ' AND (e.id = ? OR e.manager_id = ?)';
            $params[] = $user['employee_id'] ?: 0;
            $params[] = $user['employee_id'] ?: 0;
        }
        $query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $department = max(0, (int) ($_GET['department'] ?? 0));
        $statuses = ['active', 'onboarding', 'probation', 'suspended', 'resigned', 'terminated', 'inactive'];
        $status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
        if ($query !== '') {
            $where .= ' AND (LOCATE(?, e.legal_name) > 0 OR LOCATE(?, e.employee_number) > 0 OR LOCATE(?, e.work_email) > 0)';
            array_push($params, $query, $query, $query);
        }
        if ($department) {
            $where .= ' AND e.department_id = ?';
            $params[] = $department;
        }
        if ($status !== '') {
            $where .= ' AND e.employment_status = ?';
            $params[] = $status;
        }
        $total = (int) Database::fetch('SELECT COUNT(*) AS total FROM employees e WHERE ' . $where, $params)['total'];
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        $filters = array_filter(['q' => $query, 'department' => $department, 'status' => $status], static fn($v) => $v !== '' && $v !== 0);
        $_SESSION['employee_directory'] = http_build_query($filters + ['page' => $page]);
        $employees = Database::fetchAll(
            'SELECT e.*, d.name AS department_name, b.name AS branch_name, des.name AS designation_name, m.legal_name AS manager_name
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id
             LEFT JOIN branches b ON b.id = e.branch_id
             LEFT JOIN designations des ON des.id = e.designation_id
             LEFT JOIN employees m ON m.id = e.manager_id
             WHERE ' . $where . '
             ORDER BY e.legal_name, e.id LIMIT 25 OFFSET ' . (($page - 1) * 25),
            $params
        );
        $this->render('employees/index', $this->masterData() + compact('employees', 'total', 'pages', 'page', 'filters', 'statuses') + ['title' => 'Employees']);
    }

    public function store(): void
    {
        $this->requirePermission('manage_employees');
        Csrf::requireValid();
        $data = Request::post();
        foreach (['employee_number', 'legal_name', 'work_email', 'work_phone', 'department_id', 'branch_id', 'designation_id', 'employment_type', 'manager_id', 'joining_date', 'employment_status', 'birthday', 'rtw_evidence_route', 'share_code', 'code_issued_on'] as $field) {
            $value = $data[$field] ?? '';
            $data[$field] = is_scalar($value) ? trim((string) $value) : '';
        }
        $data['create_user'] = isset($data['create_user']) && is_scalar($data['create_user']) && (string) $data['create_user'] === '1' ? '1' : '';
        $data['password'] = is_string($data['password'] ?? null) ? $data['password'] : '';
        $errors = Validator::required($data, ['employee_number', 'legal_name', 'birthday', 'rtw_evidence_route']);
        foreach (['employee_number' => 60, 'legal_name' => 190, 'work_email' => 190, 'work_phone' => 60, 'employment_type' => 80] as $field => $limit) {
            if (mb_strlen($data[$field]) > $limit) {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . " must be {$limit} characters or fewer.";
            }
        }
        if ($data['work_email'] !== '' && !filter_var($data['work_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['work_email'] = 'Enter a valid work email address.';
        }
        if (!empty($data['create_user']) && $data['work_email'] === '') {
            $errors['work_email'] = 'Work email is required to create a login.';
        }
        if (!empty($data['create_user']) && !Validator::strongPassword((string) ($data['password'] ?? ''))) {
            $errors['password'] = 'Use a 15-character passphrase or 10+ characters with uppercase, lowercase, a number and a symbol. Stay within 72 bytes.';
        }
        $joiningDate = (string) ($data['joining_date'] ?? '');
        $parsedJoiningDate = $joiningDate !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $joiningDate) : null;
        if ($joiningDate !== '' && (!$parsedJoiningDate || $parsedJoiningDate->format('Y-m-d') !== $joiningDate)) {
            $errors['joining_date'] = 'Enter a valid joining date.';
        }
        if ($data['birthday'] !== '' && (!Validator::date($data['birthday']) || $data['birthday'] > date('Y-m-d'))) {
            $errors['birthday'] = 'Enter a valid date of birth in the past.';
        }
        if (!in_array($data['rtw_evidence_route'], ['online', 'manual'], true)) {
            $errors['rtw_evidence_route'] = 'Choose online share code or manual evidence.';
        }
        if ($data['rtw_evidence_route'] === 'online' && !FeatureRegistry::enabled('rtw_automated')) {
            $errors['rtw_evidence_route'] = 'Automated checks are paused. Choose manual evidence.';
        }
        if ($data['rtw_evidence_route'] === 'online') {
            if (!preg_match('/^W[A-Z0-9]{7,10}$/D', strtoupper(preg_replace('/\s+/', '', $data['share_code']) ?? ''))) {
                $errors['share_code'] = 'Enter an 8-11 character W-prefixed share code.';
            }
            if (!Validator::date($data['code_issued_on']) || $data['code_issued_on'] > date('Y-m-d') || $data['code_issued_on'] < date('Y-m-d', strtotime('-90 days'))) {
                $errors['code_issued_on'] = 'Enter the date this code was generated, within the last 90 days.';
            }
        }
        if (!in_array($data['employment_status'] ?? 'onboarding', ['active', 'onboarding', 'probation', 'suspended', 'resigned', 'terminated'], true)) {
            $errors['employment_status'] = 'Select a valid employment status.';
        }
        if ($data['employment_status'] !== 'onboarding') {
            $errors['employment_status'] = 'New employees must begin in onboarding until HR records a completed Right to Work check.';
        }
        if ($errors) {
            unset($data['_csrf'], $data['password'], $data['share_code']);
            $_SESSION['_old'] = $data;
            $_SESSION['_errors'] = $errors;
            redirect('employees#employeeCreate');
        }

        try {
            $employeeId = Database::transaction(function () use ($data): int {
                $userId = null;
                if (!empty($data['create_user'])) {
                    $userId = Database::insert(
                        'INSERT INTO users (name, email, password_hash, status, email_verified_at, created_at, updated_at) VALUES (?, ?, ?, "active", NOW(), NOW(), NOW())',
                        [$data['legal_name'], strtolower($data['work_email']), password_hash((string) $data['password'], PASSWORD_DEFAULT)]
                    );
                    $role = Database::fetch('SELECT id FROM roles WHERE slug = "employee" LIMIT 1');
                    if (!$role) {
                        throw new \RuntimeException('Employee role is missing. Run the database seeds.');
                    }
                    Database::query('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $role['id']]);
                }

                $user = Auth::user();
                $employeeId = Database::insert(
                    'INSERT INTO employees
                     (user_id, employee_number, legal_name, work_email, work_phone, department_id, branch_id, designation_id, employment_type, manager_id, joining_date, employment_status, created_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                    [
                        $userId,
                        $data['employee_number'],
                        $data['legal_name'],
                        $data['work_email'] ?: null,
                        $data['work_phone'] ?: null,
                        $data['department_id'] ?: null,
                        $data['branch_id'] ?: null,
                        $data['designation_id'] ?: null,
                        $data['employment_type'] ?: null,
                        $data['manager_id'] ?: null,
                        $data['joining_date'] ?: null,
                        $data['employment_status'] ?: 'onboarding',
                        $user['id'],
                    ]
                );

                Database::query('INSERT INTO employee_personal_details (employee_id, birthday, created_at, updated_at) VALUES (?, ?, NOW(), NOW())', [$employeeId, $data['birthday']]);
                foreach (['employee_contact_details', 'employee_payroll_details', 'employee_immigration_details'] as $table) {
                    Database::query("INSERT INTO {$table} (employee_id, created_at, updated_at) VALUES (?, NOW(), NOW())", [$employeeId]);
                }

                if ($data['rtw_evidence_route'] === 'online') {
                    RtwService::submitCode($employeeId, 'rtw', $data['share_code'], $data['code_issued_on'], (int) $user['id']);
                } else {
                    Database::query(
                        'INSERT INTO rtw_checks (employee_id, check_type, status, provider_name, error_summary, submitted_by, created_at, updated_at)
                         VALUES (?, "manual", "needs_attention", "Manual document check", "Manual evidence required before activation.", ?, NOW(), NOW())',
                        [$employeeId, (int) $user['id']]
                    );
                }

                ActivityLogger::log($employeeId, 'employee_created', 'employee_number', null, $data['employee_number']);

                return $employeeId;
            });
        } catch (Throwable $exception) {
            app_log('Employee creation failed: ' . $exception->getMessage());
            unset($data['_csrf'], $data['password'], $data['share_code']);
            $_SESSION['_old'] = $data;
            $_SESSION['_errors'] = ['form' => 'Employee could not be created. The employee ID or work email may already be in use.'];
            redirect('employees#employeeCreate');
        }

        flash('success', $data['rtw_evidence_route'] === 'online' ? 'Employee created in onboarding. The Right to Work code is queued.' : 'Employee created in onboarding. Record manual Right to Work evidence before activation.');
        redirect('employees/' . $employeeId);
    }

    public function show(string $id): void
    {
        $employeeId = (int) $id;
        $employee = $this->employee($employeeId);
        if (!EmployeePolicy::canAccess($employee)) {
            $this->abort(403, 'You can only open your own record or records for employees you manage.');
        }
        $canViewSensitivePersonal = EmployeePolicy::canViewSensitivePersonal($employeeId);
        $canViewPayrollDetails = EmployeePolicy::canViewPayrollDetails($employeeId);
        $canViewActivityLog = EmployeePolicy::canViewActivityLog();
        $details = $this->details($employeeId, $canViewSensitivePersonal, $canViewPayrollDetails);
        $documents = $this->documents($employeeId);
        $activity = $this->activity($employeeId, $canViewActivityLog);
        $roles = Database::fetchAll('SELECT * FROM roles ORDER BY name');
        $userRoles = $employee['user_id'] ? array_column(Database::fetchAll('SELECT role_id FROM user_roles WHERE user_id = ?', [$employee['user_id']]), 'role_id') : [];

        $data = $this->masterData();
        if (!Auth::can('manage_employees')) {
            $data['managers'] = $employee['manager_id'] ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE id = ?', [$employee['manager_id']]) : [];
        }

        $this->render('employees/show', $data + compact('employee', 'details', 'documents', 'activity', 'roles', 'userRoles') + [
            'ownProfile' => false,
            'canEditEmployee' => Auth::can('manage_employees'),
            'canEditPayroll' => Auth::can('manage_payroll'),
            'canViewSensitivePersonal' => $canViewSensitivePersonal,
            'canViewPayrollDetails' => $canViewPayrollDetails,
            'canViewActivityLog' => $canViewActivityLog,
            'canUploadForProfile' => Auth::can('manage_documents') || Auth::can('manage_employees'),
            'visibilityOptions' => DocumentPolicy::allowedUploadVisibilities(),
            'title' => $employee['legal_name'],
        ]);
    }

    public function selfService(): void
    {
        $this->requireLogin();
        $user = Auth::user();
        if (!$user['employee_id']) {
            flash('error', 'No employee profile is linked to this account.');
            redirect('dashboard');
        }
        $employee = $this->employee((int) $user['employee_id']);
        $details = $this->details((int) $user['employee_id'], true, true);
        $documents = $this->documents((int) $user['employee_id']);
        $activity = $this->activity((int) $user['employee_id'], false);
        $roles = [];
        $userRoles = [];
        $rtwLatest = Database::fetch(
            'SELECT id, check_type, status, created_at, checked_at, permission_expires_on, pdf_path, evidence_document_id
             FROM rtw_checks WHERE employee_id = ? AND check_type IN ("rtw", "manual") ORDER BY id DESC LIMIT 1',
            [$employee['id']]
        );
        $rtwReminder = Database::fetch(
            'SELECT sent_at FROM rtw_reminders WHERE employee_id = ? AND email_status = "sent" ORDER BY id DESC LIMIT 1',
            [$employee['id']]
        );
        $payslips = FeatureRegistry::enabled('payroll') && Auth::can('view_payslips')
            ? Database::fetchAll(
                'SELECT ps.id, ps.status, ps.net_pay, pp.name AS period_name, pp.pay_date
                 FROM payslips ps
                 INNER JOIN payroll_runs pr ON pr.id = ps.payroll_run_id
                 INNER JOIN payroll_periods pp ON pp.id = pr.payroll_period_id
                 WHERE ps.employee_id = ? AND ps.status IN ("published", "paid")
                 ORDER BY pp.end_date DESC, ps.id DESC',
                [$employee['id']]
            ) : [];
        $data = $this->masterData();
        $data['managers'] = $employee['manager_id'] ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE id = ?', [$employee['manager_id']]) : [];
        $this->render('employees/show', $data + compact('employee', 'details', 'documents', 'activity', 'roles', 'userRoles', 'rtwLatest', 'rtwReminder', 'payslips') + [
            'ownProfile' => true,
            'canEditEmployee' => false,
            'canEditPayroll' => false,
            'canViewSensitivePersonal' => true,
            'canViewPayrollDetails' => true,
            'canViewActivityLog' => false,
            'canUploadForProfile' => Auth::can('upload_documents'),
            'visibilityOptions' => DocumentPolicy::allowedUploadVisibilities(),
            'title' => 'Self-Service',
        ]);
    }

    public function updateWork(string $id): void
    {
        $this->requirePermission('manage_employees');
        Csrf::requireValid();
        $employeeId = (int) $id;
        $old = $this->employee($employeeId);
        $data = Request::post();
        $newStatus = (string) ($data['employment_status'] ?? '');
        $reason = is_string($data['change_reason'] ?? null) ? trim($data['change_reason']) : '';
        $data['legal_name'] = is_string($data['legal_name'] ?? null) ? trim($data['legal_name']) : '';
        $data['work_email'] = is_string($data['work_email'] ?? null) ? trim($data['work_email']) : '';
        $identityChanged = $data['legal_name'] !== $old['legal_name'] || $data['work_email'] !== (string) $old['work_email'];
        $departing = $old['employment_status'] !== $newStatus && in_array($newStatus, EmploymentAccess::INACTIVE, true);
        if (!in_array($newStatus, ['active', 'probation', 'onboarding', ...EmploymentAccess::INACTIVE], true)
            || $data['legal_name'] === '' || mb_strlen($data['legal_name']) > 190 || mb_strlen($data['work_email']) > 190
            || ($data['work_email'] !== '' && !filter_var($data['work_email'], FILTER_VALIDATE_EMAIL))) {
            flash('error', 'Enter a valid legal name, work email and employment status.');
            redirect('employees/' . $employeeId . '#work');
        }
        if ((($identityChanged || $departing) && $reason === '') || mb_strlen($reason) > 255) {
            flash('error', 'Enter a reason of up to 255 characters for changes to name, work email or employment access.');
            redirect('employees/' . $employeeId . '#work');
        }
        if (in_array($newStatus, ['active', 'probation'], true)
            && !in_array($old['employment_status'], ['active', 'probation'], true)
            && !RtwService::hasActivationEvidence($employeeId)) {
            flash('error', 'Complete an accepted Right to Work check or record manual evidence before activating this employee.');
            redirect('employees/' . $employeeId . '#work');
        }
        $fields = ['legal_name', 'work_email', 'work_phone', 'department_id', 'branch_id', 'designation_id', 'employment_type', 'manager_id', 'joining_date', 'employment_status', 'onboarding_status'];
        $set = [];
        $params = [];
        $changes = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            $value = $value === '' ? null : $value;
            $set[] = "{$field} = ?";
            $params[] = $value;
            if ((string) ($old[$field] ?? '') !== (string) ($value ?? '')) {
                $changes[] = [$field, $old[$field] ?? null, $value];
            }
        }
        $params[] = $employeeId;
        try {
            Database::transaction(function () use ($set, $params, $changes, $employeeId, $old, $newStatus, $departing, $data, $reason): void {
                $current = Database::fetch('SELECT user_id, employment_status, legal_name, work_email FROM employees WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$employeeId]);
                if (!$current || array_diff_assoc($current, $old)) {
                    throw new \InvalidArgumentException('The employee record changed. Reload before trying again.');
                }
                if (($data['manager_id'] ?? '') !== '' && (int) $data['manager_id'] !== (int) $old['manager_id']) {
                    EmploymentAccess::checkManager($employeeId, (int) $data['manager_id']);
                }
                Database::query('UPDATE employees SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = ?', $params);
                if ($departing) {
                    EmploymentAccess::offboard($employeeId, $old['user_id'] ? (int) $old['user_id'] : null, $newStatus);
                }
                foreach ($changes as [$field, $oldValue, $newValue]) {
                    ActivityLogger::log($employeeId, 'employee_updated', $field, $oldValue, $newValue,
                        in_array($field, ['legal_name', 'work_email', 'employment_status'], true) ? $reason ?: null : null);
                }
            });
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('employees/' . $employeeId . '#work');
        } catch (Throwable $exception) {
            app_log('Employee update failed: ' . $exception->getMessage());
            flash('error', 'Employment details could not be saved. Check that the work email is not already in use.');
            redirect('employees/' . $employeeId . '#work');
        }
        flash('success', 'Employment details saved.');
        redirect('employees/' . $employeeId . '#work');
    }

    public function updatePersonal(string $id): void
    {
        $this->requirePermission('manage_employees');
        Csrf::requireValid();
        $employeeId = (int) $id;
        try {
            $tab = isset($_POST['resume_only']) ? '#resume' : '#personal';
            Database::transaction(fn () => $this->savePersonalTables($employeeId, Request::post(), true));
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('employees/' . $employeeId . $tab);
        }
        flash('success', $tab === '#resume' ? 'Resume saved.' : 'Personal details saved.');
        redirect('employees/' . $employeeId . $tab);
    }

    public function updateOwnPersonal(): void
    {
        $this->requireLogin();
        Csrf::requireValid();
        $user = Auth::user();
        if (!$user['employee_id']) {
            redirect('dashboard');
        }

        $allowed = array_intersect_key(Request::post(), array_flip([
            'show_birthday', 'personal_email', 'personal_phone', 'emergency_contact_name',
            'emergency_contact_phone', 'emergency_contact_relationship', 'address_line1',
            'address_line2', 'city', 'state_county', 'postcode', 'country', 'home_work_distance',
        ]));
        Database::transaction(fn () => $this->savePersonalTables((int) $user['employee_id'], $allowed, false));
        flash('success', 'Personal details saved.');
        redirect('self-service#personal');
    }

    public function updatePayroll(string $id): void
    {
        $this->requirePermission('manage_payroll');
        Csrf::requireValid();
        $employeeId = (int) $id;
        $data = Request::post();
        Database::transaction(function () use ($employeeId, $data): void {
            $this->upsert('employee_payroll_details', $employeeId, [
                'contract_status' => $data['contract_status'] ?? null,
                'wage' => $data['wage'] ?: null,
                'employee_type' => $data['employee_type'] ?? null,
                'contract_type' => $data['contract_type'] ?? null,
                'pay_category' => $data['pay_category'] ?? null,
                'working_hours' => $data['working_hours'] ?: null,
                'work_schedule' => $data['work_schedule'] ?? null,
                'pay_frequency' => $data['pay_frequency'] ?? 'monthly',
                'salary_structure' => $data['salary_structure'] ?? null,
                'tax_code' => $data['tax_code'] ?? null,
                'social_security_number' => $data['social_security_number'] ?? null,
                'bank_payment_details' => $data['bank_payment_details'] ?? null,
                'pension_benefits_information' => $data['pension_benefits_information'] ?? null,
            ]);
            if (!empty($data['wage'])) {
                Database::query('UPDATE employee_salary_structures SET status = "inactive", updated_at = NOW() WHERE employee_id = ? AND status = "active"', [$employeeId]);
                Database::query(
                    'INSERT INTO employee_salary_structures (employee_id, base_salary, effective_from, status, created_at, updated_at) VALUES (?, ?, ?, "active", NOW(), NOW())',
                    [$employeeId, $data['wage'], date('Y-m-d')]
                );
            }
            ActivityLogger::log($employeeId, 'payroll_updated', 'wage', null, $data['wage'] ?? null);
        });
        flash('success', 'Payroll details saved.');
        redirect('employees/' . $employeeId . '#payroll');
    }

    public function updateSettings(string $id): void
    {
        $this->requirePermission('manage_users');
        Csrf::requireValid();
        $employeeId = (int) $id;
        $employee = $this->employee($employeeId);
        $data = Request::post();
        $userId = $employee['user_id'];

        try {
            Database::transaction(function () use (&$userId, $employeeId, $employee, $data): void {
                $employment = Database::fetch('SELECT user_id,employment_status FROM employees WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$employeeId]);
                if (!$employment || (int) $employment['user_id'] !== (int) $userId) {
                    throw new \InvalidArgumentException('The employee account changed. Reload before trying again.');
                }
                if (in_array($employment['employment_status'], EmploymentAccess::INACTIVE, true)) {
                    throw new \InvalidArgumentException('Restore employment before assigning access.');
                }
                if (!filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    throw new \InvalidArgumentException('Enter a valid login email.');
                }
                if ($userId && (int) $userId === (int) Auth::user()['id']) {
                    throw new \InvalidArgumentException('Use your account profile to change your own sign-in details.');
                }
                if (!$userId && !empty($data['email']) && !empty($data['password'])) {
                    if (!Validator::strongPassword((string) $data['password'])) {
                        throw new \InvalidArgumentException('Password must be strong.');
                    }
                    $userId = Database::insert(
                        'INSERT INTO users (name, email, password_hash, status, email_verified_at, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW(), NOW())',
                        [$employee['legal_name'], strtolower($data['email']), password_hash((string) $data['password'], PASSWORD_DEFAULT), $data['status'] ?? 'active']
                    );
                    Database::query('UPDATE employees SET user_id = ?, updated_at = NOW() WHERE id = ?', [$userId, $employeeId]);
                } elseif ($userId) {
                    $account = Database::fetch('SELECT email FROM users WHERE id = ? FOR UPDATE', [$userId]);
                    if (!$account || $account['email'] !== $employee['user_email']) {
                        throw new \InvalidArgumentException('The account changed. Reload before trying again.');
                    }
                    $email = strtolower($data['email']);
                    if ($email !== $account['email']) {
                        if (!Auth::hasRole('company_admin') || empty($data['confirm_recovery'])) {
                            throw new \InvalidArgumentException('A company administrator must confirm account recovery.');
                        }
                        ActivityLogger::log($employeeId, 'admin_email_recovery');
                        Database::query('UPDATE users SET email_verified_at = NULL WHERE id = ?', [$userId]);
                    }
                    $status = $data['status'] ?? 'active';
                    Database::query('UPDATE users SET email = ?, status = ?, auth_version = auth_version + 1, updated_at = NOW() WHERE id = ?', [$email, $status, $userId]);
                    if ($status !== 'active' || $email !== $account['email'] || !empty($data['password'])) {
                        Database::query('UPDATE api_tokens SET revoked_at = NOW() WHERE created_by = ? AND revoked_at IS NULL', [$userId]);
                    }
                    if (!empty($data['password'])) {
                        if (!Validator::strongPassword((string) $data['password'])) {
                            throw new \InvalidArgumentException('Password must be strong.');
                        }
                        Database::query('UPDATE users SET password_hash = ?, auth_version = auth_version + 1, updated_at = NOW() WHERE id = ?', [password_hash((string) $data['password'], PASSWORD_DEFAULT), $userId]);
                    }
                    if ($email !== $employee['user_email'] || $status !== 'active' || !empty($data['password'])) {
                        Database::query('UPDATE password_resets SET used_at = NOW() WHERE email IN (?, ?) AND used_at IS NULL', [$employee['user_email'], $email]);
                    }
                }

                if ($userId) {
                    Database::query('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
                    foreach (($data['roles'] ?? []) as $roleId) {
                        Database::query('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, (int) $roleId]);
                    }
                }

                if ($userId && ($data['status'] ?? 'active') !== 'active') {
                    ReviewQueue::handover($employeeId, (int) $userId);
                }
                ActivityLogger::log($employeeId, 'user_settings_updated', 'roles', null, implode(',', $data['roles'] ?? []));
            });
        } catch (\InvalidArgumentException $exception) {
            flash('error', $exception->getMessage());
            redirect('employees/' . $employeeId . '#settings');
        } catch (Throwable) {
            flash('error', 'User settings could not be saved. Check for duplicate email or invalid roles.');
            redirect('employees/' . $employeeId . '#settings');
        }
        flash('success', 'Login and role settings saved.');
        redirect('employees/' . $employeeId . '#settings');
    }

    private function employee(int $id): array
    {
        $employee = Database::fetch(
            'SELECT e.*, u.email AS user_email, u.status AS user_status, d.name AS department_name, b.name AS branch_name, des.name AS designation_name, m.legal_name AS manager_name
             FROM employees e
             LEFT JOIN users u ON u.id = e.user_id
             LEFT JOIN departments d ON d.id = e.department_id
             LEFT JOIN branches b ON b.id = e.branch_id
             LEFT JOIN designations des ON des.id = e.designation_id
             LEFT JOIN employees m ON m.id = e.manager_id
             WHERE e.id = ? AND e.deleted_at IS NULL',
            [$id]
        );
        if (!$employee) {
            $this->abort(404, 'That employee record could not be found.');
        }
        return $employee;
    }

    private function details(int $employeeId, bool $includeSensitivePersonal, bool $includePayroll): array
    {
        $details = [
            'personal' => [],
            'contact' => [],
            'address' => [],
            'resume' => $includeSensitivePersonal ? Database::fetch('SELECT * FROM employee_resumes WHERE employee_id = ?', [$employeeId]) : [],
            'education' => $includeSensitivePersonal ? Database::fetch('SELECT * FROM employee_education_details WHERE employee_id = ? ORDER BY id DESC LIMIT 1', [$employeeId]) : [],
            'immigration' => [],
            'payroll' => [],
        ];

        if ($includeSensitivePersonal) {
            $details['personal'] = Database::fetch('SELECT * FROM employee_personal_details WHERE employee_id = ?', [$employeeId]) ?? [];
            $details['contact'] = Database::fetch('SELECT * FROM employee_contact_details WHERE employee_id = ?', [$employeeId]) ?? [];
            $details['address'] = Database::fetch('SELECT * FROM employee_addresses WHERE employee_id = ? AND address_type = "home" LIMIT 1', [$employeeId]) ?? [];
            $details['immigration'] = Database::fetch('SELECT * FROM employee_immigration_details WHERE employee_id = ?', [$employeeId]) ?? [];
        } else {
            $personal = Database::fetch('SELECT birthday, show_birthday FROM employee_personal_details WHERE employee_id = ?', [$employeeId]) ?? [];
            $details['personal'] = !empty($personal['show_birthday']) ? $personal : ['show_birthday' => 0];
        }

        if ($includePayroll) {
            $details['payroll'] = Database::fetch('SELECT * FROM employee_payroll_details WHERE employee_id = ?', [$employeeId]) ?? [];
        }

        return $details;
    }

    private function documents(int $employeeId): array
    {
        [$visibilitySql, $visibilityParams] = DocumentPolicy::visibilityFilterSql('d', 'e');
        $params = array_merge([$employeeId], $visibilityParams);

        return Database::fetchAll(
            "SELECT d.*, dt.name AS document_type
             FROM employee_documents d
             INNER JOIN document_types dt ON dt.id = d.document_type_id
             INNER JOIN employees e ON e.id = d.employee_id
             WHERE d.employee_id = ? AND d.deleted_at IS NULL AND {$visibilitySql}
             ORDER BY d.uploaded_at DESC",
            $params
        );
    }

    private function activity(int $employeeId, bool $canViewActivityLog): array
    {
        if (!$canViewActivityLog) {
            return [];
        }

        $payrollFilter = Auth::can('manage_payroll') ? ''
            : (EmployeePolicy::isOwnEmployee($employeeId)
                ? ' AND al.action_type <> "payslip_generated"'
                : ' AND al.action_type NOT IN ("payroll_updated", "payslip_generated")');
        return Database::fetchAll(
            'SELECT al.*, u.name AS user_name FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.employee_id = ?'
                . $payrollFilter . ' ORDER BY al.created_at DESC LIMIT 100',
            [$employeeId]
        );
    }

    private function masterData(): array
    {
        return [
            'departments' => Database::fetchAll('SELECT * FROM departments WHERE status = "active" ORDER BY name'),
            'branches' => Database::fetchAll('SELECT * FROM branches WHERE status = "active" ORDER BY name'),
            'designations' => Database::fetchAll('SELECT * FROM designations WHERE status = "active" ORDER BY name'),
            'managers' => Auth::can('manage_employees') ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name') : [],
            'documentTypes' => Database::fetchAll('SELECT * FROM document_types WHERE status = "active" ORDER BY name'),
            'countries' => ReferenceData::countries(),
            'maritalStatuses' => ReferenceData::ukMaritalStatuses(),
        ];
    }

    private function savePersonalTables(int $employeeId, array $data, bool $fullAccess): void
    {
        if ($fullAccess && isset($data['resume_only'])) {
            $resume = [];
            foreach (['career_summary', 'work_history', 'skills'] as $key) {
                if (!is_string($data[$key] ?? null) || mb_strlen($data[$key]) > 4000) {
                    throw new \InvalidArgumentException('Keep each resume section within 4,000 characters.');
                }
                $resume[$key] = trim($data[$key]);
            }
            $this->upsert('employee_resumes', $employeeId, $resume);
            $this->saveEducation($employeeId, $data);
            ActivityLogger::log($employeeId, 'resume_updated');
            return;
        }
        $optionalDate = static function (mixed $value): ?string {
            if ($value !== null && !is_scalar($value)) {
                throw new \InvalidArgumentException('Enter valid personal dates in YYYY-MM-DD format.');
            }
            $date = trim((string) $value);
            if ($date !== '' && !Validator::date($date)) {
                throw new \InvalidArgumentException('Enter valid personal dates in YYYY-MM-DD format.');
            }
            return $date !== '' ? $date : null;
        };
        $countries = ReferenceData::countries();
        $maritalStatus = $fullAccess
            ? ReferenceData::optionValue($data['marital_status'] ?? null, ReferenceData::ukMaritalStatuses(), null)
            : null;
        $isMarried = $maritalStatus === 'Married or in a civil partnership';

        $this->upsert('employee_personal_details', $employeeId, [
            'birthday' => $fullAccess ? $optionalDate($data['birthday'] ?? null) : null,
            'show_birthday' => !empty($data['show_birthday']) ? 1 : 0,
            'place_of_birth' => $fullAccess ? ($data['place_of_birth'] ?? null) : null,
            'country_of_birth' => $fullAccess ? ReferenceData::optionValue($data['country_of_birth'] ?? null, $countries, null) : null,
            'gender' => $fullAccess ? ($data['gender'] ?? null) : null,
            'marital_status' => $maritalStatus,
            'spouse_legal_name' => $fullAccess && $isMarried ? ($data['spouse_legal_name'] ?? null) : null,
            'spouse_birthdate' => $fullAccess && $isMarried ? $optionalDate($data['spouse_birthdate'] ?? null) : null,
            'dependent_children' => $fullAccess && $isMarried ? ($data['dependent_children'] ?? null) : null,
        ], preserveMissing: !$fullAccess);

        $this->upsert('employee_contact_details', $employeeId, [
            'personal_email' => $data['personal_email'] ?? null,
            'personal_phone' => $data['personal_phone'] ?? null,
            'bank_account_reference' => $fullAccess ? ($data['bank_account_reference'] ?? null) : null,
            'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
            'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
            'emergency_contact_relationship' => $data['emergency_contact_relationship'] ?? null,
        ], preserveMissing: !$fullAccess);

        $this->upsert('employee_addresses', $employeeId, [
            'address_type' => 'home',
            'address_line1' => $data['address_line1'] ?? null,
            'address_line2' => $data['address_line2'] ?? null,
            'city' => $data['city'] ?? null,
            'state_county' => $data['state_county'] ?? null,
            'postcode' => $data['postcode'] ?? null,
            'country' => ReferenceData::optionValue($data['country'] ?? null, $countries, null),
            'home_work_distance' => $data['home_work_distance'] ?? null,
        ], 'employee_id = ? AND address_type = "home"', !$fullAccess);

        if ($fullAccess) {
            $this->upsert('employee_immigration_details', $employeeId, [
                'nationality' => ReferenceData::optionValue($data['nationality'] ?? null, $countries, null),
                'identification_number' => $data['identification_number'] ?? null,
                'social_security_number' => $data['social_security_number'] ?? null,
                'passport_number' => $data['passport_number'] ?? null,
                'passport_expiry_date' => $optionalDate($data['passport_expiry_date'] ?? null),
                'visa_number' => $data['visa_number'] ?? null,
                'work_permit_number' => $data['work_permit_number'] ?? null,
                'work_permit_expiry_date' => $optionalDate($data['work_permit_expiry_date'] ?? null),
            ]);
            if (array_key_exists('certificate_level', $data)) {
                $this->saveEducation($employeeId, $data);
            }
        }

        ActivityLogger::log($employeeId, 'personal_profile_updated', null, null, 'updated');
    }

    private function saveEducation(int $employeeId, array $data): void
    {
        $year = $data['graduation_year'] ?? '';
        if ($year !== '' && (!is_numeric($year) || (int) $year < 1901 || (int) $year > 2155 || (string) (int) $year !== (string) $year)) {
            throw new \InvalidArgumentException('Enter a four-digit graduation year between 1901 and 2155.');
        }
        $this->upsert('employee_education_details', $employeeId, [
            'certificate_level' => $data['certificate_level'] ?? null,
            'field_of_study' => $data['field_of_study'] ?? null,
            'institution' => $data['institution'] ?? null,
            'graduation_year' => $year ?: null,
        ]);
    }

    private function upsert(string $table, int $employeeId, array $data, string $where = 'employee_id = ?', bool $preserveMissing = false): void
    {
        if ($preserveMissing) {
            $data = array_filter($data, static fn ($value) => $value !== null, ARRAY_FILTER_USE_BOTH);
        }
        if ($data === []) {
            return;
        }
        $existing = Database::fetch("SELECT id FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT 1", [$employeeId]);
        if ($existing) {
            $fields = array_keys($data);
            $set = implode(', ', array_map(static fn ($field) => "{$field} = ?", $fields));
            Database::query("UPDATE {$table} SET {$set}, updated_at = NOW() WHERE id = ?", array_merge(array_values($data), [$existing['id']]));
            return;
        }

        $columns = array_merge(['employee_id'], array_keys($data), ['created_at', 'updated_at']);
        $placeholders = array_merge(['?'], array_fill(0, count($data), '?'), ['NOW()', 'NOW()']);
        Database::query(
            "INSERT INTO {$table} (" . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')',
            array_merge([$employeeId], array_values($data))
        );
    }
}
