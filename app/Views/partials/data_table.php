<?php
$rows = $rows ?? [];
$columns = $columns ?? [];
$empty = $empty ?? [
    'icon' => 'bi-inbox',
    'title' => 'No records found',
    'message' => 'Create a record or adjust your filters.',
];
$caption = $caption ?? ($empty['title'] ?? 'Data table');
?>
<?php if (!$rows): ?>
    <?php partial('empty_state', $empty); ?>
<?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle">
            <caption class="visually-hidden"><?= e($caption) ?></caption>
            <thead>
            <tr>
                <?php foreach ($columns as $column): ?>
                    <?php
                    $label = $column['label'] ?? '';
                    $srLabel = $column['srLabel'] ?? $label;
                    ?>
                    <th scope="col" class="<?= e($column['class'] ?? '') ?>">
                        <?php if ($label !== ''): ?>
                            <?= e($label) ?>
                        <?php elseif ($srLabel !== ''): ?>
                            <span class="visually-hidden"><?= e($srLabel) ?></span>
                        <?php endif; ?>
                    </th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <?php foreach ($columns as $column): ?>
                        <?php
                        $key = $column['key'] ?? null;
                        $value = $key !== null ? ($row[$key] ?? '') : '';
                        if (!empty($column['render']) && is_callable($column['render'])) {
                            $cell = (string) $column['render']($row);
                        } elseif (!empty($column['escape']) && $column['escape'] === false) {
                            $cell = (string) $value;
                        } else {
                            $cell = e((string) $value);
                        }
                        ?>
                        <td class="<?= e($column['class'] ?? '') ?>"><div class="table-cell-value"><?= $cell ?></div></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
