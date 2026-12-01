<?php
/**
 * VibeTrack – Member Dashboard Data API
 * file: api/dashboard-member.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/AttendanceEngine.php';

// Only logged in members can access
if (!isMember()) {
    jsonResponse(false, 'Unauthorized', [], 403);
}

$db = getDB();
// Automatically auto-checkout open sessions past 9:00 PM IST
AttendanceEngine::autoCheckoutForgottenSessions($db);

$memberId = (int) $_SESSION['user_id'];
$today = todayIST();

// 1. Check for Active / Ongoing Session Today
$stmt = $db->prepare(
    "SELECT * FROM attendance 
     WHERE member_id = ? AND session_date = ? AND check_out_at IS NULL 
     ORDER BY check_in_at DESC LIMIT 1"
);
$stmt->execute([$memberId, $today]);
$activeSession = $stmt->fetch();

$isWorking = !empty($activeSession);
$activeStartTimeIso = null;
if ($isWorking) {
    // Return ISO 8601 UTC string for JavaScript Date()
    $activeStartTimeIso = gmdate('Y-m-d\TH:i:s\Z', strtotime($activeSession['check_in_at'] . ' UTC'));
}

// 2. Today's Total Working Duration (mins)
$stmt = $db->prepare(
    "SELECT COALESCE(SUM(duration_mins), 0) FROM attendance 
     WHERE member_id = ? AND session_date = ? AND check_out_at IS NOT NULL"
);
$stmt->execute([$memberId, $today]);
$todayCompletedMins = (int) $stmt->fetchColumn();

// If currently working, add ongoing minutes
$todayOngoingMins = 0;
if ($isWorking) {
    $todayOngoingMins = minutesBetween($activeSession['check_in_at'], nowUTC());
}
$todayTotalMins = $todayCompletedMins + $todayOngoingMins;

// 3. Weekly Total Duration (Last 7 Days)
$sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));
$stmt = $db->prepare(
    "SELECT COALESCE(SUM(duration_mins), 0) FROM attendance 
     WHERE member_id = ? AND session_date BETWEEN ? AND ?"
);
$stmt->execute([$memberId, $sevenDaysAgo, $today]);
$weeklyMins = (int) $stmt->fetchColumn() + $todayOngoingMins;

// 4. Monthly Total Duration (Current Month)
$monthStart = date('Y-m-01');
$stmt = $db->prepare(
    "SELECT COALESCE(SUM(duration_mins), 0) FROM attendance 
     WHERE member_id = ? AND session_date BETWEEN ? AND ?"
);
$stmt->execute([$memberId, $monthStart, $today]);
$monthlyMins = (int) $stmt->fetchColumn() + $todayOngoingMins;

// 5. Recent Attendance Sessions (Last 5)
$stmt = $db->prepare(
    "SELECT * FROM attendance 
     WHERE member_id = ? 
     ORDER BY check_in_at DESC LIMIT 5"
);
$stmt->execute([$memberId]);
$recentSessionsRaw = $stmt->fetchAll();

$recentSessions = array_map(function($s) {
    return [
        'id'            => $s['id'],
        'date'          => toIST($s['check_in_at'], 'M d, Y'),
        'check_in'      => toIST($s['check_in_at'], 'h:i A'),
        'check_out'     => !empty($s['check_out_at']) ? toIST($s['check_out_at'], 'h:i A') : 'Working...',
        'duration'      => !empty($s['duration_mins']) ? formatDuration($s['duration_mins']) : 'In Progress',
        'is_active'     => empty($s['check_out_at']),
        'is_corrected'  => (bool) $s['is_corrected']
    ];
}, $recentSessionsRaw);

// 6. Latest Funny Comment Shown
$stmt = $db->prepare(
    "SELECT c.content, c.category, l.displayed_at 
     FROM comment_display_log l
     JOIN comments c ON c.id = l.comment_id
     WHERE l.member_id = ?
     ORDER BY l.displayed_at DESC LIMIT 1"
);
$stmt->execute([$memberId]);
$latestComment = $stmt->fetch();

jsonResponse(true, 'Member stats retrieved', [
    'is_working'             => $isWorking,
    'active_start_time_iso'  => $activeStartTimeIso,
    'active_check_in_ist'    => $isWorking ? toIST($activeSession['check_in_at'], 'h:i A') : null,
    'today_duration'         => formatDuration($todayTotalMins),
    'weekly_duration'        => formatDuration($weeklyMins),
    'monthly_duration'       => formatDuration($monthlyMins),
    'recent_sessions'        => $recentSessions,
    'latest_comment'         => $latestComment ? $latestComment['content'] : ''
]);

