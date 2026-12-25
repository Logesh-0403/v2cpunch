<?php
/**
 * VibeTrack – Authentication System
 * file: includes/auth.php
 *
 * Bootstraps config, session, and provides all auth functions.
 * Every page must start with: require_once '<path>/includes/auth.php';
 */

// ── Bootstrap ─────────────────────────────────────────────────────────────────
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';

// Start session once with secure settings
if (session_status() === PHP_SESSION_NONE) {
    $isHttpsRequest = (
        (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ||
        strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' ||
        strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on' ||
        (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443 ||
        stripos((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"') !== false
    );
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,                // browser-session cookie (remember-me handled separately)
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttpsRequest,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Auto-login from remember-me cookie if no active session
if (!isLoggedIn()) {
    _tryRememberMeLogin();
}

// ── Login / Logout ────────────────────────────────────────────────────────────

/**
 * Finalize member login session and audit log.
 */
function _completeMemberLogin(PDO $db, array $member, bool $remember = false, string $logAction = 'login', ?bool $mustChangePwdOverride = null): void
{
    session_regenerate_id(true);

    $_SESSION['user_type'] = 'member';
    $_SESSION['user_id']   = $member['id'];
    $_SESSION['member_id'] = $member['member_id'];
    $_SESSION['full_name'] = $member['full_name'];
    $_SESSION['must_change_pwd'] = $mustChangePwdOverride !== null ? $mustChangePwdOverride : (bool) $member['must_change_pwd'];

    $db->prepare("UPDATE members SET last_login_at = ? WHERE id = ?")->execute([nowUTC(), $member['id']]);

    if ($remember) {
        _createRememberMeToken('member', $member['id']);
    }

    logActivity($db, 'member', $member['id'], $logAction, 'member', $member['id'], $logAction === 'login_google' ? 'Member logged in via Google' : 'Member logged in');
}

/**
 * Finalize admin login session and audit log.
 */
function _completeAdminLogin(PDO $db, array $admin, bool $remember = false, string $logAction = 'login'): void
{
    session_regenerate_id(true);

    $_SESSION['user_type'] = 'admin';
    $_SESSION['user_id']   = $admin['id'];
    $_SESSION['full_name'] = $admin['full_name'];
    $_SESSION['username']  = $admin['username'];

    $db->prepare("UPDATE admins SET last_login_at = ? WHERE id = ?")->execute([nowUTC(), $admin['id']]);

    if ($remember) {
        _createRememberMeToken('admin', $admin['id']);
    }

    logActivity($db, 'admin', $admin['id'], $logAction, 'admin', $admin['id'], $logAction === 'login_google' ? 'Admin logged in via Google' : 'Admin logged in');
}

/**
 * Attempt to log in a member.
 * Returns ['success'=>bool, 'message'=>string, 'user'=>array|null].
 */
function loginMember(string $identifier, string $password, bool $remember = false): array
{
    $db = getDB();
    // Accept either member_id OR email
    $stmt = $db->prepare(
        "SELECT * FROM members WHERE (member_id = ? OR email = ?) AND is_active = 1 LIMIT 1"
    );
    $stmt->execute([$identifier, $identifier]);
    $member = $stmt->fetch();

    if (!$member || !password_verify($password, $member['password_hash'])) {
        return ['success' => false, 'message' => 'Invalid credentials. Please try again.'];
    }

    // Rehash if bcrypt cost has changed
    if (password_needs_rehash($member['password_hash'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST])) {
        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $db->prepare("UPDATE members SET password_hash = ? WHERE id = ?")->execute([$newHash, $member['id']]);
    }

    _completeMemberLogin($db, $member, $remember, 'login');

    return ['success' => true, 'message' => 'Login successful.', 'user' => $member];
}

/**
 * Attempt to log in an admin.
 */
function loginAdmin(string $username, string $password, bool $remember = false): array
{
    $db = getDB();
    $stmt = $db->prepare(
        "SELECT * FROM admins WHERE (username = ? OR email = ?) AND is_active = 1 LIMIT 1"
    );
    $stmt->execute([$username, $username]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        return ['success' => false, 'message' => 'Invalid credentials. Please try again.'];
    }

    if (password_needs_rehash($admin['password_hash'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST])) {
        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $db->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")->execute([$newHash, $admin['id']]);
    }

    _completeAdminLogin($db, $admin, $remember, 'login');

    return ['success' => true, 'message' => 'Login successful.', 'user' => $admin];
}

/**
 * Authenticate an active admin or member using a verified Google email address.
 */
function loginWithGoogleEmail(string $email, string $preferredRole = 'auto', bool $remember = false): array
{
    $db = getDB();
    $email = trim($email);
    if (!isValidEmail($email)) {
        return ['success' => false, 'message' => 'Invalid email returned by Google.'];
    }

    $adminStmt = $db->prepare("SELECT * FROM admins WHERE LOWER(email) = LOWER(?) AND is_active = 1 LIMIT 1");
    $adminStmt->execute([$email]);
    $admin = $adminStmt->fetch();

    $memberStmt = $db->prepare("SELECT * FROM members WHERE LOWER(email) = LOWER(?) AND is_active = 1 LIMIT 1");
    $memberStmt->execute([$email]);
    $member = $memberStmt->fetch();

    if ($admin && $member) {
        if ($preferredRole === 'member') {
            _completeMemberLogin($db, $member, $remember, 'login_google', false);
            return ['success' => true, 'role' => 'member', 'user' => $member];
        }
        _completeAdminLogin($db, $admin, $remember, 'login_google');
        return ['success' => true, 'role' => 'admin', 'user' => $admin];
    }

    if ($admin) {
        _completeAdminLogin($db, $admin, $remember, 'login_google');
        return ['success' => true, 'role' => 'admin', 'user' => $admin];
    }

    if ($member) {
        _completeMemberLogin($db, $member, $remember, 'login_google', false);
        return ['success' => true, 'role' => 'member', 'user' => $member];
    }

    return [
        'success' => false,
        'message' => "No active Admin or Member account found for Google email ({$email}). Please contact your administrator."
    ];
}

/**
 * Destroy session and remember-me token, redirect to login.
 */
function logout(): never
{
    // Invalidate remember-me token from DB
    if (!empty($_COOKIE[REMEMBER_ME_COOKIE])) {
        _destroyRememberMeToken($_COOKIE[REMEMBER_ME_COOKIE]);
        setcookie(REMEMBER_ME_COOKIE, '', time() - 3600, '/', '', false, true);
    }

    // Log before destroying session
    if (isLoggedIn()) {
        try {
            $db = getDB();
            logActivity($db, $_SESSION['user_type'], $_SESSION['user_id'], 'logout');
        } catch (Throwable) {}
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
    redirect(BASE_URL . '/login.php');
}

// ── Guards ────────────────────────────────────────────────────────────────────

/**
 * Check if any user is currently logged in.
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['user_type']) && !empty($_SESSION['user_id']);
}

/**
 * Check if the logged-in user is an admin.
 */
function isAdmin(): bool
{
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin';
}

/**
 * Check if the logged-in user is a member.
 */
function isMember(): bool
{
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'member';
}

/**
 * Extract clean relative app path from REQUEST_URI, avoiding duplicate base paths.
 */
function getCleanAppUri(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $basePath = parse_url(BASE_URL, PHP_URL_PATH) ?: '/vibetrack';
    if (!empty($basePath) && strpos($uri, $basePath) === 0) {
        $uri = substr($uri, strlen($basePath));
    }
    $uri = preg_replace('#^/?vibetrack/#i', '', $uri);
    return '/' . ltrim($uri, '/');
}

/**
 * Require admin access — show clear role switcher or 403 if not.
 */
function requireAdmin(): void
{
    if (!isLoggedIn()) {
        if (isAjaxRequest()) {
            jsonResponse(false, 'Session expired. Please log in again.', ['auth_error' => true], 200);
        }
        redirect(BASE_URL . '/login.php?redirect=' . urlencode(getCleanAppUri()));
    }
    if (!isAdmin()) {
        if (isAjaxRequest()) {
            jsonResponse(false, 'Administrator access required.', ['auth_error' => true], 200);
        }
        http_response_code(403);
        renderAccessDeniedPage('admin');
        exit;
    }
}

/**
 * Require member access — show clear role switcher or 403 if not.
 * Also redirects to change-password page if must_change_pwd is set.
 */
function requireMember(): void
{
    if (!isLoggedIn()) {
        if (isAjaxRequest()) {
            jsonResponse(false, 'Session expired. Please refresh and log in again.', ['auth_error' => true], 200);
        }
        redirect(BASE_URL . '/login.php?redirect=' . urlencode(getCleanAppUri()));
    }
    if (!isMember()) {
        if (isAjaxRequest()) {
            jsonResponse(false, 'Member account required to scan attendance.', ['auth_error' => true], 200);
        }
        http_response_code(403);
        renderAccessDeniedPage('member');
        exit;
    }
    // Force password change on first login
    if (!empty($_SESSION['must_change_pwd'])) {
        if (isAjaxRequest()) {
            jsonResponse(false, 'Please update your temporary password in Profile before scanning.', ['auth_error' => true], 200);
        }
        $changePwd = BASE_URL . '/member/profile.php?force=1';
        if (strpos($_SERVER['REQUEST_URI'] ?? '', '/member/profile.php') === false) {
            redirect($changePwd);
        }
    }
}

/**
 * Render a helpful, modern Access Notice page when roles don't match.
 */
function renderAccessDeniedPage(string $requiredRole): void
{
    $currentUserType = $_SESSION['user_type'] ?? 'guest';
    $currentUserName = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'User');
    $cleanRelUri     = ltrim(getCleanAppUri(), '/');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Access Notice – VibeTrack</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
      <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
      <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #0f172a; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; color: #f8fafc; }
        .notice-card { background: #1e293b; border: 1px solid #334155; border-radius: 18px; max-width: 540px; width: 100%; padding: 2.5rem; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5); text-align: center; }
      </style>
    </head>
    <body>
      <div class="notice-card">
        <div class="mb-3" style="font-size: 3rem;">🔐</div>
        <h3 class="fw-bold mb-2">Role Mismatch</h3>
        
        <?php if ($currentUserType === 'admin' && $requiredRole === 'member'): ?>
          <p class="text-secondary small mb-3">
            You are signed in as <span class="text-white fw-bold"><?= htmlspecialchars($currentUserName) ?></span> (<span class="badge bg-primary">Administrator</span>).
          </p>
          <div class="alert alert-dark border-secondary text-start small mb-4">
            <strong>Why am I seeing this?</strong><br>
            The page you requested is the <strong>Member QR Scanner</strong>. Administrators manage the office attendance QR code, while Team Members scan it with their camera to verify attendance.
          </div>
          <div class="d-grid gap-2">
            <?php if (function_exists('isLocalDevEnvironment') && isLocalDevEnvironment()): ?>
              <a href="<?= BASE_URL ?>/switch-role.php?to=member&redirect=<?= urlencode($cleanRelUri) ?>" class="btn btn-primary fw-bold py-2">
                🔄 Switch to Test Member (V2C001) & Open Scanner
              </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/admin/qr-management.php" class="btn btn-outline-light py-2">
              📷 Launch Admin QR Display
            </a>
            <a href="<?= BASE_URL ?>/admin/dashboard.php" class="btn btn-outline-secondary py-2">
              ← Return to Admin Dashboard
            </a>
          </div>

        <?php elseif ($currentUserType === 'member' && $requiredRole === 'admin'): ?>
          <p class="text-secondary small mb-3">
            You are signed in as <span class="text-white fw-bold"><?= htmlspecialchars($currentUserName) ?></span> (<span class="badge bg-info">Member</span>).
          </p>
          <div class="alert alert-dark border-secondary text-start small mb-4">
            This area requires <strong>Administrator</strong> privileges.
          </div>
          <div class="d-grid gap-2">
            <?php if (function_exists('isLocalDevEnvironment') && isLocalDevEnvironment()): ?>
              <a href="<?= BASE_URL ?>/switch-role.php?to=admin" class="btn btn-primary fw-bold py-2">
                🔄 Switch to Admin Account
              </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/member/dashboard.php" class="btn btn-outline-light py-2">
              ← Return to Member Dashboard
            </a>
          </div>

        <?php else: ?>
          <p class="text-secondary small mb-4">You do not have permission to view this resource.</p>
          <a href="<?= BASE_URL ?>/login.php" class="btn btn-primary w-100 py-2">Go to Login</a>
        <?php endif; ?>

        <div class="mt-4 pt-3 border-top border-secondary small text-muted">
          <?= APP_NAME ?> Attendance Management System
        </div>
      </div>
    </body>
    </html>
    <?php
}

/**
 * Require any logged-in user (admin or member).
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        redirect(BASE_URL . '/login.php?redirect=' . urlencode(getCleanAppUri()));
    }
}

/**
 * Get the current logged-in user's full record from DB.
 * Returns null if not logged in.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) return null;
    $db = getDB();
    if (isAdmin()) {
        $stmt = $db->prepare("SELECT * FROM admins WHERE id = ?");
    } else {
        $stmt = $db->prepare("SELECT * FROM members WHERE id = ?");
    }
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

// ── Remember-Me (private) ─────────────────────────────────────────────────────

function _createRememberMeToken(string $type, int $userId): void
{
    $token     = bin2hex(random_bytes(32));          // 64-char hex
    $tokenHash = hash('sha256', $token);
    $expiresAt = gmdate('Y-m-d H:i:s', time() + (REMEMBER_ME_DAYS * 86400));
    $ua        = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $ip        = clientIP();

    $db = getDB();
    $table = $type === 'admin' ? 'admin_sessions' : 'member_sessions';
    $col   = $type === 'admin' ? 'admin_id' : 'member_id';

    $db->prepare(
        "INSERT INTO {$table} ({$col}, token_hash, expires_at, user_agent, ip_address)
         VALUES (?, ?, ?, ?, ?)"
    )->execute([$userId, $tokenHash, $expiresAt, $ua, $ip]);

    // Cookie value: type:userId:token  (token is what we verify)
    $cookieValue = $type . ':' . $userId . ':' . $token;
    setcookie(
        REMEMBER_ME_COOKIE,
        $cookieValue,
        time() + (REMEMBER_ME_DAYS * 86400),
        '/', '', !empty($_SERVER['HTTPS']), true
    );
}

function _destroyRememberMeToken(string $cookieValue): void
{
    $parts = explode(':', $cookieValue, 3);
    if (count($parts) !== 3) return;
    [$type, , $token] = $parts;
    $tokenHash = hash('sha256', $token);
    $db    = getDB();
    $table = $type === 'admin' ? 'admin_sessions' : 'member_sessions';
    $db->prepare("DELETE FROM {$table} WHERE token_hash = ?")->execute([$tokenHash]);
}

function _tryRememberMeLogin(): void
{
    if (empty($_COOKIE[REMEMBER_ME_COOKIE])) return;

    $parts = explode(':', $_COOKIE[REMEMBER_ME_COOKIE], 3);
    if (count($parts) !== 3) return;
    [$type, $userId, $token] = $parts;

    $userId    = (int) $userId;
    $tokenHash = hash('sha256', $token);
    $db        = getDB();

    $table = $type === 'admin' ? 'admin_sessions' : 'member_sessions';
    $col   = $type === 'admin' ? 'admin_id' : 'member_id';
    $userTable = $type === 'admin' ? 'admins' : 'members';

    $stmt = $db->prepare(
        "SELECT s.*, u.* FROM {$table} s
         JOIN {$userTable} u ON u.id = s.{$col}
         WHERE s.token_hash = ? AND s.{$col} = ? AND s.expires_at > UTC_TIMESTAMP()
         AND u.is_active = 1 LIMIT 1"
    );
    $stmt->execute([$tokenHash, $userId]);
    $row = $stmt->fetch();

    if (!$row) {
        // Cookie invalid — clear it
        setcookie(REMEMBER_ME_COOKIE, '', time() - 3600, '/', '', false, true);
        return;
    }

    // Valid — restore session
    session_regenerate_id(true);
    $_SESSION['user_type'] = $type;
    $_SESSION['user_id']   = $userId;
    $_SESSION['full_name'] = $row['full_name'];

    if ($type === 'member') {
        $_SESSION['member_id']      = $row['member_id'];
        $_SESSION['must_change_pwd'] = (bool) $row['must_change_pwd'];
    } else {
        $_SESSION['username'] = $row['username'];
    }

    // Rolling refresh: extend token expiry
    $newExpiry = gmdate('Y-m-d H:i:s', time() + (REMEMBER_ME_DAYS * 86400));
    $db->prepare("UPDATE {$table} SET expires_at = ? WHERE token_hash = ?")
       ->execute([$newExpiry, $tokenHash]);
}

// ── Password Management ───────────────────────────────────────────────────────

/**
 * Change a member's password.
 * Verifies current password unless $force is true (admin reset).
 */
function changeMemberPassword(int $memberId, string $newPassword, bool $force = false, ?string $currentPassword = null): array
{
    if (!isStrongPassword($newPassword)) {
        return ['success' => false, 'message' => 'Password must be at least 8 characters with uppercase, lowercase, number, and special character.'];
    }

    $db   = getDB();
    $stmt = $db->prepare("SELECT password_hash FROM members WHERE id = ?");
    $stmt->execute([$memberId]);
    $member = $stmt->fetch();

    if (!$member) {
        return ['success' => false, 'message' => 'Member not found.'];
    }

    if (!$force && $currentPassword !== null) {
        if (!password_verify($currentPassword, $member['password_hash'])) {
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $db->prepare(
        "UPDATE members SET password_hash = ?, must_change_pwd = 0, temp_password = NULL WHERE id = ?"
    )->execute([$hash, $memberId]);

    // Clear must_change_pwd from session
    if (isMember() && $_SESSION['user_id'] === $memberId) {
        $_SESSION['must_change_pwd'] = false;
    }

    return ['success' => true, 'message' => 'Password changed successfully.'];
}

/**
 * Change admin password.
 */
function changeAdminPassword(int $adminId, string $currentPassword, string $newPassword): array
{
    if (!isStrongPassword($newPassword)) {
        return ['success' => false, 'message' => 'Password must be at least 8 characters with uppercase, lowercase, number, and special character.'];
    }

    $db   = getDB();
    $stmt = $db->prepare("SELECT password_hash FROM admins WHERE id = ?");
    $stmt->execute([$adminId]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($currentPassword, $admin['password_hash'])) {
        return ['success' => false, 'message' => 'Current password is incorrect.'];
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $db->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")->execute([$hash, $adminId]);

    return ['success' => true, 'message' => 'Password changed successfully.'];
}

// ── Cleanup ───────────────────────────────────────────────────────────────────

/**
 * Clean up expired remember-me tokens (run occasionally).
 * Called probabilistically to avoid overhead on every request.
 */
function cleanExpiredTokens(PDO $db): void
{
    if (random_int(1, 100) !== 1) return;  // 1% chance per request
    $db->exec("DELETE FROM member_sessions WHERE expires_at < UTC_TIMESTAMP()");
    $db->exec("DELETE FROM admin_sessions WHERE expires_at < UTC_TIMESTAMP()");
}

