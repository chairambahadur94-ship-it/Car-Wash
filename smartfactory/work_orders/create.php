<?php
/**
 * SmartFactory MES - Create Work Order
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

$pdo = get_db();
$allowedStatuses   = ['Pending', 'In Progress', 'Completed', 'On Hold'];
$allowedPriorities = ['Low', 'Medium', 'High', 'Critical'];

$machines  = $pdo->query("SELECT id, machine_name, machine_code, status FROM machines ORDER BY machine_name ASC")->fetchAll();
$operators = $pdo->query("SELECT id, name, role FROM users ORDER BY FIELD(role, 'Operator', 'Supervisor', 'Admin'), name ASC")->fetchAll();

$defaultOrderNumber = generate_work_order_number($pdo);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $orderNumber      = strtoupper(trim((string)($_POST['order_number'] ?? '')));
    $productName      = trim((string)($_POST['product_name'] ?? ''));
    $quantity         = validate_positive_int($_POST['quantity'] ?? null);
    $machineId        = validate_positive_int($_POST['machine_id'] ?? null);
    $assignedOperator = ($_POST['assigned_operator'] ?? '') !== '' ? validate_positive_int($_POST['assigned_operator']) : null;
    $priority         = (string)($_POST['priority'] ?? 'Medium');
    $status           = (string)($_POST['status'] ?? 'Pending');
    $startDate        = trim((string)($_POST['start_date'] ?? ''));
    $dueDate          = trim((string)($_POST['due_date'] ?? ''));

    if ($orderNumber === '') {
        $orderNumber = generate_work_order_number($pdo);
    } elseif (mb_strlen($orderNumber) > 40 || !preg_match('/^[A-Z0-9_-]+$/', $orderNumber)) {
        $errors[] = 'Order number may only contain uppercase letters, numbers, hyphens, and underscores.';
    }

    if ($productName === '' || mb_strlen($productName) > 150) {
        $errors[] = 'Product name is required (max 150 characters).';
    }
    if ($quantity === null || $quantity < 1) {
        $errors[] = 'Ordered quantity must be a positive whole number.';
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

    // Verify foreign keys & uniqueness
    if (empty($errors)) {
        $dupCheck = $pdo->prepare('SELECT COUNT(*) FROM work_orders WHERE order_number = :num');
        $dupCheck->execute([':num' => $orderNumber]);
        if ((int)$dupCheck->fetchColumn() > 0) {
            $errors[] = "Order number '{$orderNumber}' already exists.";
        }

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
        $completedQty = ($status === 'Completed') ? $quantity : 0;
        $stmt = $pdo->prepare(
            'INSERT INTO work_orders
                (order_number, product_name, quantity, completed_quantity, machine_id, assigned_operator, priority, status, start_date, due_date)
             VALUES
                (:order_number, :product_name, :quantity, :completed_quantity, :machine_id, :assigned_operator, :priority, :status, :start_date, :due_date)'
        );
        $stmt->execute([
            ':order_number'       => $orderNumber,
            ':product_name'       => $productName,
            ':quantity'           => $quantity,
            ':completed_quantity' => $completedQty,
            ':machine_id'         => $machineId,
            ':assigned_operator'  => $assignedOperator,
            ':priority'           => $priority,
            ':status'             => $status,
            ':start_date'         => $startDate,
            ':due_date'           => $dueDate,
        ]);

        set_flash('success', "Work order '{$orderNumber}' created successfully.");
        redirect('work_orders/index.php');
    }
}

$pageTitle    = 'Create Work Order';
$pageSubtitle = 'Schedule a new manufacturing job on the shop floor';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 840px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">New Work Order</h2>
            <p class="card-subtitle">Assign machine, operator, target quantity, and schedule</p>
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

        <form method="POST" action="<?= e(url('work_orders/create.php')) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="order_number">Order Number <span class="required-star">*</span></label>
                    <input type="text" id="order_number" name="order_number" class="form-control" value="<?= e(old('order_number', $defaultOrderNumber)) ?>" required>
                    <span class="form-hint">Auto-generated unique work order code.</span>
                </div>

                <div class="form-group">
                    <label for="product_name">Product Name <span class="required-star">*</span></label>
                    <input type="text" id="product_name" name="product_name" class="form-control" value="<?= e(old('product_name')) ?>" placeholder="e.g., Aluminum Valve Housing" required>
                </div>

                <div class="form-group">
                    <label for="quantity">Target Quantity (Units) <span class="required-star">*</span></label>
                    <input type="number" id="quantity" name="quantity" class="form-control" min="1" value="<?= e(old('quantity', '100')) ?>" required>
                </div>

                <div class="form-group">
                    <label for="machine_id">Assigned Machine <span class="required-star">*</span></label>
                    <select id="machine_id" name="machine_id" class="form-control" required>
                        <option value="">-- Select Machine --</option>
                        <?php foreach ($machines as $m): ?>
                            <option value="<?= (int)$m['id'] ?>" <?= (string)old('machine_id') === (string)$m['id'] ? 'selected' : '' ?>>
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
                            <option value="<?= (int)$op['id'] ?>" <?= (string)old('assigned_operator') === (string)$op['id'] ? 'selected' : '' ?>>
                                <?= e($op['name']) ?> (<?= e($op['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="priority">Priority <span class="required-star">*</span></label>
                    <select id="priority" name="priority" class="form-control" required>
                        <?php foreach ($allowedPriorities as $pr): ?>
                            <option value="<?= e($pr) ?>" <?= old('priority', 'Medium') === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Status <span class="required-star">*</span></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= old('status', 'Pending') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="start_date">Start Date <span class="required-star">*</span></label>
                    <input type="date" id="start_date" name="start_date" class="form-control" value="<?= e(old('start_date', date('Y-m-d'))) ?>" required>
                </div>

                <div class="form-group">
                    <label for="due_date">Due Date <span class="required-star">*</span></label>
                    <input type="date" id="due_date" name="due_date" class="form-control" value="<?= e(old('due_date', date('Y-m-d', strtotime('+5 days')))) ?>" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('work_orders/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Create Work Order</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
