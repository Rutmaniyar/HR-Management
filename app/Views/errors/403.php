<section class="text-center py-5">
    <h1 class="h3">Access denied</h1>
    <p class="text-secondary">Required permission: <?= e($permission ?? 'unknown') ?></p>
    <a class="btn btn-primary" href="<?= url('dashboard') ?>">Dashboard</a>
</section>
