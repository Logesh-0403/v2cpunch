<?php
/**
 * VibeTrack – Automatic 9:00 PM Check-Out Runner API
 * file: api/auto-checkout.php
 *
 * Can be called by cron, background schedulers, or admin dashboard.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/AttendanceEngine.php';

$db = getDB();
$closedCount = AttendanceEngine::autoCheckoutForgottenSessions($db);

jsonResponse(true, "Auto-checkout processed: {$closedCount} sessions closed at 9:00 PM.", [
    'closed_sessions' => $closedCount,
    'current_time_ist' => toIST(nowUTC(), 'h:i:s A'),
    'current_date_ist' => todayIST()
]);

