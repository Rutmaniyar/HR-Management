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
            <h2 class="h5">Account Information</h2>
            <form method="post" action="<?= url('profile') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-6"><label class="form-label">Name</label><input class="form-control" name="name" value="<?= e($user['name']) ?>" required></div>
                <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="<?= e($user['email']) ?>" required></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save Profile</button></div>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Change Password</h2>
            <form method="post" action="<?= url('profile/password') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-12"><label class="form-label">Current password</label><input class="form-control" type="password" name="current_password" required></div>
                <div class="col-md-6"><label class="form-label">New password</label><input class="form-control" type="password" name="password" required></div>
                <div class="col-md-6"><label class="form-label">Confirm password</label><input class="form-control" type="password" name="password_confirmation" required></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-shield-lock" aria-hidden="true"></i> Update</button></div>
            </form>
        </section>
    </div>
</div>
