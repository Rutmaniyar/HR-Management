<?php partial('page_header', ['title' => 'Performance', 'subtitle' => 'Set goals and complete each stage of the appraisal process']); ?>

<div class="row g-4">
    <?php if ($all): ?>
    <div class="col-lg-4">
        <section class="panel mb-4">
            <h2 class="h5">Create a goal</h2>
            <form method="post" action="<?= url('performance/goals') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label">Title</label><input class="form-control" name="title" maxlength="190" required></div>
                <div><label class="form-label">Description</label><textarea class="form-control" name="description" maxlength="10000"></textarea></div>
                <div class="row g-2"><div class="col"><label class="form-label">Metric</label><input class="form-control" name="metric" maxlength="190"></div><div class="col"><label class="form-label">Target</label><input class="form-control" name="target_value" maxlength="120"></div></div>
                <div><label class="form-label">Due date</label><input class="form-control" type="date" name="due_date"></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add goal</button>
            </form>
        </section>
        <section class="panel" id="new-cycle">
            <h2 class="h5">Create an appraisal cycle</h2>
            <form method="post" action="<?= url('performance/cycles') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Name</label><input class="form-control" name="name" maxlength="190" required></div>
                <div class="row g-2"><div class="col"><label class="form-label">Start date</label><input class="form-control" type="date" name="start_date" required></div><div class="col"><label class="form-label">End date</label><input class="form-control" type="date" name="end_date" required></div></div>
                <div><label class="form-label">Initial status</label><select class="form-select" name="status"><?php foreach (['open' => 'Open', 'draft' => 'Draft', 'review' => 'In review', 'closed' => 'Closed'] as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create appraisal cycle</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $all ? 'col-lg-8' : 'col-lg-12' ?>">
        <section class="panel mb-4">
            <h2 class="h5">Goals</h2>
            <?php if (!$goals): ?>
                <?php partial('empty_state', ['icon' => 'bi-graph-up-arrow', 'title' => 'No performance goals', 'message' => $all ? 'Create a goal to define an employee’s next measurable outcome.' : 'Your assigned goals will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Performance goals',
                    'rows' => $goals,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Goal', 'render' => fn ($goal) => e($goal['title']) . '<div class="small text-secondary">' . e($goal['description']) . '</div>'],
                        ['label' => 'Metric', 'render' => fn ($goal) => e($goal['metric']) . ' ' . e($goal['target_value'])],
                        ['label' => 'Due', 'key' => 'due_date'],
                        ['label' => 'Status', 'render' => fn ($goal) => e(ucwords(str_replace('_', ' ', $goal['status'])))],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
        <section class="panel mb-4">
            <h2 class="h5"><?= $all ? 'Record an appraisal' : 'Submit your self-appraisal' ?></h2>
            <form method="post" action="<?= url('performance/appraisals') ?>" class="row g-3">
                <?= csrf_field() ?>
                <?php if ($all): ?><div class="col-md-4"><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div class="col-md-<?= $all ? '4' : '8' ?>"><label class="form-label">Cycle</label><select class="form-select" name="appraisal_cycle_id" required <?= !$cycles ? 'disabled' : '' ?>><?php foreach ($cycles as $cycle): ?><option value="<?= e($cycle['id']) ?>"><?= e($cycle['name']) ?></option><?php endforeach; ?></select></div>
                <?php if ($all): ?><div class="col-md-4"><label class="form-label">Rating (0–5)</label><input class="form-control" name="rating" type="number" step="0.1" min="0" max="5"></div><?php endif; ?>
                <div class="col-12"><label class="form-label">Self review</label><textarea class="form-control" name="self_review" rows="4" maxlength="10000"></textarea></div>
                <?php if ($all): ?><div class="col-md-6"><label class="form-label">Manager review</label><textarea class="form-control" name="manager_review" maxlength="10000"></textarea></div><div class="col-md-6"><label class="form-label">HR review</label><textarea class="form-control" name="hr_review" maxlength="10000"></textarea></div><?php endif; ?>
                <?php if (!$cycles): ?><div class="col-12 form-text">An open or review-stage appraisal cycle is required.</div><?php endif; ?>
                <div class="col-12"><button class="btn btn-primary" <?= !$cycles ? 'disabled' : '' ?>><i class="bi bi-save" aria-hidden="true"></i> <?= $all ? 'Save appraisal' : 'Submit self-appraisal' ?></button></div>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Appraisals</h2>
            <?php if (!$appraisals): ?>
                <?php partial('empty_state', ['icon' => 'bi-clipboard2-check', 'title' => 'No appraisals yet', 'message' => 'Self-reviews and manager reviews will appear here once an appraisal cycle is active.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Appraisals',
                    'rows' => $appraisals,
                    'columns' => [
                        ['label' => 'Cycle', 'key' => 'cycle_name'],
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Rating', 'key' => 'rating'],
                        ['label' => 'Status', 'render' => fn ($appraisal) => e(ucwords(str_replace('_', ' ', $appraisal['status'])))],
                        ['label' => 'Updated', 'key' => 'updated_at'],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<hr class="my-5">
<div class="row g-4 mb-4">
    <?php if ($all): ?>
    <div class="col-lg-4">
        <section class="panel h-100" id="new-company-goal">
            <h2 class="h5">Create company goal</h2>
            <form method="post" action="<?= url('performance/company-goals') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="company-goal-title">Title</label><input class="form-control" id="company-goal-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="company-goal-description">Description</label><textarea class="form-control" id="company-goal-description" name="description" maxlength="10000"></textarea></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="company-goal-metric">Metric</label><input class="form-control" id="company-goal-metric" name="metric" maxlength="190"></div><div class="col"><label class="form-label" for="company-goal-target">Target</label><input class="form-control" id="company-goal-target" name="target_value" maxlength="120"></div></div>
                <div><label class="form-label" for="company-goal-due">Due date</label><input class="form-control" id="company-goal-due" type="date" name="due_date"></div>
                <button class="btn btn-primary"><i class="bi bi-bullseye" aria-hidden="true"></i> Create company goal</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $all ? 'col-lg-8' : 'col-12' ?>">
        <section class="panel h-100">
            <h2 class="h5">Company goals</h2>
            <?php if (!$companyGoals): ?><?php partial('empty_state', ['icon' => 'bi-bullseye', 'title' => 'No company goals', 'message' => $all ? 'Create a company goal to align individual deliverables.' : 'Published company goals will appear here.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'Company goals', 'rows' => $companyGoals, 'columns' => [
                    ['label' => 'Goal', 'render' => static fn ($row) => e($row['title']) . '<div class="small text-secondary">' . e($row['description']) . '</div>'],
                    ['label' => 'Metric', 'render' => static fn ($row) => e(trim(($row['metric'] ?? '') . ' ' . ($row['target_value'] ?? '')))],
                    ['label' => 'Due', 'render' => static fn ($row) => e($row['due_date'] ?: 'No due date')],
                    ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<div class="row g-4 mb-4">
    <?php if ($all): ?>
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Assign deliverable</h2>
            <form method="post" action="<?= url('performance/deliverables') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="deliverable-employee">Employee</label><select class="form-select" id="deliverable-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="deliverable-goal">Company goal <span class="text-secondary">(optional)</span></label><select class="form-select" id="deliverable-goal" name="company_goal_id"><option value="">No linked goal</option><?php foreach ($companyGoals as $goal): if ($goal['status'] !== 'active') continue; ?><option value="<?= e($goal['id']) ?>"><?= e($goal['title']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="deliverable-title">Deliverable</label><input class="form-control" id="deliverable-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="deliverable-due">Due date</label><input class="form-control" id="deliverable-due" type="date" name="due_date"></div>
                <div><label class="form-label" for="deliverable-notes">Notes</label><textarea class="form-control" id="deliverable-notes" name="notes" maxlength="10000"></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-list-task" aria-hidden="true"></i> Assign deliverable</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $all ? 'col-lg-8' : 'col-12' ?>">
        <section class="panel h-100">
            <h2 class="h5">Deliverables</h2>
            <?php if (!$deliverables): ?><?php partial('empty_state', ['icon' => 'bi-list-task', 'title' => 'No deliverables', 'message' => $all ? 'Assign a measurable deliverable to an employee.' : 'Your assigned deliverables will appear here.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'Employee deliverables', 'rows' => $deliverables, 'columns' => [
                    ['label' => 'Employee', 'key' => 'legal_name'],
                    ['label' => 'Deliverable', 'render' => static fn ($row) => e($row['title']) . ($row['company_goal_title'] ? '<div class="small text-secondary">' . e($row['company_goal_title']) . '</div>' : '')],
                    ['label' => 'Due', 'render' => static fn ($row) => e($row['due_date'] ?: 'No due date')],
                    ['label' => 'Next action', 'render' => static fn ($row) => match ($row['status']) {
                        'completed' => 'No action',
                        'blocked' => 'Discuss the blocker',
                        'not_started' => 'Start work',
                        default => 'Update progress',
                    }],
                    ['label' => 'Progress', 'render' => static fn ($row) => e($row['progress_percent']) . '%'],
                    ['label' => 'Status', 'render' => static fn ($row) => e(ucwords(str_replace('_', ' ', $row['status'])))],
                    ['label' => '', 'srLabel' => 'Update deliverable', 'class' => 'text-end', 'render' => static function ($row) {
                        $options = '';
                        foreach (['not_started' => 'Not started','in_progress' => 'In progress','blocked' => 'Blocked','completed' => 'Completed'] as $value => $label) $options .= '<option value="' . e($value) . '"' . ($row['status'] === $value ? ' selected' : '') . '>' . e($label) . '</option>';
                        return '<form method="post" action="' . e(url('performance/deliverables/status')) . '" class="d-flex gap-1 justify-content-end">' . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '"><select class="form-select form-select-sm w-auto" name="status" aria-label="Status for ' . e($row['title']) . '">' . $options . '</select><input class="form-control form-control-sm" style="width:5.5rem" aria-label="Progress for ' . e($row['title']) . '" type="number" name="progress_percent" min="0" max="100" value="' . e($row['progress_percent']) . '"><button class="btn btn-sm btn-outline-primary">Save deliverable</button></form>';
                    }],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<div class="row g-4">
    <?php if ($all): ?>
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Schedule one-to-one</h2>
            <form method="post" action="<?= url('performance/one-to-ones') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="one-to-one-employee">Employee</label><select class="form-select" id="one-to-one-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="one-to-one-manager">Manager</label><select class="form-select" id="one-to-one-manager" name="manager_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="one-to-one-time">Meeting time</label><input class="form-control" id="one-to-one-time" type="datetime-local" name="scheduled_at" required></div>
                <div><label class="form-label" for="one-to-one-notes">Shared agenda for participants and performance staff</label><textarea class="form-control" id="one-to-one-notes" name="notes" maxlength="10000"></textarea></div>
                <div><label class="form-label" for="private-prep">Private preparation (only you can read this)</label><textarea class="form-control" id="private-prep" name="preparation" maxlength="10000"></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-people" aria-hidden="true"></i> Schedule meeting</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $all ? 'col-lg-8' : 'col-12' ?>">
        <section class="panel h-100">
            <h2 class="h5">One-to-ones</h2>
            <?php if (!$oneToOnes): ?><?php partial('empty_state', ['icon' => 'bi-people', 'title' => 'No one-to-ones', 'message' => $all ? 'Schedule a one-to-one between an employee and manager.' : 'Your scheduled one-to-ones will appear here.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'One-to-one meetings', 'rows' => $oneToOnes, 'columns' => [
                    ['label' => 'Employee', 'key' => 'employee_name'],
                    ['label' => 'Manager', 'key' => 'manager_name'],
                    ['label' => 'Scheduled', 'key' => 'scheduled_at'],
                    ['label' => 'Meeting notes', 'render' => static function ($row) {
                        $output = '<details><summary>Shared agenda and actions</summary>' . nl2br(e($row['notes'] ?: 'No agenda')) . '<br>' . nl2br(e($row['action_items'] ?: 'No actions recorded')) . '</details>';
                        if (!empty($row['encrypted_note'])) {
                            $output .= '<details><summary>My private preparation</summary>' . nl2br(e(\App\Core\Encryption::decrypt($row['encrypted_note']))) . '</details>';
                        }
                        return $output;
                    }],
                    ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
                    ['label' => '', 'srLabel' => 'Complete meeting', 'class' => 'text-end', 'render' => static function ($row) {
                        if ($row['status'] !== 'scheduled') return '';
                        return '<form method="post" action="' . e(url('performance/one-to-ones/complete')) . '" class="d-flex gap-1 justify-content-end">' . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '"><input class="form-control form-control-sm" style="width:12rem" name="action_items" maxlength="10000" aria-label="Action items" placeholder="Action items"><button class="btn btn-sm btn-outline-success">Complete</button></form>';
                    }],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
