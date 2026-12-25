<?php ob_start(); ?>
    <div class="d-flex gap-2">
        <?php if (can('clock_attendance')): ?>
            <?php if ($openAttendance): ?><form method="post" action="<?= url('attendance/clock-out') ?>"><?= csrf_field() ?><button class="btn btn-danger"><i class="bi bi-stop-circle" aria-hidden="true"></i> Clock out</button></form><?php else: ?><form method="post" action="<?= url('attendance/clock-in') ?>" <?= ($geolocationMode ?? 'optional') !== 'disabled' ? 'data-geo-form="' . e($geolocationMode ?? 'optional') . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="location_accuracy"><button class="btn btn-success"><i class="bi bi-play-circle" aria-hidden="true"></i> Clock in</button></form><?php endif; ?>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('attendance/export?' . http_build_query($filters))) ?>"><i class="bi bi-download" aria-hidden="true"></i> Export filtered CSV</a>
    </div>
<?php $attendanceActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Attendance', 'subtitle' => 'Review clock-ins, hours worked, exceptions, and corrections', 'actions' => $attendanceActions]); ?>

<?php if (can('clock_attendance')): ?>
    <p class="shift-state"><?= $openAttendance ? 'Clocked in at ' . e(date('H:i', strtotime($openAttendance['clock_in_at']))) : ($geolocationMode === 'required' ? 'Location is required to clock in.' : ($geolocationMode === 'optional' ? 'Sharing your location is optional.' : 'You are clocked out.')) ?></p>
<?php endif; ?>
<?php if (can('correct_attendance')): ?>
<section class="panel mb-4">
    <details>
        <summary class="h5 mb-0">Add attendance manually</summary>
        <p class="text-secondary mt-3">Use this for approved back-office entries. Overlapping records are rejected and the reason is kept in the audit log.</p>
        <form method="post" action="<?= url('attendance/manual') ?>" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <div class="col-md-3"><label class="form-label" for="manual-employee">Employee</label><select class="form-select" id="manual-employee" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label" for="manual-clock-in">Clock in</label><input class="form-control" id="manual-clock-in" type="datetime-local" name="clock_in_at" required></div>
            <div class="col-md-3"><label class="form-label" for="manual-clock-out">Clock out</label><input class="form-control" id="manual-clock-out" type="datetime-local" name="clock_out_at" required></div>
            <div class="col-md-3"><label class="form-label" for="manual-reason">Reason</label><input class="form-control" id="manual-reason" name="reason" maxlength="2000" placeholder="Approved timesheet correction" required></div>
            <div class="col-12"><button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add attendance entry</button></div>
        </form>
    </details>
</section>
<?php endif; ?>

<section class="panel mb-4">
    <form class="row g-3">
        <?php if ($all): ?><div class="col-md-4"><label class="form-label">Employee</label><select class="form-select" name="employee_id"><option value="">All employees</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (int)$employeeId === (int)$employee['id'] ? 'selected' : '' ?>><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="col-md-3"><label class="form-label">Start date</label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
        <div class="col-md-3"><label class="form-label">End date</label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="bi bi-funnel" aria-hidden="true"></i> Apply filters</button></div>
        <div class="col-12"><label class="form-check-label"><input type="checkbox" class="form-check-input" name="missing" value="1" <?= $missing ? 'checked' : '' ?>> Missing checkouts only</label></div>
    </form>
</section>

<section class="panel">
    <p class="text-secondary"><?= (int) $total ?> records · Page <?= (int) $page ?> of <?= (int) $pages ?></p>
    <?php if (!$records): ?>
        <?php partial('empty_state', ['icon' => 'bi-clock-history', 'title' => 'No attendance records', 'message' => $all ? 'Records will appear here after employees clock in.' : 'Your records will appear here after you clock in.']); ?>
    <?php else: ?>
    <?php $correctionModals = ''; ?>
    <div class="table-responsive">
        <table class="table align-middle">
            <caption class="visually-hidden">Attendance records</caption>
            <thead><tr><th scope="col">Date</th><th scope="col">Employee</th><th scope="col">Clock in</th><th scope="col">Clock out</th><th scope="col">Total</th><th scope="col">Flags</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($records as $record): ?>
                <tr>
                    <td><?= e($record['attendance_date']) ?></td>
                    <td><?= e($record['legal_name']) ?><div class="small text-secondary"><?= e($record['employee_number']) ?></div></td>
                    <td><?= e($record['clock_in_at']) ?></td>
                    <td><?= e($record['clock_out_at']) ?></td>
                    <td><?= $record['total_minutes'] ? e(number_format($record['total_minutes'] / 60, 2)) . 'h' : '' ?></td>
                    <td class="flag-list">
                        <?php if ($record['late_arrival']): ?><span class="badge text-bg-warning">Late</span><?php endif; ?>
                        <?php if ($record['early_leaving']): ?><span class="badge text-bg-warning">Early</span><?php endif; ?>
                        <?php if (!$record['clock_out_at']): ?><span class="badge text-bg-danger">Open</span><?php endif; ?>
                        <?php if ($record['missing_checkout']): ?><span class="badge text-bg-danger">Missing checkout</span><?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if (can('correct_attendance')): ?><button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#correct<?= e($record['id']) ?>" aria-label="Correct attendance for <?= e($record['legal_name']) ?> on <?= e($record['attendance_date']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></button><?php endif; ?>
                    </td>
                </tr>
                <?php if (can('correct_attendance')): ?>
                <?php ob_start(); ?>
                <div class="modal fade" id="correct<?= e($record['id']) ?>" tabindex="-1" aria-labelledby="correctTitle<?= e($record['id']) ?>" aria-hidden="true">
                    <div class="modal-dialog"><form method="post" action="<?= url('attendance/correct') ?>" class="modal-content">
                        <?= csrf_field() ?><input type="hidden" name="attendance_record_id" value="<?= e($record['id']) ?>">
                        <div class="modal-header"><h2 class="modal-title h5" id="correctTitle<?= e($record['id']) ?>">Correct <?= e($record['legal_name']) ?>’s attendance</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close correction dialog"></button></div>
                        <div class="modal-body vstack gap-3">
                            <p class="text-secondary mb-0">Update the record for <?= e($record['attendance_date']) ?>. The reason is saved in the activity log.</p>
                            <div><label class="form-label">Corrected clock-in</label><input class="form-control" type="datetime-local" name="clock_in_at" value="<?= e($record['clock_in_at'] ? date('Y-m-d\TH:i', strtotime($record['clock_in_at'])) : '') ?>"></div>
                            <div><label class="form-label">Corrected clock-out</label><input class="form-control" type="datetime-local" name="clock_out_at" value="<?= e($record['clock_out_at'] ? date('Y-m-d\TH:i', strtotime($record['clock_out_at'])) : '') ?>"></div>
                            <div><label class="form-label">Reason for correction</label><textarea class="form-control" name="reason" maxlength="2000" required></textarea></div>
                        </div>
                        <div class="modal-footer"><button class="btn btn-primary">Save attendance correction</button></div>
                    </form></div>
                </div>
                <?php $correctionModals .= ob_get_clean(); ?>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $correctionModals ?>
    <?php if ($pages > 1): ?>
        <nav aria-label="Attendance pages" class="d-flex gap-2 mt-3">
            <?php if ($page > 1): ?><a class="btn btn-outline-primary" href="<?= e(url('attendance?' . http_build_query($filters + ['page' => $page - 1]))) ?>">Previous</a><?php endif; ?>
            <?php if ($page < $pages): ?><a class="btn btn-outline-primary" href="<?= e(url('attendance?' . http_build_query($filters + ['page' => $page + 1]))) ?>">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>
