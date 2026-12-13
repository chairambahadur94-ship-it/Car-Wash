<?php
/**
 * SmartFactory MES - Shared Sidebar Navigation
 */

$authUser = current_user();
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <a href="<?= e(url('dashboard/index.php')) ?>" class="sidebar-brand">
            <div class="brand-logo">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2 20h20"></path>
                    <path d="M5 20V8l5 4V8l5 4V4h4v16"></path>
                </svg>
            </div>
            <div class="brand-text">
                <span class="brand-title">NexaPlant</span>
                <span class="brand-sub">MES v<?= e(APP_VERSION) ?></span>
            </div>
        </a>
        <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close navigation">&times;</button>
    </div>

    <nav class="sidebar-nav" aria-label="Main Navigation">
        <div class="nav-section-label">Plant Control</div>

        <a href="<?= e(url('dashboard/index.php')) ?>" class="nav-link <?= e(is_active_nav('dashboard')) ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="3" width="7" height="9" rx="1"></rect>
                <rect x="14" y="3" width="7" height="5" rx="1"></rect>
                <rect x="14" y="12" width="7" height="9" rx="1"></rect>
                <rect x="3" y="16" width="7" height="5" rx="1"></rect>
            </svg>
            <span>Operations Hub</span>
        </a>

        <a href="<?= e(url('machines/index.php')) ?>" class="nav-link <?= e(is_active_nav('machines')) ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
            </svg>
            <span>Equipment Fleet</span>
        </a>

        <a href="<?= e(url('work_orders/index.php')) ?>" class="nav-link <?= e(is_active_nav('work_orders')) ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path>
                <rect x="9" y="3" width="6" height="4" rx="1"></rect>
                <line x1="9" y1="12" x2="15" y2="12"></line>
                <line x1="9" y1="16" x2="13" y2="16"></line>
            </svg>
            <span>Work Orders</span>
        </a>

        <a href="<?= e(url('production/index.php')) ?>" class="nav-link <?= e(is_active_nav('production')) ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
            </svg>
            <span>Shift Output</span>
        </a>

        <a href="<?= e(url('downtime/index.php')) ?>" class="nav-link <?= e(is_active_nav('downtime')) ?>">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
            <span>Equipment Alerts</span>
        </a>

        <?php if (can_view_reports() || can_manage_users()): ?>
            <div class="nav-section-label">Insights &amp; Access</div>
        <?php endif; ?>

        <?php if (can_view_reports()): ?>
            <a href="<?= e(url('reports/index.php')) ?>" class="nav-link <?= e(is_active_nav('reports')) ?>">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="20" x2="18" y2="10"></line>
                    <line x1="12" y1="20" x2="12" y2="4"></line>
                    <line x1="6" y1="20" x2="6" y2="14"></line>
                </svg>
                <span>Analytics &amp; CSV</span>
            </a>
        <?php endif; ?>

        <?php if (can_manage_users()): ?>
            <a href="<?= e(url('users/index.php')) ?>" class="nav-link <?= e(is_active_nav('users')) ?>">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
                <span>Team &amp; Roles</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="user-card">
            <div class="user-avatar"><?= e(strtoupper(substr($authUser['name'] ?? 'U', 0, 1))) ?></div>
            <div class="user-meta">
                <div class="user-name"><?= e($authUser['name'] ?? '') ?></div>
                <div class="user-role"><?= e($authUser['role'] ?? '') ?></div>
            </div>
        </div>
        <form method="POST" action="<?= e(url('auth/logout.php')) ?>" style="margin:0;">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-logout" title="Sign Out">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
                <span>Sign Out</span>
            </button>
        </form>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
