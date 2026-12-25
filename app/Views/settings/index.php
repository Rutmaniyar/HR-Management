<?php
$systemMap = [];
foreach ($systemSettings as $setting) {
    $systemMap[$setting['setting_key']] = $setting['setting_value'];
}
$notificationMap = [];
foreach ($notificationSettings as $setting) {
    $notificationMap[$setting['setting_key']] = $setting['setting_value'];
}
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
<?php partial('page_header', ['title' => 'Settings', 'subtitle' => 'Manage company details, workplace rules, email delivery, appearance, and reference data']); ?>

<?php if (\App\Services\LicenseService::status() !== 'unmanaged'): ?>
    <p class="small">License <strong><?= e(\App\Services\LicenseService::status()) ?></strong>
        · Installation <?= e((string)getenv('OPENHR_LICENSE_ID')) ?>
        · Last verified <?= is_file(BASE_PATH . '/storage/license.json') ? gmdate('Y-m-d H:i', filemtime(BASE_PATH . '/storage/license.json')) . ' UTC' : 'Never' ?>
    </p>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Company details</h2>
            <form method="post" action="<?= url('settings/company') ?>" enctype="multipart/form-data" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-6"><label class="form-label">Company name</label><input class="form-control" name="company_name" value="<?= e($company['company_name'] ?? '') ?>" maxlength="190" required></div>
                <div class="col-md-6"><label class="form-label">Company email</label><input class="form-control" type="email" name="company_email" value="<?= e($company['company_email'] ?? '') ?>" maxlength="190" required></div>
                <div class="col-12"><label class="form-label" for="public-url">Public app URL</label><input class="form-control" id="public-url" type="url" name="public_url" value="<?= e($systemMap['public_url'] ?? '') ?>" maxlength="255" placeholder="https://your-domain.example/hr" required><div class="form-text">Used in password-reset links. Include any subdirectory and use HTTPS.</div></div>
                <div class="col-md-4"><label class="form-label">Country</label><select class="form-select" name="country" required><?= $renderOptions($countries, $company['country'] ?? 'United Kingdom', 'Select country') ?></select></div>
                <div class="col-md-4"><label class="form-label">Timezone</label><select class="form-select" name="timezone" required><?= $renderOptions($timezones, $company['timezone'] ?? 'Europe/London', 'Select timezone') ?></select></div>
                <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency" required><?= $renderOptions($currencies, $company['currency'] ?? 'GBP', 'Select currency') ?></select></div>
                <div class="col-md-6"><label class="form-label">Payroll country</label><select class="form-select" name="payroll_country"><?= $renderOptions($countries, $company['payroll_country'] ?? ($company['country'] ?? 'United Kingdom'), 'Select payroll country') ?></select></div>
                <div class="col-md-6"><label class="form-label">Tax mode</label><select class="form-select" name="payroll_tax_mode"><?= $renderOptions($payrollTaxModes, $company['payroll_tax_mode'] ?? 'manual', 'Select tax mode') ?></select></div>
                <div class="col-md-6"><label class="form-label">Company logo</label><input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp"><?php if (!empty($companyLogoUrl)): ?><div class="form-text"><a href="<?= e($companyLogoUrl) ?>" target="_blank" rel="noopener">Current logo</a></div><?php endif; ?></div>
                <div class="col-md-6"><label class="form-label">Favicon</label><input class="form-control" type="file" name="favicon" accept="image/png,image/jpeg,image/webp,image/x-icon,image/vnd.microsoft.icon"><?php if (!empty($companyFaviconUrl)): ?><div class="form-text"><a href="<?= e($companyFaviconUrl) ?>" target="_blank" rel="noopener">Current favicon</a></div><?php endif; ?></div>
                <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_company_name_login" value="1" <?= !isset($company['show_company_name_login']) || (int) $company['show_company_name_login'] === 1 ? 'checked' : '' ?>> <span class="form-check-label">Show company name on login screen</span></label></div>
                <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_company_name_app" value="1" <?= !isset($company['show_company_name_app']) || (int) $company['show_company_name_app'] === 1 ? 'checked' : '' ?>> <span class="form-check-label">Show company name after login</span></label></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save company settings</button></div>
            </form>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="panel">
            <h2 class="h5">Notifications and attendance</h2>
            <form method="post" action="<?= url('settings/notifications') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div>
                    <label class="form-label" for="document-expiry-intervals">Reminder days before document expiry</label>
                    <input class="form-control" id="document-expiry-intervals" name="settings[document_expiry_intervals]" value="<?= e($notificationMap['document_expiry_intervals'] ?? '90,60,30,7,0') ?>" pattern="\d{1,3}(,\d{1,3})*" required>
                    <div class="form-text">Enter days separated by commas with no spaces. Use 0 for the expiry date; for example, 90,30,7,0.</div>
                </div>
                <div>
                    <label class="form-label" for="document-expiry-repeat">Overdue reminder interval (days)</label>
                    <input class="form-control" id="document-expiry-repeat" type="number" min="0" max="365" name="settings[document_expiry_repeat_after]" value="<?= e($notificationMap['document_expiry_repeat_after'] ?? '7') ?>" required>
                    <div class="form-text">How often to repeat a reminder after a document has expired.</div>
                </div>
                <div>
                    <label class="form-label" for="email-document-expiry">Email document expiry reminders</label>
                    <select class="form-select" id="email-document-expiry" name="settings[email_document_expiry]" required>
                        <option value="1" <?= ($notificationMap['email_document_expiry'] ?? '1') === '1' ? 'selected' : '' ?>>Enabled</option>
                        <option value="0" <?= ($notificationMap['email_document_expiry'] ?? '1') === '0' ? 'selected' : '' ?>>Disabled</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="attendance-geolocation">Location when clocking in</label>
                    <select class="form-select" id="attendance-geolocation" name="system[attendance_geolocation]" required>
                        <?php foreach (['disabled' => 'Do not request location', 'optional' => 'Request location when available', 'required' => 'Require location'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($systemMap['attendance_geolocation'] ?? 'optional') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Required location prevents clock-in when the browser cannot provide a valid position.</div>
                </div>
                <div>
                    <label class="form-label" for="date-format">Date format</label>
                    <select class="form-select" id="date-format" name="system[date_format]" required>
                        <?php foreach (['Y-m-d' => '2026-09-25 (YYYY-MM-DD)', 'd/m/Y' => '25/09/2026 (DD/MM/YYYY)', 'm/d/Y' => '09/25/2026 (MM/DD/YYYY)', 'd-m-Y' => '25-09-2026 (DD-MM-YYYY)'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($systemMap['date_format'] ?? 'Y-m-d') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="default-currency">Default currency</label>
                    <select class="form-select" id="default-currency" name="system[default_currency]" required><?= $renderOptions($currencies, $systemMap['default_currency'] ?? 'GBP', 'Select currency') ?></select>
                </div>
                <div class="row g-2">
                    <div class="col"><label class="form-label" for="workday-start">Workday starts</label><input class="form-control" id="workday-start" type="time" name="system[workday_start]" value="<?= e($systemMap['workday_start'] ?? '09:00') ?>" required></div>
                    <div class="col"><label class="form-label" for="workday-end">Workday ends</label><input class="form-control" id="workday-end" type="time" name="system[workday_end]" value="<?= e($systemMap['workday_end'] ?? '17:00') ?>" required></div>
                </div>
                <button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save reminders and attendance</button>
            </form>
        </section>
    </div>
</div>

<section class="panel mt-4">
    <div class="row g-4 align-items-start">
        <div class="col-lg-4">
            <h2 class="h5">Outgoing email (SMTP)</h2>
            <p class="text-secondary mb-0">Configure outgoing email for password resets and notifications. The password is encrypted and is never displayed again.</p>
        </div>
        <div class="col-lg-8">
            <form method="post" action="<?= url('settings/smtp') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-8"><label class="form-label">SMTP host</label><input class="form-control" name="host" value="<?= e($smtp['host'] ?? '') ?>" maxlength="190" placeholder="mail.example.com" required></div>
                <div class="col-md-4"><label class="form-label">Port</label><input class="form-control" type="number" min="1" max="65535" name="port" value="<?= e((string) ($smtp['port'] ?? 587)) ?>" required></div>
                <div class="col-md-4"><label class="form-label">Encryption</label><select class="form-select" name="encryption"><?php foreach (['tls' => 'TLS / STARTTLS', 'ssl' => 'SSL', 'none' => 'None'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($smtp['encryption'] ?? 'tls') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-8"><label class="form-label">Username</label><input class="form-control" name="username" value="<?= e($smtp['username'] ?? '') ?>" maxlength="190" autocomplete="username"></div>
                <div class="col-md-6"><label class="form-label">Password</label><input class="form-control" type="password" name="password" autocomplete="new-password"><div class="form-text"><?= !empty($smtp['has_password']) ? 'A password is saved. Leave blank to keep it.' : 'Required when the SMTP server uses authentication.' ?></div></div>
                <div class="col-md-6"><label class="form-label">From email</label><input class="form-control" type="email" name="from_email" value="<?= e($smtp['from_email'] ?? '') ?>" required></div>
                <div class="col-md-6"><label class="form-label">From name</label><input class="form-control" name="from_name" value="<?= e($smtp['from_name'] ?? 'HR System') ?>" maxlength="190"></div>
                <div class="col-md-6"><label class="form-label">Test email recipient</label><input class="form-control" type="email" name="test_email" value="<?= e($smtpTestEmail ?? '') ?>"></div>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" name="action" value="save"><i class="bi bi-save" aria-hidden="true"></i> Save email settings</button>
                    <button class="btn btn-outline-primary" name="action" value="test"><i class="bi bi-send" aria-hidden="true"></i> Save and send test email</button>
                </div>
            </form>
        </div>
    </div>
</section>

<?php if (getenv('OPENHR_CONTAINER') === '1'): ?>
<section class="panel mt-4"><h2 class="h5">Software updates</h2><p>Deploy reviewed images through Coolify. Installed version <?= e(\App\Core\Config::get('version')) ?></p></section>
<?php else: ?>
<section class="panel mt-4">
    <div class="row g-4 align-items-start">
        <div class="col-lg-4">
            <h2 class="h5">Software updates</h2>
            <p class="text-secondary mb-2">Checks the latest published GitHub Release. Installation verifies the signature and checksum, backs up code and encrypts the database snapshot.</p>
            <?php if (empty($updateStatus['keys_configured'])): ?>
                <div class="alert alert-info">Checking for updates is available. To install one, configure the release public key and separate backup key on the server. See the release guide for setup.</div>
            <?php endif; ?>
            <div class="small text-secondary">
                Repository: <strong><?= e($updateStatus['repository'] ?? '') ?></strong><br>
                Channel: <strong><?= e(ucfirst($updateStatus['channel'] ?? 'stable')) ?></strong>
            </div>
        </div>
        <div class="col-lg-8">
            <?php if (!empty($updateStatus['error'])): ?>
                <div class="alert alert-warning" role="alert">
                    <strong>Update information is unavailable.</strong> Check the repository and network settings, then try again.
                    <details class="mt-2"><summary>Technical details</summary><code><?= e($updateStatus['error']) ?></code></details>
                </div>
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
                    <button class="btn btn-outline-primary"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Check for updates</button>
                    <?php if (!empty($updateStatus['checked_at'])): ?><span class="small text-secondary">Last checked <?= e($updateStatus['checked_at']) ?></span><?php endif; ?>
                </div>
            </form>

            <?php if (!empty($updateStatus['update_available']) && !empty($updateStatus['keys_configured'])): ?>
                <hr>
                <form method="post" action="<?= url('settings/update/apply') ?>" class="vstack gap-3">
                    <?= csrf_field() ?>
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="confirm_update" value="1" required>
                        <span class="form-check-label">Install <?= e($updateStatus['latest_tag'] ?? 'this release') ?>. I understand that migrations are forward-only and the site will be briefly unavailable.</span>
                    </label>
                    <div><button class="btn btn-primary"><i class="bi bi-cloud-download" aria-hidden="true"></i> Install update</button></div>
                </form>
            <?php endif; ?>

            <?php if (!empty($updateStatus['last_backup'])): ?>
                <div class="form-text mt-3">Last update backup: <?= e($updateStatus['last_backup']) ?></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="panel mt-4">
    <div class="row g-4 align-items-start">
        <div class="col-lg-4">
            <h2 class="h5">Appearance</h2>
            <p class="text-secondary mb-0">Choose the accent color and spacing used throughout the application.</p>
        </div>
        <div class="col-lg-8">
            <form method="post" action="<?= url('settings/theme') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-6">
                    <label class="form-label">Accent color</label>
                    <select class="form-select" name="theme_accent">
                        <?php foreach (['blue' => 'Blue', 'teal' => 'Teal', 'indigo' => 'Indigo', 'rose' => 'Rose', 'slate' => 'Slate'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($systemMap['theme_accent'] ?? 'blue') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Density</label>
                    <select class="form-select" name="theme_density">
                        <?php foreach (['comfortable' => 'Comfortable', 'compact' => 'Compact'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= ($systemMap['theme_density'] ?? 'comfortable') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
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
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-palette" aria-hidden="true"></i> Save appearance</button></div>
            </form>
        </div>
    </div>
</section>

<div class="row g-4 mt-1">
    <div class="col-lg-4">
        <section class="panel h-100" id="master-data">
            <h2 class="h5">Employee and document options</h2>
            <p class="text-secondary">Add reusable options for employee and document records.</p>
            <form method="post" action="<?= url('settings/master-data') ?>" class="vstack gap-3 mb-4">
                <?= csrf_field() ?>
                <div><label class="form-label">Record type</label><select class="form-select" name="type"><option value="department">Department</option><option value="branch">Branch</option><option value="designation">Designation</option><option value="document_type">Document type</option></select></div>
                <div><label class="form-label">Name</label><input class="form-control" name="name" maxlength="120" required></div>
                <div><label class="form-label">Code</label><input class="form-control" name="code" maxlength="40"></div>
                <div class="row g-2"><div class="col"><label class="form-label">City</label><input class="form-control" name="city" maxlength="100"></div><div class="col"><label class="form-label">Country</label><select class="form-select" name="country"><?= $renderOptions($countries, null, 'Select country') ?></select></div></div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="requires_expiry" value="1"> <span class="form-check-label">Requires an expiry date</span></label>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="is_sensitive" value="1" checked> <span class="form-check-label">Contains sensitive information</span></label>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add record</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <ul class="nav nav-pills mb-3" role="tablist" aria-label="Employee and document option lists">
                <li class="nav-item" role="presentation"><button class="nav-link active" id="departments-tab" data-bs-toggle="pill" data-bs-target="#departments" type="button" role="tab" aria-controls="departments" aria-selected="true">Departments</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="branches-tab" data-bs-toggle="pill" data-bs-target="#branches" type="button" role="tab" aria-controls="branches" aria-selected="false">Branches</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="designations-tab" data-bs-toggle="pill" data-bs-target="#designations" type="button" role="tab" aria-controls="designations" aria-selected="false">Designations</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" id="docTypes-tab" data-bs-toggle="pill" data-bs-target="#docTypes" type="button" role="tab" aria-controls="docTypes" aria-selected="false">Document types</button></li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="departments" role="tabpanel" aria-labelledby="departments-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($departments as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?> <span class="text-secondary small"><?= e($row['code']) ?></span></li><?php endforeach; ?></ul></div>
                <div class="tab-pane fade" id="branches" role="tabpanel" aria-labelledby="branches-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($branches as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?> <span class="text-secondary small"><?= e($row['city']) ?></span></li><?php endforeach; ?></ul></div>
                <div class="tab-pane fade" id="designations" role="tabpanel" aria-labelledby="designations-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($designations as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?></li><?php endforeach; ?></ul></div>
                <div class="tab-pane fade" id="docTypes" role="tabpanel" aria-labelledby="docTypes-tab" tabindex="0"><ul class="list-group list-group-flush"><?php foreach ($documentTypes as $row): ?><li class="list-group-item px-0"><?= e($row['name']) ?> <?php if ($row['requires_expiry']): ?><span class="badge text-bg-warning">Expiry required</span><?php endif; ?> <?php if ($row['is_sensitive']): ?><span class="badge text-bg-danger">Sensitive</span><?php endif; ?></li><?php endforeach; ?></ul></div>
            </div>
        </section>
    </div>
</div>
