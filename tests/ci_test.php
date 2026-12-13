<?php
/**
 * NexaPlant MES — Automated CI Integration & Security Test Suite
 * Runs on GitHub Actions (Ubuntu + PHP 8.2 + MariaDB) and locally on XAMPP.
 */

$base = $argv[1] ?? 'http://127.0.0.1:8080';
$cf   = sys_get_temp_dir() . '/np_ci_cookies_' . getmypid() . '.txt';
@unlink($cf);

$pass = 0;
$fail = 0;

function assert_ci(bool $cond, string $label): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}\n";
    }
}

function req(string $method, string $path, array $post = [], bool $follow = true): array
{
    global $base, $cf;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_COOKIEJAR      => $cf,
        CURLOPT_COOKIEFILE     => $cf,
        CURLOPT_TIMEOUT        => 15,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsz  = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $url  = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $ct   = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    return [
        'status'  => $code,
        'headers' => substr($raw ?: '', 0, $hsz),
        'body'    => substr($raw ?: '', $hsz),
        'url'     => $url,
        'ct'      => $ct,
    ];
}

function csrf(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function nonce(string $html): string
{
    return preg_match('/name="submission_nonce"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function no_php_err(string $html): bool
{
    return !preg_match('/(Fatal error|Parse error|Warning:|Notice:|Uncaught PDOException)/i', $html);
}

$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=nexaplant_mes;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// 1. Database Schema & Foreign Key Integrity
$tables  = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$fks     = (int)$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = 'nexaplant_mes' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchColumn();
$orphans = (int)$pdo->query('SELECT COUNT(*) FROM work_orders wo LEFT JOIN machines m ON m.id = wo.machine_id WHERE m.id IS NULL')->fetchColumn()
         + (int)$pdo->query('SELECT COUNT(*) FROM production_logs pl LEFT JOIN work_orders wo ON wo.id = pl.work_order_id WHERE wo.id IS NULL')->fetchColumn()
         + (int)$pdo->query('SELECT COUNT(*) FROM downtime_logs dl LEFT JOIN machines m ON m.id = dl.machine_id WHERE m.id IS NULL')->fetchColumn();
assert_ci(count($tables) === 5 && $fks === 6 && $orphans === 0, 'Database schema integrity (5 tables, 6 foreign keys, 0 orphans)');

// 2. Protected Routes Block Unauthenticated Visitors
foreach (['/dashboard/index.php', '/machines/index.php', '/work_orders/index.php', '/production/index.php', '/downtime/index.php', '/reports/index.php', '/users/index.php'] as $pg) {
    $r = req('GET', $pg, [], false);
    assert_ci($r['status'] === 302 && str_contains($r['headers'], '/auth/login.php'), "Unauthenticated GET {$pg} redirects to login");
}

// 3. Login Page, Security Headers, Assets & setup.php Lock
$lp = req('GET', '/auth/login.php');
assert_ci($lp['status'] === 200 && str_contains($lp['body'], 'NexaPlant MES') && no_php_err($lp['body']), 'NexaPlant MES login page renders cleanly');
assert_ci(
    stripos($lp['headers'], 'Content-Security-Policy:') !== false &&
    stripos($lp['headers'], 'X-Frame-Options: SAMEORIGIN') !== false &&
    stripos($lp['headers'], 'X-Content-Type-Options: nosniff') !== false,
    'Security headers (CSP, X-Frame-Options, nosniff) present'
);
assert_ci(req('GET', '/assets/css/styles.css', [], false)['status'] === 200 && req('GET', '/assets/js/app.js', [], false)['status'] === 200, 'Static CSS & JS assets return HTTP 200');
assert_ci(req('GET', '/setup.php', [], false)['status'] === 403, 'setup.php public browser lock returns HTTP 403');

// 4. Authentication & Dashboard
$bad = req('POST', '/auth/login.php', ['csrf_token' => csrf($lp['body']), 'email' => 'admin@nexaplant.local', 'password' => 'WrongPass123']);
assert_ci(str_contains($bad['body'], 'Invalid email address or password'), 'Invalid password rejected');

$in = req('POST', '/auth/login.php', ['csrf_token' => csrf($bad['body']), 'email' => 'admin@nexaplant.local', 'password' => 'Admin@123']);
assert_ci(str_contains($in['url'], '/dashboard/index.php') && str_contains($in['body'], 'kpi-grid-3x2') && str_contains($in['body'], 'grid-scada-rev') && no_php_err($in['body']), 'Admin login & 3x2 Bento SCADA dashboard render');

// 5. CSRF Guards
assert_ci(req('POST', '/machines/create.php', ['machine_name' => 'NoCSRF'], false)['status'] === 403, 'Missing CSRF token rejected with HTTP 403');
assert_ci(req('POST', '/machines/create.php', ['csrf_token' => 'invalid_token', 'machine_name' => 'BadCSRF'], false)['status'] === 403, 'Invalid CSRF token rejected with HTTP 403');

// 6. Machine CRUD + Work Order CRUD + Transactional Production + Downtime Lifecycle
$mc = req('GET', '/machines/create.php');
req('POST', '/machines/create.php', [
    'csrf_token'   => csrf($mc['body']),
    'machine_name' => 'CI Test Mill',
    'machine_code' => 'NX-CI-01',
    'machine_type' => 'CNC Mill',
    'status'       => 'Active',
    'location'     => 'CI Hall 1',
]);
$mId = (int)$pdo->query("SELECT id FROM machines WHERE machine_code = 'NX-CI-01'")->fetchColumn();
assert_ci($mId > 0, 'Machine creation works');

$wc = req('GET', '/work_orders/create.php');
req('POST', '/work_orders/create.php', [
    'csrf_token'        => csrf($wc['body']),
    'order_number'      => 'WO-NX-CI01',
    'product_name'      => 'CI Rotor',
    'quantity'          => 20,
    'machine_id'        => $mId,
    'assigned_operator' => 3,
    'priority'          => 'High',
    'status'            => 'Pending',
    'start_date'        => date('Y-m-d'),
    'due_date'          => date('Y-m-d', strtotime('+3 days')),
]);
$woId = (int)$pdo->query("SELECT id FROM work_orders WHERE order_number = 'WO-NX-CI01'")->fetchColumn();
assert_ci($woId > 0, 'Work order creation works');

$pc = req('GET', "/production/create.php?work_order_id={$woId}");
req('POST', '/production/create.php', [
    'csrf_token'        => csrf($pc['body']),
    'submission_nonce'  => nonce($pc['body']),
    'work_order_id'     => $woId,
    'produced_quantity' => 20,
    'rejected_quantity' => 1,
    'notes'             => 'CI transactional test',
]);
$woState = $pdo->query("SELECT completed_quantity, status FROM work_orders WHERE id = {$woId}")->fetch();
assert_ci((int)$woState['completed_quantity'] === 20 && $woState['status'] === 'Completed', 'Transactional production entry auto-completes work order');

$dc = req('GET', '/downtime/create.php');
req('POST', '/downtime/create.php', [
    'csrf_token'      => csrf($dc['body']),
    'machine_id'      => $mId,
    'reason'          => 'CI Fault',
    'description'     => 'Automated CI downtime check',
    'start_time'      => date('Y-m-d\TH:i', strtotime('-15 minutes')),
    'end_time'        => '',
    'set_maintenance' => '1',
]);
$dtId   = (int)$pdo->query("SELECT id FROM downtime_logs WHERE machine_id = {$mId} ORDER BY id DESC LIMIT 1")->fetchColumn();
$mMaint = $pdo->query("SELECT status FROM machines WHERE id = {$mId}")->fetchColumn();
$di     = req('GET', '/downtime/index.php');
req('POST', '/downtime/resolve.php', ['csrf_token' => csrf($di['body']), 'id' => $dtId]);
$mAct   = $pdo->query("SELECT status FROM machines WHERE id = {$mId}")->fetchColumn();
assert_ci($mMaint === 'Maintenance' && $mAct === 'Active', 'Downtime Maintenance -> Active lifecycle works');

// Clean up CI rows
$pdo->exec("DELETE FROM work_orders WHERE id = {$woId}");
$pdo->exec("DELETE FROM downtime_logs WHERE id = {$dtId}");
$pdo->exec("DELETE FROM machines WHERE id = {$mId}");

// 7. All 7 SQL Reports & CSV Export
foreach (['daily', 'weekly', 'monthly', 'rejected', 'machines', 'downtime', 'work_orders'] as $rt) {
    $rp = req('GET', "/reports/index.php?type={$rt}");
    assert_ci($rp['status'] === 200 && no_php_err($rp['body']), "Report '{$rt}' renders cleanly");
}
$csv = req('GET', '/reports/export.php?type=machines');
assert_ci($csv['status'] === 200 && str_contains($csv['ct'], 'text/csv'), 'CSV export returns text/csv');

// 8. Operator & Supervisor RBAC + Logout
req('GET', '/auth/logout.php', [], false);
$lp = req('GET', '/auth/login.php');
req('POST', '/auth/login.php', ['csrf_token' => csrf($lp['body']), 'email' => 'operator@nexaplant.local', 'password' => 'Oper@123']);
assert_ci(
    req('GET', '/users/index.php', [], false)['status'] === 302 &&
    req('GET', '/reports/index.php', [], false)['status'] === 302 &&
    req('GET', '/production/create.php', [], false)['status'] === 200,
    'Operator RBAC permissions enforced'
);

req('GET', '/auth/logout.php', [], false);
$lp = req('GET', '/auth/login.php');
req('POST', '/auth/login.php', ['csrf_token' => csrf($lp['body']), 'email' => 'supervisor@nexaplant.local', 'password' => 'Super@123']);
assert_ci(
    req('GET', '/users/index.php', [], false)['status'] === 302 &&
    req('GET', '/reports/index.php', [], false)['status'] === 200,
    'Supervisor RBAC permissions enforced'
);

$lo = req('GET', '/auth/logout.php', [], false);
assert_ci($lo['status'] === 302 && req('GET', '/dashboard/index.php', [], false)['status'] === 302, 'Logout destroys session and protects dashboard');

@unlink($cf);
echo "\n=== NEXAPLANT CI SUMMARY: {$pass} passed, {$fail} failed ===\n";
exit($fail === 0 ? 0 : 1);
