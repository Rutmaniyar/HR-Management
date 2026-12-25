<?php partial('page_header', ['title' => 'Rotas and scheduling', 'subtitle' => 'Publish shifts, manage pay rates and swaps, and approve timesheets']); ?>

<?php if ($manage): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100" id="new-pay-rate">
            <h2 class="h5">Add pay rate</h2>
            <form method="post" action="<?= url('scheduling/pay-rates') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="rate-name">Name</label><input class="form-control" id="rate-name" name="name" maxlength="120" placeholder="Standard" required></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="rate-amount">Hourly amount</label><input class="form-control" id="rate-amount" type="number" name="hourly_amount" min="0" max="9999999" step="0.01" required></div><div class="col"><label class="form-label" for="rate-multiplier">Multiplier</label><input class="form-control" id="rate-multiplier" type="number" name="multiplier" min="0.01" max="10" step="0.01" value="1.00" required></div></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add pay rate</button>
            </form>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel h-100" id="new-shift-template">
            <h2 class="h5">Create shift template</h2>
            <form method="post" action="<?= url('scheduling/templates') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="template-name">Name</label><input class="form-control" id="template-name" name="name" maxlength="120" placeholder="Early shift" required></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="template-start">Starts</label><input class="form-control" id="template-start" type="time" name="start_time" required></div><div class="col"><label class="form-label" for="template-end">Ends</label><input class="form-control" id="template-end" type="time" name="end_time" required></div></div>
                <div><label class="form-label" for="template-location">Location <span class="text-secondary">(optional)</span></label><input class="form-control" id="template-location" name="location" maxlength="190"></div>
                <div><label class="form-label" for="template-rate">Pay rate <span class="text-secondary">(optional)</span></label><select class="form-select" id="template-rate" name="pay_rate_id"><option value="">No rate</option><?php foreach ($rates as $rate): ?><option value="<?= e($rate['id']) ?>"><?= e($rate['name']) ?> (<?= e($rate['hourly_amount']) ?>)</option><?php endforeach; ?></select></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create template</button>
            </form>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel h-100" id="new-shift">
            <h2 class="h5">Publish shift</h2>
            <form method="post" action="<?= url('scheduling/shifts') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="shift-employee">Employee</label><select class="form-select" id="shift-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="shift-template">Template <span class="text-secondary">(optional)</span></label><select class="form-select" id="shift-template" name="shift_template_id"><option value="">Custom shift</option><?php foreach ($templates as $template): ?><option value="<?= e($template['id']) ?>"><?= e($template['name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="shift-start">Starts</label><input class="form-control" id="shift-start" type="datetime-local" name="starts_at" required></div>
                <div><label class="form-label" for="shift-end">Ends</label><input class="form-control" id="shift-end" type="datetime-local" name="ends_at" required></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="shift-location">Location</label><input class="form-control" id="shift-location" name="location" maxlength="190"></div><div class="col"><label class="form-label" for="shift-rate">Pay rate</label><select class="form-select" id="shift-rate" name="pay_rate_id"><option value="">Default</option><?php foreach ($rates as $rate): ?><option value="<?= e($rate['id']) ?>"><?= e($rate['name']) ?></option><?php endforeach; ?></select></div></div>
                <div><label class="form-label" for="shift-notes">Notes <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="shift-notes" name="notes" maxlength="5000"></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Publish shift</button>
            </form>
        </section>
    </div>
</div>
<?php endif; ?>

<?php if ($manage): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100" id="new-time-project">
            <h2 class="h5">Create time project</h2>
            <form method="post" action="<?= url('scheduling/projects') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="project-name">Project name</label><input class="form-control" id="project-name" name="name" maxlength="190" required></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="project-code">Code</label><input class="form-control" id="project-code" name="code" maxlength="80" pattern="[A-Za-z0-9_-]+" placeholder="CLIENT-01"></div><div class="col"><label class="form-label" for="project-budget">Budget hours</label><input class="form-control" id="project-budget" type="number" name="budget_hours" min="0.01" max="10000000" step="0.01"></div></div>
                <div><label class="form-label" for="project-department">Department <span class="text-secondary">(optional)</span></label><select class="form-select" id="project-department" name="department_id"><option value="">All departments</option><?php foreach ($departments as $department): ?><option value="<?= e($department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="project-start">Starts <span class="text-secondary">(optional)</span></label><input class="form-control" id="project-start" type="date" name="starts_on"></div><div class="col"><label class="form-label" for="project-end">Ends <span class="text-secondary">(optional)</span></label><input class="form-control" id="project-end" type="date" name="ends_on"></div></div>
                <button class="btn btn-primary"><i class="bi bi-folder-plus" aria-hidden="true"></i> Create time project</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel h-100">
            <h2 class="h5">Project time budgets</h2>
            <?php if (!$projects): ?>
                <?php partial('empty_state', ['icon' => 'bi-kanban', 'title' => 'No time projects', 'message' => 'Create a project to track logged hours against a budget.']); ?>
            <?php else: ?>
                <?php partial('data_table', ['caption' => 'Project time budgets', 'rows' => $projects, 'columns' => [
                    ['label' => 'Project', 'render' => static fn ($row) => e($row['name']) . ($row['code'] ? '<div class="small text-secondary">' . e($row['code']) . '</div>' : '')],
                    ['label' => 'Department', 'render' => static fn ($row) => e($row['department_name'] ?: 'All')],
                    ['label' => 'Logged', 'render' => static fn ($row) => e(number_format((float) $row['logged_minutes'] / 60, 2)) . 'h'],
                    ['label' => 'Budget', 'render' => static fn ($row) => $row['budget_hours'] === null ? 'No limit' : e(number_format((float) $row['budget_hours'], 2)) . 'h'],
                    ['label' => 'Remaining', 'render' => static function ($row) { if ($row['budget_hours'] === null) return '—'; $remaining = (float) $row['budget_hours'] - ((float) $row['logged_minutes'] / 60); return '<span class="' . ($remaining < 0 ? 'text-danger' : '') . '">' . e(number_format($remaining, 2)) . 'h</span>'; }],
                    ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php endif; ?>

<section class="panel mb-4">
    <h2 class="h5">Rota</h2>
    <?php if (!$shifts): ?>
        <?php partial('empty_state', ['icon' => 'bi-calendar-week', 'title' => 'No shifts scheduled', 'message' => $manage ? 'Publish a shift to build the rota.' : 'Your published shifts will appear here.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Published rota',
            'rows' => $shifts,
            'columns' => [
                ['label' => 'Employee', 'key' => 'legal_name'],
                ['label' => 'Starts', 'key' => 'starts_at'],
                ['label' => 'Ends', 'key' => 'ends_at'],
                ['label' => 'Location', 'render' => static fn ($row) => e($row['location'] ?: 'Not specified')],
                ['label' => 'Pay rate', 'render' => static fn ($row) => e($row['pay_rate_name'] ?: 'Default')],
                ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
            ],
        ]); ?>
    <?php endif; ?>
</section>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Request shift swap</h2>
            <form method="post" action="<?= url('scheduling/swaps') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="swap-shift">Your shift</label><select class="form-select" id="swap-shift" name="shift_id" required><option value="">Select a shift</option><?php foreach ($shifts as $shift): if ((int) $shift['employee_id'] !== $employeeId || $shift['status'] !== 'published') continue; ?><option value="<?= e($shift['id']) ?>"><?= e($shift['starts_at']) ?> at <?= e($shift['location'] ?: 'unspecified location') ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="swap-target">Swap with <span class="text-secondary">(optional until approval)</span></label><select class="form-select" id="swap-target" name="target_employee_id"><option value="">Open swap</option><?php foreach ($employees as $employee): if ((int) $employee['id'] === $employeeId) continue; ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="swap-note">Note <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="swap-note" name="note" maxlength="5000"></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-arrow-left-right" aria-hidden="true"></i> Request swap</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel h-100">
            <h2 class="h5">Swap requests</h2>
            <?php if (!$swaps): ?>
                <?php partial('empty_state', ['icon' => 'bi-arrow-left-right', 'title' => 'No shift swaps', 'message' => 'Shift swap requests will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Shift swap requests',
                    'rows' => $swaps,
                    'columns' => [
                        ['label' => 'Requester', 'key' => 'requester_name'],
                        ['label' => 'Shift', 'render' => static fn ($row) => e($row['starts_at']) . ' to ' . e($row['ends_at'])],
                        ['label' => 'Shift review', 'render' => static function ($row) use ($manage) {
                            $minutes = \App\Services\ShiftReview::minutes($row['starts_at'], $row['ends_at']);
                            $text = intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
                            if (substr($row['starts_at'], 0, 10) !== substr($row['ends_at'], 0, 10)) {
                                $text .= ' · overnight';
                            }
                            if ($manage) {
                                $cost = \App\Services\ShiftReview::cost($row);
                                $text .= $cost === null ? ' · No fixed rate' : ' · ' . $row['hourly_amount'] . '/h × ' . $row['multiplier'] . ' · estimated cost ' . number_format($cost, 2) . ' (unchanged on swap)';
                                if ($row['status'] === 'pending' && $row['overlap_found']) {
                                    $text .= ' · Shift conflict';
                                }
                            }
                            return e($text);
                        }],
                        ['label' => 'Target', 'render' => static fn ($row) => e($row['target_name'] ?: 'Open')],
                        ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
                        ['label' => '', 'srLabel' => 'Decide swap', 'class' => 'text-end', 'render' => function ($row) use ($manage) {
                            if (!$manage || $row['status'] !== 'pending') return '';
                            return '<form method="post" action="' . e(url('scheduling/swaps/decide')) . '" class="d-inline-flex gap-1">' . csrf_field()
                                . '<input type="hidden" name="id" value="' . e($row['id']) . '">'
                                . '<button class="btn btn-sm btn-outline-success" name="decision" value="approved" ' . ($row['target_employee_id'] && !$row['overlap_found'] ? '' : 'disabled title="Choose an available employee"') . '>Approve</button>'
                                . '<button class="btn btn-sm btn-outline-danger" name="decision" value="rejected">Reject</button></form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h2 class="h5">Log time</h2>
            <form method="post" action="<?= url('scheduling/time') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <?php if ($manage): ?><div><label class="form-label" for="time-employee">Employee</label><select class="form-select" id="time-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div><label class="form-label" for="time-project">Project <span class="text-secondary">(optional)</span></label><select class="form-select" id="time-project" name="work_project_id"><option value="">No project</option><?php foreach ($projects as $project): if ($project['status'] !== 'active') continue; ?><option value="<?= e($project['id']) ?>"><?= e($project['name']) ?><?= $project['code'] ? ' (' . e($project['code']) . ')' : '' ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="time-start">Started</label><input class="form-control" id="time-start" type="datetime-local" name="started_at" required></div>
                <div><label class="form-label" for="time-end">Ended</label><input class="form-control" id="time-end" type="datetime-local" name="ended_at" required></div>
                <div><label class="form-label" for="time-note">Note <span class="text-secondary">(optional)</span></label><input class="form-control" id="time-note" name="note" maxlength="500"></div>
                <button class="btn btn-primary"><i class="bi bi-clock" aria-hidden="true"></i> Save time entry</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <h2 class="h5">Timesheets</h2>
            <?php if (!$entries): ?>
                <?php partial('empty_state', ['icon' => 'bi-clock-history', 'title' => 'No time entries', 'message' => 'Manual and approved time entries will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Time entries',
                    'rows' => $entries,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Project', 'render' => static fn ($row) => e($row['project_name'] ?: 'No project')],
                        ['label' => 'Date', 'key' => 'work_date'],
                        ['label' => 'Period', 'render' => static fn ($row) => e(substr($row['started_at'], 11, 5)) . ' to ' . e(substr($row['ended_at'], 11, 5))],
                        ['label' => 'Hours', 'render' => static fn ($row) => e(number_format($row['total_minutes'] / 60, 2))],
                        ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
                        ['label' => '', 'srLabel' => 'Decide time entry', 'class' => 'text-end', 'render' => function ($row) use ($manage) {
                            if (!$manage || $row['status'] !== 'submitted') return '';
                            return '<form method="post" action="' . e(url('scheduling/time/decide')) . '" class="d-inline-flex gap-1">' . csrf_field()
                                . '<input type="hidden" name="id" value="' . e($row['id']) . '"><button class="btn btn-sm btn-outline-success" name="status" value="approved">Approve</button><button class="btn btn-sm btn-outline-danger" name="status" value="rejected">Reject</button></form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
