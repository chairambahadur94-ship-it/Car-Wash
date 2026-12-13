<?php
/**
 * SmartFactory MES - Shared Helper Functions
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Safely escape output for HTML (XSS prevention).
 */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return BASE_URL . '/' . $clean;
}

/**
 * Redirect to an internal path and stop execution.
 */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Store a one-time flash notification in the session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear the current flash notification.
 */
function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Generate or return the current session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Return an HTML hidden input containing the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify a submitted CSRF token against the session token.
 */
function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validate CSRF on POST requests or abort with HTTP 403 Forbidden.
 */
function require_csrf(): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!verify_csrf(is_string($token) ? $token : null)) {
        http_response_code(403);
        $backUrl = e(url(empty($_SESSION['user']['id']) ? 'auth/login.php' : 'dashboard/index.php'));
        die(
            '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">' .
            '<title>403 Forbidden — ' . e(APP_NAME) . '</title>' .
            '<link rel="stylesheet" href="' . e(url('assets/css/styles.css')) . '"></head>' .
            '<body class="auth-body"><div class="auth-container"><div class="auth-card">' .
            '<div class="alert alert-error"><strong>403 Forbidden</strong></div>' .
            '<p style="color:var(--text-secondary);margin:0 0 20px;">Invalid or expired security (CSRF) token. Your request was blocked to protect your session.</p>' .
            '<a href="' . $backUrl . '" class="btn btn-primary btn-block">Return Safely</a>' .
            '</div></div></body></html>'
        );
    }
}

/**
 * Validate and return a positive integer ID, or null if invalid.
 */
function validate_positive_int($value): ?int
{
    $filtered = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $filtered === false ? null : (int)$filtered;
}

/**
 * Format a DATE string cleanly.
 */
function format_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('M d, Y', $ts) : e($date);
}

/**
 * Format a DATETIME string cleanly.
 */
function format_datetime(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts ? date('M d, Y H:i', $ts) : e($datetime);
}

/**
 * Format a duration in minutes into human-readable hours and minutes.
 */
function format_duration_minutes(?int $minutes): string
{
    if ($minutes === null || $minutes < 0) {
        return '—';
    }
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    $hours = intdiv($minutes, 60);
    $rem   = $minutes % 60;
    return $rem > 0 ? "{$hours}h {$rem}m" : "{$hours}h";
}

/**
 * Map entity statuses to CSS badge classes.
 */
function status_badge_class(string $status): string
{
    return match ($status) {
        'Active', 'Completed', 'Resolved' => 'badge-success',
        'In Progress'                     => 'badge-info',
        'Pending', 'Idle', 'On Hold'      => 'badge-warning',
        'Maintenance', 'Offline'          => 'badge-danger',
        default                           => 'badge-neutral',
    };
}

/**
 * Map work order priorities to CSS badge classes.
 */
function priority_badge_class(string $priority): string
{
    return match ($priority) {
        'Critical' => 'badge-danger',
        'High'     => 'badge-warning',
        'Medium'   => 'badge-info',
        'Low'      => 'badge-neutral',
        default    => 'badge-neutral',
    };
}

/**
 * Check if a navigation section matches the current script path.
 */
function is_active_nav(string $section): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return str_contains($script, '/' . trim($section, '/') . '/') ? 'active' : '';
}

/**
 * Generate a unique work order number like WO-20261201-0001.
 */
function generate_work_order_number(PDO $pdo): string
{
    $prefix = 'WO-' . date('Ymd') . '-';
    $stmt = $pdo->prepare(
        "SELECT order_number FROM work_orders WHERE order_number LIKE :prefix ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([':prefix' => $prefix . '%']);
    $last = $stmt->fetchColumn();

    $seq = 1;
    if ($last && preg_match('/-(\d+)$/', $last, $matches)) {
        $seq = (int)$matches[1] + 1;
    }

    do {
        $candidate = $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
        $check = $pdo->prepare('SELECT COUNT(*) FROM work_orders WHERE order_number = :num');
        $check->execute([':num' => $candidate]);
        $exists = (int)$check->fetchColumn() > 0;
        $seq++;
    } while ($exists);

    return $candidate;
}

/**
 * Return a safe form value from POST or fallback default.
 */
function old(string $key, $default = ''): string
{
    return (string)($_POST[$key] ?? $default);
}
