<?php
/**
 * SmartFactory MES - Edit Work Order
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

$pdo = get_db();
$allowedStatuses   = ['Pending', 'In Progress', 'Completed', 'On Hold'];
$allowedPriorities = ['Low', 'Medium', 'High', 'Critical'];

$id = validate_positive_int($_GET['id'] ?? $_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid work order ID.');
    redirect('work_orders/index.php');
}

$stmt = $pdo->prepare('SELECT * FROM work_orders WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$wo = $stmt->fetch();

if (!$wo) {
    set_flash('error', 'Work order not found.');
    redirect('work_orders/index.php');
}

$machines  = $pdo->query("SELECT id, machine_name, machine_code, status FROM machines ORDER BY machine_name ASC")->fetchAll();
$operators = $pdo->query("SELECT id, name, role FROM users ORDER BY FIELD(role, 'Operator', 'Supervisor', 'Admin'), name ASC")->fetchAll();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $productName       = trim((string)($_POST['product_name'] ?? ''));
    $quantity          = validate_positive_int($_POST['quantity'] ?? null);
    $completedQuantity = filter_var($_POST['completed_quantity'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $machineId         = validate_positive_int($_POST['machine_id'] ?? null);
    $assignedOperator  = ($_POST['assigned_operator'] ?? '') !== '' ? validate_positive_int($_POST['assigned_operator']) : null;
    $priority          = (string)($_POST['priority'] ?? 'Medium');
    $status            = (string)($_POST['status'] ?? 'Pending');
    $startDate         = trim((string)($_POST['start_date'] ?? ''));
    $dueDate           = trim((string)($_POST['due_date'] ?? ''));

    if ($productName === '' || mb_strlen($productName) > 150) {
        $errors[] = 'Product name is required (max 150 characters).';
    }
    if ($quantity === null || $quantity < 1) {
        $errors[] = 'Ordered quantity must be a positive whole number.';
    }
    if ($completedQuantity === false) {
        $errors[] = 'Completed quantity must be zero or a positive integer.';
    } elseif ($quantity !== null && (int)$completedQuantity > $quantity) {
        $errors[] = "Completed quantity ({$completedQuantity}) cannot exceed ordered quantity ({$quantity}).";
    }
    if ($machineId === null) {
        $errors[] = 'Please select a valid machine.';
    }
    if (!in_array($priority, $allowedPriorities, true)) {
        $errors[] = 'Invalid priority selected.';
    }
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Invalid status selected.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $errors[] = 'Valid start date is required.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        $errors[] = 'Valid due date is required.';
    } elseif ($startDate !== '' && $dueDate < $startDate) {
        $errors[] = 'Due date cannot be earlier than start date.';
    }

    if (empty($errors)) {
        $mCheck = $pdo->prepare('SELECT COUNT(*) FROM machines WHERE id = :id');
        $mCheck->execute([':id' => $machineId]);
        if ((int)$mCheck->fetchColumn() === 0) {
            $errors[] = 'Selected machine does not exist.';
        }

        if ($assignedOperator !== null) {
            $uCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
            $uCheck->execute([':id' => $assignedOperator]);
            if ((int)$uCheck->fetchColumn() === 0) {
                $errors[] = 'Selected operator does not exist.';
            }
        }
    }

    if (empty($errors)) {
        $upd = $pdo->prepare(
            'UPDATE work_orders
             SET product_name       = :product_name,
                 quantity           = :quantity,
                 completed_quantity = :completed_quantity,
                 machine_id         = :machine_id,
                 assigned_operator  = :assigned_operator,
                 priority           = :priority,
                 status             = :status,
                 start_date         = :start_date,
                 due_date           = :due_date
             WHERE id = :id'
        );
        $upd->execute([
            ':product_name'       => $productName,
            ':quantity'           => $quantity,
            ':completed_quantity' => (int)$completedQuantity,
            ':machine_id'         => $machineId,
            ':assigned_operator'  => $assignedOperator,
            ':priority'           => $priority,
            ':status'             => $status,
            ':start_date'         => $startDate,
            ':due_date'           => $dueDate,
            ':id'                 => $id,
        ]);

        set_flash('success', "Work order '{$wo['order_number']}' updated successfully.");
        redirect('work_orders/view.php?id=' . $id);
    }

    $wo['product_name']       = $productName;
    $wo['quantity']           = $quantity ?? $wo['quantity'];
    $wo['completed_quantity'] = $completedQuantity !== false ? (int)$completedQuantity : $wo['completed_quantity'];
    $wo['machine_id']         = $machineId ?? $wo['machine_id'];
    $wo['assigned_operator']  = $assignedOperator;
    $wo['priority']           = $priority;
    $wo['status']             = $status;
    $wo['start_date']         = $startDate;
    $wo['due_date']           = $dueDate;
}

$pageTitle    = 'Edit Work Order';
$pageSubtitle = 'Modify schedule, target quantity, or assignments';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 840px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Edit: <?= e($wo['order_number']) ?></h2>
            <p class="card-subtitle"><?= e($wo['product_name']) ?></p>
        </div>
        <a href="<?= e(url('work_orders/index.php')) ?>" class="btn btn-sm btn-secondary">&larr; Back to Work Orders</a>
    </div>

    <div class="card-body">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <div>
                    <strong>Please fix the following errors:</strong>
                    <ul style="margin:6px 0 0 18px;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('work_orders/edit.php?id=' . $id)) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label>Order Number</label>
                    <input type="text" class="form-control" value="<?= e($wo['order_number']) ?>" disabled>
                </div>

                <div class="form-group">
                    <label for="product_name">Product Name <span class="required-star">*</span></label>
                    <input type="text" id="product_name" name="product_name" class="form-control" value="<?= e($wo['product_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="quantity">Ordered Quantity <span class="required-star">*</span></label>
                    <input type="number" id="quantity" name="quantity" class="form-control" min="1" value="<?= (int)$wo['quantity'] ?>" required>
                </div>

                <div class="form-group">
                    <label for="completed_quantity">Completed Quantity</label>
                    <input type="number" id="completed_quantity" name="completed_quantity" class="form-control" min="0" max="<?= (int)$wo['quantity'] ?>" value="<?= (int)$wo['completed_quantity'] ?>" required>
                    <span class="form-hint">Cannot exceed ordered quantity.</span>
                </div>

                <div class="form-group">
                    <label for="machine_id">Assigned Machine <span class="required-star">*</span></label>
                    <select id="machine_id" name="machine_id" class="form-control" required>
                        <?php foreach ($machines as $m): ?>
                            <option value="<?= (int)$m['id'] ?>" <?= (int)$wo['machine_id'] === (int)$m['id'] ? 'selected' : '' ?>>
                                <?= e($m['machine_name']) ?> (<?= e($m['machine_code']) ?> — <?= e($m['status']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="assigned_operator">Assigned Operator</label>
                    <select id="assigned_operator" name="assigned_operator" class="form-control">
                        <option value="">-- Unassigned --</option>
                        <?php foreach ($operators as $op): ?>
                            <option value="<?= (int)$op['id'] ?>" <?= (int)$wo['assigned_operator'] === (int)$op['id'] ? 'selected' : '' ?>>
                                <?= e($op['name']) ?> (<?= e($op['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="priority">Priority <span class="required-star">*</span></label>
                    <select id="priority" name="priority" class="form-control" required>
                        <?php foreach ($allowedPriorities as $pr): ?>
                            <option value="<?= e($pr) ?>" <?= $wo['priority'] === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Status <span class="required-star">*</span></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= $wo['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="start_date">Start Date <span class="required-star">*</span></label>
                    <input type="date" id="start_date" name="start_date" class="form-control" value="<?= e($wo['start_date']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="due_date">Due Date <span class="required-star">*</span></label>
                    <input type="date" id="due_date" name="due_date" class="form-control" value="<?= e($wo['due_date']) ?>" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('work_orders/view.php?id=' . $id)) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
