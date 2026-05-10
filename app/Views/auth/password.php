<div class="auth-wrap">
    <section class="auth-panel">
        <?php if (($mode ?? 'forgot') === 'forgot'): ?>
            <div class="auth-brand mb-4">
                <?php if (!empty($companyLogoUrl)): ?>
                    <img class="app-brand-logo" src="<?= e($companyLogoUrl) ?>" alt="" aria-hidden="true">
                <?php else: ?>
                    <span class="app-brand-mark"><?= e($loginBrandInitials) ?></span>
                <?php endif; ?>
                <div>
                    <h1 class="h4 mb-0">Password Reset</h1>
                    <p class="text-secondary mb-0"><?= e($loginBrandName) ?></p>
                </div>
            </div>
            <form method="post" action="<?= url('password/forgot') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div>
                    <label class="form-label">Email</label>
                    <input class="form-control" type="email" name="email" required>
                </div>
                <button class="btn btn-primary">Create reset link</button>
                <a href="<?= url('login') ?>" class="small text-decoration-none">Back to login</a>
            </form>
        <?php else: ?>
            <div class="auth-brand mb-4">
                <?php if (!empty($companyLogoUrl)): ?>
                    <img class="app-brand-logo" src="<?= e($companyLogoUrl) ?>" alt="" aria-hidden="true">
                <?php else: ?>
                    <span class="app-brand-mark"><?= e($loginBrandInitials) ?></span>
                <?php endif; ?>
                <div>
                    <h1 class="h4 mb-0">Set New Password</h1>
                    <p class="text-secondary mb-0"><?= e($loginBrandName) ?></p>
                </div>
            </div>
            <form method="post" action="<?= url('password/reset') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <input type="hidden" name="email" value="<?= e($email ?? '') ?>">
                <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
                <div><label class="form-label">New password</label><input class="form-control" type="password" name="password" required></div>
                <div><label class="form-label">Confirm password</label><input class="form-control" type="password" name="password_confirmation" required></div>
                <button class="btn btn-primary">Update password</button>
            </form>
        <?php endif; ?>
    </section>
</div>
