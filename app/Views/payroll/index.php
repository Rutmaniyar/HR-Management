<?php partial('page_header', ['title' => 'Payroll', 'subtitle' => 'Periods, runs, salary assignments, and payslips']); ?>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel mb-4">
            <h2 class="h5">New Period</h2>
            <form method="post" action="<?= url('payroll/periods') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Name</label><input class="form-control" name="name" required></div>
                <div class="row g-2"><div class="col"><label class="form-label">Start</label><input class="form-control" type="date" name="start_date" required></div><div class="col"><label class="form-label">End</label><input class="form-control" type="date" name="end_date" required></div></div>
                <div><label class="form-label">Pay date</label><input class="form-control" type="date" name="pay_date"></div>
                <button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Create</button>
            </form>
        </section>
        <section class="panel">
            <h2 class="h5">Run Payroll</h2>
            <form method="post" action="<?= url('payroll/run') ?>" class="vstack gap-3">
                <?= csrf_field() ?>
                <div><label class="form-label">Period</label><select class="form-select" name="payroll_period_id"><?php foreach ($periods as $period): ?><option value="<?= e($period['id']) ?>"><?= e($period['name']) ?></option><?php endforeach; ?></select></div>
                <button class="btn btn-success"><i class="bi bi-play-circle" aria-hidden="true"></i> Generate</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel mb-4">
            <h2 class="h5">Runs</h2>
            <?php if (!$runs): ?>
                <?php partial('empty_state', ['icon' => 'bi-cash-stack', 'title' => 'No payroll runs', 'message' => 'Create a payroll period and run payroll, or seed demo data during installation to preview payslips.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Payroll runs',
                    'rows' => $runs,
                    'columns' => [
                        ['label' => 'ID', 'render' => fn ($run) => '#' . e($run['id'])],
                        ['label' => 'Period', 'key' => 'period_name'],
                        ['label' => 'Status', 'key' => 'status'],
                        ['label' => 'Created', 'key' => 'created_at'],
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
