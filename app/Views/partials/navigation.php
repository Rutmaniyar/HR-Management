<?php

$currentPath = App\Core\Request::path();
$navItems = [
    ['label' => 'Dashboard', 'url' => 'dashboard', 'icon' => 'bi-speedometer2', 'show' => true],
    ['label' => 'Employees', 'url' => 'employees', 'icon' => 'bi-people', 'show' => can('view_employees')],
    ['label' => 'Self-Service', 'url' => 'self-service', 'icon' => 'bi-person-badge', 'show' => true],
    ['label' => 'Attendance', 'url' => 'attendance', 'icon' => 'bi-clock-history', 'show' => can('view_attendance')],
    ['label' => 'Documents', 'url' => 'documents', 'icon' => 'bi-file-earmark-lock', 'show' => can('view_documents')],
    ['label' => 'Leave', 'url' => 'leave', 'icon' => 'bi-calendar2-check', 'show' => can('request_leave')],
    ['label' => 'Expenses', 'url' => 'expenses', 'icon' => 'bi-receipt', 'show' => can('request_expenses')],
    ['label' => 'Performance', 'url' => 'performance', 'icon' => 'bi-graph-up-arrow', 'show' => can('self_appraisal')],
    ['label' => 'Payroll', 'url' => 'payroll', 'icon' => 'bi-cash-stack', 'show' => can('manage_payroll')],
    ['label' => 'Reports', 'url' => 'reports', 'icon' => 'bi-bar-chart', 'show' => can('view_reports') && (can('manage_employees') || can('manage_payroll'))],
    ['label' => 'Settings', 'url' => 'settings', 'icon' => 'bi-gear', 'show' => can('manage_settings')],
];
?>
<nav class="app-nav" aria-label="Primary navigation">
    <?php foreach ($navItems as $item): ?>
        <?php
        if (!$item['show']) {
            continue;
        }
        $href = url($item['url']);
        $active = $currentPath === '/' . $item['url'] || str_starts_with($currentPath, '/' . $item['url'] . '/');
        ?>
        <a class="app-nav-link <?= $active ? 'active' : '' ?>" href="<?= e($href) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i>
            <span><?= e($item['label']) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
