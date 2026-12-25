<?php
/**
 * VibeTrack – Quick Role Switcher (For Development & Testing)
 * file: switch-role.php
 */
require_once __DIR__ . '/includes/auth.php';

if (!isLocalDevEnvironment()) {
    http_response_code(403);
    redirect(BASE_URL . '/login.php');
}

$to = $_GET['to'] ?? '';
$redirect = $_GET['redirect'] ?? '';

// Sanitize redirect target to prevent open redirects and double base path
if (!empty($redirect)) {
    $basePath = parse_url(BASE_URL, PHP_URL_PATH) ?: '/vibetrack';
    if (strpos($redirect, $basePath) === 0) {
        $redirect = substr($redirect, strlen($basePath));
    }
    $redirect = preg_replace('#^/?vibetrack/#i', '', $redirect);
    $redirect = ltrim($redirect, '/');
    if (strpos($redirect, '://') !== false || strpos($redirect, '//') !== false) {
        $redirect = '';
    }
}

$db = null;
try {
    $db = getDB();
} catch (Exception $e) {}

if ($to === 'member') {
    // Look for test member V2C001 or first active member
    $member = null;
    if ($db) {
        $stmt = $db->query("SELECT * FROM members WHERE member_id = 'V2C001' LIMIT 1");
        $member = $stmt->fetch();
        if (!$member) {
            $stmt = $db->query("SELECT * FROM members WHERE is_active = 1 ORDER BY id ASC LIMIT 1");
            $member = $stmt->fetch();
        }
    }

    session_regenerate_id(true);
    $_SESSION['user_type'] = 'member';
    $_SESSION['user_id']   = $member ? (int)$member['id'] : 1;
    $_SESSION['member_id'] = $member ? $member['member_id'] : 'V2C001';
    $_SESSION['full_name'] = $member ? $member['full_name'] : 'Alex Johnson';
    $_SESSION['must_change_pwd'] = false;

    $targetUrl = !empty($redirect) ? (BASE_URL . '/' . $redirect) : (BASE_URL . '/member/scan.php');
    redirect($targetUrl);

} elseif ($to === 'admin') {
    $admin = null;
    if ($db) {
        $stmt = $db->query("SELECT * FROM admins WHERE is_active = 1 ORDER BY id ASC LIMIT 1");
        $admin = $stmt->fetch();
    }

    session_regenerate_id(true);
    $_SESSION['user_type'] = 'admin';
    $_SESSION['user_id']   = $admin ? (int)$admin['id'] : 1;
    $_SESSION['username']  = $admin ? $admin['username'] : 'admin';
    $_SESSION['full_name'] = $admin ? $admin['full_name'] : 'System Administrator';

    $targetUrl = !empty($redirect) ? (BASE_URL . '/' . $redirect) : (BASE_URL . '/admin/dashboard.php');
    redirect($targetUrl);

} else {
    redirect(BASE_URL . '/login.php');
}

