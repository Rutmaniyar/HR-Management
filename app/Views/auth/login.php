<div class="auth-wrap">
    <section class="auth-panel">
        <div class="auth-brand mb-4">
            <?php if (!empty($companyLogoUrl)): ?>
                <img class="app-brand-logo" src="<?= e($companyLogoUrl) ?>" alt="" aria-hidden="true">
            <?php else: ?>
                <span class="app-brand-mark"><?= e($loginBrandInitials) ?></span>
            <?php endif; ?>
            <div>
                <h1 class="h3 mb-0"><?= e($loginBrandName) ?></h1>
                <p class="text-secondary mb-0"><?= e($loginBrandName === $softwareName ? 'Sign in to continue' : $softwareName) ?></p>
            </div>
        </div>
        <form method="post" action="<?= url('login') ?>" class="vstack gap-3">
            <?= csrf_field() ?>
            <div>
                <label class="form-label" for="auth-email">Email</label>
                <input id="auth-email" class="form-control form-control-lg" type="email" name="email" autocomplete="username" required autofocus>
            </div>
            <div>
                <label class="form-label" for="auth-password">Password</label>
                <input id="auth-password" class="form-control form-control-lg" type="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary btn-lg"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Sign in</button>
            <a class="small text-decoration-none" href="<?= url('password/forgot') ?>">Forgot password?</a>
        </form>
    </section>
</div>
