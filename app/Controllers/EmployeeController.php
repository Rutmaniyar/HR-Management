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
use App\Support\ReferenceData;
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
        $employees = Database::fetchAll(
            'SELECT e.*, d.name AS department_name, b.name AS branch_name, des.name AS designation_name, m.legal_name AS manager_name
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id
             LEFT JOIN branches b ON b.id = e.branch_id
             LEFT JOIN designations des ON des.id = e.designation_id
             LEFT JOIN employees m ON m.id = e.manager_id
             WHERE ' . $where . '
             ORDER BY e.legal_name',
            $params
        );
        $this->render('employees/index', $this->masterData() + compact('employees') + ['title' => 'Employees']);
    }

    public function store(): void
    {
        $this->requirePermission('manage_employees');
        Csrf::requireValid();
        $data = Request::post();
        $errors = Validator::required($data, ['employee_number', 'legal_name']);
        if ($errors) {
            flash('error', reset($errors));
            redirect('employees');
        }

        try {
            $employeeId = Database::transaction(function () use ($data): int {
                $userId = null;
                if (!empty($data['create_user'])) {
                    if (empty($data['work_email']) || !filter_var($data['work_email'], FILTER_VALIDATE_EMAIL)) {
                        throw new \RuntimeException('A valid work email is required to create a user.');
                    }
                    if (!Validator::strongPassword((string) ($data['password'] ?? ''))) {
                        throw new \RuntimeException('User password must be strong.');
                    }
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
                        trim($data['employee_number']),
                        trim($data['legal_name']),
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

                foreach (['employee_personal_details', 'employee_contact_details', 'employee_payroll_details', 'employee_immigration_details'] as $table) {
                    Database::query("INSERT INTO {$table} (employee_id, created_at, updated_at) VALUES (?, NOW(), NOW())", [$employeeId]);
                }

                ActivityLogger::log($employeeId, 'employee_created', 'employee_number', null, $data['employee_number']);

                return $employeeId;
            });
        } catch (Throwable) {
            flash('error', 'Employee could not be created. Check for duplicate employee number or email.');
            redirect('employees');
        }

        flash('success', 'Employee created.');
        redirect('employees/' . $employeeId);
    }

    public function show(string $id): void
    {
        $employeeId = (int) $id;
        $employee = $this->employee($employeeId);
        if (!EmployeePolicy::canAccess($employee)) {
            http_response_code(403);
            exit('Forbidden');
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
        $data = $this->masterData();
        $data['managers'] = $employee['manager_id'] ? Database::fetchAll('SELECT id, legal_name FROM employees WHERE id = ?', [$employee['manager_id']]) : [];
        $this->render('employees/show', $data + compact('employee', 'details', 'documents', 'activity', 'roles', 'userRoles') + [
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
        $fields = ['legal_name', 'work_email', 'work_phone', 'department_id', 'branch_id', 'designation_id', 'employment_type', 'manager_id', 'joining_date', 'employment_status', 'onboarding_status'];
        $set = [];
        $params = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            $value = $value === '' ? null : $value;
            $set[] = "{$field} = ?";
            $params[] = $value;
            if ((string) ($old[$field] ?? '') !== (string) ($value ?? '')) {
                ActivityLogger::log($employeeId, 'employee_updated', $field, $old[$field] ?? null, $value);
            }
        }
        $params[] = $employeeId;
        Database::query('UPDATE employees SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = ?', $params);
        flash('success', 'Work profile updated.');
        redirect('employees/' . $employeeId . '#work');
    }

    public function updatePersonal(string $id): void
    {
        $this->requirePermission('manage_employees');
        Csrf::requireValid();
        $employeeId = (int) $id;
        Database::transaction(fn () => $this->savePersonalTables($employeeId, Request::post(), true));
        flash('success', 'Personal profile updated.');
        redirect('employees/' . $employeeId . '#personal');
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
        flash('success', 'Personal details updated.');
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
                    'INSERT INTO employee_salary_structures (employee_id, base_salary, effective_from, status, created_at, updated_at) VALUES (?, ?, CURDATE(), "active", NOW(), NOW())',
                    [$employeeId, $data['wage']]
                );
            }
            ActivityLogger::log($employeeId, 'payroll_updated', 'wage', null, $data['wage'] ?? null);
        });
        flash('success', 'Payroll profile updated.');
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
                    Database::query('UPDATE users SET email = ?, status = ?, updated_at = NOW() WHERE id = ?', [strtolower($data['email'] ?? $employee['work_email']), $data['status'] ?? 'active', $userId]);
                    if (!empty($data['password'])) {
                        if (!Validator::strongPassword((string) $data['password'])) {
                            throw new \InvalidArgumentException('Password must be strong.');
                        }
                        Database::query('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?', [password_hash((string) $data['password'], PASSWORD_DEFAULT), $userId]);
                    }
                }

                if ($userId) {
                    Database::query('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
                    foreach (($data['roles'] ?? []) as $roleId) {
                        Database::query('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, (int) $roleId]);
                    }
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
        flash('success', 'User settings updated.');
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
            http_response_code(404);
            exit('Employee not found.');
        }
        return $employee;
    }

    private function details(int $employeeId, bool $includeSensitivePersonal, bool $includePayroll): array
    {
        $details = [
            'personal' => [],
            'contact' => [],
            'address' => [],
            'education' => Database::fetch('SELECT * FROM employee_education_details WHERE employee_id = ? ORDER BY id DESC LIMIT 1', [$employeeId]) ?? [],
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

        return Database::fetchAll(
            'SELECT al.*, u.name AS user_name FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.employee_id = ? ORDER BY al.created_at DESC LIMIT 100',
            [$employeeId]
        );
    }

    private function masterData(): array
    {
        return [
            'departments' => Database::fetchAll('SELECT * FROM departments WHERE status = "active" ORDER BY name'),
            'branches' => Database::fetchAll('SELECT * FROM branches WHERE status = "active" ORDER BY name'),
            'designations' => Database::fetchAll('SELECT * FROM designations WHERE status = "active" ORDER BY name'),
            'managers' => Database::fetchAll('SELECT id, legal_name FROM employees WHERE deleted_at IS NULL ORDER BY legal_name'),
            'documentTypes' => Database::fetchAll('SELECT * FROM document_types WHERE status = "active" ORDER BY name'),
            'countries' => ReferenceData::countries(),
            'maritalStatuses' => ReferenceData::ukMaritalStatuses(),
        ];
    }

    private function savePersonalTables(int $employeeId, array $data, bool $fullAccess): void
    {
        $countries = ReferenceData::countries();
        $maritalStatus = $fullAccess
            ? ReferenceData::optionValue($data['marital_status'] ?? null, ReferenceData::ukMaritalStatuses(), null)
            : null;
        $isMarried = $maritalStatus === 'Married or in a civil partnership';

        $this->upsert('employee_personal_details', $employeeId, [
            'birthday' => $fullAccess ? ($data['birthday'] ?? null) : null,
            'show_birthday' => !empty($data['show_birthday']) ? 1 : 0,
            'place_of_birth' => $fullAccess ? ($data['place_of_birth'] ?? null) : null,
            'country_of_birth' => $fullAccess ? ReferenceData::optionValue($data['country_of_birth'] ?? null, $countries, null) : null,
            'gender' => $fullAccess ? ($data['gender'] ?? null) : null,
            'marital_status' => $maritalStatus,
            'spouse_legal_name' => $fullAccess && $isMarried ? ($data['spouse_legal_name'] ?? null) : null,
            'spouse_birthdate' => $fullAccess && $isMarried ? ($data['spouse_birthdate'] ?? null) : null,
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
                'passport_expiry_date' => $data['passport_expiry_date'] ?? null,
                'visa_number' => $data['visa_number'] ?? null,
                'work_permit_number' => $data['work_permit_number'] ?? null,
                'work_permit_expiry_date' => $data['work_permit_expiry_date'] ?? null,
            ]);
            $this->upsert('employee_education_details', $employeeId, [
                'certificate_level' => $data['certificate_level'] ?? null,
                'field_of_study' => $data['field_of_study'] ?? null,
                'institution' => $data['institution'] ?? null,
                'graduation_year' => $data['graduation_year'] ?: null,
            ]);
        }

        ActivityLogger::log($employeeId, 'personal_profile_updated', null, null, 'updated');
    }

    private function upsert(string $table, int $employeeId, array $data, string $where = 'employee_id = ?', bool $preserveMissing = false): void
    {
        if ($preserveMissing) {
            $data = array_filter($data, static fn ($value) => $value !== null, ARRAY_FILTER_USE_BOTH);
        }
        $existing = Database::fetch("SELECT id FROM {$table} WHERE {$where} LIMIT 1", [$employeeId]);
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
