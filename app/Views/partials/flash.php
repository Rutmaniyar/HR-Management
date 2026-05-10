<?php foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning'] as $key => $type): ?>
    <?php if ($message = flash($key)): ?>
        <div class="alert alert-<?= $type ?> alert-dismissible fade show" role="alert">
            <?= e($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
<?php endforeach; ?>
