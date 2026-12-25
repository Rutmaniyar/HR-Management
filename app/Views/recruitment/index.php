<?php partial('page_header', ['title' => 'Recruitment', 'subtitle' => 'Publish vacancies, track applicants, shortlist candidates, and hand hires into onboarding']); ?>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <section class="panel h-100" id="new-vacancy">
            <h2 class="h5">Create vacancy</h2>
            <form method="post" action="<?= url('recruitment/vacancies') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-8"><label class="form-label" for="vacancy-title">Job title</label><input class="form-control" id="vacancy-title" name="title" maxlength="190" required></div>
                <div class="col-md-4"><label class="form-label" for="vacancy-status">Initial status</label><select class="form-select" id="vacancy-status" name="status"><option value="open">Open</option><option value="draft">Draft</option></select></div>
                <div class="col-md-6"><label class="form-label" for="vacancy-department">Department</label><select class="form-select" id="vacancy-department" name="department_id"><option value="">Not assigned</option><?php foreach ($departments as $department): ?><option value="<?= e($department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label" for="vacancy-designation">Role</label><select class="form-select" id="vacancy-designation" name="designation_id"><option value="">Not assigned</option><?php foreach ($designations as $designation): ?><option value="<?= e($designation['id']) ?>"><?= e($designation['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-8"><label class="form-label" for="vacancy-location">Location</label><input class="form-control" id="vacancy-location" name="location" maxlength="190"></div>
                <div class="col-md-4"><label class="form-label" for="vacancy-closing">Closing date</label><input class="form-control" id="vacancy-closing" type="date" name="closing_date"></div>
                <div class="col-12"><label class="form-label" for="vacancy-description">Description</label><textarea class="form-control" id="vacancy-description" name="description" maxlength="10000" rows="4"></textarea></div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create vacancy</button></div>
            </form>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="panel h-100">
            <h2 class="h5">Add candidate</h2>
            <form method="post" action="<?= url('recruitment/candidates') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-12"><label class="form-label" for="candidate-vacancy">Vacancy</label><select class="form-select" id="candidate-vacancy" name="vacancy_id" required><?php foreach ($vacancies as $vacancy): if (!in_array($vacancy['status'], ['open','paused'], true)) continue; ?><option value="<?= e($vacancy['id']) ?>"><?= e($vacancy['title']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label" for="candidate-name">Name</label><input class="form-control" id="candidate-name" name="name" maxlength="190" required></div>
                <div class="col-md-6"><label class="form-label" for="candidate-email">Email</label><input class="form-control" id="candidate-email" type="email" name="email" maxlength="190" required></div>
                <div class="col-md-6"><label class="form-label" for="candidate-phone">Phone <span class="text-secondary">(optional)</span></label><input class="form-control" id="candidate-phone" type="tel" name="phone" maxlength="80"></div>
                <div class="col-md-6"><label class="form-label" for="candidate-source">Source <span class="text-secondary">(optional)</span></label><input class="form-control" id="candidate-source" name="source" maxlength="120" placeholder="Referral, job board"></div>
                <div class="col-12"><label class="form-label" for="candidate-notes">Notes <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="candidate-notes" name="notes" maxlength="10000" rows="3"></textarea></div>
                <div class="col-12"><button class="btn btn-primary" <?= !$vacancies ? 'disabled' : '' ?>><i class="bi bi-person-plus" aria-hidden="true"></i> Add candidate</button></div>
            </form>
        </section>
    </div>
</div>

<section class="panel mb-4">
    <h2 class="h5">Vacancies</h2>
    <?php if (!$vacancies): ?>
        <?php partial('empty_state', ['icon' => 'bi-briefcase', 'title' => 'No vacancies', 'message' => 'Create a vacancy to start recruiting.']); ?>
    <?php else: ?>
        <?php partial('data_table', ['caption' => 'Recruitment vacancies', 'rows' => $vacancies, 'columns' => [
            ['label' => 'Vacancy', 'render' => static fn ($row) => e($row['title']) . '<div class="small text-secondary">' . e($row['location'] ?: 'Location not set') . '</div>'],
            ['label' => 'Department', 'render' => static fn ($row) => e($row['department_name'] ?: 'Not assigned')],
            ['label' => 'Role', 'render' => static fn ($row) => e($row['designation_name'] ?: 'Not assigned')],
            ['label' => 'Candidates', 'key' => 'candidate_count'],
            ['label' => 'Shortlisted', 'render' => static fn ($row) => e($row['shortlisted_count'] ?: 0)],
            ['label' => 'Closing', 'render' => static fn ($row) => e($row['closing_date'] ?: 'No date')],
            ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>'],
        ]]); ?>
    <?php endif; ?>
</section>

<section class="panel">
    <h2 class="h5">Applicant tracking</h2>
    <?php if (!$candidates): ?>
        <?php partial('empty_state', ['icon' => 'bi-person-lines-fill', 'title' => 'No candidates', 'message' => 'Add a candidate to an active vacancy to begin tracking.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Recruitment candidates',
            'rows' => $candidates,
            'columns' => [
                ['label' => 'Candidate', 'render' => static fn ($row) => e($row['name']) . '<div class="small text-secondary">' . e($row['email']) . '</div>'],
                ['label' => 'Vacancy', 'key' => 'vacancy_title'],
                ['label' => 'Source', 'render' => static fn ($row) => e($row['source'] ?: 'Not recorded')],
                ['label' => 'Stage', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e(ucfirst($row['status'])) . '</span>' . ($row['hired_employee_number'] ? '<div class="small"><a href="' . e(url('employees/' . $row['hired_employee_id'])) . '">Complete onboarding for ' . e($row['hired_employee_number']) . '</a></div>' : '')],
                ['label' => '', 'srLabel' => 'Update candidate', 'class' => 'text-end', 'render' => static function ($row) {
                    $options = '';
                    foreach (['applied','screening','shortlisted','interview','offer','hired','rejected'] as $status) {
                        $options .= '<option value="' . e($status) . '"' . ($row['status'] === $status ? ' selected' : '') . '>' . e(ucfirst($status)) . '</option>';
                    }
                    return '<form method="post" action="' . e(url('recruitment/candidates/status')) . '" class="d-flex flex-wrap gap-1 justify-content-end">'
                        . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '">'
                        . (!empty($row['match_id']) ? '<label class="text-start small"><input type="checkbox" name="link_employee" value="' . (int) $row['match_id'] . '"> When hiring, link existing employee ' . e($row['match_number']) . ' · ' . e($row['match_name']) . ' with this email. Existing tasks stay unchanged.</label>' : '')
                        . '<label class="visually-hidden" for="candidate-status-' . e($row['id']) . '">Stage for ' . e($row['name']) . '</label><select class="form-select form-select-sm w-auto" id="candidate-status-' . e($row['id']) . '" name="status">' . $options . '</select>'
                        . '<label class="visually-hidden" for="candidate-note-' . e($row['id']) . '">Stage note</label><input class="form-control form-control-sm" style="width:10rem" id="candidate-note-' . e($row['id']) . '" name="note" maxlength="10000" placeholder="Stage note">'
                        . '<button class="btn btn-sm btn-outline-primary" data-confirm="Update ' . e($row['name']) . '? Selecting Hired creates an onboarding employee record.">Save</button></form>';
                }],
            ],
        ]); ?>
    <?php endif; ?>
</section>
