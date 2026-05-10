<div class="page-header">
    <div>
        <?php if (!empty($eyebrow)): ?><div class="page-eyebrow"><?= e($eyebrow) ?></div><?php endif; ?>
        <h1 class="h3 mb-1"><?= e($title ?? '') ?></h1>
        <?php if (!empty($subtitle)): ?><p class="text-secondary mb-0"><?= e($subtitle) ?></p><?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?>
        <div class="page-actions"><?= $actions ?></div>
    <?php endif; ?>
</div>
