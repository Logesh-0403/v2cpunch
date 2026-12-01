<?php
/**
 * VibeTrack – Attendance Reports
 * file: admin/reports.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Attendance Reports';
$activeNav = 'reports.php';

$db = getDB();

// Fetch active members for filter dropdown
$stmt = $db->query("SELECT id, member_id, full_name FROM members WHERE is_active = 1 ORDER BY member_id ASC");
$allMembers = $stmt->fetchAll();

$today = todayIST();
$currentYear = (int) date('Y');
$currentMonth = (int) date('m');

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Attendance Reports</h2>
    <p class="text-muted m-0">Generate, analyze, and export daily, weekly, monthly, and yearly team attendance data.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button class="btn btn-outline-success" id="btnExportExcel">
      <i data-lucide="file-spreadsheet"></i>
      <span>Export Excel</span>
    </button>
    <button class="btn btn-outline-primary" id="btnExportCsv">
      <i data-lucide="table"></i>
      <span>Export CSV</span>
    </button>
    <button class="btn btn-outline-danger" id="btnExportPdf">
      <i data-lucide="file-text"></i>
      <span>Export PDF</span>
    </button>
  </div>
</div>

<!-- Report Filter Card -->
<div class="card-vt mb-4">
  <div class="row g-3 align-items-end">
    <!-- Report Type -->
    <div class="col-12 col-md-3">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Report Mode</label>
      <select class="form-select" id="filterReportType">
        <option value="daily" selected>Daily Session Report</option>
        <option value="monthly">Monthly Summary</option>
      </select>
    </div>

    <!-- Date for Daily -->
    <div class="col-12 col-md-3" id="dailyDateWrap">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Attendance Date</label>
      <input type="date" class="form-control" id="filterDate" value="<?= $today ?>">
    </div>

    <!-- Month for Monthly -->
    <div class="col-12 col-md-3 d-none" id="monthlyDateWrap">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Month & Year</label>
      <div class="d-flex gap-2">
        <select class="form-select" id="filterMonth">
          <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= ($m === $currentMonth) ? 'selected' : '' ?>>
              <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
            </option>
          <?php endfor; ?>
        </select>
        <select class="form-select" id="filterYear">
          <?php for ($y = $currentYear - 2; $y <= $currentYear + 1; $y++): ?>
            <option value="<?= $y ?>" <?= ($y === $currentYear) ? 'selected' : '' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
    </div>

    <!-- Member Filter -->
    <div class="col-12 col-md-3">
      <label class="form-label text-muted" style="font-size: 0.825rem;">Filter by Member</label>
      <select class="form-select" id="filterMember">
        <option value="">All Team Members</option>
        <?php foreach ($allMembers as $m): ?>
          <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['member_id'] . ' - ' . $m['full_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Submit button -->
    <div class="col-12 col-md-3">
      <button class="btn btn-primary-vt w-100" id="btnApplyFilter">
        <i data-lucide="filter"></i>
        <span>Generate Report</span>
      </button>
    </div>
  </div>
</div>

<!-- Dynamic Report Summary Cards (Unified KPI Theme) -->
<div class="row g-3 mb-4" id="reportSummaryCardsRow" style="display: none;">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="file-text" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label" id="kpiLabel1">Total Records</div>
        <div class="kpi-card-value" id="kpiVal1">0</div>
        <div class="kpi-card-sub" id="kpiSub1">Matching criteria</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="user-check" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label" id="kpiLabel2">Present / Working</div>
        <div class="kpi-card-value text-success" id="kpiVal2">0</div>
        <div class="kpi-card-sub" id="kpiSub2">Active sessions</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="check-circle-2" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label" id="kpiLabel3">Completed</div>
        <div class="kpi-card-value" id="kpiVal3">0</div>
        <div class="kpi-card-sub" id="kpiSub3">Checked out</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label" id="kpiLabel4">Total Hours</div>
        <div class="kpi-card-value" style="font-size: 1.25rem;" id="kpiVal4">0h 0m</div>
        <div class="kpi-card-sub" id="kpiSub4">Aggregate work time</div>
      </div>
    </div>
  </div>
</div>

<!-- Report Table Card -->
<div class="card-vt">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
      <h5 class="mb-0" id="reportHeading">Daily Attendance Overview</h5>
      <span class="badge bg-light text-dark border" id="rowCountBadge">0 records</span>
    </div>

    <!-- Live Filter & Sort Controls -->
    <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-2">
      <div class="input-group input-group-sm" style="max-width: 200px;">
        <span class="input-group-text bg-light border-end-0 text-muted"><i data-lucide="search" style="width: 14px; height: 14px;"></i></span>
        <input type="text" class="form-control border-start-0 ps-0 table-search-input" data-table="#reportTable" placeholder="Filter report...">
      </div>
      <div class="d-flex align-items-center gap-1">
        <label class="text-muted text-nowrap mb-0" style="font-size: 0.8rem;"><i data-lucide="arrow-up-down" style="width: 12px; height: 12px;"></i> Sort:</label>
        <select class="form-select form-select-sm table-sort-select" data-table="#reportTable" style="min-width: 180px;">
          <option value="1:asc:str">Full Name (A to Z)</option>
          <option value="1:desc:str">Full Name (Z to A)</option>
          <option value="0:asc:str">Member ID (Ascending)</option>
          <option value="0:desc:str">Member ID (Descending)</option>
          <option value="4:desc:num">Duration / Total Hours</option>
          <option value="5:asc:str">Status</option>
        </select>
      </div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-sortable" id="reportTable">
      <thead id="reportTableHead">
        <tr>
          <th class="sortable" data-sort-type="str">Member ID</th>
          <th class="sortable" data-sort-type="str">Full Name</th>
          <th class="sortable" data-sort-type="num">Check-In</th>
          <th class="sortable" data-sort-type="num">Check-Out</th>
          <th class="sortable" data-sort-type="num">Duration</th>
          <th class="sortable" data-sort-type="str">Status</th>
        </tr>
      </thead>
      <tbody id="reportTableBody">
        <tr>
          <td colspan="6" class="text-center text-muted py-4">Click "Generate Report" to view attendance data.</td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<script>
const reportTypeSelect = document.getElementById('filterReportType');
const dailyDateWrap = document.getElementById('dailyDateWrap');
const monthlyDateWrap = document.getElementById('monthlyDateWrap');

reportTypeSelect.addEventListener('change', () => {
  if (reportTypeSelect.value === 'daily') {
    dailyDateWrap.classList.remove('d-none');
    monthlyDateWrap.classList.add('d-none');
  } else {
    dailyDateWrap.classList.add('d-none');
    monthlyDateWrap.classList.remove('d-none');
  }
});

async function loadReport() {
  const type = reportTypeSelect.value;
  const memberId = document.getElementById('filterMember').value;
  const date = document.getElementById('filterDate').value;
  const month = document.getElementById('filterMonth').value;
  const year = document.getElementById('filterYear').value;

  let url = `<?= BASE_URL ?>/api/reports.php?type=${type}&member_id=${memberId}`;
  if (type === 'daily') {
    url += `&date=${date}`;
    document.getElementById('reportHeading').textContent = `Daily Attendance Report (${date})`;
  } else {
    url += `&month=${month}&year=${year}`;
    document.getElementById('reportHeading').textContent = `Monthly Attendance Summary (${month}/${year})`;
  }

  try {
    const res = await fetch(url);
    const result = await res.json();
    if (!result.success) return;

    renderReportTable(type, result.data);
  } catch (err) {
    showToast('Failed to load report data.', 'danger');
  }
}

function renderReportTable(type, data) {
  const thead = document.getElementById('reportTableHead');
  const tbody = document.getElementById('reportTableBody');
  document.getElementById('rowCountBadge').textContent = `${data.length} records`;

  const summaryRow = document.getElementById('reportSummaryCardsRow');
  if (data && data.length > 0) {
    summaryRow.style.display = 'flex';
    if (type === 'daily') {
      const working = data.filter(r => r.status === 'Working').length;
      const completed = data.filter(r => r.status === 'Completed').length;
      document.getElementById('kpiLabel1').textContent = 'Total Records';
      document.getElementById('kpiVal1').textContent = data.length;
      document.getElementById('kpiSub1').textContent = 'Daily sessions';

      document.getElementById('kpiLabel2').textContent = 'Present / Working';
      document.getElementById('kpiVal2').textContent = working;
      document.getElementById('kpiSub2').textContent = 'Currently clocked in';

      document.getElementById('kpiLabel3').textContent = 'Completed';
      document.getElementById('kpiVal3').textContent = completed;
      document.getElementById('kpiSub3').textContent = 'Checked out';

      document.getElementById('kpiLabel4').textContent = 'Date Target';
      document.getElementById('kpiVal4').textContent = document.getElementById('filterDate').value;
      document.getElementById('kpiSub4').textContent = 'Attendance date';
    } else {
      let totalSessions = 0;
      let commonWorking = (data.length > 0 && data[0].working_days) ? data[0].working_days : 0;
      data.forEach(r => { totalSessions += parseInt(r.sessions) || 0; });
      document.getElementById('kpiLabel1').textContent = 'Members Listed';
      document.getElementById('kpiVal1').textContent = data.length;
      document.getElementById('kpiSub1').textContent = 'In monthly report';

      document.getElementById('kpiLabel2').textContent = 'Total Working Days';
      document.getElementById('kpiVal2').textContent = commonWorking;
      document.getElementById('kpiSub2').textContent = 'Common to all (highest)';

      document.getElementById('kpiLabel3').textContent = 'Total Sessions';
      document.getElementById('kpiVal3').textContent = totalSessions;
      document.getElementById('kpiSub3').textContent = 'Month total';

      document.getElementById('kpiLabel4').textContent = 'Scope';
      document.getElementById('kpiVal4').textContent = `${data.length} roster`;
      document.getElementById('kpiSub4').textContent = 'Monthly summary';
    }
    if (window.lucide) lucide.createIcons();
  } else {
    summaryRow.style.display = 'none';
  }

  if (type === 'daily') {
    thead.innerHTML = `
      <tr>
        <th class="sortable" data-sort-type="str">Member ID</th>
        <th class="sortable" data-sort-type="str">Full Name</th>
        <th class="sortable" data-sort-type="num">Check-In</th>
        <th class="sortable" data-sort-type="num">Check-Out</th>
        <th class="sortable" data-sort-type="num">Duration</th>
        <th class="sortable" data-sort-type="str">Status</th>
      </tr>
    `;

    if (data.length === 0) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">No records found for the selected criteria.</td></tr>`;
      return;
    }

    tbody.innerHTML = data.map(r => {
      const isNoScan = (r.status === 'Absent' || r.status === 'Holiday' || r.status === 'No Status');
      let badgeCls = 'badge-working';
      if (r.status === 'Completed') badgeCls = 'badge-checked-out';
      else if (r.status === 'Absent') badgeCls = 'bg-danger text-white';
      else if (r.status === 'Holiday') badgeCls = 'bg-warning text-dark';
      else if (r.status === 'No Status') badgeCls = 'bg-light text-secondary border';

      return `
      <tr>
        <td><span class="badge bg-light text-dark border">${r.member_code}</span></td>
        <td class="fw-medium">${r.full_name}</td>
        <td><span class="${isNoScan ? 'text-muted' : 'text-success fw-medium'}">${r.check_in}</span></td>
        <td><span class="${r.status === 'Working' ? 'text-primary fw-bold' : 'text-muted'}">${r.check_out}</span></td>
        <td><span class="${isNoScan ? 'text-muted' : 'fw-bold text-dark'}">${r.duration}</span></td>
        <td>
          <span class="badge ${badgeCls}">${r.status}</span>
        </td>
      </tr>
    `;
    }).join('');
  } else {
    thead.innerHTML = `
      <tr>
        <th class="sortable" data-sort-type="str">Member ID</th>
        <th class="sortable" data-sort-type="str">Full Name</th>
        <th class="sortable" data-sort-type="num">Working Days</th>
        <th class="sortable" data-sort-type="num">Present</th>
        <th class="sortable" data-sort-type="num">Absent</th>
        <th class="sortable" data-sort-type="num">Total Hours</th>
        <th class="sortable" data-sort-type="num">Attendance %</th>
      </tr>
    `;

    if (data.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">No records found for this month.</td></tr>`;
      return;
    }

    tbody.innerHTML = data.map(r => `
      <tr>
        <td><span class="badge bg-light text-dark border">${r.member_code}</span></td>
        <td class="fw-medium">${r.full_name}</td>
        <td><span class="badge bg-secondary-subtle text-secondary border fw-bold">${r.working_days}</span></td>
        <td><span class="fw-bold text-success">${r.days_attended}</span></td>
        <td><span class="fw-bold text-danger">${r.absent_days ?? 0}</span></td>
        <td><span class="fw-bold text-primary">${r.total_hours}</span></td>
        <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle">${r.attendance_pct ?? '0%'}</span></td>
      </tr>
    `).join('');
  }

  if (window.initTableSorting) {
    initTableSorting();
  }
}

document.getElementById('btnApplyFilter').addEventListener('click', loadReport);

// Export to Excel trigger
document.getElementById('btnExportExcel').addEventListener('click', () => {
  const type = reportTypeSelect.value;
  const memberId = document.getElementById('filterMember').value;
  const date = document.getElementById('filterDate').value;
  const month = document.getElementById('filterMonth').value;
  const year = document.getElementById('filterYear').value;

  window.location.href = `<?= BASE_URL ?>/api/reports.php?type=${type}&export=excel&member_id=${memberId}&date=${date}&month=${month}&year=${year}`;
});

// Export to CSV trigger
document.getElementById('btnExportCsv').addEventListener('click', () => {
  const type = reportTypeSelect.value;
  const memberId = document.getElementById('filterMember').value;
  const date = document.getElementById('filterDate').value;
  const month = document.getElementById('filterMonth').value;
  const year = document.getElementById('filterYear').value;

  window.location.href = `<?= BASE_URL ?>/api/reports.php?type=${type}&export=csv&member_id=${memberId}&date=${date}&month=${month}&year=${year}`;
});

// Export to PDF trigger
document.getElementById('btnExportPdf').addEventListener('click', () => {
  const type = reportTypeSelect.value;
  const memberId = document.getElementById('filterMember').value;
  const date = document.getElementById('filterDate').value;
  const month = document.getElementById('filterMonth').value;
  const year = document.getElementById('filterYear').value;

  window.location.href = `<?= BASE_URL ?>/api/reports.php?type=${type}&export=pdf&member_id=${memberId}&date=${date}&month=${month}&year=${year}`;
});

document.addEventListener('DOMContentLoaded', () => {
  loadReport();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
