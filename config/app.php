<?php
/**
 * V2C LogIn – Application Configuration
 * file: config/app.php
 *
 * Central constants for the entire application.
 * Loaded by every page via includes/auth.php.
 */

// ── Load .env early so APP_URL / BASE_URL / timezone are available ────────────
$rootEnvFile = dirname(__DIR__) . '/.env';
if (file_exists($rootEnvFile)) {
    $envLines = file($rootEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $envLine) {
        $envLine = trim($envLine);
        if ($envLine === '' || $envLine[0] === '#') continue;
        if (strpos($envLine, '=') !== false) {
            [$ek, $ev] = explode('=', $envLine, 2);
            $ek = trim($ek);
            $ev = trim($ev, " \t\n\r\0\x0B\"'");
            if (!getenv($ek)) {
                putenv("{$ek}={$ev}");
                $_ENV[$ek] = $ev;
                $_SERVER[$ek] = $ev;
            }
        }
    }
}

// ── Environment Helper ───────────────────────────────────────────────────────
if (!function_exists('isLocalDevEnvironment')) {
    function isLocalDevEnvironment(): bool
    {
        $env = strtolower((string) (getenv('APP_ENV') ?: ''));
        if ($env === 'production') {
            return false;
        }
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && in_array($remote, ['127.0.0.1', '::1'], true);
    }
}

if (strtolower((string) (getenv('APP_ENV') ?: '')) === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// ── Paths ────────────────────────────────────────────────────────────────────
define('ROOT_PATH',    dirname(__DIR__));                // /path/to/vibetrack
define('UPLOADS_PATH', ROOT_PATH . '/uploads/imports');
define('EXPORTS_PATH', ROOT_PATH . '/exports');
define('QR_PATH',      ROOT_PATH . '/assets/qr');
define('VENDOR_PATH',  ROOT_PATH . '/vendor');

// ── URLs (auto-detect; supports domain root, subdomains, subfolders & proxies) ─
if (!defined('BASE_URL')) {
    $envUrl = getenv('APP_URL') ?: getenv('BASE_URL');
    if ($envUrl) {
        define('BASE_URL', rtrim($envUrl, '/'));
    } else {
        $isHttps = (
            (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
            strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ||
            strtolower($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on' ||
            strtolower($_SERVER['REQUEST_SCHEME'] ?? '') === 'https' ||
            (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443 ||
            stripos($_SERVER['HTTP_CF_VISITOR'] ?? '', '"https"') !== false
        );
        $scheme = $isHttps ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']) : '';
        $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: ROOT_PATH);

        if ($docRoot && strpos($appRoot, $docRoot) === 0) {
            $base = substr($appRoot, strlen($docRoot));
        } else {
            $script = dirname($_SERVER['SCRIPT_NAME'] ?? '');
            $parts  = explode('/', trim($script, '/'));
            $knownDirs = ['admin', 'member', 'api', 'includes', 'config'];
            while (!empty($parts) && in_array(end($parts), $knownDirs, true)) {
                array_pop($parts);
            }
            $base = !empty($parts) ? '/' . implode('/', $parts) : '';
        }
        define('BASE_URL', $scheme . '://' . $host . rtrim($base, '/'));
    }
}

// ── Timezone ─────────────────────────────────────────────────────────────────
define('APP_TIMEZONE', getenv('APP_TIMEZONE') ?: 'Asia/Kolkata');
date_default_timezone_set(APP_TIMEZONE);      // for display functions only
// DB always stores UTC; conversion happens in helper functions.

// ── Application Meta ─────────────────────────────────────────────────────────
define('APP_NAME',    getenv('APP_NAME') ?: 'V2C Punch');
define('APP_VERSION', '1.0.2');

// ── Session ───────────────────────────────────────────────────────────────────
define('SESSION_NAME',          'vibetrack_sess');
define('REMEMBER_ME_COOKIE',    'vt_remember');
define('REMEMBER_ME_DAYS',      30);
define('CSRF_TOKEN_NAME',       'vt_csrf_token');

// ── Security ──────────────────────────────────────────────────────────────────
define('BCRYPT_COST',           12);         // password_hash cost
define('QR_TOKEN_LENGTH',       64);         // bytes of randomness for QR token
define('QR_DEFAULT_EXPIRY_MIN', 60);         // default QR TTL in minutes
define('DUPLICATE_SCAN_SECS',   60);         // seconds to block duplicate scans

// ── File Uploads ──────────────────────────────────────────────────────────────
define('MAX_UPLOAD_MB',         10);
define('ALLOWED_EXCEL_TYPES',   ['xlsx', 'xls', 'csv']);

// ── Attendance ────────────────────────────────────────────────────────────────
define('SHORT_SESSION_THRESHOLD', 120);      // mins — triggers short_session comment
define('LONG_SESSION_THRESHOLD',  480);      // mins — triggers long_session comment

// ── Member ID ─────────────────────────────────────────────────────────────────
define('MEMBER_ID_PREFIX', 'V2C');           // e.g. V2C001
define('MEMBER_ID_PADDING', 3);             // zero-padded digits

// ── Autoloader ────────────────────────────────────────────────────────────────
if (file_exists(VENDOR_PATH . '/autoload.php')) {
    require_once VENDOR_PATH . '/autoload.php';
}
