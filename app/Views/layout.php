<?php
$user = $layoutUser ?? null;
$selectCreateLinks = [];
if ($user && can('manage_settings')) {
    foreach (['department_id' => 'department', 'branch_id' => 'branch', 'designation_id' => 'designation', 'document_type_id' => 'document_type'] as $field => $type) {
        $selectCreateLinks[$field] = url('settings') . '?type=' . $type . '#master-data';
    }
}
if ($user && can('manage_employees')) {
    foreach (['employee_id', 'manager_id', 'owner_employee_id', 'assigned_to_employee_id', 'target_employee_id'] as $field) {
        $selectCreateLinks[$field] = url('employees') . '#employeeCreate';
    }
    if (App\Support\FeatureRegistry::enabled('workflows')) {
        $selectCreateLinks += ['workflow_template_id' => url('people-operations') . '#new-workflow', 'custom_field_id' => url('people-operations') . '#new-custom-field'];
    }
    if (App\Support\FeatureRegistry::enabled('learning')) {
        $selectCreateLinks += ['course_ids[]' => url('learning') . '#new-course', 'learning_course_id' => url('learning') . '#new-course'];
    }
    if (App\Support\FeatureRegistry::enabled('recruitment')) {
        $selectCreateLinks['vacancy_id'] = url('recruitment') . '#new-vacancy';
    }
}
if ($user && can('manage_leave') && App\Support\FeatureRegistry::enabled('leave')) {
    $selectCreateLinks['leave_type_id'] = url('leave') . '#new-leave-type';
}
if ($user && can('correct_attendance') && App\Support\FeatureRegistry::enabled('scheduling')) {
    $selectCreateLinks += ['pay_rate_id' => url('scheduling') . '#new-pay-rate', 'shift_template_id' => url('scheduling') . '#new-shift-template', 'work_project_id' => url('scheduling') . '#new-time-project', 'shift_id' => url('scheduling') . '#new-shift'];
}
if ($user && can('manage_performance') && App\Support\FeatureRegistry::enabled('performance')) {
    $selectCreateLinks += ['company_goal_id' => url('performance') . '#new-company-goal', 'appraisal_cycle_id' => url('performance') . '#new-cycle'];
}
if ($user && can('manage_payroll') && App\Support\FeatureRegistry::enabled('payroll')) {
    $selectCreateLinks['payroll_period_id'] = url('payroll') . '#new-payroll-period';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= e($themeColors[$themeAccent]) ?>">
    <title><?= e(isset($title) ? $title . ' - ' . $appBrandName : $appBrandName) ?></title>
    <?php if (!empty($companyFaviconUrl)): ?><link rel="icon" href="<?= e($companyFaviconUrl) ?>"><?php endif; ?>
    <link rel="manifest" href="<?= url('public/manifest.json') ?>">
    <link href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="<?= e($themeClass . ' ' . $densityClass) ?>" data-select-create-links="<?= e(json_encode($selectCreateLinks, JSON_UNESCAPED_SLASHES)) ?>">
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php if ($user): ?>
    <div class="app-frame">
        <aside class="app-sidebar d-none d-lg-flex">
            <a class="app-brand" href="<?= url('dashboard') ?>" aria-label="<?= e($appBrandName) ?> dashboard">
                <?php if (!empty($companyLogoUrl)): ?>
                    <img class="app-brand-logo" src="<?= e($companyLogoUrl) ?>" alt="" aria-hidden="true" width="42" height="42" decoding="async">
                <?php else: ?>
                    <span class="app-brand-mark"><?= e($brandInitials) ?></span>
                <?php endif; ?>
                <span>
                    <strong><?= e($appBrandName) ?></strong>
                    <?php if ($appBrandName !== $softwareName): ?><small><?= e($softwareName) ?></small><?php endif; ?>
                </span>
            </a>
            <?php require BASE_PATH . '/app/Views/partials/navigation.php'; ?>
            <div class="app-sidebar-footer">
                <div class="user-chip">
                    <span class="user-avatar"><?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?></span>
                    <span>
                        <strong><?= e($user['name'] ?? 'User') ?></strong>
                        <small><?= e($user['email'] ?? '') ?></small>
                    </span>
                </div>
            </div>
        </aside>

        <div class="app-content">
            <header class="app-topbar">
                <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNav" aria-label="Open navigation">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
                <a class="app-mobile-brand d-lg-none" href="<?= url('dashboard') ?>"><?= e($appBrandName) ?></a>
                <div class="topbar-spacer"></div>
                <?php if (can('view_employees') && App\Support\FeatureRegistry::enabled('people')): ?>
                    <form action="<?= url('employees') ?>" class="quick-find" role="search" aria-label="Search employees">
                        <label for="quick-find" class="visually-hidden">Name or employee number</label>
                        <input id="quick-find" type="search" name="q" placeholder="Find an employee" maxlength="100">
                        <button class="btn btn-icon" aria-label="Search employees"><i class="bi bi-search" aria-hidden="true"></i></button>
                    </form>
                <?php endif; ?>
                <a class="btn btn-icon" href="<?= url('notifications') ?>" aria-label="Notifications" data-bs-toggle="tooltip" data-bs-title="Notifications"><i class="bi bi-bell" aria-hidden="true"></i></a>
                <div class="dropdown">
                    <button class="btn btn-icon" type="button" aria-label="Account menu" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-person-circle" aria-hidden="true"></i></button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm">
                        <a class="dropdown-item py-2" href="<?= url('profile') ?>">Profile</a>
                        <form method="post" action="<?= url('logout') ?>">
                            <?= csrf_field() ?>
                            <button class="dropdown-item py-2 text-danger">Sign out</button>
                        </form>
                    </div>
                </div>
            </header>

            <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileNav" aria-labelledby="mobileNavLabel">
                <div class="offcanvas-header">
                    <h2 class="offcanvas-title h5" id="mobileNavLabel"><?= e($appBrandName) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close navigation"></button>
                </div>
                <div class="offcanvas-body">
                    <?php require BASE_PATH . '/app/Views/partials/navigation.php'; ?>
                </div>
            </div>

            <main class="container-fluid app-shell py-4" id="main-content" tabindex="-1">
                <?php if (!\App\Services\LicenseService::writable()): ?>
                    <div class="alert alert-warning" role="status">Changes are paused. You can still view and export records. Contact your administrator about the license.</div>
                <?php endif; ?>
                <?php require BASE_PATH . '/app/Views/partials/flash.php'; ?>
                <?= $content ?>
            </main>
        </div>
    </div>
<?php else: ?>
    <main class="container-fluid app-shell py-4" id="main-content" tabindex="-1">
        <?php require BASE_PATH . '/app/Views/partials/flash.php'; ?>
        <?= $content ?>
    </main>
<?php endif; ?>

<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>" defer></script>
<script src="<?= asset('js/app.js') ?>" data-service-worker="<?= e(url('service-worker.js')) ?>" defer></script>
<script src="<?= asset('js/search-select.js') ?>" defer></script>
<script src="<?= asset('js/interactions.js') ?>" defer></script>
</body>
</html>
