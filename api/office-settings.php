<?php
/**
 * VibeTrack – Office Settings API
 * file: api/office-settings.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/LocationManager.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = getDB();

if ($method === 'GET') {
    // Authenticated users can fetch office geofence summary
    requireLogin();
    $office = LocationManager::getOfficeSettings($db);
    // Never expose internal ids or sensitive keys unnecessarily
    jsonResponse(true, 'Office settings retrieved', [
        'office_name'      => $office['office_name'],
        'allowed_radius_m' => (int) $office['allowed_radius_m'],
        'max_accuracy_m'   => (int) $office['max_accuracy_m'],
        'is_active'        => (bool) $office['is_active']
    ]);
}

if ($method === 'POST' || $method === 'PUT') {
    requireAdmin();
    csrfVerify();

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $adminId = (int) $_SESSION['user_id'];

    $officeName    = clean($input['office_name'] ?? '');
    $latitude      = isset($input['latitude']) && is_numeric($input['latitude']) ? (float)$input['latitude'] : null;
    $longitude     = isset($input['longitude']) && is_numeric($input['longitude']) ? (float)$input['longitude'] : null;
    $allowedRadius = isset($input['allowed_radius_m']) ? max(10, min(5000, (int)$input['allowed_radius_m'])) : 100;
    $maxAccuracy   = isset($input['max_accuracy_m']) ? max(10, min(500, (int)$input['max_accuracy_m'])) : 80;
    $isActive      = isset($input['is_active']) ? (int)!empty($input['is_active']) : 1;

    if (empty($officeName) || $latitude === null || $longitude === null) {
        jsonResponse(false, 'Office name, latitude, and longitude are required.');
    }

    if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
        jsonResponse(false, 'Invalid geographic coordinate range.');
    }

    $stmt = $db->prepare(
        "UPDATE office_settings 
         SET office_name = ?, latitude = ?, longitude = ?, allowed_radius_m = ?, max_accuracy_m = ?, is_active = ?, updated_by = ?
         WHERE id = 1"
    );
    $stmt->execute([$officeName, $latitude, $longitude, $allowedRadius, $maxAccuracy, $isActive, $adminId]);

    logActivity($db, 'admin', $adminId, 'update_office_location_api', 'office_settings', 1, "Updated office geofencing settings via API");
    jsonResponse(true, 'Office geofencing configuration updated successfully.');
}

