<?php
/**
 * SmartFactory MES - Production Tracking History
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo = get_db();

$workOrderId = ($_GET['work_order_id'] ?? '') !== '' ? validate_positive_int($_GET['work_order_id']) : null;
$dateFrom    = trim((string)($_GET['date_from'] ?? ''));
$dateTo      = trim((string)($_GET['date_to'] ?? ''));

$workOrdersList = $pdo->query("
    SELECT id, order_number, product_name
    FROM work_orders
    ORDER BY created_at DESC, id DESC
")->fetchAll();

$sql = "
    SELECT
        pl.*,
        wo.order_number, wo.product_name, wo.quantity, wo.completed_quantity, wo.status AS wo_status,
        m.machine_name, m.machine_code,
        u.name AS recorded_by_name
    FROM production_logs pl
    INNER JOIN work_orders wo ON wo.id = pl.work_order_id
    INNER JOIN machines m ON m.id = wo.machine_id
    LEFT JOIN users u ON u.id = pl.recorded_by
    WHERE 1 = 1
";
$params = [];

if ($workOrderId !== null) {
    $sql .= " AND pl.work_order_id = :wo_id";
    $params[':wo_id'] = $workOrderId;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $sql .= " AND DATE(pl.created_at) >= :date_from";
    $params[':date_from'] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $sql .= " AND DATE(pl.created_at) <= :date_to";
    $params[':date_to'] = $dateTo;
}

$sql .= " ORDER BY pl.created_at DESC, pl.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$totalProduced = 0;
$totalRejected = 0;
foreach ($logs as $l) {
    $totalProduced += (int)$l['produced_quantity'];
    $totalRejected += (int)$l['rejected_quantity'];
}
$totalChecked = $totalProduced + $totalRejected;
$yieldPct     = $totalChecked > 0 ? round(($totalProduced / $totalChecked) * 100, 1) : 100.0;

$pageTitle    = 'Production Tracking';
$pageSubtitle = 'Record shift output, inspect scrap counts, and monitor work order completion';
include __DIR__ . '/../includes/header.php';
?>

<section class="kpi-grid">
    <div class="kpi-card kpi-info">
        <div class="kpi-label">Filtered Entries</div>
        <div class="kpi-value"><?= count($logs) ?></div>
        <div class="kpi-meta">Production log records</div>
    </div>
    <div class="kpi-card kpi-success">
        <div class="kpi-label">Units Produced</div>
        <div class="kpi-value"><?= number_format($totalProduced) ?></div>
        <div class="kpi-meta">Accepted good units</div>
    </div>
    <div class="kpi-card kpi-danger">
        <div class="kpi-label">Units Rejected</div>
        <div class="kpi-value"><?= number_format($totalRejected) ?></div>
        <div class="kpi-meta">Scrap / failed QA</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Quality Yield</div>
        <div class="kpi-value"><?= e(number_format($yieldPct, 1)) ?>%</div>
        <div class="kpi-meta">Good / total output</div>
    </div>
</section>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Production History</h2>
            <p class="card-subtitle">All recorded production runs with operator audit trail</p>
        </div>
        <a href="<?= e(url('production/create.php')) ?>" class="btn btn-primary">+ Log Production Entry</a>
    </div>

    <form method="GET" action="<?= e(url('production/index.php')) ?>" class="filter-bar">
        <div class="filter-group" style="flex: 2;">
            <label for="work_order_id">Work Order</label>
            <select id="work_order_id" name="work_order_id" class="form-control">
                <option value="">All Work Orders</option>
                <?php foreach ($workOrdersList as $wo): ?>
                    <option value="<?= (int)$wo['id'] ?>" <?= $workOrderId === (int)$wo['id'] ? 'selected' : '' ?>>
                        <?= e($wo['order_number']) ?> — <?= e($wo['product_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="date_from">From Date</label>
            <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
        </div>

        <div class="filter-group">
            <label for="date_to">To Date</label>
            <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
        </div>

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(url('production/index.php')) ?>" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Work Order</th>
                    <th>Machine</th>
                    <th class="num-col">Produced</th>
                    <th class="num-col">Rejected</th>
                    <th>Order Progress</th>
                    <th>Recorded By</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="8" class="empty-state">No production logs found for the selected filter.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td><?= e(format_datetime($l['created_at'])) ?></td>
                        <td>
                            <a href="<?= e(url('work_orders/view.php?id=' . $l['work_order_id'])) ?>">
                                <strong><?= e($l['order_number']) ?></strong>
                            </a>
                            <div class="form-hint"><?= e($l['product_name']) ?></div>
                        </td>
                        <td>
                            <?= e($l['machine_name']) ?>
                            <div class="form-hint"><code><?= e($l['machine_code']) ?></code></div>
                        </td>
                        <td class="num-col"><span class="badge badge-success">+<?= (int)$l['produced_quantity'] ?></span></td>
                        <td class="num-col">
                            <span class="badge <?= (int)$l['rejected_quantity'] > 0 ? 'badge-danger' : 'badge-neutral' ?>">
                                <?= (int)$l['rejected_quantity'] ?>
                            </span>
                        </td>
                        <td>
                            <?= (int)$l['completed_quantity'] ?> / <?= (int)$l['quantity'] ?>
                            <div class="form-hint"><span class="badge <?= e(status_badge_class($l['wo_status'])) ?>"><?= e($l['wo_status']) ?></span></div>
                        </td>
                        <td><?= e($l['recorded_by_name'] ?? 'System') ?></td>
                        <td><?= e($l['notes'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
