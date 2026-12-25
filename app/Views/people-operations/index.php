<?php
$taskStatusOptions = static function (string $selected): string {
    $html = '';
    foreach (['pending' => 'Pending', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $value => $label) {
        $html .= '<option value="' . e($value) . '"' . ($value === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html;
};
ob_start();
?>
<a class="btn btn-outline-secondary" href="#workflows"><i class="bi bi-diagram-3" aria-hidden="true"></i> Workflows</a>
<a class="btn btn-outline-secondary" href="#custom-fields"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i> Custom fields</a>
<?php
$actions = ob_get_clean();
partial('page_header', [
    'title' => 'People operations',
    'subtitle' => 'Manage sickness, trigger follow-up, run workflows, and extend employee records',
    'actions' => $actions,
]);
?>

<?php if ($manage): ?>
    <?php partial('review_queue', compact('reviews', 'reviewPage', 'owners') + ['path' => 'people-operations']); ?>
<?php endif; ?>

<?php if ($manage): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <section class="panel h-100">
            <h2 class="h5">Record sickness absence</h2>
            <form method="post" action="<?= url('people-operations/sickness') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="sickness-employee">Employee</label><select class="form-select" id="sickness-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div class="row g-2">
                    <div class="col"><label class="form-label" for="sickness-start">First day</label><input class="form-control" id="sickness-start" type="date" name="start_date" required></div>
                    <div class="col"><label class="form-label" for="sickness-end">Last day</label><input class="form-control" id="sickness-end" type="date" name="end_date" required></div>
                </div>
                <div><label class="form-label" for="sickness-reason">Reason <span class="text-secondary">(optional)</span></label><input class="form-control" id="sickness-reason" name="reason" maxlength="255"></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Record absence</button>
            </form>
        </section>
    </div>
    <div class="col-lg-7">
        <section class="panel h-100">
            <h2 class="h5">Sickness triggers</h2>
            <p class="text-secondary">Employees appear after 3 occurrences or 10 days of sickness in a rolling 180-day period.</p>
            <?php if (!$triggers): ?>
                <?php partial('empty_state', ['icon' => 'bi-heart-pulse', 'title' => 'No sickness triggers', 'message' => 'No employee has crossed the configured follow-up threshold.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Sickness follow-up triggers',
                    'rows' => $triggers,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Occurrences', 'key' => 'occurrences'],
                        ['label' => 'Days absent', 'key' => 'days_absent'],
                        ['label' => 'Action', 'render' => static fn () => '<span class="badge text-bg-warning">Review required</span>'],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php endif; ?>

<section class="panel mb-4">
    <h2 class="h5">Sickness history</h2>
    <?php if (!$sickness): ?>
        <?php partial('empty_state', ['icon' => 'bi-calendar2-x', 'title' => 'No sickness records', 'message' => 'Recorded sickness absences will appear here.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Sickness absence history',
            'rows' => $sickness,
            'columns' => [
                ['label' => 'Employee', 'key' => 'legal_name'],
                ['label' => 'Dates', 'render' => static fn ($row) => e($row['start_date']) . ' to ' . e($row['end_date'])],
                ['label' => 'Days', 'key' => 'total_days'],
                ['label' => 'Reason', 'key' => 'reason'],
                ['label' => 'Return to work', 'render' => function ($row) use ($manage) {
                    if ($row['return_to_work_completed']) {
                        return '<span class="badge text-bg-success">Complete</span>';
                    }
                    if (!$manage) {
                        return '<span class="badge text-bg-warning">Pending</span>';
                    }
                    return '<form method="post" action="' . e(url('people-operations/sickness/return')) . '">'
                        . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '">'
                        . '<button class="btn btn-sm btn-outline-primary"><i class="bi bi-check2" aria-hidden="true"></i> Mark complete</button></form>';
                }],
            ],
        ]); ?>
    <?php endif; ?>
</section>

<div class="row g-4 mb-4" id="workflows">
    <?php if ($manage): ?>
    <div class="col-xl-4">
        <section class="panel mb-4" id="new-workflow">
            <h2 class="h5">Create workflow</h2>
            <form method="post" action="<?= url('people-operations/workflows') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="workflow-name">Name</label><input class="form-control" id="workflow-name" name="name" maxlength="190" required></div>
                <div><label class="form-label" for="workflow-category">Category</label><select class="form-select" id="workflow-category" name="category"><option value="onboarding">Onboarding</option><option value="offboarding">Offboarding</option><option value="general">General</option></select></div>
                <div><label class="form-label" for="workflow-description">Description <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="workflow-description" name="description" maxlength="5000"></textarea></div>
                <div><label class="form-label" for="workflow-steps">Steps</label><textarea class="form-control" id="workflow-steps" name="steps" rows="5" required></textarea><div class="form-text">Enter one task per line. Each task is due one day after the previous task.</div></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create workflow</button>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Assign workflow</h2>
            <form method="post" action="<?= url('people-operations/workflows/assign') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="assign-workflow">Workflow</label><select class="form-select" id="assign-workflow" name="workflow_template_id" required><?php foreach ($templates as $template): ?><option value="<?= e($template['id']) ?>"><?= e($template['name']) ?> (<?= e($template['step_count']) ?>)</option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="assign-workflow-employee">Employee</label><select class="form-select" id="assign-workflow-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="assign-workflow-start">Start date</label><input class="form-control" id="assign-workflow-start" type="date" name="start_date" value="<?= date('Y-m-d') ?>" required></div>
                <button class="btn btn-primary" <?= !$templates ? 'disabled' : '' ?>><i class="bi bi-person-check" aria-hidden="true"></i> Assign workflow</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>">
        <section class="panel h-100">
            <h2 class="h5">Workflow tasks</h2>
            <?php if (!$tasks): ?>
                <?php partial('empty_state', ['icon' => 'bi-list-check', 'title' => 'No workflow tasks', 'message' => $manage ? 'Create and assign a workflow to generate tasks.' : 'Your assigned workflow tasks will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Employee workflow tasks',
                    'rows' => $tasks,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Task', 'render' => static fn ($row) => e($row['title']) . ($row['workflow_name'] ? '<div class="small text-secondary">' . e($row['workflow_name']) . '</div>' : '')],
                        ['label' => 'Due', 'render' => static fn ($row) => e($row['due_date'] ?: 'No due date')],
                        ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucwords(str_replace('_', ' ', $row['status']))) . '</span>'],
                        ['label' => '', 'srLabel' => 'Update task', 'class' => 'text-end', 'render' => static function ($row) use ($taskStatusOptions) {
                            return '<form method="post" action="' . e(url('people-operations/tasks/status')) . '" class="d-flex gap-1 justify-content-end">'
                                . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '">'
                                . '<select class="form-select form-select-sm w-auto" name="status" aria-label="Status for ' . e($row['title']) . '">'
                                . $taskStatusOptions($row['status'])
                                . '</select><button class="btn btn-sm btn-outline-primary">Save task status</button></form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<div class="row g-4" id="custom-fields">
    <?php if ($manage): ?>
    <div class="col-lg-4">
        <section class="panel mb-4" id="new-custom-field">
            <h2 class="h5">Create custom field</h2>
            <form method="post" action="<?= url('people-operations/custom-fields') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="custom-field-name">Field name</label><input class="form-control" id="custom-field-name" name="name" maxlength="120" required></div>
                <div><label class="form-label" for="custom-field-type">Type</label><select class="form-select" id="custom-field-type" name="field_type"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option><option value="select">Select</option></select></div>
                <div><label class="form-label" for="custom-field-options">Select options <span class="text-secondary">(if applicable)</span></label><input class="form-control" id="custom-field-options" name="options_text" placeholder="Option one, Option two"></div>
                <div class="form-check"><input class="form-check-input" id="custom-field-required" type="checkbox" name="is_required" value="1"><label class="form-check-label" for="custom-field-required">Required field</label></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create field</button>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Set employee value</h2>
            <form method="post" action="<?= url('people-operations/custom-fields/value') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="custom-value-employee">Employee</label><select class="form-select" id="custom-value-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="custom-value-field">Field</label><select class="form-select" id="custom-value-field" name="custom_field_id" required><?php foreach ($fields as $field): ?><option value="<?= e($field['id']) ?>"><?= e($field['name']) ?> (<?= e($field['field_type']) ?>)</option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="custom-value">Value</label><input class="form-control" id="custom-value" name="value" maxlength="5000"></div>
                <div><label class="form-label" for="custom-review">Review date (optional)</label><input class="form-control" type="date" id="custom-review" name="review_due"><div class="form-text">Set a date to take ownership of a follow-up. Leave blank to keep an existing assignment.</div></div>
                <button class="btn btn-primary" <?= !$fields ? 'disabled' : '' ?>><i class="bi bi-save" aria-hidden="true"></i> Save value</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $manage ? 'col-lg-8' : 'col-12' ?>">
        <section class="panel h-100">
            <h2 class="h5">Employee custom data</h2>
            <?php if (!$values): ?>
                <?php partial('empty_state', ['icon' => 'bi-ui-checks-grid', 'title' => 'No custom values', 'message' => $manage ? 'Create a custom field and save an employee value.' : 'Your additional employment information will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Employee custom field values',
                    'rows' => $values,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Field', 'key' => 'field_name'],
                        ['label' => 'Value', 'key' => 'value_text'],
                        ['label' => 'Updated', 'key' => 'updated_at'],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
