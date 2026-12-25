<div class="auth-wrap">
    <section class="auth-panel">
        <h1 class="h4">Verify sign-in</h1>
        <form method="post" action="<?= url('login/verify') ?>" class="vstack gap-3">
            <?= csrf_field() ?>
            <label for="login-code">Authenticator or recovery code</label>
            <input class="form-control" type="text" name="code" id="login-code" aria-describedby="login-help" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="20" required>
            <p id="login-help">Enter a six-digit code from your app or one unused recovery code. This step expires after five minutes.</p>
            <button type="submit" class="btn btn-primary">Verify and sign in</button>
            <a href="<?= url('login') ?>">Back to sign in</a>
        </form>
    </section>
</div>
