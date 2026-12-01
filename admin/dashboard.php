<?php
/**
 * VibeTrack – Admin Dashboard
 * file: admin/dashboard.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard.php';

$db = getDB();
$pendingEarlyCount = (int) $db->query(
    "SELECT COUNT(*) FROM correction_requests WHERE status = 'pending' AND request_type = 'early_check_in'"
)->fetchColumn();

$pendingLocExceptionCount = (int) $db->query(
    "SELECT COUNT(*) FROM correction_requests WHERE status = 'pending' AND request_type = 'location_exception'"
)->fetchColumn();

$pendingDeviceRegCount = 0;
$pendingDeviceReplCount = 0;
try {
    $pendingDeviceRegCount = (int) $db->query("SELECT COUNT(*) FROM member_devices WHERE status = 'pending'")->fetchColumn();
    $pendingDeviceReplCount = (int) $db->query("SELECT COUNT(*) FROM device_replacement_requests WHERE status = 'pending'")->fetchColumn();
} catch (Exception $e) {}
$pendingDeviceTotal = $pendingDeviceRegCount + $pendingDeviceReplCount;

// Initial server-side stats calculation for instant dashboard render
$today = todayIST();
$totalMembers = (int) $db->query("SELECT COUNT(*) FROM members WHERE is_active = 1")->fetchColumn();

$stmt = $db->prepare(
    "SELECT a.*, m.full_name, m.member_id AS m_code 
     FROM attendance a
     JOIN members m ON m.id = a.member_id
     WHERE a.session_date = ?
     ORDER BY a.check_in_at DESC"
);
$stmt->execute([$today]);
$todaySessions = $stmt->fetchAll();

$checkedInMap = [];
$currentlyWorking = [];
$totalDurationMins = 0;

foreach ($todaySessions as $s) {
    $mId = $s['member_id'];
    $checkedInMap[$mId] = true;
    if (empty($s['check_out_at'])) {
        $currentlyWorking[$mId] = $s;
        $totalDurationMins += minutesBetween($s['check_in_at'], nowUTC());
    } else {
        $totalDurationMins += (int) $s['duration_mins'];
    }
}

$cntCheckedIn = count($checkedInMap);
$cntWorking = count($currentlyWorking);
$cntCheckedOut = max(0, $cntCheckedIn - $cntWorking);
$cntNoAttendance = max(0, $totalMembers - $cntCheckedIn);
$strTeamHours = formatDuration($totalDurationMins);

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<style>
  .stat-card {
    opacity: 1 !important;
    visibility: visible !important;
    display: block !important;
  }
</style>

<!-- Header Greeting & Quick Actions -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
      <h2 class="overview-header-title">OVERVIEW</h2>
      <span class="text-muted fw-medium" style="font-size: 0.95rem;">Performance at a Glance</span>
    </div>
    <p class="text-muted m-0 mt-1" style="font-size: 0.85rem;">
      Hello, <?= htmlspecialchars($_SESSION['full_name'] ?? 'Admin') ?> &middot; Real-time team attendance for <?= date('l, M d, Y') ?>
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= BASE_URL ?>/admin/qr-management.php" class="btn btn-primary-vt">
      <i data-lucide="qr-code"></i>
      <span>Launch QR Display</span>
    </a>
    <a href="<?= BASE_URL ?>/admin/excel-import.php" class="btn btn-outline-secondary">
      <i data-lucide="upload"></i>
      <span>Import Excel</span>
    </a>
  </div>
</div>

<?php if ($pendingEarlyCount > 0): ?>
  <!-- Early Check-In Alert Banner -->
  <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 p-3 rounded-3 shadow-sm border border-warning mb-4" role="alert">
    <div class="d-flex align-items-center gap-3">
      <div class="rounded-circle bg-warning p-2 text-dark d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div>
        <div class="fw-bold text-dark fs-6">Early Check-In Approvals Pending (<?= $pendingEarlyCount ?>)</div>
        <div class="text-muted" style="font-size: 0.85rem;">Members scanned their QR code before the 1:00 PM afternoon attendance window.</div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/admin/corrections.php" class="btn btn-sm btn-dark text-nowrap">
      <i data-lucide="check-circle" style="width: 14px; height: 14px;"></i> Review & Approve
    </a>
  </div>
<?php endif; ?>

<?php if ($pendingLocExceptionCount > 0): ?>
  <!-- Location Exception Alert Banner -->
  <div class="alert alert-danger d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 p-3 rounded-3 shadow-sm border border-danger mb-4" role="alert">
    <div class="d-flex align-items-center gap-3">
      <div class="rounded-circle bg-danger p-2 text-white d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
        <i data-lucide="map-pin-off" style="width: 22px; height: 22px;"></i>
      </div>
      <div>
        <div class="fw-bold text-dark fs-6">Location Exception Requests Pending (<?= $pendingLocExceptionCount ?>)</div>
        <div class="text-muted" style="font-size: 0.85rem;">Members scanned outside the office geofence and submitted attendance exception requests.</div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/admin/corrections.php" class="btn btn-sm btn-danger text-white text-nowrap">
      <i data-lucide="check-circle" style="width: 14px; height: 14px;"></i> Review Location Exceptions
    </a>
  </div>
<?php endif; ?>

<?php if ($pendingDeviceTotal > 0): ?>
  <!-- Device Policy Alert Banner -->
  <div class="alert alert-info d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 p-3 rounded-3 shadow-sm border border-info mb-4" role="alert">
    <div class="d-flex align-items-center gap-3">
      <div class="rounded-circle bg-primary p-2 text-white d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
        <i data-lucide="smartphone" style="width: 22px; height: 22px;"></i>
      </div>
      <div>
        <div class="fw-bold text-dark fs-6">Device Approvals Pending (<?= $pendingDeviceTotal ?>)</div>
        <div class="text-muted" style="font-size: 0.85rem;">
          <?= $pendingDeviceRegCount ?> new device registration(s) and <?= $pendingDeviceReplCount ?> device replacement request(s) awaiting admin review.
        </div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/admin/devices.php" class="btn btn-sm btn-primary-vt text-nowrap">
      <i data-lucide="shield-check" style="width: 14px; height: 14px;"></i> Review Devices
    </a>
  </div>
<?php endif; ?>

<!-- 6 Real-time Gradient KPI Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="users" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Members</div>
        <div class="kpi-card-value" id="statTotalMembers"><?= $totalMembers ?></div>
        <div class="kpi-card-sub">Active roster</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="user-check" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Checked In</div>
        <div class="kpi-card-value" id="statCheckedIn"><?= $cntCheckedIn ?></div>
        <div class="kpi-card-sub" id="statCheckedInRate"><?= $totalMembers > 0 ? round(($cntCheckedIn / $totalMembers) * 100) : 0 ?>% Turnout</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="laptop" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Working Now</div>
        <div class="kpi-card-value" id="statWorking"><?= $cntWorking ?></div>
        <div class="kpi-card-sub">Live active</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-orange">
      <div class="kpi-icon-circle">
        <i data-lucide="log-out" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Checked Out</div>
        <div class="kpi-card-value" id="statCheckedOut"><?= $cntCheckedOut ?></div>
        <div class="kpi-card-sub">Completed today</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="user-x" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Not Marked</div>
        <div class="kpi-card-value" id="statNoAttendance"><?= $cntNoAttendance ?></div>
        <div class="kpi-card-sub">No scan yet</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Team Hours</div>
        <div class="kpi-card-value" id="statTeamHours"><?= $strTeamHours ?></div>
        <div class="kpi-card-sub">Logged today</div>
      </div>
    </div>
  </div>
</div>

<!-- Analytics Charts & Currently Working Team -->
<div class="row g-4 mb-4">
  <!-- Today's Attendance Summary Donut -->
  <div class="col-12 col-md-6 col-xl-4">
    <div class="card-vt h-100 d-flex flex-column">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 0.04em;">Attendance Summary</h6>
        <span class="badge bg-light text-secondary border">Today</span>
      </div>
      <div class="donut-wrap my-auto">
        <canvas id="todaySummaryDonut"></canvas>
        <div class="donut-center-label">
          <div class="donut-center-num" id="donutTotalNum"><?= $totalMembers ?></div>
          <div class="donut-center-sub">Total</div>
        </div>
      </div>
      <div class="d-flex flex-column gap-2 mt-2 pt-2 border-top" style="font-size: 0.82rem;">
        <div class="d-flex align-items-center justify-content-between">
          <span class="d-flex align-items-center gap-2"><span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#C8F032;"></span>Working Now</span>
          <strong id="donutLegendWorking"><?= $cntWorking ?></strong>
        </div>
        <div class="d-flex align-items-center justify-content-between">
          <span class="d-flex align-items-center gap-2"><span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#4A6596;"></span>Checked Out</span>
          <strong id="donutLegendCheckedOut"><?= $cntCheckedOut ?></strong>
        </div>
        <div class="d-flex align-items-center justify-content-between">
          <span class="d-flex align-items-center gap-2"><span class="rounded-circle d-inline-block" style="width:10px;height:10px;background:#E2E8F0;"></span>Not Marked</span>
          <strong id="donutLegendNoAtt"><?= $cntNoAttendance ?></strong>
        </div>
      </div>
    </div>
  </div>

  <!-- 7-Day Attendance Chart -->
  <div class="col-12 col-md-6 col-xl-5">
    <div class="card-vt h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 0.04em;">Weekly Attendance Trends</h6>
          <small class="text-muted">Daily active members &amp; working hours</small>
        </div>
        <span class="badge bg-light text-secondary border">Past 7 Days</span>
      </div>
      <div style="height: 290px; position: relative;">
        <canvas id="weeklyChart"></canvas>
      </div>
    </div>
  </div>

  <!-- Currently Working Members Panel -->
  <div class="col-12 col-xl-3">
    <div class="card-vt h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 0.04em;">Currently Working</h6>
        <span class="pulse-indicator"></span>
      </div>
      <div id="workingMembersList" class="d-flex flex-column gap-2" style="max-height: 290px; overflow-y: auto;">
        <div class="text-center py-4 text-muted">
          <i data-lucide="coffee" style="width: 32px; height: 32px; opacity: 0.5;"></i>
          <p class="mt-2 mb-0" style="font-size: 0.85rem;">No members actively clocked in right now.</p>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Recent Check-ins & Leaderboard -->
<div class="row g-4">
  <!-- Recent Check-Ins -->
  <div class="col-12 col-lg-7">
    <div class="card-vt h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 0.04em;">Recent Check-Ins Overview</h6>
        <a href="<?= BASE_URL ?>/admin/attendance.php" class="text-primary fw-semibold text-decoration-none" style="font-size: 0.82rem;">View All &rarr;</a>
      </div>
      <div class="table-responsive">
        <table class="table-vt table-vt-dark-head table-sortable" id="dashRecentCheckInsTable">
          <thead>
            <tr>
              <th class="sortable" data-sort-type="str">Member</th>
              <th class="sortable" data-sort-type="str">Member ID</th>
              <th class="sortable" data-sort-type="num">Time</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="recentCheckInsTable">
            <tr>
              <td colspan="4" class="text-center text-muted py-3">No scans recorded yet today.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Top Contributors Today + Motivation Card -->
  <div class="col-12 col-lg-5 d-flex flex-column gap-4">
    <div class="card-vt flex-grow-1">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 0.04em;">Top Active Members Today</h6>
        <span class="badge bg-light text-secondary border">By Hours</span>
      </div>
      <div class="table-responsive">
        <table class="table-vt table-vt-dark-head table-sortable" id="dashLeaderboardTable">
          <thead>
            <tr>
              <th class="sortable" data-sort-type="str">Member</th>
              <th class="sortable" data-sort-type="str">ID</th>
              <th class="sortable" data-sort-type="num">Working Duration</th>
            </tr>
          </thead>
          <tbody id="leaderboardTable">
            <tr>
              <td colspan="3" class="text-center text-muted py-3">No recorded working hours yet today.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="motivation-card d-flex align-items-center justify-content-between gap-3">
      <div>
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">Keep up the great momentum!</div>
        <div class="text-muted" style="font-size: 0.8rem;">Consistent daily check-ins build strong team rhythm and reliable analytics.</div>
      </div>
      <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background: var(--primary); color: var(--accent);">
        <i data-lucide="award" style="width: 22px; height: 22px;"></i>
      </div>
    </div>
  </div>
</div>

<script>
let weeklyChartInstance = null;
let todayDonutInstance = null;

async function fetchDashboardStats() {
  try {
    const res = await fetch('<?= BASE_URL ?>/api/dashboard-data.php');
    const result = await res.json();
    if (!result.success) return;

    const data = result.data;
    const summary = data.summary;

    // Update Counter Numbers
    document.getElementById('statTotalMembers').textContent = summary.total_members;
    document.getElementById('statCheckedIn').textContent = summary.members_checked_in_today;
    document.getElementById('statWorking').textContent = summary.members_currently_working;
    document.getElementById('statCheckedOut').textContent = summary.members_checked_out;
    document.getElementById('statNoAttendance').textContent = summary.members_no_attendance;
    document.getElementById('statTeamHours').textContent = summary.total_working_hours_today;

    const rateEl = document.getElementById('statCheckedInRate');
    if (rateEl) {
      const pct = summary.total_members > 0 ? Math.round((summary.members_checked_in_today / summary.total_members) * 100) : 0;
      rateEl.textContent = `${pct}% Turnout`;
    }

    renderTodayDonut(summary);

    // Render Currently Working List
    const workingList = document.getElementById('workingMembersList');
    if (data.currently_working && data.currently_working.length > 0) {
      workingList.innerHTML = data.currently_working.map(m => `
        <div class="p-2 rounded bg-light border d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <div class="user-avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
              ${m.full_name.charAt(0)}
            </div>
            <div>
              <div class="fw-semibold" style="font-size: 0.85rem;">${m.full_name}</div>
              <small class="text-muted">${m.member_code}</small>
            </div>
          </div>
          <div class="text-end">
            <span class="badge badge-working"><i data-lucide="radio" style="width: 12px; height: 12px;"></i> Live</span>
            <div class="text-muted" style="font-size: 0.75rem;">Since ${m.check_in_ist}</div>
          </div>
        </div>
      `).join('');
    } else {
      workingList.innerHTML = `
        <div class="text-center py-4 text-muted">
          <p class="mb-0" style="font-size: 0.85rem;">No members actively clocked in right now.</p>
        </div>
      `;
    }

    // Render Recent Check-Ins Table
    const checkInsTable = document.getElementById('recentCheckInsTable');
    if (data.recent_check_ins && data.recent_check_ins.length > 0) {
      checkInsTable.innerHTML = data.recent_check_ins.map(item => `
        <tr>
          <td class="fw-medium">${item.full_name}</td>
          <td><span class="badge bg-light text-dark border">${item.member_code}</span></td>
          <td>${item.time}</td>
          <td><span class="badge badge-checked-in">CHECK-IN</span></td>
        </tr>
      `).join('');
    }

    // Render Leaderboard Table
    const leaderboardTable = document.getElementById('leaderboardTable');
    if (data.leaderboard && data.leaderboard.length > 0) {
      leaderboardTable.innerHTML = data.leaderboard.map((item, idx) => {
        const hrs = Math.floor(item.total_mins / 60);
        const mins = item.total_mins % 60;
        const durText = `${hrs}h ${mins}m`;
        const rankCls = idx < 3 ? `rank-badge-${idx + 1}` : 'rank-badge-n';
        return `
          <tr>
            <td class="fw-medium">
              <div class="d-flex align-items-center gap-2">
                <span class="rank-badge ${rankCls}">${idx + 1}</span>
                <span>${item.full_name}</span>
              </div>
            </td>
            <td><span class="badge bg-light text-dark border">${item.m_code}</span></td>
            <td><span class="fw-bold text-success">${durText}</span></td>
          </tr>
        `;
      }).join('');
    }

    if (window.initTableSorting) {
      initTableSorting();
    }

    // Render Chart.js
    renderWeeklyChart(data.weekly_trend);

    if (window.lucide) {
      lucide.createIcons();
    }
  } catch (err) {
    console.error('Failed to load dashboard data:', err);
  }
}

function renderTodayDonut(summary) {
  const canvas = document.getElementById('todaySummaryDonut');
  if (!canvas) return;
  const working = Number(summary.members_currently_working || 0);
  const checkedOut = Number(summary.members_checked_out || 0);
  const notMarked = Number(summary.members_no_attendance || 0);
  const total = Number(summary.total_members || 0);

  const totalEl = document.getElementById('donutTotalNum');
  if (totalEl) totalEl.textContent = total;
  const wEl = document.getElementById('donutLegendWorking');
  if (wEl) wEl.textContent = working;
  const cEl = document.getElementById('donutLegendCheckedOut');
  if (cEl) cEl.textContent = checkedOut;
  const nEl = document.getElementById('donutLegendNoAtt');
  if (nEl) nEl.textContent = notMarked;

  const hasData = (working + checkedOut + notMarked) > 0;
  const chartData = hasData ? [working, checkedOut, notMarked] : [1];
  const chartColors = hasData ? ['#C8F032', '#4A6596', '#E2E8F0'] : ['#E5EAF0'];

  if (todayDonutInstance) {
    todayDonutInstance.data.datasets[0].data = chartData;
    todayDonutInstance.data.datasets[0].backgroundColor = chartColors;
    todayDonutInstance.update();
    return;
  }

  todayDonutInstance = new Chart(canvas.getContext('2d'), {
    type: 'doughnut',
    data: {
      labels: hasData ? ['Working Now', 'Checked Out', 'Not Marked'] : ['No Data'],
      datasets: [{
        data: chartData,
        backgroundColor: chartColors,
        borderWidth: 2,
        borderColor: '#FFFFFF',
        hoverOffset: 4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '68%',
      plugins: {
        legend: { display: false },
        tooltip: { enabled: hasData }
      }
    }
  });
}

function renderWeeklyChart(weeklyData) {
  if (!weeklyData || weeklyData.length === 0) return;
  const ctx = document.getElementById('weeklyChart').getContext('2d');
  
  const labels = weeklyData.map(d => d.label);
  const memberCounts = weeklyData.map(d => d.members);
  const hours = weeklyData.map(d => d.hours);

  if (weeklyChartInstance) {
    weeklyChartInstance.data.labels = labels;
    weeklyChartInstance.data.datasets[0].data = memberCounts;
    weeklyChartInstance.data.datasets[1].data = hours;
    weeklyChartInstance.update();
    return;
  }

  weeklyChartInstance = new Chart(ctx, {
    type: 'line',
    data: {
      labels: labels,
      datasets: [
        {
          label: 'Active Members',
          data: memberCounts,
          borderColor: '#4A6596',
          backgroundColor: 'rgba(74, 101, 150, 0.10)',
          borderWidth: 2.5,
          pointRadius: 4,
          pointHoverRadius: 6,
          pointBackgroundColor: '#4A6596',
          pointBorderColor: '#FFFFFF',
          pointBorderWidth: 2,
          fill: true,
          tension: 0.35,
          yAxisID: 'y'
        },
        {
          label: 'Total Hours',
          data: hours,
          borderColor: '#9FCC00',
          backgroundColor: 'rgba(182, 230, 0, 0.14)',
          borderWidth: 2.5,
          pointRadius: 4,
          pointHoverRadius: 6,
          pointBackgroundColor: '#C8F032',
          pointBorderColor: '#4A6596',
          pointBorderWidth: 1.5,
          fill: true,
          tension: 0.35,
          yAxisID: 'y1'
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { position: 'top' }
      },
      scales: {
        y: {
          type: 'linear',
          display: true,
          position: 'left',
          title: { display: true, text: 'Members' },
          grid: { color: '#F1F5F9' },
          ticks: { stepSize: 1, precision: 0 },
          suggestedMin: 0,
          suggestedMax: 5
        },
        y1: {
          type: 'linear',
          display: true,
          position: 'right',
          title: { display: true, text: 'Hours' },
          grid: { drawOnChartArea: false },
          suggestedMin: 0,
          suggestedMax: 8
        }
      }
    }
  });
}

// Initial Fetch & Auto Refresh Every 15 Seconds
document.addEventListener('DOMContentLoaded', () => {
  fetchDashboardStats();
  setInterval(fetchDashboardStats, 15000);
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

