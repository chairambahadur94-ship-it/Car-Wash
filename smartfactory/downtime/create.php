<?php
/**
 * SmartFactory MES - Report Machine Downtime / Breakdown
 */

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo  = get_db();
$user = current_user();

$machines = $pdo->query("SELECT id, machine_name, machine_code, status FROM machines ORDER BY machine_name ASC")->fetchAll();
$errors   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $machineId   = validate_positive_int($_POST['machine_id'] ?? null);
    $reason      = trim((string)($_POST['reason'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $startInput  = trim((string)($_POST['start_time'] ?? ''));
    $endInput    = trim((string)($_POST['end_time'] ?? ''));
    $setMaint    = !empty($_POST['set_maintenance']);

    if ($machineId === null) {
        $errors[] = 'Please select a valid machine.';
    }
    if ($reason === '' || mb_strlen($reason) > 150) {
        $errors[] = 'Downtime reason is required (max 150 characters).';
    }
    if (mb_strlen($description) > 1500) {
        $errors[] = 'Description cannot exceed 1500 characters.';
    }

    $startTs = $startInput !== '' ? strtotime($startInput) : false;
    if ($startTs === false) {
        $errors[] = 'Please provide a valid start date and time.';
    }

    $endTime = null;
    $status  = 'Active';
    if ($endInput !== '') {
        $endTs = strtotime($endInput);
        if ($endTs === false) {
            $errors[] = 'Please provide a valid end date and time, or leave it blank for an active breakdown.';
        } elseif ($startTs !== false && $endTs < $startTs) {
            $errors[] = 'End time cannot be earlier than start time.';
        } else {
            $endTime = date('Y-m-d H:i:s', $endTs);
            $status  = 'Resolved';
        }
    }

    if (empty($errors)) {
        $mCheck = $pdo->prepare('SELECT id, machine_name FROM machines WHERE id = :id LIMIT 1');
        $mCheck->execute([':id' => $machineId]);
        $machine = $mCheck->fetch();
        if (!$machine) {
            $errors[] = 'Selected machine does not exist.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO downtime_logs (machine_id, reason, description, start_time, end_time, status, recorded_by)
                 VALUES (:machine_id, :reason, :description, :start_time, :end_time, :status, :recorded_by)'
            );
            $stmt->execute([
                ':machine_id'  => $machineId,
                ':reason'      => $reason,
                ':description' => $description !== '' ? $description : null,
                ':start_time'  => date('Y-m-d H:i:s', $startTs),
                ':end_time'    => $endTime,
                ':status'      => $status,
                ':recorded_by' => $user['id'],
            ]);

            if ($status === 'Active' && $setMaint) {
                $mUpd = $pdo->prepare("UPDATE machines SET status = 'Maintenance' WHERE id = :id");
                $mUpd->execute([':id' => $machineId]);
            }

            $pdo->commit();

            set_flash('success', "Downtime event logged for '{$machine['machine_name']}' ({$status}).");
            redirect('downtime/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to record downtime event: ' . $e->getMessage();
        }
    }
}

$defaultStart = date('Y-m-d\TH:i');

$pageTitle    = 'Report Downtime';
$pageSubtitle = 'Log a machine breakdown or scheduled maintenance stop';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 780px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Report Machine Breakdown</h2>
            <p class="card-subtitle">Leave End Time blank to keep the incident Active until resolved</p>
        </div>
        <a href="<?= e(url('downtime/index.php')) ?>" class="btn btn-sm btn-secondary">&larr; Back to Downtime</a>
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

        <form method="POST" action="<?= e(url('downtime/create.php')) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="machine_id">Machine <span class="required-star">*</span></label>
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
                    <label for="reason">Downtime Reason <span class="required-star">*</span></label>
                    <input
                        type="text"
                        id="reason"
                        name="reason"
                        class="form-control"
                        value="<?= e(old('reason')) ?>"
                        placeholder="e.g., Spindle Overheat, Sensor Fault, Power Trip"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="start_time">Start Time <span class="required-star">*</span></label>
                    <input
                        type="datetime-local"
                        id="start_time"
                        name="start_time"
                        class="form-control"
                        value="<?= e(old('start_time', $defaultStart)) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="end_time">End Time (Optional)</label>
                    <input
                        type="datetime-local"
                        id="end_time"
                        name="end_time"
                        class="form-control"
                        value="<?= e(old('end_time')) ?>"
                    >
                    <span class="form-hint">Provide if already resolved; otherwise leave empty.</span>
                </div>

                <div class="form-group full-width">
                    <label for="description">Detailed Description</label>
                    <textarea
                        id="description"
                        name="description"
                        class="form-control"
                        placeholder="Describe symptoms, error codes, or maintenance actions needed..."
                    ><?= e(old('description')) ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label style="display:inline-flex; align-items:center; gap:8px; font-weight:500; cursor:pointer;">
                        <input type="checkbox" name="set_maintenance" value="1" checked>
                        <span>Automatically set machine status to <strong>Maintenance</strong> (when incident is Active)</span>
                    </label>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('downtime/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-warning">Log Downtime Event</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
