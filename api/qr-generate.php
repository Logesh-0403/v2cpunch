<?php
/**
 * VibeTrack — Fixed QR Regenerate API (Admin Only)
 * file: api/qr-generate.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/QRManager.php';

requireAdmin();
csrfVerify();

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$reason  = clean($_POST['reason'] ?? 'Manual admin reset');

if (empty($reason)) {
    $reason = 'Admin manual fixed QR regeneration';
}

// Generate new permanent fixed QR token (null expiry)
$tokenData = QRManager::createToken($db, $adminId, null, true);

logActivity($db, 'admin', $adminId, 'regenerate_fixed_qr', 'qr_token', $tokenData['id'], "Admin regenerated fixed office QR code. Reason: {$reason}");

jsonResponse(true, 'Fixed Office QR Code has been regenerated successfully. The previous QR code is now invalid. Please reprint or update your office display.', $tokenData);
