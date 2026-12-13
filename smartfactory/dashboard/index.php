<?php
/**
 * SmartFactory MES - Premium SCADA Operations Dashboard (100% Live MariaDB Queries)
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo = get_db();

// 1. Machine KPIs
$machineStats = $pdo->query("
    SELECT
        COUNT(*) AS total_machines,
        SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_machines,
        SUM(CASE WHEN status = 'Maintenance' THEN 1 ELSE 0 END) AS maintenance_machines,
        SUM(CASE WHEN status = 'Idle' THEN 1 ELSE 0 END) AS idle_machines,
        SUM(CASE WHEN status = 'Offline' THEN 1 ELSE 0 END) AS offline_machines
    FROM machines
")->fetch();

// 2. Work Order KPIs
$woStats = $pdo->query("
    SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_orders,
        SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_orders,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_orders,
        SUM(CASE WHEN status = 'On Hold' THEN 1 ELSE 0 END) AS on_hold_orders
    FROM work_orders
")->fetch();

// 3. Production KPIs
$prodStats = $pdo->query("
    SELECT
        COALESCE(SUM(produced_quantity), 0) AS total_produced,
        COALESCE(SUM(rejected_quantity), 0) AS total_rejected,
        COALESCE(SUM(CASE WHEN DATE(created_at) = CURDATE() THEN produced_quantity ELSE 0 END), 0) AS today_produced,
        COALESCE(SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN produced_quantity ELSE 0 END), 0) AS week_produced
    FROM production_logs
")->fetch();

// 4. Downtime Summary
$dtStats = $pdo->query("
    SELECT
        COUNT(*) AS total_events,
        SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_events,
        SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_events,
        COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(MINUTE, start_time, COALESCE(end_time, NOW())))), 0) AS total_minutes
    FROM downtime_logs
")->fetch();

$totalMachines  = (int)$machineStats['total_machines'];
$activeMachines = (int)$machineStats['active_machines'];
$maintMachines  = (int)$machineStats['maintenance_machines'];
$idleMachines   = (int)$machineStats['idle_machines'];
$offMachines    = (int)$machineStats['offline_machines'];

$totalOrders     = (int)$woStats['total_orders'];
$completedOrders = (int)$woStats['completed_orders'];
$pendingOrders   = (int)$woStats['pending_orders'];
$inProgOrders    = (int)$woStats['in_progress_orders'];

$totalProduced  = (int)$prodStats['total_produced'];
$totalRejected  = (int)$prodStats['total_rejected'];
$totalAttempted = $totalProduced + $totalRejected;
$yieldRate      = $totalAttempted > 0 ? round(($totalProduced / $totalAttempted) * 100, 1) : 100.0;
$scrapRate      = $totalAttempted > 0 ? round(($totalRejected / $totalAttempted) * 100, 1) : 0.0;

$machineAvailPct = $totalMachines > 0 ? round(($activeMachines / $totalMachines) * 100) : 0;
$orderCompPct    = $totalOrders > 0 ? round(($completedOrders / $totalOrders) * 100) : 0;

$activeDowntime = (int)$dtStats['active_events'];

// 5. Production Trend Chart Data (Last 10 active production dates from DB)
$trendRows = $pdo->query("
    SELECT
        DATE(created_at) AS prod_date,
        SUM(produced_quantity) AS produced,
        SUM(rejected_quantity) AS rejected
    FROM production_logs
    GROUP BY DATE(created_at)
    ORDER BY prod_date DESC
    LIMIT 10
")->fetchAll();
$trendRows = array_reverse($trendRows);

$trendPayload = array_map(static fn($r) => [
    'label'    => date('M d', strtotime($r['prod_date'])),
    'produced' => (int)$r['produced'],
    'rejected' => (int)$r['rejected'],
], $trendRows);

// 6. Machine Status Donut Chart Payload
$donutPayload = [
    ['label' => 'Active',      'value' => $activeMachines, 'color' => '#14B8A6'],
    ['label' => 'Maintenance', 'value' => $maintMachines,  'color' => '#F97316'],
    ['label' => 'Idle',        'value' => $idleMachines,   'color' => '#6366F1'],
    ['label' => 'Offline',     'value' => $offMachines,    'color' => '#F43F5E'],
];

// 7. Machine Performance (Top 5 machines by produced units from DB)
$machinePerf = $pdo->query("
    SELECT
        m.id, m.machine_name, m.machine_code, m.status,
        COALESCE(SUM(pl.produced_quantity), 0) AS produced,
        COALESCE(SUM(pl.rejected_quantity), 0) AS rejected
    FROM machines m
    LEFT JOIN work_orders wo ON wo.machine_id = m.id
    LEFT JOIN production_logs pl ON pl.work_order_id = wo.id
    GROUP BY m.id, m.machine_name, m.machine_code, m.status
    ORDER BY produced DESC, m.machine_name ASC
    LIMIT 5
")->fetchAll();

$maxMachineProd = 1;
foreach ($machinePerf as $mp) {
    if ((int)$mp['produced'] > $maxMachineProd) {
        $maxMachineProd = (int)$mp['produced'];
    }
}

// 8. Recent Work Orders
$recentWorkOrders = $pdo->query("
    SELECT
        wo.id, wo.order_number, wo.product_name, wo.quantity, wo.completed_quantity,
        wo.priority, wo.status, wo.due_date,
        m.machine_name
    FROM work_orders wo
    INNER JOIN machines m ON m.id = wo.machine_id
    ORDER BY wo.created_at DESC, wo.id DESC
    LIMIT 6
")->fetchAll();

// 9. Recent Production Activities
$recentProduction = $pdo->query("
    SELECT
        pl.id, pl.produced_quantity, pl.rejected_quantity, pl.notes, pl.created_at,
        wo.order_number, wo.product_name,
        u.name AS recorded_by_name
    FROM production_logs pl
    INNER JOIN work_orders wo ON wo.id = pl.work_order_id
    LEFT JOIN users u ON u.id = pl.recorded_by
    ORDER BY pl.created_at DESC, pl.id DESC
    LIMIT 6
")->fetchAll();

$pageTitle    = 'Operations Dashboard';
$pageSubtitle = 'Real-time SCADA production telemetry, equipment status, and order fulfillment';
include __DIR__ . '/../includes/header.php';
?>

<!-- Quick Action Bar -->
<div class="quick-actions">
    <a href="<?= e(url('production/create.php')) ?>" class="btn btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
        <span>Log Production</span>
    </a>
    <a href="<?= e(url('downtime/create.php')) ?>" class="btn btn-warning">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
        <span>Report Downtime</span>
    </a>
    <?php if (can_manage_work_orders()): ?>
        <a href="<?= e(url('work_orders/create.php')) ?>" class="btn btn-secondary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
            <span>New Work Order</span>
        </a>
    <?php endif; ?>
    <?php if (can_manage_machines()): ?>
        <a href="<?= e(url('machines/create.php')) ?>" class="btn btn-secondary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4"></path></svg>
            <span>Add Machine</span>
        </a>
    <?php endif; ?>
    <?php if (can_view_reports()): ?>
        <a href="<?= e(url('reports/index.php')) ?>" class="btn btn-secondary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
            <span>Analytics &amp; CSV</span>
        </a>
    <?php endif; ?>
</div>

<!-- Top 6 3D KPI Cards (3x2 Bento Grid) -->
<section class="kpi-grid kpi-grid-3x2" aria-label="Key Performance Indicators">
    <div class="kpi-card kpi-info">
        <div class="kpi-top">
            <div class="kpi-label">Overall Production</div>
            <div class="kpi-icon" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
            </div>
        </div>
        <div class="kpi-value"><?= number_format($totalProduced) ?></div>
        <div class="kpi-meta">
            <span>Quality Yield</span>
            <strong><?= e(number_format($yieldRate, 1)) ?>%</strong>
        </div>
        <div class="kpi-bar"><div class="kpi-bar-fill" style="width: <?= (int)min(100, round($yieldRate)) ?>%;"></div></div>
    </div>

    <div class="kpi-card kpi-success">
        <div class="kpi-top">
            <div class="kpi-label">Active / Running Machines</div>
            <div class="kpi-icon" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
            </div>
        </div>
        <div class="kpi-value"><?= $activeMachines ?> <span style="font-size:15px;color:var(--text-muted);font-weight:600;">/ <?= $totalMachines ?></span></div>
        <div class="kpi-meta">
            <span>Fleet Availability</span>
            <strong><?= (int)$machineAvailPct ?>%</strong>
        </div>
        <div class="kpi-bar"><div class="kpi-bar-fill" style="width: <?= (int)$machineAvailPct ?>%;"></div></div>
    </div>

    <div class="kpi-card kpi-violet">
        <div class="kpi-top">
            <div class="kpi-label">Completed Work Orders</div>
            <div class="kpi-icon" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            </div>
        </div>
        <div class="kpi-value"><?= $completedOrders ?> <span style="font-size:15px;color:var(--text-muted);font-weight:600;">/ <?= $totalOrders ?></span></div>
        <div class="kpi-meta">
            <span><?= $inProgOrders ?> In Progress &middot; <?= $pendingOrders ?> Pending</span>
            <strong><?= (int)$orderCompPct ?>%</strong>
        </div>
        <div class="kpi-bar"><div class="kpi-bar-fill" style="width: <?= (int)$orderCompPct ?>%;"></div></div>
    </div>

    <div class="kpi-card kpi-danger">
        <div class="kpi-top">
            <div class="kpi-label">Rejected Production</div>
            <div class="kpi-icon" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
            </div>
        </div>
        <div class="kpi-value"><?= number_format($totalRejected) ?></div>
        <div class="kpi-meta">
            <span>Scrap / QA Reject Rate</span>
            <strong><?= e(number_format($scrapRate, 1)) ?>%</strong>
        </div>
        <div class="kpi-bar"><div class="kpi-bar-fill" style="width: <?= (int)min(100, max(2, round($scrapRate * 4))) ?>%;"></div></div>
    </div>

    <div class="kpi-card kpi-warning">
        <div class="kpi-top">
            <div class="kpi-label">Under Maintenance</div>
            <div class="kpi-icon" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path></svg>
            </div>
        </div>
        <div class="kpi-value"><?= $maintMachines ?></div>
        <div class="kpi-meta">
            <span><?= $idleMachines ?> Idle &middot; <?= $offMachines ?> Offline</span>
            <a href="<?= e(url('machines/index.php')) ?>">Inspect &rarr;</a>
        </div>
        <?php $maintPct = $totalMachines > 0 ? min(100, round(($maintMachines / $totalMachines) * 100)) : 0; ?>
        <div class="kpi-bar"><div class="kpi-bar-fill" style="width: <?= (int)$maintPct ?>%;"></div></div>
    </div>

    <div class="kpi-card kpi-danger">
        <div class="kpi-top">
            <div class="kpi-label">Active Downtime</div>
            <div class="kpi-icon" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
            </div>
        </div>
        <div class="kpi-value"><?= $activeDowntime ?></div>
        <div class="kpi-meta">
            <span>Total: <?= e(format_duration_minutes((int)$dtStats['total_minutes'])) ?></span>
            <a href="<?= e(url('downtime/index.php')) ?>">Log &rarr;</a>
        </div>
        <?php $dtPct = (int)$dtStats['total_events'] > 0 ? min(100, round(($activeDowntime / (int)$dtStats['total_events']) * 100)) : 0; ?>
        <div class="kpi-bar"><div class="kpi-bar-fill" style="width: <?= (int)$dtPct ?>%;"></div></div>
    </div>
</section>

<!-- Main SCADA Visualizations: Machine Status Donut (Left) & Production Trend (Right) -->
<div class="grid-scada-rev">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Fleet Status</h2>
                <p class="card-subtitle">Live shop-floor equipment distribution</p>
            </div>
            <a href="<?= e(url('machines/index.php')) ?>" class="btn btn-sm btn-secondary">Fleet</a>
        </div>
        <div class="card-body">
            <div class="donut-layout">
                <div class="donut-svg-wrap" data-donut-chart='<?= e(json_encode($donutPayload)) ?>' data-donut-total="<?= $totalMachines ?>"></div>
                <div class="donut-stats">
                    <?php foreach ($donutPayload as $seg): ?>
                        <div class="donut-stat-row">
                            <span class="legend-item">
                                <span class="legend-swatch" style="background: <?= e($seg['color']) ?>;"></span>
                                <?= e($seg['label']) ?>
                            </span>
                            <strong><?= (int)$seg['value'] ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Production Trend</h2>
                <p class="card-subtitle">Daily good vs. rejected output aggregated live from production_logs</p>
            </div>
            <?php if (can_view_reports()): ?>
                <a href="<?= e(url('reports/index.php?type=daily')) ?>" class="btn btn-sm btn-secondary">Full Report</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="chart-stage" data-trend-chart='<?= e(json_encode($trendPayload)) ?>'></div>
            <div class="chart-legend">
                <span class="legend-item"><span class="legend-swatch" style="background:#14B8A6;"></span>Units Produced</span>
                <span class="legend-item"><span class="legend-swatch" style="background:#F43F5E;"></span>Units Rejected</span>
            </div>
        </div>
    </section>
</div>

<!-- Machine Performance & Production/Downtime Summary -->
<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Machine Performance</h2>
                <p class="card-subtitle">Cumulative units produced &amp; quality yield by equipment</p>
            </div>
            <a href="<?= e(url('machines/index.php')) ?>" class="btn btn-sm btn-secondary">All Machines</a>
        </div>
        <div class="card-body">
            <?php if (empty($machinePerf)): ?>
                <div class="empty-state">No machines registered yet.</div>
            <?php else: ?>
                <div class="perf-list">
                    <?php foreach ($machinePerf as $mp):
                        $p = (int)$mp['produced'];
                        $j = (int)$mp['rejected'];
                        $barPct = $maxMachineProd > 0 ? max(4, round(($p / $maxMachineProd) * 100)) : 0;
                        $yPct = ($p + $j) > 0 ? round(($p / ($p + $j)) * 100, 1) : 100.0;
                    ?>
                        <div class="perf-item">
                            <div class="perf-head">
                                <div>
                                    <strong><?= e($mp['machine_name']) ?></strong>
                                    <span class="form-hint" style="margin-left:6px;"><code><?= e($mp['machine_code']) ?></code></span>
                                </div>
                                <span class="badge <?= e(status_badge_class($mp['status'])) ?>"><?= e($mp['status']) ?></span>
                            </div>
                            <div class="progress-wrap">
                                <div class="progress-bar">
                                    <div class="progress-fill <?= $mp['status'] === 'Active' ? 'complete' : '' ?>" style="width: <?= (int)$barPct ?>%;"></div>
                                </div>
                                <span class="progress-label" style="min-width:85px;"><?= number_format($p) ?> units</span>
                            </div>
                            <div class="form-hint" style="margin-top:5px;">Yield: <?= e(number_format($yPct, 1)) ?>% &middot; Rejected: <?= $j ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Production Overview &amp; Downtime Summary</h2>
                <p class="card-subtitle">Real-time shift metrics and reliability indicators</p>
            </div>
            <a href="<?= e(url('downtime/index.php')) ?>" class="btn btn-sm btn-secondary">Downtime Log</a>
        </div>
        <div class="card-body">
            <div class="detail-grid">
                <div class="detail-item">
                    <div class="detail-label">Produced Today</div>
                    <div class="detail-value" style="color:var(--accent-emerald);"><?= number_format((int)$prodStats['today_produced']) ?> units</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Last 7 Days Output</div>
                    <div class="detail-value" style="color:var(--accent-blue);"><?= number_format((int)$prodStats['week_produced']) ?> units</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Overall Quality Yield</div>
                    <div class="detail-value"><?= e(number_format($yieldRate, 1)) ?>%</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Active Work Orders</div>
                    <div class="detail-value"><?= $inProgOrders ?> In Progress</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Active Breakdowns</div>
                    <div class="detail-value" style="color: <?= $activeDowntime > 0 ? 'var(--accent-red)' : 'var(--accent-emerald)' ?>;"><?= $activeDowntime ?> Active</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Resolved Breakdowns</div>
                    <div class="detail-value"><?= (int)$dtStats['resolved_events'] ?> Resolved</div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Cumulative Downtime</div>
                    <div class="detail-value" style="color:var(--accent-amber);"><?= e(format_duration_minutes((int)$dtStats['total_minutes'])) ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Total Machines</div>
                    <div class="detail-value"><?= $totalMachines ?> Assets</div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Recent Work Orders & Recent Production Activity -->
<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Recent Work Orders</h2>
                <p class="card-subtitle">Latest scheduled and active manufacturing runs</p>
            </div>
            <a href="<?= e(url('work_orders/index.php')) ?>" class="btn btn-sm btn-secondary">View All</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Product</th>
                        <th>Progress</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentWorkOrders)): ?>
                    <tr><td colspan="4" class="empty-state">No work orders recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentWorkOrders as $wo):
                        $pct = $wo['quantity'] > 0 ? min(100, round(($wo['completed_quantity'] / $wo['quantity']) * 100)) : 0;
                    ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('work_orders/view.php?id=' . $wo['id'])) ?>"><strong><?= e($wo['order_number']) ?></strong></a>
                                <div class="form-hint"><?= e($wo['machine_name']) ?></div>
                            </td>
                            <td>
                                <?= e($wo['product_name']) ?>
                                <div class="form-hint">Due <?= e(format_date($wo['due_date'])) ?></div>
                            </td>
                            <td>
                                <div class="progress-wrap">
                                    <div class="progress-bar">
                                        <div class="progress-fill <?= $pct >= 100 ? 'complete' : '' ?>" style="width: <?= (int)$pct ?>%;"></div>
                                    </div>
                                    <span class="progress-label"><?= (int)$pct ?>%</span>
                                </div>
                                <div class="form-hint"><?= (int)$wo['completed_quantity'] ?> / <?= (int)$wo['quantity'] ?></div>
                            </td>
                            <td><span class="badge <?= e(status_badge_class($wo['status'])) ?>"><?= e($wo['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Recent Production Activity</h2>
                <p class="card-subtitle">Latest shift output submissions from operators</p>
            </div>
            <a href="<?= e(url('production/index.php')) ?>" class="btn btn-sm btn-secondary">History</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th class="num-col">Produced</th>
                        <th class="num-col">Rejected</th>
                        <th>Recorded</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentProduction)): ?>
                    <tr><td colspan="4" class="empty-state">No production logs recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentProduction as $log): ?>
                        <tr>
                            <td>
                                <strong><?= e($log['order_number']) ?></strong>
                                <div class="form-hint"><?= e($log['product_name']) ?></div>
                            </td>
                            <td class="num-col"><span class="badge badge-success">+<?= (int)$log['produced_quantity'] ?></span></td>
                            <td class="num-col">
                                <span class="badge <?= (int)$log['rejected_quantity'] > 0 ? 'badge-danger' : 'badge-neutral' ?>">
                                    <?= (int)$log['rejected_quantity'] ?>
                                </span>
                            </td>
                            <td>
                                <?= e($log['recorded_by_name'] ?? 'System') ?>
                                <div class="form-hint"><?= e(format_datetime($log['created_at'])) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
