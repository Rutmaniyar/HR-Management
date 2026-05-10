<?php ob_start(); ?>
    <?php if (can('manage_employees')): ?>
        <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#employeeCreate" aria-controls="employeeCreate" aria-expanded="false"><i class="bi bi-person-plus" aria-hidden="true"></i> New employee</button>
    <?php endif; ?>
<?php $employeeActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Employees', 'subtitle' => count($employees) . ' active records', 'actions' => $employeeActions]); ?>

<?php if (can('manage_employees')): ?>
<section class="panel collapse mb-4" id="employeeCreate">
    <h2 class="h5">Create Employee</h2>
    <form method="post" action="<?= url('employees') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label">Employee ID</label><input class="form-control" name="employee_number" required></div>
        <div class="col-md-5"><label class="form-label">Legal name</label><input class="form-control" name="legal_name" required></div>
        <div class="col-md-4"><label class="form-label">Work email</label><input class="form-control" type="email" name="work_email"></div>
        <div class="col-md-3"><label class="form-label">Work phone</label><input class="form-control" name="work_phone"></div>
        <div class="col-md-3"><label class="form-label">Department</label><select class="form-select" name="department_id"><option value="">None</option><?php foreach ($departments as $row): ?><option value="<?= e($row['id']) ?>"><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Branch</label><select class="form-select" name="branch_id"><option value="">None</option><?php foreach ($branches as $row): ?><option value="<?= e($row['id']) ?>"><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Designation</label><select class="form-select" name="designation_id"><option value="">None</option><?php foreach ($designations as $row): ?><option value="<?= e($row['id']) ?>"><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Employment type</label><input class="form-control" name="employment_type" placeholder="Full-time"></div>
        <div class="col-md-3"><label class="form-label">Manager</label><select class="form-select" name="manager_id"><option value="">None</option><?php foreach ($managers as $row): ?><option value="<?= e($row['id']) ?>"><?= e($row['legal_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Joining date</label><input class="form-control" type="date" name="joining_date"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select class="form-select" name="employment_status"><option>onboarding</option><option>active</option><option>probation</option><option>suspended</option><option>resigned</option><option>terminated</option></select></div>
        <div class="col-md-3 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="create_user" value="1"> <span class="form-check-label">Create login</span></label></div>
        <div class="col-md-4"><label class="form-label">Initial password</label><input class="form-control" type="password" name="password"></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Create</button></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <?php partial('data_table', [
        'caption' => 'Employee directory',
        'rows' => $employees,
        'empty' => [
            'icon' => 'bi-people',
            'title' => 'No employees yet',
            'message' => 'Seed demo data during installation or create your first employee from this page.',
            'actionHtml' => can('manage_employees') ? '<button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#employeeCreate" aria-controls="employeeCreate" aria-expanded="false"><i class="bi bi-person-plus" aria-hidden="true"></i> New employee</button>' : '',
        ],
        'columns' => [
            ['label' => 'ID', 'key' => 'employee_number'],
            ['label' => 'Name', 'render' => fn ($employee) => '<a href="' . e(url('employees/' . $employee['id'])) . '">' . e($employee['legal_name']) . '</a><div class="small text-secondary">' . e($employee['work_email']) . '</div>'],
            ['label' => 'Department', 'render' => fn ($employee) => e($employee['department_name'] ?? '')],
            ['label' => 'Designation', 'render' => fn ($employee) => e($employee['designation_name'] ?? '')],
            ['label' => 'Manager', 'render' => fn ($employee) => e($employee['manager_name'] ?? '')],
            ['label' => 'Status', 'render' => fn ($employee) => '<span class="badge text-bg-light border">' . e($employee['employment_status']) . '</span>'],
            ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => fn ($employee) => '<a class="btn btn-sm btn-outline-primary" aria-label="Open employee" href="' . e(url('employees/' . $employee['id'])) . '"><i class="bi bi-arrow-right" aria-hidden="true"></i></a>'],
        ],
    ]); ?>
</section>
