<?php
$expenseOld = is_array($_SESSION['_expense_old'] ?? null) ? $_SESSION['_expense_old'] : [];
$admin = \App\Core\Auth::hasRole('company_admin');
$submittedTotals = array_map(static fn (array $row): string => $row['currency'] . ' ' . number_format((float) $row['total'], 2), $currencyTotals ?? []);
$submittedValue = count($submittedTotals) === 1 ? $submittedTotals[0] : count($submittedTotals) . ' currencies';
$submittedHint = count($submittedTotals) > 1 ? implode(' · ', $submittedTotals) : null;
$renderOptions = static function (array $options, ?string $selected = null, ?string $placeholder = null): string {
    $html = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($options as $value => $label) {
        $isSelected = (string) $selected === (string) $value ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $isSelected . '>' . e($label) . '</option>';
    }
    return $html;
};
partial('page_header', ['title' => 'Expenses', 'subtitle' => 'Submit expenses, review decisions, and track reimbursement']);
?>

<div class="row g-3 mb-4">
    <?php foreach ([['Claims','claims','bi-receipt','primary'],['Total submitted','total','bi-cash-stack','teal'],['Awaiting approval','awaiting_approval','bi-hourglass-split','amber'],['Ready to reimburse','ready','bi-check2-circle','rose']] as $item): ?>
        <div class="col-6 col-xl-3"><?php partial('metric_card', ['label' => $item[0], 'value' => $item[1] === 'total' ? $submittedValue : ($summary[$item[1]] ?? 0), 'hint' => $item[1] === 'total' ? $submittedHint : null, 'icon' => $item[2], 'tone' => $item[3]]); ?></div>
    <?php endforeach; ?>
</div>

<?php if ($all): ?>
<section class="panel mb-4">
    <h2 class="h5">Expense policy</h2>
    <p class="text-secondary">Monetary limits apply separately in each claim currency; amounts are not converted.</p>
    <form method="post" action="<?= url('expenses/policies') ?>" class="row g-3 align-items-end">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label" for="policy-name">Policy name</label><input class="form-control" id="policy-name" name="name" maxlength="190" required></div>
        <div class="col-md-2"><label class="form-label" for="policy-category">Category <span class="text-secondary">(optional)</span></label><input class="form-control" id="policy-category" name="category" maxlength="120"></div>
        <div class="col-md-2"><label class="form-label" for="policy-claim-limit">Per-claim limit</label><input class="form-control" id="policy-claim-limit" type="number" name="per_claim_limit" min="0" step="0.01"></div>
        <div class="col-md-2"><label class="form-label" for="policy-month-limit">Monthly limit</label><input class="form-control" id="policy-month-limit" type="number" name="monthly_limit" min="0" step="0.01"></div>
        <div class="col-md-2"><label class="form-label" for="policy-mileage-rate">Mileage rate</label><input class="form-control" id="policy-mileage-rate" type="number" name="mileage_rate" min="0" max="1000" step="0.0001"></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-plus-circle" aria-hidden="true"></i> Add policy</button></div>
    </form>
    <?php if ($policies): ?><div class="d-flex flex-wrap gap-2 mt-3"><?php foreach ($policies as $policy): ?><span class="badge text-bg-light border"><?= e($policy['name']) ?><?= $policy['category'] ? ': ' . e($policy['category']) : '' ?><?= $policy['mileage_rate'] !== null ? ' · mileage ' . e($policy['mileage_rate']) : '' ?></span><?php endforeach; ?></div><?php endif; ?>
</section>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h2 class="h5">Submit an expense claim</h2>
            <?php if ($policies): ?>
                <details class="mb-3">
                    <summary>Spending limits and mileage rates</summary>
                    <p class="form-text">Limits apply per currency. The monthly limit includes other categories. Category rules take priority over general rules.</p>
                    <ul>
                    <?php foreach ($policies as $rule): ?>
                        <li><?= e($rule['category'] ?: 'General') ?> · <?= e($rule['name']) ?>
                        <?php if ($rule['per_claim_limit'] !== null): ?> · per claim <?= e($rule['per_claim_limit']) ?><?php endif; ?>
                        <?php if ($rule['monthly_limit'] !== null): ?> · per month <?= e($rule['monthly_limit']) ?><?php endif; ?>
                        <?php if ($rule['mileage_rate'] !== null): ?> · distance × <?= e($rule['mileage_rate']) ?><?php endif; ?></li>
                    <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
            <?php if ($expenseOld): ?><p class="form-text">Your entries are restored. Attach the receipt again before submitting.</p><?php endif; ?>
            <form method="post" action="<?= url('expenses') ?>" enctype="multipart/form-data" class="vstack gap-3">
                <?= csrf_field() ?>
                <?php if ($all): ?><div><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (string) ($expenseOld['employee_id'] ?? '') === (string) $employee['id'] ? 'selected' : '' ?>><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div><label class="form-label">Claim title</label><input class="form-control" name="title" value="<?= e($expenseOld['title'] ?? '') ?>" maxlength="190" required></div>
                <div class="row g-2"><div class="col"><label class="form-label">Expense date</label><input class="form-control" type="date" name="claim_date" value="<?= e($expenseOld['claim_date'] ?? date('Y-m-d')) ?>" required></div><div class="col"><label class="form-label">Currency</label><select class="form-select" name="currency" required><?= $renderOptions($currencies ?? [], $expenseOld['currency'] ?? 'GBP', 'Select currency') ?></select></div></div>
                <div><label class="form-label">Category</label><input class="form-control" name="category" value="<?= e($expenseOld['category'] ?? '') ?>" maxlength="120" required></div>
                <div><label class="form-label">Amount <span class="text-secondary">(required unless mileage)</span></label><input class="form-control" name="amount" type="number" min="0.01" max="9999999999.99" step="0.01" value="<?= e($expenseOld['amount'] ?? '') ?>"></div>
                <details class="border rounded p-3" <?= !empty($expenseOld['mileage_distance']) ? 'open' : '' ?>>
                    <summary class="fw-semibold">Mileage claim</summary>
                    <p class="form-text mt-2">If distance is entered, the active mileage policy calculates and replaces the amount.</p>
                    <div class="vstack gap-2">
                        <div class="row g-2"><div class="col"><label class="form-label" for="mileage-distance">Distance</label><input class="form-control" id="mileage-distance" type="number" name="mileage_distance" min="0.01" max="100000" step="0.01" value="<?= e($expenseOld['mileage_distance'] ?? '') ?>"></div><div class="col"><label class="form-label" for="distance-unit">Unit</label><select class="form-select" id="distance-unit" name="distance_unit"><option value="mile" <?= ($expenseOld['distance_unit'] ?? '') === 'mile' ? 'selected' : '' ?>>Miles</option><option value="kilometre" <?= ($expenseOld['distance_unit'] ?? '') === 'kilometre' ? 'selected' : '' ?>>Kilometres</option></select></div></div>
                        <div><label class="form-label" for="start-location">Start location</label><input class="form-control" id="start-location" name="start_location" maxlength="190" value="<?= e($expenseOld['start_location'] ?? '') ?>"></div>
                        <div><label class="form-label" for="destination">Destination</label><input class="form-control" id="destination" name="destination" maxlength="190" value="<?= e($expenseOld['destination'] ?? '') ?>"></div>
                    </div>
                </details>
                <div><label class="form-label">Description <span class="text-secondary">(optional)</span></label><textarea class="form-control" name="description" maxlength="255"><?= e($expenseOld['description'] ?? '') ?></textarea></div>
                <div><label class="form-label">Receipt <span class="text-secondary">(optional)</span></label><input class="form-control" type="file" name="receipt" accept="image/png,image/jpeg,application/pdf"><div class="form-text">Accepted formats: PNG, JPG, or PDF.</div></div>
                <div class="alert alert-light border py-2 mb-0"><i class="bi bi-stars" aria-hidden="true"></i> AI receipt extraction is disabled until an approved provider and credentials are supplied.</div>
                <button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Submit expense claim</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <h2 class="h5">Expense claims</h2>
            <?php if (!$claims): ?>
                <?php partial('empty_state', ['icon' => 'bi-receipt', 'title' => 'No expense claims', 'message' => $all ? 'Claims will appear here after employees submit them.' : 'Your submitted claims and reimbursement progress will appear here.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Expense claims',
                    'rows' => $claims,
                    'columns' => [
                        ['label' => 'Claim number', 'key' => 'claim_number'],
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Title', 'key' => 'title'],
                        ['label' => 'Amount', 'render' => fn ($claim) => ($claim['distance'] !== null ? e($claim['distance'] . ' ' . $claim['distance_unit'] . ' × ' . $claim['rate']) . '<br>' : '') . e($claim['currency']) . ' ' . e($claim['total_amount'])],
                        ['label' => 'Status', 'render' => fn ($claim) => '<span class="badge text-bg-light border">' . e(ucwords(str_replace('_', ' ', $claim['status']))) . '</span>'],
                        ['label' => 'Review', 'render' => fn ($claim) => match ($claim['status']) {
                            'submitted' => e($claim['manager_name'] ?: 'Company admin'),
                            'manager_approved' => 'HR review',
                            default => e($claim['reviewer'] ?: '—'),
                        }],
                        ['label' => 'Decision note', 'render' => fn ($claim) => e($claim['notes'] ?: '—')],
                        ['label' => 'Reimbursement', 'render' => fn ($claim) => e(ucwords(str_replace('_', ' ', $claim['reimbursement_status'])))],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => function ($claim) use ($admin) {
                            $managerId = (int) (current_user()['employee_id'] ?? 0);
                            $managerStage = $claim['status'] === 'submitted' && ($admin || ($managerId > 0 && (int) ($claim['manager_id'] ?? 0) === $managerId));
                            $hrStage = $claim['status'] === 'manager_approved' && can('manage_expenses');
                            if (!can('approve_expenses') || (!$managerStage && !$hrStage)) {
                                return '';
                            }
                            return '<form method="post" action="' . e(url('expenses/approve')) . '" class="d-inline-flex flex-wrap gap-1">'
                                . csrf_field()
                                . '<input type="hidden" name="id" value="' . e($claim['id']) . '">'
                                . '<input class="form-control form-control-sm" name="note" maxlength="2000" aria-label="Decision note for ' . e($claim['claim_number']) . '" placeholder="Reason if rejecting">'
                                . '<button class="btn btn-sm btn-outline-success" name="decision" value="approve" data-confirm="' . ($managerStage ? 'Send expense claim ' . e($claim['claim_number']) . ' to HR review?' : 'Approve expense claim ' . e($claim['claim_number']) . ' for reimbursement?') . '"><i class="bi bi-check2" aria-hidden="true"></i> ' . ($managerStage ? 'Send to HR' : 'Approve for reimbursement') . '</button>'
                                . '<button class="btn btn-sm btn-outline-danger" name="decision" value="reject" data-confirm="Reject expense claim ' . e($claim['claim_number']) . '? This will close the claim."><i class="bi bi-x" aria-hidden="true"></i> Reject</button>'
                                . '</form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php unset($_SESSION['_expense_old']); ?>
