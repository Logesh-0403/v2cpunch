<?php
/**
 * VibeTrack – Attendance Reports API
 * file: api/reports.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/ReportBuilder.php';

requireLogin();

$db = getDB();
$isAdmin = isAdmin();
$type = clean($_GET['type'] ?? 'daily');
$export = clean($_GET['export'] ?? '');
$targetMemberId = $isAdmin ? (isset($_GET['member_id']) && !empty($_GET['member_id']) ? (int) $_GET['member_id'] : null) : (int) $_SESSION['user_id'];

// ── Daily Report ─────────────────────────────────────────────────────────────
if ($type === 'daily') {
    $date = clean($_GET['date'] ?? todayIST());
    $data = ReportBuilder::getDailyReport($db, $date, $targetMemberId);

    if ($export === 'excel' && $isAdmin) {
        $headers = ['Member ID', 'Full Name', 'Check-In', 'Check-Out', 'Duration', 'Status'];
        $rows = array_map(fn($r) => [
            $r['member_code'], $r['full_name'], $r['check_in'], $r['check_out'], $r['duration'], $r['status']
        ], $data);
        ReportBuilder::exportToExcel("Daily Attendance Report - $date", $headers, $rows, "attendance_daily_{$date}.xlsx");
        exit;
    }

    if ($export === 'csv' && $isAdmin) {
        $headers = ['Member ID', 'Full Name', 'Check-In', 'Check-Out', 'Duration', 'Status'];
        $rows = array_map(fn($r) => [
            $r['member_code'], $r['full_name'], $r['check_in'], $r['check_out'], $r['duration'], $r['status']
        ], $data);
        ReportBuilder::exportToCsv("Daily Attendance Report - $date", $headers, $rows, "attendance_daily_{$date}.csv");
        exit;
    }

    if ($export === 'pdf' && $isAdmin) {
        $tableHtml = '<table><thead><tr><th>Member ID</th><th>Full Name</th><th>Check-In</th><th>Check-Out</th><th>Duration</th><th>Status</th></tr></thead><tbody>';
        foreach ($data as $r) {
            $tableHtml .= "<tr><td>{$r['member_code']}</td><td>{$r['full_name']}</td><td>{$r['check_in']}</td><td>{$r['check_out']}</td><td>{$r['duration']}</td><td>{$r['status']}</td></tr>";
        }
        $tableHtml .= '</tbody></table>';
        ReportBuilder::exportToPdf("Daily Attendance Report - $date", $tableHtml, "attendance_daily_{$date}.pdf");
        exit;
    }

    jsonResponse(true, 'Daily report data retrieved', $data);
}

// ── Monthly Report ──────────────────────────────────────────────────────────
if ($type === 'monthly') {
    $year = (int) ($_GET['year'] ?? date('Y'));
    $month = (int) ($_GET['month'] ?? date('m'));

    // Export Specific Matrix Format (Excel or CSV)
    if ($export === 'excel' && $isAdmin) {
        ReportBuilder::exportMonthlyMatrixToExcel($db, $year, $month, "V2C_Attendance_Matrix_{$year}_{$month}.xlsx");
        exit;
    }

    if ($export === 'csv' && $isAdmin) {
        ReportBuilder::exportMonthlyMatrixToCsv($db, $year, $month, "V2C_Attendance_Matrix_{$year}_{$month}.csv");
        exit;
    }

    $data = ReportBuilder::getMonthlyReport($db, $year, $month, $targetMemberId);
    $monthName = date('F Y', strtotime("$year-$month-01"));

    if ($export === 'pdf' && $isAdmin) {
        $tableHtml = '<table><thead><tr><th>Member ID</th><th>Full Name</th><th>Working Days</th><th>Present</th><th>Absent</th><th>Total Hours</th><th>Attendance %</th></tr></thead><tbody>';
        foreach ($data as $r) {
            $tableHtml .= "<tr><td>{$r['member_code']}</td><td>{$r['full_name']}</td><td>{$r['working_days']}</td><td>{$r['days_attended']}</td><td>{$r['absent_days']}</td><td>{$r['total_hours']}</td><td>{$r['attendance_pct']}</td></tr>";
        }
        $tableHtml .= '</tbody></table>';
        ReportBuilder::exportToPdf("Monthly Attendance Summary - $monthName", $tableHtml, "attendance_monthly_{$year}_{$month}.pdf");
        exit;
    }

    jsonResponse(true, 'Monthly report data retrieved', $data);
}

jsonResponse(false, 'Invalid report type requested.');
