<?php ob_start(); ?>
<a class="btn btn-outline-secondary" href="<?= url('reports/export?type=employees') ?>"><i class="bi bi-download" aria-hidden="true"></i> Export employees CSV</a>
<?php if ($payroll): ?>
<a class="btn btn-outline-secondary" href="<?= url('reports/export?type=payroll') ?>"><i class="bi bi-download" aria-hidden="true"></i> Export payroll CSV</a>
<?php endif; ?>
<?php if ($hr): ?>
<a class="btn btn-outline-secondary" href="<?= url('reports/export?type=demographics') ?>"><i class="bi bi-download" aria-hidden="true"></i> Export demographics</a>
<a class="btn btn-outline-secondary" href="<?= url('reports/export?type=burnout') ?>"><i class="bi bi-download" aria-hidden="true"></i> Export wellbeing indicators</a>
<?php endif; ?>
<?php $reportActions = ob_get_clean(); ?>
<?php partial('page_header', ['title' => 'Reports', 'subtitle' => 'Review workforce totals, attendance exceptions, payroll, and document expiry', 'actions' => $reportActions]); ?>
<div class="row g-3 mb-4">
    <?php foreach ([['Employees','employees','bi-people','primary'],['Active employees','active','bi-person-check','teal'],['Late this month','late_month','bi-clock-history','amber'],['Net payroll','payroll_net','bi-cash-stack','rose'],['Wellbeing flags','burnout_flags','bi-heart-pulse','amber']] as $card): if (($card[1] === 'payroll_net' && !$payroll) || ($card[1] === 'burnout_flags' && !$hr)) continue; ?>
        <div class="col-6 col-lg"><?php partial('metric_card', ['label' => $card[0], 'value' => $summary[$card[1]], 'icon' => $card[2], 'tone' => $card[3]]); ?></div>
    <?php endforeach; ?>
</div>
<?php if ($hr): ?>
<section class="panel">
    <h2 class="h5">Expiring documents</h2>
    <?php if (count($expiring) === 100): ?><p>Showing the first 100 records by expiry date.</p><?php endif; ?>
    <?php if (!$expiring): ?>
        <?php partial('empty_state', ['icon' => 'bi-file-earmark-medical', 'title' => 'No upcoming document expiries', 'message' => 'Documents expiring in the next 90 days will appear here.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Expiring documents (first 100 by expiry date)',
            'rows' => $expiring,
            'columns' => [
                ['label' => 'Employee', 'key' => 'legal_name'],
                ['label' => 'Document', 'key' => 'document_type'],
                ['label' => 'Expiry', 'key' => 'expiry_date'],
            ],
        ]); ?>
    <?php endif; ?>
</section>

<div class="row g-4 mt-1">
    <div class="col-xl-5">
        <section class="panel h-100">
            <h2 class="h5">Workforce demographics</h2>
            <p class="text-secondary">Aggregated workforce characteristics help identify representation gaps without exposing private detail on this screen.</p>
            <?php foreach (['gender' => 'Gender', 'nationality' => 'Nationality', 'employment_type' => 'Employment type'] as $key => $label): ?>
                <h3 class="h6 mt-4"><?= e($label) ?></h3>
                <?php if (!$demographics[$key]): ?><p class="small text-secondary">No data recorded.</p><?php else: ?>
                    <div class="vstack gap-2"><?php foreach ($demographics[$key] as $row): ?><div class="d-flex justify-content-between border-bottom pb-2"><span><?= e($row['label']) ?></span><strong><?= e($row['total']) ?></strong></div><?php endforeach; ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="panel h-100">
            <h2 class="h5">Wellbeing and burnout indicators</h2><p>Showing up to 100 employees. The total includes all matches. Demographic groups smaller than five are hidden in summaries.</p>
            <div class="alert alert-light border">This is an operational prompt, not a medical assessment. A flag means one or more signals were observed: more than 168 recorded hours in 28 days, 3 late arrivals in 28 days, or 3 sickness days in 90 days.</div>
            <?php if ($summary['burnout_flags'] > count($burnout)): ?><p>Showing the first 100 of <?= (int) $summary['burnout_flags'] ?> flagged employees.</p><?php endif; ?>
            <?php if (!$burnout): ?>
                <?php partial('empty_state', ['icon' => 'bi-heart-pulse', 'title' => 'No wellbeing flags', 'message' => 'No employee currently crosses an operational wellbeing threshold.']); ?>
            <?php else: ?>
                <?php partial('data_table', ['caption' => 'Employee wellbeing indicators (first 100)', 'rows' => $burnout, 'columns' => [
                    ['label' => 'Employee', 'key' => 'legal_name'],
                    ['label' => 'Hours in 28 days', 'render' => static fn ($row) => e(number_format($row['minutes_28d'] / 60, 1))],
                    ['label' => 'Late arrivals', 'key' => 'late_28d'],
                    ['label' => 'Sick days', 'key' => 'sick_days_90d'],
                    ['label' => 'Signals', 'render' => static fn ($row) => '<span class="badge text-bg-warning">' . e($row['risk_signals']) . '</span>'],
                ]]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php endif; ?>
