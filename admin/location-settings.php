<?php
/**
 * VibeTrack – Admin Office Location Settings & GPS Geofencing
 * file: admin/location-settings.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/LocationManager.php';
requireAdmin();

$pageTitle = 'Office Geofencing Settings';
$activeNav = 'location-settings.php';

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$message = '';
$messageType = 'success';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();

    $officeName    = clean($_POST['office_name'] ?? 'Vibe2Code Headquarters');
    $latitude      = isset($_POST['latitude']) && is_numeric($_POST['latitude']) ? (float)$_POST['latitude'] : 0.0;
    $longitude     = isset($_POST['longitude']) && is_numeric($_POST['longitude']) ? (float)$_POST['longitude'] : 0.0;
    $allowedRadius = isset($_POST['allowed_radius_m']) ? max(10, min(5000, (int)$_POST['allowed_radius_m'])) : 100;
    $maxAccuracy   = isset($_POST['max_accuracy_m']) ? max(10, min(500, (int)$_POST['max_accuracy_m'])) : 80;
    $isActive      = !empty($_POST['is_active']) ? 1 : 0;

    // Validate coordinates range
    if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
        $message = 'Invalid coordinates. Latitude must be between -90 and 90, Longitude between -180 and 180.';
        $messageType = 'danger';
    } elseif (empty($officeName)) {
        $message = 'Office name cannot be empty.';
        $messageType = 'danger';
    } else {
        $stmt = $db->prepare(
            "UPDATE office_settings 
             SET office_name = ?, latitude = ?, longitude = ?, allowed_radius_m = ?, max_accuracy_m = ?, is_active = ?, updated_by = ?
             WHERE id = 1"
        );
        $stmt->execute([$officeName, $latitude, $longitude, $allowedRadius, $maxAccuracy, $isActive, $adminId]);

        logActivity($db, 'admin', $adminId, 'update_office_location', 'office_settings', 1, "Updated office geofence: {$officeName} ({$allowedRadius}m radius, Active: {$isActive})");
        $message = 'Office location and geofencing settings saved successfully!';
        $messageType = 'success';
    }
}

$office = LocationManager::getOfficeSettings($db);

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Office Location & GPS Geofencing</h2>
    <p class="text-muted m-0">Set office geographic coordinates, geofence radius, and location verification rules for team attendance.</p>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
    <?= htmlspecialchars($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="row g-4 justify-content-center">
  <!-- Settings Form Column -->
  <div class="col-12 col-lg-7">
    <div class="card-vt">
      <form method="POST">
        <?= csrfField() ?>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
          <h5 class="mb-0">Geofencing Configuration</h5>
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="isActiveSwitch" name="is_active" value="1" <?= $office['is_active'] ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="isActiveSwitch">
              <?= $office['is_active'] ? '<span class="text-success">Enabled</span>' : '<span class="text-muted">Disabled</span>' ?>
            </label>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold">Office / Workplace Name</label>
          <input type="text" name="office_name" class="form-control" value="<?= htmlspecialchars($office['office_name']) ?>" required>
          <small class="text-muted">Displayed to members during location verification check.</small>
        </div>

        <!-- Coordinates Section with Detection Tool -->
        <div class="p-3 mb-3 rounded-3 bg-light border">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <label class="fw-bold text-dark mb-0"><i data-lucide="crosshair" style="width: 16px; height: 16px;"></i> Geographic Coordinates</label>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btnDetectLocation">
              <i data-lucide="locate-fixed" style="width: 14px; height: 14px;"></i>
              <span>Detect My Location</span>
            </button>
          </div>
          <p class="text-muted mb-3" style="font-size: 0.825rem;">
            Enter the exact latitude and longitude of your office entrance or workspace desk.
          </p>

          <div class="row g-2">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Latitude</label>
              <input type="number" step="any" name="latitude" id="inputLat" class="form-control" value="<?= htmlspecialchars($office['latitude']) ?>" required>
              <small class="text-muted">e.g. 13.08268020</small>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Longitude</label>
              <input type="number" step="any" name="longitude" id="inputLon" class="form-control" value="<?= htmlspecialchars($office['longitude']) ?>" required>
              <small class="text-muted">e.g. 80.27071840</small>
            </div>
          </div>
          <div id="detectStatus" class="mt-2 text-primary" style="font-size: 0.825rem;"></div>
        </div>

        <!-- Radius & Accuracy Settings -->
        <div class="row g-3 mb-4">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Allowed Proximity Radius (Meters)</label>
            <div class="input-group">
              <input type="number" name="allowed_radius_m" class="form-control" min="10" max="5000" value="<?= htmlspecialchars($office['allowed_radius_m']) ?>" required>
              <span class="input-group-text">meters</span>
            </div>
            <small class="text-muted">Members must be within this distance from the office (Default: 100m).</small>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Max GPS Accuracy Threshold</label>
            <div class="input-group">
              <input type="number" name="max_accuracy_m" class="form-control" min="10" max="500" value="<?= htmlspecialchars($office['max_accuracy_m']) ?>" required>
              <span class="input-group-text">meters</span>
            </div>
            <small class="text-muted">Rejects fuzzy signals exceeding this accuracy margin (Default: 80m).</small>
          </div>
        </div>

        <button type="submit" class="btn btn-primary-vt w-100 py-2">
          <i data-lucide="save"></i>
          <span>Save Office Location Settings</span>
        </button>
      </form>
    </div>
  </div>

  <!-- Live Status & Summary Card -->
  <div class="col-12 col-lg-5">
    <div class="card-vt h-100">
      <h5 class="mb-3">Active Geofence Overview</h5>

      <div class="p-3 rounded-3 bg-light border mb-3">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <span class="text-muted" style="font-size: 0.85rem;">Enforcement Status:</span>
          <?php if ($office['is_active']): ?>
            <span class="badge bg-success-subtle text-success border border-success-subtle"><i data-lucide="shield-check" style="width: 12px; height: 12px;"></i> Active (Enforced)</span>
          <?php else: ?>
            <span class="badge bg-secondary-subtle text-secondary border"><i data-lucide="shield-off" style="width: 12px; height: 12px;"></i> Disabled</span>
          <?php endif; ?>
        </div>

        <div class="fw-bold text-dark fs-5 mb-1"><?= htmlspecialchars($office['office_name']) ?></div>
        <div class="text-muted mb-2" style="font-size: 0.85rem;">
          <i data-lucide="map-pin" class="text-primary" style="width: 14px; height: 14px;"></i>
          <?= htmlspecialchars($office['latitude']) ?>, <?= htmlspecialchars($office['longitude']) ?>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3">
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
            Radius: <?= (int)$office['allowed_radius_m'] ?> meters
          </span>
          <span class="badge bg-info-subtle text-info border border-info-subtle">
            Max Accuracy: ±<?= (int)$office['max_accuracy_m'] ?>m
          </span>
        </div>

        <a href="https://www.google.com/maps?q=<?= $office['latitude'] ?>,<?= $office['longitude'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary w-100">
          <i data-lucide="external-link" style="width: 14px; height: 14px;"></i>
          <span>Preview Location on Google Maps</span>
        </a>
      </div>

      <div class="alert alert-info py-2 px-3 mb-0" style="font-size: 0.825rem;">
        <i data-lucide="info" class="me-1" style="width: 15px; height: 15px;"></i>
        <strong>How it works:</strong> When a member scans the attendance QR code, their browser automatically transmits their high-precision GPS coordinates. The server uses the <em>Haversine algorithm</em> to calculate distance and verify they are within <strong><?= (int)$office['allowed_radius_m'] ?>m</strong> of this registered location.
      </div>
    </div>
  </div>
</div>

<script>
// Browser Location Detection
document.getElementById('btnDetectLocation').addEventListener('click', () => {
  const statusEl = document.getElementById('detectStatus');
  if (!navigator.geolocation) {
    statusEl.innerHTML = '<span class="text-danger">Geolocation is not supported by your browser.</span>';
    return;
  }

  statusEl.innerHTML = '<span class="text-primary"><i data-lucide="loader-2" class="spin"></i> Detecting your current GPS coordinates...</span>';
  if (window.lucide) lucide.createIcons();

  navigator.geolocation.getCurrentPosition(
    (pos) => {
      const lat = pos.coords.latitude;
      const lon = pos.coords.longitude;
      const acc = Math.round(pos.coords.accuracy);

      document.getElementById('inputLat').value = lat.toFixed(8);
      document.getElementById('inputLon').value = lon.toFixed(8);
      statusEl.innerHTML = `<span class="text-success fw-semibold"><i data-lucide="check"></i> Coordinates captured! (Accuracy: ±${acc}m)</span>`;
      if (window.lucide) lucide.createIcons();
    },
    (err) => {
      statusEl.innerHTML = `<span class="text-danger">GPS Error: ${err.message}. Please allow location permission in your browser.</span>`;
    },
    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
  );
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

