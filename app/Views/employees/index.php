<?php
$createErrors = is_array($_SESSION['_errors'] ?? null) ? $_SESSION['_errors'] : [];
$automatedRtw = App\Support\FeatureRegistry::enabled('rtw_automated');
$createOpen = $createErrors !== [];
$errorFieldIds = [
    'employee_number' => 'employee-number',
    'legal_name' => 'employee-legal-name',
    'work_email' => 'employee-work-email',
    'work_phone' => 'employee-work-phone',
    'employment_type' => 'employee-employment-type',
    'joining_date' => 'employee-joining-date',
    'employment_status' => 'employee-employment-status',
    'birthday' => 'employee-birthday',
    'rtw_evidence_route' => 'employee-rtw-route',
    'share_code' => 'employee-share-code',
    'code_issued_on' => 'employee-code-issued',
    'password' => 'employee-password',
];
ob_start();
?>
    <?php if (can('manage_employees')): ?>
        <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#employeeCreate" aria-controls="employeeCreate" aria-expanded="<?= $createOpen ? 'true' : 'false' ?>"><i class="bi bi-person-plus" aria-hidden="true"></i> New employee</button>
    <?php endif; ?>
<?php $employeeActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Employees', 'subtitle' => $total . ' employee ' . ($total === 1 ? 'record' : 'records'), 'actions' => $employeeActions]); ?>

<?php if (can('manage_employees')): ?>
<section class="panel collapse<?= $createOpen ? ' show' : '' ?> mb-4" id="employeeCreate">
    <h2 class="h5">Create employee</h2>
    <?php if ($createErrors): ?>
        <div class="alert alert-danger" role="alert" tabindex="-1" data-focus-on-load>
            <h3 class="h6">Please fix the following:</h3>
            <ul class="mb-0">
                <?php foreach ($createErrors as $field => $message): ?>
                    <li><?php if (isset($errorFieldIds[$field])): ?><a href="#<?= e($errorFieldIds[$field]) ?>"><?= e($message) ?></a><?php else: ?><?= e($message) ?><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= url('employees') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-3">
            <label class="form-label" for="employee-number">Employee ID</label>
            <input class="form-control<?= isset($createErrors['employee_number']) ? ' is-invalid' : '' ?>" id="employee-number" name="employee_number" value="<?= e((string) old('employee_number')) ?>" maxlength="60" <?= isset($createErrors['employee_number']) ? 'aria-describedby="employee-number-error" aria-invalid="true"' : '' ?> required>
            <?php if (isset($createErrors['employee_number'])): ?><div class="invalid-feedback" id="employee-number-error"><?= e($createErrors['employee_number']) ?></div><?php endif; ?>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="employee-legal-name">Legal name</label>
            <input class="form-control<?= isset($createErrors['legal_name']) ? ' is-invalid' : '' ?>" id="employee-legal-name" name="legal_name" value="<?= e((string) old('legal_name')) ?>" maxlength="190" <?= isset($createErrors['legal_name']) ? 'aria-describedby="employee-legal-name-error" aria-invalid="true"' : '' ?> required>
            <?php if (isset($createErrors['legal_name'])): ?><div class="invalid-feedback" id="employee-legal-name-error"><?= e($createErrors['legal_name']) ?></div><?php endif; ?>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="employee-work-email">Work email</label>
            <input class="form-control<?= isset($createErrors['work_email']) ? ' is-invalid' : '' ?>" id="employee-work-email" type="email" name="work_email" value="<?= e((string) old('work_email')) ?>" maxlength="190" <?= isset($createErrors['work_email']) ? 'aria-describedby="employee-work-email-error" aria-invalid="true"' : '' ?>>
            <?php if (isset($createErrors['work_email'])): ?><div class="invalid-feedback" id="employee-work-email-error"><?= e($createErrors['work_email']) ?></div><?php endif; ?>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="employee-work-phone">Work phone</label>
            <input class="form-control<?= isset($createErrors['work_phone']) ? ' is-invalid' : '' ?>" id="employee-work-phone" name="work_phone" value="<?= e((string) old('work_phone')) ?>" maxlength="60" <?= isset($createErrors['work_phone']) ? 'aria-describedby="employee-work-phone-error" aria-invalid="true"' : '' ?>>
            <?php if (isset($createErrors['work_phone'])): ?><div class="invalid-feedback" id="employee-work-phone-error"><?= e($createErrors['work_phone']) ?></div><?php endif; ?>
        </div>
        <div class="col-md-3"><label class="form-label" for="employee-department">Department</label><select class="form-select" id="employee-department" name="department_id"><option value="">None</option><?php foreach ($departments as $row): ?><option value="<?= e($row['id']) ?>" <?= (string) old('department_id') === (string) $row['id'] ? 'selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label" for="employee-branch">Branch</label><select class="form-select" id="employee-branch" name="branch_id"><option value="">None</option><?php foreach ($branches as $row): ?><option value="<?= e($row['id']) ?>" <?= (string) old('branch_id') === (string) $row['id'] ? 'selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label" for="employee-designation">Designation</label><select class="form-select" id="employee-designation" name="designation_id"><option value="">None</option><?php foreach ($designations as $row): ?><option value="<?= e($row['id']) ?>" <?= (string) old('designation_id') === (string) $row['id'] ? 'selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3">
            <label class="form-label" for="employee-employment-type">Employment type</label>
            <input class="form-control<?= isset($createErrors['employment_type']) ? ' is-invalid' : '' ?>" id="employee-employment-type" name="employment_type" value="<?= e((string) old('employment_type')) ?>" maxlength="80" placeholder="Full-time" <?= isset($createErrors['employment_type']) ? 'aria-describedby="employee-employment-type-error" aria-invalid="true"' : '' ?>>
            <?php if (isset($createErrors['employment_type'])): ?><div class="invalid-feedback" id="employee-employment-type-error"><?= e($createErrors['employment_type']) ?></div><?php endif; ?>
        </div>
        <div class="col-md-3"><label class="form-label" for="employee-manager">Manager</label><select class="form-select" id="employee-manager" name="manager_id"><option value="">None</option><?php foreach ($managers as $row): ?><option value="<?= e($row['id']) ?>" <?= (string) old('manager_id') === (string) $row['id'] ? 'selected' : '' ?>><?= e($row['legal_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3">
            <label class="form-label" for="employee-joining-date">Joining date</label>
            <input class="form-control<?= isset($createErrors['joining_date']) ? ' is-invalid' : '' ?>" id="employee-joining-date" type="date" name="joining_date" value="<?= e((string) old('joining_date')) ?>" <?= isset($createErrors['joining_date']) ? 'aria-describedby="employee-joining-date-error" aria-invalid="true"' : '' ?>>
            <?php if (isset($createErrors['joining_date'])): ?><div class="invalid-feedback" id="employee-joining-date-error"><?= e($createErrors['joining_date']) ?></div><?php endif; ?>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="employee-employment-status">Status</label>
            <select class="form-select<?= isset($createErrors['employment_status']) ? ' is-invalid' : '' ?>" id="employee-employment-status" name="employment_status" <?= isset($createErrors['employment_status']) ? 'aria-describedby="employee-employment-status-error" aria-invalid="true"' : '' ?>><option value="onboarding">Onboarding</option></select>
            <?php if (isset($createErrors['employment_status'])): ?><div class="invalid-feedback" id="employee-employment-status-error"><?= e($createErrors['employment_status']) ?></div><?php endif; ?>
        </div>
        <div class="col-12"><h3 class="h6 mb-0">Right to Work evidence</h3><p class="text-secondary mb-0">A new employee stays in onboarding until HR completes <?= $automatedRtw ? 'an online or manual' : 'a manual' ?> check.</p></div>
        <div class="col-md-3"><label class="form-label" for="employee-birthday">Date of birth</label><input class="form-control<?= isset($createErrors['birthday']) ? ' is-invalid' : '' ?>" id="employee-birthday" type="date" name="birthday" value="<?= e((string) old('birthday')) ?>" max="<?= date('Y-m-d') ?>" <?= isset($createErrors['birthday']) ? 'aria-describedby="employee-birthday-error" aria-invalid="true"' : '' ?> required><?php if (isset($createErrors['birthday'])): ?><div class="invalid-feedback" id="employee-birthday-error"><?= e($createErrors['birthday']) ?></div><?php endif; ?></div>
        <?php if ($automatedRtw): ?>
        <div class="col-md-3"><label class="form-label" for="employee-rtw-route">Evidence route</label><select class="form-select<?= isset($createErrors['rtw_evidence_route']) ? ' is-invalid' : '' ?>" id="employee-rtw-route" name="rtw_evidence_route" data-share-code-route <?= isset($createErrors['rtw_evidence_route']) ? 'aria-describedby="employee-rtw-route-error" aria-invalid="true"' : '' ?> required><option value="online" <?= old('rtw_evidence_route', 'online') === 'online' ? 'selected' : '' ?>>Online W-code</option><option value="manual" <?= old('rtw_evidence_route') === 'manual' ? 'selected' : '' ?>>Manual document check</option></select><?php if (isset($createErrors['rtw_evidence_route'])): ?><div class="invalid-feedback" id="employee-rtw-route-error"><?= e($createErrors['rtw_evidence_route']) ?></div><?php endif; ?></div>
        <div class="col-md-3"><label class="form-label" for="employee-share-code">W-prefixed share code <span class="text-secondary">(online route)</span></label><input class="form-control<?= isset($createErrors['share_code']) ? ' is-invalid' : '' ?>" id="employee-share-code" name="share_code" maxlength="11" pattern="[Ww][A-Za-z0-9]{7,10}" data-share-code-prefix="W" data-share-code-error="employee-share-code-live" data-online-evidence autocomplete="off" aria-describedby="employee-share-code-live<?= isset($createErrors['share_code']) ? ' employee-share-code-error' : '' ?>" <?= isset($createErrors['share_code']) ? 'aria-invalid="true"' : '' ?>><?php if (isset($createErrors['share_code'])): ?><div class="invalid-feedback" id="employee-share-code-error"><?= e($createErrors['share_code']) ?></div><?php endif; ?><div class="invalid-feedback" id="employee-share-code-live" aria-live="polite"></div></div>
        <div class="col-md-3"><label class="form-label" for="employee-code-issued">Code generated on <span class="text-secondary">(online route)</span></label><input class="form-control<?= isset($createErrors['code_issued_on']) ? ' is-invalid' : '' ?>" id="employee-code-issued" type="date" name="code_issued_on" data-online-evidence value="<?= e((string) old('code_issued_on', date('Y-m-d'))) ?>" min="<?= date('Y-m-d', strtotime('-90 days')) ?>" max="<?= date('Y-m-d') ?>" <?= isset($createErrors['code_issued_on']) ? 'aria-describedby="employee-code-issued-error" aria-invalid="true"' : '' ?>><?php if (isset($createErrors['code_issued_on'])): ?><div class="invalid-feedback" id="employee-code-issued-error"><?= e($createErrors['code_issued_on']) ?></div><?php endif; ?></div>
        <?php else: ?>
        <input type="hidden" name="rtw_evidence_route" value="manual">
        <div class="col-md-4 d-flex align-items-end"><p class="mb-0">Manual document check — automated checks are paused.</p></div>
        <?php endif; ?>
        <div class="col-md-3 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="create_user" value="1" <?= old('create_user') ? 'checked' : '' ?>> <span class="form-check-label">Create login</span></label></div>
        <div class="col-md-4">
            <label class="form-label" for="employee-password">Initial password</label>
            <input class="form-control<?= isset($createErrors['password']) ? ' is-invalid' : '' ?>" id="employee-password" type="password" autocomplete="new-password" name="password" aria-describedby="employee-password-help<?= isset($createErrors['password']) ? ' employee-password-error' : '' ?>" <?= isset($createErrors['password']) ? 'aria-invalid="true"' : '' ?>>
            <div class="form-text" id="employee-password-help">Required only for a login. Use a passphrase of at least 15 characters or 10+ characters with uppercase, lowercase, a number and a symbol. Maximum 72 bytes.</div>
            <?php if (isset($createErrors['password'])): ?><div class="invalid-feedback" id="employee-password-error"><?= e($createErrors['password']) ?></div><?php endif; ?>
        </div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Create employee</button></div>
    </form>
</section>
<?php unset($_SESSION['_old'], $_SESSION['_errors']); ?>
<?php endif; ?>

<section class="panel">
    <form method="get" action="<?= url('employees') ?>" class="row g-2 align-items-end mb-3" role="search" aria-label="Employee directory">
        <div class="col-md-4"><label for="directory-query" class="form-label">Name, employee number or email</label>
            <input id="directory-query" type="search" class="form-control" name="q" maxlength="100" value="<?= e($filters['q'] ?? '') ?>">
        </div>
        <div class="col-md-3"><label for="directory-dept" class="form-label">Department</label>
            <select class="form-select" id="directory-dept" name="department"><option value="">All departments</option>
                <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= ($filters['department'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2"><label for="directory-status" class="form-label">Status</label>
            <select class="form-select" id="directory-status" name="status"><option value="">All statuses</option>
                <?php foreach ($statuses as $option): ?><option value="<?= e($option) ?>" <?= ($filters['status'] ?? '') === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3"><button class="btn btn-primary">Search</button> <a class="btn btn-link" href="<?= url('employees') ?>">Clear</a></div>
    </form>
    <?php partial('data_table', [
        'caption' => 'Employee directory',
        'rows' => $employees,
        'empty' => [
            'icon' => 'bi-people',
            'title' => $filters ? 'No matching employees' : 'No employees yet',
            'message' => $filters ? 'Change your search or clear the filters.' : (can('manage_employees') ? 'Create the first employee record to begin managing your team.' : 'No employee records are available to your account.'),
            'actionHtml' => can('manage_employees') ? '<button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#employeeCreate" aria-controls="employeeCreate" aria-expanded="false"><i class="bi bi-person-plus" aria-hidden="true"></i> New employee</button>' : '',
        ],
        'columns' => [
            ['label' => 'ID', 'key' => 'employee_number'],
            ['label' => 'Name', 'class' => 'directory-identity', 'render' => fn ($employee) => '<a href="' . e(url('employees/' . $employee['id'])) . '">' . e($employee['legal_name']) . '</a><div class="small text-secondary">' . e($employee['work_email']) . '</div>'],
            ['label' => 'Department', 'render' => fn ($employee) => e($employee['department_name'] ?? '')],
            ['label' => 'Designation', 'render' => fn ($employee) => e($employee['designation_name'] ?? '')],
            ['label' => 'Manager', 'render' => fn ($employee) => e($employee['manager_name'] ?? '')],
            ['label' => 'Status', 'render' => fn ($employee) => '<span class="badge text-bg-light border">' . e(ucfirst($employee['employment_status'])) . '</span>'],
            ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => fn ($employee) => '<a class="btn btn-sm btn-outline-primary" aria-label="Open employee record for ' . e($employee['legal_name']) . '" href="' . e(url('employees/' . $employee['id'])) . '"><i class="bi bi-arrow-right" aria-hidden="true"></i></a>'],
        ],
    ]); ?>
    <?php if ($pages > 1): ?>
        <nav class="d-flex flex-wrap gap-2 align-items-center mt-3" aria-label="Employee pages">
            <?php if ($page > 1): ?><a class="btn btn-outline-primary" href="<?= e(url('employees?' . http_build_query($filters + ['page' => $page - 1]))) ?>">Previous</a><?php endif; ?>
            <span aria-current="page">Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-outline-primary" href="<?= e(url('employees?' . http_build_query($filters + ['page' => $page + 1]))) ?>">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
