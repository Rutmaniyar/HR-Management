<?php $user = $layoutUser ?? null; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?= e($themeColors[$themeAccent]) ?>">
    <title><?= e(isset($title) ? $title . ' - ' . $appBrandName : $appBrandName) ?></title>
    <?php if (!empty($companyFaviconUrl)): ?><link rel="icon" href="<?= e($companyFaviconUrl) ?>"><?php endif; ?>
    <link rel="manifest" href="<?= url('public/manifest.json') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="<?= e($themeClass . ' ' . $densityClass) ?>">
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php if ($user): ?>
    <div class="app-frame">
        <aside class="app-sidebar d-none d-lg-flex">
            <a class="app-brand" href="<?= url('dashboard') ?>" aria-label="<?= e($appBrandName) ?> dashboard">
                <?php if (!empty($companyLogoUrl)): ?>
                    <img class="app-brand-logo" src="<?= e($companyLogoUrl) ?>" alt="" aria-hidden="true">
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
                <a class="btn btn-icon" href="<?= url('notifications') ?>" aria-label="Notifications" data-bs-toggle="tooltip" data-bs-title="Notifications"><i class="bi bi-bell" aria-hidden="true"></i></a>
                <a class="btn btn-icon" href="<?= url('profile') ?>" aria-label="Profile" data-bs-toggle="tooltip" data-bs-title="Profile"><i class="bi bi-person-circle" aria-hidden="true"></i></a>
                <form method="post" action="<?= url('logout') ?>" class="m-0">
                    <?= csrf_field() ?>
                    <button class="btn btn-icon btn-icon-danger" aria-label="Logout" data-bs-toggle="tooltip" data-bs-title="Logout"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></button>
                </form>
            </header>

            <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileNav" aria-labelledby="mobileNavLabel">
                <div class="offcanvas-header">
                    <h2 class="offcanvas-title h5" id="mobileNavLabel"><?= e($appBrandName) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
                </div>
                <div class="offcanvas-body">
                    <?php require BASE_PATH . '/app/Views/partials/navigation.php'; ?>
                </div>
            </div>

            <main class="container-fluid app-shell py-4" id="main-content" tabindex="-1">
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
