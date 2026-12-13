<?php
/**
 * SmartFactory MES - Work Order Management (List, Search, Filter & Quick Status Update)
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo = get_db();
$allowedStatuses   = ['Pending', 'In Progress', 'Completed', 'On Hold'];
$allowedPriorities = ['Low', 'Medium', 'High', 'Critical'];

// Handle quick inline status update (Admin & Supervisor only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    require_role(['Admin', 'Supervisor']);
    require_csrf();

    $woId      = validate_positive_int($_POST['id'] ?? null);
    $newStatus = (string)($_POST['status'] ?? '');

    if ($woId === null || !in_array($newStatus, $allowedStatuses, true)) {
        set_flash('error', 'Invalid work order ID or status.');
    } else {
        $exists = $pdo->prepare('SELECT id FROM work_orders WHERE id = :id LIMIT 1');
        $exists->execute([':id' => $woId]);
        if (!$exists->fetch()) {
            set_flash('error', 'Work order not found.');
        } else {
            $stmt = $pdo->prepare('UPDATE work_orders SET status = :status WHERE id = :id');
            $stmt->execute([':status' => $newStatus, ':id' => $woId]);
            set_flash('success', 'Work order status updated to ' . $newStatus . '.');
        }
    }
    redirect('work_orders/index.php');
}

// Search & Filter parameters
$search   = trim((string)($_GET['search'] ?? ''));
$status   = (string)($_GET['status'] ?? '');
$priority = (string)($_GET['priority'] ?? '');

$sql = "
    SELECT
        wo.*,
        m.machine_name,
        m.machine_code,
        u.name AS operator_name,
        (SELECT COALESCE(SUM(pl.rejected_quantity), 0) FROM production_logs pl WHERE pl.work_order_id = wo.id) AS rejected_quantity
    FROM work_orders wo
    INNER JOIN machines m ON m.id = wo.machine_id
    LEFT JOIN users u ON u.id = wo.assigned_operator
    WHERE 1 = 1
";
$params = [];

if ($search !== '') {
    $sql .= " AND (wo.order_number LIKE :s1 OR wo.product_name LIKE :s2 OR m.machine_name LIKE :s3 OR u.name LIKE :s4)";
    $like = '%' . $search . '%';
    $params[':s1'] = $like;
    $params[':s2'] = $like;
    $params[':s3'] = $like;
    $params[':s4'] = $like;
}

if ($status !== '' && in_array($status, $allowedStatuses, true)) {
    $sql .= " AND wo.status = :status";
    $params[':status'] = $status;
}

if ($priority !== '' && in_array($priority, $allowedPriorities, true)) {
    $sql .= " AND wo.priority = :priority";
    $params[':priority'] = $priority;
}

$sql .= " ORDER BY FIELD(wo.status, 'In Progress', 'Pending', 'On Hold', 'Completed'), wo.due_date ASC, wo.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$workOrders = $stmt->fetchAll();

$pageTitle    = 'Work Orders';
$pageSubtitle = 'Schedule, assign, and track manufacturing orders across shop-floor machines';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Work Orders (<?= count($workOrders) ?>)</h2>
            <p class="card-subtitle">Active, pending, on-hold, and completed manufacturing jobs</p>
        </div>
        <?php if (can_manage_work_orders()): ?>
            <a href="<?= e(url('work_orders/create.php')) ?>" class="btn btn-primary">+ Create Work Order</a>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= e(url('work_orders/index.php')) ?>" class="filter-bar">
        <div class="filter-group" style="flex: 2;">
            <label for="search">Search</label>
            <input
                type="text"
                id="search"
                name="search"
                class="form-control"
                value="<?= e($search) ?>"
                placeholder="Order #, product name, machine, or operator..."
            >
        </div>

        <div class="filter-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
                <option value="">All Statuses</option>
                <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="priority">Priority</label>
            <select id="priority" name="priority" class="form-control">
                <option value="">All Priorities</option>
                <?php foreach ($allowedPriorities as $pr): ?>
                    <option value="<?= e($pr) ?>" <?= $priority === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(url('work_orders/index.php')) ?>" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Product</th>
                    <th>Machine</th>
                    <th>Operator</th>
                    <th>Progress</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Due Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($workOrders)): ?>
                <tr>
                    <td colspan="9" class="empty-state">No work orders found matching your criteria.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($workOrders as $wo):
                    $pct = $wo['quantity'] > 0 ? min(100, round(($wo['completed_quantity'] / $wo['quantity']) * 100)) : 0;
                ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('work_orders/view.php?id=' . $wo['id'])) ?>">
                                <strong><?= e($wo['order_number']) ?></strong>
                            </a>
                        </td>
                        <td><?= e($wo['product_name']) ?></td>
                        <td>
                            <?= e($wo['machine_name']) ?>
                            <div class="form-hint"><code><?= e($wo['machine_code']) ?></code></div>
                        </td>
                        <td><?= e($wo['operator_name'] ?? 'Unassigned') ?></td>
                        <td>
                            <div class="progress-wrap">
                                <div class="progress-bar">
                                    <div class="progress-fill <?= $pct >= 100 ? 'complete' : '' ?>" style="width: <?= (int)$pct ?>%;"></div>
                                </div>
                                <span class="progress-label"><?= (int)$pct ?>%</span>
                            </div>
                            <div class="form-hint">
                                <?= (int)$wo['completed_quantity'] ?> / <?= (int)$wo['quantity'] ?> units
                                <?php if ((int)$wo['rejected_quantity'] > 0): ?>
                                    &middot; <span style="color:var(--accent-red);"><?= (int)$wo['rejected_quantity'] ?> rejected</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><span class="badge <?= e(priority_badge_class($wo['priority'])) ?>"><?= e($wo['priority']) ?></span></td>
                        <td>
                            <?php if (can_manage_work_orders()): ?>
                                <form method="POST" action="<?= e(url('work_orders/index.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="id" value="<?= (int)$wo['id'] ?>">
                                    <select name="status" class="form-control" style="padding:4px 8px; font-size:12px; width:auto;" onchange="this.form.submit()" aria-label="Change status for <?= e($wo['order_number']) ?>">
                                        <?php foreach ($allowedStatuses as $st): ?>
                                            <option value="<?= e($st) ?>" <?= $wo['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            <?php else: ?>
                                <span class="badge <?= e(status_badge_class($wo['status'])) ?>"><?= e($wo['status']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(format_date($wo['due_date'])) ?></td>
                        <td>
                            <div class="actions-col">
                                <a href="<?= e(url('work_orders/view.php?id=' . $wo['id'])) ?>" class="btn btn-sm btn-secondary">View</a>
                                <?php if (can_manage_work_orders()): ?>
                                    <a href="<?= e(url('work_orders/edit.php?id=' . $wo['id'])) ?>" class="btn btn-sm btn-secondary">Edit</a>
                                    <form
                                        method="POST"
                                        action="<?= e(url('work_orders/delete.php')) ?>"
                                        data-confirm="Delete work order '<?= e($wo['order_number']) ?>' and its associated production logs? This action cannot be undone."
                                        data-confirm-title="Delete Work Order"
                                        data-confirm-btn="Delete"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$wo['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
