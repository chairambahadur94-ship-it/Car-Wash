<?php
/**
 * SmartFactory MES - User Login (3D SCADA Split-Panel Edition)
 */

require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    // Brute-force protection: lock for 60s after 5 consecutive failed attempts
    $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);
    if ($lockUntil > time()) {
        $wait = $lockUntil - time();
        $error = "Too many failed login attempts. Please wait {$wait} second(s) and try again.";
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($password === '') {
        $error = 'Please enter your password.';
    } else {
        $pdo  = get_db();
        $stmt = $pdo->prepare('SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
            login_user($user);
            set_flash('success', 'Welcome back, ' . $user['name'] . '!');
            redirect('dashboard/index.php');
        } else {
            $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
            $_SESSION['login_attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['login_lock_until'] = time() + 60;
                $_SESSION['login_attempts']   = 0;
                $error = 'Too many failed login attempts. Please wait 60 seconds and try again.';
            } else {
                $error = 'Invalid email address or password.';
            }
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%233295FF'/%3E%3Cpath d='M6 24h20M8 24V12l5 4v-4l5 4V8h5v16' stroke='white' stroke-width='2.2' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <script>(function(){try{var t=localStorage.getItem('sf_theme');document.documentElement.dataset.theme=(t==='dark'||t==='light')?t:'light';}catch(e){document.documentElement.dataset.theme='light';}})();</script>
    <link rel="stylesheet" href="<?= e(url('assets/css/styles.css')) ?>">
</head>
<body class="auth-body">
    <div class="auth-split">
        <!-- Left 3D Industrial Showcase Panel -->
        <section class="auth-hero" aria-label="SmartFactory MES Platform Overview">
            <div>
                <div class="auth-hero-badge">
                    <span class="pulse-dot"></span>
                    <span>NexaPlant SCADA v2.0</span>
                </div>
                <h2>Intelligent Floor Control &amp; Telemetry</h2>
                <p>Coordinate CNC &amp; EV assembly lines, track shift throughput in real time, and resolve equipment alerts with transactional precision.</p>
            </div>

            <!-- 3D Isometric Factory & Telemetry Illustration (Offline SVG) -->
            <div class="auth-iso-stage" aria-hidden="true">
                <svg viewBox="0 0 420 175" style="width:100%;height:auto;display:block;" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="isoTeal" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#14B8A6" stop-opacity="0.92"/>
                            <stop offset="100%" stop-color="#0F766E" stop-opacity="0.88"/>
                        </linearGradient>
                        <linearGradient id="isoCopper" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#F97316" stop-opacity="0.92"/>
                            <stop offset="100%" stop-color="#C2410C" stop-opacity="0.88"/>
                        </linearGradient>
                        <linearGradient id="isoIndigo" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#6366F1" stop-opacity="0.92"/>
                            <stop offset="100%" stop-color="#3730A3" stop-opacity="0.88"/>
                        </linearGradient>
                    </defs>
                    <!-- Isometric Base Grid -->
                    <polygon points="210,162 40,104 210,46 380,104" fill="rgba(20,184,166,0.08)" stroke="rgba(148,184,224,0.28)" stroke-width="1"/>
                    <!-- Left 3D Machine Cube -->
                    <polygon points="120,82 162,67 204,82 162,97" fill="#5EEAD4"/>
                    <polygon points="120,82 162,97 162,135 120,120" fill="url(#isoTeal)"/>
                    <polygon points="204,82 162,97 162,135 204,120" fill="#115E59"/>
                    <!-- Center Tall 3D Production Tower -->
                    <polygon points="175,54 220,38 265,54 220,70" fill="#FDBA74"/>
                    <polygon points="175,54 220,70 220,126 175,110" fill="url(#isoCopper)"/>
                    <polygon points="265,54 220,70 220,126 265,110" fill="#9A3412"/>
                    <!-- Right 3D Analytics Module -->
                    <polygon points="236,88 278,73 320,88 278,103" fill="#A5B4FC"/>
                    <polygon points="236,88 278,103 278,138 236,123" fill="url(#isoIndigo)"/>
                    <polygon points="320,88 278,103 278,138 320,123" fill="#312E81"/>
                    <!-- Live Signal Arcs -->
                    <path d="M162 67 Q190 22 220 38" stroke="#14B8A6" stroke-width="2" stroke-dasharray="4 3"/>
                    <path d="M220 38 Q255 24 278 73" stroke="#F97316" stroke-width="2" stroke-dasharray="4 3"/>
                    <circle cx="162" cy="67" r="4" fill="#5EEAD4"/>
                    <circle cx="220" cy="38" r="4.5" fill="#FDBA74"/>
                    <circle cx="278" cy="73" r="4" fill="#A5B4FC"/>
                </svg>
            </div>

            <div class="auth-features">
                <div class="auth-feat">
                    <strong>OEE &amp; Yield</strong>
                    <span>Live SQL metrics</span>
                </div>
                <div class="auth-feat">
                    <strong>ACID Safe</strong>
                    <span>Locked batches</span>
                </div>
                <div class="auth-feat">
                    <strong>3 Role Tiers</strong>
                    <span>Server RBAC</span>
                </div>
            </div>
        </section>

        <!-- Right Login Form Panel -->
        <section class="auth-panel" aria-label="Sign In Form">
            <div class="auth-panel-top">
                <div class="auth-brand">
                    <div class="brand-logo">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M2 20h20"></path>
                            <path d="M5 20V8l5 4V8l5 4V4h4v16"></path>
                        </svg>
                    </div>
                    <div>
                        <h1>NexaPlant MES</h1>
                        <p>Plant Operations Console</p>
                    </div>
                </div>

                <button type="button" class="theme-toggle" id="themeToggle" aria-label="Toggle dark and light mode" title="Switch Dark / Light Mode">
                    <span class="icon-moon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                    </span>
                    <span class="icon-sun" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                    </span>
                </button>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error">
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('auth/login.php')) ?>" class="auth-form" data-prevent-double-submit novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        value="<?= e($email) ?>"
                        placeholder="admin@nexaplant.local"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required
                        >
                        <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password" title="Toggle password visibility">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block" style="margin-top: 8px; padding: 11px 16px;">
                    Sign In to Plant Console
                </button>
            </form>

            <div class="auth-footer">
                <span>First time running locally?</span>
                <a href="<?= e(url('setup.php')) ?>">Database Setup</a>
            </div>
        </section>
    </div>

    <script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
