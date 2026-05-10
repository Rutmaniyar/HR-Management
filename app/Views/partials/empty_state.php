<div class="empty-state <?= e($class ?? '') ?>">
    <div class="empty-state-icon"><i class="bi <?= e($icon ?? 'bi-inbox') ?>" aria-hidden="true"></i></div>
    <div>
        <h2 class="h5 mb-1"><?= e($title ?? 'Nothing here yet') ?></h2>
        <?php if (!empty($message)): ?><p class="text-secondary mb-0"><?= e($message) ?></p><?php endif; ?>
    </div>
    <?php if (!empty($actionHtml)): ?>
        <div><?= $actionHtml ?></div>
    <?php elseif (!empty($actionUrl) && !empty($actionLabel)): ?>
        <a class="btn btn-primary" href="<?= e($actionUrl) ?>"><?= e($actionLabel) ?></a>
    <?php endif; ?>
</div>
