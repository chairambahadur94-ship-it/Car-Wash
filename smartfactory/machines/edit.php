<?php
/**
 * SmartFactory MES - Edit Machine
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

$pdo = get_db();
$allowedStatuses = ['Active', 'Idle', 'Maintenance', 'Offline'];

$id = validate_positive_int($_GET['id'] ?? $_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid machine ID.');
    redirect('machines/index.php');
}

$stmt = $pdo->prepare('SELECT * FROM machines WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$machine = $stmt->fetch();

if (!$machine) {
    set_flash('error', 'Machine not found.');
    redirect('machines/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $machineName = trim((string)($_POST['machine_name'] ?? ''));
    $machineCode = strtoupper(trim((string)($_POST['machine_code'] ?? '')));
    $machineType = trim((string)($_POST['machine_type'] ?? ''));
    $status      = (string)($_POST['status'] ?? 'Active');
    $location    = trim((string)($_POST['location'] ?? ''));

    if ($machineName === '' || mb_strlen($machineName) > 120) {
        $errors[] = 'Machine name is required (max 120 characters).';
    }
    if ($machineCode === '' || mb_strlen($machineCode) > 50 || !preg_match('/^[A-Z0-9_-]+$/', $machineCode)) {
        $errors[] = 'Machine code is required (uppercase letters, numbers, hyphens, underscores only).';
    }
    if ($machineType === '' || mb_strlen($machineType) > 80) {
        $errors[] = 'Machine type is required (max 80 characters).';
    }
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Invalid machine status selected.';
    }
    if ($location === '' || mb_strlen($location) > 120) {
        $errors[] = 'Location is required (max 120 characters).';
    }

    if (empty($errors)) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM machines WHERE machine_code = :code AND id != :id');
        $check->execute([':code' => $machineCode, ':id' => $id]);
        if ((int)$check->fetchColumn() > 0) {
            $errors[] = "Machine code '{$machineCode}' is already assigned to another machine.";
        }
    }

    if (empty($errors)) {
        $upd = $pdo->prepare(
            'UPDATE machines
             SET machine_name = :name,
                 machine_code = :code,
                 machine_type = :type,
                 status       = :status,
                 location     = :location
             WHERE id = :id'
        );
        $upd->execute([
            ':name'     => $machineName,
            ':code'     => $machineCode,
            ':type'     => $machineType,
            ':status'   => $status,
            ':location' => $location,
            ':id'       => $id,
        ]);

        set_flash('success', "Machine '{$machineName}' updated successfully.");
        redirect('machines/index.php');
    }

    // Keep submitted values on error
    $machine['machine_name'] = $machineName;
    $machine['machine_code'] = $machineCode;
    $machine['machine_type'] = $machineType;
    $machine['status']       = $status;
    $machine['location']     = $location;
}

$pageTitle    = 'Edit Machine';
$pageSubtitle = 'Update equipment specifications and status';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 780px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Edit: <?= e($machine['machine_name']) ?></h2>
            <p class="card-subtitle">Machine Code: <code><?= e($machine['machine_code']) ?></code></p>
        </div>
        <a href="<?= e(url('machines/index.php')) ?>" class="btn btn-sm btn-secondary">&larr; Back to Machines</a>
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

        <form method="POST" action="<?= e(url('machines/edit.php?id=' . $id)) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="machine_name">Machine Name <span class="required-star">*</span></label>
                    <input type="text" id="machine_name" name="machine_name" class="form-control" value="<?= e($machine['machine_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="machine_code">Machine Code <span class="required-star">*</span></label>
                    <input type="text" id="machine_code" name="machine_code" class="form-control" value="<?= e($machine['machine_code']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="machine_type">Machine Type <span class="required-star">*</span></label>
                    <input type="text" id="machine_type" name="machine_type" class="form-control" value="<?= e($machine['machine_type']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="status">Status <span class="required-star">*</span></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= $machine['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group full-width">
                    <label for="location">Shop-Floor Location <span class="required-star">*</span></label>
                    <input type="text" id="location" name="location" class="form-control" value="<?= e($machine['location']) ?>" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('machines/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Update Machine</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
