<section class="text-center py-5">
    <h1 class="h3">Something went wrong</h1>
    <p class="text-secondary">The request could not be completed. Try again, or contact an administrator if the problem continues.</p>
    <a class="btn btn-primary" href="<?= url(current_user() ? 'dashboard' : 'login') ?>"><?= current_user() ? 'Return to dashboard' : 'Sign in' ?></a>
</section>
