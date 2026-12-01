<?php
/**
 * VibeTrack – Member Personal Reports
 * file: member/reports.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'My Attendance Reports';
$activeNav = 'reports.php';

$currentMonth = (int) date('m');
$currentYear = (int) date('Y');

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">My Attendance Reports</h2>
    <p class="text-muted m-0">Track your personal working hours, completed sessions, and attendance history.</p>
  </div>
</div>

<!-- Filters -->
<div class="card-vt mb-4">
  <div class="row g-3 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Select Month</label>
      <select class="form-select" id="memberFilterMonth">
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m ?>" <?= ($m === $currentMonth) ? 'selected' : '' ?>>
            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
          </option>
        <?php endfor; ?>
      </select>
    </div>

    <div class="col-12 col-md-4">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Select Year</label>
      <select class="form-select" id="memberFilterYear">
        <?php for ($y = $currentYear - 2; $y <= $currentYear + 1; $y++): ?>
          <option value="<?= $y ?>" <?= ($y === $currentYear) ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </div>

    <div class="col-12 col-md-4">
      <button class="btn btn-primary-vt w-100" id="btnMemberFilter">
        <i data-lucide="filter"></i>
        <span>Load My Report</span>
      </button>
    </div>
  </div>
</div>

<!-- Report Summary Cards (Unified KPI Theme) -->
<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="calendar-check" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Days Attended This Month</div>
        <div class="kpi-card-value text-success" id="myDaysAttended">0</div>
        <div class="kpi-card-sub" id="myDaysAttendedSub">Monthly attendance</div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Hours Clocked</div>
        <div class="kpi-card-value" id="myTotalHours">0h 0m</div>
        <div class="kpi-card-sub">Cumulative work hours</div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="bar-chart-2" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Average Per Working Day</div>
        <div class="kpi-card-value" id="myAvgDaily">0h 0m</div>
        <div class="kpi-card-sub">Daily productivity average</div>
      </div>
    </div>
  </div>
</div>

<script>
async function loadMemberReport() {
  const month = document.getElementById('memberFilterMonth').value;
  const year = document.getElementById('memberFilterYear').value;

  try {
    const res = await fetch(`<?= BASE_URL ?>/api/reports.php?type=monthly&month=${month}&year=${year}`);
    const result = await res.json();
    if (!result.success) return;

    if (result.data && result.data.length > 0) {
      const myStats = result.data[0];
      document.getElementById('myDaysAttended').textContent = myStats.days_attended;
      document.getElementById('myTotalHours').textContent = myStats.total_hours;
      document.getElementById('myAvgDaily').textContent = myStats.avg_daily;
      if (myStats.working_days) {
        document.getElementById('myDaysAttendedSub').textContent = `${myStats.days_attended} of ${myStats.working_days} working days (${myStats.attendance_pct})`;
      }
    } else {
      document.getElementById('myDaysAttended').textContent = '0';
      document.getElementById('myDaysAttendedSub').textContent = 'Monthly attendance';
      document.getElementById('myTotalHours').textContent = '0h 0m';
      document.getElementById('myAvgDaily').textContent = '0h 0m';
    }
  } catch (err) {
    showToast('Failed to load personal report.', 'danger');
  }
}

document.getElementById('btnMemberFilter').addEventListener('click', loadMemberReport);

document.addEventListener('DOMContentLoaded', () => {
  loadMemberReport();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

