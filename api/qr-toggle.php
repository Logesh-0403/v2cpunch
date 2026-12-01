<?php
/**
 * VibeTrack – QR Toggle Active API
 * file: api/qr-toggle.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/QRManager.php';

requireAdmin();
csrfVerify();

$tokenId = isset($_POST['token_id']) ? (int) $_POST['token_id'] : 0;
$active = !empty($_POST['active']);
$adminId = (int) $_SESSION['user_id'];

if ($tokenId <= 0) {
    jsonResponse(false, 'Invalid token ID');
}

$db = getDB();
$res = QRManager::toggleActive($db, $tokenId, $active, $adminId);

if ($res) {
    jsonResponse(true, $active ? 'QR Code activated' : 'QR Code deactivated');
} else {
    jsonResponse(false, 'Failed to update QR Code status');
}

