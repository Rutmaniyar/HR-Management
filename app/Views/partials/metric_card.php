<?php
$tone = $tone ?? 'primary';
$metricLabel = trim((string) ($label ?? '') . ': ' . (string) ($value ?? '0'));
$content = '<section class="metric metric-' . e($tone) . '" aria-label="' . e($metricLabel) . '">'
    . '<i class="bi ' . e($icon ?? 'bi-activity') . '" aria-hidden="true"></i>'
    . '<span>' . e($label ?? '') . '</span>'
    . '<strong>' . e((string) ($value ?? '0')) . '</strong>'
    . (!empty($hint) ? '<small>' . e($hint) . '</small>' : '')
    . '</section>';
?>
<?php if (!empty($href)): ?>
    <a class="metric-link" href="<?= e($href) ?>"><?= $content ?></a>
<?php else: ?>
    <?= $content ?>
<?php endif; ?>
