<?php
/**
 * V2C LogIn – Member Dashboard
 * file: member/dashboard.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'My Dashboard';
$activeNav = 'dashboard.php';

$memberId = (int) $_SESSION['user_id'];
$memberName = $_SESSION['full_name'] ?? 'Team Member';
$memberCode = $_SESSION['member_id'] ?? 'MEMBER';

$db = getDB();
$approvedDevCount = 0;
try {
    $approvedDevCount = (int) $db->query("SELECT COUNT(*) FROM member_devices WHERE member_id = {$memberId} AND status = 'approved'")->fetchColumn();
} catch (Exception $e) {}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Welcome & Scan Hero Card -->
<div class="row g-4 mb-4">
  <div class="col-12 col-xl-8">
    <div class="live-timer-card h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start gap-2 mb-3">
          <div>
            <span class="badge badge-code mb-2 px-3 py-1 fw-bold"><?= htmlspecialchars($memberCode) ?></span>
            <h2 class="mb-1" style="color: #13264A;">Welcome back, <?= htmlspecialchars($memberName) ?>!</h2>
            <p class="text-muted m-0"><?= date('l, F j, Y') ?></p>
          </div>
          <div class="text-sm-end">
            <span id="attendanceStatusBadge" class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-2 fw-semibold">Checking status...</span>
          </div>
        </div>

        <!-- Live Session Stopwatch Display (Hidden if not working) -->
        <div id="liveTimerContainer" class="my-4 p-3 rounded-4" style="background: #EBF3FC; border: 1px solid #D6E6F8; display: none;">
          <div class="d-flex align-items-center gap-2 mb-1">
            <span class="pulse-indicator"></span>
            <span style="font-size: 0.85rem; font-weight: 600; color: #4A5B73;">CURRENT WORK SESSION</span>
          </div>
          <div class="live-clock-display" style="color: #13264A;" id="activeSessionTimer" data-start-time="">00:00:00</div>
          <small class="text-muted" id="checkInStartedText">Clocked in at --:--</small>
        </div>
      </div>

      <!-- Hero Scan Button -->
      <div class="pt-3">
        <a href="<?= BASE_URL ?>/member/scan.php" class="btn btn-lime-vt btn-scan-hero w-100 shadow">
          <i data-lucide="qr-code" style="width: 24px; height: 24px;"></i>
          <span id="scanButtonText">SCAN QR CODE</span>
        </a>
      </div>
    </div>
  </div>

  <!-- Funny Comment of the Day Card -->
  <div class="col-12 col-xl-4">
    <div class="card-vt h-100 d-flex flex-column justify-content-between vibe-punchline-card" style="border: 2px solid #B6E600; background: linear-gradient(135deg, #FFFFFF 0%, #F5FBF2 50%, #EDF8DE 100%);">
      <div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
          <span class="vibe-punchline-pill m-0">
            <i data-lucide="sparkles" style="width: 14px; height: 14px; color: var(--navy);"></i>
            <span>TODAY'S VIBE CHECK</span>
            <span>🔥</span>
          </span>
          <span class="badge bg-light text-muted border">Daily Punchline</span>
        </div>
        <div class="my-3 text-center">
          <p class="vibe-punchline-text" id="funnyCommentText" style="font-size: 1.15rem;">
            No check-in comments received yet.
          </p>
        </div>
      </div>
      <div class="text-muted d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top border-dashed" style="font-size: 0.775rem;">
        <span><i data-lucide="smile" style="width: 13px; height: 13px; margin-right: 4px;"></i> Curated by your Admin</span>
        <span class="badge bg-white text-dark border">V2C Punch</span>
      </div>
    </div>
  </div>
</div>

<!-- Working Duration & Device Metrics (Today, This Week, This Month, Devices) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Today's Work</div>
        <div class="kpi-card-value" id="todayWorkingDuration">--</div>
        <div class="kpi-card-sub">Logged today</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="calendar" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Past 7 Days</div>
        <div class="kpi-card-value" id="weeklyWorkingDuration">--</div>
        <div class="kpi-card-sub">Weekly total</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="trending-up" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">This Month</div>
        <div class="kpi-card-value" id="monthlyWorkingDuration">--</div>
        <div class="kpi-card-sub">Monthly total</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <a href="<?= BASE_URL ?>/member/devices.php" class="text-decoration-none">
      <div class="kpi-grad-card kpi-grad-navy">
        <div class="kpi-icon-circle">
          <i data-lucide="smartphone" style="width: 22px; height: 22px;"></i>
        </div>
        <div class="kpi-card-body">
          <div class="kpi-card-label">My Devices</div>
          <div class="kpi-card-value text-primary"><?= $approvedDevCount ?> / 2</div>
          <div class="kpi-card-sub"><?= $approvedDevCount > 0 ? 'Approved devices &rarr;' : 'Registration required &rarr;' ?></div>
        </div>
      </div>
    </a>
  </div>
</div>

<!-- Recent Attendance Sessions Table -->
<div class="card-vt">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 0.04em;">Recent Attendance Sessions</h6>
      <small class="text-muted">Your recorded check-in and check-out logs</small>
    </div>
    <a href="<?= BASE_URL ?>/member/attendance.php" class="text-primary fw-semibold text-decoration-none" style="font-size: 0.85rem;">View Full History &rarr;</a>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-vt-dark-head">
      <thead>
        <tr>
          <th>Date</th>
          <th>Check-In</th>
          <th>Check-Out</th>
          <th>Total Duration</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="memberRecentSessionsTable">
        <tr>
          <td colspan="6" class="text-center text-muted py-4">Loading your recent logs...</td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<script>
let memberTimerInterval = null;

async function loadMemberDashboard() {
  try {
    const res = await fetch('<?= BASE_URL ?>/api/dashboard-member.php');
    const result = await res.json();
    if (!result.success) return;

    const data = result.data;

    // Update Working Duration Stat Counters
    document.getElementById('todayWorkingDuration').textContent = data.today_duration;
    document.getElementById('weeklyWorkingDuration').textContent = data.weekly_duration;
    document.getElementById('monthlyWorkingDuration').textContent = data.monthly_duration;

    // Update Funny Comment
    if (data.latest_comment) {
      document.getElementById('funnyCommentText').textContent = `“ ${data.latest_comment} ”`;
    }

    // Status & Live Timer
    const statusBadge = document.getElementById('attendanceStatusBadge');
    const timerContainer = document.getElementById('liveTimerContainer');
    const timerDisplay = document.getElementById('activeSessionTimer');
    const checkInText = document.getElementById('checkInStartedText');
    const scanBtnText = document.getElementById('scanButtonText');

    if (data.is_working) {
      statusBadge.className = 'badge bg-success text-white px-3 py-2 fw-semibold';
      statusBadge.innerHTML = '<span class="pulse-indicator"></span> CURRENTLY WORKING';
      scanBtnText.textContent = 'SCAN OUT';
      timerContainer.style.display = 'block';

      if (data.active_start_time_iso) {
        checkInText.textContent = `Clocked in at ${data.active_check_in_ist}`;
        timerDisplay.dataset.startTime = data.active_start_time_iso;
        
        // Start or continue live timer
        if (memberTimerInterval) clearInterval(memberTimerInterval);
        
        const startTime = new Date(data.active_start_time_iso).getTime();
        const updateTick = () => {
          const now = Date.now();
          const diffMs = Math.max(0, now - startTime);
          const totalSecs = Math.floor(diffMs / 1000);
          const hrs = String(Math.floor(totalSecs / 3600)).padStart(2, '0');
          const mins = String(Math.floor((totalSecs % 3600) / 60)).padStart(2, '0');
          const secs = String(totalSecs % 60).padStart(2, '0');
          timerDisplay.textContent = `${hrs}:${mins}:${secs}`;
        };
        updateTick();
        memberTimerInterval = setInterval(updateTick, 1000);
      }
    } else {
      statusBadge.className = 'badge bg-secondary text-white px-3 py-2 fw-semibold';
      statusBadge.textContent = 'CHECKED OUT / READY';
      scanBtnText.textContent = 'SCAN IN';
      timerContainer.style.display = 'none';
      if (memberTimerInterval) clearInterval(memberTimerInterval);
    }

    // Render Recent Sessions Table
    const tableBody = document.getElementById('memberRecentSessionsTable');
    if (data.recent_sessions && data.recent_sessions.length > 0) {
      tableBody.innerHTML = data.recent_sessions.map(s => `
        <tr>
          <td class="fw-medium">${s.date}</td>
          <td><span class="text-success fw-medium">${s.check_in}</span></td>
          <td><span class="${s.is_active ? 'text-primary fw-bold' : 'text-muted'}">${s.check_out}</span></td>
          <td><span class="fw-bold text-dark">${s.duration}</span></td>
          <td>
            ${s.is_active 
              ? '<span class="badge badge-working"><i data-lucide="radio" style="width: 12px; height: 12px;"></i> Active</span>' 
              : '<span class="badge badge-checked-out">Completed</span>'}
            ${s.is_corrected ? '<span class="badge bg-purple text-white ms-1">Corrected</span>' : ''}
          </td>
          <td>
            <a href="<?= BASE_URL ?>/member/corrections.php?att_id=${s.id}" class="btn btn-sm btn-light border py-1 px-2" title="Request Correction">
              <i data-lucide="edit-3" style="width: 14px; height: 14px;"></i>
            </a>
          </td>
        </tr>
      `).join('');
    } else {
      tableBody.innerHTML = `
        <tr>
          <td colspan="6" class="text-center text-muted py-4">No attendance sessions recorded yet. Scan QR to begin!</td>
        </tr>
      `;
    }

    if (window.lucide) {
      lucide.createIcons();
    }
  } catch (err) {
    console.error('Error fetching member stats:', err);
  }
}

document.addEventListener('DOMContentLoaded', () => {
  loadMemberDashboard();
  // Poll every 30 seconds for background updates
  setInterval(loadMemberDashboard, 30000);
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
