<?php
/**
 * V2C LogIn – Excel Bulk Member & Monthly Attendance Matrix Import Page
 * file: admin/excel-import.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Excel Import';
$activeNav = 'excel-import.php';

$db = getDB();
$recentImports = [];
try {
    $stmt = $db->query(
        "SELECT import_type, file_name, success_rows, failed_rows, status, created_at
         FROM import_logs
         ORDER BY id DESC
         LIMIT 6"
    );
    $recentImports = $stmt->fetchAll();
} catch (Throwable $e) {
    $recentImports = [];
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Include SheetJS for instant client-side preview -->
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Excel & CSV Import</h2>
    <p class="text-muted m-0">Download custom templates for any number of days or members, then upload to import.</p>
  </div>
</div>

<!-- Template Generators Row -->
<div class="row g-4 mb-4 align-items-stretch">
  <!-- Custom Attendance Matrix Template Generator (10, 20, 30, or custom days) -->
  <div class="col-12 col-lg-6">
    <div class="card-vt h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
          <div>
            <h5 class="mb-0">Custom Attendance Matrix Template (.xlsx)</h5>
            <small class="text-muted">Pre-filled with all active members for 10, 20, 30, or custom days.</small>
          </div>
          <span class="badge bg-success-subtle text-success border border-success-subtle text-nowrap">P / A / H Dropdowns</span>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-12 col-sm-4">
            <label class="form-label text-muted mb-1" style="font-size: 0.825rem;">Start Date</label>
            <input type="date" class="form-control" id="tplStartDate" value="<?= date('Y-m-01') ?>">
          </div>
          <div class="col-12 col-sm-3">
            <label class="form-label text-muted mb-1" style="font-size: 0.825rem;">Days (1–366)</label>
            <input type="number" class="form-control" id="tplDays" min="1" max="366" value="30">
          </div>
          <div class="col-12 col-sm-5">
            <label class="form-label text-muted mb-1 d-block" style="font-size: 0.825rem;">Quick Presets</label>
            <div class="d-flex flex-wrap gap-1">
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-preset-btn" data-days="10">10d</button>
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-preset-btn" data-days="20">20d</button>
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-preset-btn" data-days="30">30d</button>
              <button type="button" class="btn btn-sm btn-outline-secondary" id="btnPresetMonth">Full Month</button>
            </div>
          </div>
          <div class="col-12">
            <div class="small text-muted py-1">
              Includes active roster rows &amp; date columns starting from the selected date.
            </div>
          </div>
        </div>
      </div>

      <div class="mt-3 pt-2">
        <button type="button" class="btn btn-primary-vt w-100 justify-content-center" id="btnDownloadMatrixTpl">
          <i data-lucide="calendar"></i>
          <span>Download Matrix (.xlsx)</span>
        </button>
      </div>
    </div>
  </div>

  <!-- Custom Member Registration Template Generator -->
  <div class="col-12 col-lg-6">
    <div class="card-vt h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
          <div>
            <h5 class="mb-0">Member Import Template (.xlsx)</h5>
            <small class="text-muted">Pre-sequenced Member IDs &amp; Active/Inactive dropdowns.</small>
          </div>
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle text-nowrap">Bulk Registration</span>
        </div>

        <div class="row g-3 align-items-end">
          <div class="col-12 col-sm-5">
            <label class="form-label text-muted mb-1" style="font-size: 0.825rem;">Member Rows (1–200)</label>
            <input type="number" class="form-control" id="tplMemberRows" min="1" max="200" value="10">
          </div>
          <div class="col-12 col-sm-7">
            <label class="form-label text-muted mb-1 d-block" style="font-size: 0.825rem;">Quick Presets</label>
            <div class="d-flex flex-wrap gap-1">
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-member-preset" data-rows="5">5</button>
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-member-preset" data-rows="10">10</button>
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-member-preset" data-rows="20">20</button>
              <button type="button" class="btn btn-sm btn-outline-secondary tpl-member-preset" data-rows="50">50</button>
            </div>
          </div>
          <div class="col-12">
            <div class="form-check form-switch py-1 mb-0">
              <input class="form-check-input" type="checkbox" role="switch" id="tplMemberAutoIds" checked>
              <label class="form-check-label small text-muted" for="tplMemberAutoIds">Auto-fill next sequential Member IDs</label>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-3 pt-2">
        <button type="button" class="btn btn-primary-vt w-100 justify-content-center" id="btnDownloadMemberTpl">
          <i data-lucide="users"></i>
          <span>Download Member (.xlsx)</span>
        </button>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <!-- Upload Zone Card -->
  <div class="col-12 col-xl-5">
    <div class="card-vt h-100">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="mb-0">Upload Spreadsheet</h5>
        <span class="badge bg-light text-dark border" id="detectedFormatBadge">Auto-Detecting</span>
      </div>

      <form id="excelUploadForm" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="import_type" id="importTypeInput" value="auto">

        <!-- Drag & Drop Zone -->
        <div id="dropZone" class="border-2 border-dashed rounded-4 p-4 p-sm-5 text-center mb-3" style="border: 2px dashed #CBD5E1; cursor: pointer; transition: all 0.2s;">
          <input type="file" id="excelFileInput" name="excel_file" accept=".xlsx, .xls, .csv" class="d-none">
          <i data-lucide="upload-cloud" style="width: 48px; height: 48px; color: var(--navy-soft);" class="mb-2"></i>
          <h6 class="fw-semibold mb-1">Click to browse or drag file here</h6>
          <p class="text-muted mb-0" style="font-size: 0.8rem;">Supports .xlsx, .xls, and .csv (Max 10MB)</p>
          <div id="selectedFileName" class="mt-3 badge bg-primary-light text-primary px-3 py-2 d-none"></div>
        </div>

        <button type="submit" class="btn btn-lime-vt w-100 py-2 justify-content-center" id="btnUploadSubmit" disabled>
          <i data-lucide="check"></i>
          <span id="btnSubmitText">Select a File to Import</span>
        </button>
      </form>

      <!-- Import Guidelines Accordion / Toggle -->
      <div class="mt-4 pt-3 border-top">
        <h6 class="text-muted text-uppercase fw-bold mb-2" style="font-size: 0.75rem;">Supported File Formats</h6>
        
        <div class="p-3 rounded-3 mb-2" style="background: #F0F6FD; border: 1px solid #E2EAF4;">
          <div class="d-flex align-items-center gap-2 mb-1">
            <i data-lucide="calendar" style="width: 16px; height: 16px; color: var(--primary);"></i>
            <strong style="font-size: 0.85rem; color: var(--navy);">Format A: Attendance Matrix (Any Day Count)</strong>
          </div>
          <p class="text-muted mb-1" style="font-size: 0.775rem;">Columns: <code>S.No, Member ID, Name, YYYY-MM-DD, ...</code> (10, 20, 30, or any number of days)</p>
          <p class="text-muted mb-0" style="font-size: 0.775rem;">Cells: <code>P</code> (Present), <code>A</code> (Absent), <code>H</code> (Holiday). Leave blank to skip a day.</p>
        </div>

        <div class="p-3 rounded-3" style="background: #FFFFFF; border: 1px solid #E2EAF4;">
          <div class="d-flex align-items-center gap-2 mb-1">
            <i data-lucide="users" style="width: 16px; height: 16px; color: var(--secondary);"></i>
            <strong style="font-size: 0.85rem; color: var(--navy);">Format B: Bulk Member Registration</strong>
          </div>
          <p class="text-muted mb-0" style="font-size: 0.775rem;">Columns: <code>Member ID, Full Name, Email, Phone, Role, Status</code></p>
        </div>
      </div>
    </div>
  </div>

  <!-- SheetJS Client Preview / Results Card -->
  <div class="col-12 col-xl-7">
    <!-- Default Right-Panel: Quick Guide & Recent Import History (fills empty space before upload) -->
    <div class="card-vt h-100 d-flex flex-column justify-content-between" id="importGuideCard">
      <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
          <div>
            <h5 class="mb-0">Quick Import Guide &amp; History</h5>
            <small class="text-muted">Preview appears here automatically once you choose a file.</small>
          </div>
          <span class="badge bg-light text-secondary border">Ready</span>
        </div>

        <div class="row g-3 mb-4">
          <div class="col-12 col-md-4">
            <div class="p-3 rounded-3 h-100" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
              <div class="fw-bold mb-1" style="color: #13264A; font-size: 0.875rem;">1. Generate Template</div>
              <p class="text-muted mb-0" style="font-size: 0.8rem;">Pick a start date &amp; day count (10, 20, 30+) or member rows above and download <code>.xlsx</code>.</p>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="p-3 rounded-3 h-100" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
              <div class="fw-bold mb-1" style="color: #13264A; font-size: 0.875rem;">2. Fill &amp; Save</div>
              <p class="text-muted mb-0" style="font-size: 0.8rem;">Use <code>P</code> (Present), <code>A</code> (Absent), or <code>H</code> (Holiday) dropdowns, or enter new member details.</p>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="p-3 rounded-3 h-100" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
              <div class="fw-bold mb-1" style="color: #13264A; font-size: 0.875rem;">3. Preview &amp; Import</div>
              <p class="text-muted mb-0" style="font-size: 0.8rem;">Drop your file on the left to inspect parsed columns before saving to the database.</p>
            </div>
          </div>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h6 class="text-muted text-uppercase fw-bold m-0" style="font-size: 0.75rem;">Recent Import History</h6>
          <span class="text-muted small"><?= count($recentImports) ?> recent batch(es)</span>
        </div>

        <div class="table-responsive">
          <table class="table-vt">
            <thead>
              <tr>
                <th>Type</th>
                <th>File</th>
                <th>Imported</th>
                <th>Date (IST)</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recentImports)): ?>
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">No imports recorded yet.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($recentImports as $imp): ?>
                  <tr>
                    <td>
                      <?php if ($imp['import_type'] === 'attendance_matrix' || $imp['import_type'] === 'attendance'): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle">Matrix</span>
                      <?php else: ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Members</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($imp['file_name']) ?>">
                      <?= htmlspecialchars($imp['file_name']) ?>
                    </td>
                    <td>
                      <span class="fw-bold text-success"><?= (int) $imp['success_rows'] ?></span>
                      <?php if ((int) $imp['failed_rows'] > 0): ?>
                        <span class="text-danger small ms-1">(<?= (int) $imp['failed_rows'] ?> err)</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-muted small"><?= toIST($imp['created_at'], 'd M, h:i A') ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Preview Box -->
    <div class="card-vt mb-4" id="previewContainer" style="display: none;">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="mb-0">File Preview (<span id="previewRowCount">0</span> rows)</h5>
        <span class="badge bg-light text-dark border">Client-side Verification</span>
      </div>
      <div class="table-responsive" style="max-height: 280px; overflow-y: auto;">
        <table class="table-vt" id="previewTable">
          <thead></thead>
          <tbody></tbody>
        </table>
      </div>
    </div>

    <!-- Import Results Box (Displayed after successful server upload) -->
    <div class="card-vt" id="importResultsContainer" style="display: none;">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h5 class="mb-0 text-success" id="resultsTitle">Import Complete! 🎉</h5>
          <small class="text-muted" id="resultsSubtitle">Details of processed data are shown below.</small>
        </div>
        <button class="btn btn-sm btn-outline-secondary" onclick="printResults()">
          <i data-lucide="printer"></i> Print / Save Report
        </button>
      </div>

      <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
        <table class="table-vt" id="resultsTable">
          <thead id="resultsTableHead"></thead>
          <tbody id="resultsTableBody"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
// Custom Attendance Matrix Template Generator
const tplStartDateEl = document.getElementById('tplStartDate');
const tplDaysEl = document.getElementById('tplDays');

document.querySelectorAll('.tpl-preset-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    tplDaysEl.value = btn.getAttribute('data-days');
  });
});

document.getElementById('btnPresetMonth').addEventListener('click', () => {
  const val = tplStartDateEl.value;
  const dt = val ? new Date(val + 'T00:00:00') : new Date();
  const daysInMonth = new Date(dt.getFullYear(), dt.getMonth() + 1, 0).getDate();
  tplDaysEl.value = daysInMonth;
});

document.getElementById('btnDownloadMatrixTpl').addEventListener('click', () => {
  const startDate = tplStartDateEl.value || '<?= date('Y-m-01') ?>';
  let days = parseInt(tplDaysEl.value, 10);
  if (isNaN(days) || days < 1) days = 1;
  if (days > 366) days = 366;
  tplDaysEl.value = days;
  const url = `<?= BASE_URL ?>/api/excel-import.php?action=template_matrix&start_date=${encodeURIComponent(startDate)}&days=${days}`;
  window.location.href = url;
});

// Custom Member Template Generator
const tplMemberRowsEl = document.getElementById('tplMemberRows');
const tplMemberAutoIdsEl = document.getElementById('tplMemberAutoIds');

document.querySelectorAll('.tpl-member-preset').forEach(btn => {
  btn.addEventListener('click', () => {
    tplMemberRowsEl.value = btn.getAttribute('data-rows');
  });
});

document.getElementById('btnDownloadMemberTpl').addEventListener('click', () => {
  let rows = parseInt(tplMemberRowsEl.value, 10);
  if (isNaN(rows) || rows < 1) rows = 10;
  if (rows > 200) rows = 200;
  tplMemberRowsEl.value = rows;
  const autoIds = tplMemberAutoIdsEl.checked ? 1 : 0;
  window.location.href = `<?= BASE_URL ?>/api/excel-import.php?action=template&rows=${rows}&auto_ids=${autoIds}`;
});

const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('excelFileInput');
const selectedFileName = document.getElementById('selectedFileName');
const uploadBtn = document.getElementById('btnUploadSubmit');
const btnSubmitText = document.getElementById('btnSubmitText');
const detectedFormatBadge = document.getElementById('detectedFormatBadge');
const importTypeInput = document.getElementById('importTypeInput');
const previewContainer = document.getElementById('previewContainer');
let currentSelectedFile = null;

dropZone.addEventListener('click', () => fileInput.click());

['dragenter', 'dragover'].forEach(eventName => {
  dropZone.addEventListener(eventName, (e) => {
    e.preventDefault();
    dropZone.style.borderColor = 'var(--primary)';
    dropZone.style.background = 'var(--primary-light)';
  }, false);
});

['dragleave', 'drop'].forEach(eventName => {
  dropZone.addEventListener(eventName, (e) => {
    e.preventDefault();
    dropZone.style.borderColor = '#CBD5E1';
    dropZone.style.background = '#FFFFFF';
  }, false);
});

dropZone.addEventListener('drop', (e) => {
  const dt = e.dataTransfer;
  const files = dt.files;
  if (files.length) {
    fileInput.files = files;
    handleFileSelected(files[0]);
  }
});

fileInput.addEventListener('change', () => {
  if (fileInput.files.length) {
    handleFileSelected(fileInput.files[0]);
  }
});

function handleFileSelected(file) {
  currentSelectedFile = file;
  selectedFileName.textContent = `📄 ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
  selectedFileName.classList.remove('d-none');
  uploadBtn.disabled = false;

  // Read preview via SheetJS
  const reader = new FileReader();
  reader.onload = (e) => {
    try {
      const data = new Uint8Array(e.target.result);
      const workbook = XLSX.read(data, { type: 'array' });
      const firstSheet = workbook.SheetNames[0];
      const worksheet = workbook.Sheets[firstSheet];
      const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });

      if (jsonData.length > 0) {
        detectAndRenderPreview(jsonData);
      }
    } catch (err) {
      console.error('SheetJS parse error:', err);
    }
  };
  reader.readAsArrayBuffer(file);
}

function formatHeaderPreview(val) {
  if (typeof val === 'number' && val >= 25569 && val <= 80000 && XLSX.SSF) {
    const parsed = XLSX.SSF.parse_date_code(val);
    if (parsed && parsed.y && parsed.m && parsed.d) {
      return `${parsed.y}-${String(parsed.m).padStart(2, '0')}-${String(parsed.d).padStart(2, '0')}`;
    }
  }
  return val !== undefined && val !== null ? String(val).trim() : '';
}

function isDateHeaderValue(val) {
  const s = formatHeaderPreview(val);
  return /^\d{4}[-\/]\d{2}[-\/]\d{2}$/.test(s) || /^\d{1,2}[-\/]\d{1,2}[-\/]\d{2,4}$/.test(s);
}

function detectAndRenderPreview(rows) {
  const header = rows[0] || [];
  const col0 = String(header[0] || '').toLowerCase().trim();
  const col1 = String(header[1] || '').toLowerCase().trim();

  const hasSNo = ['s.no', 'sno', 'sl no', 'sl.no', 's no'].some(k => col0.includes(k));
  const hasMemberIdCol = ['member id', 'member_id', 'memberid', 'id', 'code'].includes(col1);
  const firstDateCol = hasMemberIdCol ? 3 : 2;
  const isMatrix = hasSNo && (col1.includes('name') || hasMemberIdCol) && isDateHeaderValue(header[firstDateCol]);

  let dateColCount = 0;
  if (isMatrix) {
    for (let i = firstDateCol; i < header.length; i++) {
      if (isDateHeaderValue(header[i])) dateColCount++;
    }
    detectedFormatBadge.textContent = `Attendance Matrix (${dateColCount} days)`;
    detectedFormatBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
    btnSubmitText.textContent = `Process & Import Attendance (${dateColCount} Days)`;
    importTypeInput.value = 'matrix';
  } else {
    detectedFormatBadge.textContent = 'Member Registration List';
    detectedFormatBadge.className = 'badge bg-primary-subtle text-primary border border-primary-subtle';
    btnSubmitText.textContent = 'Process & Register Members';
    importTypeInput.value = 'members';
  }

  const dataRows = rows.slice(1, 12); // Show up to 12 rows
  const thead = document.querySelector('#previewTable thead');
  const tbody = document.querySelector('#previewTable tbody');

  thead.innerHTML = `<tr>${header.map(h => `<th style="white-space: nowrap;">${formatHeaderPreview(h)}</th>`).join('')}</tr>`;
  tbody.innerHTML = dataRows.map(r => `<tr>${header.map((_, idx) => `<td style="white-space: nowrap;">${r[idx] !== undefined && r[idx] !== null ? r[idx] : ''}</td>`).join('')}</tr>`).join('');

  document.getElementById('previewRowCount').textContent = rows.length - 1;
  const guideCard = document.getElementById('importGuideCard');
  if (guideCard) guideCard.style.display = 'none';
  previewContainer.style.display = 'block';
  if (window.lucide) lucide.createIcons();
}

// Upload Form Submission
document.getElementById('excelUploadForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  uploadBtn.disabled = true;
  const originalText = btnSubmitText.textContent;
  btnSubmitText.textContent = 'Processing import...';

  const formData = new FormData(this);
  if (currentSelectedFile) {
    formData.set('excel_file', currentSelectedFile);
  }

  try {
    const res = await fetch('<?= BASE_URL ?>/api/excel-import.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();

    if (result.success) {
      showToast(result.message, 'success');
      displayResults(result.data);
    } else {
      showToast(result.message || 'Import failed.', 'danger');
      if (result.data && result.data.errors && result.data.errors.length) {
        alert(result.data.errors.join('\n'));
      }
    }
  } catch (err) {
    showToast('Failed to upload and process Excel file.', 'danger');
  } finally {
    uploadBtn.disabled = false;
    btnSubmitText.textContent = originalText;
    if (window.lucide) lucide.createIcons();
  }
});

function displayResults(data) {
  const container = document.getElementById('importResultsContainer');
  const title = document.getElementById('resultsTitle');
  const subtitle = document.getElementById('resultsSubtitle');
  const thead = document.getElementById('resultsTableHead');
  const tbody = document.getElementById('resultsTableBody');

  if (data.format === 'monthly_matrix' || data.is_matrix) {
    title.textContent = 'Attendance Matrix Imported! 🎉';
    const warnCount = (data.unmatched || []).length;
    subtitle.textContent = `${data.days_count || 0} days processed • ${data.records_added || 0} added, ${data.records_updated || 0} updated across ${data.members_count || data.members_matched || 0} members.` + (warnCount ? ` (${warnCount} unmatched row(s))` : '');
    
    thead.innerHTML = `
      <tr>
        <th>S.No</th>
        <th>Member ID</th>
        <th>Name</th>
        <th>Working Days</th>
        <th>Present</th>
        <th>Absent</th>
        <th>Attendance %</th>
      </tr>
    `;

    tbody.innerHTML = (data.members || []).map(m => `
      <tr>
        <td>${m.s_no}</td>
        <td><span class="badge bg-light text-dark border">${m.member_id}</span></td>
        <td class="fw-medium">${m.full_name}</td>
        <td>${m.working_days}</td>
        <td><span class="text-success fw-bold">${m.present}</span></td>
        <td><span class="text-danger fw-bold">${m.absent}</span></td>
        <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle">${(m.percentage * 100).toFixed(1)}%</span></td>
      </tr>
    `).join('');
  } else {
    title.textContent = 'Members Registered Successfully! 🎉';
    subtitle.textContent = 'Temporary credentials generated below. Share these with members.';

    thead.innerHTML = `
      <tr>
        <th>Member ID</th>
        <th>Name</th>
        <th>Email</th>
        <th>Temp Password</th>
      </tr>
    `;

    tbody.innerHTML = (data.members || []).map(m => `
      <tr>
        <td><span class="badge bg-light text-dark border">${m.member_id}</span></td>
        <td class="fw-medium">${m.full_name}</td>
        <td>${m.email}</td>
        <td><code class="px-2 py-1 rounded bg-light border text-danger fw-bold">${m.temp_password}</code></td>
      </tr>
    `).join('');
  }

  container.style.display = 'block';
  if (window.lucide) lucide.createIcons();
}

function printResults() {
  window.print();
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
