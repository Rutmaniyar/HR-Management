<?php
$themeMap = [];
foreach ($systemSettings as $setting) {
    $themeMap[$setting['setting_key']] = $setting['setting_value'];
}
$operationalSystemSettings = array_values(array_filter($systemSettings, fn ($setting) => !in_array($setting['setting_key'], ['theme_accent', 'theme_density'], true)));
$countries = $referenceData['countries'] ?? [];
$currencies = $referenceData['currencies'] ?? [];
$timezones = $referenceData['timezones'] ?? [];
$payrollTaxModes = $referenceData['payrollTaxModes'] ?? [];
$renderOptions = static function (array $options, ?string $selected, string $empty = 'Select'): string {
    $html = '<option value="">' . e($empty) . '</option>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . e((string) $value) . '" ' . ((string) $selected === (string) $value ? 'selected' : '') . '>' . e((string) $label) . '</option>';
    }
    return $html;
};
?>
<?php partial('page_header', ['title' => 'Settings', 'subtitle' => 'Company profile, branding, master data, notifications, attendance, theme, and payroll defaults']); ?>

<div class="row g-4">
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Company</h2>
            <form method="post" action="<?= url('settings/company') ?>" enctype="multipart/form-data" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-6"><label class="form-label">Name</label><input class="form-control" name="company_name" value="<?= e($company['company_name'] ?? '') ?>" required></div>
                <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="company_email" value="<?= e($company['company_email'] ?? '') ?>" required></div>
                <div class="col-md-4"><label class="form-label">Country</label><select class="form-select" name="country" required><?= $renderOptions($countries, $company['country'] ?? 'United Kingdom', 'Select country') ?></select></div>
                <div class="col-md-4"><label class="form-label">Timezone</label><select class="form-select" name="timezone" required><?= $renderOptions($timezones, $company['timezone'] ?? 'Europe/London', 'Select timezone') ?></select></div>
                <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency" required><?= $renderOptions($currencies, $company['currency'] ?? 'GBP', 'Select currency') ?></select></div>
                <div class="col-md-6"><label class="form-label">Payroll country</label><select class="form-select" name="payroll_country"><?= $renderOptions($countries, $company['payroll_country'] ?? ($company['country'] ?? 'United Kingdom'), 'Select payroll country') ?></select></div>
                <div class="col-md-6"><label class="form-label">Tax mode</label><select class="form-select" name="payroll_tax_mode"><?= $renderOptions($payrollTaxModes, $company['payroll_tax_mode'] ?? 'manual', 'Select tax mode') ?></select></div>
                <div class="col-md-6"><label class="form-label">Company logo</label><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp"><?php if (!empty($companyLogoUrl)): ?><div class="form-text"><a href="<?= e($companyLogoUrl) ?>" target="_blank" rel="noopener">Current logo</a></div><?php endif; ?></div>
                <div class="col-md-6"><label class="form-label">Favicon</label><input class="form-control" type="file" name="favicon" accept="image/png,image/jpeg,image/webp,image/x-icon,image/vnd.microsoft.icon"><?php if (!empty($companyFaviconUrl)): ?><div class="form-text"><a href="<?= e($companyFaviconUrl) ?>" target="_blank" rel="noopener">Current favicon</a></div><?php endif; ?></div>
                <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_company_name_login" value="1" <?= !isset($company['show_company_name_login']) || (int) $company['show_company_name_login'] === 1 ? 'checked' : '' ?>> <span class="form-check-label">Show company name on login screen</span></label></div>
                <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_company_name_app" value="1" <?= !isset($company['show_company_name_app']) || (int) $company['show_company_name_app'] === 1 ? 'checked' : '' ?>> <span class="form-check-label">Show company name after login</span></label></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save</button></div>
            </form>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Notification & Attendance Settings</h2>
            <form method="post" action="<?= url('settings/notifications') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <?php foreach ($notificationSettings as $setting): ?><div><label class="form-label"><?= e($setting['setting_key']) ?></label><input class="form-control" name="settings[<?= e($setting['setting_key']) ?>]" value="<?= e($setting['setting_value']) ?>"><div class="form-text"><?= e($setting['description']) ?></div></div><?php endforeach; ?>
                <?php foreach ($operationalSystemSettings as $setting): ?><div><label class="form-label"><?= e($setting['setting_key']) ?></label><input class="form-control" name="system[<?= e($setting['setting_key']) ?>]" value="<?= e($setting['setting_value']) ?>"></div><?php endforeach; ?>
                <button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save</button>
            </form>
        </section>
    </div>
</div>

<section class="panel mt-4">
    <div class="row g-4 align-items-start">
        <div class="col-lg-4">
            <h2 class="h5">Email / SMTP</h2>
            <p class="text-secondary mb-0">Configure outgoing email for password resets and notifications. The password is encrypted and is never displayed again.</p>
        </div>
        <div class="col-lg-8">
            <form method="post" action="<?= url('settings/smtp') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-8"><label class="form-label">SMTP host</label><input class="form-control" name="host" value="<?= e($smtp['host'] ?? '') ?>" placeholder="mail.example.com" required></div>
                <div class="col-md-4"><label class="form-label">Port</label><input class="form-control" type="number" min="1" max="65535" name="port" value="<?= e((string) ($smtp['port'] ?? 587)) ?>" required></div>
                <div class="col-md-4"><label class="form-label">Encryption</label><select class="form-select" name="encryption"><?php foreach (['tls' => 'TLS / STARTTLS', 'ssl' => 'SSL', 'none' => 'None'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($smtp['encryption'] ?? 'tls') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-8"><label class="form-label">Username</label><input class="form-control" name="username" value="<?= e($smtp['username'] ?? '') ?>" autocomplete="username"></div>
                <div class="col-md-6"><label class="form-label">Password</label><input class="form-control" type="password" name="password" autocomplete="new-password"><div class="form-text"><?= !empty($smtp['has_password']) ? 'A password is saved. Leave blank to keep it.' : 'Required when the SMTP server uses authentication.' ?></div></div>
                <div class="col-md-6"><label class="form-label">From email</label><input class="form-control" type="email" name="from_email" value="<?= e($smtp['from_email'] ?? '') ?>" required></div>
                <div class="col-md-6"><label class="form-label">From name</label><input class="form-control" name="from_name" value="<?= e($smtp['from_name'] ?? 'HR System') ?>"></div>
                <div class="col-md-6"><label class="form-label">Test recipient</label><input class="form-control" type="email" name="test_email" value="<?= e($smtpTestEmail ?? '') ?>"></div>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" name="action" value="save"><i class="bi bi-save" aria-hidden="true"></i> Save SMTP</button>
                    <button class="btn btn-outline-primary" name="action" value="test"><i class="bi bi-send" aria-hidden="true"></i> Save &amp; Send Test Email</button>
                </div>
            </form>
        </div>
    </div>
</section>

<section class="panel mt-4">
    <div class="row g-4 align-items-start">
        <div class="col-lg-4">
            <h2 class="h5">Software Updates</h2>
            <p class="text-secondary mb-2">Checks the latest published GitHub Release and installs its verified package after creating code and database backups.</p>
            <div class="small text-secondary">
                Repository: <strong><?= e($updateStatus['repository'] ?? '') ?></strong><br>
                Channel: <strong><?= e(ucfirst($updateStatus['channel'] ?? 'stable')) ?></strong>
            </div>
        </div>
        <div class="col-lg-8">
            <?php if (!empty($updateStatus['error'])): ?>
                <div class="alert alert-warning" role="alert"><?= e($updateStatus['error']) ?></div>
            <?php endif; ?>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100">
                        <div class="small text-secondary">Installed version</div>
                        <strong>v<?= e($updateStatus['current_version'] ?? '0.0.0') ?></strong>
                        <?php if (!empty($updateStatus['current_sha'])): ?><div><code><?= e(substr($updateStatus['current_sha'], 0, 12)) ?></code></div><?php endif; ?>
                        <?php if (!empty($updateStatus['applied_at'])): ?><div class="small text-secondary mt-1">Applied <?= e($updateStatus['applied_at']) ?></div><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100">
                        <div class="small text-secondary">Latest stable release</div>
                        <strong><?= e($updateStatus['latest_tag'] ?: 'Not checked') ?></strong>
                        <?php if (!empty($updateStatus['latest_sha'])): ?><div><code><?= e(substr($updateStatus['latest_sha'], 0, 12)) ?></code></div><?php endif; ?>
                        <?php if (!empty($updateStatus['latest_date'])): ?><div class="small text-secondary mt-1"><?= e($updateStatus['latest_date']) ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($updateStatus['latest_message'])): ?>
                <p><strong>Release:</strong> <?= e(strtok($updateStatus['latest_message'], "\r\n")) ?><?php if (!empty($updateStatus['latest_url'])): ?> <a href="<?= e($updateStatus['latest_url']) ?>" target="_blank" rel="noopener">View release</a><?php endif; ?></p>
            <?php endif; ?>

            <?php if (!empty($updateStatus['update_available'])): ?>
                <div class="alert alert-info" role="status"><strong>An update is available.</strong> Installing it will briefly place the application in maintenance mode.</div>
            <?php elseif (!empty($updateStatus['latest_version'])): ?>
                <div class="alert alert-success" role="status">The installed software matches the latest stable release.</div>
            <?php endif; ?>

            <form method="post" action="<?= url('settings/update/check') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-12">
                    <label class="form-label">GitHub access token <span class="text-secondary">(optional)</span></label>
                    <input class="form-control" type="password" name="github_token" autocomplete="new-password" placeholder="<?= !empty($updateStatus['token_saved']) ? 'Token saved - leave blank to keep it' : 'Only needed for higher API rate limits' ?>">
                    <div class="form-text">Public repository checks work without a token. If supplied, use a read-only token; it is encrypted and never displayed.</div>
                </div>
                <?php if (!empty($updateStatus['token_saved'])): ?>
                    <div class="col-12">
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" name="clear_token" value="1">
                            <span class="form-check-label">Remove the saved GitHub token</span>
                        </label>
                    </div>
                <?php endif; ?>
                <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
                    <button class="btn btn-outline-primary"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Check for Updates</button>
                    <?php if (!empty($updateStatus['checked_at'])): ?><span class="small text-secondary">Last checked <?= e($updateStatus['checked_at']) ?></span><?php endif; ?>
                </div>
            </form>

            <?php if (!empty($updateStatus['update_available'])): ?>
                <hr>
                <form method="post" action="<?= url('settings/update/apply') ?>" class="vstack gap-3">
                    <?= csrf_field() ?>
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="confirm_update" value="1" required>
                        <span class="form-check-label">Install <?= e($updateStatus['latest_tag'] ?? 'this release') ?>. I understand that migrations are forward-only and the site will be briefly unavailable.</span>
                    </label>
                    <div><button class="btn btn-primary"><i class="bi bi-cloud-download" aria-hidden="true"></i> Install Update</button></div>
                </form>
            <?php endif; ?>

            <?php if (!empty($updateStatus['last_backup'])): ?>
                <div class="form-text mt-3">Last update backup: <?= e($updateStatus['last_backup']) ?></div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="panel mt-4">
    <div class="row g-4 align-items-start">
        <div class="col-lg-4">
            <h2 class="h5">Theme</h2>
            <p class="text-secondary mb-0">Adjust the system accent and density without changing code or adding a frontend build step.</p>
        </div>
        <div class="col-lg-8">
            <form method="post" action="<?= url('settings/theme') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-6">
                    <label class="form-label">Accent color</label>
                    <select class="form-select" name="theme_accent">
                        <?php foreach (['blue' => 'Blue', 'teal' => 'Teal', 'indigo' => 'Indigo', 'rose' => 'Rose', 'slate' => 'Slate'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($themeMap['theme_accent'] ?? 'blue') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Density</label>
                    <select class="form-select" name="theme_density">
                        <?php foreach (['comfortable' => 'Comfortable', 'compact' => 'Compact'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($themeMap['theme_density'] ?? 'comfortable') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <div class="theme-preview" aria-hidden="true">
                        <span class="theme-swatch theme-swatch-blue"></span>
                        <span class="theme-swatch theme-swatch-teal"></span>
                        <span class="theme-swatch theme-swatch-indigo"></span>
                        <span class="theme-swatch theme-swatch-rose"></span>
                        <span class="theme-swatch theme-swatch-slate"></span>
                    </div>
                </div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-palette" aria-hidden="true"></i> Save Theme</button></div>
            </form>
        </div>
    </div>
</section>

<div class="row g-4 mt-1">
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Master Data</h2>
            <form method="post" action="<?= url('settings/master-data') ?>" class="vstack gap-3 mb-4">
                <?= csrf_field() ?>
                <div><label class="form-label">Type</label><select class="form-select" name="type"><option value="department">Department</option><option value="branch">Branch</option><option value="designation">Designation</option><option value="document_type">Document Type</option></select></div>
                <div><label class="form-label">Name</label><input class="form-control" name="name" required></div>
                <div><label class="form-label">Code</label><input class="form-control" name="code"></div>
                <div class="row g-2"><div class="col"><label class="form-label">City</label><input class="form-control" name="city"></div><div class="col"><label class="form-label">Country</label><select class="form-select" name="country"><?= $renderOptions($countries, null, 'Select country') ?></select></div></div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="requires_expiry" value="1"> <span class="form-check-label">Requires expiry</span></label>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="is_sensitive" value="1" checked> <span class="form-check-label">Sensitive</span></label>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <ul class="nav nav-pills mb-3" role="tablist" aria-label="Master data lists">
                <li class="nav-item" role="presentation"><button class="nav-link active" id="departments-tab" data-bs-toggle="pill" data-bs-target="#departments" type="button" role="tab" aria-controls="departments" aria-selected="true">Departments</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="branches-tab" data-bs-toggle="pill" data-bs-target="#branches" type="button" role="tab" aria-controls="branches" aria-selected="false">Branches</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="designations-tab" data-bs-toggle="pill" data-bs-target="#designations" type="button" role="tab" aria-controls="designations" aria-selected="false">Designations</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="docTypes-tab" data-bs-toggle="pill" data-bs-target="#docTypes" type="button" role="tab" aria-controls="docTypes" aria-selected="false">Document Types</button></li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="departments" role="tabpanel" aria-labelledby="departments-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($departments as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?> <span class="text-secondary small"><?= e($row['code']) ?></span></li><?php endforeach; ?></ul></div>
                <div class="tab-pane fade" id="branches" role="tabpanel" aria-labelledby="branches-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($branches as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?> <span class="text-secondary small"><?= e($row['city']) ?></span></li><?php endforeach; ?></ul></div>
                <div class="tab-pane fade" id="designations" role="tabpanel" aria-labelledby="designations-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($designations as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?></li><?php endforeach; ?></ul></div>
                <div class="tab-pane fade" id="docTypes" role="tabpanel" aria-labelledby="docTypes-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($documentTypes as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?> <?php if ($row['requires_expiry']): ?><span class="badge text-bg-warning">expiry</span><?php endif; ?> <?php if ($row['is_sensitive']): ?><span class="badge text-bg-danger">sensitive</span><?php endif; ?></li><?php endforeach; ?></ul></div>
            </div>
        </section>
    </div>
</div>
