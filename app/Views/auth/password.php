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
                    <h1 class="h4 mb-0">Reset your password</h1>
                    <p class="text-secondary mb-0">Enter your sign-in email and we’ll send a one-hour reset link if it matches an active account.</p>
                </div>
            </div>
            <form method="post" action="<?= url('password/forgot') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div>
                    <label class="form-label" for="auth-email">Sign-in email</label>
                    <input id="auth-email" class="form-control" type="email" name="email" autocomplete="username" required>
                </div>
                <button class="btn btn-primary">Send reset email</button>
                <a href="<?= url('login') ?>" class="small text-decoration-none">Back to sign in</a>
            </form>
        <?php else: ?>
            <div class="auth-brand mb-4">
                <?php if (!empty($companyLogoUrl)): ?>
                    <img class="app-brand-logo" src="<?= e($companyLogoUrl) ?>" alt="" aria-hidden="true">
                <?php else: ?>
                    <span class="app-brand-mark"><?= e($loginBrandInitials) ?></span>
                <?php endif; ?>
                <div>
                    <h1 class="h4 mb-0">Choose a new password</h1>
                    <p class="text-secondary mb-0">Use a passphrase of 15+ characters or 10+ characters with uppercase, lowercase, a number and a symbol. Maximum 72 bytes.</p>
                </div>
            </div>
            <form method="post" action="<?= url('password/reset') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <input type="hidden" name="email" value="<?= e($email ?? '') ?>">
                <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
                <div><label class="form-label" for="auth-password">New password</label><input id="auth-password" class="form-control" type="password" name="password" autocomplete="new-password" required></div>
                <div><label class="form-label" for="auth-password_confirmation">Confirm new password</label><input id="auth-password_confirmation" class="form-control" type="password" name="password_confirmation" autocomplete="new-password" required></div>
                <button class="btn btn-primary">Set new password</button>
            </form>
        <?php endif; ?>
    </section>
</div>
