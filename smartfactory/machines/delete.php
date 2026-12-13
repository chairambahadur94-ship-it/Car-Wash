<?php
/**
 * SmartFactory MES - Delete Machine (Protected by FK & Reference Checks)
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect('machines/index.php');
}

require_csrf();

$id = validate_positive_int($_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid machine ID.');
    redirect('machines/index.php');
}

$pdo = get_db();

// Check if machine exists
$stmt = $pdo->prepare('SELECT id, machine_name, machine_code FROM machines WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$machine = $stmt->fetch();

if (!$machine) {
    set_flash('error', 'Machine not found.');
    redirect('machines/index.php');
}

// Prevent deletion if referenced by work orders
$woCheck = $pdo->prepare('SELECT COUNT(*) FROM work_orders WHERE machine_id = :id');
$woCheck->execute([':id' => $id]);
$woCount = (int)$woCheck->fetchColumn();

if ($woCount > 0) {
    set_flash(
        'error',
        "Cannot delete '{$machine['machine_name']}' ({$machine['machine_code']}): it is referenced by {$woCount} work order(s). Reassign or remove those work orders first."
    );
    redirect('machines/index.php');
}

// Prevent deletion if referenced by downtime logs
$dtCheck = $pdo->prepare('SELECT COUNT(*) FROM downtime_logs WHERE machine_id = :id');
$dtCheck->execute([':id' => $id]);
$dtCount = (int)$dtCheck->fetchColumn();

if ($dtCount > 0) {
    set_flash(
        'error',
        "Cannot delete '{$machine['machine_name']}' ({$machine['machine_code']}): it has {$dtCount} downtime history record(s)."
    );
    redirect('machines/index.php');
}

try {
    $del = $pdo->prepare('DELETE FROM machines WHERE id = :id');
    $del->execute([':id' => $id]);
    set_flash('success', "Machine '{$machine['machine_name']}' ({$machine['machine_code']}) deleted successfully.");
} catch (PDOException $e) {
    error_log('Delete machine error: ' . $e->getMessage());
    set_flash('error', 'Cannot delete machine because it is still referenced by other records.');
}

redirect('machines/index.php');
