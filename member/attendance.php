<?php
/**
 * VibeTrack – My Attendance History
 * file: member/attendance.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'My Attendance History';
$activeNav = 'attendance.php';

$db = getDB();
$memberId = (int) $_SESSION['user_id'];

$stmt = $db->prepare(
    "SELECT * FROM attendance 
     WHERE member_id = ? 
     ORDER BY check_in_at DESC LIMIT 50"
);
$stmt->execute([$memberId]);
$mySessions = $stmt->fetchAll();

$myTotalSessions = count($mySessions);
$myCompletedSessions = 0;
$myWorkingSessions = 0;
$myTotalMins = 0;
foreach ($mySessions as $s) {
    if (($s['status'] ?? '') === 'Completed') $myCompletedSessions++;
    if (($s['status'] ?? '') === 'Working') $myWorkingSessions++;
    $myTotalMins += (int) ($s['duration_mins'] ?? 0);
}
$myHoursStr = sprintf('%dh %dm', floor($myTotalMins / 60), $myTotalMins % 60);

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">My Attendance History</h2>
    <p class="text-muted m-0">Detailed list of all your recorded work sessions.</p>
  </div>
  <a href="<?= BASE_URL ?>/member/scan.php" class="btn btn-primary-vt">
    <i data-lucide="qr-code"></i>
    <span>Scan QR</span>
  </a>
</div>

<!-- Summary Metric Cards (Unified KPI Theme) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="calendar" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Sessions</div>
        <div class="kpi-card-value"><?= $myTotalSessions ?></div>
        <div class="kpi-card-sub">Recorded logs</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="radio" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Active Now</div>
        <div class="kpi-card-value text-success"><?= $myWorkingSessions ?></div>
        <div class="kpi-card-sub">In-progress sessions</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="check-circle-2" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Completed</div>
        <div class="kpi-card-value"><?= $myCompletedSessions ?></div>
        <div class="kpi-card-sub">Finished shifts</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Logged</div>
        <div class="kpi-card-value" style="font-size: 1.25rem;"><?= $myHoursStr ?></div>
        <div class="kpi-card-sub">Recent duration</div>
      </div>
    </div>
  </div>
</div>

<div class="card-vt">
  <!-- Live Search & Sort Toolbar -->
  <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div class="input-group input-group-sm" style="max-width: 240px;">
      <span class="input-group-text bg-light border-end-0 text-muted"><i data-lucide="search" style="width: 14px; height: 14px;"></i></span>
      <input type="text" class="form-control border-start-0 ps-0 table-search-input" data-table="#myAttendanceTable" placeholder="Filter my sessions...">
    </div>
    <div class="d-flex align-items-center gap-1">
      <label class="text-muted text-nowrap mb-0" style="font-size: 0.8rem;"><i data-lucide="arrow-up-down" style="width: 12px; height: 12px;"></i> Sort:</label>
      <select class="form-select form-select-sm table-sort-select" data-table="#myAttendanceTable" style="min-width: 180px;">
        <option value="0:desc:num">Date (Newest First)</option>
        <option value="0:asc:num">Date (Oldest First)</option>
        <option value="3:desc:num">Duration (Longest First)</option>
        <option value="4:asc:str">Status</option>
      </select>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-sortable" id="myAttendanceTable">
      <thead>
        <tr>
          <th class="sortable" data-sort-type="num">Date</th>
          <th class="sortable" data-sort-type="num">Check-In</th>
          <th class="sortable" data-sort-type="num">Check-Out</th>
          <th class="sortable" data-sort-type="num">Duration</th>
          <th class="sortable" data-sort-type="str">Status</th>
          <th>Correction</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($mySessions)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">No attendance sessions recorded yet.</td></tr>
        <?php else: ?>
          <?php foreach ($mySessions as $s): ?>
            <tr>
              <td class="fw-medium"><?= date('l, M d, Y', strtotime($s['session_date'])) ?></td>
              <td><span class="text-success fw-medium"><?= toIST($s['check_in_at'], 'h:i A') ?></span></td>
              <td>
                <?php if (!empty($s['check_out_at'])): ?>
                  <span class="text-muted"><?= toIST($s['check_out_at'], 'h:i A') ?></span>
                <?php else: ?>
                  <span class="badge badge-working"><i data-lucide="radio" style="width: 12px; height: 12px;"></i> Active Now</span>
                <?php endif; ?>
              </td>
              <td><span class="fw-bold text-dark"><?= formatDuration($s['duration_mins']) ?></span></td>
              <td>
                <?php if (!empty($s['check_out_at'])): ?>
                  <span class="badge badge-checked-out">Completed</span>
                <?php else: ?>
                  <span class="badge badge-working">In Progress</span>
                <?php endif; ?>
                <?php if ($s['is_corrected']): ?>
                  <span class="badge bg-purple-subtle text-purple ms-1 border">Corrected</span>
                <?php endif; ?>
              </td>
              <td>
                <a href="<?= BASE_URL ?>/member/corrections.php?att_id=<?= $s['id'] ?>" class="btn btn-sm btn-light border py-1 px-2" title="Request Correction">
                  <i data-lucide="edit-3" style="width: 14px; height: 14px;"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

