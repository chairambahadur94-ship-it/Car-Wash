<?php
/**
 * SmartFactory MES - View Work Order Details & Production History
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$id = validate_positive_int($_GET['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid work order ID.');
    redirect('work_orders/index.php');
}

$pdo = get_db();
$stmt = $pdo->prepare("
    SELECT
        wo.*,
        m.machine_name, m.machine_code, m.machine_type, m.location, m.status AS machine_status,
        u.name AS operator_name, u.email AS operator_email
    FROM work_orders wo
    INNER JOIN machines m ON m.id = wo.machine_id
    LEFT JOIN users u ON u.id = wo.assigned_operator
    WHERE wo.id = :id
    LIMIT 1
");
$stmt->execute([':id' => $id]);
$wo = $stmt->fetch();

if (!$wo) {
    set_flash('error', 'Work order not found.');
    redirect('work_orders/index.php');
}

$logStmt = $pdo->prepare("
    SELECT pl.*, u.name AS recorded_by_name
    FROM production_logs pl
    LEFT JOIN users u ON u.id = pl.recorded_by
    WHERE pl.work_order_id = :id
    ORDER BY pl.created_at DESC, pl.id DESC
");
$logStmt->execute([':id' => $id]);
$logs = $logStmt->fetchAll();

$totalRejected = 0;
foreach ($logs as $l) {
    $totalRejected += (int)$l['rejected_quantity'];
}

$remaining = max(0, (int)$wo['quantity'] - (int)$wo['completed_quantity']);
$pct = $wo['quantity'] > 0 ? min(100, round(($wo['completed_quantity'] / $wo['quantity']) * 100)) : 0;

$pageTitle    = 'Work Order ' . $wo['order_number'];
$pageSubtitle = $wo['product_name'];
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?= e($wo['order_number']) ?> &mdash; <?= e($wo['product_name']) ?></h2>
            <p class="card-subtitle">Created <?= e(format_datetime($wo['created_at'])) ?></p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <?php if ($remaining > 0 && $wo['status'] !== 'Completed'): ?>
                <a href="<?= e(url('production/create.php?work_order_id=' . $wo['id'])) ?>" class="btn btn-sm btn-primary">+ Log Production</a>
            <?php endif; ?>
            <?php if (can_manage_work_orders()): ?>
                <a href="<?= e(url('work_orders/edit.php?id=' . $wo['id'])) ?>" class="btn btn-sm btn-secondary">Edit</a>
            <?php endif; ?>
            <a href="<?= e(url('work_orders/index.php')) ?>" class="btn btn-sm btn-secondary">&larr; Back</a>
        </div>
    </div>

    <div class="card-body">
        <div class="detail-grid" style="margin-bottom: 20px;">
            <div class="detail-item">
                <div class="detail-label">Status</div>
                <div class="detail-value"><span class="badge <?= e(status_badge_class($wo['status'])) ?>"><?= e($wo['status']) ?></span></div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Priority</div>
                <div class="detail-value"><span class="badge <?= e(priority_badge_class($wo['priority'])) ?>"><?= e($wo['priority']) ?></span></div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Assigned Machine</div>
                <div class="detail-value"><?= e($wo['machine_name']) ?> (<code><?= e($wo['machine_code']) ?></code>)</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Assigned Operator</div>
                <div class="detail-value"><?= e($wo['operator_name'] ?? 'Unassigned') ?></div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Target / Completed</div>
                <div class="detail-value"><?= (int)$wo['completed_quantity'] ?> / <?= (int)$wo['quantity'] ?> units (<?= $remaining ?> left)</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Total Rejected</div>
                <div class="detail-value" style="color: <?= $totalRejected > 0 ? 'var(--danger)' : 'var(--text-primary)' ?>;"><?= $totalRejected ?> units</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Start Date</div>
                <div class="detail-value"><?= e(format_date($wo['start_date'])) ?></div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Due Date</div>
                <div class="detail-value"><?= e(format_date($wo['due_date'])) ?></div>
            </div>
        </div>

        <div style="margin-top: 8px;">
            <div style="display:flex; justify-content:space-between; margin-bottom:6px; font-size:13px;">
                <strong>Completion Progress</strong>
                <span><?= (int)$pct ?>%</span>
            </div>
            <div class="progress-bar" style="height: 11px;">
                <div class="progress-fill <?= $pct >= 100 ? 'complete' : '' ?>" style="width: <?= (int)$pct ?>%;"></div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Production Logs (<?= count($logs) ?>)</h2>
            <p class="card-subtitle">Recorded output batches for this work order</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th class="num-col">Produced</th>
                    <th class="num-col">Rejected</th>
                    <th>Recorded By</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="5" class="empty-state">No production entries recorded for this work order yet.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td><?= e(format_datetime($l['created_at'])) ?></td>
                        <td class="num-col"><span class="badge badge-success">+<?= (int)$l['produced_quantity'] ?></span></td>
                        <td class="num-col"><span class="badge <?= (int)$l['rejected_quantity'] > 0 ? 'badge-danger' : 'badge-neutral' ?>"><?= (int)$l['rejected_quantity'] ?></span></td>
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
