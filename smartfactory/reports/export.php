<?php
/**
 * SmartFactory MES - Report CSV Export
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

$pdo = get_db();

$validTypes = ['daily', 'weekly', 'monthly', 'rejected', 'machines', 'downtime', 'work_orders'];
$type = (string)($_GET['type'] ?? 'daily');
if (!in_array($type, $validTypes, true)) {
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

$filename = sprintf('smartfactory_%s_report_%s_to_%s.csv', $type, $dateFrom, $dateTo);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

/**
 * Neutralize spreadsheet formula injection on string cells.
 */
function csv_safe($val): string
{
    $str = (string)($val ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true)) {
        return "'" . $str;
    }
    return $str;
}

switch ($type) {
    case 'daily':
        fputcsv($out, ['Date', 'Log Entries', 'Units Produced', 'Units Rejected', 'Yield %']);
        $stmt = $pdo->prepare("
            SELECT DATE(created_at) AS period_label, COUNT(*) AS entries,
                   SUM(produced_quantity) AS total_produced, SUM(rejected_quantity) AS total_rejected
            FROM production_logs
            WHERE DATE(created_at) BETWEEN :from AND :to
            GROUP BY DATE(created_at)
            ORDER BY period_label DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        foreach ($stmt->fetchAll() as $r) {
            $p = (int)$r['total_produced'];
            $j = (int)$r['total_rejected'];
            $y = ($p + $j) > 0 ? round(($p / ($p + $j)) * 100, 1) : 100.0;
            fputcsv($out, [$r['period_label'], $r['entries'], $p, $j, $y . '%']);
        }
        break;

    case 'weekly':
        fputcsv($out, ['Year-Week', 'Week Start', 'Log Entries', 'Units Produced', 'Units Rejected', 'Yield %']);
        $stmt = $pdo->prepare("
            SELECT YEARWEEK(created_at, 1) AS period_label, MIN(DATE(created_at)) AS week_start,
                   COUNT(*) AS entries, SUM(produced_quantity) AS total_produced, SUM(rejected_quantity) AS total_rejected
            FROM production_logs
            WHERE DATE(created_at) BETWEEN :from AND :to
            GROUP BY YEARWEEK(created_at, 1)
            ORDER BY period_label DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        foreach ($stmt->fetchAll() as $r) {
            $p = (int)$r['total_produced'];
            $j = (int)$r['total_rejected'];
            $y = ($p + $j) > 0 ? round(($p / ($p + $j)) * 100, 1) : 100.0;
            fputcsv($out, [$r['period_label'], $r['week_start'], $r['entries'], $p, $j, $y . '%']);
        }
        break;

    case 'monthly':
        fputcsv($out, ['Month', 'Log Entries', 'Units Produced', 'Units Rejected', 'Yield %']);
        $stmt = $pdo->prepare("
            SELECT DATE_FORMAT(created_at, '%Y-%m') AS period_label, COUNT(*) AS entries,
                   SUM(produced_quantity) AS total_produced, SUM(rejected_quantity) AS total_rejected
            FROM production_logs
            WHERE DATE(created_at) BETWEEN :from AND :to
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY period_label DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        foreach ($stmt->fetchAll() as $r) {
            $p = (int)$r['total_produced'];
            $j = (int)$r['total_rejected'];
            $y = ($p + $j) > 0 ? round(($p / ($p + $j)) * 100, 1) : 100.0;
            fputcsv($out, [$r['period_label'], $r['entries'], $p, $j, $y . '%']);
        }
        break;

    case 'rejected':
        fputcsv($out, ['Order Number', 'Product Name', 'Machine', 'Units Produced', 'Units Rejected', 'Scrap Rate %']);
        $stmt = $pdo->prepare("
            SELECT wo.order_number, wo.product_name, m.machine_name,
                   SUM(pl.produced_quantity) AS total_produced, SUM(pl.rejected_quantity) AS total_rejected
            FROM production_logs pl
            INNER JOIN work_orders wo ON wo.id = pl.work_order_id
            INNER JOIN machines m ON m.id = wo.machine_id
            WHERE DATE(pl.created_at) BETWEEN :from AND :to
            GROUP BY wo.id, wo.order_number, wo.product_name, m.machine_name
            HAVING SUM(pl.rejected_quantity) > 0
            ORDER BY total_rejected DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        foreach ($stmt->fetchAll() as $r) {
            $p = (int)$r['total_produced'];
            $j = (int)$r['total_rejected'];
            $s = ($p + $j) > 0 ? round(($j / ($p + $j)) * 100, 2) : 0.0;
            fputcsv($out, [csv_safe($r['order_number']), csv_safe($r['product_name']), csv_safe($r['machine_name']), $p, $j, $s . '%']);
        }
        break;

    case 'machines':
        fputcsv($out, ['Machine Code', 'Machine Name', 'Status', 'Work Orders', 'Produced', 'Rejected', 'Downtime Events', 'Downtime Minutes']);
        $stmt = $pdo->prepare("
            SELECT m.machine_code, m.machine_name, m.status,
                   COUNT(DISTINCT wo.id) AS total_orders,
                   COALESCE(SUM(pl.produced_quantity), 0) AS total_produced,
                   COALESCE(SUM(pl.rejected_quantity), 0) AS total_rejected,
                   (SELECT COUNT(*) FROM downtime_logs dl WHERE dl.machine_id = m.id AND DATE(dl.start_time) BETWEEN :dt_from1 AND :dt_to1) AS downtime_events,
                   (SELECT COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(MINUTE, dl.start_time, COALESCE(dl.end_time, NOW())))), 0)
                    FROM downtime_logs dl WHERE dl.machine_id = m.id AND DATE(dl.start_time) BETWEEN :dt_from2 AND :dt_to2) AS downtime_minutes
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
        foreach ($stmt->fetchAll() as $r) {
            fputcsv($out, [
                csv_safe($r['machine_code']),
                csv_safe($r['machine_name']),
                $r['status'],
                $r['total_orders'],
                $r['total_produced'],
                $r['total_rejected'],
                $r['downtime_events'],
                $r['downtime_minutes'],
            ]);
        }
        break;

    case 'downtime':
        fputcsv($out, ['Machine Code', 'Machine Name', 'Reason', 'Start Time', 'End Time', 'Duration Minutes', 'Status', 'Reported By']);
        $stmt = $pdo->prepare("
            SELECT m.machine_code, m.machine_name, dl.reason, dl.start_time, dl.end_time,
                   GREATEST(0, TIMESTAMPDIFF(MINUTE, dl.start_time, COALESCE(dl.end_time, NOW()))) AS duration_minutes,
                   dl.status, u.name AS recorded_by_name
            FROM downtime_logs dl
            INNER JOIN machines m ON m.id = dl.machine_id
            LEFT JOIN users u ON u.id = dl.recorded_by
            WHERE DATE(dl.start_time) BETWEEN :from AND :to
            ORDER BY dl.start_time DESC
        ");
        $stmt->execute([':from' => $dateFrom, ':to' => $dateTo]);
        foreach ($stmt->fetchAll() as $r) {
            fputcsv($out, [
                csv_safe($r['machine_code']),
                csv_safe($r['machine_name']),
                csv_safe($r['reason']),
                $r['start_time'],
                $r['end_time'] ?? '',
                $r['duration_minutes'],
                $r['status'],
                csv_safe($r['recorded_by_name'] ?? 'System'),
            ]);
        }
        break;

    case 'work_orders':
        fputcsv($out, ['Order Number', 'Product Name', 'Machine', 'Target Qty', 'Completed Qty', 'Completion %', 'Priority', 'Status', 'Start Date', 'Due Date']);
        $stmt = $pdo->prepare("
            SELECT wo.order_number, wo.product_name, m.machine_name, wo.quantity, wo.completed_quantity,
                   wo.priority, wo.status, wo.start_date, wo.due_date
            FROM work_orders wo
            INNER JOIN machines m ON m.id = wo.machine_id
            WHERE wo.start_date BETWEEN :from AND :to OR wo.due_date BETWEEN :from2 AND :to2
            ORDER BY wo.due_date ASC, wo.id DESC
        ");
        $stmt->execute([
            ':from'  => $dateFrom, ':to'  => $dateTo,
            ':from2' => $dateFrom, ':to2' => $dateTo,
        ]);
        foreach ($stmt->fetchAll() as $r) {
            $pct = (int)$r['quantity'] > 0 ? min(100, round(((int)$r['completed_quantity'] / (int)$r['quantity']) * 100, 1)) : 0;
            fputcsv($out, [
                csv_safe($r['order_number']),
                csv_safe($r['product_name']),
                csv_safe($r['machine_name']),
                $r['quantity'],
                $r['completed_quantity'],
                $pct . '%',
                $r['priority'],
                $r['status'],
                $r['start_date'],
                $r['due_date'],
            ]);
        }
        break;
}

fclose($out);
exit;
