<?php
/**
 * V2C Punch – Initiate Google OAuth Sign-In (Unified for Admin & Member)
 * file: google-login.php
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/GoogleAuth.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
}

$db = getDB();
if (!GoogleAuth::isConfigured($db)) {
    $callbackUri = rtrim(BASE_URL, '/') . '/google-callback.php';
    $_SESSION['login_error'] = "Google Sign-In is not configured yet. Admin can add the Google Client ID & Client Secret in Attendance Settings (or .env) using Redirect URI: {$callbackUri}";
    redirect(BASE_URL . '/login.php');
}

$roleHint = clean($_GET['role'] ?? 'auto');
if (!in_array($roleHint, ['admin', 'member', 'auto'], true)) {
    $roleHint = 'auto';
}

$state = bin2hex(random_bytes(24));
$_SESSION['google_oauth_state']     = $state;
$_SESSION['google_oauth_redirect']  = GoogleAuth::sanitizeRedirect($_GET['redirect'] ?? '');
$_SESSION['google_oauth_role_hint'] = $roleHint;
$_SESSION['google_oauth_remember']  = !empty($_GET['remember']);

redirect(GoogleAuth::getAuthUrl($db, $state));
