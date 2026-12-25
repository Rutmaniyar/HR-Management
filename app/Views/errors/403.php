<section class="text-center py-5">
    <h1 class="h3">Access denied</h1>
    <p class="text-secondary"><?= e($message ?? 'Your account does not have access to this page. Contact an administrator if you think this is a mistake.') ?></p>
    <a class="btn btn-primary" href="<?= url(current_user() ? 'dashboard' : 'login') ?>"><?= current_user() ? 'Return to dashboard' : 'Sign in' ?></a>
</section>
