<?php
/**
 * VibeTrack – Location Exception Request API
 * file: api/location-exception.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/LocationManager.php';

requireMember();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed', [], 405);
}

// Can receive JSON or Form POST
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true) ?? $_POST;

$db = getDB();
$memberId = (int) $_SESSION['user_id'];
$today = todayIST();
$now = nowUTC();

$reason     = clean($data['reason'] ?? '');
$userLat    = isset($data['latitude']) && is_numeric($data['latitude']) ? (float)$data['latitude'] : null;
$userLon    = isset($data['longitude']) && is_numeric($data['longitude']) ? (float)$data['longitude'] : null;
$distanceM  = isset($data['distance_m']) && is_numeric($data['distance_m']) ? (int)$data['distance_m'] : null;
$accuracyM  = isset($data['accuracy_m']) && is_numeric($data['accuracy_m']) ? (int)$data['accuracy_m'] : null;

if (empty($reason)) {
    jsonResponse(false, 'Please describe the reason for your location exception request (e.g., client visit, field duty, GPS drift).');
}

// Check if a pending location exception request already exists for today
$pendStmt = $db->prepare(
    "SELECT id FROM correction_requests 
     WHERE member_id = ? AND request_date = ? AND request_type = 'location_exception' AND status = 'pending'
     LIMIT 1"
);
$pendStmt->execute([$memberId, $today]);
if ($pendStmt->fetch()) {
    jsonResponse(false, 'You already have a pending location exception request awaiting Administrator review.');
}

// If coordinates are present but distance was not provided, calculate it server-side
if ($userLat !== null && $userLon !== null && $distanceM === null) {
    $office = LocationManager::getOfficeSettings($db);
    $distanceM = LocationManager::calculateDistanceMeters((float)$office['latitude'], (float)$office['longitude'], $userLat, $userLon);
}

// Insert into correction_requests
$insertStmt = $db->prepare(
    "INSERT INTO correction_requests 
     (member_id, request_date, requested_check_in, reason, latitude, longitude, distance_m, accuracy_m, status, request_type)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'location_exception')"
);
$insertStmt->execute([$memberId, $today, $now, $reason, $userLat, $userLon, $distanceM, $accuracyM]);
$requestId = (int) $db->lastInsertId();

$scanTimeIST = toIST($now, 'h:i A');
logActivity($db, 'member', $memberId, 'location_exception_request', 'correction_requests', $requestId, "Submitted location exception ({$distanceM}m away): {$reason}");

jsonResponse(true, "Location exception request submitted successfully for {$scanTimeIST}. Awaiting administrator review.", [
    'request_id' => $requestId,
    'timestamp'  => $scanTimeIST,
    'distance_m' => $distanceM
]);

