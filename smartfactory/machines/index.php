<?php
/**
 * SmartFactory MES - Machine Management (List, Search, Filter & Quick Status Update)
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo = get_db();
$allowedStatuses = ['Active', 'Idle', 'Maintenance', 'Offline'];

// Handle quick inline status update (Admin & Supervisor only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    require_role(['Admin', 'Supervisor']);
    require_csrf();

    $machineId = validate_positive_int($_POST['id'] ?? null);
    $newStatus = (string)($_POST['status'] ?? '');

    if ($machineId === null || !in_array($newStatus, $allowedStatuses, true)) {
        set_flash('error', 'Invalid machine ID or status value.');
    } else {
        $exists = $pdo->prepare('SELECT id FROM machines WHERE id = :id LIMIT 1');
        $exists->execute([':id' => $machineId]);
        if (!$exists->fetch()) {
            set_flash('error', 'Machine not found.');
        } else {
            $stmt = $pdo->prepare('UPDATE machines SET status = :status WHERE id = :id');
            $stmt->execute([':status' => $newStatus, ':id' => $machineId]);
            set_flash('success', 'Machine status updated to ' . $newStatus . '.');
        }
    }
    redirect('machines/index.php');
}

// Search and filter parameters
$search = trim((string)($_GET['search'] ?? ''));
$status = (string)($_GET['status'] ?? '');

$sql = "
    SELECT
        m.*,
        (SELECT COUNT(*) FROM work_orders wo WHERE wo.machine_id = m.id) AS work_order_count,
        (SELECT COUNT(*) FROM downtime_logs dl WHERE dl.machine_id = m.id AND dl.status = 'Active') AS active_downtime_count
    FROM machines m
    WHERE 1 = 1
";
$params = [];

if ($search !== '') {
    $sql .= " AND (m.machine_name LIKE :s1 OR m.machine_code LIKE :s2 OR m.machine_type LIKE :s3 OR m.location LIKE :s4)";
    $like = '%' . $search . '%';
    $params[':s1'] = $like;
    $params[':s2'] = $like;
    $params[':s3'] = $like;
    $params[':s4'] = $like;
}

if ($status !== '' && in_array($status, $allowedStatuses, true)) {
    $sql .= " AND m.status = :status";
    $params[':status'] = $status;
}

$sql .= " ORDER BY m.created_at DESC, m.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$machines = $stmt->fetchAll();

$pageTitle    = 'Machine Management';
$pageSubtitle = 'Monitor equipment status, locations, and operational readiness';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Registered Machines (<?= count($machines) ?>)</h2>
            <p class="card-subtitle">All shop-floor assets tracked in SmartFactory MES</p>
        </div>
        <?php if (can_manage_machines()): ?>
            <a href="<?= e(url('machines/create.php')) ?>" class="btn btn-primary">+ Add Machine</a>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= e(url('machines/index.php')) ?>" class="filter-bar">
        <div class="filter-group" style="flex: 2;">
            <label for="search">Search</label>
            <input
                type="text"
                id="search"
                name="search"
                class="form-control"
                value="<?= e($search) ?>"
                placeholder="Search by name, code, type, or location..."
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

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(url('machines/index.php')) ?>" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Machine Name</th>
                    <th>Type</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th class="num-col">Work Orders</th>
                    <th>Added</th>
                    <?php if (can_manage_machines()): ?>
                        <th>Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($machines)): ?>
                <tr>
                    <td colspan="<?= can_manage_machines() ? 8 : 7 ?>" class="empty-state">
                        No machines match your current filter criteria.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($machines as $m): ?>
                    <tr>
                        <td><code><?= e($m['machine_code']) ?></code></td>
                        <td>
                            <strong><?= e($m['machine_name']) ?></strong>
                            <?php if ((int)$m['active_downtime_count'] > 0): ?>
                                <div class="form-hint" style="color: var(--danger);">
                                    <?= (int)$m['active_downtime_count'] ?> active breakdown(s)
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($m['machine_type']) ?></td>
                        <td><?= e($m['location']) ?></td>
                        <td>
                            <?php if (can_manage_machines()): ?>
                                <form method="POST" action="<?= e(url('machines/index.php')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                    <select name="status" class="form-control" style="padding:4px 8px; font-size:12px; width:auto;" onchange="this.form.submit()" aria-label="Change status for <?= e($m['machine_name']) ?>">
                                        <?php foreach ($allowedStatuses as $st): ?>
                                            <option value="<?= e($st) ?>" <?= $m['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            <?php else: ?>
                                <span class="badge <?= e(status_badge_class($m['status'])) ?>"><?= e($m['status']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="num-col"><?= (int)$m['work_order_count'] ?></td>
                        <td><?= e(format_date($m['created_at'])) ?></td>
                        <?php if (can_manage_machines()): ?>
                            <td>
                                <div class="actions-col">
                                    <a href="<?= e(url('machines/edit.php?id=' . $m['id'])) ?>" class="btn btn-sm btn-secondary">Edit</a>
                                    <form
                                        method="POST"
                                        action="<?= e(url('machines/delete.php')) ?>"
                                        data-confirm="Delete machine '<?= e($m['machine_name']) ?>' (<?= e($m['machine_code']) ?>)? Machines with existing work orders or downtime logs cannot be deleted."
                                        data-confirm-title="Delete Machine"
                                        data-confirm-btn="Delete"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
