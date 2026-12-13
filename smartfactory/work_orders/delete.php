<?php
/**
 * SmartFactory MES - Delete Work Order
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect('work_orders/index.php');
}

require_csrf();

$id = validate_positive_int($_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid work order ID.');
    redirect('work_orders/index.php');
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT id, order_number FROM work_orders WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$wo = $stmt->fetch();

if (!$wo) {
    set_flash('error', 'Work order not found.');
    redirect('work_orders/index.php');
}

$del = $pdo->prepare('DELETE FROM work_orders WHERE id = :id');
$del->execute([':id' => $id]);

set_flash('success', "Work order '{$wo['order_number']}' deleted successfully.");
redirect('work_orders/index.php');
