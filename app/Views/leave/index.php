<?php partial('page_header', ['title' => 'Leave', 'subtitle' => 'Requests, approvals, balances, and calendar-ready dates']); ?>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h2 class="h5">Request Leave</h2>
            <form method="post" action="<?= url('leave/request') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <?php if ($all): ?><div><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div><label class="form-label">Leave type</label><select class="form-select" name="leave_type_id"><?php foreach ($leaveTypes as $type): ?><option value="<?= e($type['id']) ?>"><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
                <div class="row g-2"><div class="col"><label class="form-label">Start</label><input class="form-control" type="date" name="start_date" required></div><div class="col"><label class="form-label">End</label><input class="form-control" type="date" name="end_date" required></div></div>
                <div><label class="form-label">Reason</label><textarea class="form-control" name="reason"></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Submit</button>
            </form>
        </section>
        <section class="panel mt-4">
            <h2 class="h5">My Balances</h2>
            <?php foreach ($balances as $balance): ?>
                <div class="d-flex justify-content-between border-bottom py-2"><span><?= e($balance['name']) ?></span><strong><?= e((string) ((float)$balance['allocated_days'] - (float)$balance['used_days'])) ?></strong></div>
            <?php endforeach; ?>
            <?php if (!$balances): ?><?php partial('empty_state', ['icon' => 'bi-calendar2-week', 'title' => 'No leave balance yet', 'message' => 'Leave allocations will appear here after HR creates them.']); ?><?php endif; ?>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <h2 class="h5">Requests</h2>
            <?php if (!$requests): ?>
                <?php partial('empty_state', ['icon' => 'bi-calendar2-check', 'title' => 'No leave requests', 'message' => 'Submit a leave request or seed demo data during installation to preview approvals.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Leave requests',
                    'rows' => $requests,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Type', 'key' => 'leave_type'],
                        ['label' => 'Dates', 'render' => fn ($request) => e($request['start_date']) . ' to ' . e($request['end_date'])],
                        ['label' => 'Days', 'key' => 'total_days'],
                        ['label' => 'Status', 'render' => fn ($request) => '<span class="badge text-bg-light border">' . e($request['status']) . '</span>'],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => function ($request) {
                            if (!can('approve_leave') || !str_starts_with($request['status'], 'pending')) {
                                return '';
                            }
                            return '<form method="post" action="' . e(url('leave/approve')) . '" class="d-inline-flex gap-1">'
                                . csrf_field()
                                . '<input type="hidden" name="id" value="' . e($request['id']) . '">'
                                . '<button class="btn btn-sm btn-outline-success" name="decision" value="approve" aria-label="Approve leave request for ' . e($request['legal_name']) . '"><i class="bi bi-check2" aria-hidden="true"></i></button>'
                                . '<button class="btn btn-sm btn-outline-danger" name="decision" value="reject" aria-label="Reject leave request for ' . e($request['legal_name']) . '"><i class="bi bi-x" aria-hidden="true"></i></button>'
                                . '</form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
