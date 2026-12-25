<?php
/**
 * VibeTrack – Admin Dashboard Data API
 * file: api/dashboard-data.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/AttendanceEngine.php';

// Only admins can request this data
if (!isAdmin()) {
    jsonResponse(false, 'Unauthorized', [], 403);
}

$db = getDB();
// Automatically auto-checkout open sessions past 9:00 PM IST
AttendanceEngine::autoCheckoutForgottenSessions($db);

$today = todayIST(); // Current date in Asia/Kolkata (Y-m-d)

// 1. Total Members
$stmt = $db->query("SELECT COUNT(*) FROM members WHERE is_active = 1");
$totalMembers = (int) $stmt->fetchColumn();

// 2. Attendance Sessions for Today
$stmt = $db->prepare(
    "SELECT a.*, m.full_name, m.member_id AS m_code, m.avatar 
     FROM attendance a
     JOIN members m ON m.id = a.member_id
     WHERE a.session_date = ?
     ORDER BY a.check_in_at DESC"
);
$stmt->execute([$today]);
$todaySessions = $stmt->fetchAll();

// Count distinct members checked in today
$checkedInMemberIds = [];
$currentlyWorkingMembers = [];
$checkedOutMemberIds = [];
$totalDurationMins = 0;
$recentCheckIns = [];
$recentCheckOuts = [];

foreach ($todaySessions as $s) {
    $mId = $s['member_id'];
    $checkedInMemberIds[$mId] = true;

    // Check if currently working (check_out_at is NULL)
    if (empty($s['check_out_at'])) {
        $currentlyWorkingMembers[$mId] = [
            'member_id'    => $s['member_id'],
            'member_code'  => $s['m_code'],
            'full_name'    => $s['full_name'],
            'check_in_at'  => $s['check_in_at'],
            'check_in_ist' => toIST($s['check_in_at'], 'h:i A'),
            'duration_now' => minutesBetween($s['check_in_at'], nowUTC())
        ];
        $totalDurationMins += minutesBetween($s['check_in_at'], nowUTC());
    } else {
        $checkedOutMemberIds[$mId] = true;
        $totalDurationMins += (int) $s['duration_mins'];
    }

    if (count($recentCheckIns) < 5) {
        $recentCheckIns[] = [
            'full_name'   => $s['full_name'],
            'member_code' => $s['m_code'],
            'time'        => toIST($s['check_in_at'], 'h:i A'),
            'type'        => 'IN'
        ];
    }
    if (!empty($s['check_out_at']) && count($recentCheckOuts) < 5) {
        $recentCheckOuts[] = [
            'full_name'   => $s['full_name'],
            'member_code' => $s['m_code'],
            'time'        => toIST($s['check_out_at'], 'h:i A'),
            'duration'    => formatDuration($s['duration_mins']),
            'type'        => 'OUT'
        ];
    }
}

$membersCheckedInCount  = count($checkedInMemberIds);
$membersWorkingCount    = count($currentlyWorkingMembers);
$membersCheckedOutCount = max(0, $membersCheckedInCount - $membersWorkingCount);
$membersWithoutAttendance = max(0, $totalMembers - $membersCheckedInCount);

// 3. Weekly Attendance Trends (Past 7 Days)
$weeklyTrend = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $dayLabel = date('D (M d)', strtotime("-$i days"));
    
    $stmt = $db->prepare(
        "SELECT COUNT(DISTINCT member_id) as member_count, 
                COALESCE(SUM(duration_mins), 0) as total_mins
         FROM attendance 
         WHERE session_date = ?"
    );
    $stmt->execute([$d]);
    $row = $stmt->fetch();

    $weeklyTrend[] = [
        'date'         => $d,
        'label'        => $dayLabel,
        'members'      => (int) $row['member_count'],
        'hours'        => round(((int) $row['total_mins']) / 60, 1)
    ];
}

// 4. Individual Working Hours Ranking for Today
$stmt = $db->prepare(
    "SELECT m.member_id as m_code, m.full_name, COALESCE(SUM(a.duration_mins), 0) as total_mins
     FROM members m
     LEFT JOIN attendance a ON a.member_id = m.id AND a.session_date = ?
     WHERE m.is_active = 1
     GROUP BY m.id
     ORDER BY total_mins DESC
     LIMIT 5"
);
$stmt->execute([$today]);
$memberLeaderboard = $stmt->fetchAll();

jsonResponse(true, 'Dashboard stats retrieved', [
    'summary' => [
        'total_members'             => $totalMembers,
        'members_checked_in_today'  => $membersCheckedInCount,
        'members_currently_working' => $membersWorkingCount,
        'members_checked_out'       => $membersCheckedOutCount,
        'members_no_attendance'     => $membersWithoutAttendance,
        'total_working_hours_today' => formatDuration($totalDurationMins),
        'total_working_mins_today'  => $totalDurationMins,
    ],
    'currently_working'  => array_values($currentlyWorkingMembers),
    'recent_check_ins'   => $recentCheckIns,
    'recent_check_outs'  => $recentCheckOuts,
    'weekly_trend'       => $weeklyTrend,
    'leaderboard'        => $memberLeaderboard
]);

