<section class="text-center py-5">
    <h1 class="h3">Page not found</h1>
    <p class="text-secondary"><?= e($message ?? 'The requested page may have moved, been removed, or never existed.') ?></p>
    <a class="btn btn-primary" href="<?= url(current_user() ? 'dashboard' : 'login') ?>"><?= current_user() ? 'Return to dashboard' : 'Sign in' ?></a>
</section>
