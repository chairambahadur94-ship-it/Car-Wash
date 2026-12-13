<?php
/**
 * SmartFactory MES - Secure Database & Default Account Setup Script
 *
 * Run once via browser (http://localhost/smartfactory/setup.php)
 * or CLI (php setup.php) to create the database, tables, default
 * accounts (with password_hash), and sample factory data.
 */

require_once __DIR__ . '/config/database.php';

$isCli    = (PHP_SAPI === 'cli');
$isLocked = false;
$messages = [];
$errors   = [];

try {
    // 1. Connect to MariaDB server (before selecting database)
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $messages[] = 'Connected to MariaDB server successfully.';

    // Guard: prevent accidental public reinitialization via browser once an Admin exists
    if (!$isCli) {
        $dbExists = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = :db'
        );
        $dbExists->execute([':db' => DB_NAME]);
        if ((int)$dbExists->fetchColumn() > 0) {
            $tblExists = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'users'"
            );
            $tblExists->execute([':db' => DB_NAME]);
            if ((int)$tblExists->fetchColumn() > 0) {
                $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM `" . DB_NAME . "`.`users` WHERE role = 'Admin'")->fetchColumn();
                if ($adminCount > 0) {
                    $isLocked = true;
                    http_response_code(403);
                }
            }
        }
    }

    if (!$isLocked) {
    // 2. Execute schema.sql
    $schemaPath = __DIR__ . '/database/schema.sql';
    if (!file_exists($schemaPath)) {
        throw new RuntimeException('Schema file not found: database/schema.sql');
    }
    $schemaSql = file_get_contents($schemaPath);
    $pdo->exec($schemaSql);
    $messages[] = 'Database "' . DB_NAME . '" and all 5 tables verified/created.';

    // Switch to target database
    $pdo->exec('USE `' . DB_NAME . '`');

    // 3. Create default users using password_hash() if not already present
    $defaultUsers = [
        [
            'name'     => 'Nikhil Sharma',
            'email'    => 'admin@nexaplant.local',
            'password' => 'Admin@123',
            'role'     => 'Admin',
        ],
        [
            'name'     => 'Sophia Chen',
            'email'    => 'supervisor@nexaplant.local',
            'password' => 'Super@123',
            'role'     => 'Supervisor',
        ],
        [
            'name'     => 'Daniel Brooks',
            'email'    => 'operator@nexaplant.local',
            'password' => 'Oper@123',
            'role'     => 'Operator',
        ],
        [
            'name'     => 'Aarav Mehta',
            'email'    => 'aarav.operator@nexaplant.local',
            'password' => 'Oper@123',
            'role'     => 'Operator',
        ],
    ];

    $checkUserStmt  = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $insertUserStmt = $pdo->prepare(
        'INSERT INTO users (name, email, password, role) VALUES (:name, :email, :password, :role)'
    );

    $createdUsers = 0;
    foreach ($defaultUsers as $u) {
        $checkUserStmt->execute([':email' => $u['email']]);
        if (!$checkUserStmt->fetch()) {
            $insertUserStmt->execute([
                ':name'     => $u['name'],
                ':email'    => $u['email'],
                ':password' => password_hash($u['password'], PASSWORD_DEFAULT),
                ':role'     => $u['role'],
            ]);
            $createdUsers++;
        }
    }
    $messages[] = $createdUsers > 0
        ? "Created {$createdUsers} default user account(s) with secure bcrypt password hashes."
        : 'Default user accounts already exist (skipped).';

    // 4. Seed sample operational data if machines table is empty
    $machineCount = (int)$pdo->query('SELECT COUNT(*) FROM machines')->fetchColumn();
    if ($machineCount === 0) {
        $pdo->beginTransaction();

        // Lookup operator & supervisor IDs
        $adminId = (int)$pdo->query("SELECT id FROM users WHERE email = 'admin@nexaplant.local'")->fetchColumn();
        $supId   = (int)$pdo->query("SELECT id FROM users WHERE email = 'supervisor@nexaplant.local'")->fetchColumn();
        $op1Id   = (int)$pdo->query("SELECT id FROM users WHERE email = 'operator@nexaplant.local'")->fetchColumn();
        $op2Id   = (int)$pdo->query("SELECT id FROM users WHERE email = 'aarav.operator@nexaplant.local'")->fetchColumn();

        // Insert sample machines
        $machines = [
            ['5-Axis CNC Router R2', 'NX-CNC-101', '5-Axis CNC', 'Active', 'Hall 1 - Cell A'],
            ['EV Battery Press 400T', 'NX-PRS-102', 'Stamping Press', 'Active', 'Hall 1 - Cell B'],
            ['Fiber Laser Welder W9', 'NX-LSR-103', 'Laser Welder', 'Maintenance', 'Hall 2 - Cell A'],
            ['Composite Cure Oven C4', 'NX-OVN-104', 'Thermal Curing', 'Active', 'Hall 2 - Cell B'],
            ['Precision Grinder G12', 'NX-GRD-105', 'Surface Grinder', 'Idle', 'Hall 3 - Cell A'],
            ['Robotic Torque Line T2', 'NX-ASM-106', 'Torque Assembly', 'Active', 'Hall 3 - Cell B'],
        ];

        $mStmt = $pdo->prepare(
            'INSERT INTO machines (machine_name, machine_code, machine_type, status, location)
             VALUES (:name, :code, :type, :status, :location)'
        );
        $machineIds = [];
        foreach ($machines as $m) {
            $mStmt->execute([
                ':name'     => $m[0],
                ':code'     => $m[1],
                ':type'     => $m[2],
                ':status'   => $m[3],
                ':location' => $m[4],
            ]);
            $machineIds[$m[1]] = (int)$pdo->lastInsertId();
        }

        // Insert sample work orders
        $today     = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $threeAgo  = date('Y-m-d', strtotime('-3 days'));
        $fourAgo   = date('Y-m-d', strtotime('-4 days'));
        $sixAgo    = date('Y-m-d', strtotime('-6 days'));
        $inTwo     = date('Y-m-d', strtotime('+2 days'));
        $inThree   = date('Y-m-d', strtotime('+3 days'));
        $inFour    = date('Y-m-d', strtotime('+4 days'));
        $inSix     = date('Y-m-d', strtotime('+6 days'));

        $workOrders = [
            ['WO-NP-0101', 'EV Battery Tray Housing', 240, 240, $machineIds['NX-PRS-102'], $op1Id, 'High', 'Completed', $sixAgo, $yesterday],
            ['WO-NP-0102', 'Titanium Turbine Impeller', 180, 115, $machineIds['NX-CNC-101'], $op2Id, 'Critical', 'In Progress', $threeAgo, $inThree],
            ['WO-NP-0103', 'Carbon Cooling Manifold', 600, 410, $machineIds['NX-OVN-104'], $op1Id, 'Medium', 'In Progress', $threeAgo, $inFour],
            ['WO-NP-0104', 'Hardened Rotor Shaft', 350, 0, $machineIds['NX-GRD-105'], $op2Id, 'Low', 'Pending', $today, $inSix],
            ['WO-NP-0105', 'Busbar Copper Interconnect', 200, 75, $machineIds['NX-LSR-103'], $op1Id, 'High', 'On Hold', $threeAgo, $inTwo],
            ['WO-NP-0106', 'Servo Actuator Subassembly', 320, 320, $machineIds['NX-ASM-106'], $op2Id, 'Medium', 'Completed', $fourAgo, $today],
        ];

        $woStmt = $pdo->prepare(
            'INSERT INTO work_orders
                (order_number, product_name, quantity, completed_quantity, machine_id, assigned_operator, priority, status, start_date, due_date)
             VALUES
                (:order_number, :product_name, :quantity, :completed_quantity, :machine_id, :assigned_operator, :priority, :status, :start_date, :due_date)'
        );
        $woIds = [];
        foreach ($workOrders as $wo) {
            $woStmt->execute([
                ':order_number'       => $wo[0],
                ':product_name'       => $wo[1],
                ':quantity'           => $wo[2],
                ':completed_quantity' => $wo[3],
                ':machine_id'         => $wo[4],
                ':assigned_operator'  => $wo[5],
                ':priority'           => $wo[6],
                ':status'             => $wo[7],
                ':start_date'         => $wo[8],
                ':due_date'           => $wo[9],
            ]);
            $woIds[$wo[0]] = (int)$pdo->lastInsertId();
        }

        // Insert sample production logs
        $prodLogs = [
            [$woIds['WO-NP-0101'], 140, 2, 'Press tonnage nominal; dimensional check passed.', $op1Id, date('Y-m-d H:i:s', strtotime('-5 days 14:30'))],
            [$woIds['WO-NP-0101'], 100, 1, 'Completed final lot and transferred to QA.', $op1Id, date('Y-m-d H:i:s', strtotime('-2 days 16:15'))],
            [$woIds['WO-NP-0102'], 65, 2, '5-axis spindle runout verified at 0.004mm.', $op2Id, date('Y-m-d H:i:s', strtotime('-2 days 11:00'))],
            [$woIds['WO-NP-0102'], 50, 1, 'Coolant flow steady; surface finish nominal.', $op2Id, date('Y-m-d H:i:s', strtotime('-1 day 15:45'))],
            [$woIds['WO-NP-0103'], 210, 4, 'Autoclave cycle #18 completed at 185C.', $op1Id, date('Y-m-d H:i:s', strtotime('-1 day 10:20'))],
            [$woIds['WO-NP-0103'], 200, 3, 'Shift B curing run passed ultrasonic scan.', $op1Id, date('Y-m-d H:i:s', strtotime('-4 hours'))],
            [$woIds['WO-NP-0105'], 75, 2, 'Held for laser optic lens alignment.', $op1Id, date('Y-m-d H:i:s', strtotime('-1 day 09:00'))],
            [$woIds['WO-NP-0106'], 320, 2, 'Torque calibration verified across all 6 spindles.', $op2Id, date('Y-m-d H:i:s', strtotime('-5 hours'))],
        ];

        $plStmt = $pdo->prepare(
            'INSERT INTO production_logs (work_order_id, produced_quantity, rejected_quantity, notes, recorded_by, created_at)
             VALUES (:wo_id, :produced, :rejected, :notes, :recorded_by, :created_at)'
        );
        foreach ($prodLogs as $pl) {
            $plStmt->execute([
                ':wo_id'       => $pl[0],
                ':produced'    => $pl[1],
                ':rejected'    => $pl[2],
                ':notes'       => $pl[3],
                ':recorded_by' => $pl[4],
                ':created_at'  => $pl[5],
            ]);
        }

        // Insert sample downtime logs
        $downtimeLogs = [
            [$machineIds['NX-LSR-103'], 'Optic Lens Contamination', 'Protective quartz window fouled during copper weld; cleaning & recalibration in progress.', date('Y-m-d H:i:s', strtotime('-3 hours')), null, 'Active', $op1Id],
            [$machineIds['NX-CNC-101'], 'Tool Magazine Sensor', 'Proximity switch replaced on pocket #14.', date('Y-m-d H:i:s', strtotime('-68 hours')), date('Y-m-d H:i:s', strtotime('-66 hours')), 'Resolved', $supId],
            [$machineIds['NX-PRS-102'], 'Hydraulic Valve Seal', 'Replaced proportional relief seal during preventive check.', date('Y-m-d H:i:s', strtotime('-42 hours')), date('Y-m-d H:i:s', strtotime('-40 hours')), 'Resolved', $adminId],
        ];

        $dtStmt = $pdo->prepare(
            'INSERT INTO downtime_logs (machine_id, reason, description, start_time, end_time, status, recorded_by)
             VALUES (:machine_id, :reason, :description, :start_time, :end_time, :status, :recorded_by)'
        );
        foreach ($downtimeLogs as $dt) {
            $dtStmt->execute([
                ':machine_id'  => $dt[0],
                ':reason'      => $dt[1],
                ':description' => $dt[2],
                ':start_time'  => $dt[3],
                ':end_time'    => $dt[4],
                ':status'      => $dt[5],
                ':recorded_by' => $dt[6],
            ]);
        }

        $pdo->commit();
        $messages[] = 'Seeded sample machines, work orders, production logs, and downtime events.';
    } else {
        $messages[] = 'Sample machine data already exists (seed skipped).';
    }
    } // end if (!$isLocked)
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $errors[] = $e->getMessage();
}

if ($isCli) {
    echo "=== NexaPlant MES Setup ===\n";
    foreach ($messages as $m) {
        echo "[OK] {$m}\n";
    }
    foreach ($errors as $err) {
        echo "[ERROR] {$err}\n";
    }
    if (empty($errors)) {
        echo "\nDefault Accounts:\n";
        echo "  Admin:      admin@nexaplant.local / Admin@123\n";
        echo "  Supervisor: supervisor@nexaplant.local / Super@123\n";
        echo "  Operator:   operator@nexaplant.local / Oper@123\n";
    }
    exit(empty($errors) ? 0 : 1);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup — <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%233295FF'/%3E%3Cpath d='M6 24h20M8 24V12l5 4v-4l5 4V8h5v16' stroke='white' stroke-width='2.2' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL . '/assets/css/styles.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="auth-body">
    <div class="auth-container" style="max-width: 620px;">
        <div class="auth-card">
            <div class="auth-brand">
                <div class="brand-logo">NP</div>
                <div>
                    <h1>NexaPlant MES Setup</h1>
                    <p>Database initialization &amp; default accounts</p>
                </div>
            </div>

            <?php if ($isLocked): ?>
                <div class="alert alert-warning">
                    <strong>Setup Locked — Application Already Initialized</strong>
                </div>
                <p style="color: var(--text-secondary); margin: 0 0 20px;">
                    NexaPlant MES has already been initialized with an active Administrator account.
                    Public browser reinitialization is disabled for security.
                </p>
                <div style="display: flex; gap: 12px;">
                    <a href="<?= htmlspecialchars(BASE_URL . '/auth/login.php', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary" style="flex:1; text-align:center;">Go to Sign In</a>
                </div>
            <?php elseif (!empty($errors)): ?>
                <div class="alert alert-error">
                    <strong>Setup failed:</strong>
                    <ul style="margin: 8px 0 0 18px;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else: ?>
                <div class="alert alert-success">
                    <strong>Setup completed successfully!</strong>
                </div>
                <ul class="setup-checklist">
                    <?php foreach ($messages as $msg): ?>
                        <li>&#10003; <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>

                <div class="demo-credentials">
                    <h3>Default Login Accounts</h3>
                    <table>
                        <thead>
                            <tr><th>Role</th><th>Email</th><th>Password</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><span class="badge badge-info">Admin</span></td><td><code>admin@nexaplant.local</code></td><td><code>Admin@123</code></td></tr>
                            <tr><td><span class="badge badge-warning">Supervisor</span></td><td><code>supervisor@nexaplant.local</code></td><td><code>Super@123</code></td></tr>
                            <tr><td><span class="badge badge-success">Operator</span></td><td><code>operator@nexaplant.local</code></td><td><code>Oper@123</code></td></tr>
                        </tbody>
                    </table>
                </div>

                <div style="margin-top: 20px; display: flex; gap: 12px;">
                    <a href="<?= htmlspecialchars(BASE_URL . '/auth/login.php', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary" style="flex:1; text-align:center;">Proceed to Login</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
