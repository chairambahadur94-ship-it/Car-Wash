<?php
/**
 * SmartFactory MES - Create User (Admin Only)
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin']);

$pdo          = get_db();
$allowedRoles = ['Admin', 'Supervisor', 'Operator'];
$errors       = [];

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
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
        $dup->execute([':email' => $email]);
        if ((int)$dup->fetchColumn() > 0) {
            $errors[] = "An account with email '{$email}' already exists.";
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password, role)
             VALUES (:name, :email, :password, :role)'
        );
        $stmt->execute([
            ':name'     => $name,
            ':email'    => $email,
            ':password' => password_hash($password, PASSWORD_DEFAULT),
            ':role'     => $role,
        ]);

        set_flash('success', "User '{$name}' ({$role}) created successfully.");
        redirect('users/index.php');
    }
}

$pageTitle    = 'Add User';
$pageSubtitle = 'Create a new factory account with hashed credentials';
include __DIR__ . '/../includes/header.php';
?>

<div class="card" style="max-width: 720px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">New User Account</h2>
            <p class="card-subtitle">Passwords are stored using PHP bcrypt password_hash()</p>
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

        <form method="POST" action="<?= e(url('users/create.php')) ?>" data-prevent-double-submit>
            <?= csrf_field() ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Full Name <span class="required-star">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e(old('name')) ?>" placeholder="e.g., Jordan Patel" required>
                </div>

                <div class="form-group">
                    <label for="email">Email Address <span class="required-star">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= e(old('email')) ?>" placeholder="jordan@smartfactory.local" required>
                </div>

                <div class="form-group full-width">
                    <label for="role">Role <span class="required-star">*</span></label>
                    <select id="role" name="role" class="form-control" required>
                        <?php foreach ($allowedRoles as $r): ?>
                            <option value="<?= e($r) ?>" <?= old('role', 'Operator') === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="password">Password <span class="required-star">*</span></label>
                    <input type="password" id="password" name="password" class="form-control" minlength="6" placeholder="Minimum 6 characters" required>
                </div>

                <div class="form-group">
                    <label for="password_confirm">Confirm Password <span class="required-star">*</span></label>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-control" minlength="6" placeholder="Re-enter password" required>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(url('users/index.php')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
