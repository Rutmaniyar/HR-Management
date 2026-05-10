<?php ob_start(); ?>
    <?php if (!empty($user['employee_id']) && can('clock_attendance')): ?>
        <div class="d-flex gap-2">
            <?php if ($openAttendance): ?>
                <form method="post" action="<?= url('attendance/clock-out') ?>"><?= csrf_field() ?><button class="btn btn-danger btn-lg"><i class="bi bi-stop-circle" aria-hidden="true"></i> Clock out</button></form>
            <?php else: ?>
                <form method="post" action="<?= url('attendance/clock-in') ?>" data-geo-form><?= csrf_field() ?><input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="location_accuracy"><button class="btn btn-success btn-lg"><i class="bi bi-play-circle" aria-hidden="true"></i> Clock in</button></form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php $dashboardActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Dashboard', 'subtitle' => date('l, d M Y'), 'actions' => $dashboardActions]); ?>

<div class="row g-3 mb-4">
    <?php foreach ([['Employees','employees','bi-people','primary'],['Clocked in','clocked_in','bi-clock','teal'],['Pending leave','pending_leave','bi-calendar2-check','amber'],['Pending expenses','pending_expenses','bi-receipt','rose'],['Expiring docs','expiring_documents','bi-file-earmark-medical','primary']] as $card): ?>
        <div class="col-6 col-lg">
            <?php partial('metric_card', ['label' => $card[0], 'value' => $stats[$card[1]], 'icon' => $card[2], 'tone' => $card[3]]); ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <section class="panel h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Notifications</h2>
                <a href="<?= url('notifications') ?>" class="btn btn-sm btn-outline-secondary" aria-label="View all notifications"><i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="list-group list-group-flush">
                <?php foreach ($notifications as $item): ?>
                    <div class="list-group-item px-0">
                        <strong><?= e($item['title']) ?></strong>
                        <div class="small text-secondary"><?= e($item['body']) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$notifications): ?><?php partial('empty_state', ['icon' => 'bi-bell', 'title' => 'No open notifications', 'message' => 'Document reminders, approvals, and system alerts will appear here.']); ?><?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-lg-7">
        <section class="panel h-100">
            <h2 class="h5 mb-3">Activity</h2>
            <div class="timeline">
                <?php foreach ($activity as $log): ?>
                    <div class="timeline-item">
                        <strong><?= e($log['action_type']) ?></strong>
                        <span><?= e($log['legal_name'] ?? 'System') ?></span>
                        <?php if ($log['field_name']): ?><div class="small text-secondary"><?= e($log['field_name']) ?>: <?= e($log['old_value'] ?? 'None') ?> -> <?= e($log['new_value'] ?? 'None') ?></div><?php endif; ?>
                        <time><?= e($log['created_at']) ?></time>
                    </div>
                <?php endforeach; ?>
                <?php if (!$activity): ?><?php partial('empty_state', ['icon' => 'bi-activity', 'title' => 'No activity yet', 'message' => 'Employee, attendance, document, and payroll changes will build this timeline.']); ?><?php endif; ?>
            </div>
        </section>
    </div>
</div>
