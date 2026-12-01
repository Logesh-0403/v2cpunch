<?php
/**
 * V2C LogIn – Attendance System Settings & Google Sheets Real-Time Integration
 * file: admin/settings.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/GoogleSheetsSync.php';
requireAdmin();

$pageTitle = 'Attendance Settings';
$activeNav = 'settings.php';

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();

    $settingsToUpdate = [
        'attendance_window_start'      => clean($_POST['attendance_window_start'] ?? '13:00'),
        'attendance_window_end'        => clean($_POST['attendance_window_end'] ?? '18:00'),
        'expected_check_in_time'       => clean($_POST['expected_check_in_time'] ?? '13:00'),
        'slightly_late_threshold_mins' => clean($_POST['slightly_late_threshold_mins'] ?? '30'),
        'qr_expiry_minutes'            => clean($_POST['qr_expiry_minutes'] ?? '60'),
        'short_session_threshold'      => clean($_POST['short_session_threshold'] ?? '120'),
        'long_session_threshold'       => clean($_POST['long_session_threshold'] ?? '480'),
        'app_name'                     => clean($_POST['app_name'] ?? 'V2C LogIn'),
        'timezone'                     => clean($_POST['timezone'] ?? 'Asia/Kolkata'),
        'google_sheets_sync_enabled'   => isset($_POST['google_sheets_sync_enabled']) ? '1' : '0',
        'google_sheets_webhook_url'    => clean($_POST['google_sheets_webhook_url'] ?? '')
    ];

    foreach ($settingsToUpdate as $key => $val) {
        setSetting($db, $key, $val, $adminId);
    }
    logActivity($db, 'admin', $adminId, 'update_settings', 'settings', null, 'Updated attendance and Google Sheets settings');
    $message = 'Settings updated successfully!';
}

$gsheetsEnabled = getSetting($db, 'google_sheets_sync_enabled', '0') === '1';
$gsheetsWebhookUrl = getSetting($db, 'google_sheets_webhook_url', '');
$appsScriptCode = GoogleSheetsSync::getAppsScriptCode();

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1" style="color: #13264A; font-weight: 700;">System Settings</h2>
    <p class="text-muted m-0">Configure attendance rules, QR parameters, and Real-Time Google Sheets synchronization.</p>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert" style="background: #EBF8DA; border-color: #B6E600; color: #13264A; font-weight: 600;">
    <i data-lucide="check-circle-2" style="width: 20px; height: 20px; color: #5B8800;"></i>
    <div><?= htmlspecialchars($message) ?></div>
    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<form method="POST" id="settingsForm">
  <?= csrfField() ?>

  <div class="row g-4">
    <!-- Left Column: Attendance Parameters -->
    <div class="col-12 col-xl-6">
      <div class="card-vt h-100 p-3 p-sm-4" style="background: #FFFFFF; border-radius: 16px; border: 1px solid #E5EBF4; box-shadow: 0 4px 18px rgba(19, 38, 74, 0.04);">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3 pb-2 border-bottom">
          <div class="rounded-3 p-2 d-flex align-items-center justify-content-center" style="background: #EBF2FC; color: #13264A;">
            <i data-lucide="sliders" style="width: 20px; height: 20px;"></i>
          </div>
          <h5 class="fw-bold m-0" style="color: #13264A;">Attendance & Scan Rules</h5>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" style="color: #13264A;">Application Display Name</label>
          <input type="text" name="app_name" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'app_name', 'V2C LogIn')) ?>" required>
        </div>

        <div class="p-3 mb-3 rounded-3" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
          <h6 class="fw-bold mb-2 d-flex align-items-center gap-1" style="color: #13264A; font-size: 0.9rem;">
            <i data-lucide="clock" style="width: 16px; height: 16px; color: #13264A;"></i> Afternoon Attendance Window
          </h6>
          <p class="text-muted mb-3" style="font-size: 0.825rem;">
            Attendance QR scanning is restricted to this window. Scans outside this window require admin authorization.
          </p>
          <div class="row g-2">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold small">Window Opens (HH:MM)</label>
              <input type="time" name="attendance_window_start" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'attendance_window_start', '13:00')) ?>" required>
              <small class="text-muted">Default: 13:00 (1:00 PM IST)</small>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold small">Window Closes (HH:MM)</label>
              <input type="time" name="attendance_window_end" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'attendance_window_end', '18:00')) ?>" required>
              <small class="text-muted">Default: 18:00 (6:00 PM IST)</small>
            </div>
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold" style="color: #13264A;">Target Check-In Time</label>
            <input type="time" name="expected_check_in_time" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'expected_check_in_time', '13:00')) ?>" required>
            <small class="text-muted">At or before = <strong>On-Time Entry</strong>.</small>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold" style="color: #13264A;">Slightly Late Window (Mins)</label>
            <input type="number" name="slightly_late_threshold_mins" class="form-control" min="1" max="180" value="<?= htmlspecialchars(getSetting($db, 'slightly_late_threshold_mins', '30')) ?>" required>
            <small class="text-muted">Up to this = <strong>Slightly Late</strong>; after = <strong>Very Late</strong>.</small>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" style="color: #13264A;">QR Code Default Validity (Minutes)</label>
          <input type="number" name="qr_expiry_minutes" class="form-control" min="5" max="1440" value="<?= htmlspecialchars(getSetting($db, 'qr_expiry_minutes', '60')) ?>" required>
          <small class="text-muted">Fixed daily QR stays active; expires only when manually refreshed by admin.</small>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold" style="color: #13264A;">Short Session (Mins)</label>
            <input type="number" name="short_session_threshold" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'short_session_threshold', '120')) ?>" required>
            <small class="text-muted">&lt; this triggers funny short-stay punchlines.</small>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold" style="color: #13264A;">Long Session (Mins)</label>
            <input type="number" name="long_session_threshold" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'long_session_threshold', '480')) ?>" required>
            <small class="text-muted">&gt; this (8h) triggers overtime punchlines.</small>
          </div>
        </div>

        <div class="mb-4">
          <label class="form-label fw-semibold" style="color: #13264A;">Display Timezone</label>
          <input type="text" name="timezone" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'timezone', 'Asia/Kolkata')) ?>" required>
          <small class="text-muted">Timestamps are converted to this timezone for team display.</small>
        </div>

        <button type="submit" class="btn btn-primary-vt w-100 py-2.5 fw-bold" style="background: #13264A; border-color: #13264A;">
          <i data-lucide="save"></i>
          <span>Save All Settings</span>
        </button>
      </div>
    </div>

    <!-- Right Column: Google Sheets Real-Time Auto-Sync (Option 3) -->
    <div class="col-12 col-xl-6">
      <div class="card-vt h-100 p-3 p-sm-4" style="background: #FFFFFF; border-radius: 16px; border: 1px solid #E5EBF4; box-shadow: 0 4px 18px rgba(19, 38, 74, 0.04);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
          <div class="d-flex align-items-center gap-2 min-w-0">
            <div class="rounded-3 p-2 d-flex align-items-center justify-content-center flex-shrink-0" style="background: #EBF8DA; color: #2E5388;">
              <i data-lucide="table" style="width: 20px; height: 20px; color: #5B8800;"></i>
            </div>
            <div class="min-w-0">
              <h5 class="fw-bold m-0" style="color: #13264A;">Google Sheets Auto-Sync</h5>
              <small class="text-muted d-block">Real-Time Push on Every QR Scan (Option 3)</small>
            </div>
          </div>
          <span id="syncStatusBadge" class="badge px-3 py-2 flex-shrink-0" style="<?= $gsheetsEnabled ? 'background: #EBF8DA; color: #325800; border: 1px solid #B6E600;' : 'background: #F1F4F9; color: #64748B; border: 1px solid #CBD5E1;' ?> font-weight: 600; font-size: 0.8rem; border-radius: 20px;">
            <i data-lucide="<?= $gsheetsEnabled ? 'zap' : 'pause-circle' ?>" style="width: 14px; height: 14px; vertical-align: -2px;" class="me-1"></i>
            <?= $gsheetsEnabled ? 'Auto-Sync Active' : 'Sync Disabled' ?>
          </span>
        </div>

        <div class="p-3 mb-3 rounded-3" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
          <div class="form-check form-switch d-flex align-items-start gap-2 ps-0 mb-2">
            <input class="form-check-input flex-shrink-0 mt-0" type="checkbox" role="switch" id="googleSheetsSyncEnabled" name="google_sheets_sync_enabled" value="1" <?= $gsheetsEnabled ? 'checked' : '' ?> style="cursor: pointer; width: 44px; height: 22px; margin-left: 0 !important;">
            <label class="form-check-label fw-bold mb-0" for="googleSheetsSyncEnabled" style="color: #13264A; cursor: pointer; line-height: 1.35;">
              Enable Real-Time Auto-Push to Google Sheets
            </label>
          </div>
          <p class="text-muted small m-0 ps-1">
            Whenever a member scans for Check-In, Check-Out, or gets auto-checked out at 9:00 PM, their attendance details (Date, Time, Member, Status, Punchline, Geolocation) immediately push to your Google Sheet without delay.
          </p>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" style="color: #13264A;">
            Google Apps Script Webhook URL
            <span class="text-danger">*</span>
          </label>
          <div class="input-group">
            <span class="input-group-text bg-white" style="border-color: #D1DCE8; color: #13264A;">
              <i data-lucide="link" style="width: 16px; height: 16px;"></i>
            </span>
            <input type="url" id="googleSheetsWebhookUrl" name="google_sheets_webhook_url" class="form-control font-monospace" placeholder="https://script.google.com/macros/s/AKfycb.../exec" value="<?= htmlspecialchars($gsheetsWebhookUrl) ?>" style="font-size: 0.85rem; border-color: #D1DCE8;">
          </div>
          <small class="text-muted d-block mt-1">
            The Web App URL provided by Google Apps Script after deploying with <em>"Who has access: Anyone"</em>.
          </small>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
          <button type="button" id="btnTestWebhook" class="btn btn-sm px-3 py-2 fw-semibold d-flex align-items-center gap-1.5" style="background: #EBF2FC; color: #13264A; border: 1px solid #C7D9F5; border-radius: 8px;">
            <i data-lucide="send" style="width: 15px; height: 15px;"></i>
            <span>Test Connection & Send Test Row</span>
          </button>
          <span id="testLoadingSpinner" class="spinner-border spinner-border-sm text-primary d-none" role="status"></span>
        </div>

        <!-- Live AJAX feedback container -->
        <div id="testFeedbackAlert" class="d-none mb-3"></div>

        <!-- Setup Instructions & Copy Script Box -->
        <div class="rounded-3 border overflow-hidden" style="border-color: #E2EAF4 !important;">
          <div class="p-3 bg-light d-flex flex-wrap align-items-center justify-content-between gap-2" style="background: #F6F9FD !important; border-bottom: 1px solid #E2EAF4;">
            <span class="fw-bold small" style="color: #13264A;">
              <i data-lucide="code-2" style="width: 16px; height: 16px;" class="me-1"></i>
              Google Apps Script Code (Copy & Paste)
            </span>
            <button type="button" id="btnCopyScript" class="btn btn-sm btn-outline-secondary py-1 px-2.5 d-flex align-items-center gap-1" style="font-size: 0.775rem; border-radius: 6px;">
              <i data-lucide="copy" style="width: 13px; height: 13px;"></i>
              <span id="copyBtnText">Copy Code</span>
            </button>
          </div>

          <div class="p-3 bg-white" style="font-size: 0.825rem; color: #475569;">
            <div class="fw-semibold mb-2" style="color: #13264A;">Quick 5-Step Setup:</div>
            <ol class="ps-3 mb-3 text-muted" style="line-height: 1.6;">
              <li>Open your Google Sheet (or create a new blank one).</li>
              <li>Click <strong>Extensions</strong> &rarr; <strong>Apps Script</strong>.</li>
              <li>Erase any existing code, paste the script below, and click <strong>Save</strong> (<kbd>Ctrl+S</kbd>).</li>
              <li>Click top right <strong>Deploy</strong> &rarr; <strong>New deployment</strong>:
                <ul class="ps-3 mt-1">
                  <li>Select type: <strong>Web app</strong></li>
                  <li>Execute as: <strong>Me</strong></li>
                  <li>Who has access: <strong>Anyone</strong> (crucial for auto-push)</li>
                </ul>
              </li>
              <li>Click <strong>Deploy</strong>, grant permissions, copy the <code>Web App URL</code>, paste it above, and click <strong>Test Connection</strong>!</li>
            </ol>

            <textarea id="appsScriptCodeTextarea" readonly class="form-control font-monospace bg-light p-2.5" rows="7" style="font-size: 0.75rem; color: #1e293b; resize: vertical;"><?= htmlspecialchars($appsScriptCode) ?></textarea>
          </div>
        </div>

      </div>
    </div>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
  lucide.createIcons();

  const btnTest = document.getElementById('btnTestWebhook');
  const spinner = document.getElementById('testLoadingSpinner');
  const feedbackAlert = document.getElementById('testFeedbackAlert');
  const webhookInput = document.getElementById('googleSheetsWebhookUrl');
  const btnCopy = document.getElementById('btnCopyScript');
  const copyBtnText = document.getElementById('copyBtnText');
  const scriptTextarea = document.getElementById('appsScriptCodeTextarea');
  const syncToggle = document.getElementById('googleSheetsSyncEnabled');
  const syncBadge = document.getElementById('syncStatusBadge');

  // Interactive toggle badge updater
  if (syncToggle && syncBadge) {
    syncToggle.addEventListener('change', function() {
      if (this.checked) {
        syncBadge.style.background = '#EBF8DA';
        syncBadge.style.color = '#325800';
        syncBadge.style.borderColor = '#B6E600';
        syncBadge.innerHTML = '<i data-lucide="zap" style="width: 14px; height: 14px; vertical-align: -2px;" class="me-1"></i> Auto-Sync Active';
      } else {
        syncBadge.style.background = '#F1F4F9';
        syncBadge.style.color = '#64748B';
        syncBadge.style.borderColor = '#CBD5E1';
        syncBadge.innerHTML = '<i data-lucide="pause-circle" style="width: 14px; height: 14px; vertical-align: -2px;" class="me-1"></i> Sync Disabled';
      }
      lucide.createIcons();
    });
  }

  // Copy Google Apps Script Code
  if (btnCopy && scriptTextarea) {
    btnCopy.addEventListener('click', function() {
      scriptTextarea.select();
      navigator.clipboard.writeText(scriptTextarea.value).then(function() {
        copyBtnText.textContent = 'Copied!';
        btnCopy.classList.remove('btn-outline-secondary');
        btnCopy.classList.add('btn-success');
        setTimeout(() => {
          copyBtnText.textContent = 'Copy Code';
          btnCopy.classList.remove('btn-success');
          btnCopy.classList.add('btn-outline-secondary');
        }, 2500);
      }).catch(function() {
        document.execCommand('copy');
        copyBtnText.textContent = 'Copied!';
        setTimeout(() => { copyBtnText.textContent = 'Copy Code'; }, 2000);
      });
    });
  }

  // Test Connection AJAX
  if (btnTest) {
    btnTest.addEventListener('click', function() {
      const url = webhookInput.value.trim();
      if (!url) {
        feedbackAlert.className = 'alert alert-warning py-2.5 px-3 small d-flex align-items-center gap-2';
        feedbackAlert.innerHTML = '<i data-lucide="alert-circle" style="width: 18px; height: 18px;"></i> Please paste your Google Apps Script Web App URL first.';
        feedbackAlert.classList.remove('d-none');
        lucide.createIcons();
        webhookInput.focus();
        return;
      }

      if (!url.startsWith('https://script.google.com/')) {
        feedbackAlert.className = 'alert alert-danger py-2.5 px-3 small d-flex align-items-center gap-2';
        feedbackAlert.innerHTML = '<i data-lucide="alert-triangle" style="width: 18px; height: 18px;"></i> Invalid URL. It should start with <code>https://script.google.com/macros/s/...</code>';
        feedbackAlert.classList.remove('d-none');
        lucide.createIcons();
        return;
      }

      // Start test
      btnTest.disabled = true;
      spinner.classList.remove('d-none');
      feedbackAlert.className = 'alert alert-info py-2.5 px-3 small d-flex align-items-center gap-2';
      feedbackAlert.innerHTML = '<i data-lucide="refresh-cw" class="spin" style="width: 18px; height: 18px;"></i> Contacting Google Sheets Webhook and sending test row...';
      feedbackAlert.classList.remove('d-none');
      lucide.createIcons();

      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

      fetch('<?= BASE_URL ?>/api/google-sheets-test.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({
          webhook_url: url,
          vt_csrf_token: csrfToken
        })
      })
      .then(res => res.json())
      .then(data => {
        btnTest.disabled = false;
        spinner.classList.add('d-none');

        if (data.success) {
          feedbackAlert.className = 'alert alert-success py-2.5 px-3 small d-flex align-items-center gap-2';
          feedbackAlert.style.background = '#EBF8DA';
          feedbackAlert.style.borderColor = '#B6E600';
          feedbackAlert.style.color = '#13264A';
          feedbackAlert.innerHTML = `
            <i data-lucide="check-circle" style="width: 20px; height: 20px; color: #5B8800; flex-shrink: 0;"></i>
            <div>
              <strong>Connection Successful!</strong> A test ping row was successfully logged in your Google Sheet.
            </div>
          `;
        } else {
          feedbackAlert.className = 'alert alert-danger py-2.5 px-3 small d-flex align-items-start gap-2';
          feedbackAlert.innerHTML = `
            <i data-lucide="x-circle" style="width: 20px; height: 20px; flex-shrink: 0; margin-top: 2px;"></i>
            <div>
              <strong>Connection Failed:</strong> ${data.message || 'Unable to connect.'}
              <div class="mt-1 text-muted" style="font-size: 0.775rem;">Make sure deployment was published as Web App with <strong>"Who has access: Anyone"</strong>.</div>
            </div>
          `;
        }
        lucide.createIcons();
      })
      .catch(err => {
        btnTest.disabled = false;
        spinner.classList.add('d-none');
        feedbackAlert.className = 'alert alert-danger py-2.5 px-3 small d-flex align-items-center gap-2';
        feedbackAlert.innerHTML = '<i data-lucide="alert-triangle" style="width: 18px; height: 18px; flex-shrink: 0;"></i> Network or server error testing webhook: ' + err.message;
        lucide.createIcons();
      });
    });
  }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
