<?php
/**
 * V2C LogIn – Attendance System Settings & Google Sheets Real-Time Integration
 * file: admin/settings.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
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
        'google_oauth_client_id'       => clean($_POST['google_oauth_client_id'] ?? '')
    ];

    $postedSecret = trim((string) ($_POST['google_oauth_client_secret'] ?? ''));
    if ($postedSecret !== '') {
        $settingsToUpdate['google_oauth_client_secret'] = $postedSecret;
    }

    foreach ($settingsToUpdate as $key => $val) {
        setSetting($db, $key, $val, $adminId);
    }
    logActivity($db, 'admin', $adminId, 'update_settings', 'settings', null, 'Updated attendance settings');
    $message = 'Settings updated successfully!';
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1" style="color: #13264A; font-weight: 700;">System Settings</h2>
    <p class="text-muted m-0">Configure attendance rules, QR parameters, and sign-in settings.</p>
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

        <div class="mb-0">
          <label class="form-label fw-semibold" style="color: #13264A;">Display Timezone</label>
          <input type="text" name="timezone" class="form-control" value="<?= htmlspecialchars(getSetting($db, 'timezone', 'Asia/Kolkata')) ?>" required>
          <small class="text-muted">Timestamps are converted to this timezone for team display.</small>
        </div>
      </div>
    </div>

    <!-- Right Column: Session Thresholds & Sign-In -->
    <div class="col-12 col-xl-6">
      <div class="card-vt h-100 p-3 p-sm-4 d-flex flex-column justify-content-between" style="background: #FFFFFF; border-radius: 16px; border: 1px solid #E5EBF4; box-shadow: 0 4px 18px rgba(19, 38, 74, 0.04);">
        <div>
          <div class="d-flex flex-wrap align-items-center gap-2 mb-3 pb-2 border-bottom">
            <div class="rounded-3 p-2 d-flex align-items-center justify-content-center" style="background: #EBF8DA; color: #13264A;">
              <i data-lucide="shield-check" style="width: 20px; height: 20px; color: #5B8800;"></i>
            </div>
            <h5 class="fw-bold m-0" style="color: #13264A;">Session Thresholds &amp; Sign-In</h5>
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

          <div class="p-3 mb-4 rounded-3" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
            <h6 class="fw-bold mb-2 d-flex align-items-center gap-1" style="color: #13264A; font-size: 0.9rem;">
              <i data-lucide="key-round" style="width: 16px; height: 16px; color: #13264A;"></i> Continue with Google (OAuth 2.0)
            </h6>
            <p class="text-muted mb-2" style="font-size: 0.8rem;">
              Allow admins and team members to sign in with their registered Google email on the unified login page.
            </p>
            <div class="mb-2">
              <label class="form-label fw-semibold small">Google Client ID</label>
              <input type="text" name="google_oauth_client_id" class="form-control form-control-sm font-monospace" placeholder="1234567890-xxxx.apps.googleusercontent.com" value="<?= htmlspecialchars(getSetting($db, 'google_oauth_client_id', '')) ?>">
            </div>
            <div class="mb-2">
              <label class="form-label fw-semibold small">Google Client Secret</label>
              <input type="password" name="google_oauth_client_secret" class="form-control form-control-sm font-monospace" placeholder="<?= getSetting($db, 'google_oauth_client_secret', '') !== '' ? '•••••••• (saved — leave blank to keep)' : 'GOCSPX-...' ?>">
            </div>
            <div class="small text-muted">
              Authorized Redirect URI: <code class="user-select-all"><?= htmlspecialchars(rtrim(BASE_URL, '/') . '/google-callback.php') ?></code>
            </div>
          </div>
        </div>

        <button type="submit" class="btn btn-primary-vt w-100 py-2.5 fw-bold" style="background: #13264A; border-color: #13264A;">
          <i data-lucide="save"></i>
          <span>Save All Settings</span>
        </button>
      </div>
    </div>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
  if (window.lucide) lucide.createIcons();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
