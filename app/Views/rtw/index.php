<?php
$statusLabels = [
    'queued' => 'Queued', 'processing' => 'Checking', 'accepted' => 'Accepted', 'rejected' => 'Rejected',
    'not_found' => 'Code not found', 'expired' => 'Code expired', 'needs_attention' => 'Needs HR review',
    'manual_recorded' => 'Manual evidence recorded', 'superseded' => 'Replaced by newer code',
];
$statusClasses = [
    'queued' => 'text-bg-secondary', 'processing' => 'text-bg-info', 'accepted' => 'text-bg-success',
    'rejected' => 'text-bg-danger', 'not_found' => 'text-bg-warning', 'expired' => 'text-bg-warning',
    'needs_attention' => 'text-bg-warning', 'manual_recorded' => 'text-bg-success', 'superseded' => 'text-bg-secondary',
];
$selectedId = (int) ($employee['id'] ?? 0);
$nameParts = $employee ? (preg_split('/\s+/u', trim($employee['legal_name'])) ?: []) : [];
$surname = count($nameParts) > 1 ? (string) array_pop($nameParts) : '';
$forename = implode(' ', $nameParts);
?>
<?php partial('page_header', ['title' => 'Right to work', 'subtitle' => $automated ? 'Request codes, track the monthly check queue, and review evidence.' : 'Record manual checks and review evidence.']); ?>

<?php if ($automated): ?>
    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="panel h-100"><div class="text-secondary small">Checks remaining in <?= e($usage['month']) ?></div><div class="h3 mb-0"><?= (int) $usage['remaining'] ?> of <?= (int) $usage['limit'] ?></div><div class="small text-secondary"><?= (int) $usage['reserved'] ?> reserved here, <?= (int) $usage['outside'] ?> used outside OpenHR</div></div></div>
        <div class="col-md-4"><div class="panel h-100"><div class="text-secondary small">Queued checks</div><div class="h3 mb-0"><?= $queueCount ?></div><div class="small text-secondary"><?= $usage['remaining'] === 0 ? 'Remaining checks wait for the next calendar month.' : 'Oldest expiring codes are checked first.' ?></div></div></div>
        <div class="col-md-4"><div class="panel h-100"><div class="text-secondary small">Last worker run</div><div class="h5 mb-0"><?= e($settings['last_worker_at'] ?: 'Not yet run') ?></div><div class="small text-secondary">Schedule <code>cron/rtw.php</code> in the job scheduler.</div></div></div>
    </div>
    <?php if (empty($settings['api_key_encrypted']) || empty($settings['app_base_url'])): ?>
        <div class="alert alert-warning" role="alert">Add the provider key and app URL below before automated checks and reminder emails can run.</div>
    <?php endif; ?>
    <?php if ($queueCount > 0 && $usage['remaining'] === 0): ?>
        <div class="alert alert-warning" role="alert">The monthly limit is reached. Queued codes will be checked next month if still valid. Ask for replacement codes before their expiry date.</div>
    <?php endif; ?>
<?php endif; ?>
<?php if (!$automated): ?><div class="alert alert-info" role="status">Automated checks and reminders are paused. Manual Right to Work evidence and check history remain available.<?= can('manage_settings') ? ' Use Feature control to turn automation back on.' : '' ?></div><?php endif; ?>
<div class="alert alert-info" role="note">Before uploading real evidence, verify that a direct <code>/storage/uploads/</code> file URL is denied.</div>

<?php if ($employee): ?>
    <?php if ($admin): ?><p><a href="<?= url('right-to-work') ?>">&larr; All employees</a></p><?php endif; ?>
    <section class="panel mb-4">
        <h2 class="h5 mb-1"><?= e($employee['legal_name']) ?></h2>
        <p class="text-secondary mb-0">Employee <?= e($employee['employee_number']) ?>. A completed check is not a substitute for HR reviewing the person, photograph, work restrictions, and any permission expiry.</p>
    </section>
    <div class="row g-4 mb-4">
        <?php if ($automated): ?>
        <div class="col-xl-6">
            <section class="panel h-100" id="submit-code">
                <h2 class="h5">Submit Right to Work code</h2>
                <p class="text-secondary">Use a W-prefixed code. It is encrypted while queued and sent to the configured provider during the next cron run.</p>
                <form method="post" action="<?= url('right-to-work/submit') ?>" class="vstack gap-3">
                    <?= csrf_field() ?><input type="hidden" name="check_type" value="rtw"><?php if ($admin): ?><input type="hidden" name="employee_id" value="<?= $selectedId ?>"><?php endif; ?>
                    <div><label class="form-label" for="rtw-code">Share code</label><input class="form-control text-uppercase" id="rtw-code" name="share_code" maxlength="11" minlength="8" pattern="[Ww][A-Za-z0-9]{7,10}" data-share-code-prefix="W" data-share-code-error="rtw-code-error" autocomplete="off" aria-describedby="rtw-code-help rtw-code-error" required><div class="form-text" id="rtw-code-help">8-11 letters and numbers, beginning with W. Do not send it by email.</div><div class="invalid-feedback" id="rtw-code-error" aria-live="polite"></div></div>
                    <div><label class="form-label" for="rtw-issued">Date code was generated</label><input class="form-control" id="rtw-issued" type="date" name="code_issued_on" min="<?= date('Y-m-d', strtotime('-90 days')) ?>" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
                    <?php if ($admin): ?>
                        <div class="row g-3"><div class="col-sm-6"><label class="form-label" for="rtw-forename">Forename sent to provider</label><input class="form-control" id="rtw-forename" name="forename" value="<?= e($forename) ?>" maxlength="120" required></div><div class="col-sm-6"><label class="form-label" for="rtw-surname">Surname sent to provider</label><input class="form-control" id="rtw-surname" name="surname" value="<?= e($surname) ?>" maxlength="120" required></div></div>
                    <?php endif; ?>
                    <button class="btn btn-primary align-self-start">Queue Right to Work check</button>
                </form>
            </section>
        </div>
        <?php endif; ?>
        <?php if ($admin): ?>
            <div class="col-xl-<?= $automated ? '6' : '12' ?>">
                <section class="panel h-100" id="manual-check">
                    <h2 class="h5">Record manual evidence</h2>
                    <p class="text-secondary">For people who cannot get an online W-code, record the document check and upload the evidence. Manual checks do not use API quota.</p>
                    <form method="post" action="<?= url('right-to-work/manual') ?>" enctype="multipart/form-data" class="vstack gap-3">
                        <?= csrf_field() ?><input type="hidden" name="employee_id" value="<?= $selectedId ?>">
                        <div><label class="form-label" for="manual-checked">Date checked</label><input class="form-control" id="manual-checked" type="date" name="checked_on" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
                        <div><label class="form-label" for="manual-expiry">Permission expires <span class="text-secondary">(if applicable)</span></label><input class="form-control" id="manual-expiry" type="date" name="permission_expires_on"></div>
                        <div><label class="form-label" for="manual-evidence">Evidence file</label><input class="form-control" id="manual-evidence" type="file" name="evidence" accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="manual-evidence-help" required><div class="form-text" id="manual-evidence-help">PDF, JPG, PNG or WebP, up to 10 MB. Stored privately and visible to HR and this employee.</div></div>
                        <button class="btn btn-primary align-self-start">Record manual check</button>
                    </form>
                </section>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($automated): ?>
        <section class="panel mb-4">
            <h2 class="h5">Immigration status check</h2>
            <p class="text-secondary">This beta provider check uses an S-prefixed code and shares the same monthly quota. It does not count as Right to Work evidence.</p>
            <form method="post" action="<?= url('right-to-work/submit') ?>" class="row g-3">
                <?= csrf_field() ?><input type="hidden" name="employee_id" value="<?= $selectedId ?>"><input type="hidden" name="check_type" value="immigration">
                <div class="col-md-3"><label class="form-label" for="imm-code">Share code</label><input class="form-control text-uppercase" id="imm-code" name="share_code" maxlength="11" minlength="8" pattern="[Ss][A-Za-z0-9]{7,10}" data-share-code-prefix="S" data-share-code-error="imm-code-error" autocomplete="off" aria-describedby="imm-code-error" required><div class="invalid-feedback" id="imm-code-error" aria-live="polite"></div></div>
                <div class="col-md-3"><label class="form-label" for="imm-issued">Date code was generated</label><input class="form-control" id="imm-issued" type="date" name="code_issued_on" min="<?= date('Y-m-d', strtotime('-90 days')) ?>" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-3"><label class="form-label" for="imm-forename">Forename</label><input class="form-control" id="imm-forename" name="forename" value="<?= e($forename) ?>" maxlength="120" required></div>
                <div class="col-md-3"><label class="form-label" for="imm-surname">Surname</label><input class="form-control" id="imm-surname" name="surname" value="<?= e($surname) ?>" maxlength="120" required></div>
                <div class="col-md-4"><label class="form-label" for="imm-title">Checker job title</label><input class="form-control" id="imm-title" name="checker_job_title" maxlength="120" required></div>
                <div class="col-md-4"><label class="form-label" for="imm-reason">Reason</label><select class="form-select" id="imm-reason" name="check_reason" data-immigration-reason required><option value="">Select reason</option><?php foreach (App\Services\RtwService::IMMIGRATION_REASONS as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-4"><label class="form-label" for="imm-other">Other reason <span class="text-secondary">(only if Other selected)</span></label><input class="form-control" id="imm-other" name="check_reason_other" data-immigration-other maxlength="190"></div>
                <div class="col-12"><button class="btn btn-primary">Queue immigration check</button></div>
            </form>
        </section>
    <?php endif; ?>

    <section class="panel mb-4">
        <h2 class="h5">Check history</h2>
        <?php if (!$history): ?>
            <?php partial('empty_state', ['icon' => 'bi-person-check', 'title' => 'No checks recorded', 'message' => $automated ? 'Submit a W-code or record manual evidence to begin.' : 'Record manual evidence to begin.']); ?>
        <?php else: ?>
            <div class="table-responsive"><table class="table align-middle mb-0"><caption class="visually-hidden">Right to Work and immigration check history</caption><thead><tr><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Submitted</th><th scope="col">Last checked</th><th scope="col">Permission expires</th><th scope="col">Evidence</th><?php if ($automated): ?><th scope="col">Action</th><?php endif; ?></tr></thead><tbody>
                <?php foreach ($history as $check): ?>
                    <tr><td><?= e($check['check_type'] === 'manual' ? 'Manual RTW' : ($check['check_type'] === 'immigration' ? 'Immigration' : 'Online RTW')) ?></td><td><span class="badge <?= e($statusClasses[$check['status']] ?? 'text-bg-secondary') ?>"><?= e($statusLabels[$check['status']] ?? $check['status']) ?></span><?php if ($check['error_summary']): ?><div class="small text-secondary mt-1"><?= e($check['error_summary']) ?></div><?php endif; ?></td><td><?= e($check['created_at']) ?></td><td><?= e($check['checked_at'] ?: 'Not yet') ?></td><td><?= e($check['permission_expires_on'] ?: 'Not recorded') ?></td><td><?php if ($check['pdf_path']): ?><a href="<?= url('right-to-work/pdf/' . $check['id']) ?>">Download PDF</a><?php elseif ($check['evidence_document_id']): ?><a href="<?= url('documents/download?id=' . $check['evidence_document_id']) ?>">Download evidence</a><?php else: ?>Not available<?php endif; ?></td>
                    <?php if ($automated): ?>
                        <td>
                            <?php if ($check['status'] === 'expired' || ($check['status'] === 'needs_attention' && (!$check['share_code_encrypted'] || $check['code_expires_on'] < date('Y-m-d')))): ?>
                                Ask for a new share code.
                            <?php elseif ($check['status'] === 'needs_attention'): ?>
                                <div class="small text-secondary">
                                    <?= empty($settings['api_key_encrypted']) ? 'Waiting for a provider key.' : e($settings['provider_name']) . ' configured.' ?>
                                    Code expires <?= e($check['code_expires_on']) ?>.
                                    <?= !$usage['remaining'] ? 'Queued checks wait for next month.' : (int) $usage['remaining'] . ' checks left this month.' ?>
                                    Retrying may use one monthly check.
                                </div>
                                <form method="post" action="<?= url('right-to-work/retry') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $check['id'] ?>">
                                    <button class="btn btn-sm btn-outline-primary" data-confirm="Queue this check for retry? It may use one monthly check when the provider is available.">Queue retry</button>
                                </form>
                            <?php else: ?>
                                No action due
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($admin): ?>
    <section class="panel mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3"><div><h2 class="h5 mb-1"><?= $automated ? 'Employees needing checks' : 'Employee evidence records' ?></h2><p class="text-secondary mb-0">Showing up to 100 current employees. Search by name or employee ID.</p></div><?php if ($automated): ?><form method="post" action="<?= url('right-to-work/send-requests') ?>"><?= csrf_field() ?><button class="btn btn-outline-primary" data-confirm="Send up to three due Right to Work reminder emails now?">Send due reminders now</button></form><?php endif; ?></div>
        <form method="get" action="<?= url('right-to-work') ?>" class="d-flex gap-2 mb-3"><label class="visually-hidden" for="rtw-search">Search employees</label><input class="form-control" id="rtw-search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Search employees"><button class="btn btn-outline-primary">Search</button></form>
        <?php if (!$employees): ?><?php partial('empty_state', ['icon' => 'bi-people', 'title' => 'No matching employees', 'message' => 'Try another name or employee ID.']); ?><?php else: ?>
            <div class="table-responsive"><table class="table align-middle mb-0"><caption class="visually-hidden">Current employees and latest Right to Work status</caption><thead><tr><th scope="col">Employee</th><th scope="col">Latest RTW</th><th scope="col">Last checked</th><?php if ($automated): ?><th scope="col">Reminder</th><?php endif; ?><th scope="col">Action</th></tr></thead><tbody><?php foreach ($employees as $row): ?><tr><td><strong><?= e($row['legal_name']) ?></strong><div class="small text-secondary"><?= e($row['employee_number']) ?><?= !$row['birthday'] ? ' - DOB missing' : '' ?><?= ($automated && (!$row['user_id'] || $row['login_status'] !== 'active')) ? ' - Login needed' : '' ?></div></td><td><span class="badge <?= e($statusClasses[$row['latest_status'] ?? ''] ?? 'text-bg-warning') ?>"><?= e($row['latest_status'] ? ($statusLabels[$row['latest_status']] ?? $row['latest_status']) : 'Not recorded') ?></span></td><td><?= e($row['latest_checked_at'] ?: 'Not yet') ?></td><?php if ($automated): ?><td><?= e($row['reminder_email_status'] ? ucfirst(str_replace('_', ' ', $row['reminder_email_status'])) : 'Not sent') ?><?= !$row['work_email'] ? ' (check email address)' : '' ?></td><?php endif; ?><td><a class="btn btn-sm btn-outline-primary" href="<?= url('right-to-work?employee_id=' . $row['id']) ?>">Open</a></td></tr><?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
    </section>
    <?php if ($automated && can('manage_settings')): ?>
        <section class="panel" id="provider-settings">
            <h2 class="h5">Provider and monthly allowance</h2>
            <p class="text-secondary">The key is encrypted in the database and never shown again. A compatible HTTPS API can replace this endpoint later; a different response format needs a change to the provider client.</p>
            <form method="post" action="<?= url('right-to-work/settings') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-6"><label class="form-label" for="provider-name">Provider name</label><input class="form-control" id="provider-name" name="provider_name" value="<?= e($settings['provider_name']) ?>" maxlength="80" required></div>
                <div class="col-md-6"><label class="form-label" for="api-base-url">Compatible API base URL</label><input class="form-control" id="api-base-url" type="url" name="api_base_url" value="<?= e($settings['api_base_url']) ?>" maxlength="255" required></div>
                <div class="col-md-6"><label class="form-label" for="api-key">API key</label><input class="form-control" id="api-key" type="password" name="api_key" autocomplete="new-password" maxlength="255"><div class="form-text"><?= $settings['api_key_encrypted'] ? 'Configured. Leave blank to keep the current key.' : 'Not configured. Enter your key to enable checks.' ?></div></div>
                <div class="col-md-6"><label class="form-label" for="app-base-url">Public app URL for sign-in reminders</label><input class="form-control" id="app-base-url" type="url" name="app_base_url" value="<?= e($settings['app_base_url'] ?: rtrim(absolute_url(''), '/')) ?>" maxlength="255" required><div class="form-text">Use your HTTPS domain in production. Employees must sign in to submit codes.</div></div>
                <div class="col-md-3"><label class="form-label" for="monthly-limit">Checks allowed per calendar month</label><input class="form-control" id="monthly-limit" type="number" name="monthly_limit" value="<?= (int) $settings['monthly_limit'] ?>" min="1" max="1000" required></div>
                <div class="col-md-3"><label class="form-label" for="external-used">Already used outside OpenHR this month</label><input class="form-control" id="external-used" type="number" name="external_used_count" value="<?= (int) $usage['outside'] ?>" min="0" max="1000" required></div>
                <div class="col-md-6 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="clear_api_key" value="1"><span class="form-check-label">Remove saved API key and pause automated checks</span></label></div>
                <div class="col-12"><button class="btn btn-primary">Save provider settings</button></div>
            </form>
        </section>
    <?php endif; ?>
<?php endif; ?>
