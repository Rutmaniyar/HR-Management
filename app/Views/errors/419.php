<section class="text-center py-5">
    <h1 class="h3">Form expired</h1>
    <p class="text-secondary">This form was open too long or was already submitted. Return to the previous page, review your entries, and try again.</p>
    <a class="btn btn-primary" href="<?= url(current_user() ? 'dashboard' : 'login') ?>"><?= current_user() ? 'Return to dashboard' : 'Sign in' ?></a>
</section>
