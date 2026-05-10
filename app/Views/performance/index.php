<?php partial('page_header', ['title' => 'Performance', 'subtitle' => 'Goals, appraisal cycles, self-reviews, manager reviews, and ratings']); ?>

<div class="row g-4">
    <?php if ($all): ?>
    <div class="col-lg-4">
        <section class="panel mb-4">
            <h2 class="h5">New Goal</h2>
            <form method="post" action="<?= url('performance/goals') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label">Title</label><input class="form-control" name="title" required></div>
                <div><label class="form-label">Description</label><textarea class="form-control" name="description"></textarea></div>
                <div class="row g-2"><div class="col"><label class="form-label">Metric</label><input class="form-control" name="metric"></div><div class="col"><label class="form-label">Target</label><input class="form-control" name="target_value"></div></div>
                <div><label class="form-label">Due date</label><input class="form-control" type="date" name="due_date"></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add</button>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Appraisal Cycle</h2>
            <form method="post" action="<?= url('performance/cycles') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Name</label><input class="form-control" name="name" required></div>
                <div class="row g-2"><div class="col"><label class="form-label">Start</label><input class="form-control" type="date" name="start_date" required></div><div class="col"><label class="form-label">End</label><input class="form-control" type="date" name="end_date" required></div></div>
                <div><label class="form-label">Status</label><select class="form-select" name="status"><option>open</option><option>draft</option><option>review</option><option>closed</option></select></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create</button>
            </form>
        </section>
    </div>
    <?php endif; ?>
    <div class="<?= $all ? 'col-lg-8' : 'col-lg-12' ?>">
        <section class="panel mb-4">
            <h2 class="h5">Goals</h2>
            <?php if (!$goals): ?>
                <?php partial('empty_state', ['icon' => 'bi-graph-up-arrow', 'title' => 'No performance goals', 'message' => 'Create goals for employees or seed demo data during installation to preview performance workflows.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Performance goals',
                    'rows' => $goals,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Goal', 'render' => fn ($goal) => e($goal['title']) . '<div class="small text-secondary">' . e($goal['description']) . '</div>'],
                        ['label' => 'Metric', 'render' => fn ($goal) => e($goal['metric']) . ' ' . e($goal['target_value'])],
                        ['label' => 'Due', 'key' => 'due_date'],
                        ['label' => 'Status', 'key' => 'status'],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
        <section class="panel mb-4">
            <h2 class="h5">Self-Appraisal</h2>
            <form method="post" action="<?= url('performance/appraisals') ?>" class="row g-3">
                <?= csrf_field() ?>
                <?php if ($all): ?><div class="col-md-4"><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div class="col-md-4"><label class="form-label">Cycle</label><select class="form-select" name="appraisal_cycle_id" required><?php foreach ($cycles as $cycle): ?><option value="<?= e($cycle['id']) ?>"><?= e($cycle['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label">Rating</label><input class="form-control" name="rating" type="number" step="0.1" min="0" max="5"></div>
                <div class="col-12"><label class="form-label">Self review</label><textarea class="form-control" name="self_review" rows="4"></textarea></div>
                <?php if ($all): ?><div class="col-md-6"><label class="form-label">Manager review</label><textarea class="form-control" name="manager_review"></textarea></div><div class="col-md-6"><label class="form-label">HR review</label><textarea class="form-control" name="hr_review"></textarea></div><?php endif; ?>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save</button></div>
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
                        ['label' => 'Status', 'key' => 'status'],
                        ['label' => 'Updated', 'key' => 'updated_at'],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
