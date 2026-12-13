<?php
/**
 * SmartFactory MES - User Management (Admin Only)
 */

require_once __DIR__ . '/../includes/auth.php';
require_role(['Admin']);

$pdo          = get_db();
$allowedRoles = ['Admin', 'Supervisor', 'Operator'];
$authUser     = current_user();

$search = trim((string)($_GET['search'] ?? ''));
$role   = (string)($_GET['role'] ?? '');

$sql = "
    SELECT
        u.id, u.name, u.email, u.role, u.created_at,
        (SELECT COUNT(*) FROM work_orders wo WHERE wo.assigned_operator = u.id) AS assigned_orders,
        (SELECT COUNT(*) FROM production_logs pl WHERE pl.recorded_by = u.id) AS logged_runs
    FROM users u
    WHERE 1 = 1
";
$params = [];

if ($search !== '') {
    $sql .= " AND (u.name LIKE :s1 OR u.email LIKE :s2)";
    $like = '%' . $search . '%';
    $params[':s1'] = $like;
    $params[':s2'] = $like;
}
if ($role !== '' && in_array($role, $allowedRoles, true)) {
    $sql .= " AND u.role = :role";
    $params[':role'] = $role;
}

$sql .= " ORDER BY FIELD(u.role, 'Admin', 'Supervisor', 'Operator'), u.name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle    = 'User Management';
$pageSubtitle = 'Manage factory accounts and enforce role-based access permissions';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">System Users (<?= count($users) ?>)</h2>
            <p class="card-subtitle">Admins have full access &middot; Supervisors manage operations &middot; Operators log production &amp; downtime</p>
        </div>
        <a href="<?= e(url('users/create.php')) ?>" class="btn btn-primary">+ Add User</a>
    </div>

    <form method="GET" action="<?= e(url('users/index.php')) ?>" class="filter-bar">
        <div class="filter-group" style="flex: 2;">
            <label for="search">Search</label>
            <input type="text" id="search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search by name or email...">
        </div>

        <div class="filter-group">
            <label for="role">Role</label>
            <select id="role" name="role" class="form-control">
                <option value="">All Roles</option>
                <?php foreach ($allowedRoles as $r): ?>
                    <option value="<?= e($r) ?>" <?= $role === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(url('users/index.php')) ?>" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th class="num-col">Assigned Orders</th>
                    <th class="num-col">Production Logs</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($users)): ?>
                <tr><td colspan="7" class="empty-state">No users found matching your criteria.</td></tr>
            <?php else: ?>
                <?php foreach ($users as $u):
                    $roleBadge = match ($u['role']) {
                        'Admin'      => 'badge-info',
                        'Supervisor' => 'badge-warning',
                        default      => 'badge-success',
                    };
                ?>
                    <tr>
                        <td>
                            <strong><?= e($u['name']) ?></strong>
                            <?php if ((int)$u['id'] === (int)$authUser['id']): ?>
                                <span class="badge badge-neutral" style="margin-left:6px;">You</span>
                            <?php endif; ?>
                        </td>
                        <td><code><?= e($u['email']) ?></code></td>
                        <td><span class="badge <?= e($roleBadge) ?>"><?= e($u['role']) ?></span></td>
                        <td class="num-col"><?= (int)$u['assigned_orders'] ?></td>
                        <td class="num-col"><?= (int)$u['logged_runs'] ?></td>
                        <td><?= e(format_date($u['created_at'])) ?></td>
                        <td>
                            <div class="actions-col">
                                <a href="<?= e(url('users/edit.php?id=' . $u['id'])) ?>" class="btn btn-sm btn-secondary">Edit</a>
                                <?php if ((int)$u['id'] !== (int)$authUser['id']): ?>
                                    <form
                                        method="POST"
                                        action="<?= e(url('users/delete.php')) ?>"
                                        data-confirm="Delete user '<?= e($u['name']) ?>' (<?= e($u['email']) ?>)? Historical production and downtime records will be preserved."
                                        data-confirm-title="Delete User"
                                        data-confirm-btn="Delete"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
