<?php partial('page_header', ['title' => 'Health and safety', 'subtitle' => 'Track risks, events, certifications, safety roles, and recurring checks']); ?>

<div class="row g-3 mb-4">
    <?php foreach ([['Open risks','open_risks','bi-exclamation-triangle','amber'],['Open events','open_events','bi-clipboard2-pulse','rose'],['Overdue checks','overdue_checks','bi-calendar-x','rose'],['Certificates expiring','expiring_certificates','bi-patch-check','teal']] as $item): ?>
        <div class="col-6 col-xl-3"><?php partial('metric_card', ['label' => $item[0], 'value' => $summary[$item[1]], 'icon' => $item[2], 'tone' => $item[3]]); ?></div>
    <?php endforeach; ?>
</div>

<?php if ($manage): ?>
    <?php partial('review_queue', compact('reviews', 'reviewPage', 'owners') + ['path' => 'safety']); ?>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Report a safety event</h2>
            <form method="post" action="<?= url('safety/events') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="event-type">Event type</label><select class="form-select" id="event-type" name="event_type"><option value="accident">Accident</option><option value="incident">Incident</option><option value="hazard">Hazard</option><option value="near_miss">Near miss</option></select></div>
                <div><label class="form-label" for="event-occurred">Occurred at</label><input class="form-control" id="event-occurred" type="datetime-local" name="occurred_at" required></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="event-location">Location</label><input class="form-control" id="event-location" name="location" maxlength="190"></div><div class="col"><label class="form-label" for="event-severity">Severity</label><select class="form-select" id="event-severity" name="severity"><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></div></div>
                <div><label class="form-label" for="event-description">What happened?</label><textarea class="form-control" id="event-description" name="description" maxlength="10000" rows="4" required></textarea></div>
                <button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Report event</button>
            </form>
        </section>
    </div>
    <?php if ($manage): ?>
    <div class="col-lg-8">
        <section class="panel h-100">
            <h2 class="h5">Create risk assessment</h2>
            <form method="post" action="<?= url('safety/risks') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-8"><label class="form-label" for="risk-title">Title</label><input class="form-control" id="risk-title" name="title" maxlength="190" required></div>
                <div class="col-md-4"><label class="form-label" for="risk-level">Risk level</label><select class="form-select" id="risk-level" name="risk_level"><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></div>
                <div class="col-md-6"><label class="form-label" for="risk-area">Area</label><input class="form-control" id="risk-area" name="area" maxlength="190" required></div>
                <div class="col-md-3"><label class="form-label" for="risk-owner">Owner <span class="text-secondary">(optional)</span></label><select class="form-select" id="risk-owner" name="owner_employee_id"><option value="">Unassigned</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label" for="risk-review">Review date</label><input class="form-control" id="risk-review" type="date" name="review_date"></div>
                <div class="col-md-6"><label class="form-label" for="risk-hazard">Hazard</label><textarea class="form-control" id="risk-hazard" name="hazard" maxlength="10000" rows="4" required></textarea></div>
                <div class="col-md-6"><label class="form-label" for="risk-controls">Controls</label><textarea class="form-control" id="risk-controls" name="controls" maxlength="10000" rows="4" required></textarea></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-shield-plus" aria-hidden="true"></i> Create assessment</button></div>
            </form>
        </section>
    </div>
    <?php endif; ?>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-6">
        <section class="panel h-100">
            <h2 class="h5">Risk register</h2>
            <?php if (!$risks): ?><?php partial('empty_state', ['icon' => 'bi-shield-check', 'title' => 'No risk assessments', 'message' => 'Risk assessments will appear here.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'Risk assessments', 'rows' => $risks, 'columns' => [
                    ['label' => 'Assessment', 'render' => static fn ($row) => e($row['title']) . '<div class="small text-secondary">' . e($row['area']) . '</div>'],
                    ['label' => 'Risk', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['risk_level'])) . '</span>'],
                    ['label' => 'Owner', 'render' => static fn ($row) => e($row['owner_name'] ?: 'Unassigned')],
                    ['label' => 'Review', 'render' => static fn ($row) => e($row['review_date'] ?: 'Not set')],
                    ['label' => 'Status', 'render' => static fn ($row) => e(ucwords(str_replace('_', ' ', $row['status'])))],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel h-100">
            <h2 class="h5">Accidents, incidents, hazards, and near misses</h2>
            <?php if (!$events): ?><?php partial('empty_state', ['icon' => 'bi-clipboard2-pulse', 'title' => 'No safety events', 'message' => 'Reported events will appear here for follow-up.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'Safety events', 'rows' => $events, 'columns' => [
                    ['label' => 'Type', 'render' => static fn ($row) => e(ucwords(str_replace('_', ' ', $row['event_type'])))],
                    ['label' => 'When', 'key' => 'occurred_at'],
                    ['label' => 'Location', 'render' => static fn ($row) => e($row['location'] ?: 'Not specified')],
                    ['label' => 'Severity', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['severity'])) . '</span>'],
                    ['label' => 'Status', 'render' => static fn ($row) => e(ucwords(str_replace('_', ' ', $row['status'])))],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php if ($manage): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Schedule recurring check</h2>
            <form method="post" action="<?= url('safety/checks') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="check-title">Check</label><input class="form-control" id="check-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="check-frequency">Frequency</label><select class="form-select" id="check-frequency" name="frequency"><option value="once">Once</option><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option><option value="quarterly">Quarterly</option><option value="annual">Annual</option></select></div>
                <div><label class="form-label" for="check-due">Next due date</label><input class="form-control" id="check-due" type="date" name="due_date" required></div>
                <div><label class="form-label" for="check-assignee">Assignee <span class="text-secondary">(optional)</span></label><select class="form-select" id="check-assignee" name="assigned_to_employee_id"><option value="">Unassigned</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <button class="btn btn-primary"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Schedule check</button>
            </form>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Record certification</h2>
            <form method="post" action="<?= url('safety/certifications') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="cert-employee">Employee</label><select class="form-select" id="cert-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="cert-title">Certification</label><input class="form-control" id="cert-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="cert-issuer">Issuer</label><input class="form-control" id="cert-issuer" name="issuer" maxlength="190"></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="cert-issued">Issued</label><input class="form-control" id="cert-issued" type="date" name="issue_date"></div><div class="col"><label class="form-label" for="cert-expiry">Expires</label><input class="form-control" id="cert-expiry" type="date" name="expiry_date"></div></div>
                <button class="btn btn-primary"><i class="bi bi-patch-plus" aria-hidden="true"></i> Record certification</button>
            </form>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Assign safety role</h2>
            <form method="post" action="<?= url('safety/roles') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="role-employee">Employee</label><select class="form-select" id="role-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="role-name">Safety role</label><input class="form-control" id="role-name" name="role_name" maxlength="120" placeholder="Fire marshal" required></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="role-from">Effective from</label><input class="form-control" id="role-from" type="date" name="effective_from" required></div><div class="col"><label class="form-label" for="role-to">Effective to <span class="text-secondary">(optional)</span></label><input class="form-control" id="role-to" type="date" name="effective_to"></div></div>
                <button class="btn btn-primary"><i class="bi bi-person-plus" aria-hidden="true"></i> Assign role</button>
            </form>
        </section>
    </div>
</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4">
        <section class="panel h-100">
            <h2 class="h5">Safety checks</h2>
            <?php if (!$checks): ?><?php partial('empty_state', ['icon' => 'bi-list-check', 'title' => 'No safety checks', 'message' => 'Scheduled and recurring checks will appear here.']); ?><?php else: ?>
                <div class="vstack gap-3"><?php foreach ($checks as $check): ?><article class="border-bottom pb-3"><div class="d-flex justify-content-between gap-2"><strong><?= e($check['title']) ?></strong><span class="badge text-bg-light border"><?= e(ucfirst($check['status'])) ?></span></div><div class="small text-secondary mb-2"><?= e(ucfirst($check['frequency'])) ?> · due <?= e($check['due_date']) ?> · <?= e($check['assignee_name'] ?: 'Unassigned') ?></div><?php if (in_array($check['status'], ['pending','overdue'], true) && ($manage || ((int) (current_user()['employee_id'] ?? 0) > 0 && (int) $check['assigned_to_employee_id'] === (int) current_user()['employee_id']))): ?><form method="post" action="<?= url('safety/checks/complete') ?>" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($check['id']) ?>"><label class="visually-hidden" for="check-note-<?= e($check['id']) ?>">Completion note</label><input class="form-control form-control-sm" id="check-note-<?= e($check['id']) ?>" name="notes" maxlength="5000" placeholder="Completion note"><button class="btn btn-sm btn-outline-success">Complete</button></form><?php endif; ?></article><?php endforeach; ?></div>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-4">
        <section class="panel h-100"><h2 class="h5">Certifications</h2><?php if (!$certifications): ?><?php partial('empty_state', ['icon' => 'bi-patch-check', 'title' => 'No certifications', 'message' => 'Employee safety certifications will appear here.']); ?><?php else: ?><?php partial('data_table', ['caption' => 'Safety certifications', 'rows' => $certifications, 'columns' => [['label' => 'Employee','key' => 'legal_name'],['label' => 'Certification','key' => 'title'],['label' => 'Expires','render' => static fn ($row) => e($row['expiry_date'] ?: 'No expiry')]]]); ?><?php endif; ?></section>
    </div>
    <div class="col-xl-4">
        <section class="panel h-100"><h2 class="h5">Safety roles</h2><?php if (!$roles): ?><?php partial('empty_state', ['icon' => 'bi-person-badge', 'title' => 'No safety roles', 'message' => 'Assigned safety responsibilities will appear here.']); ?><?php else: ?><?php partial('data_table', ['caption' => 'Safety roles', 'rows' => $roles, 'columns' => [['label' => 'Employee','key' => 'legal_name'],['label' => 'Role','key' => 'role_name'],['label' => 'Effective','render' => static fn ($row) => e($row['effective_from']) . ($row['effective_to'] ? ' to ' . e($row['effective_to']) : '')]]]); ?><?php endif; ?></section>
    </div>
</div>
