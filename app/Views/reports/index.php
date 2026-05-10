<?php ob_start(); ?>
<a class="btn btn-outline-secondary" href="<?= url('reports/export?type=employees') ?>"><i class="bi bi-download" aria-hidden="true"></i> Employees</a>
<a class="btn btn-outline-secondary" href="<?= url('reports/export?type=payroll') ?>"><i class="bi bi-download" aria-hidden="true"></i> Payroll</a>
<?php $reportActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Reports', 'subtitle' => 'Exports and operational summaries', 'actions' => $reportActions]); ?>
<div class="row g-3 mb-4">
    <?php foreach ([['Employees','employees','bi-people','primary'],['Active','active','bi-person-check','teal'],['Late this month','late_month','bi-clock-history','amber'],['Payroll net','payroll_net','bi-cash-stack','rose']] as $card): ?>
        <div class="col-6 col-lg-3"><?php partial('metric_card', ['label' => $card[0], 'value' => $summary[$card[1]], 'icon' => $card[2], 'tone' => $card[3]]); ?></div>
    <?php endforeach; ?>
</div>
<section class="panel">
    <h2 class="h5">Expiring Documents</h2>
    <?php if (!$expiring): ?>
        <?php partial('empty_state', ['icon' => 'bi-file-earmark-medical', 'title' => 'No upcoming document expiries', 'message' => 'Documents expiring in the next 90 days will appear here.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Expiring documents',
            'rows' => $expiring,
            'columns' => [
                ['label' => 'Employee', 'key' => 'legal_name'],
                ['label' => 'Document', 'key' => 'document_type'],
                ['label' => 'Expiry', 'key' => 'expiry_date'],
            ],
        ]); ?>
    <?php endif; ?>
</section>
