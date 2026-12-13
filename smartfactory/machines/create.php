<?php
/**
 * SmartFactory MES - Add New Machine
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin', 'Supervisor']);

$pdo = get_db();
$allowedStatuses = ['Active', 'Idle', 'Maintenance', 'Offline'];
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
        // Check duplicate machine_code
        $check = $pdo->prepare('SELECT COUNT(*) FROM machines WHERE machine_code = :code');
        $check->execute([':code' => $machineCode]);
        if ((int)$check->fetchColumn() > 0) {
            $errors[] = "Machine code '{$machineCode}' already exists.";
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO machines (machine_name, machine_code, machine_type, status, location)
             VALUES (:name, :code, :type, :status, :location)'
        );
        $stmt->execute([
            ':name'     => $machineName,
            ':code'     => $machineCode,
            ':type'     => $machineType,
            ':status'   => $status,
            ':location' => $location,
        ]);

        set_flash('success', "Machine '{$machineName}' ({$machineCode}) added successfully.");
        redirect('machines/index.php');
    }
}

$pageTitle    = 'Add Machine';
$pageSubtitle = 'Register a new piece of production equipment';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 780px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">New Machine Details</h2>
            <p class="card-subtitle">Enter equipment specifications and shop-floor location</p>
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

        <form method="POST" action="<?= e(url('machines/create.php')) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="machine_name">Machine Name <span class="required-star">*</span></label>
                    <input type="text" id="machine_name" name="machine_name" class="form-control" value="<?= e(old('machine_name')) ?>" placeholder="e.g., CNC Milling Center Beta" required>
                </div>

                <div class="form-group">
                    <label for="machine_code">Machine Code <span class="required-star">*</span></label>
                    <input type="text" id="machine_code" name="machine_code" class="form-control" value="<?= e(old('machine_code')) ?>" placeholder="e.g., CNC-007" required>
                    <span class="form-hint">Unique identifier (letters, numbers, hyphens).</span>
                </div>

                <div class="form-group">
                    <label for="machine_type">Machine Type <span class="required-star">*</span></label>
                    <input type="text" id="machine_type" name="machine_type" class="form-control" value="<?= e(old('machine_type')) ?>" placeholder="e.g., CNC Mill, Hydraulic Press, Welding Robot" required>
                </div>

                <div class="form-group">
                    <label for="status">Initial Status <span class="required-star">*</span></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($allowedStatuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= old('status', 'Active') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group full-width">
                    <label for="location">Shop-Floor Location <span class="required-star">*</span></label>
                    <input type="text" id="location" name="location" class="form-control" value="<?= e(old('location')) ?>" placeholder="e.g., Bay A - Line 3" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('machines/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Machine</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
