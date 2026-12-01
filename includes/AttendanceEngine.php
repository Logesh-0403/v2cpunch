<?php
/**
 * VibeTrack – Attendance Calculation Engine
 * file: includes/AttendanceEngine.php
 *
 * Core attendance logic:
 * - SCAN IN → WORK → SCAN OUT workflow
 * - Alternating check-in / check-out per member
 * - Fully flexible hours (no fixed office schedule)
 * - Multiple sessions per day
 * - DB transaction and anti-duplicate debounce protection
 */

require_once __DIR__ . '/CommentEngine.php';
require_once __DIR__ . '/LocationManager.php';

class AttendanceEngine
{
    /**
     * Process an authenticated QR scan.
     * Returns result array with action, timestamps, funny comment, and duration.
     */
    public static function processScan(
        PDO $db,
        int $memberId,
        int $qrTokenId,
        string $clientIp = '',
        ?float $userLat = null,
        ?float $userLon = null,
        ?float $accuracy = null,
        ?string $deviceUuid = null
    ): array
    {
        $now = nowUTC();
        $today = todayIST(); // Asia/Kolkata date

        // 0. Auto-checkout any unclosed sessions at 9:00 PM IST before processing scan
        self::autoCheckoutForgottenSessions($db);

        // 0.1 Device Registration Policy Verification (Admin-approved devices only)
        require_once __DIR__ . '/DeviceManager.php';
        if (empty($deviceUuid) && !empty($_COOKIE['v2c_device_uuid'])) {
            $deviceUuid = $_COOKIE['v2c_device_uuid'];
        }
        $deviceCheck = DeviceManager::verifyDeviceForScan($db, $memberId, $deviceUuid);
        if (!$deviceCheck['allowed']) {
            return [
                'success'          => false,
                'device_error'     => true,
                'error_code'       => $deviceCheck['error_code'] ?? 'device_not_authorized',
                'device_uuid'      => $deviceUuid,
                'can_register'     => !empty($deviceCheck['can_register']),
                'suggested_type'   => $deviceCheck['suggested_type'] ?? 'primary',
                'total_registered' => $deviceCheck['total_registered'] ?? 0,
                'device'           => $deviceCheck['device'] ?? null,
                'message'          => $deviceCheck['message']
            ];
        }

        // 1. GPS Office Geofencing Proximity Verification
        $locResult = LocationManager::verifyLocation($db, $userLat, $userLon, $accuracy);

        if (!$locResult['verified']) {
            return [
                'success'               => false,
                'location_error'        => true,
                'error_code'            => $locResult['error_code'] ?? 'location_failed',
                'distance_m'            => $locResult['distance_m'] ?? null,
                'accuracy_m'            => $locResult['accuracy_m'] ?? null,
                'allowed_radius_m'      => $locResult['allowed_radius_m'] ?? 100,
                'office_name'           => $locResult['office_name'] ?? 'Office',
                'can_request_exception' => !empty($locResult['can_request_exception']),
                'reported_lat'          => $userLat,
                'reported_lon'          => $userLon,
                'message'               => $locResult['message']
            ];
        }

        $locVerified = $locResult['verified'] ? 1 : 0;
        $locDist = $locResult['distance_m'] ?? null;
        $locAcc = $locResult['accuracy_m'] ?? null;

        // 2. Debounce check: Prevent rapid accidental double-scans within DUPLICATE_SCAN_SECS
        $stmt = $db->prepare(
            "SELECT * FROM attendance 
             WHERE member_id = ? 
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$memberId]);
        $lastRecord = $stmt->fetch();

        if ($lastRecord) {
            $lastTime = !empty($lastRecord['check_out_at']) ? $lastRecord['check_out_at'] : $lastRecord['check_in_at'];
            $secSinceLast = strtotime($now) - strtotime($lastTime);
            if ($secSinceLast < DUPLICATE_SCAN_SECS && $secSinceLast >= 0) {
                return [
                    'success' => false,
                    'message' => "Duplicate scan detected! Please wait " . (DUPLICATE_SCAN_SECS - $secSinceLast) . " seconds before scanning again."
                ];
            }
        }

        // 2. Begin Database Transaction
        $db->beginTransaction();

        try {
            // Check if member already has any session today (strict single check-in per day)
            $stmt = $db->prepare(
                "SELECT * FROM attendance 
                 WHERE member_id = ? AND session_date = ? 
                 ORDER BY check_in_at DESC LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$memberId, $today]);
            $existingSession = $stmt->fetch();

            if ($existingSession) {
                // If session is open (not checked out) -> Process CHECK-OUT
                if ($existingSession['check_out_at'] === null) {
                    $durationMins = minutesBetween($existingSession['check_in_at'], $now);
                    if ($durationMins === null || $durationMins < 0) {
                        $durationMins = 0;
                    }

                    $updateStmt = $db->prepare(
                        "UPDATE attendance 
                         SET check_out_at = ?, duration_mins = ?, check_out_ip = ?,
                             location_verified = 1,
                             location_distance_m = COALESCE(?, location_distance_m),
                             location_accuracy_m = COALESCE(?, location_accuracy_m)
                         WHERE id = ?"
                    );
                    $updateStmt->execute([$now, $durationMins, $clientIp, $locDist, $locAcc, $existingSession['id']]);

                    // Increment QR scan count
                    $db->prepare("UPDATE qr_tokens SET scan_count = scan_count + 1 WHERE id = ?")
                       ->execute([$qrTokenId]);

                    // Log activity
                    logActivity($db, 'member', $memberId, 'check_out', 'attendance', $existingSession['id'], "Clocked out: " . formatDuration($durationMins) . " (GPS: {$locDist}m)");

                    $db->commit();

                    return [
                        'success'           => true,
                        'action'            => 'check_out',
                        'session_id'        => $existingSession['id'],
                        'check_in_ist'      => toIST($existingSession['check_in_at'], 'h:i A'),
                        'check_out_ist'     => toIST($now, 'h:i A'),
                        'duration_text'     => formatDuration($durationMins),
                        'duration_mins'     => $durationMins,
                        'location_verified' => true,
                        'distance_m'        => $locDist,
                        'office_name'       => $locResult['office_name'] ?? 'Office',
                        'comment'           => '',
                        'message'           => 'CHECK-OUT SUCCESSFUL!'
                    ];
                } else {
                    // Session was already completed earlier today -> Reject multiple check-ins
                    $db->commit();
                    $cinFmt = toIST($existingSession['check_in_at'], 'h:i A');
                    $coutFmt = toIST($existingSession['check_out_at'], 'h:i A');
                    $durationText = formatDuration($existingSession['duration_mins']);
                    return [
                        'success'           => false,
                        'already_completed' => true,
                        'check_in_ist'      => $cinFmt,
                        'check_out_ist'     => $coutFmt,
                        'duration_text'     => $durationText,
                        'session_date'      => $existingSession['session_date'],
                        'message'           => "Attendance already completed for today! (Checked In: {$cinFmt} | Checked Out: {$coutFmt}). Each member is permitted only one check-in per day."
                    ];
                }
            } else {
                // ── CHECK-IN ACTION (Single daily check-in) ──────────────────

                // Afternoon Attendance Window Enforcement (1:00 PM – 6:00 PM IST)
                $windowStart = getSetting($db, 'attendance_window_start', '13:00');
                $windowEnd   = getSetting($db, 'attendance_window_end', '18:00');
                $nowIstTime  = toIST($now, 'H:i');

                [$ciH, $ciM]       = explode(':', $nowIstTime);
                $ciMinutes         = ((int)$ciH * 60) + (int)$ciM;
                [$startH, $startM] = explode(':', $windowStart);
                $startMinutes      = ((int)$startH * 60) + (int)$startM;
                [$endH, $endM]     = explode(':', $windowEnd);
                $endMinutes        = ((int)$endH * 60) + (int)$endM;

                $scanTimeFormatted = toIST($now, 'h:i A');

                // Case A: Early Scan (Before 1:00 PM Window)
                if ($ciMinutes < $startMinutes) {
                    // Check if member already has an approved early check-in for today
                    $apprStmt = $db->prepare(
                        "SELECT id FROM correction_requests 
                         WHERE member_id = ? AND request_date = ? AND request_type = 'early_check_in' AND status = 'approved'
                         LIMIT 1"
                    );
                    $apprStmt->execute([$memberId, $today]);
                    $hasApprovedEarly = (bool) $apprStmt->fetch();

                    if (!$hasApprovedEarly) {
                        // Check if an early check-in request is already pending
                        $pendStmt = $db->prepare(
                            "SELECT id FROM correction_requests 
                             WHERE member_id = ? AND request_date = ? AND request_type = 'early_check_in' AND status = 'pending'
                             LIMIT 1"
                        );
                        $pendStmt->execute([$memberId, $today]);
                        $pendingRequest = $pendStmt->fetch();

                        if ($pendingRequest) {
                            $db->commit();
                            return [
                                'success'       => false,
                                'is_early'      => true,
                                'status'        => 'pending_early',
                                'scan_time_ist' => $scanTimeFormatted,
                                'message'       => "Early scan recorded at {$scanTimeFormatted}. Your early check-in approval request is pending review by the Admin."
                            ];
                        }

                        // Create new pending early check-in request for Admin review
                        $reqStmt = $db->prepare(
                            "INSERT INTO correction_requests (member_id, request_date, requested_check_in, reason, status, request_type, latitude, longitude, distance_m, accuracy_m)
                             VALUES (?, ?, ?, ?, 'pending', 'early_check_in', ?, ?, ?, ?)"
                        );
                        $reason = "Early scan at {$scanTimeFormatted} (Before 1:00 PM afternoon window) – GPS verified {$locDist}m from office";
                        $reqStmt->execute([$memberId, $today, $now, $reason, $userLat, $userLon, $locDist, $locAcc]);
                        $reqId = (int) $db->lastInsertId();

                        // Increment QR scan count
                        $db->prepare("UPDATE qr_tokens SET scan_count = scan_count + 1 WHERE id = ?")
                           ->execute([$qrTokenId]);

                        logActivity($db, 'member', $memberId, 'early_check_in_request', 'correction_requests', $reqId, "Requested early check-in approval at {$scanTimeFormatted} (GPS: {$locDist}m)");

                        $db->commit();

                        return [
                            'success'           => true,
                            'action'            => 'early_check_in_requested',
                            'scan_time_ist'     => $scanTimeFormatted,
                            'location_verified' => true,
                            'distance_m'        => $locDist,
                            'office_name'       => $locResult['office_name'] ?? 'Office',
                            'message'           => "Early scan recorded at {$scanTimeFormatted}. Verified {$locDist}m from office. Attendance QR opens at 1:00 PM. An approval request has been sent to the Admin."
                        ];
                    }
                }

                // Case B: Late Scan (After 6:00 PM Window)
                if ($ciMinutes > $endMinutes) {
                    $db->commit();
                    $startFmt = date('g:i A', strtotime($windowStart));
                    $endFmt   = date('g:i A', strtotime($windowEnd));
                    return [
                        'success' => false,
                        'message' => "Attendance QR window closed for today ({$startFmt} – {$endFmt}). Check-in is not permitted after {$endFmt}. Please contact the Admin."
                    ];
                }

                // Case C: Standard Check-In (Within 1:00 PM – 6:00 PM Window, or Pre-Approved Early)
                $insertStmt = $db->prepare(
                    "INSERT INTO attendance (member_id, session_date, check_in_at, qr_token_id, check_in_ip, location_verified, location_distance_m, location_accuracy_m, latitude, longitude)
                     VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?)"
                );
                $insertStmt->execute([$memberId, $today, $now, $qrTokenId, $clientIp, $locDist, $locAcc, $userLat, $userLon]);
                $attendanceId = (int) $db->lastInsertId();

                // Increment QR scan count
                $db->prepare("UPDATE qr_tokens SET scan_count = scan_count + 1 WHERE id = ?")
                   ->execute([$qrTokenId]);

                // Fetch matching check-in funny comment (On-Time, Slightly Late, or Very Late)
                $entryCategory = CommentEngine::determineCategory($db, $now);
                $commentObj = CommentEngine::pickCommentForCheckIn($db, $memberId, $entryCategory);

                $commentText = $commentObj['content'] ?? '';
                $categoryName = $commentObj['category_name'] ?? CommentEngine::getCategoryName($entryCategory);

                // Log activity
                logActivity($db, 'member', $memberId, 'check_in', 'attendance', $attendanceId, "Clocked in at " . toIST($now, 'h:i A') . " ({$categoryName}, GPS: {$locDist}m)");

                $db->commit();

                return [
                    'success'           => true,
                    'action'            => 'check_in',
                    'session_id'        => $attendanceId,
                    'check_in_ist'      => toIST($now, 'h:i A'),
                    'category'          => $entryCategory,
                    'category_name'     => $categoryName,
                    'comment'           => $commentText,
                    'location_verified' => true,
                    'distance_m'        => $locDist,
                    'office_name'       => $locResult['office_name'] ?? 'Office',
                    'message'           => 'CHECK-IN SUCCESSFUL!'
                ];
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('AttendanceEngine error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An error occurred while processing attendance. Please try again.'
            ];
        }
    }

    /**
     * Automatically check out any unclosed sessions at 9:00 PM IST (21:00:00).
     * Automatically applies to all past unclosed sessions and today's sessions once the clock reaches 9:00 PM IST.
     *
     * @param PDO $db
     * @return int Number of sessions closed
     */
    public static function autoCheckoutForgottenSessions(PDO $db): int
    {
        $nowUtc = nowUTC();
        $todayIst = todayIST();
        $nowIstTime = toIST($nowUtc, 'H:i:s');
        $isPastNinePm = ($nowIstTime >= '21:00:00');

        // Check unclosed sessions from past dates, and from today if current time >= 21:00 IST
        if ($isPastNinePm) {
            $stmt = $db->prepare(
                "SELECT id, member_id, session_date, check_in_at, notes FROM attendance 
                 WHERE check_out_at IS NULL AND session_date <= ?"
            );
            $stmt->execute([$todayIst]);
        } else {
            $stmt = $db->prepare(
                "SELECT id, member_id, session_date, check_in_at, notes FROM attendance 
                 WHERE check_out_at IS NULL AND session_date < ?"
            );
            $stmt->execute([$todayIst]);
        }

        $unclosedSessions = $stmt->fetchAll();
        $closedCount = 0;

        foreach ($unclosedSessions as $session) {
            // 9:00 PM IST on that session_date converted to UTC
            $checkoutUtc = toUTC($session['session_date'] . ' 21:00:00');

            // Fallback if check-in was recorded after 9:00 PM
            if (!$checkoutUtc || strtotime($checkoutUtc) <= strtotime($session['check_in_at'])) {
                $checkoutUtc = $nowUtc;
            }

            $durationMins = minutesBetween($session['check_in_at'], $checkoutUtc);
            if ($durationMins === null || $durationMins < 0) {
                $durationMins = 0;
            }

            $noteMsg = 'Auto checked out at 9:00 PM (System)';
            $newNotes = !empty($session['notes']) ? ($session['notes'] . ' | ' . $noteMsg) : $noteMsg;

            $upd = $db->prepare(
                "UPDATE attendance 
                 SET check_out_at = ?, duration_mins = ?, notes = ? 
                 WHERE id = ?"
            );
            $upd->execute([$checkoutUtc, $durationMins, $newNotes, $session['id']]);

            logActivity(
                $db,
                'admin',
                1,
                'auto_checkout',
                'attendance',
                $session['id'],
                "Auto checked out session #{$session['id']} for member #{$session['member_id']} at 9:00 PM IST ({$durationMins}m)"
            );

            $closedCount++;
        }

        return $closedCount;
    }

    /**
     * Record manual attendance by Administrator.
     * Allows admin to set attendance for members who forgot their device or faced technical issues.
     *
     * @param PDO $db
     * @param int $memberId
     * @param string $sessionDate  YYYY-MM-DD
     * @param string $checkInTime  HH:MM (in IST)
     * @param string|null $checkOutTime HH:MM (in IST) or null
     * @param string $reason
     * @param int $adminId
     * @return array
     */
    public static function markManualAttendance(
        PDO $db,
        int $memberId,
        string $sessionDate,
        string $checkInTime,
        ?string $checkOutTime,
        string $reason,
        int $adminId
    ): array
    {
        // 1. Validate Member
        $mStmt = $db->prepare("SELECT id, full_name, member_id FROM members WHERE id = ? AND is_active = 1");
        $mStmt->execute([$memberId]);
        $member = $mStmt->fetch();
        if (!$member) {
            return ['success' => false, 'message' => 'Selected member not found or is currently inactive.'];
        }

        // 2. Validate Date Format
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sessionDate)) {
            return ['success' => false, 'message' => 'Invalid session date format. Expected YYYY-MM-DD.'];
        }

        // 3. Build Check-In UTC
        $checkInIst = $sessionDate . ' ' . $checkInTime . (strlen($checkInTime) === 5 ? ':00' : '');
        $checkInUtc = toUTC($checkInIst);
        if (!$checkInUtc) {
            return ['success' => false, 'message' => 'Invalid check-in time format.'];
        }

        // 4. Build Check-Out UTC & Duration
        $checkOutUtc = null;
        $durationMins = null;

        if (!empty($checkOutTime)) {
            $checkOutIst = $sessionDate . ' ' . $checkOutTime . (strlen($checkOutTime) === 5 ? ':00' : '');
            $checkOutUtc = toUTC($checkOutIst);
            if (!$checkOutUtc) {
                return ['success' => false, 'message' => 'Invalid check-out time format.'];
            }

            if (strtotime($checkOutUtc) <= strtotime($checkInUtc)) {
                return ['success' => false, 'message' => 'Check-out time must be after check-in time.'];
            }

            $durationMins = minutesBetween($checkInUtc, $checkOutUtc);
        }

        $noteText = 'Manually recorded by Admin';
        if (!empty($reason)) {
            $noteText .= ': ' . $reason;
        }

        // 5. Check if session already exists for this member on this date (Single check-in per day rule)
        $existStmt = $db->prepare(
            "SELECT id FROM attendance WHERE member_id = ? AND session_date = ? LIMIT 1"
        );
        $existStmt->execute([$memberId, $sessionDate]);
        $existing = $existStmt->fetch();

        if ($existing) {
            // Update existing record
            $upd = $db->prepare(
                "UPDATE attendance 
                 SET check_in_at = ?, check_out_at = ?, duration_mins = ?, 
                     location_verified = 1, is_corrected = 1, notes = ? 
                 WHERE id = ?"
            );
            $upd->execute([$checkInUtc, $checkOutUtc, $durationMins, $noteText, $existing['id']]);
            $recordId = (int)$existing['id'];

            logActivity($db, 'admin', $adminId, 'manual_attendance_update', 'attendance', $recordId,
                "Updated manual attendance for {$member['full_name']} ({$member['member_id']}) on {$sessionDate}");

            return [
                'success' => true,
                'message' => "Attendance updated successfully for {$member['full_name']} ({$member['member_id']}) on {$sessionDate}."
            ];
        } else {
            // Insert new record
            $ins = $db->prepare(
                "INSERT INTO attendance (member_id, session_date, check_in_at, check_out_at, duration_mins, location_verified, is_corrected, notes)
                 VALUES (?, ?, ?, ?, ?, 1, 1, ?)"
            );
            $ins->execute([$memberId, $sessionDate, $checkInUtc, $checkOutUtc, $durationMins, $noteText]);
            $recordId = (int)$db->lastInsertId();

            logActivity($db, 'admin', $adminId, 'manual_attendance_create', 'attendance', $recordId,
                "Recorded manual attendance for {$member['full_name']} ({$member['member_id']}) on {$sessionDate}");

            return [
                'success' => true,
                'message' => "Manual attendance recorded successfully for {$member['full_name']} ({$member['member_id']}) on {$sessionDate}."
            ];
        }
    }
}

