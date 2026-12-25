<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h1 class="h4 mb-1"><?= e($user['name']) ?></h1>
            <p class="text-secondary mb-0"><?= e($user['email']) ?></p>
            <p class="text-secondary mt-3 mb-0">Employee #<?= e($user['employee_number'] ?? 'N/A') ?></p>
            <?php if (!empty($user['employee_id'])): ?>
                <a class="btn btn-outline-primary mt-3" href="<?= url(can('manage_employees') ? 'employees/' . $user['employee_id'] : 'self-service') ?>"><i class="bi bi-person-lines-fill" aria-hidden="true"></i> Employee record</a>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel mb-4">
            <?php if ($codes): ?>
                <div class="alert alert-warning" role="status">
                    <h2 class="h5">Save your recovery codes</h2>
                    <p>Each replaces one authenticator code. Store them securely before leaving this page. These codes appear only once and replace all previous codes.</p>
                    <ul class="list-unstyled row">
                        <?php foreach ($codes as $item): ?>
                            <li class="col-md-6"><code><?= e($item) ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <h2 class="h5">Display name</h2>
            <form method="post" action="<?= url('profile') ?>" class="vstack gap-2">
                <?= csrf_field() ?>
                <label for="display-name">How you appear in OpenHR</label>
                <input class="form-control" id="display-name" name="name" autocomplete="nickname" maxlength="160" value="<?= e($user['name']) ?>" required>
                <p class="form-text">Ask HR to update your legal name or work email. They stay separate from your account details.</p>
                <div><button class="btn btn-primary">Save display name</button></div>
            </form>
        </section>
        <?php foreach (['email', 'setup'] as $kind): ?>
            <section class="panel mb-4">
                <h2 class="h5"><?= $kind === 'email' ? 'Sign-in email' : 'Two-step verification' ?></h2>
                <form class="vstack gap-2" method="post" action="<?= url('profile/security') ?>">
                    <?= csrf_field() ?>
                    <?php if ($kind === 'email' && $pending): ?>
                        <p>Confirm both mailboxes within 15 minutes on this device. Changing your sign-in address ends other sessions.</p>
                        <?php foreach (['old_code' => $user['email'], 'new_code' => $pending] as $field => $address): ?>
                            <label for="<?= e($field) ?>">Code sent to <?= e($address) ?></label>
                            <input class="form-control" id="<?= e($field) ?>" name="<?= e($field) ?>" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="12" required>
                        <?php endforeach; ?>
                        <div>
                            <button name="action" value="confirm_email" class="btn btn-primary">Confirm email change</button>
                            <button name="action" value="cancel_email" class="btn btn-link" formnovalidate>Cancel change</button>
                        </div>
                    <?php elseif ($kind === 'setup' && $setupKey): ?>
                        <p>In your authenticator app, add a time-based account for <?= e($user['email']) ?> with this setup key. Keep it private. Enter the generated code here within ten minutes.</p>
                        <code class="text-break"><?= e($setupKey) ?></code>
                        <label for="setup-code">New authenticator code</label>
                        <input class="form-control" id="setup-code" name="code" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" required>
                        <div>
                            <button name="action" value="enable" class="btn btn-primary">Verify authenticator</button>
                            <button name="action" value="cancel_setup" class="btn btn-link" formnovalidate>Cancel setup</button>
                        </div>
                    <?php else: ?>
                        <?php if ($kind === 'email'): ?>
                            <p>We will send a code to each address. If you cannot access your current mailbox, contact your administrator.</p>
                            <label for="new-email">New sign-in email</label>
                            <input class="form-control" type="email" name="new_email" id="new-email" autocomplete="email" maxlength="190" required>
                        <?php else: ?>
                            <p><?= $factor ? 'Enabled. Replacing your app invalidates previous recovery codes.' : 'Use an authenticator app at sign-in. Recommended especially for administrators, HR and payroll.' ?></p>
                        <?php endif; ?>
                        <label for="<?= e($kind) ?>-password">Current password</label>
                        <input class="form-control" type="password" name="current_password" id="<?= e($kind) ?>-password" autocomplete="current-password" required>
                        <?php if ($factor): ?>
                            <label for="<?= e($kind) ?>-code">Current authenticator or recovery code</label>
                            <input class="form-control" id="<?= e($kind) ?>-code" name="code" autocomplete="one-time-code" required>
                        <?php endif; ?>
                        <div><button name="action" value="<?= e($kind) ?>" class="btn btn-outline-primary"><?= $kind === 'email' ? 'Send verification codes' : ($factor ? 'Replace authenticator' : 'Set up authenticator') ?></button></div>
                    <?php endif; ?>
                </form>
            </section>
        <?php endforeach; ?>
        <section class="panel">
            <h2 class="h5">Change password</h2>
            <form method="post" action="<?= url('profile/password') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-12"><label class="form-label" for="auth-current_password">Current password</label><input id="auth-current_password" class="form-control" type="password" name="current_password" autocomplete="current-password" required></div>
                <div class="col-md-6"><label class="form-label" for="auth-password">New password</label><input id="auth-password" class="form-control" type="password" name="password" autocomplete="new-password" aria-describedby="profile-password-help" required></div>
                <div class="col-md-6"><label class="form-label" for="auth-password_confirmation">Confirm new password</label><input id="auth-password_confirmation" class="form-control" type="password" name="password_confirmation" autocomplete="new-password" required></div>
                <div class="col-12"><div class="form-text" id="profile-password-help">Use a passphrase of 15+ characters or 10+ characters with uppercase, lowercase, a number and a symbol. Maximum 72 bytes.</div></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-shield-lock" aria-hidden="true"></i> Change password</button></div>
            </form>
        </section>
    </div>
</div>
