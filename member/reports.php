<?php
/**
 * VibeTrack – Member Personal Reports (Daily, Monthly, Yearly)
 * file: member/reports.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'My Attendance Reports';
$activeNav = 'reports.php';

$today = todayIST();
$currentMonth = (int) date('m');
$currentYear = (int) date('Y');

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">My Attendance Reports</h2>
    <p class="text-muted m-0">View your daily, monthly, and yearly working hours and attendance breakdown.</p>
  </div>
</div>

<!-- Filters -->
<div class="card-vt mb-4">
  <div class="row g-3 align-items-end">
    <div class="col-12 col-md-3">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Report Type</label>
      <select class="form-select" id="memberReportType">
        <option value="daily">Daily Report</option>
        <option value="monthly" selected>Monthly Report</option>
        <option value="yearly">Yearly Report</option>
      </select>
    </div>

    <div class="col-12 col-md-3 d-none" id="memberDailyWrap">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Select Date</label>
      <input type="date" class="form-control" id="memberFilterDate" value="<?= $today ?>">
    </div>

    <div class="col-12 col-md-3" id="memberMonthWrap">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Select Month</label>
      <select class="form-select" id="memberFilterMonth">
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m ?>" <?= ($m === $currentMonth) ? 'selected' : '' ?>>
            <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
          </option>
        <?php endfor; ?>
      </select>
    </div>

    <div class="col-12 col-md-3" id="memberYearWrap">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Select Year</label>
      <select class="form-select" id="memberFilterYear">
        <?php for ($y = $currentYear - 2; $y <= $currentYear + 1; $y++): ?>
          <option value="<?= $y ?>" <?= ($y === $currentYear) ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>
    </div>

    <div class="col-12 col-md-3">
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
        <div class="kpi-card-label" id="kpiLabelPrimary">Days Attended This Month</div>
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
        <div class="kpi-card-value" id="myTotalHours">0m</div>
        <div class="kpi-card-sub" id="myTotalHoursSub">Cumulative work hours</div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="bar-chart-2" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label" id="kpiLabelThird">Average Per Working Day</div>
        <div class="kpi-card-value" id="myAvgDaily">0m</div>
        <div class="kpi-card-sub" id="myAvgDailySub">Daily productivity average</div>
      </div>
    </div>
  </div>
</div>

<!-- Detailed Report Table -->
<div class="card-vt">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h5 class="mb-0" id="memberReportHeading">Monthly Attendance Breakdown</h5>
      <small class="text-muted" id="memberReportSubheading">Detailed attendance records for the selected period</small>
    </div>
    <span class="badge bg-light text-dark border" id="memberRowCountBadge">0 records</span>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-vt-dark-head" id="memberReportTable">
      <thead id="memberReportHead">
        <tr>
          <th>Date</th>
          <th>Day</th>
          <th>Check-In</th>
          <th>Check-Out</th>
          <th>Duration</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody id="memberReportBody">
        <tr>
          <td colspan="6" class="text-center text-muted py-4">Loading report...</td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<script>
const typeSel = document.getElementById('memberReportType');
const dailyWrap = document.getElementById('memberDailyWrap');
const monthWrap = document.getElementById('memberMonthWrap');
const yearWrap = document.getElementById('memberYearWrap');

function escapeHtmlRep(v) {
  return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function syncFilterVisibility() {
  const mode = typeSel.value;
  if (mode === 'daily') {
    dailyWrap.classList.remove('d-none');
    monthWrap.classList.add('d-none');
    yearWrap.classList.add('d-none');
  } else if (mode === 'monthly') {
    dailyWrap.classList.add('d-none');
    monthWrap.classList.remove('d-none');
    yearWrap.classList.remove('d-none');
  } else {
    dailyWrap.classList.add('d-none');
    monthWrap.classList.add('d-none');
    yearWrap.classList.remove('d-none');
  }
}

typeSel.addEventListener('change', () => {
  syncFilterVisibility();
  loadMemberReport();
});

async function loadMemberReport() {
  const mode = typeSel.value;
  const date = document.getElementById('memberFilterDate').value;
  const month = document.getElementById('memberFilterMonth').value;
  const year = document.getElementById('memberFilterYear').value;

  const head = document.getElementById('memberReportHead');
  const body = document.getElementById('memberReportBody');
  const countBadge = document.getElementById('memberRowCountBadge');

  try {
    if (mode === 'daily') {
      const res = await fetch(`<?= BASE_URL ?>/api/reports.php?type=daily&date=${encodeURIComponent(date)}`);
      const result = await res.json();
      if (!result.success) return;

      const rows = result.data || [];
      const first = rows[0] || null;
      document.getElementById('kpiLabelPrimary').textContent = 'Daily Status';
      document.getElementById('myDaysAttended').textContent = first ? first.status : 'No Status';
      document.getElementById('myDaysAttendedSub').textContent = `Date: ${date}`;
      document.getElementById('myTotalHours').textContent = first ? first.duration : '—';
      document.getElementById('myTotalHoursSub').textContent = 'Session duration';
      document.getElementById('kpiLabelThird').textContent = 'Check-In / Check-Out';
      document.getElementById('myAvgDaily').textContent = first ? `${first.check_in} / ${first.check_out}` : '—';
      document.getElementById('myAvgDailySub').textContent = 'Recorded timestamps (IST)';

      document.getElementById('memberReportHeading').textContent = `Daily Attendance Report (${date})`;
      document.getElementById('memberReportSubheading').textContent = 'Session timestamps and status for the selected day';
      countBadge.textContent = `${rows.length} record(s)`;

      head.innerHTML = `
        <tr>
          <th>Date</th>
          <th>Check-In</th>
          <th>Check-Out</th>
          <th>Duration</th>
          <th>Status</th>
        </tr>`;

      if (rows.length === 0) {
        body.innerHTML = `<tr><td colspan="5" class="text-center text-muted py-4">No record found for ${escapeHtmlRep(date)}.</td></tr>`;
        return;
      }

      body.innerHTML = rows.map(r => `
        <tr>
          <td class="fw-medium">${escapeHtmlRep(date)}</td>
          <td><span class="text-success fw-medium">${escapeHtmlRep(r.check_in)}</span></td>
          <td><span class="text-muted">${escapeHtmlRep(r.check_out)}</span></td>
          <td><span class="fw-bold text-dark">${escapeHtmlRep(r.duration)}</span></td>
          <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle">${escapeHtmlRep(r.status)}</span></td>
        </tr>
      `).join('');

    } else if (mode === 'monthly') {
      const [summaryRes, detailRes] = await Promise.all([
        fetch(`<?= BASE_URL ?>/api/reports.php?type=monthly&month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}`),
        fetch(`<?= BASE_URL ?>/api/reports.php?type=monthly_breakdown&month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}`)
      ]);
      const summaryJson = await summaryRes.json();
      const detailJson = await detailRes.json();
      if (!summaryJson.success) return;

      const myStats = (summaryJson.data && summaryJson.data[0]) ? summaryJson.data[0] : null;
      document.getElementById('kpiLabelPrimary').textContent = 'Days Attended This Month';
      document.getElementById('myDaysAttended').textContent = myStats ? myStats.days_attended : '0';
      document.getElementById('myDaysAttendedSub').textContent = myStats && myStats.working_days
        ? `${myStats.days_attended} of ${myStats.working_days} working days (${myStats.attendance_pct})`
        : 'Monthly attendance';
      document.getElementById('myTotalHours').textContent = myStats ? myStats.total_hours : '0m';
      document.getElementById('myTotalHoursSub').textContent = 'Cumulative monthly work hours';
      document.getElementById('kpiLabelThird').textContent = 'Average Per Working Day';
      document.getElementById('myAvgDaily').textContent = myStats ? myStats.avg_daily : '0m';
      document.getElementById('myAvgDailySub').textContent = 'Daily productivity average';

      const monthName = document.getElementById('memberFilterMonth').selectedOptions[0].text;
      document.getElementById('memberReportHeading').textContent = `Monthly Attendance Report (${monthName} ${year})`;
      document.getElementById('memberReportSubheading').textContent = 'All check-in and check-out sessions recorded during the month';

      const rows = (detailJson && detailJson.success && detailJson.data) ? detailJson.data : [];
      countBadge.textContent = `${rows.length} session(s)`;

      head.innerHTML = `
        <tr>
          <th>Date</th>
          <th>Day</th>
          <th>Check-In</th>
          <th>Check-Out</th>
          <th>Duration</th>
          <th>Status</th>
        </tr>`;

      if (rows.length === 0) {
        body.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">No attendance sessions recorded for ${escapeHtmlRep(monthName)} ${escapeHtmlRep(year)}.</td></tr>`;
        return;
      }

      body.innerHTML = rows.map(r => `
        <tr>
          <td class="fw-medium">${escapeHtmlRep(r.date)}</td>
          <td class="text-muted">${escapeHtmlRep(r.day)}</td>
          <td><span class="text-success fw-medium">${escapeHtmlRep(r.check_in)}</span></td>
          <td><span class="text-muted">${escapeHtmlRep(r.check_out)}</span></td>
          <td><span class="fw-bold text-dark">${escapeHtmlRep(r.duration)}</span></td>
          <td><span class="badge ${r.status === 'Working' ? 'badge-working' : 'badge-checked-out'}">${escapeHtmlRep(r.status)}</span></td>
        </tr>
      `).join('');

    } else {
      const [summaryRes, detailRes] = await Promise.all([
        fetch(`<?= BASE_URL ?>/api/reports.php?type=yearly&year=${encodeURIComponent(year)}`),
        fetch(`<?= BASE_URL ?>/api/reports.php?type=yearly_breakdown&year=${encodeURIComponent(year)}`)
      ]);
      const summaryJson = await summaryRes.json();
      const detailJson = await detailRes.json();
      if (!summaryJson.success) return;

      const myStats = (summaryJson.data && summaryJson.data[0]) ? summaryJson.data[0] : null;
      document.getElementById('kpiLabelPrimary').textContent = `Days Attended (${year})`;
      document.getElementById('myDaysAttended').textContent = myStats ? myStats.days_attended : '0';
      document.getElementById('myDaysAttendedSub').textContent = myStats && myStats.working_days
        ? `${myStats.days_attended} of ${myStats.working_days} working days (${myStats.attendance_pct})`
        : 'Yearly attendance';
      document.getElementById('myTotalHours').textContent = myStats ? myStats.total_hours : '0m';
      document.getElementById('myTotalHoursSub').textContent = `Cumulative work hours in ${year}`;
      document.getElementById('kpiLabelThird').textContent = 'Average Per Working Day';
      document.getElementById('myAvgDaily').textContent = myStats ? myStats.avg_daily : '0m';
      document.getElementById('myAvgDailySub').textContent = `Across ${myStats ? myStats.months_active : 0} active month(s)`;

      document.getElementById('memberReportHeading').textContent = `Yearly Attendance Report (${year})`;
      document.getElementById('memberReportSubheading').textContent = 'Month-by-month attendance summary for the selected year';

      const rows = (detailJson && detailJson.success && detailJson.data) ? detailJson.data : [];
      countBadge.textContent = `${rows.length} months`;

      head.innerHTML = `
        <tr>
          <th>Month</th>
          <th>Working Days</th>
          <th>Present</th>
          <th>Absent</th>
          <th>Total Hours</th>
          <th>Avg / Day</th>
          <th>Attendance %</th>
        </tr>`;

      body.innerHTML = rows.map(r => `
        <tr>
          <td class="fw-semibold">${escapeHtmlRep(r.month_name)}</td>
          <td><span class="badge bg-secondary-subtle text-secondary border">${escapeHtmlRep(r.working_days)}</span></td>
          <td><span class="fw-bold text-success">${escapeHtmlRep(r.days_attended)}</span></td>
          <td><span class="fw-bold text-danger">${escapeHtmlRep(r.absent_days)}</span></td>
          <td><span class="fw-bold text-primary">${escapeHtmlRep(r.total_hours)}</span></td>
          <td><span class="text-dark">${escapeHtmlRep(r.avg_daily)}</span></td>
          <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle">${escapeHtmlRep(r.attendance_pct)}</span></td>
        </tr>
      `).join('');
    }
  } catch (err) {
    if (typeof showToast === 'function') showToast('Failed to load personal report.', 'danger');
  }
}

document.getElementById('btnMemberFilter').addEventListener('click', loadMemberReport);

document.addEventListener('DOMContentLoaded', () => {
  syncFilterVisibility();
  loadMemberReport();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
