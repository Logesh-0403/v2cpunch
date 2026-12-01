<?php
/**
 * VibeTrack – Attendance Correction Requests API
 * file: api/corrections.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireLogin();

$db = getDB();
$isAdmin = isAdmin();
$method = $_SERVER['REQUEST_METHOD'];

// Handle GET: List correction requests
if ($method === 'GET') {
    if ($isAdmin) {
        $status = clean($_GET['status'] ?? '');
        $sql = "SELECT c.*, m.member_id as m_code, m.full_name 
                FROM correction_requests c
                JOIN members m ON m.id = c.member_id";
        $params = [];
        if (!empty($status)) {
            $sql .= " WHERE c.status = ?";
            $params[] = $status;
        }
        $sql .= " ORDER BY c.id DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
    } else {
        $memberId = (int) $_SESSION['user_id'];
        $stmt = $db->prepare(
            "SELECT c.*, m.member_id as m_code, m.full_name 
             FROM correction_requests c
             JOIN members m ON m.id = c.member_id
             WHERE c.member_id = ?
             ORDER BY c.id DESC"
        );
        $stmt->execute([$memberId]);
    }
    $rows = $stmt->fetchAll();
    jsonResponse(true, 'Corrections retrieved', $rows);
}

// Mutating requests require CSRF
csrfVerify();

// Handle POST: Member submits a correction request
if ($method === 'POST') {
    $memberId = (int) $_SESSION['user_id'];
    $attId = !empty($_POST['attendance_id']) ? (int) $_POST['attendance_id'] : null;
    $date = clean($_POST['request_date'] ?? todayIST());
    $inTime = clean($_POST['requested_in'] ?? '');
    $outTime = clean($_POST['requested_out'] ?? '');
    $reason = clean($_POST['reason'] ?? '');

    if (empty($reason)) {
        jsonResponse(false, 'Please provide a reason for the correction request.');
    }

    $inUtc = !empty($inTime) ? gmdate('Y-m-d H:i:s', strtotime("$date $inTime")) : null;
    $outUtc = !empty($outTime) ? gmdate('Y-m-d H:i:s', strtotime("$date $outTime")) : null;

    $stmt = $db->prepare(
        "INSERT INTO correction_requests 
         (member_id, attendance_id, request_date, requested_check_in, requested_check_out, reason, status)
         VALUES (?, ?, ?, ?, ?, ?, 'pending')"
    );
    $stmt->execute([$memberId, $attId, $date, $inUtc, $outUtc, $reason]);
    $requestId = (int) $db->lastInsertId();

    logActivity($db, 'member', $memberId, 'request_correction', 'correction_request', $requestId, "Submitted correction for $date");
    jsonResponse(true, 'Correction request submitted for administrator review.');
}

// Handle PUT: Admin approves or rejects
if ($method === 'PUT') {
    if (!$isAdmin) {
        jsonResponse(false, 'Unauthorized', [], 403);
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $requestId = (int) ($input['id'] ?? 0);
    $status = clean($input['status'] ?? '');
    $notes = clean($input['review_notes'] ?? '');
    $adminId = (int) $_SESSION['user_id'];

    if ($requestId <= 0 || !in_array($status, ['approved', 'rejected'], true)) {
        jsonResponse(false, 'Invalid request ID or status');
    }

    $stmt = $db->prepare("SELECT * FROM correction_requests WHERE id = ?");
    $stmt->execute([$requestId]);
    $req = $stmt->fetch();

    if (!$req) {
        jsonResponse(false, 'Correction request not found');
    }

    $db->beginTransaction();
    try {
        // Update request status
        $db->prepare(
            "UPDATE correction_requests 
             SET status = ?, reviewed_by = ?, review_notes = ?, reviewed_at = ? 
             WHERE id = ?"
        )->execute([$status, $adminId, $notes, nowUTC(), $requestId]);

        // If approved, update or insert attendance record
        if ($status === 'approved') {
            $inUtc = $req['requested_check_in'];
            $outUtc = $req['requested_check_out'];
            $isEarlyCheckIn = ($req['request_type'] === 'early_check_in');
            $isLocationException = ($req['request_type'] === 'location_exception');

            if ($isEarlyCheckIn || $isLocationException) {
                // Check if member already has an open session today
                $openStmt = $db->prepare(
                    "SELECT id, check_in_at FROM attendance 
                     WHERE member_id = ? AND session_date = ? AND check_out_at IS NULL LIMIT 1"
                );
                $openStmt->execute([$req['member_id'], $req['request_date']]);
                $open = $openStmt->fetch();

                if ($open) {
                    // Member already has an open session: clock them out
                    $dur = minutesBetween($open['check_in_at'], $inUtc ?? nowUTC());
                    $note = $isLocationException ? 'Approved location exception check-out' : 'Approved check-out';
                    $db->prepare(
                        "UPDATE attendance 
                         SET check_out_at = ?, duration_mins = ?, is_corrected = 1, correction_id = ?, notes = ?
                         WHERE id = ?"
                    )->execute([$inUtc ?? nowUTC(), $dur, $requestId, $note, $open['id']]);
                } else {
                    // Clock member in
                    $note = $isLocationException ? 'Approved location exception check-in' : 'Approved early check-in scan';
                    $db->prepare(
                        "INSERT INTO attendance 
                         (member_id, session_date, check_in_at, check_out_at, duration_mins, is_corrected, location_verified, location_distance_m, location_accuracy_m, latitude, longitude, correction_id, notes)
                         VALUES (?, ?, ?, NULL, NULL, 1, 1, ?, ?, ?, ?, ?, ?)"
                    )->execute([$req['member_id'], $req['request_date'], $inUtc, $req['distance_m'], $req['accuracy_m'], $req['latitude'], $req['longitude'], $requestId, $note]);
                }
            } elseif (!empty($req['attendance_id'])) {
                $durationMins = minutesBetween($inUtc, $outUtc);
                $db->prepare(
                    "UPDATE attendance 
                     SET check_in_at = COALESCE(?, check_in_at),
                         check_out_at = COALESCE(?, check_out_at),
                         duration_mins = COALESCE(?, duration_mins),
                         is_corrected = 1,
                         correction_id = ?
                     WHERE id = ?"
                )->execute([$inUtc, $outUtc, $durationMins, $requestId, $req['attendance_id']]);
            } else {
                $durationMins = minutesBetween($inUtc, $outUtc);
                $db->prepare(
                    "INSERT INTO attendance 
                     (member_id, session_date, check_in_at, check_out_at, duration_mins, is_corrected, correction_id, notes)
                     VALUES (?, ?, ?, ?, ?, 1, ?, 'Created via approved correction')"
                )->execute([$req['member_id'], $req['request_date'], $inUtc, $outUtc, $durationMins, $requestId]);
            }
        }

        $db->commit();
        logActivity($db, 'admin', $adminId, "correction_$status", 'correction_request', $requestId, "Correction request marked as $status");

        jsonResponse(true, "Request marked as $status");
    } catch (Throwable $e) {
        $db->rollBack();
        error_log('Correction review error: ' . $e->getMessage());
        jsonResponse(false, 'Failed to process correction review');
    }
}

