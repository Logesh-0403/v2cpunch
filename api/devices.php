<?php
/**
 * V2C LogIn – Device Management API
 * file: api/devices.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/DeviceManager.php';

requireLogin();

$db = getDB();
$isAdmin = isAdmin();
$userId = (int) $_SESSION['user_id'];

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true) ?? [];
$action = clean($_GET['action'] ?? $data['action'] ?? $_POST['action'] ?? '');

header('Content-Type: application/json; charset=utf-8');

try {
    // ── Member Actions ────────────────────────────────────────────────────────
    if ($action === 'get_my_devices') {
        $devices = DeviceManager::getMemberDevices($db, $userId);
        $replacements = DeviceManager::getMemberReplacementRequests($db, $userId);
        $approvedCount = count(array_filter($devices, fn($d) => $d['status'] === 'approved'));
        $pendingCount = count(array_filter($devices, fn($d) => $d['status'] === 'pending'));

        jsonResponse(true, 'Member devices retrieved', [
            'devices'         => $devices,
            'replacements'    => $replacements,
            'approved_count'  => $approvedCount,
            'pending_count'   => $pendingCount,
            'can_register'    => ($approvedCount + $pendingCount < 2),
            'suggested_type'  => ($approvedCount + $pendingCount === 0) ? 'primary' : 'secondary'
        ]);
    }

    if ($action === 'register_device') {
        $res = DeviceManager::registerDevice($db, $userId, [
            'device_uuid'        => $data['device_uuid'] ?? $_POST['device_uuid'] ?? '',
            'device_fingerprint' => $data['device_fingerprint'] ?? $_POST['device_fingerprint'] ?? '',
            'device_name'        => $data['device_name'] ?? $_POST['device_name'] ?? '',
            'platform'           => $data['platform'] ?? $_POST['platform'] ?? '',
            'browser'            => $data['browser'] ?? $_POST['browser'] ?? '',
            'user_agent'         => $data['user_agent'] ?? $_POST['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'ip_address'         => clientIP()
        ]);

        if ($res['success']) {
            jsonResponse(true, $res['message'], $res);
        } else {
            jsonResponse(false, $res['message'], $res, 400);
        }
    }

    if ($action === 'request_replacement') {
        $oldDeviceId = (int) ($data['old_device_id'] ?? $_POST['old_device_id'] ?? 0);
        $reason = clean($data['reason'] ?? $_POST['reason'] ?? '');

        if ($oldDeviceId <= 0) {
            jsonResponse(false, 'Please select an existing device to replace.', null, 400);
        }

        $res = DeviceManager::requestReplacement($db, $userId, $oldDeviceId, [
            'device_uuid'        => $data['device_uuid'] ?? $_POST['device_uuid'] ?? '',
            'device_fingerprint' => $data['device_fingerprint'] ?? $_POST['device_fingerprint'] ?? '',
            'device_name'        => $data['device_name'] ?? $_POST['device_name'] ?? '',
            'platform'           => $data['platform'] ?? $_POST['platform'] ?? '',
            'browser'            => $data['browser'] ?? $_POST['browser'] ?? '',
            'user_agent'         => $data['user_agent'] ?? $_POST['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'ip_address'         => clientIP()
        ], $reason);

        if ($res['success']) {
            jsonResponse(true, $res['message'], $res);
        } else {
            jsonResponse(false, $res['message'], $res, 400);
        }
    }

    // ── Admin Actions ─────────────────────────────────────────────────────────
    if (in_array($action, ['approve_device', 'reject_device', 'approve_replacement', 'reject_replacement', 'revoke_device'], true)) {
        if (!$isAdmin) {
            jsonResponse(false, 'Administrator privileges required.', null, 403);
        }

        if ($action === 'approve_device') {
            $deviceId = (int) ($data['device_id'] ?? $_POST['device_id'] ?? 0);
            $res = DeviceManager::approveDevice($db, $deviceId, $userId);
            jsonResponse($res['success'], $res['message'], $res, $res['success'] ? 200 : 400);
        }

        if ($action === 'reject_device') {
            $deviceId = (int) ($data['device_id'] ?? $_POST['device_id'] ?? 0);
            $reason = clean($data['reason'] ?? $_POST['reason'] ?? '');
            $res = DeviceManager::rejectDevice($db, $deviceId, $userId, $reason);
            jsonResponse($res['success'], $res['message'], $res, $res['success'] ? 200 : 400);
        }

        if ($action === 'approve_replacement') {
            $requestId = (int) ($data['request_id'] ?? $_POST['request_id'] ?? 0);
            $notes = clean($data['notes'] ?? $data['review_note'] ?? $_POST['notes'] ?? '');
            $res = DeviceManager::approveReplacement($db, $requestId, $userId, $notes);
            jsonResponse($res['success'], $res['message'], $res, $res['success'] ? 200 : 400);
        }

        if ($action === 'reject_replacement') {
            $requestId = (int) ($data['request_id'] ?? $_POST['request_id'] ?? 0);
            $notes = clean($data['notes'] ?? $data['review_note'] ?? $_POST['notes'] ?? '');
            $res = DeviceManager::rejectReplacement($db, $requestId, $userId, $notes);
            jsonResponse($res['success'], $res['message'], $res, $res['success'] ? 200 : 400);
        }

        if ($action === 'revoke_device') {
            $deviceId = (int) ($data['device_id'] ?? $_POST['device_id'] ?? 0);
            $reason = clean($data['reason'] ?? $_POST['reason'] ?? '');
            $res = DeviceManager::revokeDevice($db, $deviceId, $userId, $reason);
            jsonResponse($res['success'], $res['message'], $res, $res['success'] ? 200 : 400);
        }
    }

    jsonResponse(false, 'Invalid action requested.', null, 400);

} catch (Throwable $e) {
    jsonResponse(false, 'Device API Error: ' . $e->getMessage(), null, 500);
}
