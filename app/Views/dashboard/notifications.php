<?php partial('page_header', ['title' => 'Notifications', 'subtitle' => 'Review open alerts and document expiry reminders']); ?>
<nav class="d-flex gap-2 align-items-center flex-wrap mb-3" aria-label="Notification filters">
    <a class="btn btn-outline-primary" href="<?= url('notifications' . ($all ? '' : '?show=all')) ?>"><?= $all ? 'Only open notifications' : 'Include resolved notifications' ?></a>
    <?php foreach (['Previous' => $page - 1, 'Next' => $page + 1] as $text => $target): ?>
        <?php if ($target > 0 && ($target < $page || $more)): ?>
            <a class="btn btn-outline-secondary" href="<?= e(url('notifications?page=' . $target . ($all ? '&show=all' : ''))) ?>"><?= e($text) ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
<div class="row g-4">
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">General notifications</h2>
            <div class="list-group list-group-flush">
                <?php foreach ($items as $item): ?>
                    <div class="list-group-item px-0 d-flex justify-content-between gap-3">
                        <div><strong><?= e($item['title']) ?></strong><div class="text-secondary small"><?= e($item['body']) ?></div></div>
                        <?php if (!$item['resolved_at']): ?><form method="post" action="<?= url('notifications/resolve') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($item['id']) ?>"><button class="btn btn-sm btn-outline-success"><i class="bi bi-check2" aria-hidden="true"></i> Mark resolved</button></form><?php else: ?><span class="badge text-bg-light border">Resolved</span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$items): ?><?php partial('empty_state', ['icon' => 'bi-bell', 'title' => 'No notifications', 'message' => 'New approvals, reminders, and system alerts will appear here.']); ?><?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Document expiry reminders</h2>
            <div class="list-group list-group-flush">
                <?php foreach ($expiry as $item): ?>
                    <?php $reminderDays = (int) $item['remaining']; $dayLabel = abs($reminderDays) === 1 ? 'day' : 'days'; ?>
                    <div class="list-group-item px-0 d-flex justify-content-between gap-3">
                        <div><strong><?= e($item['legal_name']) ?></strong><div class="text-secondary small"><?= e($item['document_type']) ?> · <?= $reminderDays === 0 ? 'Expires today' : ($reminderDays > 0 ? 'Expires in ' . e((string) $reminderDays) . ' ' . $dayLabel : 'Expired ' . e((string) abs($reminderDays)) . ' ' . $dayLabel . ' ago') ?></div></div>
                        <?php if (can('manage_notifications')): ?><form method="post" action="<?= url('notifications/resolve') ?>"><?= csrf_field() ?><input type="hidden" name="type" value="expiry"><input type="hidden" name="id" value="<?= e($item['id']) ?>"><button class="btn btn-sm btn-outline-success"><i class="bi bi-check2" aria-hidden="true"></i> Mark resolved</button></form><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$expiry): ?><?php partial('empty_state', ['icon' => 'bi-file-earmark-check', 'title' => 'No open expiry reminders', 'message' => 'Documents that are approaching expiry will appear here.']); ?><?php endif; ?>
            </div>
        </section>
    </div>
</div>
