<?php
$renderOptions = static function (array $options, ?string $selected = null, ?string $placeholder = null): string {
    $html = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($options as $value => $label) {
        $isSelected = (string) $selected === (string) $value ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $isSelected . '>' . e($label) . '</option>';
    }
    return $html;
};
partial('page_header', ['title' => 'Expenses', 'subtitle' => 'Claims, receipts, approvals, and reimbursement status']);
?>

<div class="row g-4">
    <div class="col-lg-4">
        <section class="panel">
            <h2 class="h5">Submit Claim</h2>
            <form method="post" action="<?= url('expenses') ?>" enctype="multipart/form-data" class="vstack gap-3">
                <?= csrf_field() ?>
                <?php if ($all): ?><div><label class="form-label">Employee</label><select class="form-select" name="employee_id"><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>"><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
                <div><label class="form-label">Title</label><input class="form-control" name="title" required></div>
                <div class="row g-2"><div class="col"><label class="form-label">Date</label><input class="form-control" type="date" name="claim_date" value="<?= e(date('Y-m-d')) ?>" required></div><div class="col"><label class="form-label">Currency</label><select class="form-select" name="currency" required><?= $renderOptions($currencies ?? [], 'GBP', 'Select currency') ?></select></div></div>
                <div><label class="form-label">Category</label><input class="form-control" name="category" required></div>
                <div><label class="form-label">Amount</label><input class="form-control" name="amount" type="number" step="0.01" required></div>
                <div><label class="form-label">Description</label><textarea class="form-control" name="description"></textarea></div>
                <div><label class="form-label">Receipt</label><input class="form-control" type="file" name="receipt"></div>
                <button class="btn btn-primary"><i class="bi bi-send" aria-hidden="true"></i> Submit</button>
            </form>
        </section>
    </div>
    <div class="col-lg-8">
        <section class="panel">
            <h2 class="h5">Claims</h2>
            <?php if (!$claims): ?>
                <?php partial('empty_state', ['icon' => 'bi-receipt', 'title' => 'No expense claims', 'message' => 'Submit a receipt or seed demo data during installation to preview expense approvals.']); ?>
            <?php else: ?>
                <?php partial('data_table', [
                    'caption' => 'Expense claims',
                    'rows' => $claims,
                    'columns' => [
                        ['label' => '#', 'key' => 'claim_number'],
                        ['label' => 'Employee', 'key' => 'legal_name'],
                        ['label' => 'Title', 'key' => 'title'],
                        ['label' => 'Amount', 'render' => fn ($claim) => e($claim['currency']) . ' ' . e($claim['total_amount'])],
                        ['label' => 'Status', 'render' => fn ($claim) => '<span class="badge text-bg-light border">' . e($claim['status']) . '</span>'],
                        ['label' => 'Reimbursement', 'key' => 'reimbursement_status'],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => function ($claim) {
                            if (!can('approve_expenses') || !in_array($claim['status'], ['submitted', 'manager_approved'], true)) {
                                return '';
                            }
                            return '<form method="post" action="' . e(url('expenses/approve')) . '" class="d-inline-flex gap-1">'
                                . csrf_field()
                                . '<input type="hidden" name="id" value="' . e($claim['id']) . '">'
                                . '<button class="btn btn-sm btn-outline-success" name="decision" value="approve" aria-label="Approve expense claim ' . e($claim['claim_number']) . '"><i class="bi bi-check2" aria-hidden="true"></i></button>'
                                . '<button class="btn btn-sm btn-outline-danger" name="decision" value="reject" aria-label="Reject expense claim ' . e($claim['claim_number']) . '"><i class="bi bi-x" aria-hidden="true"></i></button>'
                                . '</form>';
                        }],
                    ],
                ]); ?>
            <?php endif; ?>
        </section>
    </div>
</div>
