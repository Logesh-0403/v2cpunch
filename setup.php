<?php
/**
 * VibeTrack – System Diagnostic & Database Setup Utility
 * file: setup.php
 */
require_once __DIR__ . '/config/app.php';

if (!isLocalDevEnvironment()) {
    http_response_code(403);
    exit('Setup utility is disabled on production servers.');
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'vibetrack');
define('DB_USER', 'root');
define('DB_PASS', '');

$action = $_GET['action'] ?? '';
$message = '';
$messageType = 'info';

// Helper to get raw server PDO (without database selected)
function getServerPDO(): ?PDO {
    try {
        $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
        return new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        return null;
    }
}

// Helper to get DB PDO (with vibetrack database)
function getVibeDB(): ?PDO {
    try {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        return new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        return null;
    }
}

$serverPdo = getServerPDO();
$dbConnected = ($serverPdo !== null);

// Handle Actions
if ($dbConnected && $action === 'init_database') {
    try {
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
        $vibePdo = getVibeDB();

        // 1. Run main schema
        $mainSqlPath = __DIR__ . '/database/vibetrack.sql';
        if (file_exists($mainSqlPath)) {
            $sql = file_get_contents($mainSqlPath);
            $vibePdo->exec($sql);
        }

        // 2. Run GPS Geofencing migration if exists
        $migPath = __DIR__ . '/database/migrations/003_gps_geofencing.sql';
        if (file_exists($migPath)) {
            $migSql = file_get_contents($migPath);
            $vibePdo->exec($migSql);
        }

        // 3. Clean up legacy/dead tables
        $vibePdo->exec("DROP TABLE IF EXISTS `comment_rules`;");

        $message = "Database `vibetrack` initialized successfully with all tables and GPS geofencing settings!";
        $messageType = "success";
    } catch (Exception $e) {
        $message = "Initialization failed: " . $e->getMessage();
        $messageType = "danger";
    }
}

if ($dbConnected && $action === 'seed_defaults') {
    try {
        $vibePdo = getVibeDB();
        if ($vibePdo) {
            // Verify or create Admin: admin / Admin@123
            $stmt = $vibePdo->prepare("SELECT id FROM admins WHERE username = 'admin' LIMIT 1");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $pwdHash = password_hash('Admin@123', PASSWORD_BCRYPT, ['cost' => 12]);
                $vibePdo->prepare("INSERT INTO admins (username, email, password_hash, full_name, is_active) VALUES ('admin', 'admin@vibetrack.local', ?, 'System Administrator', 1)")
                        ->execute([$pwdHash]);
            }

            // Verify or create Member: V2C001 / Member@123
            $stmt = $vibePdo->prepare("SELECT id FROM members WHERE member_id = 'V2C001' LIMIT 1");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $pwdHash = password_hash('Member@123', PASSWORD_BCRYPT, ['cost' => 12]);
                $vibePdo->prepare("INSERT INTO members (member_id, full_name, email, password_hash, role_title, is_active, must_change_pwd) VALUES ('V2C001', 'Alex Johnson', 'alex@vibetrack.local', ?, 'Full Stack Developer', 1, 0)")
                        ->execute([$pwdHash]);
            }

            // Verify or create Office Settings
            $stmt = $vibePdo->query("SELECT id FROM office_settings LIMIT 1");
            if (!$stmt->fetch()) {
                $vibePdo->exec("INSERT INTO office_settings (id, office_name, latitude, longitude, allowed_radius_m, max_accuracy_m, is_active) VALUES (1, 'VibeTrack Headquarters', 13.08270000, 80.27070000, 100, 250, 1)");
            }

            $message = "Default Admin (`admin` / `Admin@123`), Member (`V2C001` / `Member@123`), and Office Geofencing verified and ready!";
            $messageType = "success";
        }
    } catch (Exception $e) {
        $message = "Error seeding defaults: " . $e->getMessage();
        $messageType = "danger";
    }
}

// Inspect Tables Status
$tableStats = [];
$databaseExists = false;
$officeConfig = null;

if ($dbConnected) {
    try {
        $stmt = $serverPdo->query("SHOW DATABASES LIKE '" . DB_NAME . "'");
        $databaseExists = (bool)$stmt->fetch();

        if ($databaseExists) {
            $vibePdo = getVibeDB();
            if ($vibePdo) {
                $tables = ['admins', 'members', 'attendance', 'office_settings', 'qr_tokens', 'comments', 'comment_display_log', 'correction_requests', 'activity_logs', 'attendance_settings', 'holidays', 'import_logs'];
                foreach ($tables as $t) {
                    try {
                        $cntStmt = $vibePdo->query("SELECT COUNT(*) FROM `$t`");
                        $tableStats[$t] = [
                            'exists' => true,
                            'count' => $cntStmt->fetchColumn()
                        ];
                    } catch (Exception $e) {
                        $tableStats[$t] = [
                            'exists' => false,
                            'count' => 0
                        ];
                    }
                }

                // Get office settings
                try {
                    $offStmt = $vibePdo->query("SELECT * FROM office_settings LIMIT 1");
                    $officeConfig = $offStmt->fetch();
                } catch (Exception $e) {}
            }
        }
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>VibeTrack – System Diagnostic & Setup</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background-color: #f8fafc;
      color: #1e293b;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }
    .header-bar {
      background: #ffffff;
      border-bottom: 1px solid #e2e8f0;
      padding: 1rem 0;
    }
    .card-box {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
      padding: 1.5rem;
    }
    .badge-pill {
      font-size: 0.8rem;
      padding: 0.4rem 0.8rem;
      border-radius: 9999px;
    }
    .code-pill {
      background: #f1f5f9;
      color: #0f172a;
      padding: 0.2rem 0.5rem;
      border-radius: 6px;
      font-family: monospace;
      font-size: 0.85rem;
    }
  </style>
</head>
<body>

<header class="header-bar mb-4">
  <div class="container d-flex justify-content-between align-items-center">
    <div class="d-flex align-items-center gap-2">
      <span style="font-size: 1.5rem;">⚡</span>
      <h4 class="m-0 fw-bold">VibeTrack <span class="text-primary" style="font-size: 1rem;">Diagnostic & Setup</span></h4>
    </div>
    <div class="d-flex gap-2">
      <a href="login.php" class="btn btn-sm btn-outline-primary">🔑 Go to Login</a>
      <a href="admin/dashboard.php" class="btn btn-sm btn-primary">🛡️ Admin Dashboard</a>
      <a href="member/scan.php" class="btn btn-sm btn-dark">📱 Member Scanner</a>
    </div>
  </div>
</header>

<main class="container pb-5">
  <?php if (!empty($message)): ?>
    <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
      <?= htmlspecialchars($message) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Server & DB Status -->
    <div class="col-12 col-lg-7">
      <div class="card-box mb-4">
        <h5 class="fw-bold mb-3 d-flex align-items-center justify-content-between">
          <span>🖥️ Server Environment</span>
          <span class="badge bg-success-subtle text-success badge-pill">PHP <?= PHP_VERSION ?></span>
        </h5>
        <div class="row g-3">
          <div class="col-sm-6">
            <div class="p-3 bg-light rounded-3">
              <div class="text-muted small">Web Server</div>
              <div class="fw-semibold"><?= $_SERVER['SERVER_SOFTWARE'] ?? 'Apache / XAMPP' ?></div>
            </div>
          </div>
          <div class="col-sm-6">
            <div class="p-3 bg-light rounded-3">
              <div class="text-muted small">MySQL Connection</div>
              <div>
                <?php if ($dbConnected): ?>
                  <span class="badge bg-success text-white">Connected (127.0.0.1:3306)</span>
                <?php else: ?>
                  <span class="badge bg-danger text-white">Disconnected / Stopped</span>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <?php if (!$dbConnected): ?>
          <!-- XAMPP MySQL Crash Solution Box -->
          <div class="alert alert-danger mt-3 mb-0">
            <h6 class="fw-bold text-danger mb-2">⚠️ Cannot connect to MySQL server!</h6>
            <p class="small mb-2">If your XAMPP Control Panel shows <strong>"Error: MySQL shutdown unexpectedly"</strong>, follow these exact 5 steps to fix it in 60 seconds without losing databases:</p>
            <ol class="small mb-2 ps-3">
              <li>In XAMPP Control Panel, ensure <strong>MySQL is stopped</strong>.</li>
              <li>Open Windows File Explorer and navigate to: <code class="code-pill">C:\xampp\mysql</code></li>
              <li>Rename the folder <strong><code class="code-pill">data</code></strong> to <strong><code class="code-pill">data_old</code></strong>.</li>
              <li>Make a copy of the folder <strong><code class="code-pill">backup</code></strong> and name that copy <strong><code class="code-pill">data</code></strong>.</li>
              <li>Copy your database folders (e.g. <code>vibetrack</code>, <code>mysql</code>) from <code>data_old</code> into the new <code>data</code> folder. <em>(Do NOT copy <code>ibdata1</code> or <code>ib_logfile*</code>)</em>.</li>
              <li>Click <strong>Start</strong> on MySQL in XAMPP. It will start instantly!</li>
            </ol>
          </div>
        <?php else: ?>
          <div class="mt-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="fw-semibold">Database: <code>vibetrack</code></span>
              <?php if ($databaseExists): ?>
                <span class="badge bg-success-subtle text-success">Exists & Accessible</span>
              <?php else: ?>
                <span class="badge bg-warning-subtle text-warning">Not Created Yet</span>
              <?php endif; ?>
            </div>

            <?php if (!$databaseExists): ?>
              <a href="setup.php?action=init_database" class="btn btn-warning btn-sm w-100 fw-bold">
                ⚡ Create Database & Import Tables Now
              </a>
            <?php else: ?>
              <div class="table-responsive mt-3">
                <table class="table table-sm align-middle">
                  <thead class="table-light">
                    <tr>
                      <th>Table Name</th>
                      <th>Status</th>
                      <th>Records</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($tableStats as $tableName => $stat): ?>
                      <tr>
                        <td><code><?= $tableName ?></code></td>
                        <td>
                          <?php if ($stat['exists']): ?>
                            <span class="text-success small fw-semibold">✔ Ready</span>
                          <?php else: ?>
                            <span class="text-danger small fw-semibold">✖ Missing</span>
                          <?php endif; ?>
                        </td>
                        <td><span class="badge bg-light text-dark"><?= $stat['count'] ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <div class="d-flex gap-2 mt-3">
                <a href="setup.php?action=init_database" class="btn btn-outline-primary btn-sm">
                  🔄 Re-run Schema / GPS Migrations
                </a>
                <a href="setup.php?action=seed_defaults" class="btn btn-primary btn-sm">
                  🌱 Verify Default Accounts & GPS
                </a>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- GPS Geofencing Status -->
      <div class="card-box">
        <h5 class="fw-bold mb-3 d-flex align-items-center justify-content-between">
          <span>📍 GPS Office Geofencing</span>
          <?php if (!empty($officeConfig['is_active'])): ?>
            <span class="badge bg-success-subtle text-success badge-pill">Active</span>
          <?php else: ?>
            <span class="badge bg-secondary-subtle text-secondary badge-pill">Inactive / Missing</span>
          <?php endif; ?>
        </h5>
        <?php if ($officeConfig): ?>
          <div class="p-3 bg-light rounded-3 small">
            <div><strong>Office Name:</strong> <?= htmlspecialchars($officeConfig['office_name']) ?></div>
            <div><strong>Coordinates:</strong> <code><?= $officeConfig['latitude'] ?>, <?= $officeConfig['longitude'] ?></code></div>
            <div><strong>Allowed Radius:</strong> <code><?= $officeConfig['allowed_radius_m'] ?> meters</code></div>
            <div><strong>Max GPS Accuracy:</strong> <code><?= $officeConfig['max_accuracy_m'] ?> meters</code></div>
          </div>
          <div class="mt-3">
            <a href="admin/location-settings.php" class="btn btn-sm btn-outline-primary">
              📍 Configure Office Location in Admin
            </a>
          </div>
        <?php else: ?>
          <p class="text-muted small">Office geofencing configuration table not yet found. Click "Re-run Schema / GPS Migrations" above.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Quick Access & Roles -->
    <div class="col-12 col-lg-5">
      <div class="card-box mb-4">
        <h5 class="fw-bold mb-3">👥 Default Access Credentials</h5>
        <div class="p-3 border rounded-3 mb-3 bg-light">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="badge bg-primary text-white">Administrator</span>
            <a href="switch-role.php?to=admin" class="btn btn-xs btn-outline-primary py-0 px-2" style="font-size: 0.75rem;">1-Click Login</a>
          </div>
          <div class="small">Username: <code class="code-pill">admin</code></div>
          <div class="small">Password: <code class="code-pill">Admin@123</code></div>
          <div class="small text-muted mt-1">Can launch QR display, set office GPS, approve exceptions, view reports.</div>
        </div>

        <div class="p-3 border rounded-3 mb-3 bg-light">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="badge bg-dark text-white">Demo Member</span>
            <a href="switch-role.php?to=member" class="btn btn-xs btn-outline-dark py-0 px-2" style="font-size: 0.75rem;">1-Click Login</a>
          </div>
          <div class="small">Member ID: <code class="code-pill">V2C001</code></div>
          <div class="small">Password: <code class="code-pill">Member@123</code></div>
          <div class="small text-muted mt-1">Can open camera scanner, verify GPS, submit location exceptions.</div>
        </div>
      </div>

      <div class="card-box">
        <h5 class="fw-bold mb-3">🚀 Quick Actions</h5>
        <div class="d-grid gap-2">
          <a href="switch-role.php?to=admin&redirect=admin/dashboard.php" class="btn btn-outline-primary text-start d-flex justify-content-between align-items-center">
            <span>🛡️ Open Admin Dashboard</span>
            <span>&rarr;</span>
          </a>
          <a href="switch-role.php?to=admin&redirect=admin/qr-management.php" class="btn btn-outline-primary text-start d-flex justify-content-between align-items-center">
            <span>📷 Launch Admin Rotating QR</span>
            <span>&rarr;</span>
          </a>
          <a href="switch-role.php?to=member&redirect=member/scan.php" class="btn btn-outline-dark text-start d-flex justify-content-between align-items-center">
            <span>📱 Test Member QR Scanner</span>
            <span>&rarr;</span>
          </a>
          <a href="switch-role.php?to=admin&redirect=admin/location-settings.php" class="btn btn-outline-secondary text-start d-flex justify-content-between align-items-center">
            <span>📍 Admin GPS Geofencing Settings</span>
            <span>&rarr;</span>
          </a>
          <a href="logout.php" class="btn btn-outline-danger text-start d-flex justify-content-between align-items-center">
            <span>🚪 Clear Session & Log Out</span>
            <span>&rarr;</span>
          </a>
        </div>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
