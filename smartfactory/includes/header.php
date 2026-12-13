<?php
/**
 * SmartFactory MES - Shared Application Header (SCADA / Industrial Shell)
 */

$pageTitle    = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$flash        = get_flash();
$authUser     = current_user();

// Real live active downtime count for the topbar status pill (zero fake notifications)
$topbarActiveDowntime = 0;
try {
    $topbarActiveDowntime = (int)get_db()->query("SELECT COUNT(*) FROM downtime_logs WHERE status = 'Active'")->fetchColumn();
} catch (Throwable $e) {
    $topbarActiveDowntime = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%233295FF'/%3E%3Cpath d='M6 24h20M8 24V12l5 4v-4l5 4V8h5v16' stroke='white' stroke-width='2.2' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <script>(function(){try{var t=localStorage.getItem('sf_theme');document.documentElement.dataset.theme=(t==='dark'||t==='light')?t:'light';}catch(e){document.documentElement.dataset.theme='light';}})();</script>
    <link rel="stylesheet" href="<?= e(url('assets/css/styles.css')) ?>">
</head>
<body>
<div class="app-layout">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Open navigation">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <div>
                    <nav class="breadcrumb" aria-label="Breadcrumb">
                        <a href="<?= e(url('dashboard/index.php')) ?>">NexaPlant MES</a>
                        <span>/</span>
                        <span><?= e($pageTitle) ?></span>
                    </nav>
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="page-subtitle"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="topbar-right">
                <button type="button" class="theme-toggle" id="themeToggle" aria-label="Toggle dark and light mode" title="Switch Dark / Light Mode">
                    <span class="icon-moon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                    </span>
                    <span class="icon-sun" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                    </span>
                    <span class="theme-label">Theme</span>
                </button>

                <div class="clock-pill" id="liveClock" title="Local Plant Time">
                    <?= e(date('M d, Y H:i:s')) ?>
                </div>

                <?php if ($topbarActiveDowntime > 0): ?>
                    <a href="<?= e(url('downtime/index.php?status=Active')) ?>" class="status-pill alert-pill" title="Active Machine Downtime">
                        <span class="pulse-dot"></span>
                        <span><?= $topbarActiveDowntime ?> Active Downtime</span>
                    </a>
                <?php else: ?>
                    <div class="status-pill" title="All Lines Operational">
                        <span class="pulse-dot"></span>
                        <span>Plant Live</span>
                    </div>
                <?php endif; ?>

                <div class="topbar-user">
                    <span class="topbar-user-name"><?= e($authUser['name'] ?? '') ?></span>
                    <span class="badge badge-info"><?= e($authUser['role'] ?? '') ?></span>
                </div>
            </div>
        </header>

        <main class="main-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible" role="alert">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="alert-close" aria-label="Dismiss">&times;</button>
                </div>
            <?php endif; ?>
