<?php
/**
 * V2C LogIn – Database Configuration
 * Production & Local Environment Support
 */

// 1. Load .env file if present in application root
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') !== false) {
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");
            if (!getenv($k)) {
                putenv("{$k}={$v}");
                $_ENV[$k] = $v;
                $_SERVER[$k] = $v;
            }
        }
    }
}

// 2. Load local configuration ONLY if running on a local development machine (localhost / 127.0.0.1)
// Never load local overrides on production servers like sacasai.in
$httpHost = $_SERVER['HTTP_HOST'] ?? '';
$isLocalDev = (
    in_array($httpHost, ['localhost', '127.0.0.1', '::1'], true) ||
    (php_sapi_name() === 'cli' && stripos(PHP_OS, 'WIN') !== false)
);

$localConfig = __DIR__ . '/database.local.php';
if ($isLocalDev && file_exists($localConfig)) {
    require_once $localConfig;
}

// 3. Database configuration constants with environment priority
if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
}

if (!defined('DB_PORT')) {
    define('DB_PORT', getenv('DB_PORT') ?: '3306');
}

if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'vibetrack');
}

// Default user is 'admin' (used on sacasai.in / production servers)
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'admin');
}

// Default password is 'rKpG' (used on sacasai.in / production servers)
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'rKpG');
}

if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

/**
 * Singleton PDO Connection
 */
function getDB(): PDO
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

        $pdoOptions = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'"
        ];

        $lastError = '';

        // Attempt 1: Connect with defined primary credentials (e.g. admin / rKpG on server, root locally)
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $pdoOptions);
            return $pdo;
        } catch (PDOException $e) {
            $lastError = $e->getMessage();
        }

        // Attempt 2: If primary was admin / rKpG and failed, or root / '' failed, try alternate credentials
        $fallbackAttempts = [
            ['user' => 'admin', 'pass' => 'rKpG'],
            ['user' => 'root',  'pass' => ''],
            ['user' => 'root',  'pass' => 'rKpG'],
        ];

        foreach ($fallbackAttempts as $fb) {
            if ($fb['user'] === DB_USER && $fb['pass'] === DB_PASS) {
                continue; // Already tried
            }
            try {
                $pdo = new PDO($dsn, $fb['user'], $fb['pass'], $pdoOptions);
                return $pdo;
            } catch (PDOException $e) {
                // Keep trying
            }
        }

        // Attempt 3: If dbname failed, check if cPanel prefixed database exists (e.g. sacasai_vibetrack)
        if (stripos($lastError, 'Unknown database') !== false && !empty($_SERVER['HTTP_HOST'])) {
            $domainPrefix = explode('.', $_SERVER['HTTP_HOST'])[0] ?? '';
            if ($domainPrefix) {
                $prefixedDb = $domainPrefix . '_' . DB_NAME;
                $prefixedDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, $prefixedDb, DB_CHARSET);
                try {
                    $pdo = new PDO($prefixedDsn, DB_USER, DB_PASS, $pdoOptions);
                    return $pdo;
                } catch (PDOException $e) {}
            }
        }

        // Connection failed: Log and display diagnostic error
        error_log('V2C Database Connection Error: ' . $lastError);

        http_response_code(500);
        if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Database connection failed: ' . $lastError
            ]);
        } else {
            $safeDbHost = htmlspecialchars(DB_HOST);
            $safeDbName = htmlspecialchars(DB_NAME);
            $safeDbUser = htmlspecialchars(DB_USER);
            $safeError  = htmlspecialchars($lastError);

            echo '<!DOCTYPE html><html><head><title>Database Connection Error</title>';
            echo '<style>
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0D1B36; color: #fff; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 1.5rem; }
                .box { background: rgba(255, 255, 255, 0.06); padding: 2.5rem; border-radius: 20px; border: 1px solid rgba(255, 255, 255, 0.15); max-width: 580px; text-align: center; box-shadow: 0 10px 40px rgba(0,0,0,0.3); }
                h2 { color: #84CC16; margin-top: 0; font-size: 1.6rem; }
                p { color: #CBD5E1; font-size: 0.95rem; line-height: 1.6; }
                .diag-table { background: rgba(0,0,0,0.25); border-radius: 10px; padding: 1rem; margin: 1.25rem 0; text-align: left; font-size: 0.85rem; border: 1px solid rgba(255,255,255,0.08); font-family: monospace; }
                .diag-row { display: flex; justify-content: space-between; padding: 0.25rem 0; border-bottom: 1px solid rgba(255,255,255,0.05); }
                .diag-row:last-child { border-bottom: none; }
                .diag-label { color: #94A3B8; }
                .diag-val { color: #F1F5F9; font-weight: bold; }
                .err-msg { background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #FCA5A5; padding: 0.75rem; border-radius: 8px; font-size: 0.82rem; margin-top: 1rem; text-align: left; word-break: break-all; }
                .tip { font-size: 0.82rem; color: #84CC16; margin-top: 1rem; }
            </style></head><body>';
            echo '<div class="box">
                <h2>Database Connection Error</h2>
                <p>Unable to connect to the MySQL database server with the current configuration.</p>
                <div class="diag-table">
                    <div class="diag-row"><span class="diag-label">Host:</span><span class="diag-val">' . $safeDbHost . '</span></div>
                    <div class="diag-row"><span class="diag-label">Database:</span><span class="diag-val">' . $safeDbName . '</span></div>
                    <div class="diag-row"><span class="diag-label">User:</span><span class="diag-val">' . $safeDbUser . '</span></div>
                </div>
                <div class="err-msg"><strong>MySQL Error:</strong> ' . $safeError . '</div>
                <div class="tip">Tip: If your cPanel username or database name is prefixed (e.g. <code>sacasai_vibetrack</code>), create or update <code>.env</code> in the project root with the correct credentials.</div>
            </div></body></html>';
        }
        exit;
    }

    return $pdo;
}
