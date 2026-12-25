<?php

$currentPath = App\Core\Request::path();
$featureEnabled = static fn (string $key): bool => App\Support\FeatureRegistry::enabled($key);
$navItems = [
    ['label' => 'Dashboard', 'url' => 'dashboard', 'icon' => 'bi-speedometer2', 'show' => true],
    ['label' => 'Employees', 'url' => 'employees', 'icon' => 'bi-people', 'show' => $featureEnabled('people') && can('view_employees')],
    ['label' => 'Self-service', 'url' => 'self-service', 'icon' => 'bi-person-badge', 'show' => $featureEnabled('self_service')],
    ['label' => 'Attendance', 'url' => 'attendance', 'icon' => 'bi-clock-history', 'show' => $featureEnabled('attendance') && can('view_attendance')],
    ['label' => 'Documents', 'url' => 'documents', 'icon' => 'bi-file-earmark-lock', 'show' => $featureEnabled('documents') && can('view_documents')],
    ['label' => 'Right to work', 'url' => 'right-to-work', 'icon' => 'bi-person-check', 'show' => $featureEnabled('rtw') && can('manage_employees')],
    ['label' => 'Leave', 'url' => 'leave', 'icon' => 'bi-calendar2-check', 'show' => $featureEnabled('leave') && can('request_leave')],
    ['label' => 'Expenses', 'url' => 'expenses', 'icon' => 'bi-receipt', 'show' => $featureEnabled('expenses') && can('request_expenses')],
    ['label' => 'Performance', 'url' => 'performance', 'icon' => 'bi-graph-up-arrow', 'show' => $featureEnabled('performance') && can('self_appraisal')],
    ['label' => 'People operations', 'url' => 'people-operations', 'icon' => 'bi-diagram-3', 'show' => $featureEnabled('workflows') && can('view_own_profile')],
    ['label' => 'Engagement', 'url' => 'engagement', 'icon' => 'bi-chat-square-heart', 'show' => $featureEnabled('surveys') && can('self_appraisal')],
    ['label' => 'Scheduling', 'url' => 'scheduling', 'icon' => 'bi-calendar-week', 'show' => $featureEnabled('scheduling') && can('view_attendance')],
    ['label' => 'Safety', 'url' => 'safety', 'icon' => 'bi-shield-check', 'show' => $featureEnabled('safety') && can('view_own_profile')],
    ['label' => 'Learning', 'url' => 'learning', 'icon' => 'bi-mortarboard', 'show' => $featureEnabled('learning') && can('view_own_profile')],
    ['label' => 'Recruitment', 'url' => 'recruitment', 'icon' => 'bi-person-plus', 'show' => $featureEnabled('recruitment') && can('manage_employees')],
    ['label' => 'Payroll', 'url' => 'payroll', 'icon' => 'bi-cash-stack', 'show' => $featureEnabled('payroll') && can('manage_payroll')],
    ['label' => 'Reports', 'url' => 'reports', 'icon' => 'bi-bar-chart', 'show' => $featureEnabled('reports') && can('view_reports') && (can('manage_employees') || can('manage_payroll'))],
    ['label' => 'Integrations', 'url' => 'integrations', 'icon' => 'bi-plug', 'show' => $featureEnabled('integrations') && can('manage_settings')],
    ['label' => 'Feature control', 'url' => 'feature-control', 'icon' => 'bi-toggles', 'show' => can('manage_settings')],
    ['label' => 'Settings', 'url' => 'settings', 'icon' => 'bi-gear', 'show' => can('manage_settings')],
];
?>
<nav class="app-nav" aria-label="Primary navigation">
    <?php
    $groups = [
        'My work' => ['dashboard','self-service','attendance','leave','expenses','scheduling'],
        'People' => ['employees','people-operations','recruitment','performance','learning','engagement'],
        'Records' => ['documents','right-to-work','safety','payroll','reports'],
        'Administration' => ['integrations','feature-control','settings'],
    ];
    $byPath = array_column($navItems, null, 'url');
    foreach ($groups as $group => $paths):
        $visible = array_filter($paths, static fn ($path) => !empty($byPath[$path]['show']));
        if (!$visible) continue;
    ?>
    <div class="nav-group-label"><?= e($group) ?></div>
    <?php foreach ($visible as $path): $item = $byPath[$path]; ?>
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
    <?php endforeach; endforeach; ?>
</nav>
