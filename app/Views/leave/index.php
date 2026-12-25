<?php
$leaveOld = is_array($_SESSION['_leave_old'] ?? null) ? $_SESSION['_leave_old'] : [];
$leaveTypeOld = is_array($_SESSION['_leave_type_old'] ?? null) ? $_SESSION['_leave_type_old'] : [];
$admin = \App\Core\Auth::hasRole('company_admin');
partial('page_header', ['title' => 'Leave', 'subtitle' => 'Request time off, review decisions, and track remaining leave']);
?>

<div class="alert alert-light border mb-4"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Annual leave allowances are created automatically from active leave types. Approved sick leave also feeds the sickness trigger dashboard.</div>

<?php if ($all): ?>
<section class="panel mb-4" id="new-leave-type">
    <h2 class="h5">Add leave type</h2>
    <p class="text-secondary">Set its annual allowance and rules before employees can request it.</p>
    <form method="post" action="<?= url('leave/types') ?>" class="row g-3 align-items-end">
        <?= csrf_field() ?>
        <div class="col-md-4"><label class="form-label" for="leave-type-name">Name</label><input class="form-control" id="leave-type-name" name="name" maxlength="120" value="<?= e($leaveTypeOld['name'] ?? '') ?>" required></div>
        <div class="col-md-3"><label class="form-label" for="leave-type-code">Code (optional)</label><input class="form-control" id="leave-type-code" name="code" maxlength="40" pattern="[A-Za-z0-9_-]+" value="<?= e($leaveTypeOld['code'] ?? '') ?>"></div>
        <div class="col-md-2"><label class="form-label" for="leave-type-days">Annual days</label><input class="form-control" id="leave-type-days" type="number" name="annual_days" min="0" max="366" step="0.01" value="<?= e($leaveTypeOld['annual_days'] ?? '0') ?>" required></div>
        <div class="col-md-3 d-flex flex-column gap-2"><label class="form-check"><input class="form-check-input" type="checkbox" name="paid" value="1" <?= !isset($leaveTypeOld['paid']) || $leaveTypeOld['paid'] ? 'checked' : '' ?>> <span class="form-check-label">Paid leave</span></label></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add leave type</button></div>
    </form>
</section>
<section class="panel mb-4">
    <details>
        <summary class="h5 mb-0">Holiday approval automation</summary>
        <p class="text-secondary mt-3">Requests within both limits are approved immediately. The annual threshold applies separately to each calendar year. All other requests go to the assigned manager, then HR. Leave fields blank to disable automation.</p>
        <div class="vstack gap-3">
            <?php foreach ($leaveTypes as $type): ?>
            <form method="post" action="<?= url('leave/automation') ?>" class="row g-3 align-items-end border-top pt-3">
                <?= csrf_field() ?><input type="hidden" name="leave_type_id" value="<?= e($type['id']) ?>">
                <div class="col-md-4"><strong><?= e($type['name']) ?></strong><div class="small text-secondary"><?= $type['auto_approve_max_days'] === null ? 'Manual approval' : 'Automatic approval active' ?></div></div>
                <div class="col-md-3"><label class="form-label" for="auto-max-<?= e($type['id']) ?>">Maximum days per request</label><input class="form-control" id="auto-max-<?= e($type['id']) ?>" type="number" name="auto_approve_max_days" min="0.01" max="366" step="0.01" value="<?= e($type['auto_approve_max_days']) ?>"></div>
                <div class="col-md-3"><label class="form-label" for="auto-limit-<?= e($type['id']) ?>">Annual threshold</label><input class="form-control" id="auto-limit-<?= e($type['id']) ?>" type="number" name="auto_approve_annual_limit" min="0.01" max="9999.99" step="0.01" value="<?= e($type['auto_approve_annual_limit']) ?>"></div>
                <div class="col-md-2"><button class="btn btn-outline-primary w-100">Save rule</button></div>
            </form>
            <?php endforeach; ?>
        </div>
    </details>
</section>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h2 class="h5">Request leave</h2>
            <form method="post" action="<?= url('leave/request') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <?php if ($all): ?><div><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (string) ($leaveOld['employee_id'] ?? '') === (string) $employee['id'] ? 'selected' : '' ?>><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div><label class="form-label">Leave type</label><select class="form-select" name="leave_type_id"><?php foreach ($leaveTypes as $type): ?><option value="<?= e($type['id']) ?>" <?= (string) ($leaveOld['leave_type_id'] ?? '') === (string) $type['id'] ? 'selected' : '' ?>><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
                <div class="row g-2"><div class="col"><label class="form-label">Start date</label><input class="form-control" type="date" name="start_date" value="<?= e($leaveOld['start_date'] ?? '') ?>" required></div><div class="col"><label class="form-label">End date</label><input class="form-control" type="date" name="end_date" value="<?= e($leaveOld['end_date'] ?? '') ?>" required></div></div>
                <div class="form-text">Up to 366 calendar days. Dates crossing New Year use each year's leave balance.</div>
                <div><label class="form-label">Reason <span class="text-secondary">(optional)</span></label><textarea class="form-control" name="reason" maxlength="2000"><?= e($leaveOld['reason'] ?? '') ?></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Submit leave request</button>
            </form>
        </section>
        <section class="panel mt-4">
            <h2 class="h5">My leave balances</h2>
            <?php foreach ($balances as $balance): ?>
                <?php $remainingDays = (float) $balance['allocated_days'] - (float) $balance['used_days']; ?>
                <div class="d-flex justify-content-between border-bottom py-2"><span><?= e($balance['name']) ?> (<?= e(substr($balance['period_start'], 0, 4)) ?>)</span><strong><?= e(rtrim(rtrim(number_format($remainingDays, 2), '0'), '.')) ?> <?= abs($remainingDays) === 1.0 ? 'day' : 'days' ?></strong></div>
            <?php endforeach; ?>
            <?php if (!$balances): ?><?php partial('empty_state', ['icon' => 'bi-calendar2-week', 'title' => 'No leave balance yet', 'message' => 'Leave allocations will appear here after HR creates them.']); ?><?php endif; ?>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <h2 class="h5 leave-anchor" id="requests">Requests</h2>
            <?php if (!$requests): ?>
                <?php partial('empty_state', ['icon' => 'bi-calendar2-check', 'title' => 'No leave requests', 'message' => $all ? 'Requests will appear here after employees submit them.' : 'Your submitted requests and their decisions will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Leave requests',
                    'rows' => $requests,
                    'columns' => [
                        ['label' => 'Employee', 'render' => static fn ($request) => '<span id="request-' . (int) $request['id'] . '" class="leave-anchor">' . e($request['legal_name']) . '</span>'],
                        ['label' => 'Type', 'key' => 'leave_type'],
                        ['label' => 'Dates', 'render' => fn ($request) => e($request['start_date']) . ' to ' . e($request['end_date'])
                            . ($request['current_manager_id'] && $request['others_away'] !== null
                                && (can('manage_leave') || (int) $request['current_manager_id'] === (int) (current_user()['employee_id'] ?? 0))
                                ? '<small class="d-block text-secondary">Others on approved leave in this team &middot; ' . (int) $request['others_away'] . '</small>' : '')],
                        ['label' => 'Days', 'key' => 'total_days'],
                        ['label' => 'Status', 'render' => fn ($request) => '<span class="badge text-bg-light border">' . e(ucwords(str_replace('_', ' ', $request['status']))) . '</span>'],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => function ($request) use ($admin) {
                            $managerId = (int) (current_user()['employee_id'] ?? 0);
                            $managerStage = $request['status'] === 'pending_manager' && ($admin || ($managerId > 0 && (int) ($request['current_manager_id'] ?? 0) === $managerId));
                            $hrStage = $request['status'] === 'pending_hr' && can('manage_leave');
                            if (!can('approve_leave') || (!$managerStage && !$hrStage)) {
                                return '';
                            }
                            return '<form method="post" action="' . e(url('leave/approve')) . '" class="d-inline-flex flex-wrap gap-1">'
                                . csrf_field()
                                . '<input type="hidden" name="id" value="' . e($request['id']) . '">'
                                . '<button class="btn btn-sm btn-outline-success" name="decision" value="approve" data-confirm="' . ($managerStage ? 'Send leave for ' . e($request['legal_name']) . ' to HR review?' : 'Approve leave for ' . e($request['legal_name']) . '? This will update their leave balance.') . '"><i class="bi bi-check2" aria-hidden="true"></i> ' . ($managerStage ? 'Send to HR' : 'Approve leave') . '</button>'
                                . '<button class="btn btn-sm btn-outline-danger" name="decision" value="reject" data-confirm="Reject leave for ' . e($request['legal_name']) . '? This will close the request."><i class="bi bi-x" aria-hidden="true"></i> Reject</button>'
                                . '</form>';
                        }],
                    ],
                ]); ?>
                <?php if ($pages > 1): ?>
                    <nav class="d-flex flex-wrap align-items-center gap-2 mt-3" aria-label="Leave request pages">
                        <?php if ($page > 1): ?><a class="btn btn-outline-primary" href="<?= e(url('leave?page=' . ($page - 1) . '#requests')) ?>">Previous</a><?php endif; ?>
                        <span aria-current="page">Page <?= $page ?> of <?= $pages ?></span>
                        <?php if ($page < $pages): ?><a class="btn btn-outline-primary" href="<?= e(url('leave?page=' . ($page + 1) . '#requests')) ?>">Next</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php unset($_SESSION['_leave_old'], $_SESSION['_leave_type_old']); ?>
