<?php
/**
 * V2C Punch – Team Attendance Log & Manual Override
 * file: admin/attendance.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/AttendanceEngine.php';
requireAdmin();

$pageTitle = 'Attendance Records';
$activeNav = 'attendance.php';

$db = getDB();
$filterDate = clean($_GET['date'] ?? todayIST());
$flashMessage = '';
$flashType = 'success';
$adminId = (int)$_SESSION['user_id'];

// Handle POST actions (Manual Attendance, Edit, Clock Out, Delete, & Auto-Checkout Run)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = $_POST['action'] ?? '';

    // ── 1. Create or Overwrite Attendance Record ──────────────────────────────
    if ($action === 'manual_attendance') {
        $memberId     = (int)($_POST['member_id'] ?? 0);
        $sessionDate  = clean($_POST['session_date'] ?? todayIST());
        $entryMode    = clean($_POST['entry_mode'] ?? 'full'); // full, checkin_only, checkout_only
        $checkInTime  = clean($_POST['check_in_time'] ?? '13:00');
        $inProgress   = ($entryMode === 'checkin_only') || !empty($_POST['in_progress']);
        $checkOutTime = $inProgress ? null : clean($_POST['check_out_time'] ?? '');
        $reason       = clean($_POST['reason'] ?? 'Marked by Administrator');

        // If checkout only mode, look up existing open session
        if ($entryMode === 'checkout_only') {
            $openStmt = $db->prepare(
                "SELECT id, check_in_at FROM attendance 
                 WHERE member_id = ? AND session_date = ? AND check_out_at IS NULL LIMIT 1"
            );
            $openStmt->execute([$memberId, $sessionDate]);
            $openRec = $openStmt->fetch();

            if ($openRec) {
                $checkOutIst = $sessionDate . ' ' . $checkOutTime . (strlen($checkOutTime) === 5 ? ':00' : '');
                $checkOutUtc = toUTC($checkOutIst);

                if (!$checkOutUtc || strtotime($checkOutUtc) <= strtotime($openRec['check_in_at'])) {
                    $flashMessage = 'Check-out time must be later than check-in time (' . toIST($openRec['check_in_at'], 'h:i A') . ').';
                    $flashType = 'danger';
                } else {
                    $durationMins = minutesBetween($openRec['check_in_at'], $checkOutUtc);
                    $noteAppend = 'Admin clocked out: ' . ($reason ?: 'Manual Check-Out');
                    $finalNotes = $noteAppend;

                    $db->prepare(
                        "UPDATE attendance 
                         SET check_out_at = ?, duration_mins = ?, is_corrected = 1, 
                             notes = CONCAT(IFNULL(notes, ''), IF(notes IS NULL OR notes = '', '', ' | '), ?) 
                         WHERE id = ?"
                    )->execute([$checkOutUtc, $durationMins, $finalNotes, $openRec['id']]);

                    logActivity($db, 'admin', $adminId, 'attendance_manual_checkout', 'attendance', $openRec['id'],
                        "Admin clocked out member #{$memberId} on {$sessionDate}");

                    $flashMessage = "Member clocked out successfully at " . toIST($checkOutUtc, 'h:i A') . ".";
                    $flashType = 'success';
                    $filterDate = $sessionDate;
                }
            } else {
                // No open session exists: treat as full entry with default check-in
                $result = AttendanceEngine::markManualAttendance(
                    $db, $memberId, $sessionDate, $checkInTime, $checkOutTime ?: null, $reason, $adminId
                );
                $flashMessage = $result['message'];
                $flashType = $result['success'] ? 'success' : 'danger';
                $filterDate = $sessionDate;
            }
        } else {
            $result = AttendanceEngine::markManualAttendance(
                $db, $memberId, $sessionDate, $checkInTime, $checkOutTime ?: null, $reason, $adminId
            );
            $flashMessage = $result['message'];
            $flashType = $result['success'] ? 'success' : 'danger';
            $filterDate = $sessionDate;
        }

    // ── 2. Edit Existing Attendance Record ───────────────────────────────────
    } elseif ($action === 'edit_attendance') {
        $id           = (int)($_POST['record_id'] ?? 0);
        $sessionDate  = clean($_POST['session_date'] ?? '');
        $checkInTime  = clean($_POST['check_in_time'] ?? '');
        $inProgress   = !empty($_POST['in_progress']);
        $checkOutTime = $inProgress ? null : clean($_POST['check_out_time'] ?? '');
        $notes        = clean($_POST['notes'] ?? 'Updated manually by Administrator');

        $recStmt = $db->prepare(
            "SELECT a.*, m.full_name, m.member_id AS m_code 
             FROM attendance a 
             JOIN members m ON m.id = a.member_id 
             WHERE a.id = ? LIMIT 1"
        );
        $recStmt->execute([$id]);
        $rec = $recStmt->fetch();

        if (!$rec) {
            $flashMessage = 'Attendance record not found.';
            $flashType = 'danger';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sessionDate)) {
            $flashMessage = 'Invalid date format. Expected YYYY-MM-DD.';
            $flashType = 'danger';
        } else {
            $checkInIst = $sessionDate . ' ' . $checkInTime . (strlen($checkInTime) === 5 ? ':00' : '');
            $checkInUtc = toUTC($checkInIst);

            if (!$checkInUtc) {
                $flashMessage = 'Invalid check-in time format.';
                $flashType = 'danger';
            } else {
                $checkOutUtc = null;
                $durationMins = null;
                $isValid = true;

                if (!empty($checkOutTime)) {
                    $checkOutIst = $sessionDate . ' ' . $checkOutTime . (strlen($checkOutTime) === 5 ? ':00' : '');
                    $checkOutUtc = toUTC($checkOutIst);
                    if (!$checkOutUtc) {
                        $flashMessage = 'Invalid check-out time format.';
                        $flashType = 'danger';
                        $isValid = false;
                    } elseif (strtotime($checkOutUtc) <= strtotime($checkInUtc)) {
                        $flashMessage = 'Check-out time must be after check-in time (' . toIST($checkInUtc, 'h:i A') . ').';
                        $flashType = 'danger';
                        $isValid = false;
                    } else {
                        $durationMins = minutesBetween($checkInUtc, $checkOutUtc);
                    }
                }

                if ($isValid) {
                    $noteText = empty($notes) ? 'Updated manually by Admin' : $notes;
                    $upd = $db->prepare(
                        "UPDATE attendance 
                         SET session_date = ?, check_in_at = ?, check_out_at = ?, duration_mins = ?, 
                             is_corrected = 1, notes = ? 
                         WHERE id = ?"
                    );
                    $upd->execute([$sessionDate, $checkInUtc, $checkOutUtc, $durationMins, $noteText, $id]);

                    logActivity($db, 'admin', $adminId, 'attendance_manual_edit', 'attendance', $id,
                        "Admin edited attendance #{$id} for {$rec['full_name']} ({$rec['m_code']}) on {$sessionDate}");

                    $flashMessage = "Attendance record for {$rec['full_name']} ({$rec['m_code']}) updated successfully.";
                    $flashType = 'success';
                    $filterDate = $sessionDate;
                }
            }
        }

    // ── 3. Quick Check-Out for Active Session ─────────────────────────────────
    } elseif ($action === 'quick_checkout') {
        $id           = (int)($_POST['record_id'] ?? 0);
        $checkOutTime = clean($_POST['check_out_time'] ?? '');
        $reason       = clean($_POST['reason'] ?? 'Admin manual checkout');

        $recStmt = $db->prepare(
            "SELECT a.*, m.full_name, m.member_id AS m_code 
             FROM attendance a 
             JOIN members m ON m.id = a.member_id 
             WHERE a.id = ? AND a.check_out_at IS NULL LIMIT 1"
        );
        $recStmt->execute([$id]);
        $rec = $recStmt->fetch();

        if (!$rec) {
            $flashMessage = 'Active attendance session not found or member has already checked out.';
            $flashType = 'warning';
        } else {
            $sessionDate = $rec['session_date'];
            if (!empty($checkOutTime)) {
                $checkOutIst = $sessionDate . ' ' . $checkOutTime . (strlen($checkOutTime) === 5 ? ':00' : '');
                $checkOutUtc = toUTC($checkOutIst);
            } else {
                $checkOutUtc = nowUTC();
            }

            if (!$checkOutUtc || strtotime($checkOutUtc) <= strtotime($rec['check_in_at'])) {
                $flashMessage = 'Check-out time must be later than check-in time (' . toIST($rec['check_in_at'], 'h:i A') . ').';
                $flashType = 'danger';
            } else {
                $durationMins = minutesBetween($rec['check_in_at'], $checkOutUtc);
                $noteAppend = 'Admin clocked out: ' . ($reason ?: 'Manual Check-Out');
                $finalNotes = !empty($rec['notes']) ? ($rec['notes'] . ' | ' . $noteAppend) : $noteAppend;

                $upd = $db->prepare(
                    "UPDATE attendance 
                     SET check_out_at = ?, duration_mins = ?, is_corrected = 1, notes = ? 
                     WHERE id = ?"
                );
                $upd->execute([$checkOutUtc, $durationMins, $finalNotes, $id]);

                logActivity($db, 'admin', $adminId, 'attendance_quick_checkout', 'attendance', $id,
                    "Admin clocked out {$rec['full_name']} ({$rec['m_code']}) at " . toIST($checkOutUtc, 'h:i A'));

                $flashMessage = "Clocked out {$rec['full_name']} at " . toIST($checkOutUtc, 'h:i A') . " (Duration: " . formatDuration($durationMins) . ").";
                $flashType = 'success';
                $filterDate = $sessionDate;
            }
        }

    // ── 4. Delete Attendance Record ──────────────────────────────────────────
    } elseif ($action === 'delete_attendance') {
        $id           = (int)($_POST['record_id'] ?? 0);
        $deleteReason = clean($_POST['delete_reason'] ?? 'Admin deletion');

        $recStmt = $db->prepare(
            "SELECT a.*, m.full_name, m.member_id AS m_code 
             FROM attendance a 
             JOIN members m ON m.id = a.member_id 
             WHERE a.id = ? LIMIT 1"
        );
        $recStmt->execute([$id]);
        $rec = $recStmt->fetch();

        if (!$rec) {
            $flashMessage = 'Attendance record not found.';
            $flashType = 'danger';
        } else {
            $del = $db->prepare("DELETE FROM attendance WHERE id = ?");
            $del->execute([$id]);

            logActivity($db, 'admin', $adminId, 'attendance_delete', 'attendance', $id,
                "Deleted attendance for {$rec['full_name']} ({$rec['m_code']}) on {$rec['session_date']}. Reason: {$deleteReason}");

            $flashMessage = "Attendance record for {$rec['full_name']} on {$rec['session_date']} has been removed.";
            $flashType = 'info';
            $filterDate = $rec['session_date'];
        }

    // ── 5. Run Auto-Checkout at 9 PM ──────────────────────────────────────────
    } elseif ($action === 'run_auto_checkout') {
        $closed = AttendanceEngine::autoCheckoutForgottenSessions($db);
        $flashMessage = "Auto-checkout processed: {$closed} unclosed session(s) closed at 9:00 PM IST.";
        $flashType = 'info';

    // ── 6. Bulk Manual Clock In for Selected Members ──────────────────────────
    } elseif ($action === 'bulk_manual_clock_in') {
        $memberIds    = $_POST['member_ids'] ?? [];
        $sessionDate  = clean($_POST['session_date'] ?? todayIST());
        $entryMode    = clean($_POST['bulk_entry_mode'] ?? 'checkin_only');
        $timingMode   = clean($_POST['bulk_timing_mode'] ?? 'same'); // same | separate
        $checkInTime  = clean($_POST['check_in_time'] ?? '');
        $checkOutTime = ($entryMode === 'full') ? clean($_POST['check_out_time'] ?? '') : null;
        $perMemberIn  = is_array($_POST['member_check_in'] ?? null) ? $_POST['member_check_in'] : [];
        $perMemberOut = is_array($_POST['member_check_out'] ?? null) ? $_POST['member_check_out'] : [];
        $skipExisting = !empty($_POST['skip_existing']);
        $reason       = clean($_POST['reason'] ?? 'Bulk manual clock in by Administrator');
        if ($reason === '') {
            $reason = 'Bulk manual clock in by Administrator';
        }

        if (!is_array($memberIds)) {
            $memberIds = [];
        }
        $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), fn($id) => $id > 0)));

        if (empty($memberIds)) {
            $flashMessage = 'Please select at least one team member for bulk manual clock in.';
            $flashType = 'warning';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sessionDate)) {
            $flashMessage = 'Invalid attendance date format.';
            $flashType = 'danger';
        } elseif ($timingMode === 'same' && $checkInTime === '') {
            $flashMessage = 'Please provide a check-in time.';
            $flashType = 'danger';
        } else {
            $existingIds = [];
            if ($skipExisting) {
                $exStmt = $db->prepare("SELECT DISTINCT member_id FROM attendance WHERE session_date = ?");
                $exStmt->execute([$sessionDate]);
                $existingIds = array_flip(array_map('intval', $exStmt->fetchAll(PDO::FETCH_COLUMN)));
            }

            $savedCount = 0;
            $skippedCount = 0;
            $failedMessages = [];

            foreach ($memberIds as $mId) {
                if ($skipExisting && isset($existingIds[$mId])) {
                    $skippedCount++;
                    continue;
                }

                $mCheckIn = $checkInTime;
                $mCheckOut = $checkOutTime;
                if ($timingMode === 'separate') {
                    $mCheckIn = clean((string)($perMemberIn[$mId] ?? $checkInTime));
                    $mCheckOut = ($entryMode === 'full')
                        ? clean((string)($perMemberOut[$mId] ?? ($checkOutTime ?? '')))
                        : null;
                }

                if ($mCheckIn === '') {
                    $failedMessages[] = "Missing check-in time for member #{$mId}.";
                    continue;
                }

                $res = AttendanceEngine::markManualAttendance(
                    $db,
                    $mId,
                    $sessionDate,
                    $mCheckIn,
                    $mCheckOut ?: null,
                    $reason,
                    $adminId
                );
                if ($res['success']) {
                    $savedCount++;
                } else {
                    $failedMessages[] = $res['message'];
                }
            }

            if ($savedCount > 0) {
                logActivity(
                    $db,
                    'admin',
                    $adminId,
                    'attendance_bulk_clock_in',
                    'attendance',
                    null,
                    "Bulk manual clock-in ({$timingMode} timing) on {$sessionDate}: {$savedCount} recorded, {$skippedCount} skipped"
                );
            }

            $parts = ["{$savedCount} member(s) clocked in"];
            if ($skippedCount > 0) {
                $parts[] = "{$skippedCount} skipped (already marked)";
            }
            if (!empty($failedMessages)) {
                $parts[] = count($failedMessages) . ' failed (' . $failedMessages[0] . ')';
            }

            $flashMessage = 'Bulk manual clock-in complete: ' . implode(', ', $parts) . '.';
            $flashType = ($savedCount > 0 && empty($failedMessages)) ? 'success' : ($savedCount > 0 ? 'warning' : 'danger');
            $filterDate = $sessionDate;
        }
    }
}

// Ensure 9:00 PM auto-checkout applies on load
AttendanceEngine::autoCheckoutForgottenSessions($db);

// Fetch sessions for selected date
$stmt = $db->prepare(
    "SELECT a.*, m.member_id AS m_code, m.full_name, m.role 
     FROM attendance a
     JOIN members m ON m.id = a.member_id
     WHERE a.session_date = ?
     ORDER BY a.check_in_at DESC"
);
$stmt->execute([$filterDate]);
$sessions = $stmt->fetchAll();

// Count stats for this date
$totalSessions = count($sessions);
$workingCount  = 0;
$completedCount = 0;
$markedMemberIds = [];
foreach ($sessions as $s) {
    $markedMemberIds[(int)$s['member_id']] = true;
    if (empty($s['check_out_at'])) {
        $workingCount++;
    } else {
        $completedCount++;
    }
}

// Fetch active members list for manual attendance modal
$membersStmt = $db->query(
    "SELECT id, member_id, full_name, role 
     FROM members 
     WHERE is_active = 1 
     ORDER BY full_name ASC"
);
$activeMembers = $membersStmt->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header & Actions -->
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Attendance Records</h2>
    <p class="text-muted m-0">Audit, edit, check in or check out team members manually, and review auto 9:00 PM checkouts.</p>
  </div>

  <div class="d-flex flex-wrap align-items-center gap-2">
    <!-- Bulk Manual Clock In Button -->
    <button type="button" class="btn btn-lime-vt text-nowrap" data-bs-toggle="modal" data-bs-target="#bulkClockInModal">
      <i data-lucide="users"></i>
      <span>Bulk Manual Clock In</span>
    </button>

    <!-- Manual Clock In / Attendance Button -->
    <button type="button" class="btn btn-primary-vt text-nowrap" data-bs-toggle="modal" data-bs-target="#manualAttendanceModal">
      <i data-lucide="user-plus"></i>
      <span>Manual Clock In / Override</span>
    </button>

    <!-- Run 9 PM Auto-Checkout Form -->
    <form method="POST" class="d-inline">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="run_auto_checkout">
      <button type="submit" class="btn btn-outline-secondary text-nowrap" title="Check out any open sessions past 9:00 PM">
        <i data-lucide="clock"></i>
        <span>Run 9 PM Auto-Checkout</span>
      </button>
    </form>

    <!-- Date Filter Form -->
    <form method="GET" class="d-inline-flex align-items-center">
      <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($filterDate) ?>" onchange="this.form.submit()">
    </form>
  </div>
</div>

<?php if (!empty($flashMessage)): ?>
  <div class="alert alert-<?= $flashType ?> alert-dismissible fade show shadow-sm" role="alert">
    <?= htmlspecialchars($flashMessage) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<!-- Summary Metric Cards (Unified KPI Theme) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="calendar" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Sessions</div>
        <div class="kpi-card-value"><?= $totalSessions ?></div>
        <div class="kpi-card-sub">Recorded sessions</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="radio" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Checked In</div>
        <div class="kpi-card-value text-success"><?= $workingCount ?></div>
        <div class="kpi-card-sub">Currently working</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="check-circle-2" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Checked Out</div>
        <div class="kpi-card-value"><?= $completedCount ?></div>
        <div class="kpi-card-sub">Completed today</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Selected Date</div>
        <div class="kpi-card-value" style="font-size: 1.15rem;"><?= date('M j, Y', strtotime($filterDate)) ?></div>
        <div class="kpi-card-sub"><?= date('l', strtotime($filterDate)) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="card-vt">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
      <h5 class="mb-0">Sessions on <?= date('l, F j, Y', strtotime($filterDate)) ?></h5>
      <span class="badge bg-light text-dark border"><?= $totalSessions ?> sessions recorded</span>
    </div>

    <!-- Sorting and Search Bar -->
    <div class="d-flex flex-column flex-md-row align-items-md-center gap-2">
      <div class="input-group input-group-sm" style="max-width: 240px;">
        <span class="input-group-text bg-light border-end-0 text-muted"><i data-lucide="search" style="width: 14px; height: 14px;"></i></span>
        <input type="text" class="form-control border-start-0 ps-0 table-search-input" data-table="#attendanceTable" placeholder="Filter attendance...">
      </div>
      <div class="d-flex align-items-center gap-1">
        <label class="text-muted text-nowrap mb-0" style="font-size: 0.8rem;"><i data-lucide="arrow-up-down" style="width: 12px; height: 12px;"></i> Sort:</label>
        <select class="form-select form-select-sm table-sort-select" data-table="#attendanceTable" style="min-width: 180px;">
          <option value="1:desc:num">Latest Check-In First</option>
          <option value="1:asc:num">Earliest Check-In First</option>
          <option value="0:asc:str">Member Name (A to Z)</option>
          <option value="0:desc:str">Member Name (Z to A)</option>
          <option value="3:desc:num">Longest Duration</option>
          <option value="5:asc:str">Status</option>
        </select>
      </div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-sortable align-middle" id="attendanceTable">
      <thead>
        <tr>
          <th class="sortable" data-sort-type="str">Member</th>
          <th class="sortable" data-sort-type="num">Check-In (IST)</th>
          <th class="sortable" data-sort-type="num">Check-Out (IST)</th>
          <th class="sortable" data-sort-type="num">Duration</th>
          <th>Office Proximity</th>
          <th class="sortable" data-sort-type="str">Status</th>
          <th class="text-end" style="min-width: 140px;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($sessions)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No attendance sessions recorded on this date.</td></tr>
        <?php else: ?>
          <?php foreach ($sessions as $s): ?>
            <?php
              $isAutoCheckout = (strpos($s['notes'] ?? '', 'Auto checked out at 9:00 PM') !== false);
              $isManual = (strpos($s['notes'] ?? '', 'Manually recorded by Admin') !== false || strpos($s['notes'] ?? '', 'Updated manually by Admin') !== false);
              $isWorking = empty($s['check_out_at']);
              $checkInIst = toIST($s['check_in_at'], 'H:i');
              $checkOutIst = !empty($s['check_out_at']) ? toIST($s['check_out_at'], 'H:i') : '';
            ?>
            <tr>
              <td>
                <div class="fw-semibold text-dark"><?= htmlspecialchars($s['full_name']) ?></div>
                <small class="text-muted"><?= htmlspecialchars($s['m_code']) ?></small>
              </td>
              <td><span class="text-success fw-medium"><?= toIST($s['check_in_at'], 'h:i:s A') ?></span></td>
              <td>
                <?php if (!$isWorking): ?>
                  <span class="text-muted"><?= toIST($s['check_out_at'], 'h:i:s A') ?></span>
                  <?php if ($isAutoCheckout): ?>
                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-1" title="Forgot to scan: Automatically checked out at 9:00 PM">
                      <i data-lucide="clock" style="width: 10px; height: 10px;"></i> Auto-9PM
                    </span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle"><i data-lucide="radio" style="width: 12px; height: 12px;"></i> Checked In</span>
                <?php endif; ?>
              </td>
              <td><span class="fw-bold text-dark"><?= formatDuration($s['duration_mins']) ?></span></td>
              <td>
                <?php if (!empty($s['location_verified']) && !empty($s['location_distance_m'])): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle text-nowrap" title="GPS verified within office radius">
                    <i data-lucide="map-pin" style="width: 12px; height: 12px;"></i> <?= (int)$s['location_distance_m'] ?>m away
                  </span>
                <?php elseif ($isManual): ?>
                  <span class="badge bg-info-subtle text-info border border-info-subtle text-nowrap" title="Admin verified presence">
                    <i data-lucide="shield-check" style="width: 12px; height: 12px;"></i> Admin Verified
                  </span>
                <?php elseif ($s['is_corrected']): ?>
                  <span class="badge bg-warning-subtle text-warning border border-warning-subtle text-nowrap">
                    <i data-lucide="shield" style="width: 12px; height: 12px;"></i> Exemption
                  </span>
                <?php else: ?>
                  <span class="text-muted" style="font-size: 0.8rem;">—</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($isWorking): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold px-2 py-1"><i data-lucide="log-in" style="width: 12px; height: 12px;" class="me-1"></i>Checked In</span>
                <?php else: ?>
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold px-2 py-1"><i data-lucide="log-out" style="width: 12px; height: 12px;" class="me-1"></i>Checked Out</span>
                <?php endif; ?>
                <?php if ($s['is_corrected']): ?>
                  <span class="badge bg-purple-subtle text-purple border ms-1" style="font-size:0.7rem;" title="Admin Manual Entry / Adjustment">Override</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <div class="btn-group btn-group-sm">
                  <?php if ($isWorking): ?>
                    <!-- Quick Check Out Button -->
                    <button type="button" class="btn btn-outline-warning btn-checkout-attendance"
                      data-id="<?= $s['id'] ?>"
                      data-member-name="<?= htmlspecialchars($s['full_name']) ?>"
                      data-member-code="<?= htmlspecialchars($s['m_code']) ?>"
                      data-check-in="<?= toIST($s['check_in_at'], 'h:i A') ?>"
                      title="Check Out this Member Now">
                      <i data-lucide="log-out" style="width: 13px; height: 13px;"></i> Check Out
                    </button>
                  <?php endif; ?>

                  <!-- Edit Record Button -->
                  <button type="button" class="btn btn-outline-primary btn-edit-attendance"
                    data-id="<?= $s['id'] ?>"
                    data-member-name="<?= htmlspecialchars($s['full_name']) ?>"
                    data-member-code="<?= htmlspecialchars($s['m_code']) ?>"
                    data-date="<?= $s['session_date'] ?>"
                    data-check-in="<?= $checkInIst ?>"
                    data-check-out="<?= $checkOutIst ?>"
                    data-in-progress="<?= $isWorking ? '1' : '0' ?>"
                    data-notes="<?= htmlspecialchars($s['notes'] ?? '') ?>"
                    title="Edit Check-In, Check-Out, or Notes">
                    <i data-lucide="edit-3" style="width: 13px; height: 13px;"></i> Edit
                  </button>

                  <!-- Delete Record Button -->
                  <button type="button" class="btn btn-outline-danger btn-delete-attendance"
                    data-id="<?= $s['id'] ?>"
                    data-member-name="<?= htmlspecialchars($s['full_name']) ?>"
                    data-member-code="<?= htmlspecialchars($s['m_code']) ?>"
                    data-date="<?= date('M j, Y', strtotime($s['session_date'])) ?>"
                    title="Delete Attendance Record">
                    <i data-lucide="trash-2" style="width: 13px; height: 13px;"></i>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 0: Bulk Manual Clock In (Select Multiple Members)
     ══════════════════════════════════════════════════════════════════════════ -->
<style>
  #bulkClockInModal .bulk-seg-group {
    display: flex;
    background: #F1F5F9;
    border: 1px solid #E2E8F0;
    border-radius: 10px;
    padding: 3px;
    gap: 3px;
  }
  #bulkClockInModal .bulk-seg-group .btn {
    flex: 1 1 0;
    border: none !important;
    border-radius: 7px !important;
    font-size: 0.8rem;
    font-weight: 600;
    padding: 0.4rem 0.65rem;
    color: #475569;
    background: transparent;
    transition: all 0.15s ease;
  }
  #bulkClockInModal .bulk-seg-group .btn-check:checked + .btn {
    background: #13264A;
    color: #FFFFFF;
    box-shadow: 0 2px 6px rgba(19, 38, 74, 0.2);
  }
  #bulkClockInModal .bulk-members-table th {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #64748B;
    background: #F8FAFC;
    border-bottom: 1px solid #E2E8F0;
    padding: 0.5rem 0.65rem;
  }
  #bulkClockInModal .bulk-members-table td {
    padding: 0.5rem 0.65rem;
    border-bottom: 1px solid #F1F5F9;
    vertical-align: middle;
  }
  #bulkClockInModal .bulk-members-table tr:last-child td {
    border-bottom: none;
  }
</style>
<div class="modal fade" id="bulkClockInModal" tabindex="-1" aria-labelledby="bulkClockInModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
      <div class="modal-header p-3 px-4 border-0" style="background: #13264A;">
        <h5 class="modal-title fw-bold text-white d-flex align-items-center gap-2 m-0" id="bulkClockInModalLabel">
          <i data-lucide="users" style="width: 19px; height: 19px; color: #B6E600;"></i>
          <span>Bulk Manual Clock In</span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST" id="bulkClockInForm">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="bulk_manual_clock_in">

        <div class="modal-body p-4">
          <!-- Row 1: Date & Time Inputs (Balanced Grid) -->
          <div class="row g-3 mb-3">
            <div class="col-12 col-sm-6" id="bulkDateCol">
              <label class="form-label fw-semibold small text-dark mb-1">Attendance Date <span class="text-danger">*</span></label>
              <input type="date" name="session_date" class="form-control" value="<?= htmlspecialchars($filterDate) ?>" required>
            </div>
            <div class="col-12 col-sm-6" id="bulkGlobalCheckInWrap">
              <label class="form-label fw-semibold small text-dark mb-1" id="bulkGlobalCheckInLabel">Check-In Time (IST) <span class="text-danger">*</span></label>
              <input type="time" name="check_in_time" id="bulkCheckInTime" class="form-control" value="<?= toIST(nowUTC(), 'H:i') ?>" required>
            </div>
            <div class="col-12 col-sm-4" id="bulkCheckOutWrap" style="display: none;">
              <label class="form-label fw-semibold small text-dark mb-1" id="bulkGlobalCheckOutLabel">Check-Out Time (IST)</label>
              <input type="time" name="check_out_time" id="bulkCheckOutTime" class="form-control" value="21:00">
            </div>
          </div>

          <!-- Row 2: Entry Mode & Timing Option (Clean 2-Column Segmented Controls) -->
          <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold small text-muted mb-1">Entry Mode</label>
              <div class="bulk-seg-group" role="group" aria-label="Entry Mode">
                <input type="radio" class="btn-check" name="bulk_entry_mode" id="bulkModeCheckIn" value="checkin_only" checked autocomplete="off">
                <label class="btn" for="bulkModeCheckIn">Check In Only</label>

                <input type="radio" class="btn-check" name="bulk_entry_mode" id="bulkModeFull" value="full" autocomplete="off">
                <label class="btn" for="bulkModeFull">Full Shift (In &amp; Out)</label>
              </div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold small text-muted mb-1">Timing Option</label>
              <div class="bulk-seg-group" role="group" aria-label="Timing Option">
                <input type="radio" class="btn-check" name="bulk_timing_mode" id="bulkTimingSame" value="same" checked autocomplete="off">
                <label class="btn" for="bulkTimingSame">Same Timing</label>

                <input type="radio" class="btn-check" name="bulk_timing_mode" id="bulkTimingSeparate" value="separate" autocomplete="off">
                <label class="btn" for="bulkTimingSeparate">Separate Time Each</label>
              </div>
            </div>
          </div>

          <!-- Row 3: Member Selection Table -->
          <div class="border rounded-3 bg-light p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
              <div class="d-flex align-items-center gap-2">
                <span class="fw-bold text-dark small">Team Members</span>
                <span class="badge rounded-pill" style="background: #13264A; color: #FFFFFF;" id="bulkSelectedCount">0 selected</span>
              </div>
              <div class="d-flex flex-wrap align-items-center gap-1">
                <button type="button" class="btn btn-sm btn-light border py-1 px-2 d-none" id="btnBulkApplyTopTime" style="font-size: 0.76rem;">Apply Default Time</button>
                <button type="button" class="btn btn-sm btn-light border py-1 px-2" id="btnBulkSelectUnmarked" style="font-size: 0.76rem;">Unmarked</button>
                <button type="button" class="btn btn-sm btn-light border py-1 px-2" id="btnBulkSelectAll" style="font-size: 0.76rem;">All</button>
                <button type="button" class="btn btn-sm btn-light border py-1 px-2" id="btnBulkClear" style="font-size: 0.76rem;">Clear</button>
              </div>
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-2">
              <div class="input-group input-group-sm flex-grow-1">
                <span class="input-group-text bg-white border-end-0 text-muted"><i data-lucide="search" style="width: 14px; height: 14px;"></i></span>
                <input type="text" id="bulkMemberSearch" class="form-control border-start-0 ps-0" placeholder="Search member by name, ID, or role...">
              </div>
              <div class="form-check m-0 text-nowrap">
                <input class="form-check-input" type="checkbox" name="skip_existing" value="1" id="bulkSkipExisting" checked>
                <label class="form-check-label small text-muted" for="bulkSkipExisting">Skip already marked</label>
              </div>
            </div>

            <div class="bg-white border rounded-3 overflow-auto" style="max-height: 250px;" id="bulkMembersList">
              <?php $defaultBulkIn = toIST(nowUTC(), 'H:i'); ?>
              <table class="table table-hover align-middle mb-0 bulk-members-table">
                <thead class="sticky-top">
                  <tr>
                    <th style="width: 36px;"></th>
                    <th>Member</th>
                    <th class="bulk-sep-col d-none" style="width: 132px;">Check-In</th>
                    <th class="bulk-sep-out-col d-none" style="width: 132px;">Check-Out</th>
                    <th class="text-end" style="width: 96px;">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($activeMembers as $m): ?>
                    <?php $isMarked = !empty($markedMemberIds[(int)$m['id']]); ?>
                    <tr class="bulk-member-item"
                        data-search="<?= htmlspecialchars(strtolower($m['full_name'] . ' ' . $m['member_id'] . ' ' . $m['role'])) ?>"
                        data-marked="<?= $isMarked ? '1' : '0' ?>">
                      <td>
                        <input class="form-check-input bulk-member-checkbox m-0" type="checkbox" name="member_ids[]" value="<?= $m['id'] ?>" id="bulkCb<?= $m['id'] ?>">
                      </td>
                      <td>
                        <label for="bulkCb<?= $m['id'] ?>" class="d-block m-0" style="cursor: pointer;">
                          <span class="fw-semibold text-dark d-block lh-sm" style="font-size: 0.87rem;"><?= htmlspecialchars($m['full_name']) ?></span>
                          <small class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($m['member_id']) ?> &middot; <?= htmlspecialchars($m['role']) ?></small>
                        </label>
                      </td>
                      <td class="bulk-sep-col d-none">
                        <input type="time"
                               name="member_check_in[<?= $m['id'] ?>]"
                               class="form-control form-control-sm bulk-member-in-time"
                               value="<?= htmlspecialchars($defaultBulkIn) ?>">
                      </td>
                      <td class="bulk-sep-out-col d-none">
                        <input type="time"
                               name="member_check_out[<?= $m['id'] ?>]"
                               class="form-control form-control-sm bulk-member-out-time"
                               value="21:00">
                      </td>
                      <td class="text-end">
                        <?php if ($isMarked): ?>
                          <span class="badge bg-success-subtle text-success border border-success-subtle">Marked</span>
                        <?php else: ?>
                          <span class="badge bg-light text-secondary border">Not Marked</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Row 4: Note -->
          <div>
            <label class="form-label fw-semibold small text-dark mb-1">Note</label>
            <input type="text" name="reason" class="form-control" value="Bulk manual clock in by Administrator" placeholder="Optional note">
          </div>
        </div>

        <div class="modal-footer bg-light border-top p-3 px-4">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt" id="btnBulkSubmit">
            <i data-lucide="check-circle" class="me-1"></i> Clock In Selected Members
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 1: Admin Manual Attendance Entry / Clock In / Out
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="manualAttendanceModal" tabindex="-1" aria-labelledby="manualAttendanceModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
      <div class="modal-header bg-primary text-white p-3">
        <h5 class="modal-title fw-bold" id="manualAttendanceModalLabel">
          <i data-lucide="user-plus" class="me-1"></i> Manual Clock In / Attendance Entry
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="manual_attendance">

        <div class="modal-body p-4">
          <p class="text-muted small mb-3">
            Clock in or out any team member manually, or enter full shifts for members who forgot their device, had GPS/camera glitches, or need adjustments.
          </p>

          <!-- Entry Mode Selector -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Entry Type</label>
            <div class="btn-group w-100" role="group">
              <input type="radio" class="btn-check" name="entry_mode" id="modeFull" value="full" checked autocomplete="off">
              <label class="btn btn-outline-primary btn-sm" for="modeFull">
                <i data-lucide="calendar-check" style="width:13px;height:13px;"></i> Full Shift (In &amp; Out)
              </label>

              <input type="radio" class="btn-check" name="entry_mode" id="modeCheckIn" value="checkin_only" autocomplete="off">
              <label class="btn btn-outline-primary btn-sm" for="modeCheckIn">
                <i data-lucide="log-in" style="width:13px;height:13px;"></i> Check In (Status: Checked In)
              </label>

              <input type="radio" class="btn-check" name="entry_mode" id="modeCheckOut" value="checkout_only" autocomplete="off">
              <label class="btn btn-outline-primary btn-sm" for="modeCheckOut">
                <i data-lucide="log-out" style="width:13px;height:13px;"></i> Check Out (Status: Checked Out)
              </label>
            </div>
          </div>

          <!-- Select Member -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Select Team Member <span class="text-danger">*</span></label>
            <select name="member_id" class="form-select" required>
              <option value="">-- Choose Member --</option>
              <?php foreach ($activeMembers as $m): ?>
                <option value="<?= $m['id'] ?>">
                  <?= htmlspecialchars($m['full_name']) ?> (<?= htmlspecialchars($m['member_id']) ?>) - <?= htmlspecialchars($m['role']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Session Date -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Attendance Date <span class="text-danger">*</span></label>
            <input type="date" name="session_date" class="form-control" value="<?= htmlspecialchars($filterDate) ?>" required>
            <div class="form-text">Single daily check-in rule applies. If attendance exists on this date, it will be updated.</div>
          </div>

          <!-- Times (IST) -->
          <div class="row g-2 mb-3">
            <div class="col-6" id="wrapCheckInTime">
              <label class="form-label fw-semibold">Check-In Time (IST) <span class="text-danger">*</span></label>
              <input type="time" name="check_in_time" id="inputCheckInTime" class="form-control" value="13:00" required>
            </div>
            <div class="col-6" id="wrapCheckOutTime">
              <label class="form-label fw-semibold">Check-Out Time (IST)</label>
              <input type="time" name="check_out_time" id="inputCheckOutTime" class="form-control" value="21:00">
            </div>
          </div>

          <!-- In-Progress Toggle -->
          <div class="form-check mb-3" id="wrapInProgressCheck">
            <input class="form-check-input" type="checkbox" name="in_progress" value="1" id="inProgressCheck">
            <label class="form-check-label small" for="inProgressCheck">
              Still working / leave check-out empty (In Progress)
            </label>
          </div>

          <!-- Reason / Notes -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Reason / Audit Note <span class="text-danger">*</span></label>
            <textarea name="reason" class="form-control" rows="2" placeholder="e.g. Admin verified presence, camera glitch, device battery empty" required>Marked by Administrator</textarea>
          </div>
        </div>

        <div class="modal-footer bg-light border-0 p-3">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">
            <i data-lucide="check-circle" class="me-1"></i> Save Attendance Record
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 2: Edit Existing Attendance Record
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editAttendanceModal" tabindex="-1" aria-labelledby="editAttendanceModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
      <div class="modal-header bg-dark text-white p-3">
        <h5 class="modal-title fw-bold" id="editAttendanceModalLabel">
          <i data-lucide="edit-3" class="me-1"></i> Edit Attendance Record
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="edit_attendance">
        <input type="hidden" name="record_id" id="editRecordId" value="">

        <div class="modal-body p-4">
          <!-- Member Info Display -->
          <div class="alert alert-light border d-flex align-items-center gap-2 mb-3">
            <div class="p-2 rounded bg-primary-subtle text-primary">
              <i data-lucide="user" style="width:18px;height:18px;"></i>
            </div>
            <div>
              <div class="fw-bold text-dark" id="editMemberDisplay">Loading...</div>
              <small class="text-muted">Editing attendance log details</small>
            </div>
          </div>

          <!-- Session Date -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Attendance Date <span class="text-danger">*</span></label>
            <input type="date" name="session_date" id="editSessionDate" class="form-control" required>
          </div>

          <!-- Times (IST) -->
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label fw-semibold">Check-In Time (IST) <span class="text-danger">*</span></label>
              <input type="time" name="check_in_time" id="editCheckInTime" class="form-control" required>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Check-Out Time (IST)</label>
              <input type="time" name="check_out_time" id="editCheckOutTime" class="form-control">
            </div>
          </div>

          <!-- In-Progress Toggle -->
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="in_progress" value="1" id="editInProgressCheck">
            <label class="form-check-label small" for="editInProgressCheck">
              Still working / leave check-out empty (In Progress)
            </label>
          </div>

          <!-- Reason / Notes -->
          <div class="mb-3">
            <label class="form-label fw-semibold">Audit Notes / Reason <span class="text-danger">*</span></label>
            <textarea name="notes" id="editNotes" class="form-control" rows="2" placeholder="Explain the modification for administrative audit history" required></textarea>
          </div>
        </div>

        <div class="modal-footer bg-light border-0 p-3">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">
            <i data-lucide="save" class="me-1"></i> Update Record
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 3: Quick Clock Out Confirmation
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="quickCheckoutModal" tabindex="-1" aria-labelledby="quickCheckoutModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
      <div class="modal-header bg-warning text-dark p-3">
        <h5 class="modal-title fw-bold" id="quickCheckoutModalLabel">
          <i data-lucide="log-out" class="me-1"></i> Check Out Team Member
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="quick_checkout">
        <input type="hidden" name="record_id" id="quickCheckoutId" value="">

        <div class="modal-body p-4">
          <div class="p-3 rounded-3 bg-warning-subtle border border-warning-subtle mb-3">
            <div class="fw-bold text-dark fs-6" id="quickCheckoutMemberDisplay">Member</div>
            <div class="text-muted small mt-1">
              Checked in at: <strong class="text-dark" id="quickCheckoutCheckInDisplay">--</strong>
            </div>
            <div class="text-primary small mt-1 fw-semibold">
              <i data-lucide="check-circle" style="width: 12px; height: 12px;"></i> Status will update to: <strong>Checked Out</strong>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Check-Out Time (IST) <span class="text-danger">*</span></label>
            <input type="time" name="check_out_time" id="quickCheckoutTime" class="form-control" required>
            <small class="text-muted">Defaults to current time. You can adjust if needed.</small>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Reason / Note</label>
            <input type="text" name="reason" class="form-control" value="Checked out manually by Administrator" required>
          </div>
        </div>

        <div class="modal-footer bg-light border-0 p-3">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-warning fw-bold text-dark">
            <i data-lucide="log-out" class="me-1"></i> Confirm Check Out
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 4: Delete Attendance Record Confirmation
     ══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="deleteAttendanceModal" tabindex="-1" aria-labelledby="deleteAttendanceModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
      <div class="modal-header bg-danger text-white p-3">
        <h5 class="modal-title fw-bold" id="deleteAttendanceModalLabel">
          <i data-lucide="alert-triangle" class="me-1"></i> Delete Attendance Record
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="delete_attendance">
        <input type="hidden" name="record_id" id="deleteRecordId" value="">

        <div class="modal-body p-4">
          <div class="alert alert-danger py-2 px-3 small mb-3">
            <strong>Warning:</strong> You are about to permanently delete the attendance record for:
            <div class="fw-bold mt-1 fs-6" id="deleteMemberDisplay">--</div>
            This action cannot be undone and will be permanently recorded in the administrative audit log.
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Reason for Deletion <span class="text-danger">*</span></label>
            <input type="text" name="delete_reason" id="deleteReasonInput" class="form-control" placeholder="e.g. Duplicate scan, accidental test entry, system error" required>
          </div>
        </div>

        <div class="modal-footer bg-light border-0 p-3">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger fw-bold">
            <i data-lucide="trash-2" class="me-1"></i> Yes, Delete Record
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// ── Bulk Manual Clock In Modal Controls ─────────────────────────────────────
const bulkModeCheckIn = document.getElementById('bulkModeCheckIn');
const bulkModeFull = document.getElementById('bulkModeFull');
const bulkTimingSame = document.getElementById('bulkTimingSame');
const bulkTimingSeparate = document.getElementById('bulkTimingSeparate');
const bulkDateCol = document.getElementById('bulkDateCol');
const bulkGlobalCheckInWrap = document.getElementById('bulkGlobalCheckInWrap');
const bulkCheckInTime = document.getElementById('bulkCheckInTime');
const bulkCheckOutWrap = document.getElementById('bulkCheckOutWrap');
const bulkCheckOutTime = document.getElementById('bulkCheckOutTime');
const bulkGlobalCheckInLabel = document.getElementById('bulkGlobalCheckInLabel');
const bulkGlobalCheckOutLabel = document.getElementById('bulkGlobalCheckOutLabel');
const btnBulkApplyTopTime = document.getElementById('btnBulkApplyTopTime');
const bulkSelectedCount = document.getElementById('bulkSelectedCount');
const bulkMemberSearch = document.getElementById('bulkMemberSearch');

function syncBulkMode() {
  const isFull = bulkModeFull && bulkModeFull.checked;
  const isSeparate = bulkTimingSeparate && bulkTimingSeparate.checked;

  if (bulkDateCol) {
    bulkDateCol.className = isFull ? 'col-12 col-sm-4' : 'col-12 col-sm-6';
  }
  if (bulkGlobalCheckInWrap) {
    bulkGlobalCheckInWrap.className = isFull ? 'col-12 col-sm-4' : 'col-12 col-sm-6';
  }

  if (bulkCheckOutWrap) bulkCheckOutWrap.style.display = isFull ? 'block' : 'none';
  if (bulkCheckOutTime) bulkCheckOutTime.required = (isFull && !isSeparate);
  if (bulkCheckInTime) bulkCheckInTime.required = !isSeparate;

  if (bulkGlobalCheckInLabel) {
    bulkGlobalCheckInLabel.innerHTML = isSeparate
      ? 'Default Check-In (IST)'
      : 'Check-In Time (IST) <span class="text-danger">*</span>';
  }
  if (bulkGlobalCheckOutLabel) {
    bulkGlobalCheckOutLabel.textContent = isSeparate ? 'Default Check-Out (IST)' : 'Check-Out Time (IST)';
  }

  if (btnBulkApplyTopTime) {
    btnBulkApplyTopTime.classList.toggle('d-none', !isSeparate);
  }

  document.querySelectorAll('.bulk-sep-col').forEach(el => {
    el.classList.toggle('d-none', !isSeparate);
  });
  document.querySelectorAll('.bulk-sep-out-col').forEach(el => {
    el.classList.toggle('d-none', !(isSeparate && isFull));
  });
}

function applyTopTimeToMembers(forceAll = false) {
  const topIn = bulkCheckInTime ? bulkCheckInTime.value : '';
  const topOut = bulkCheckOutTime ? bulkCheckOutTime.value : '';
  if (topIn) {
    document.querySelectorAll('.bulk-member-in-time').forEach(inp => {
      if (forceAll || !inp.dataset.edited) inp.value = topIn;
    });
  }
  if (topOut) {
    document.querySelectorAll('.bulk-member-out-time').forEach(inp => {
      if (forceAll || !inp.dataset.edited) inp.value = topOut;
    });
  }
}

function updateBulkSelectedCount() {
  const count = document.querySelectorAll('.bulk-member-checkbox:checked').length;
  if (bulkSelectedCount) bulkSelectedCount.textContent = `${count} selected`;
}

bulkModeCheckIn?.addEventListener('change', syncBulkMode);
bulkModeFull?.addEventListener('change', syncBulkMode);
bulkTimingSame?.addEventListener('change', () => {
  syncBulkMode();
  if (bulkTimingSeparate?.checked) applyTopTimeToMembers(false);
});
bulkTimingSeparate?.addEventListener('change', () => {
  syncBulkMode();
  applyTopTimeToMembers(false);
});

bulkCheckInTime?.addEventListener('change', () => applyTopTimeToMembers(false));
bulkCheckOutTime?.addEventListener('change', () => applyTopTimeToMembers(false));
btnBulkApplyTopTime?.addEventListener('click', () => applyTopTimeToMembers(true));

document.querySelectorAll('.bulk-member-in-time, .bulk-member-out-time').forEach(inp => {
  inp.addEventListener('input', () => { inp.dataset.edited = '1'; });
});

document.querySelectorAll('.bulk-member-checkbox').forEach(cb => {
  cb.addEventListener('change', updateBulkSelectedCount);
});

bulkMemberSearch?.addEventListener('input', function() {
  const q = this.value.trim().toLowerCase();
  document.querySelectorAll('.bulk-member-item').forEach(item => {
    const hay = item.getAttribute('data-search') || '';
    item.style.display = (!q || hay.includes(q)) ? '' : 'none';
  });
});

document.getElementById('btnBulkSelectAll')?.addEventListener('click', () => {
  document.querySelectorAll('.bulk-member-item').forEach(item => {
    if (item.style.display !== 'none') {
      const cb = item.querySelector('.bulk-member-checkbox');
      if (cb) cb.checked = true;
    }
  });
  updateBulkSelectedCount();
});

document.getElementById('btnBulkSelectUnmarked')?.addEventListener('click', () => {
  document.querySelectorAll('.bulk-member-item').forEach(item => {
    const cb = item.querySelector('.bulk-member-checkbox');
    if (cb) cb.checked = (item.getAttribute('data-marked') !== '1');
  });
  updateBulkSelectedCount();
});

document.getElementById('btnBulkClear')?.addEventListener('click', () => {
  document.querySelectorAll('.bulk-member-checkbox').forEach(cb => { cb.checked = false; });
  updateBulkSelectedCount();
});

document.getElementById('bulkClockInForm')?.addEventListener('submit', function(e) {
  const count = document.querySelectorAll('.bulk-member-checkbox:checked').length;
  if (count === 0) {
    e.preventDefault();
    alert('Please select at least one member to clock in.');
  }
});

// ── Manual Attendance Modal Mode Switching ────────────────────────────────────
const modeFull = document.getElementById('modeFull');
const modeCheckIn = document.getElementById('modeCheckIn');
const modeCheckOut = document.getElementById('modeCheckOut');
const inProgressCheck = document.getElementById('inProgressCheck');
const inputCheckInTime = document.getElementById('inputCheckInTime');
const inputCheckOutTime = document.getElementById('inputCheckOutTime');
const wrapCheckInTime = document.getElementById('wrapCheckInTime');
const wrapCheckOutTime = document.getElementById('wrapCheckOutTime');
const wrapInProgressCheck = document.getElementById('wrapInProgressCheck');

function updateManualModalMode() {
  const now = new Date();
  const curTime = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;

  if (modeCheckIn && modeCheckIn.checked) {
    // Clock In Only
    wrapCheckInTime.style.display = 'block';
    inputCheckInTime.required = true;
    inputCheckInTime.value = curTime;
    wrapCheckOutTime.style.display = 'none';
    inputCheckOutTime.required = false;
    inputCheckOutTime.value = '';
    wrapInProgressCheck.style.display = 'none';
    inProgressCheck.checked = true;
  } else if (modeCheckOut && modeCheckOut.checked) {
    // Clock Out Only
    wrapCheckInTime.style.display = 'none';
    inputCheckInTime.required = false;
    wrapCheckOutTime.style.display = 'block';
    inputCheckOutTime.required = true;
    inputCheckOutTime.disabled = false;
    inputCheckOutTime.value = curTime;
    wrapInProgressCheck.style.display = 'none';
    inProgressCheck.checked = false;
  } else {
    // Full Shift
    wrapCheckInTime.style.display = 'block';
    inputCheckInTime.required = true;
    wrapCheckOutTime.style.display = 'block';
    inputCheckOutTime.required = !inProgressCheck.checked;
    inputCheckOutTime.disabled = inProgressCheck.checked;
    wrapInProgressCheck.style.display = 'block';
  }
}

modeFull?.addEventListener('change', updateManualModalMode);
modeCheckIn?.addEventListener('change', updateManualModalMode);
modeCheckOut?.addEventListener('change', updateManualModalMode);

inProgressCheck?.addEventListener('change', function() {
  if (inputCheckOutTime) {
    inputCheckOutTime.disabled = this.checked;
    if (this.checked) {
      inputCheckOutTime.value = '';
      inputCheckOutTime.required = false;
    } else {
      inputCheckOutTime.value = '21:00';
      inputCheckOutTime.required = true;
    }
  }
});

// ── Edit Attendance Modal Pre-population ──────────────────────────────────────
document.querySelectorAll('.btn-edit-attendance').forEach(btn => {
  btn.addEventListener('click', function() {
    const d = this.dataset;
    document.getElementById('editRecordId').value = d.id;
    document.getElementById('editMemberDisplay').textContent = `${d.memberName} (${d.memberCode})`;
    document.getElementById('editSessionDate').value = d.date;
    document.getElementById('editCheckInTime').value = d.checkIn;
    document.getElementById('editCheckOutTime').value = d.checkOut;

    const inProgCheck = document.getElementById('editInProgressCheck');
    const outInput = document.getElementById('editCheckOutTime');
    const isInProg = d.inProgress === '1';
    inProgCheck.checked = isInProg;
    outInput.disabled = isInProg;
    if (isInProg) {
      outInput.value = '';
    }

    document.getElementById('editNotes').value = d.notes || '';

    const editModal = new bootstrap.Modal(document.getElementById('editAttendanceModal'));
    editModal.show();
    if (window.lucide) lucide.createIcons();
  });
});

document.getElementById('editInProgressCheck')?.addEventListener('change', function() {
  const outInput = document.getElementById('editCheckOutTime');
  if (outInput) {
    outInput.disabled = this.checked;
    if (this.checked) {
      outInput.value = '';
    } else {
      outInput.value = '21:00';
    }
  }
});

// ── Quick Clock Out Modal Pre-population ──────────────────────────────────────
document.querySelectorAll('.btn-checkout-attendance').forEach(btn => {
  btn.addEventListener('click', function() {
    const d = this.dataset;
    document.getElementById('quickCheckoutId').value = d.id;
    document.getElementById('quickCheckoutMemberDisplay').textContent = `${d.memberName} (${d.memberCode})`;
    document.getElementById('quickCheckoutCheckInDisplay').textContent = d.checkIn;

    // Set default checkout time to current IST time
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const mins = String(now.getMinutes()).padStart(2, '0');
    document.getElementById('quickCheckoutTime').value = `${hours}:${mins}`;

    const checkoutModal = new bootstrap.Modal(document.getElementById('quickCheckoutModal'));
    checkoutModal.show();
    if (window.lucide) lucide.createIcons();
  });
});

// ── Delete Attendance Modal Pre-population ────────────────────────────────────
document.querySelectorAll('.btn-delete-attendance').forEach(btn => {
  btn.addEventListener('click', function() {
    const d = this.dataset;
    document.getElementById('deleteRecordId').value = d.id;
    document.getElementById('deleteMemberDisplay').textContent = `${d.memberName} (${d.memberCode}) on ${d.date}`;
    document.getElementById('deleteReasonInput').value = '';

    const delModal = new bootstrap.Modal(document.getElementById('deleteAttendanceModal'));
    delModal.show();
    if (window.lucide) lucide.createIcons();
  });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
