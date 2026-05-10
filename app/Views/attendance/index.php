<?php ob_start(); ?>
    <div class="d-flex gap-2">
        <?php if (can('clock_attendance')): ?>
            <?php if ($openAttendance): ?><form method="post" action="<?= url('attendance/clock-out') ?>"><?= csrf_field() ?><button class="btn btn-danger"><i class="bi bi-stop-circle" aria-hidden="true"></i> Clock out</button></form><?php else: ?><form method="post" action="<?= url('attendance/clock-in') ?>" data-geo-form><?= csrf_field() ?><input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="location_accuracy"><button class="btn btn-success"><i class="bi bi-play-circle" aria-hidden="true"></i> Clock in</button></form><?php endif; ?>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= url('attendance/export') ?>"><i class="bi bi-download" aria-hidden="true"></i> CSV</a>
    </div>
<?php $attendanceActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Attendance', 'subtitle' => 'Daily records, missing checkouts, late arrivals, and corrections', 'actions' => $attendanceActions]); ?>

<section class="panel mb-4">
    <form class="row g-3">
        <?php if ($all): ?><div class="col-md-4"><label class="form-label">Employee</label><select class="form-select" name="employee_id"><option value="">All employees</option><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (int)$employeeId === (int)$employee['id'] ? 'selected' : '' ?>><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <div class="col-md-3"><label class="form-label">From</label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
        <div class="col-md-3"><label class="form-label">To</label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100" aria-label="Apply attendance filters"><i class="bi bi-funnel" aria-hidden="true"></i></button></div>
    </form>
</section>

<section class="panel">
    <?php if (!$records): ?>
        <?php partial('empty_state', ['icon' => 'bi-clock-history', 'title' => 'No attendance records', 'message' => 'Clock in from the dashboard or seed demo data during installation to preview attendance reports.']); ?>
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
                        <div class="modal-header"><h2 class="modal-title h5" id="correctTitle<?= e($record['id']) ?>">Correct Attendance</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close correction dialog"></button></div>
                        <div class="modal-body vstack gap-3">
                            <div><label class="form-label">Clock in</label><input class="form-control" type="datetime-local" name="clock_in_at" value="<?= e($record['clock_in_at'] ? date('Y-m-d\TH:i', strtotime($record['clock_in_at'])) : '') ?>"></div>
                            <div><label class="form-label">Clock out</label><input class="form-control" type="datetime-local" name="clock_out_at" value="<?= e($record['clock_out_at'] ? date('Y-m-d\TH:i', strtotime($record['clock_out_at'])) : '') ?>"></div>
                            <div><label class="form-label">Reason</label><textarea class="form-control" name="reason" required></textarea></div>
                        </div>
                        <div class="modal-footer"><button class="btn btn-primary">Save Correction</button></div>
                    </form></div>
                </div>
                <?php $correctionModals .= ob_get_clean(); ?>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $correctionModals ?>
    <?php endif; ?>
</section>
