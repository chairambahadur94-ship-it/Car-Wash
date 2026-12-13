<?php
/**
 * SmartFactory MES - Production & Operations Reports
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

$pdo = get_db();

$validTypes = [
    'daily'       => 'Daily Production',
    'weekly'      => 'Weekly Production',
    'monthly'     => 'Monthly Production',
    'rejected'    => 'Rejected Products',
    'machines'    => 'Machine Performance',
    'downtime'    => 'Downtime History',
    'work_orders' => 'Work Order Completion',
];

$type     = (string)($_GET['type'] ?? 'daily');
if (!array_key_exists($type, $validTypes)) {
    $type = 'daily';
}

$dateFrom = trim((string)($_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'))));
$dateTo   = trim((string)($_GET['date_to'] ?? date('Y-m-d')));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-d', strtotime('-30 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}
if ($dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$rows    = [];
$columns = [];

switch ($type) {
    case 'daily':
        $columns = ['Date', 'Log Entries', 'Units Produced', 'Units Rejected', 'Yield %'];
        $stmt = $pdo->prepare("
            SELECT
                DATE(created_at) AS period_label,
                COUNT(*) AS entries,
                SUM(produced_quantity) AS total_produced,
                SUM(rejected_quantity) AS total_rejected
            FROM production_logs
            WHERE DATE(created_at) BETWEEN :from AND :to
            GROUP BY DATE(created_at)
            ORDER BY period_label DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        $rows = $stmt->fetchAll();
        break;

    case 'weekly':
        $columns = ['Year-Week', 'Week Start', 'Log Entries', 'Units Produced', 'Units Rejected', 'Yield %'];
        $stmt = $pdo->prepare("
            SELECT
                YEARWEEK(created_at, 1) AS period_label,
                MIN(DATE(created_at)) AS week_start,
                COUNT(*) AS entries,
                SUM(produced_quantity) AS total_produced,
                SUM(rejected_quantity) AS total_rejected
            FROM production_logs
            WHERE DATE(created_at) BETWEEN :from AND :to
            GROUP BY YEARWEEK(created_at, 1)
            ORDER BY period_label DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        $rows = $stmt->fetchAll();
        break;

    case 'monthly':
        $columns = ['Month', 'Log Entries', 'Units Produced', 'Units Rejected', 'Yield %'];
        $stmt = $pdo->prepare("
            SELECT
                DATE_FORMAT(created_at, '%Y-%m') AS period_label,
                COUNT(*) AS entries,
                SUM(produced_quantity) AS total_produced,
                SUM(rejected_quantity) AS total_rejected
            FROM production_logs
            WHERE DATE(created_at) BETWEEN :from AND :to
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY period_label DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        $rows = $stmt->fetchAll();
        break;

    case 'rejected':
        $columns = ['Order #', 'Product Name', 'Machine', 'Produced', 'Rejected', 'Scrap Rate %'];
        $stmt = $pdo->prepare("
            SELECT
                wo.order_number,
                wo.product_name,
                m.machine_name,
                SUM(pl.produced_quantity) AS total_produced,
                SUM(pl.rejected_quantity) AS total_rejected
            FROM production_logs pl
            INNER JOIN work_orders wo ON wo.id = pl.work_order_id
            INNER JOIN machines m ON m.id = wo.machine_id
            WHERE DATE(pl.created_at) BETWEEN :from AND :to
            GROUP BY wo.id, wo.order_number, wo.product_name, m.machine_name
            HAVING SUM(pl.rejected_quantity) > 0
            ORDER BY total_rejected DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        $rows = $stmt->fetchAll();
        break;

    case 'machines':
        $columns = ['Code', 'Machine Name', 'Status', 'Work Orders', 'Produced', 'Rejected', 'Downtime Events', 'Downtime Duration'];
        $stmt = $pdo->prepare("
            SELECT
                m.machine_code,
                m.machine_name,
                m.status,
                COUNT(DISTINCT wo.id) AS total_orders,
                COALESCE(SUM(pl.produced_quantity), 0) AS total_produced,
                COALESCE(SUM(pl.rejected_quantity), 0) AS total_rejected,
                (
                    SELECT COUNT(*) FROM downtime_logs dl
                    WHERE dl.machine_id = m.id AND DATE(dl.start_time) BETWEEN :dt_from1 AND :dt_to1
                ) AS downtime_events,
                (
                    SELECT COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(MINUTE, dl.start_time, COALESCE(dl.end_time, NOW())))), 0)
                    FROM downtime_logs dl
                    WHERE dl.machine_id = m.id AND DATE(dl.start_time) BETWEEN :dt_from2 AND :dt_to2
                ) AS downtime_minutes
            FROM machines m
            LEFT JOIN work_orders wo ON wo.machine_id = m.id
            LEFT JOIN production_logs pl ON pl.work_order_id = wo.id AND DATE(pl.created_at) BETWEEN :p_from AND :p_to
            GROUP BY m.id, m.machine_code, m.machine_name, m.status
            ORDER BY total_produced DESC, m.machine_name ASC
        ");
        $stmt->execute([
            ':dt_from1' => $dateFrom, ':dt_to1' => $dateTo,
            ':dt_from2' => $dateFrom, ':dt_to2' => $dateTo,
            ':p_from'   => $dateFrom, ':p_to'   => $dateTo,
        ]);
        $rows = $stmt->fetchAll();
        break;

    case 'downtime':
        $columns = ['Machine', 'Reason', 'Start Time', 'End Time', 'Duration', 'Status', 'Reported By'];
        $stmt = $pdo->prepare("
            SELECT
                m.machine_name,
                m.machine_code,
                dl.reason,
                dl.start_time,
                dl.end_time,
                GREATEST(0, TIMESTAMPDIFF(MINUTE, dl.start_time, COALESCE(dl.end_time, NOW()))) AS duration_minutes,
                dl.status,
                u.name AS recorded_by_name
            FROM downtime_logs dl
            INNER JOIN machines m ON m.id = dl.machine_id
            LEFT JOIN users u ON u.id = dl.recorded_by
            WHERE DATE(dl.start_time) BETWEEN :from AND :to
            ORDER BY dl.start_time DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        $rows = $stmt->fetchAll();
        break;

    case 'work_orders':
        $columns = ['Order #', 'Product', 'Machine', 'Target', 'Completed', 'Completion %', 'Priority', 'Status', 'Due Date'];
        $stmt = $pdo->prepare("
            SELECT
                wo.order_number,
                wo.product_name,
                m.machine_name,
                wo.quantity,
                wo.completed_quantity,
                wo.priority,
                wo.status,
                wo.due_date
            FROM work_orders wo
            INNER JOIN machines m ON m.id = wo.machine_id
            WHERE wo.start_date BETWEEN :from AND :to OR wo.due_date BETWEEN :from2 AND :to2
            ORDER BY wo.due_date ASC, wo.id DESC
        ");
        $stmt->execute([
            ':from'  => $dateFrom, ':to'  => $dateTo,
            ':from2' => $dateFrom, ':to2' => $dateTo,
        ]);
        $rows = $stmt->fetchAll();
        break;
}

$exportUrl = url('reports/export.php?' . http_build_query([
    'type'      => $type,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
]));

// Build live visual chart payload directly from SQL report rows
$reportChartData = [];
foreach (array_slice($rows, 0, 12) as $r) {
    if (in_array($type, ['daily', 'weekly', 'monthly'], true)) {
        $reportChartData[] = ['label' => (string)$r['period_label'], 'value' => (int)$r['total_produced'], 'secondary' => (int)$r['total_rejected']];
    } elseif ($type === 'rejected') {
        $reportChartData[] = ['label' => (string)$r['order_number'], 'value' => (int)$r['total_rejected'], 'secondary' => 0];
    } elseif ($type === 'machines') {
        $reportChartData[] = ['label' => (string)$r['machine_code'], 'value' => (int)$r['total_produced'], 'secondary' => (int)$r['total_rejected']];
    } elseif ($type === 'downtime') {
        $reportChartData[] = ['label' => (string)$r['machine_code'], 'value' => (int)$r['duration_minutes'], 'secondary' => 0];
    } elseif ($type === 'work_orders') {
        $reportChartData[] = ['label' => (string)$r['order_number'], 'value' => (int)$r['completed_quantity'], 'secondary' => (int)$r['quantity']];
    }
}
if (in_array($type, ['daily', 'weekly', 'monthly'], true)) {
    $reportChartData = array_reverse($reportChartData);
}

$pageTitle    = 'Reports & Analytics';
$pageSubtitle = 'SQL-aggregated production, quality, machine performance, and downtime reports';
include __DIR__ . '/../includes/header.php';
?>

<!-- Report Type Tabs -->
<div class="tab-bar" role="tablist">
    <?php foreach ($validTypes as $key => $label):
        $tabUrl = url('reports/index.php?' . http_build_query([
            'type'      => $key,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
        ]));
    ?>
        <a href="<?= e($tabUrl) ?>" class="tab-link <?= $type === $key ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!empty($reportChartData)): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?= e($validTypes[$type]) ?> Visualization</h2>
            <p class="card-subtitle">Live chart generated directly from the filtered SQL query below</p>
        </div>
        <span class="badge badge-info"><?= count($reportChartData) ?> data points</span>
    </div>
    <div class="card-body">
        <div class="chart-stage" data-report-chart='<?= e(json_encode($reportChartData)) ?>' data-report-type="<?= e($type) ?>"></div>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title"><?= e($validTypes[$type]) ?> Report (<?= count($rows) ?> rows)</h2>
            <p class="card-subtitle">Date range: <?= e(format_date($dateFrom)) ?> &ndash; <?= e(format_date($dateTo)) ?></p>
        </div>
        <a href="<?= e($exportUrl) ?>" class="btn btn-success">Export CSV</a>
    </div>

    <form method="GET" action="<?= e(url('reports/index.php')) ?>" class="filter-bar">
        <input type="hidden" name="type" value="<?= e($type) ?>">

        <div class="filter-group">
            <label for="date_from">From Date</label>
            <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>" required>
        </div>

        <div class="filter-group">
            <label for="date_to">To Date</label>
            <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateTo) ?>" required>
        </div>

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Apply Range</button>
            <a href="<?= e(url('reports/index.php?type=' . urlencode($type))) ?>" class="btn btn-secondary">Last 30 Days</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <?php foreach ($columns as $col): ?>
                        <th><?= e($col) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="<?= count($columns) ?>" class="empty-state">No records found for this report and date range.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php if ($type === 'daily' || $type === 'monthly'):
                        $p = (int)$r['total_produced'];
                        $j = (int)$r['total_rejected'];
                        $y = ($p + $j) > 0 ? round(($p / ($p + $j)) * 100, 1) : 100.0;
                    ?>
                        <tr>
                            <td><strong><?= e($r['period_label']) ?></strong></td>
                            <td><?= (int)$r['entries'] ?></td>
                            <td><span class="badge badge-success"><?= number_format($p) ?></span></td>
                            <td><span class="badge <?= $j > 0 ? 'badge-danger' : 'badge-neutral' ?>"><?= number_format($j) ?></span></td>
                            <td><?= e(number_format($y, 1)) ?>%</td>
                        </tr>
                    <?php elseif ($type === 'weekly'):
                        $p = (int)$r['total_produced'];
                        $j = (int)$r['total_rejected'];
                        $y = ($p + $j) > 0 ? round(($p / ($p + $j)) * 100, 1) : 100.0;
                    ?>
                        <tr>
                            <td><strong><?= e($r['period_label']) ?></strong></td>
                            <td><?= e(format_date($r['week_start'])) ?></td>
                            <td><?= (int)$r['entries'] ?></td>
                            <td><span class="badge badge-success"><?= number_format($p) ?></span></td>
                            <td><span class="badge <?= $j > 0 ? 'badge-danger' : 'badge-neutral' ?>"><?= number_format($j) ?></span></td>
                            <td><?= e(number_format($y, 1)) ?>%</td>
                        </tr>
                    <?php elseif ($type === 'rejected'):
                        $p = (int)$r['total_produced'];
                        $j = (int)$r['total_rejected'];
                        $s = ($p + $j) > 0 ? round(($j / ($p + $j)) * 100, 2) : 0.0;
                    ?>
                        <tr>
                            <td><strong><?= e($r['order_number']) ?></strong></td>
                            <td><?= e($r['product_name']) ?></td>
                            <td><?= e($r['machine_name']) ?></td>
                            <td><?= number_format($p) ?></td>
                            <td><span class="badge badge-danger"><?= number_format($j) ?></span></td>
                            <td><?= e(number_format($s, 2)) ?>%</td>
                        </tr>
                    <?php elseif ($type === 'machines'): ?>
                        <tr>
                            <td><code><?= e($r['machine_code']) ?></code></td>
                            <td><strong><?= e($r['machine_name']) ?></strong></td>
                            <td><span class="badge <?= e(status_badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                            <td><?= (int)$r['total_orders'] ?></td>
                            <td><span class="badge badge-success"><?= number_format((int)$r['total_produced']) ?></span></td>
                            <td><span class="badge <?= (int)$r['total_rejected'] > 0 ? 'badge-danger' : 'badge-neutral' ?>"><?= number_format((int)$r['total_rejected']) ?></span></td>
                            <td><?= (int)$r['downtime_events'] ?></td>
                            <td><?= e(format_duration_minutes((int)$r['downtime_minutes'])) ?></td>
                        </tr>
                    <?php elseif ($type === 'downtime'): ?>
                        <tr>
                            <td><strong><?= e($r['machine_name']) ?></strong> (<code><?= e($r['machine_code']) ?></code>)</td>
                            <td><?= e($r['reason']) ?></td>
                            <td><?= e(format_datetime($r['start_time'])) ?></td>
                            <td><?= e(format_datetime($r['end_time'])) ?></td>
                            <td><?= e(format_duration_minutes((int)$r['duration_minutes'])) ?></td>
                            <td><span class="badge <?= $r['status'] === 'Active' ? 'badge-danger' : 'badge-success' ?>"><?= e($r['status']) ?></span></td>
                            <td><?= e($r['recorded_by_name'] ?? 'System') ?></td>
                        </tr>
                    <?php elseif ($type === 'work_orders'):
                        $pct = (int)$r['quantity'] > 0 ? min(100, round(((int)$r['completed_quantity'] / (int)$r['quantity']) * 100, 1)) : 0;
                    ?>
                        <tr>
                            <td><strong><?= e($r['order_number']) ?></strong></td>
                            <td><?= e($r['product_name']) ?></td>
                            <td><?= e($r['machine_name']) ?></td>
                            <td><?= number_format((int)$r['quantity']) ?></td>
                            <td><?= number_format((int)$r['completed_quantity']) ?></td>
                            <td><?= e(number_format($pct, 1)) ?>%</td>
                            <td><span class="badge <?= e(priority_badge_class($r['priority'])) ?>"><?= e($r['priority']) ?></span></td>
                            <td><span class="badge <?= e(status_badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                            <td><?= e(format_date($r['due_date'])) ?></td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
