<?php
/**
 * SmartFactory MES - Authentication & Role-Based Access Control
 */

require_once __DIR__ . '/functions.php';

/**
 * Start a secure PHP session if not already started.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

/**
 * Send defense-in-depth HTTP security headers.
 */
function send_security_headers(bool $noCache = false): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if ($noCache) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

start_secure_session();
send_security_headers();

/**
 * Check if a user is currently authenticated.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user']['id']);
}

/**
 * Return the authenticated user's session array, or null.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Store authenticated user data in session and regenerate session ID.
 */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'    => (int)$user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'],
    ];
    $_SESSION['last_activity'] = time();
    // Refresh CSRF token on login
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Protect a page so only authenticated users can access it (with 30-min idle timeout).
 */
function require_login(): void
{
    send_security_headers(true);
    if (!is_logged_in()) {
        set_flash('warning', 'Please sign in to access SmartFactory MES.');
        redirect('auth/login.php');
    }

    $idleLimit = 1800; // 30 minutes
    if (!empty($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $idleLimit) {
        $_SESSION = [];
        session_destroy();
        start_secure_session();
        set_flash('warning', 'Your session expired due to inactivity. Please sign in again.');
        redirect('auth/login.php');
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Check if the current user has one of the specified roles.
 *
 * @param string|array $roles
 */
function has_role($roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $allowed = is_array($roles) ? $roles : [$roles];
    return in_array($user['role'], $allowed, true);
}

/**
 * Enforce role-based authorization on the server side.
 *
 * @param string|array $roles
 */
function require_role($roles): void
{
    require_login();
    if (!has_role($roles)) {
        set_flash('error', 'Access denied: you do not have permission to perform this action.');
        redirect('dashboard/index.php');
    }
}

/**
 * Role capability helpers for clean templates and controllers.
 */
function can_manage_machines(): bool
{
    return has_role(['Admin', 'Supervisor']);
}

function can_manage_work_orders(): bool
{
    return has_role(['Admin', 'Supervisor']);
}

function can_view_reports(): bool
{
    return has_role(['Admin', 'Supervisor']);
}

function can_manage_users(): bool
{
    return has_role(['Admin']);
}
