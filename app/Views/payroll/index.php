<?php partial('page_header', ['title' => 'Payroll', 'subtitle' => 'Create pay periods, generate payroll, and review payslips']); ?>

<section class="panel mb-4">
    <h2 class="h5">Publication policy</h2>
    <p><?= $dual ? 'A different payroll officer must publish each draft.' : 'Single operator permitted. The preparer may publish the draft.' ?></p>
    <?php if (\App\Core\Auth::hasRole('company_admin')): ?>
    <details><summary>Change approval policy</summary>
        <form class="vstack gap-2 mt-2" method="post" action="<?= url('payroll/approval-policy') ?>">
            <?= csrf_field() ?>
            <label for="pay-mode">Approval</label>
            <select id="pay-mode" name="mode" class="form-select"><option value="dual">Two people</option><option value="single" <?= !$dual ? 'selected' : '' ?>>Single operator</option></select>
            <label for="pay-reason">Approval reason (recorded in the audit log)</label>
            <input id="pay-reason" name="reason" class="form-control" maxlength="300" required>
            <button class="btn btn-outline-primary" data-confirm="Change approval rules for all unpublished drafts?">Save approval policy</button>
        </form>
    </details>
    <?php endif; ?>
</section>
<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel mb-4" id="new-payroll-period">
            <h2 class="h5">Create a payroll period</h2>
            <form method="post" action="<?= url('payroll/periods') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Name</label><input class="form-control" name="name" maxlength="160" required></div>
                <div class="row g-2"><div class="col"><label class="form-label">Start date</label><input class="form-control" type="date" name="start_date" required></div><div class="col"><label class="form-label">End date</label><input class="form-control" type="date" name="end_date" required></div></div>
                <div><label class="form-label">Pay date</label><input class="form-control" type="date" name="pay_date"></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create payroll period</button>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Run payroll</h2>
            <form method="post" action="<?= url('payroll/run') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Period</label><select class="form-select" name="payroll_period_id" required <?= !$openPeriods ? 'disabled' : '' ?>><?php foreach ($openPeriods as $period): ?><option value="<?= e($period['id']) ?>"><?= e($period['name']) ?></option><?php endforeach; ?></select></div>
                <?php if (!$openPeriods): ?><div class="form-text">Create an open period before generating payroll.</div><?php endif; ?>
                <button class="btn btn-success" data-confirm="Generate payroll for the selected period? This will create payslips for every eligible employee." <?= !$openPeriods ? 'disabled' : '' ?>><i class="bi bi-play-circle" aria-hidden="true"></i> Generate payroll</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel mb-4">
            <h2 class="h5">Payroll runs</h2>
            <p>Review base salaries and exclusions before publishing. Automatic statutory deductions are not included. Changes compare net pay with the previous published period.</p>
            <?php
            $previous = null;
            foreach (array_reverse(array_keys($runs)) as $i) {
                $runs[$i]['change'] = $previous === null ? 'No comparison' : number_format($runs[$i]['net'] - $previous, 2);
                if ($runs[$i]['status'] === 'approved') {
                    $previous = $runs[$i]['net'];
                }
            }
            ?>
            <?php if (!$runs): ?>
                <?php partial('empty_state', ['icon' => 'bi-cash-stack', 'title' => 'No payroll runs', 'message' => 'Create a payroll period, then generate payroll for eligible employees.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Payroll runs',
                    'rows' => $runs,
                    'columns' => [
                        ['label' => 'ID', 'render' => fn ($run) => '#' . e($run['id'])],
                        ['label' => 'Period', 'key' => 'period_name'],
                        ['label' => 'Status', 'render' => fn ($run) => e(ucwords(str_replace('_', ' ', $run['status'])))],
                        ['label' => 'Prepared by', 'key' => 'creator'],
                        ['label' => 'Payslips', 'key' => 'people'],
                        ['label' => 'Gross', 'key' => 'gross', 'class' => 'text-end'],
                        ['label' => 'Deductions', 'key' => 'deductions', 'class' => 'text-end'],
                        ['label' => 'Net', 'key' => 'net', 'class' => 'text-end'],
                        ['label' => 'Change', 'key' => 'change', 'class' => 'text-end'],
                        ['label' => 'Active staff without payslips', 'render' => fn ($run) => e($run['missing'] ?? '—')],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => fn ($run) => $run['status'] === 'draft'
                            ? '<form method="post" action="' . e(url('payroll/runs/publish')) . '">' . csrf_field() . '<input type="hidden" name="payroll_run_id" value="' . e($run['id']) . '"><button class="btn btn-sm btn-primary" data-confirm="Publish this reviewed payroll run? Employees will be able to view its payslips." aria-label="Publish payroll run ' . e($run['id']) . '">Publish</button></form>'
                            : ''],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
        <section class="panel">
            <h2 class="h5">Payslips</h2>
            <?php if (!$payslips): ?>
                <?php partial('empty_state', ['icon' => 'bi-file-earmark-text', 'title' => 'No payslips generated', 'message' => 'Payslips appear after a payroll run has salary assignments to process.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Payslips',
                    'rows' => $payslips,
                    'columns' => [
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Period', 'key' => 'period_name'],
                        ['label' => 'Gross', 'key' => 'gross_pay'],
                        ['label' => 'Deductions', 'key' => 'total_deductions'],
                        ['label' => 'Net', 'key' => 'net_pay'],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => fn ($payslip) => '<a class="btn btn-sm btn-outline-primary" aria-label="Open payslip for ' . e($payslip['legal_name']) . '" href="' . e(url('payroll/payslip/' . $payslip['id'])) . '"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></a>'],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
