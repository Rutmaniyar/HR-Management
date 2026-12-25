<?php
$labels = ['check' => 'Safety check', 'event' => 'Incident follow-up', 'risk' => 'Risk', 'certificate' => 'Certificate expires', 'field' => 'Custom field', 'task' => 'Task', 'return' => 'Return to work'];
$ownerNames = array_column($owners, 'name', 'id');
?>
<section class="panel mb-4" id="reviews">
    <h2 class="h5"><?= $path === 'safety' ? 'Safety follow-up' : 'Open reviews and tasks' ?></h2>
    <?php if (!$reviews): ?>
        <p class="text-secondary">No outstanding items on this page.</p>
    <?php else: ?>
        <p class="text-secondary"><?= $path === 'safety'
            ? 'Review open incidents and risks, pending checks and certificates due within 60 days. Closing a review leaves the original expiry date unchanged.'
            : 'HR can transfer unfinished work here. Complete tasks and return-to-work checks in their original sections.' ?></p>
        <?php foreach (array_slice($reviews, 0, 10) as $row): ?>
            <?php
            $key = $row['kind'] . '-' . $row['id'] . '-' . $row['employee_id'];
            $deadline = $row['due_date'];
            $late = $deadline && $deadline < date('Y-m-d');
            ?>
            <details class="border-top py-2">
                <summary class="py-2">
                    <strong><?= e($row['title']) ?></strong>
                    <span class="small text-secondary"><?= e($labels[$row['kind']]) ?> · <?= e($ownerNames[$row['owner_id'] ?? 0] ?? 'Needs owner') ?></span>
                    <span class="small <?= $late ? 'text-danger' : 'text-secondary' ?>"><?= $late ? 'Overdue' : 'Due' ?> <?= e($deadline ?: 'date missing') ?></span>
                </summary>
                <form method="post" action="<?= e(url($path . '/reviews')) ?>" class="row g-2 align-items-end py-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="reviews" value="<?= e($reviewPage) ?>">
                    <?php foreach (['id', 'employee_id', 'kind'] as $name): ?>
                        <input type="hidden" name="<?= e($name) ?>" value="<?= e($row[$name]) ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="previous_owner" value="<?= e($row['owner_id'] ?? '') ?>">
                    <div class="col-sm">
                        <label class="form-label" for="owner-<?= e($key) ?>">Owner</label>
                        <select class="form-select" id="owner-<?= e($key) ?>" name="owner" required>
                            <option value="">Choose an owner</option>
                            <?php foreach ($owners as $person): ?>
                                <option value="<?= e($person['id']) ?>" <?= (int) $person['id'] === (int) $row['owner_id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($row['kind'] !== 'certificate'): ?>
                        <div class="col-sm">
                            <label class="form-label" for="due-<?= e($key) ?>">Due date</label>
                            <input type="date" class="form-control" id="due-<?= e($key) ?>" name="due" value="<?= e($deadline ?: '') ?>" required>
                        </div>
                    <?php endif; ?>
                    <div class="col-auto"><button class="btn btn-outline-primary" name="action" value="assign">Save assignment</button></div>
                    <?php if (in_array($row['kind'], ['field', 'risk', 'event', 'certificate'], true)): ?>
                        <div class="col-auto"><button class="btn btn-outline-success" name="action" value="close" data-confirm="Close this review?" formnovalidate>Close review</button></div>
                    <?php endif; ?>
                </form>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($reviewPage > 1 || count($reviews) > 10): ?>
        <nav class="d-flex gap-3 align-items-center mt-2" aria-label="Review pages">
            <?php if ($reviewPage > 1): ?><a href="<?= e(url($path . '?reviews=' . ($reviewPage - 1) . '#reviews')) ?>">Previous</a><?php endif; ?>
            Page <?= e($reviewPage) ?>
            <?php if (count($reviews) > 10): ?><a href="<?= e(url($path . '?reviews=' . ($reviewPage + 1) . '#reviews')) ?>">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
