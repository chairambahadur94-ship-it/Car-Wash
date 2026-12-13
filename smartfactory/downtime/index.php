<?php
/**
 * SmartFactory MES - Machine Downtime Management
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo = get_db();

$statusFilter  = (string)($_GET['status'] ?? '');
$machineFilter = ($_GET['machine_id'] ?? '') !== '' ? validate_positive_int($_GET['machine_id']) : null;

$machinesList = $pdo->query("SELECT id, machine_name, machine_code FROM machines ORDER BY machine_name ASC")->fetchAll();

// Summary KPIs
$summary = $pdo->query("
    SELECT
        COUNT(*) AS total_events,
        SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_count,
        COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(MINUTE, start_time, COALESCE(end_time, NOW())))), 0) AS total_minutes
    FROM downtime_logs
")->fetch();

// Filtered Downtime Records
$sql = "
    SELECT
        dl.*,
        GREATEST(0, TIMESTAMPDIFF(MINUTE, dl.start_time, COALESCE(dl.end_time, NOW()))) AS duration_minutes,
        m.machine_name, m.machine_code, m.location,
        u.name AS recorded_by_name
    FROM downtime_logs dl
    INNER JOIN machines m ON m.id = dl.machine_id
    LEFT JOIN users u ON u.id = dl.recorded_by
    WHERE 1 = 1
";
$params = [];

if ($statusFilter !== '' && in_array($statusFilter, ['Active', 'Resolved'], true)) {
    $sql .= " AND dl.status = :status";
    $params[':status'] = $statusFilter;
}
if ($machineFilter !== null) {
    $sql .= " AND dl.machine_id = :machine_id";
    $params[':machine_id'] = $machineFilter;
}

$sql .= " ORDER BY FIELD(dl.status, 'Active', 'Resolved'), dl.start_time DESC, dl.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$downtimes = $stmt->fetchAll();

$pageTitle    = 'Downtime Management';
$pageSubtitle = 'Track machine breakdowns, maintenance resolutions, and total downtime duration';
include __DIR__ . '/../includes/header.php';
?>

<section class="kpi-grid">
    <div class="kpi-card kpi-danger">
        <div class="kpi-label">Active Breakdowns</div>
        <div class="kpi-value"><?= (int)$summary['active_count'] ?></div>
        <div class="kpi-meta">Currently unresolved</div>
    </div>
    <div class="kpi-card kpi-success">
        <div class="kpi-label">Resolved Breakdowns</div>
        <div class="kpi-value"><?= (int)$summary['resolved_count'] ?></div>
        <div class="kpi-meta">Completed repairs</div>
    </div>
    <div class="kpi-card kpi-info">
        <div class="kpi-label">Total Events Logged</div>
        <div class="kpi-value"><?= (int)$summary['total_events'] ?></div>
        <div class="kpi-meta">Historical downtime records</div>
    </div>
    <div class="kpi-card kpi-warning">
        <div class="kpi-label">Total Downtime Duration</div>
        <div class="kpi-value"><?= e(format_duration_minutes((int)$summary['total_minutes'])) ?></div>
        <div class="kpi-meta">Cumulative equipment downtime</div>
    </div>
</section>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Machine Downtime History (<?= count($downtimes) ?>)</h2>
            <p class="card-subtitle">Active incidents appear first for immediate resolution</p>
        </div>
        <a href="<?= e(url('downtime/create.php')) ?>" class="btn btn-warning">+ Report Breakdown</a>
    </div>

    <form method="GET" action="<?= e(url('downtime/index.php')) ?>" class="filter-bar">
        <div class="filter-group">
            <label for="machine_id">Machine</label>
            <select id="machine_id" name="machine_id" class="form-control">
                <option value="">All Machines</option>
                <?php foreach ($machinesList as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= $machineFilter === (int)$m['id'] ? 'selected' : '' ?>>
                        <?= e($m['machine_name']) ?> (<?= e($m['machine_code']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
                <option value="">All Statuses</option>
                <option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Resolved" <?= $statusFilter === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
            </select>
        </div>

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(url('downtime/index.php')) ?>" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Machine</th>
                    <th>Reason &amp; Description</th>
                    <th>Start Time</th>
                    <th>End Time</th>
                    <th>Duration</th>
                    <th>Status</th>
                    <th>Reported By</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($downtimes)): ?>
                <tr><td colspan="8" class="empty-state">No downtime events match your filter criteria.</td></tr>
            <?php else: ?>
                <?php foreach ($downtimes as $dt): ?>
                    <tr>
                        <td>
                            <strong><?= e($dt['machine_name']) ?></strong>
                            <div class="form-hint"><code><?= e($dt['machine_code']) ?></code> &middot; <?= e($dt['location']) ?></div>
                        </td>
                        <td>
                            <strong><?= e($dt['reason']) ?></strong>
                            <?php if (!empty($dt['description'])): ?>
                                <div class="form-hint"><?= e($dt['description']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= e(format_datetime($dt['start_time'])) ?></td>
                        <td><?= e(format_datetime($dt['end_time'])) ?></td>
                        <td><strong><?= e(format_duration_minutes((int)$dt['duration_minutes'])) ?></strong></td>
                        <td>
                            <span class="badge <?= $dt['status'] === 'Active' ? 'badge-danger' : 'badge-success' ?>">
                                <?= e($dt['status']) ?>
                            </span>
                        </td>
                        <td><?= e($dt['recorded_by_name'] ?? 'System') ?></td>
                        <td>
                            <?php if ($dt['status'] === 'Active'): ?>
                                <form
                                    method="POST"
                                    action="<?= e(url('downtime/resolve.php')) ?>"
                                    data-confirm="Mark breakdown on '<?= e($dt['machine_name']) ?>' as Resolved using the current timestamp?"
                                    data-confirm-title="Resolve Downtime"
                                    data-confirm-btn="Mark Resolved"
                                    data-confirm-class="btn-success"
                                >
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$dt['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-success">Resolve</button>
                                </form>
                            <?php else: ?>
                                <span class="form-hint">Closed</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
