<?php
/**
 * SmartFactory MES - Database Configuration & Connection (PDO)
 */

// Database connection settings (default XAMPP MariaDB credentials)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'nexaplant_mes');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Application metadata
define('APP_NAME', 'NexaPlant MES');
define('APP_VERSION', '2.0.0');

// Dynamically calculate BASE_URL so the app works in both
// http://localhost/smartfactory/ (XAMPP) and standalone document roots.
if (!defined('BASE_URL')) {
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
    if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $baseUrl = rtrim(substr($appRoot, strlen($docRoot)), '/');
    } else {
        $baseUrl = '';
    }
    define('BASE_URL', $baseUrl);
}

/**
 * Returns a shared PDO database connection instance.
 *
 * @return PDO
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('SmartFactory MES DB Connection Error: ' . $e->getMessage());
            http_response_code(500);
            die(
                '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Database Connection Error</title>' .
                '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#0b1220;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}' .
                '.box{background:#111c33;border:1px solid #243554;border-radius:12px;padding:32px;max-width:520px;width:100%;}' .
                'h1{margin:0 0 12px;font-size:20px;color:#f87171;}p{margin:0 0 12px;line-height:1.6;color:#94a3b8;}code{background:#0b1220;padding:2px 6px;border-radius:4px;color:#38bdf8;}</style></head>' .
                '<body><div class="box"><h1>Database Connection Failed</h1>' .
                '<p>Could not connect to the <code>smartfactory_mes</code> MariaDB database.</p>' .
                '<p>Please ensure MariaDB/MySQL is running in XAMPP and run <code>setup.php</code> to initialize the database.</p></div></body></html>'
            );
        }
    }

    return $pdo;
}
