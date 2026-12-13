<?php
/**
 * SmartFactory MES - Resolve Active Downtime Event
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect('downtime/index.php');
}

require_csrf();

$id = validate_positive_int($_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid downtime event ID.');
    redirect('downtime/index.php');
}

$pdo = get_db();

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT * FROM downtime_logs WHERE id = :id FOR UPDATE');
    $stmt->execute([':id' => $id]);
    $event = $stmt->fetch();

    if (!$event) {
        throw new RuntimeException('Downtime event not found.');
    }
    if ($event['status'] === 'Resolved') {
        throw new RuntimeException('This downtime event is already resolved.');
    }

    $nowTs   = time();
    $startTs = strtotime($event['start_time']);
    $endTime = date('Y-m-d H:i:s', max($nowTs, $startTs ?: $nowTs));

    $upd = $pdo->prepare(
        "UPDATE downtime_logs
         SET status = 'Resolved', end_time = :end_time
         WHERE id = :id"
    );
    $upd->execute([
        ':end_time' => $endTime,
        ':id'       => $id,
    ]);

    // If the machine has no other active downtime events, restore it from Maintenance to Active
    $otherStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM downtime_logs WHERE machine_id = :mid AND status = 'Active'"
    );
    $otherStmt->execute([':mid' => $event['machine_id']]);
    if ((int)$otherStmt->fetchColumn() === 0) {
        $mUpd = $pdo->prepare(
            "UPDATE machines SET status = 'Active' WHERE id = :mid AND status = 'Maintenance'"
        );
        $mUpd->execute([':mid' => $event['machine_id']]);
    }

    $pdo->commit();
    set_flash('success', 'Downtime event marked as Resolved.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', $e->getMessage());
}

redirect('downtime/index.php');
