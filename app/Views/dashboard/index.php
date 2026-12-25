<?php ob_start(); ?>
    <?php if ($clockEnabled): ?>
        <div class="d-flex gap-2">
            <?php if ($openAttendance): ?>
                <form method="post" action="<?= url('attendance/clock-out') ?>"><?= csrf_field() ?><button class="btn btn-danger btn-lg"><i class="bi bi-stop-circle" aria-hidden="true"></i> Clock out</button></form>
            <?php else: ?>
                <form method="post" action="<?= url('attendance/clock-in') ?>" <?= ($geolocationMode ?? 'optional') !== 'disabled' ? 'data-geo-form="' . e($geolocationMode ?? 'optional') . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="location_accuracy"><button class="btn btn-success btn-lg"><i class="bi bi-play-circle" aria-hidden="true"></i> Clock in</button></form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php $dashboardActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Dashboard', 'subtitle' => date('l, d M Y'), 'actions' => $dashboardActions]); ?>

<?php if ($clockEnabled): ?>
    <p class="shift-state"><?php if ($openAttendance): ?>Clocked in at <strong><?= e(date('H:i', strtotime($openAttendance['clock_in_at']))) ?></strong>
    <?php else: ?>You are clocked out. <?= $geolocationMode === 'required' ? 'Location is required for this shift.' : ($geolocationMode === 'optional' ? 'Sharing your location is optional.' : '') ?><?php endif; ?></p>
<?php endif; ?>
<div class="day-grid">
    <?php foreach (['Review queue' => $tasks, 'My day' => $personal] as $heading => $links): ?>
        <?php if (!$links) continue; ?>
        <section class="panel">
            <h2 class="h5 mb-3"><?= e($heading) ?></h2>
            <?php foreach ($links as [$label, $detail, $path, $icon]): ?>
                <a class="day-link" href="<?= e(url($path)) ?>">
                    <i class="bi bi-<?= e($icon) ?>" aria-hidden="true"></i>
                    <span><strong><?= e($label) ?></strong><small><?= e($detail) ?></small></span>
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
<?php if ($lastBackup !== null): ?>
    <details class="panel mb-4">
        <summary>System health · <?= (int) $mail ?> pending emails · Backup history</summary>
        <p class="mt-3">Latest encrypted backup · <?= e($lastBackup) ?></p>
        <?php foreach ($health as $notice): ?><p><?= e($notice) ?></p><?php endforeach; ?>
        <?php if (!$jobs): ?><p>No scheduled jobs recorded yet.</p><?php endif; ?>
        <?php foreach ($jobs as $job): ?>
            <p><?= e(ucfirst(str_replace('_', ' ', $job['job']))) ?> · <?= e($job['failed_at'] ? 'Failed at ' . $job['failed_at'] : ($job['completed_at'] ?? 'Started ' . $job['started_at'])) ?></p>
        <?php endforeach; ?>
        <a href="<?= url('settings') ?>">Review settings and updates</a>
    </details>
<?php endif; ?>
<div class="row g-4 align-items-start">
    <div class="<?= $showActivityLogs ? 'col-lg-5' : 'col-12' ?>">
        <section class="panel">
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
    <?php if ($showActivityLogs): ?>
    <div class="col-lg-7">
        <section class="panel">
            <h2 class="h5 mb-3">Activity</h2>
            <div class="timeline">
                <?php foreach ($activity as $log): ?>
                    <div class="timeline-item">
                        <strong><?= e(ucwords(str_replace('_', ' ', $log['action_type']))) ?></strong>
                        <span><?= e($log['legal_name'] ?? 'System') ?></span>
                        <?php if ($log['field_name']): ?><div class="small text-secondary"><?= e(ucwords(str_replace('_', ' ', $log['field_name']))) ?></div><?php endif; ?>
                        <time><?= e($log['created_at']) ?></time>
                    </div>
                <?php endforeach; ?>
                <?php if (!$activity): ?><?php partial('empty_state', ['icon' => 'bi-activity', 'title' => 'No activity yet', 'message' => 'Employee, attendance, document, and payroll changes will build this timeline.']); ?><?php endif; ?>
            </div>
        </section>
    </div>
    <?php endif; ?>
</div>
