<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">Notifications</h1>
</div>
<div class="row g-4">
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Dashboard Notifications</h2>
            <div class="list-group list-group-flush">
                <?php foreach ($items as $item): ?>
                    <div class="list-group-item px-0 d-flex justify-content-between gap-3">
                        <div><strong><?= e($item['title']) ?></strong><div class="text-secondary small"><?= e($item['body']) ?></div></div>
                        <?php if (!$item['resolved_at']): ?><form method="post" action="<?= url('notifications/resolve') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($item['id']) ?>"><button class="btn btn-sm btn-outline-success" aria-label="Resolve notification: <?= e($item['title']) ?>"><i class="bi bi-check2" aria-hidden="true"></i></button></form><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Document Expiry</h2>
            <div class="list-group list-group-flush">
                <?php foreach ($expiry as $item): ?>
                    <div class="list-group-item px-0 d-flex justify-content-between gap-3">
                        <div><strong><?= e($item['legal_name']) ?></strong><div class="text-secondary small"><?= e($item['document_type']) ?>, <?= e((string) $item['reminder_days']) ?> days</div></div>
                        <?php if (can('manage_notifications')): ?><form method="post" action="<?= url('notifications/resolve') ?>"><?= csrf_field() ?><input type="hidden" name="type" value="expiry"><input type="hidden" name="id" value="<?= e($item['id']) ?>"><button class="btn btn-sm btn-outline-success" aria-label="Resolve expiry reminder for <?= e($item['legal_name']) ?>"><i class="bi bi-check2" aria-hidden="true"></i></button></form><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>
