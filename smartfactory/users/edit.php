<?php
/**
 * SmartFactory MES - Edit User (Admin Only)
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin']);

$pdo          = get_db();
$allowedRoles = ['Admin', 'Supervisor', 'Operator'];
$authUser     = current_user();

$id = validate_positive_int($_GET['id'] ?? $_POST['id'] ?? null);
if ($id === null) {
    set_flash('error', 'Invalid user ID.');
    redirect('users/index.php');
}

$stmt = $pdo->prepare('SELECT id, name, email, role FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$editUser = $stmt->fetch();

if (!$editUser) {
    set_flash('error', 'User not found.');
    redirect('users/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name            = trim((string)($_POST['name'] ?? ''));
    $email           = strtolower(trim((string)($_POST['email'] ?? '')));
    $role            = (string)($_POST['role'] ?? 'Operator');
    $password        = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Full name is required (max 100 characters).';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = 'A valid email address is required.';
    }
    if (!in_array($role, $allowedRoles, true)) {
        $errors[] = 'Invalid user role selected.';
    }
    if ($password !== '') {
        if (strlen($password) < 6) {
            $errors[] = 'New password must be at least 6 characters long.';
        } elseif ($password !== $passwordConfirm) {
            $errors[] = 'New password confirmation does not match.';
        }
    }

    // Prevent demoting the last Admin
    if ($editUser['role'] === 'Admin' && $role !== 'Admin') {
        $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn();
        if ($adminCount <= 1) {
            $errors[] = 'Cannot change role: at least one Admin account must remain in the system.';
        }
    }

    if (empty($errors)) {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND id != :id');
        $dup->execute([':email' => $email, ':id' => $id]);
        if ((int)$dup->fetchColumn() > 0) {
            $errors[] = "Email '{$email}' is already used by another account.";
        }
    }

    if (empty($errors)) {
        if ($password !== '') {
            $upd = $pdo->prepare(
                'UPDATE users SET name = :name, email = :email, role = :role, password = :password WHERE id = :id'
            );
            $upd->execute([
                ':name'     => $name,
                ':email'    => $email,
                ':role'     => $role,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':id'       => $id,
            ]);
        } else {
            $upd = $pdo->prepare(
                'UPDATE users SET name = :name, email = :email, role = :role WHERE id = :id'
            );
            $upd->execute([
                ':name'  => $name,
                ':email' => $email,
                ':role'  => $role,
                ':id'    => $id,
            ]);
        }

        // Refresh active session details if editing self
        if ((int)$id === (int)$authUser['id']) {
            $_SESSION['user']['name']  = $name;
            $_SESSION['user']['email'] = $email;
            $_SESSION['user']['role']  = $role;
        }

        set_flash('success', "User '{$name}' updated successfully.");
        redirect('users/index.php');
    }

    $editUser['name']  = $name;
    $editUser['email'] = $email;
    $editUser['role']  = $role;
}

$pageTitle    = 'Edit User';
$pageSubtitle = 'Update user profile, role assignment, or reset password';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 720px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Edit: <?= e($editUser['name']) ?></h2>
            <p class="card-subtitle"><code><?= e($editUser['email']) ?></code></p>
        </div>
        <a href="<?= e(url('users/index.php')) ?>" class="btn btn-sm btn-secondary">&larr; Back to Users</a>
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

        <form method="POST" action="<?= e(url('users/edit.php?id=' . $id)) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$id ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Full Name <span class="required-star">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($editUser['name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Email Address <span class="required-star">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= e($editUser['email']) ?>" required>
                </div>

                <div class="form-group full-width">
                    <label for="role">Role <span class="required-star">*</span></label>
                    <select id="role" name="role" class="form-control" required>
                        <?php foreach ($allowedRoles as $r): ?>
                            <option value="<?= e($r) ?>" <?= $editUser['role'] === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="password">New Password (Optional)</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="6" placeholder="Leave blank to keep current">
                </div>

                <div class="form-group">
                    <label for="password_confirm">Confirm New Password</label>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-control" minlength="6" placeholder="Re-enter new password">
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('users/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
