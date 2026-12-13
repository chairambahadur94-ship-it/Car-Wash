<?php
/**
 * SmartFactory MES - Delete User Safely (Admin Only)
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect('users/index.php');
}

require_csrf();

$id = validate_positive_int($_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid user ID.');
    redirect('users/index.php');
}

$authUser = current_user();
if ($id === (int)$authUser['id']) {
    set_flash('error', 'You cannot delete your own currently signed-in account.');
    redirect('users/index.php');
}

$pdo  = get_db();
$stmt = $pdo->prepare('SELECT id, name, role FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$target = $stmt->fetch();

if (!$target) {
    set_flash('error', 'User not found.');
    redirect('users/index.php');
}

if ($target['role'] === 'Admin') {
    $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn();
    if ($adminCount <= 1) {
        set_flash('error', 'Cannot delete the last remaining Admin account.');
        redirect('users/index.php');
    }
}

$del = $pdo->prepare('DELETE FROM users WHERE id = :id');
$del->execute([':id' => $id]);

set_flash('success', "User '{$target['name']}' deleted safely.");
redirect('users/index.php');
