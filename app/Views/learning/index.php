<?php partial('page_header', ['title' => 'Learning', 'subtitle' => 'Build courses and playlists, allocate training by role, and track completion']); ?>

<?php if ($manage): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <section class="panel h-100" id="new-course">
            <h2 class="h5">Create course</h2>
            <form method="post" action="<?= url('learning/courses') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="course-title">Title</label><input class="form-control" id="course-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="course-description">Description</label><textarea class="form-control" id="course-description" name="description" maxlength="10000" rows="4"></textarea></div>
                <div><label class="form-label" for="course-renewal">Renew after completion (months, optional)</label><input id="course-renewal" class="form-control" type="number" name="months_valid" min="1" max="120"></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="course-duration">Duration in minutes</label><input class="form-control" id="course-duration" type="number" name="duration_minutes" min="1" max="100000"></div><div class="col"><label class="form-label" for="course-score">Pass score</label><input class="form-control" id="course-score" type="number" name="required_score" min="0" max="100" step="0.01"></div></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create course</button>
            </form>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Create and allocate playlist</h2>
            <form method="post" action="<?= url('learning/playlists') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="playlist-title">Title</label><input class="form-control" id="playlist-title" name="title" maxlength="190" required></div>
                <div><label class="form-label" for="playlist-description">Description</label><textarea class="form-control" id="playlist-description" name="description" maxlength="10000"></textarea></div>
                <div><label class="form-label" for="playlist-courses">Courses</label><select class="form-select" id="playlist-courses" name="course_ids[]" multiple size="5" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['title']) ?></option><?php endforeach; ?></select><div class="form-text">Use Ctrl or Command to choose more than one course.</div></div>
                <div class="row g-2"><div class="col"><label class="form-label" for="playlist-department">Department</label><select class="form-select" id="playlist-department" name="department_id"><option value="">All</option><?php foreach ($departments as $department): ?><option value="<?= e($department['id']) ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select></div><div class="col"><label class="form-label" for="playlist-role">Role</label><select class="form-select" id="playlist-role" name="designation_id"><option value="">All</option><?php foreach ($designations as $designation): ?><option value="<?= e($designation['id']) ?>"><?= e($designation['name']) ?></option><?php endforeach; ?></select></div></div>
                <button class="btn btn-primary" <?= !$courses ? 'disabled' : '' ?>><i class="bi bi-collection-play" aria-hidden="true"></i> Create and allocate</button>
            </form>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel h-100">
            <h2 class="h5">Assign one course</h2>
            <form method="post" action="<?= url('learning/assignments') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label" for="assignment-employee">Employee</label><select class="form-select" id="assignment-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="assignment-course">Course</label><select class="form-select" id="assignment-course" name="learning_course_id" required><?php foreach ($courses as $course): ?><option value="<?= e($course['id']) ?>"><?= e($course['title']) ?></option><?php endforeach; ?></select></div>
                <div><label class="form-label" for="assignment-due">Due date <span class="text-secondary">(optional)</span></label><input class="form-control" id="assignment-due" type="date" name="due_date"></div>
                <button class="btn btn-primary" <?= !$courses ? 'disabled' : '' ?>><i class="bi bi-person-plus" aria-hidden="true"></i> Assign course</button>
            </form>
        </section>
    </div>
</div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-xl-5">
        <section class="panel h-100">
            <h2 class="h5">Course library</h2>
            <?php if (!$courses): ?><?php partial('empty_state', ['icon' => 'bi-book', 'title' => 'No courses', 'message' => $manage ? 'Create the first course to start the learning library.' : 'Available courses will appear here.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'Learning courses', 'rows' => $courses, 'columns' => [
                    ['label' => 'Course', 'render' => static fn ($row) => e($row['title']) . '<div class="small text-secondary">' . e($row['description']) . '</div>'],
                    ['label' => 'Duration', 'render' => static fn ($row) => e($row['duration_minutes'] ? $row['duration_minutes'] . ' min' : 'Self-paced')],
                    ['label' => 'Pass score', 'render' => static fn ($row) => e($row['required_score'] !== null ? $row['required_score'] . '%' : 'Not assessed')],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="panel h-100">
            <h2 class="h5">Playlists and allocations</h2>
            <?php if (!$playlists): ?><?php partial('empty_state', ['icon' => 'bi-collection-play', 'title' => 'No playlists', 'message' => 'Create a playlist to allocate learning by department or role.']); ?><?php else: ?>
                <?php partial('data_table', ['caption' => 'Learning playlists', 'rows' => $playlists, 'columns' => [
                    ['label' => 'Playlist', 'key' => 'title'],
                    ['label' => 'Courses', 'key' => 'course_count'],
                    ['label' => 'Department', 'render' => static fn ($row) => e($row['department_name'] ?: 'All departments')],
                    ['label' => 'Role', 'render' => static fn ($row) => e($row['designation_name'] ?: 'All roles')],
                    ['label' => 'Status', 'render' => static fn ($row) => e(ucfirst($row['status']))],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="panel">
    <h2 class="h5">Training records and progress</h2>
    <p class="text-secondary small">Employees can submit 100% progress; their assigned manager, HR, or an administrator verifies the result.</p>
    <?php if (!$assignments): ?>
        <?php partial('empty_state', ['icon' => 'bi-mortarboard', 'title' => 'No learning assignments', 'message' => $manage ? 'Assign a course or allocate a playlist to create training records.' : 'Your courses and direct reports will appear here.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Learning assignments and training records',
            'rows' => $assignments,
            'columns' => [
                ['label' => 'Employee', 'key' => 'legal_name'],
                ['label' => 'Course', 'render' => static fn ($row) => e($row['course_title']) . ($row['playlist_title'] ? '<div class="small text-secondary">' . e($row['playlist_title']) . '</div>' : '')],
                ['label' => 'Next step', 'render' => static function ($row) {
                    $items = [];
                    if ($row['status'] !== 'completed') {
                        $items[] = $row['due_date'] ? 'Due ' . $row['due_date'] : 'No due date';
                        if ($row['required_score'] !== null && $row['score'] === null) {
                            $items[] = 'Assessment needed · pass ' . $row['required_score'] . '%';
                        }
                    } elseif ($row['renew_on']) {
                        $items[] = 'Renew by ' . $row['renew_on'];
                    }
                    if ($row['next_lesson']) {
                        $items[] = 'Next lesson · ' . $row['next_lesson'];
                    }
                    return e(implode(' · ', $items) ?: 'Complete');
                }],
                ['label' => 'Progress', 'render' => static fn ($row) => e($row['progress_percent']) . '%'],
                ['label' => 'Score', 'render' => static fn ($row) => e($row['score'] !== null ? $row['score'] . '%' : 'Not assessed')],
                ['label' => 'Status', 'render' => static fn ($row) => '<span class="badge text-bg-light border">' . e($row['status'] === 'in_progress' && (int) $row['progress_percent'] === 100 ? 'Awaiting verification' : ucwords(str_replace('_', ' ', $row['status']))) . '</span>'],
                ['label' => '', 'srLabel' => 'Update or verify progress', 'class' => 'text-end', 'render' => static function ($row) use ($manage, $admin, $employeeId) {
                    $own = (int) $row['employee_id'] === $employeeId;
                    $canVerify = $manage && (!$own || $admin);
                    $manager = !$canVerify && !$own && $employeeId > 0 && (int) $row['manager_id'] === $employeeId;
                    $pending = $row['status'] === 'in_progress' && (int) $row['progress_percent'] === 100;
                    if (!$canVerify && $own && !in_array($row['status'], ['assigned', 'in_progress'], true)) {
                        return '<span class="small text-secondary">Contact HR about a retake</span>';
                    }
                    if (!$canVerify && $manager && !$pending) {
                        return '<span class="small text-secondary">Awaiting employee submission</span>';
                    }
                    $verify = $canVerify || $manager;
                    $progress = $manager
                        ? '<input type="hidden" name="progress_percent" value="100">'
                        : '<label class="visually-hidden" for="progress-' . e($row['id']) . '">Progress percentage for ' . e($row['legal_name']) . '</label><input class="form-control form-control-sm" style="width:5.5rem" id="progress-' . e($row['id']) . '" type="number" name="progress_percent" min="0" max="100" value="' . e($row['progress_percent']) . '" required>';
                    $score = $verify
                        ? '<label class="visually-hidden" for="score-' . e($row['id']) . '">Assessment score for ' . e($row['legal_name']) . '</label><input class="form-control form-control-sm" style="width:5.5rem" id="score-' . e($row['id']) . '" type="number" name="score" min="0" max="100" step="0.01" value="' . e($row['score']) . '" placeholder="Score"' . ($row['required_score'] !== null && $manager ? ' required' : '') . '>'
                        : '';
                    return '<form method="post" action="' . e(url('learning/progress')) . '" class="d-flex flex-wrap justify-content-end gap-1">'
                        . csrf_field() . '<input type="hidden" name="id" value="' . e($row['id']) . '">'
                        . $progress . $score
                        . '<button class="btn btn-sm btn-outline-primary">' . (($manager || ($canVerify && $pending)) ? 'Verify result' : 'Save progress') . '</button></form>';
                }],
            ],
        ]); ?>
    <?php endif; ?>
</section>
