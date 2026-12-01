<?php
/**
 * VibeTrack – QR Validate & Record Attendance API
 * file: api/qr-validate.php
 */
ob_start();

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/QRManager.php';
require_once dirname(__DIR__) . '/includes/AttendanceEngine.php';

try {
    requireMember();

    // Can receive token via POST body (json or form-data)
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true);
    if (!is_array($data)) {
        $data = [];
    }

    $scannedToken = $data['token'] ?? $_POST['token'] ?? '';
    $scannedToken = clean($scannedToken);

    if (empty($scannedToken)) {
        jsonResponse(false, 'No QR token provided.');
    }

    $db = getDB();
    $memberId = (int) $_SESSION['user_id'];

    // 1. Validate Token on Server
    $validToken = QRManager::validateToken($db, $scannedToken);

    if (!$validToken) {
        jsonResponse(false, 'Invalid or expired QR code. Please scan the current code on the admin screen.');
    }

    // 2. Extract Location Information (GPS Geofencing)
    $userLat  = isset($data['latitude']) && is_numeric($data['latitude']) ? (float)$data['latitude'] : (isset($_POST['latitude']) && is_numeric($_POST['latitude']) ? (float)$_POST['latitude'] : null);
    $userLon  = isset($data['longitude']) && is_numeric($data['longitude']) ? (float)$data['longitude'] : (isset($_POST['longitude']) && is_numeric($_POST['longitude']) ? (float)$_POST['longitude'] : null);
    $accuracy = isset($data['accuracy']) && is_numeric($data['accuracy']) ? (float)$data['accuracy'] : (isset($_POST['accuracy']) && is_numeric($_POST['accuracy']) ? (float)$_POST['accuracy'] : null);

    // 3. Extract Device Identification (Device Registration Policy)
    $deviceUuid = $data['device_uuid'] ?? $_POST['device_uuid'] ?? $_COOKIE['v2c_device_uuid'] ?? null;
    if (!empty($deviceUuid)) {
        $deviceUuid = clean($deviceUuid);
    }

    // 4. Process Attendance Record via Engine
    $result = AttendanceEngine::processScan($db, $memberId, (int) $validToken['id'], clientIP(), $userLat, $userLon, $accuracy, $deviceUuid);

    if (!empty($result['success'])) {
        jsonResponse(true, $result['message'] ?? 'Success', $result);
    } else {
        // Return HTTP 200 with success=false so reverse proxies / WAF never replace validation JSON with HTML error pages
        jsonResponse(false, $result['message'] ?? 'Validation failed.', $result, 200);
    }
} catch (Throwable $e) {
    error_log('QR Validate API Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(false, 'Server error validating attendance: ' . $e->getMessage(), [], 200);
}
