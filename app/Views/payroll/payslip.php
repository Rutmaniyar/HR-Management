<section class="panel payslip">
    <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
            <h1 class="h4">Payslip</h1>
            <p class="text-secondary mb-0"><?= e($payslip['period_name']) ?> · <?= e($payslip['start_date']) ?> to <?= e($payslip['end_date']) ?></p>
        </div>
        <button class="btn btn-outline-secondary print-hide" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Print or save PDF</button>
    </div>
    <div class="row mb-4">
        <div class="col-md-6"><strong><?= e($payslip['legal_name']) ?></strong><div class="text-secondary"><?= e($payslip['employee_number']) ?></div></div>
        <div class="col-md-6 text-md-end"><strong>Pay date</strong><div class="text-secondary"><?= e($payslip['pay_date']) ?></div></div>
    </div>
    <table class="table">
        <caption class="visually-hidden">Payslip earnings and deductions</caption>
        <thead><tr><th scope="col">Type</th><th scope="col">Label</th><th scope="col" class="text-end">Amount</th></tr></thead>
        <tbody><?php foreach ($items as $item): ?><tr><td><?= e($item['type']) ?></td><td><?= e($item['label']) ?></td><td class="text-end"><?= e($item['amount']) ?></td></tr><?php endforeach; ?></tbody>
        <tfoot><tr><th scope="row" colspan="2">Net Pay</th><td class="text-end fw-bold"><?= e($payslip['net_pay']) ?></td></tr></tfoot>
    </table>
</section>
