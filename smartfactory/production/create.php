<?php
/**
 * SmartFactory MES - Record Production Output (Transactional)
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo  = get_db();
$user = current_user();

// Load open work orders that still have remaining units
$openWorkOrders = $pdo->query("
    SELECT
        wo.id, wo.order_number, wo.product_name, wo.quantity, wo.completed_quantity, wo.status,
        m.machine_name, m.machine_code
    FROM work_orders wo
    INNER JOIN machines m ON m.id = wo.machine_id
    WHERE wo.status != 'Completed' AND wo.completed_quantity < wo.quantity
    ORDER BY FIELD(wo.status, 'In Progress', 'Pending', 'On Hold'), wo.due_date ASC
")->fetchAll();

$preselectedWoId = validate_positive_int($_GET['work_order_id'] ?? $_POST['work_order_id'] ?? null);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // Prevent duplicate form submissions via one-time submission token
    $submittedNonce = (string)($_POST['submission_nonce'] ?? '');
    $sessionNonce   = (string)($_SESSION['prod_submission_nonce'] ?? '');
    if ($submittedNonce === '' || $sessionNonce === '' || !hash_equals($sessionNonce, $submittedNonce)) {
        set_flash('warning', 'This production entry was already submitted or expired. Please verify the log before resubmitting.');
        redirect('production/index.php');
    }

    $workOrderId = validate_positive_int($_POST['work_order_id'] ?? null);
    $producedQty = filter_var($_POST['produced_quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $rejectedQty = filter_var($_POST['rejected_quantity'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $notes       = trim((string)($_POST['notes'] ?? ''));

    if ($workOrderId === null) {
        $errors[] = 'Please select a valid work order.';
    }
    if ($producedQty === false) {
        $errors[] = 'Produced quantity must be zero or a positive integer.';
    }
    if ($rejectedQty === false) {
        $errors[] = 'Rejected quantity must be zero or a positive integer.';
    }
    if ($producedQty !== false && $rejectedQty !== false && ((int)$producedQty + (int)$rejectedQty) === 0) {
        $errors[] = 'Enter at least 1 produced or rejected unit.';
    }
    if (mb_strlen($notes) > 1000) {
        $errors[] = 'Notes cannot exceed 1000 characters.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Lock work order row to guarantee atomic quantity validation
            $lockStmt = $pdo->prepare('SELECT * FROM work_orders WHERE id = :id FOR UPDATE');
            $lockStmt->execute([':id' => $workOrderId]);
            $wo = $lockStmt->fetch();

            if (!$wo) {
                throw new RuntimeException('Selected work order no longer exists.');
            }
            if ($wo['status'] === 'Completed') {
                throw new RuntimeException("Work order '{$wo['order_number']}' is already marked Completed.");
            }

            $remaining = (int)$wo['quantity'] - (int)$wo['completed_quantity'];
            if ((int)$producedQty > $remaining) {
                throw new RuntimeException(
                    "Produced quantity ({$producedQty}) exceeds remaining work order quantity ({$remaining} units left)."
                );
            }

            // 1. Insert production log
            $insStmt = $pdo->prepare(
                'INSERT INTO production_logs (work_order_id, produced_quantity, rejected_quantity, notes, recorded_by)
                 VALUES (:wo_id, :produced, :rejected, :notes, :recorded_by)'
            );
            $insStmt->execute([
                ':wo_id'       => $workOrderId,
                ':produced'    => (int)$producedQty,
                ':rejected'    => (int)$rejectedQty,
                ':notes'       => $notes !== '' ? $notes : null,
                ':recorded_by' => $user['id'],
            ]);

            // 2. Update work order completed_quantity and status
            $newCompleted = (int)$wo['completed_quantity'] + (int)$producedQty;
            $newStatus    = $wo['status'];
            if ($newCompleted >= (int)$wo['quantity']) {
                $newStatus = 'Completed';
            } elseif ($wo['status'] === 'Pending' && $newCompleted > 0) {
                $newStatus = 'In Progress';
            }

            $updStmt = $pdo->prepare(
                'UPDATE work_orders
                 SET completed_quantity = :completed, status = :status
                 WHERE id = :id'
            );
            $updStmt->execute([
                ':completed' => $newCompleted,
                ':status'    => $newStatus,
                ':id'        => $workOrderId,
            ]);

            $pdo->commit();

            // Consume nonce after successful commit
            unset($_SESSION['prod_submission_nonce']);

            $statusMsg = $newStatus === 'Completed' ? ' Work order is now Completed!' : '';
            set_flash('success', "Logged {$producedQty} produced and {$rejectedQty} rejected units for {$wo['order_number']}.{$statusMsg}");
            redirect('production/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

// Generate fresh one-time submission nonce for the form
$_SESSION['prod_submission_nonce'] = bin2hex(random_bytes(16));

$pageTitle    = 'Log Production Entry';
$pageSubtitle = 'Submit shift output and automatically update work order completion';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 780px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Production Entry Form</h2>
            <p class="card-subtitle">All entries are saved transactionally with quantity-limit validation</p>
        </div>
        <a href="<?= e(url('production/index.php')) ?>" class="btn btn-sm btn-secondary">&larr; Production History</a>
    </div>

    <div class="card-body">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <div>
                    <strong>Unable to save production entry:</strong>
                    <ul style="margin:6px 0 0 18px;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($openWorkOrders)): ?>
            <div class="alert alert-info">
                <span>All work orders are currently completed. Create a new work order before logging production.</span>
            </div>
        <?php else: ?>
            <form method="POST" action="<?= e(url('production/create.php')) ?>" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="submission_nonce" value="<?= e($_SESSION['prod_submission_nonce']) ?>">

                <div class="form-group">
                    <label for="work_order_id">Work Order <span class="required-star">*</span></label>
                    <select id="work_order_id" name="work_order_id" class="form-control" required>
                        <option value="">-- Select Open Work Order --</option>
                        <?php foreach ($openWorkOrders as $wo):
                            $rem = (int)$wo['quantity'] - (int)$wo['completed_quantity'];
                        ?>
                            <option
                                value="<?= (int)$wo['id'] ?>"
                                data-remaining="<?= $rem ?>"
                                data-total="<?= (int)$wo['quantity'] ?>"
                                data-completed="<?= (int)$wo['completed_quantity'] ?>"
                                <?= $preselectedWoId === (int)$wo['id'] ? 'selected' : '' ?>
                            >
                                <?= e($wo['order_number']) ?> — <?= e($wo['product_name']) ?>
                                [<?= e($wo['machine_code']) ?> | <?= $rem ?> remaining | <?= e($wo['status']) ?>]
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint" id="remainingHint">Select a work order to see remaining units.</span>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="produced_quantity">Produced Quantity (Good Units) <span class="required-star">*</span></label>
                        <input
                            type="number"
                            id="produced_quantity"
                            name="produced_quantity"
                            class="form-control"
                            min="0"
                            value="<?= e(old('produced_quantity', '0')) ?>"
                            required
                        >
                        <span class="form-hint">Cannot exceed remaining work order target.</span>
                    </div>

                    <div class="form-group">
                        <label for="rejected_quantity">Rejected Quantity (Scrap / QA Fail)</label>
                        <input
                            type="number"
                            id="rejected_quantity"
                            name="rejected_quantity"
                            class="form-control"
                            min="0"
                            value="<?= e(old('rejected_quantity', '0')) ?>"
                            required
                        >
                        <span class="form-hint">Tracked separately for quality yield reporting.</span>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 16px;">
                    <label for="notes">Production Notes</label>
                    <textarea
                        id="notes"
                        name="notes"
                        class="form-control"
                        placeholder="Shift remarks, QA observations, tooling changes, material lot #..."
                    ><?= e(old('notes')) ?></textarea>
                </div>

                <div class="form-actions">
                    <a href="<?= e(url('production/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">Submit Production Record</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
