<?php
/**
 * V2C Punch – Google OAuth 2.0 Callback (Unified for Admin & Member)
 * file: google-callback.php
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/GoogleAuth.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
}

// Handle cancellation or error from Google
if (!empty($_GET['error'])) {
    $_SESSION['login_error'] = 'Google sign-in was cancelled or denied.';
    redirect(BASE_URL . '/login.php');
}

$state = (string) ($_GET['state'] ?? '');
$expectedState = (string) ($_SESSION['google_oauth_state'] ?? '');
unset($_SESSION['google_oauth_state']);

$redirectTarget = GoogleAuth::sanitizeRedirect($_SESSION['google_oauth_redirect'] ?? '');
$roleHint       = (string) ($_SESSION['google_oauth_role_hint'] ?? 'auto');
$remember       = !empty($_SESSION['google_oauth_remember']);
unset($_SESSION['google_oauth_redirect'], $_SESSION['google_oauth_role_hint'], $_SESSION['google_oauth_remember']);

if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
    $_SESSION['login_error'] = 'Invalid Google sign-in session state. Please try again.';
    redirect(BASE_URL . '/login.php');
}

$code = trim((string) ($_GET['code'] ?? ''));
if ($code === '') {
    $_SESSION['login_error'] = 'Missing Google authorization code.';
    redirect(BASE_URL . '/login.php');
}

$db = getDB();
$googleUser = GoogleAuth::exchangeCodeForUser($db, $code);

if (empty($googleUser['success'])) {
    $_SESSION['login_error'] = $googleUser['message'] ?? 'Google authentication failed.';
    redirect(BASE_URL . '/login.php');
}

$authResult = loginWithGoogleEmail($googleUser['email'], $roleHint, $remember);
if (empty($authResult['success'])) {
    $_SESSION['login_error'] = $authResult['message'] ?? 'No matching account found for your Google email.';
    redirect(BASE_URL . '/login.php');
}

if ($redirectTarget !== '') {
    redirect(BASE_URL . '/' . $redirectTarget);
}

redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
