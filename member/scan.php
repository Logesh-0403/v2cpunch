<?php
/**
 * V2C LogIn – Member QR Code Scanner with GPS Office Geofencing
 * file: member/scan.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/LocationManager.php';
requireMember();

$pageTitle = 'Scan Attendance QR';
$activeNav = 'scan.php';

$db = getDB();
$office = LocationManager::getOfficeSettings($db);

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Include Device Identification Helper -->
<script src="<?= BASE_URL ?>/assets/js/device-id.js?v=<?= APP_VERSION ?>.2"></script>

<!-- Include html5-qrcode library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<!-- Leaflet Map CSS & JS for Live Office & User Geofence Display -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<!-- Canvas Confetti Celebration Library -->
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.9.2/dist/confetti.browser.min.js"></script>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Scan Attendance QR</h2>
    <p class="text-muted m-0">Point your camera at the office attendance QR code to clock in or clock out.</p>
  </div>
  <a href="<?= BASE_URL ?>/member/dashboard.php" class="btn btn-outline-secondary">
    <i data-lucide="arrow-left"></i>
    <span>Back to Dashboard</span>
  </a>
</div>

<!-- Scanner & Geofence Layout -->
<div class="row g-4 justify-content-center">
  <!-- Left Column: Camera Scanner Viewport -->
  <div class="col-12 col-lg-6">
    <div class="card-vt text-center p-3 p-sm-4 h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h5 class="fw-bold m-0"><i data-lucide="camera" class="me-1"></i> QR Scanner</h5>
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Afternoon Window</span>
        </div>

        <!-- Camera Viewport Box -->
        <div style="width: 100%; border-radius: 12px; overflow: hidden; background: #000; min-height: 280px; position: relative;" class="mx-auto">
          <!-- Dedicated region for html5-qrcode library -->
          <div id="reader" style="width: 100%; min-height: 280px;"></div>

          <!-- Placeholder while camera & GPS initialises (absolute overlay) -->
          <div id="scannerPlaceholder" class="d-flex flex-column align-items-center justify-content-center text-white position-absolute top-0 start-0 w-100 h-100 p-3" style="background: rgba(15, 23, 42, 0.94); z-index: 10;">
            <div class="spinner-border text-primary mb-3" role="status"></div>
            <span style="font-size: 0.9rem;">Checking GPS location before opening scanner...</span>
          </div>
        </div>

        <!-- Camera Controls -->
        <div class="mt-3 d-flex flex-wrap justify-content-center gap-2">
          <button id="btnStopScan" class="btn btn-sm btn-outline-danger d-none">
            <i data-lucide="camera-off" style="width: 16px; height: 16px;"></i> Stop Camera
          </button>
          <button id="btnStartScan" class="btn btn-sm btn-lime-vt" disabled>
            <i data-lucide="camera" style="width: 16px; height: 16px;"></i> Start Camera
          </button>
        </div>

        <!-- GPS Geofencing Status Badge -->
        <div class="mt-3">
          <div id="gpsStatusBadge" class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-light border text-muted" style="font-size: 0.8rem;">
            <i data-lucide="crosshair" style="width: 14px; height: 14px;"></i>
            <span id="gpsStatusText">Acquiring office GPS coordinates...</span>
          </div>
        </div>
      </div>

      <!-- Scanner Status Feedback -->
      <div id="scanFeedback" class="mt-3 text-muted small">
        Searching for <?= APP_NAME ?> QR code...
      </div>
    </div>
  </div>

  <!-- Right Column: Live Office Geofence, Your Location & Interactive Map -->
  <div class="col-12 col-lg-6">
    <div class="card-vt p-3 p-sm-4 h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <h5 class="fw-bold m-0 d-flex align-items-center gap-2">
            <i data-lucide="map-pin" class="text-primary flex-shrink-0"></i>
            <span>Office Geofence & Your Location</span>
          </h5>
          <button type="button" class="btn btn-xs btn-outline-primary py-1 px-2" id="btnRefreshGPS" title="Re-fetch GPS coordinates" style="font-size: 0.75rem;">
            <i data-lucide="rotate-cw" style="width: 13px; height: 13px;"></i> Refresh GPS
          </button>
        </div>

        <!-- Real-Time Distance & Status Alert Banner -->
        <div id="geofenceStatusCard" class="p-3 rounded-3 bg-light border mb-3">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
            <span class="text-muted small">Distance to Office:</span>
            <span id="proximityBadge" class="badge bg-secondary-subtle text-secondary border">Calculating distance...</span>
          </div>
          <div class="d-flex align-items-baseline gap-2 mb-2">
            <span id="liveDistanceNumber" class="fs-2 fw-bold text-dark">--</span>
            <span class="text-muted small">meters</span>
            <span class="text-muted small ms-auto">Permitted Radius: <strong><?= (int)$office['allowed_radius_m'] ?>m</strong></span>
          </div>

          <!-- Proximity Visual Bar -->
          <div class="progress" style="height: 8px;">
            <div id="proximityProgressBar" class="progress-bar bg-primary" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
          </div>
        </div>

        <!-- Leaflet Interactive Map Container -->
        <div class="position-relative mb-3">
          <div id="geofenceMap" style="width: 100%; height: 210px; border-radius: 12px; border: 1px solid #e2e8f0; background: #e2e8f0;"></div>
          <!-- Map overlay legend -->
          <div class="position-absolute bottom-0 start-0 m-2 p-1 px-2 rounded bg-white bg-opacity-90 shadow-sm border small" style="z-index: 400; font-size: 0.75rem;">
            <span class="me-2"><span class="d-inline-block rounded-circle bg-success me-1" style="width: 8px; height: 8px;"></span>Office Zone (<?= (int)$office['allowed_radius_m'] ?>m)</span>
            <span><span class="d-inline-block rounded-circle bg-primary me-1" style="width: 8px; height: 8px;"></span>Your Location</span>
          </div>
        </div>

        <!-- Coordinate Details Grid -->
        <div class="row g-2 small text-muted">
          <div class="col-6">
            <div class="p-2 bg-light rounded border">
              <div class="fw-semibold text-dark">🏢 <?= htmlspecialchars($office['office_name']) ?></div>
              <div class="font-monospace" style="font-size: 0.75rem;"><?= $office['latitude'] ?>, <?= $office['longitude'] ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 bg-light rounded border">
              <div class="fw-semibold text-dark">📍 You (<span id="liveAccuracyText">±--m</span>)</div>
              <div class="font-monospace" id="liveUserCoordsText" style="font-size: 0.75rem;">Detecting coordinates...</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Google Maps External Link & Signal Info -->
      <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center">
        <span class="text-muted" style="font-size: 0.8rem;" id="accuracyNotice">Max signal tolerance: ±<?= (int)$office['max_accuracy_m'] ?>m</span>
        <a id="btnExternalMap" href="https://www.google.com/maps?q=<?= $office['latitude'] ?>,<?= $office['longitude'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary" style="font-size: 0.8rem;">
          <i data-lucide="external-link" style="width: 13px; height: 13px;"></i> View on Google Maps
        </a>
      </div>
    </div>
  </div>
</div>

<!-- Attendance Success Modal -->
<div class="modal fade" id="attendanceSuccessModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
      <!-- Modal Header Banner -->
      <div id="modalBanner" class="p-4 text-center text-white" style="background: linear-gradient(135deg, #16A34A, #15803D);">
        <div class="mx-auto mb-2 rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;" id="modalIconWrap">
          <i data-lucide="check" style="width: 32px; height: 32px;"></i>
        </div>
        <h4 class="fw-bold mb-1" id="modalActionTitle">CHECK-IN SUCCESSFUL!</h4>
        <div class="fs-5" id="modalTimestamp">09:15 AM</div>
      </div>

      <!-- Modal Body (Funny Comment + Details) -->
      <div class="modal-body p-4 text-center">
        <!-- Location Verified Badge -->
        <div id="modalLocationWrap" class="mb-2">
          <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1" id="modalLocationBadge">
            <i data-lucide="map-pin" style="width: 13px; height: 13px;"></i> Location Verified On-Site
          </span>
        </div>

        <!-- Early Scan Notice Box -->
        <div id="modalEarlyNoticeWrap" class="p-3 rounded-3 bg-warning-subtle border border-warning-subtle text-start my-2 d-none">
          <div class="d-flex gap-2">
            <i data-lucide="clock" class="text-warning flex-shrink-0 mt-1" style="width: 20px; height: 20px;"></i>
            <div>
              <div class="fw-bold text-dark mb-1">Admin Approval Requested</div>
              <div class="text-muted" style="font-size: 0.85rem;" id="modalEarlyNoticeMsg">
                The afternoon attendance window officially opens at 1:00 PM. Your early scan timestamp has been submitted to the Admin for review and approval.
              </div>
            </div>
          </div>
        </div>

        <!-- Duration (Shown on check-out) -->
        <div id="modalDurationWrap" class="mb-3 p-3 rounded-3 bg-light border d-none">
          <small class="text-muted d-block text-uppercase fw-semibold" style="font-size: 0.75rem;">Total Work Session Duration</small>
          <span class="fs-4 fw-bold text-primary" id="modalDurationText">--</span>
        </div>

        <!-- Entry Category Badge (On-Time / Slightly Late / Very Late) -->
        <div id="modalCategoryWrap" class="mb-3 d-none">
          <span class="badge fs-6 px-3 py-1" id="modalCategoryBadge"></span>
        </div>

        <!-- Highlighted Funny Comment & Vibe Punchline Card -->
        <div id="modalCommentWrap" class="vibe-punchline-card my-3 d-none text-center">
          <div class="d-flex justify-content-center">
            <span class="vibe-punchline-pill" id="modalVibePill">
              <i data-lucide="sparkles" style="width: 14px; height: 14px; color: var(--navy);"></i>
              <span id="modalVibeTag">TODAY'S VIBE CHECK</span>
              <span id="modalVibeEmoji" style="font-size: 1.05rem;">🔥</span>
            </span>
          </div>

          <p class="vibe-punchline-text" id="modalFunnyComment"></p>

          <!-- Interactive Reaction Bar -->
          <div class="vibe-punchline-reactions" id="vibeReactionBar">
            <span class="text-muted small me-1" style="font-size: 0.75rem; font-weight: 600;">Rate this vibe:</span>
            <button type="button" class="vibe-react-btn" data-reaction="laugh" title="Hilarious! 😂">😂</button>
            <button type="button" class="vibe-react-btn" data-reaction="fire" title="Lit! 🔥">🔥</button>
            <button type="button" class="vibe-react-btn" data-reaction="skull" title="Dead! 💀">💀</button>
            <button type="button" class="vibe-react-btn" data-reaction="clap" title="Accurate! 👏">👏</button>
            <button type="button" class="vibe-react-btn" data-reaction="heart" title="Loved it! ❤️">❤️</button>
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="modal-footer border-0 p-3 pt-0 justify-content-center">
        <a href="<?= BASE_URL ?>/member/dashboard.php" class="btn btn-primary-vt w-100 py-2">
          <span>Return to Dashboard</span>
          <i data-lucide="arrow-right" style="width: 16px; height: 16px;"></i>
        </a>
      </div>
    </div>
  </div>
</div>

<!-- Location Verification Failed Modal -->
<div class="modal fade" id="locationFailedModal" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
      <div class="p-4 text-center text-white" style="background: linear-gradient(135deg, #DC2626, #B91C1C);">
        <div class="mx-auto mb-2 rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
          <i data-lucide="map-pin-off" style="width: 30px; height: 30px;"></i>
        </div>
        <h4 class="fw-bold mb-1">Office Geofence Check Failed</h4>
        <div class="fs-6 text-white-50">Outside Permitted Proximity Radius</div>
      </div>

      <div class="modal-body p-4 text-center">
        <div class="p-3 mb-3 rounded-3 bg-danger-subtle border border-danger-subtle text-start">
          <div class="fw-bold text-danger mb-1" id="locFailedTitle">Outside Allowed Office Radius</div>
          <p class="text-muted mb-0" style="font-size: 0.85rem;" id="locFailedMsg">
            You must be physically present within the office geofence to record attendance.
          </p>
        </div>

        <div class="row g-2 mb-3 text-start" style="font-size: 0.825rem;">
          <div class="col-6 p-2 rounded bg-light border">
            <span class="text-muted d-block">Detected Distance:</span>
            <strong class="text-danger fs-6" id="locFailedDist">--</strong>
          </div>
          <div class="col-6 p-2 rounded bg-light border">
            <span class="text-muted d-block">Allowed Radius:</span>
            <strong class="text-dark fs-6" id="locFailedRadius">--</strong>
          </div>
        </div>

        <div class="d-flex flex-column gap-2">
          <button type="button" class="btn btn-outline-primary w-100 py-2" id="btnRetryLocation">
            <i data-lucide="rotate-cw" style="width: 16px; height: 16px;"></i>
            <span>Refresh GPS & Retry</span>
          </button>
          <button type="button" class="btn btn-warning text-dark fw-semibold w-100 py-2" id="btnOpenExceptionModal">
            <i data-lucide="clipboard-pen" style="width: 16px; height: 16px;"></i>
            <span>Submit Location Exception Request</span>
          </button>
          <a href="<?= BASE_URL ?>/member/dashboard.php" class="btn btn-light border text-muted w-100">
            Cancel & Return to Dashboard
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Location Exception Request Modal -->
<div class="modal fade" id="locationExceptionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Request Location Exception</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="locationExceptionForm">
        <div class="modal-body">
          <div class="alert alert-warning py-2 px-3 mb-3" style="font-size: 0.825rem;">
            <i data-lucide="info" class="me-1"></i>
            If you are working off-site (e.g. client meeting, field assignment, or indoor GPS drift), submit an attendance exception for Admin approval.
          </div>
          <div class="p-2 mb-3 rounded bg-light border" style="font-size: 0.825rem;">
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Reported Distance:</span>
              <strong id="modalExceptionDist">--</strong>
            </div>
            <div class="d-flex justify-content-between">
              <span class="text-muted">GPS Accuracy:</span>
              <span id="modalExceptionAcc">--</span>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Reason for Exception <span class="text-danger">*</span></label>
            <textarea class="form-control" name="reason" id="exceptionReasonInput" rows="3" placeholder="e.g., Working from client site at OMR, field assignment, or high-rise GPS drift..." required></textarea>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-warning text-dark fw-semibold" id="btnSubmitException">
            <i data-lucide="send"></i>
            <span>Submit to Admin</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Already Scanned Today Modal (3rd Scan Notice) -->
<div class="modal fade" id="alreadyScannedModal" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
      <!-- Modal Header Banner -->
      <div class="p-4 text-center text-white" style="background: linear-gradient(135deg, #4F46E5, #3730A3);">
        <div class="mx-auto mb-2 rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
          <i data-lucide="check-check" style="width: 32px; height: 32px;"></i>
        </div>
        <h4 class="fw-bold mb-1">ATTENDANCE COMPLETED TODAY</h4>
        <div class="fs-6 text-white-50">Single Check-In & Check-Out Policy</div>
      </div>

      <!-- Modal Body -->
      <div class="modal-body p-4 text-center">
        <div class="alert alert-info border-info-subtle text-start d-flex gap-2 align-items-start mb-3" style="font-size: 0.85rem;">
          <i data-lucide="info" class="flex-shrink-0 mt-1" style="width: 18px; height: 18px;"></i>
          <div>
            <strong>You have already completed attendance for today.</strong><br>
            Each member is permitted only <strong>one check-in</strong> and <strong>one check-out</strong> per day. No further scans are required.
          </div>
        </div>

        <!-- Session Details Box -->
        <div class="card bg-light border-0 rounded-3 p-3 mb-3 text-start">
          <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
            <span class="text-muted small"><i data-lucide="log-in" style="width: 14px; height: 14px;" class="me-1"></i> Check-In Time:</span>
            <span class="fw-bold text-dark" id="alreadyCheckInTime">--:-- --</span>
          </div>
          <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
            <span class="text-muted small"><i data-lucide="log-out" style="width: 14px; height: 14px;" class="me-1"></i> Check-Out Time:</span>
            <span class="fw-bold text-dark" id="alreadyCheckOutTime">--:-- --</span>
          </div>
          <div class="d-flex justify-content-between align-items-center">
            <span class="text-muted small"><i data-lucide="timer" style="width: 14px; height: 14px;" class="me-1"></i> Total Duration:</span>
            <span class="fw-bold text-primary fs-6" id="alreadyDuration">--</span>
          </div>
        </div>

        <div class="d-flex flex-column gap-2">
          <a href="<?= BASE_URL ?>/member/dashboard.php" class="btn btn-primary-vt w-100 py-2">
            <i data-lucide="layout-dashboard" style="width: 16px; height: 16px;"></i>
            <span>Return to Dashboard</span>
          </a>
          <button type="button" class="btn btn-outline-secondary w-100" data-bs-dismiss="modal">
            Close Scanner
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Device Registration Policy Modal -->
<div class="modal fade" id="deviceErrorModal" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
      <div class="p-4 text-center text-white" style="background: linear-gradient(135deg, #13264A, #1E3A8A);">
        <div class="mx-auto mb-2 rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
          <i data-lucide="smartphone" style="width: 28px; height: 28px;"></i>
        </div>
        <h4 class="fw-bold mb-1" id="deviceModalHeading">Device Verification Required</h4>
        <div class="fs-6 text-white-50">V2C LogIn Device Security Policy</div>
      </div>

      <div class="modal-body p-4 text-center">
        <p class="text-muted small mb-3" id="deviceModalMessage">
          Attendance scanning is permitted only from admin-approved devices.
        </p>

        <!-- Unregistered Device Registration Box -->
        <div id="deviceRegisterBox" class="text-start bg-light p-3 rounded-3 mb-3 d-none">
          <div class="fw-bold small mb-1 text-dark" id="deviceRegisterBoxTitle">Register This Device</div>
          <div class="text-muted small mb-2" id="deviceRegisterHint" style="font-size: 0.8rem;">
            Each member must register at least one primary device. Registration requires administrator approval.
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Device Name / Label</label>
            <input type="text" class="form-control form-control-sm" id="modalDeviceNameInput" placeholder="e.g. My iPhone 15">
          </div>
          <div class="small text-muted mb-3" style="font-size: 0.78rem;">
            Detected: <strong class="text-dark" id="modalDeviceDetectedText">...</strong>
          </div>
          <button type="button" class="btn btn-sm btn-lime-vt w-100 fw-bold py-2" id="btnModalRegisterDevice">
            <i data-lucide="plus-circle" style="width: 15px; height: 15px;"></i> Submit Device for Approval
          </button>
        </div>

        <!-- Pending Approval Notice -->
        <div id="devicePendingBox" class="alert alert-warning text-start small mb-3 d-none">
          <div class="fw-bold mb-1"><i data-lucide="clock" style="width: 14px; height: 14px;" class="me-1"></i> Awaiting Administrator Approval</div>
          <div>Your device has been submitted and is currently pending review by an administrator. You will be able to scan attendance as soon as it is approved.</div>
        </div>

        <!-- Limit Reached Notice & Replacement Link -->
        <div id="deviceLimitBox" class="alert alert-info text-start small mb-3 d-none">
          <div class="fw-bold mb-1"><i data-lucide="info" style="width: 14px; height: 14px;" class="me-1"></i> Device Limit Reached (2/2 Devices)</div>
          <div>You already have 2 registered devices (1 primary + 1 secondary). To replace an old device with this one, please visit your Registered Devices page to submit a replacement request.</div>
        </div>

        <div class="d-flex flex-column gap-2 pt-2">
          <a href="<?= BASE_URL ?>/member/devices.php" class="btn btn-primary-vt w-100">
            <i data-lucide="smartphone" style="width: 16px; height: 16px;"></i>
            <span>Manage My Devices & Replacements</span>
          </a>
          <button type="button" class="btn btn-outline-secondary w-100" data-bs-dismiss="modal" onclick="location.reload()">
            Close Scanner
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const OFFICE_CONFIG = {
  name: <?= json_encode($office['office_name'] ?? 'Office') ?>,
  lat: <?= (float)($office['latitude'] ?? 13.0827) ?>,
  lon: <?= (float)($office['longitude'] ?? 80.2707) ?>,
  radius: <?= (int)($office['allowed_radius_m'] ?? 100) ?>,
  maxAccuracy: <?= (int)($office['max_accuracy_m'] ?? 250) ?>,
  isActive: <?= !empty($office['is_active']) ? 'true' : 'false' ?>
};

let html5QrCode = null;
let isProcessingScan = false;
let userCoords = null;
let lastScanErrorData = null;
let gpsWatchId = null;

// Leaflet Map Handles
let geofenceMap = null;
let officeMarker = null;
let officeCircle = null;
let userMarker = null;
let userCircle = null;
let distanceLine = null;
let pendingUrlToken = null;

function isLocationReady() {
  return !OFFICE_CONFIG.isActive || (userCoords !== null && typeof userCoords.latitude === 'number' && typeof userCoords.longitude === 'number');
}

function showLocationBlockedOverlay(title, detail) {
  const placeholder = document.getElementById('scannerPlaceholder');
  const btnStart = document.getElementById('btnStartScan');
  const btnStop = document.getElementById('btnStopScan');
  const feedback = document.getElementById('scanFeedback');

  if (btnStart && OFFICE_CONFIG.isActive) {
    btnStart.disabled = true;
  }
  if (btnStop) btnStop.classList.add('d-none');

  if (placeholder) {
    placeholder.style.removeProperty('display');
    placeholder.classList.remove('d-none');
    placeholder.classList.add('d-flex');
    placeholder.innerHTML = `
      <div class="text-center px-2" style="max-width: 310px;">
        <div class="rounded-circle bg-warning bg-opacity-25 text-warning p-3 mb-3 d-inline-flex align-items-center justify-content-center">
          <i data-lucide="map-pin-off" style="width: 32px; height: 32px;"></i>
        </div>
        <h6 class="fw-bold text-white mb-1">${escapeHtmlScan(title)}</h6>
        <p class="text-white-50 small mb-3">${escapeHtmlScan(detail)}</p>
        <button type="button" class="btn btn-sm btn-lime-vt fw-bold px-3" onclick="requestUserLocation()">
          <i data-lucide="locate-fixed" style="width: 15px; height: 15px;"></i> Enable Location &amp; Retry
        </button>
      </div>
    `;
    if (window.lucide) lucide.createIcons();
  }
  if (feedback) {
    feedback.innerHTML = `<span class="text-warning fw-semibold">Location must be turned on before the QR scanner can open.</span>`;
  }
}

// Initialize Geolocation, Interactive Map & Camera Scanner
document.addEventListener('DOMContentLoaded', () => {
  initGeofenceMap();

  const urlToken = new URLSearchParams(window.location.search).get('token');
  if (urlToken) {
    pendingUrlToken = extractQrToken(urlToken);
    requestUserLocation();
    processDirectUrlToken(pendingUrlToken);
  } else {
    // Do NOT open the QR scanner until location is verified ON (when geofencing is active)
    if (!OFFICE_CONFIG.isActive) {
      const btnStart = document.getElementById('btnStartScan');
      if (btnStart) btnStart.disabled = false;
      requestUserLocation();
      startScanner();
    } else {
      requestUserLocation();
    }
  }

  document.getElementById('btnRefreshGPS')?.addEventListener('click', () => {
    requestUserLocation();
  });

  // Reaction button click handler
  document.querySelectorAll('.vibe-react-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
      e.stopPropagation();
      document.querySelectorAll('.vibe-react-btn').forEach(b => b.classList.remove('reacted'));
      this.classList.add('reacted');
      if (window.confetti) {
        confetti({
          particleCount: 30,
          spread: 50,
          origin: { y: 0.68 },
          colors: ['#B6E600', '#13264A', '#F59E0B', '#10B981']
        });
      }
      if (window.gsap) {
        gsap.fromTo(this, { scale: 1.4 }, { scale: 1.1, duration: 0.3, ease: 'elastic.out(1, 0.3)' });
      }
      if (typeof showToast === 'function') {
        showToast('Reaction recorded! ' + this.textContent, 'success');
      }
    });
  });
});

// Haversine Distance (Client-Side Real-time Preview)
function calculateHaversineDistance(lat1, lon1, lat2, lon2) {
  const R = 6371000;
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
            Math.sin(dLon/2) * Math.sin(dLon/2);
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
  return Math.round(R * c);
}

// Initialize Leaflet Map Centered on Office
function initGeofenceMap() {
  if (typeof L === 'undefined') return;
  if (geofenceMap) return;

  const mapEl = document.getElementById('geofenceMap');
  if (!mapEl) return;

  geofenceMap = L.map('geofenceMap', {
    zoomControl: true,
    attributionControl: false
  }).setView([OFFICE_CONFIG.lat, OFFICE_CONFIG.lon], 16);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19
  }).addTo(geofenceMap);

  // Office Marker
  officeMarker = L.marker([OFFICE_CONFIG.lat, OFFICE_CONFIG.lon]).addTo(geofenceMap);
  officeMarker.bindPopup(`<b>🏢 ${OFFICE_CONFIG.name}</b><br>Permitted Radius: ${OFFICE_CONFIG.radius}m`).openPopup();

  // Office Allowed Radius Circle (Green)
  officeCircle = L.circle([OFFICE_CONFIG.lat, OFFICE_CONFIG.lon], {
    radius: OFFICE_CONFIG.radius,
    color: '#16a34a',
    fillColor: '#22c55e',
    fillOpacity: 0.18,
    weight: 2
  }).addTo(geofenceMap);

  setTimeout(() => {
    if (geofenceMap) geofenceMap.invalidateSize();
  }, 350);
}

// Request high-accuracy GPS coordinates & update live geofence UI
function requestUserLocation() {
  const badge = document.getElementById('gpsStatusBadge');
  const text = document.getElementById('gpsStatusText');
  const btnStart = document.getElementById('btnStartScan');

  if (!navigator.geolocation) {
    userCoords = null;
    if (badge) badge.className = 'd-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-danger-subtle border border-danger-subtle text-danger';
    if (text) text.textContent = 'Geolocation not supported by browser';
    if (OFFICE_CONFIG.isActive) {
      stopScanner(true);
      showLocationBlockedOverlay('Location Not Supported', 'Your browser does not support GPS location, which is required to open the attendance scanner.');
    }
    return;
  }

  if (badge) badge.className = 'd-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-light border text-muted';
  if (text) text.textContent = 'Acquiring office GPS coordinates...';

  if (OFFICE_CONFIG.isActive && !isLocationReady() && !pendingUrlToken) {
    const placeholder = document.getElementById('scannerPlaceholder');
    if (placeholder) {
      placeholder.style.removeProperty('display');
      placeholder.classList.remove('d-none');
      placeholder.classList.add('d-flex');
      placeholder.innerHTML = `
        <div class="spinner-border text-primary mb-3" role="status"></div>
        <span style="font-size: 0.9rem;">Waiting for GPS location to turn on...</span>
      `;
    }
    if (btnStart) btnStart.disabled = true;
  }

  const onLocationSuccess = (pos) => {
    const wasReady = isLocationReady();
    userCoords = {
      latitude: pos.coords.latitude,
      longitude: pos.coords.longitude,
      accuracy: pos.coords.accuracy
    };

    const acc = Math.round(pos.coords.accuracy);
    const distMeters = calculateHaversineDistance(OFFICE_CONFIG.lat, OFFICE_CONFIG.lon, userCoords.latitude, userCoords.longitude);

    if (badge) badge.className = 'd-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-success-subtle border border-success-subtle text-success';
    if (text) text.innerHTML = `<i data-lucide="map-pin" style="width: 14px; height: 14px;"></i> GPS Active (±${acc}m)`;

    if (btnStart) btnStart.disabled = false;
    updateGeofenceUI(userCoords.latitude, userCoords.longitude, acc, distMeters);
    if (window.lucide) lucide.createIcons();

    // Open scanner automatically once location is acquired (unless handling a direct URL token)
    if (!pendingUrlToken && OFFICE_CONFIG.isActive && (!wasReady || !html5QrCode || !html5QrCode.isScanning)) {
      startScanner();
    }
  };

  const onLocationError = (err) => {
    userCoords = null;
    if (badge) badge.className = 'd-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-danger-subtle border border-danger-subtle text-danger';
    if (text) text.innerHTML = `<i data-lucide="alert-circle" style="width: 14px; height: 14px;"></i> Location is off or denied`;
    const proxBadge = document.getElementById('proximityBadge');
    if (proxBadge) {
      proxBadge.className = 'badge bg-danger-subtle text-danger border border-danger-subtle';
      proxBadge.textContent = 'Location required';
    }
    if (window.lucide) lucide.createIcons();

    if (OFFICE_CONFIG.isActive) {
      stopScanner(true);
      const reason = (err && err.code === 1)
        ? 'Location permission was denied. Please enable GPS/Location access in your device and browser settings to open the QR scanner.'
        : 'Device location is turned off or unavailable. Please turn on GPS/Location and tap Retry to open the QR scanner.';
      showLocationBlockedOverlay('Location Is Off', reason);
    }
  };

  navigator.geolocation.getCurrentPosition(
    onLocationSuccess,
    onLocationError,
    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
  );

  // Continuously watch location so turning GPS off immediately closes the scanner
  if (gpsWatchId === null && navigator.geolocation.watchPosition) {
    gpsWatchId = navigator.geolocation.watchPosition(
      onLocationSuccess,
      onLocationError,
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 5000 }
    );
  }
}

// Update Geofence Metrics, Distance, Progress Bar & Map Markers
function updateGeofenceUI(lat, lon, acc, distMeters) {
  // 1. Live Distance Number
  const distNumEl = document.getElementById('liveDistanceNumber');
  if (distNumEl) distNumEl.textContent = distMeters;

  // 2. Proximity Badge & Progress Bar
  const proxBadge = document.getElementById('proximityBadge');
  const progBar = document.getElementById('proximityProgressBar');
  const isInside = (distMeters <= OFFICE_CONFIG.radius);

  if (proxBadge) {
    if (isInside) {
      proxBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
      proxBadge.innerHTML = `<i data-lucide="check-circle" style="width: 12px; height: 12px;"></i> Inside Permitted Radius (${distMeters}m / ${OFFICE_CONFIG.radius}m)`;
    } else {
      proxBadge.className = 'badge bg-danger-subtle text-danger border border-danger-subtle';
      proxBadge.innerHTML = `<i data-lucide="alert-triangle" style="width: 12px; height: 12px;"></i> Outside Permitted Radius (${distMeters}m / ${OFFICE_CONFIG.radius}m)`;
    }
  }

  if (progBar) {
    const pct = Math.min(100, Math.round((distMeters / OFFICE_CONFIG.radius) * 100));
    progBar.style.width = pct + '%';
    progBar.className = 'progress-bar ' + (isInside ? 'bg-success' : 'bg-danger');
  }

  // 3. User Coordinates & Accuracy Text
  const coordsText = document.getElementById('liveUserCoordsText');
  const accText = document.getElementById('liveAccuracyText');
  if (coordsText) coordsText.textContent = `${lat.toFixed(6)}, ${lon.toFixed(6)}`;
  if (accText) accText.textContent = `±${acc}m`;

  // 4. Update Leaflet Map
  if (typeof L !== 'undefined' && geofenceMap) {
    if (userMarker) geofenceMap.removeLayer(userMarker);
    if (userCircle) geofenceMap.removeLayer(userCircle);
    if (distanceLine) geofenceMap.removeLayer(distanceLine);

    // User Marker
    userMarker = L.circleMarker([lat, lon], {
      radius: 8,
      color: '#1d4ed8',
      fillColor: '#3b82f6',
      fillOpacity: 1,
      weight: 3
    }).addTo(geofenceMap);
    userMarker.bindPopup(`<b>📍 Your Location</b><br>Distance: <b>${distMeters}m</b> from office<br>Accuracy: ±${acc}m`);

    // Accuracy Circle
    userCircle = L.circle([lat, lon], {
      radius: acc,
      color: '#3b82f6',
      fillColor: '#60a5fa',
      fillOpacity: 0.12,
      weight: 1,
      dashArray: '4, 4'
    }).addTo(geofenceMap);

    // Connecting Distance Line
    distanceLine = L.polyline([
      [OFFICE_CONFIG.lat, OFFICE_CONFIG.lon],
      [lat, lon]
    ], {
      color: isInside ? '#16a34a' : '#dc2626',
      weight: 2,
      dashArray: '6, 6'
    }).addTo(geofenceMap);

    // Frame both Office and User within map viewport
    const boundsGroup = L.featureGroup([officeCircle, userMarker, userCircle]);
    geofenceMap.fitBounds(boundsGroup.getBounds().pad(0.18));
  }

  // 5. Update Google Maps Directions Link
  const extMapBtn = document.getElementById('btnExternalMap');
  if (extMapBtn) {
    extMapBtn.href = `https://www.google.com/maps/dir/?api=1&origin=${lat},${lon}&destination=${OFFICE_CONFIG.lat},${OFFICE_CONFIG.lon}`;
  }
}

async function startScanner() {
  const placeholder = document.getElementById('scannerPlaceholder');
  const readerEl = document.getElementById('reader');
  const btnStart = document.getElementById('btnStartScan');
  const btnStop = document.getElementById('btnStopScan');
  const feedback = document.getElementById('scanFeedback');

  if (!isLocationReady()) {
    showLocationBlockedOverlay('Location Is Off', 'Please turn on your device GPS/location and allow access before opening the QR scanner.');
    if (typeof showToast === 'function') {
      showToast('Please turn on location before opening the QR scanner.', 'warning');
    }
    return;
  }

  if (html5QrCode && html5QrCode.isScanning) {
    return;
  }

  if (!html5QrCode) {
    html5QrCode = new Html5Qrcode("reader");
  }

  const config = {
    fps: 10,
    qrbox: { width: 250, height: 250 },
    aspectRatio: 1.0
  };

  try {
    // 1. Try environment (back) camera first (for phones)
    await html5QrCode.start(
      { facingMode: "environment" },
      config,
      onScanSuccess,
      onScanError
    );
  } catch (envErr) {
    // 2. If environment camera fails, fallback to user/webcam (for laptops/desktops)
    try {
      await html5QrCode.start(
        { facingMode: "user" },
        config,
        onScanSuccess,
        onScanError
      );
    } catch (userErr) {
      if (feedback) {
        feedback.innerHTML = `<span class="text-danger">Camera error: ${userErr.message || userErr}. Please ensure camera permission is granted in browser.</span>`;
      }
      return;
    }
  }

  // Camera successfully running — hide placeholder overlay
  if (placeholder) {
    placeholder.classList.remove('d-flex');
    placeholder.classList.add('d-none');
    placeholder.style.setProperty('display', 'none', 'important');
  }
  if (btnStart) btnStart.classList.add('d-none');
  if (btnStop) btnStop.classList.remove('d-none');
  if (feedback) feedback.textContent = 'Camera active. Point at QR code on screen.';
}

function extractQrToken(rawText) {
  const trimmed = String(rawText || '').trim();
  try {
    if (trimmed.includes('token=')) {
      const parsed = new URL(trimmed, window.location.origin);
      const t = parsed.searchParams.get('token');
      if (t) return t.trim();
    }
  } catch (e) {}
  return trimmed;
}

async function processDirectUrlToken(token) {
  isProcessingScan = true;
  pendingUrlToken = token;

  const placeholder = document.getElementById('scannerPlaceholder');
  const feedback = document.getElementById('scanFeedback');

  if (placeholder) {
    placeholder.classList.remove('d-none');
    placeholder.innerHTML = `
      <div class="spinner-border text-primary mb-3" role="status" style="width: 2.5rem; height: 2.5rem;"></div>
      <h6 class="fw-bold text-white mb-1">QR Code Verified!</h6>
      <span class="text-white-50 small" id="directScanStatus">Acquiring GPS location to verify office proximity...</span>
    `;
  }
  if (feedback) {
    feedback.innerHTML = `<span class="text-primary fw-semibold">Acquiring GPS location to verify office proximity...</span>`;
  }

  // If GPS coordinates not yet cached, attempt instant fetch (with 12s timeout for mobile GPS lock/permission)
  if (!userCoords && navigator.geolocation) {
    try {
      userCoords = await new Promise((resolve) => {
        navigator.geolocation.getCurrentPosition(
          pos => {
            const coords = { latitude: pos.coords.latitude, longitude: pos.coords.longitude, accuracy: pos.coords.accuracy };
            userCoords = coords;
            const acc = Math.round(pos.coords.accuracy);
            const distMeters = calculateHaversineDistance(OFFICE_CONFIG.lat, OFFICE_CONFIG.lon, coords.latitude, coords.longitude);
            updateGeofenceUI(coords.latitude, coords.longitude, acc, distMeters);
            resolve(coords);
          },
          err => {
            console.warn('Geolocation error:', err);
            resolve(null);
          },
          { enableHighAccuracy: true, timeout: 12000, maximumAge: 10000 }
        );
      });
    } catch (e) {
      userCoords = null;
    }
  }

  const statusEl = document.getElementById('directScanStatus');
  if (OFFICE_CONFIG.isActive && !isLocationReady()) {
    isProcessingScan = false;
    showLocationBlockedOverlay('Location Is Off', 'Location access is required before scanning attendance. Turn on GPS and tap Retry.');
    return;
  }
  if (statusEl) statusEl.textContent = 'Verifying attendance with office geofence...';

  try {
    const devInfo = (window.V2CDevice && typeof window.V2CDevice.getDeviceInfo === 'function') ? window.V2CDevice.getDeviceInfo() : {};
    const payload = {
      token: token,
      latitude: userCoords ? userCoords.latitude : null,
      longitude: userCoords ? userCoords.longitude : null,
      accuracy: userCoords ? userCoords.accuracy : null,
      device_uuid: devInfo.device_uuid || (window.V2CDevice && typeof window.V2CDevice.getUUID === 'function' ? window.V2CDevice.getUUID() : null),
      device_fingerprint: devInfo.device_fingerprint || (window.V2CDevice && typeof window.V2CDevice.getFingerprint === 'function' ? window.V2CDevice.getFingerprint() : null),
      device_name: devInfo.device_name || (window.V2CDevice && typeof window.V2CDevice.getPlatformSummary === 'function' ? window.V2CDevice.getPlatformSummary() : null),
      device_platform: devInfo.platform || (window.V2CDevice && typeof window.V2CDevice.detectPlatform === 'function' ? window.V2CDevice.detectPlatform() : null),
      device_browser: devInfo.browser || (window.V2CDevice && typeof window.V2CDevice.detectBrowser === 'function' ? window.V2CDevice.detectBrowser() : null)
    };

    const res = await fetch('../api/qr-validate.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(payload)
    });

    const rawText = await res.text();
    let result;
    try {
      result = JSON.parse(rawText);
    } catch (parseErr) {
      throw new Error(`Invalid server response (HTTP ${res.status})`);
    }

    if (result.data && result.data.auth_error) {
      window.location.href = '../login.php?redirect=' + encodeURIComponent('/member/scan.php');
      return;
    }

    if (result.success) {
      if (window.history && window.history.replaceState) {
        window.history.replaceState({}, document.title, window.location.pathname);
      }
      pendingUrlToken = null;
      if (placeholder) {
        placeholder.innerHTML = `
          <div class="rounded-circle bg-success text-white p-2 mb-2 d-inline-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
            <i data-lucide="check" style="width: 28px; height: 28px;"></i>
          </div>
          <h6 class="fw-bold text-white mb-0">Attendance Recorded!</h6>
        `;
        if (window.lucide) lucide.createIcons();
      }
      showAttendanceModal(result.data);
    } else {
      if (result.data && result.data.device_error) {
        if (placeholder) placeholder.classList.add('d-none');
        showDeviceErrorModal(result.data, result.message);
      } else if (result.data && result.data.already_completed) {
        if (placeholder) placeholder.classList.add('d-none');
        showAlreadyScannedModal(result.data);
      } else if (result.data && result.data.location_error) {
        if (placeholder) placeholder.classList.add('d-none');
        showLocationFailedModal(result.data);
      } else {
        if (placeholder) {
          placeholder.innerHTML = `
            <div class="p-3 text-center">
              <div class="text-danger mb-2"><i data-lucide="alert-circle" style="width: 40px; height: 40px;"></i></div>
              <h6 class="fw-bold text-white mb-1">Check-in Error</h6>
              <p class="text-white-50 small mb-3">${result.message || 'Unable to record attendance.'}</p>
              <button type="button" class="btn btn-sm btn-lime-vt px-3 fw-bold" onclick="location.reload()">
                <i data-lucide="refresh-cw" style="width: 14px; height: 14px;"></i> Try Again
              </button>
            </div>
          `;
          if (window.lucide) lucide.createIcons();
        }
        if (feedback) {
          feedback.innerHTML = `<span class="text-danger fw-semibold">${result.message}</span>`;
        }
        setTimeout(() => { isProcessingScan = false; }, 3000);
      }
    }
  } catch (err) {
    if (placeholder) {
      placeholder.innerHTML = `
        <div class="p-3 text-center">
          <div class="text-danger mb-2"><i data-lucide="wifi-off" style="width: 40px; height: 40px;"></i></div>
          <h6 class="fw-bold text-white mb-1">Network Error</h6>
          <p class="text-white-50 small mb-3">Failed to connect to the server. Please check your internet connection.</p>
          <button type="button" class="btn btn-sm btn-lime-vt px-3 fw-bold" onclick="location.reload()">
            <i data-lucide="refresh-cw" style="width: 14px; height: 14px;"></i> Retry
          </button>
        </div>
      `;
      if (window.lucide) lucide.createIcons();
    }
    if (feedback) {
      feedback.innerHTML = `<span class="text-danger">Network error validating attendance: ${escapeHtmlScan(err.message || 'Connection failed')}</span>`;
    }
    setTimeout(() => { isProcessingScan = false; }, 3000);
  }
}

function escapeHtmlScan(str) {
  return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

async function onScanSuccess(decodedText) {
  if (isProcessingScan) return;
  isProcessingScan = true;
  const scannedToken = extractQrToken(decodedText);

  document.getElementById('scanFeedback').innerHTML = `<span class="text-primary fw-bold">QR Detected! Verifying office proximity & attendance...</span>`;

  // If GPS coordinates not yet cached, attempt instant fetch before sending
  if (!userCoords && navigator.geolocation) {
    try {
      userCoords = await new Promise((resolve) => {
        navigator.geolocation.getCurrentPosition(
          pos => resolve({ latitude: pos.coords.latitude, longitude: pos.coords.longitude, accuracy: pos.coords.accuracy }),
          () => resolve(null),
          { enableHighAccuracy: true, timeout: 8000 }
        );
      });
    } catch (e) {}
  }

  try {
    const devInfo = (window.V2CDevice && typeof window.V2CDevice.getDeviceInfo === 'function') ? window.V2CDevice.getDeviceInfo() : {};
    const payload = {
      token: scannedToken,
      latitude: userCoords ? userCoords.latitude : null,
      longitude: userCoords ? userCoords.longitude : null,
      accuracy: userCoords ? userCoords.accuracy : null,
      device_uuid: devInfo.device_uuid || (window.V2CDevice && typeof window.V2CDevice.getUUID === 'function' ? window.V2CDevice.getUUID() : null),
      device_fingerprint: devInfo.device_fingerprint || (window.V2CDevice && typeof window.V2CDevice.getFingerprint === 'function' ? window.V2CDevice.getFingerprint() : null),
      device_name: devInfo.device_name || (window.V2CDevice && typeof window.V2CDevice.getPlatformSummary === 'function' ? window.V2CDevice.getPlatformSummary() : null),
      device_platform: devInfo.platform || (window.V2CDevice && typeof window.V2CDevice.detectPlatform === 'function' ? window.V2CDevice.detectPlatform() : null),
      device_browser: devInfo.browser || (window.V2CDevice && typeof window.V2CDevice.detectBrowser === 'function' ? window.V2CDevice.detectBrowser() : null)
    };

    const res = await fetch('../api/qr-validate.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(payload)
    });

    const rawText = await res.text();
    let result;
    try {
      result = JSON.parse(rawText);
    } catch (parseErr) {
      throw new Error(`Invalid server response (HTTP ${res.status})`);
    }

    if (result.data && result.data.auth_error) {
      window.location.href = '../login.php?redirect=' + encodeURIComponent('/member/scan.php');
      return;
    }

    if (result.success) {
      if (html5QrCode) {
        html5QrCode.pause(true);
      }
      showAttendanceModal(result.data);
    } else {
      // 1. Check if rejected due to Device Registration Policy
      if (result.data && result.data.device_error) {
        if (html5QrCode) {
          try { html5QrCode.pause(true); } catch (e) {}
        }
        showDeviceErrorModal(result.data, result.message);
      }
      // 2. Check if member already completed daily attendance (3rd scan)
      else if (result.data && result.data.already_completed) {
        if (html5QrCode) {
          html5QrCode.pause(true);
        }
        showAlreadyScannedModal(result.data);
      }
      // 3. Check if rejection was due to GPS office geofencing
      else if (result.data && result.data.location_error) {
        if (html5QrCode) {
          html5QrCode.pause(true);
        }
        showLocationFailedModal(result.data);
      } else {
        document.getElementById('scanFeedback').innerHTML = `<span class="text-danger fw-semibold">${result.message}</span>`;
        setTimeout(() => { isProcessingScan = false; }, 3000);
      }
    }
  } catch (err) {
    document.getElementById('scanFeedback').innerHTML = `<span class="text-danger">Network error validating attendance: ${escapeHtmlScan(err.message || 'Connection failed')}</span>`;
    setTimeout(() => { isProcessingScan = false; }, 3000);
  }
}

function onScanError(errorMessage) {
  // Silent frame scan event
}

function showDeviceErrorModal(data, message) {
  const modalEl = document.getElementById('deviceErrorModal');
  const modal = new bootstrap.Modal(modalEl);

  const heading = document.getElementById('deviceModalHeading');
  const msg = document.getElementById('deviceModalMessage');
  const regBox = document.getElementById('deviceRegisterBox');
  const pendingBox = document.getElementById('devicePendingBox');
  const limitBox = document.getElementById('deviceLimitBox');
  const detectedText = document.getElementById('modalDeviceDetectedText');
  const boxTitle = document.getElementById('deviceRegisterBoxTitle');
  const hintText = document.getElementById('deviceRegisterHint');
  const nameInput = document.getElementById('modalDeviceNameInput');

  // Reset display
  if (regBox) regBox.classList.add('d-none');
  if (pendingBox) pendingBox.classList.add('d-none');
  if (limitBox) limitBox.classList.add('d-none');

  if (msg) msg.textContent = message || data.message || 'Attendance scanning is permitted only from admin-approved devices.';

  const devInfo = window.V2CDevice ? window.V2CDevice.getDeviceInfo() : null;
  const platformSummary = devInfo ? (devInfo.platform + ' • ' + devInfo.browser) : (navigator.userAgent.slice(0, 30));
  if (detectedText) detectedText.textContent = platformSummary;
  if (nameInput && !nameInput.value) {
    nameInput.value = (devInfo && devInfo.platform) ? (devInfo.platform + ' Device') : 'My Device';
  }

  if (data.error_code === 'unregistered_device') {
    if (heading) heading.textContent = 'Unregistered Device Detected';
    if (data.can_register) {
      if (regBox) regBox.classList.remove('d-none');
      if (data.suggested_type === 'primary') {
        if (boxTitle) boxTitle.innerHTML = '<i data-lucide="shield" style="width: 14px; height: 14px;" class="me-1 text-primary"></i> Register Primary Device (Mandatory)';
        if (hintText) hintText.textContent = 'Each member must register at least one primary device. Scanning is only permitted from approved devices.';
      } else {
        if (boxTitle) boxTitle.innerHTML = '<i data-lucide="smartphone" style="width: 14px; height: 14px;" class="me-1 text-success"></i> Register Secondary Device (Optional)';
        if (hintText) hintText.textContent = 'You have 1 active device. Registering a secondary device is optional (maximum 2 devices allowed).';
      }
    } else {
      if (limitBox) limitBox.classList.remove('d-none');
    }
  } else if (data.error_code === 'device_pending') {
    if (heading) heading.textContent = 'Device Awaiting Approval';
    if (pendingBox) pendingBox.classList.remove('d-none');
  } else if (data.error_code === 'device_revoked') {
    if (heading) heading.textContent = 'Device Revoked';
  } else {
    if (heading) heading.textContent = 'Device Authorization Failed';
  }

  modalEl.addEventListener('hidden.bs.modal', function handler() {
    isProcessingScan = false;
    modalEl.removeEventListener('hidden.bs.modal', handler);
  });

  modal.show();
  if (window.lucide) lucide.createIcons();
}

// Register This Device from Modal
document.addEventListener('DOMContentLoaded', () => {
  const btnRegModal = document.getElementById('btnModalRegisterDevice');
  if (btnRegModal) {
    btnRegModal.addEventListener('click', async function() {
      const btn = this;
      const nameInput = document.getElementById('modalDeviceNameInput');
      const devInfo = (window.V2CDevice && typeof window.V2CDevice.getDeviceInfo === 'function') ? window.V2CDevice.getDeviceInfo() : {};
      const devName = (nameInput && nameInput.value.trim()) ? nameInput.value.trim() : (devInfo.device_name || 'My Device');

      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting...';

      try {
        const payload = {
          device_uuid: devInfo.device_uuid || (window.V2CDevice && typeof window.V2CDevice.getUUID === 'function' ? window.V2CDevice.getUUID() : null),
          device_fingerprint: devInfo.device_fingerprint || (window.V2CDevice && typeof window.V2CDevice.getFingerprint === 'function' ? window.V2CDevice.getFingerprint() : null),
          device_name: devName,
          platform: devInfo.platform || '',
          browser: devInfo.browser || '',
          user_agent: navigator.userAgent
        };

        const res = await fetch('../api/devices.php?action=register_device', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: JSON.stringify(payload)
        });

        const result = await res.json();
        if (result.success) {
          showToast(result.message, 'success');
          const rBox = document.getElementById('deviceRegisterBox');
          const pBox = document.getElementById('devicePendingBox');
          const hEl = document.getElementById('deviceModalHeading');
          const mEl = document.getElementById('deviceModalMessage');
          if (rBox) rBox.classList.add('d-none');
          if (pBox) pBox.classList.remove('d-none');
          if (hEl) hEl.textContent = 'Registration Submitted!';
          if (mEl) mEl.textContent = 'Your device registration has been submitted and is awaiting administrator approval.';
        } else {
          showToast(result.message || 'Registration failed.', 'danger');
          btn.disabled = false;
          btn.innerHTML = '<i data-lucide="plus-circle" style="width: 15px; height: 15px;"></i> Submit Device for Approval';
          if (window.lucide) lucide.createIcons();
        }
      } catch (err) {
        showToast('Network error submitting device registration.', 'danger');
        btn.disabled = false;
        btn.innerHTML = '<i data-lucide="plus-circle" style="width: 15px; height: 15px;"></i> Submit Device for Approval';
        if (window.lucide) lucide.createIcons();
      }
    });
  }
});

function showAlreadyScannedModal(data) {
  const modalEl = document.getElementById('alreadyScannedModal');
  const modal = new bootstrap.Modal(modalEl);

  document.getElementById('alreadyCheckInTime').textContent = data.check_in_ist || '--';
  document.getElementById('alreadyCheckOutTime').textContent = data.check_out_ist || '--';
  document.getElementById('alreadyDuration').textContent = data.duration_text || '--';

  modalEl.addEventListener('hidden.bs.modal', function handler() {
    isProcessingScan = false;
    if (html5QrCode && html5QrCode.isScanning) {
      try { html5QrCode.resume(); } catch (e) {}
    }
    modalEl.removeEventListener('hidden.bs.modal', handler);
  });

  modal.show();
  if (window.lucide) lucide.createIcons();
}

function showLocationFailedModal(data) {
  lastScanErrorData = data;
  const modalEl = document.getElementById('locationFailedModal');
  const modal = new bootstrap.Modal(modalEl);

  document.getElementById('locFailedMsg').textContent = data.message;
  document.getElementById('locFailedDist').textContent = (data.distance_m !== null) ? `${data.distance_m} meters` : 'Unknown';
  document.getElementById('locFailedRadius').textContent = `${data.allowed_radius_m || 100} meters`;

  modal.show();
  if (window.lucide) lucide.createIcons();
}

function showAttendanceModal(data) {
  const modalEl = document.getElementById('attendanceSuccessModal');
  const modal = new bootstrap.Modal(modalEl);

  const isEarly = (data.action === 'early_check_in_requested');
  const isCheckIn = (data.action === 'check_in');
  const banner = document.getElementById('modalBanner');
  const title = document.getElementById('modalActionTitle');
  const timestamp = document.getElementById('modalTimestamp');
  const comment = document.getElementById('modalFunnyComment');
  const commentWrap = document.getElementById('modalCommentWrap');
  const durationWrap = document.getElementById('modalDurationWrap');
  const durationText = document.getElementById('modalDurationText');
  const categoryWrap = document.getElementById('modalCategoryWrap');
  const categoryBadge = document.getElementById('modalCategoryBadge');
  const earlyNoticeWrap = document.getElementById('modalEarlyNoticeWrap');
  const earlyNoticeMsg = document.getElementById('modalEarlyNoticeMsg');
  const locBadge = document.getElementById('modalLocationBadge');

  if (data.location_verified && data.distance_m !== null) {
    locBadge.innerHTML = `<i data-lucide="map-pin" style="width: 13px; height: 13px;"></i> Verified ${data.distance_m}m from ${data.office_name || 'Office'}`;
  } else {
    locBadge.innerHTML = `<i data-lucide="shield-check" style="width: 13px; height: 13px;"></i> Office Geofence Verified`;
  }

  if (isEarly) {
    banner.style.background = 'linear-gradient(135deg, #D97706, #B45309)';
    title.textContent = 'EARLY SCAN RECORDED';
    timestamp.textContent = data.scan_time_ist;
    durationWrap.classList.add('d-none');
    categoryWrap.classList.add('d-none');
    commentWrap.classList.add('d-none');
    if (earlyNoticeWrap) {
      earlyNoticeWrap.classList.remove('d-none');
      if (data.message) earlyNoticeMsg.textContent = data.message;
    }
  } else if (isCheckIn) {
    if (earlyNoticeWrap) earlyNoticeWrap.classList.add('d-none');
    banner.style.background = 'linear-gradient(135deg, #16A34A, #15803D)';
    title.textContent = 'CHECK-IN SUCCESSFUL!';
    timestamp.textContent = data.check_in_ist;
    durationWrap.classList.add('d-none');

    // Dynamic Category Config for Highlights & Glow
    const catConfig = {
      'on_time': {
        class: 'vibe-punchline-card category-on_time my-3',
        tag: 'SUPER ON-TIME VIBE',
        emoji: '🚀',
        badgeCls: 'bg-success-subtle text-success border border-success-subtle'
      },
      'slightly_late': {
        class: 'vibe-punchline-card category-slightly_late my-3',
        tag: 'CLOSE CALL VIBE',
        emoji: '🏃‍♂️',
        badgeCls: 'bg-warning-subtle text-warning border border-warning-subtle'
      },
      'very_late': {
        class: 'vibe-punchline-card category-very_late my-3',
        tag: 'EPIC ROAST VIBE',
        emoji: '🎯',
        badgeCls: 'bg-danger-subtle text-danger border border-danger-subtle'
      }
    };

    const cfg = catConfig[data.category] || catConfig['on_time'];

    // Display Category Badge
    if (data.category_name) {
      categoryWrap.classList.remove('d-none');
      categoryBadge.className = `badge fs-6 px-3 py-1 ${cfg.badgeCls}`;
      categoryBadge.textContent = data.category_name;
    } else {
      categoryWrap.classList.add('d-none');
    }

    // Display punchline comment if available
    if (data.comment && data.comment.trim() !== '') {
      commentWrap.className = cfg.class;
      const vibeTag = document.getElementById('modalVibeTag');
      const vibeEmoji = document.getElementById('modalVibeEmoji');
      if (vibeTag) vibeTag.textContent = cfg.tag;
      if (vibeEmoji) vibeEmoji.textContent = cfg.emoji;

      comment.textContent = `“ ${data.comment.trim()} ”`;
      commentWrap.classList.remove('d-none');

      // Celebration Confetti
      if (typeof confetti === 'function') {
        confetti({
          particleCount: 65,
          spread: 75,
          origin: { y: 0.62 },
          colors: ['#B6E600', '#13264A', '#2E5388', '#F59E0B', '#10B981']
        });
      }

      // GSAP celebration entrance
      if (window.gsap) {
        gsap.fromTo('#modalCommentWrap',
          { scale: 0.72, opacity: 0, y: 24, rotation: -2 },
          { scale: 1, opacity: 1, y: 0, rotation: 0, duration: 0.55, delay: 0.15, ease: 'back.out(1.8)' }
        );
      }
    } else {
      commentWrap.classList.add('d-none');
    }
  } else {
    banner.style.background = 'linear-gradient(135deg, #6D28D9, #4F46E5)';
    title.textContent = 'CHECK-OUT SUCCESSFUL!';
    timestamp.textContent = data.check_out_ist;
    durationWrap.classList.remove('d-none');
    durationText.textContent = data.duration_text;
    categoryWrap.classList.add('d-none');
    commentWrap.classList.add('d-none');
  }

  modal.show();

  // GSAP Icon entrance
  if (window.gsap) {
    gsap.from('#modalIconWrap', { scale: 0, rotate: -45, duration: 0.5, ease: 'back.out(2)' });
  }

  if (window.lucide) {
    lucide.createIcons();
  }
}

// Retry Location Button
document.getElementById('btnRetryLocation').addEventListener('click', () => {
  const modalEl = document.getElementById('locationFailedModal');
  const modal = bootstrap.Modal.getInstance(modalEl);
  if (modal) modal.hide();

  requestUserLocation();
  isProcessingScan = false;
  if (pendingUrlToken) {
    document.getElementById('scanFeedback').textContent = 'Re-checking GPS location & validating attendance...';
    processDirectUrlToken(pendingUrlToken);
  } else {
    if (html5QrCode) html5QrCode.resume();
    document.getElementById('scanFeedback').textContent = 'Location refreshed. Re-scanning QR code...';
  }
});

// Open Location Exception Request Modal
document.getElementById('btnOpenExceptionModal').addEventListener('click', () => {
  const modalFailedEl = document.getElementById('locationFailedModal');
  const modalFailed = bootstrap.Modal.getInstance(modalFailedEl);
  if (modalFailed) modalFailed.hide();

  if (lastScanErrorData) {
    document.getElementById('modalExceptionDist').textContent = `${lastScanErrorData.distance_m || '--'} meters from office`;
    document.getElementById('modalExceptionAcc').textContent = (lastScanErrorData.accuracy_m) ? `±${lastScanErrorData.accuracy_m}m` : 'Normal';
  }

  const modalExcEl = document.getElementById('locationExceptionModal');
  const modalExc = new bootstrap.Modal(modalExcEl);
  modalExc.show();
});

// Submit Location Exception Form
document.getElementById('locationExceptionForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const reason = document.getElementById('exceptionReasonInput').value.trim();
  const submitBtn = document.getElementById('btnSubmitException');

  if (!reason) return;
  submitBtn.disabled = true;

  try {
    const payload = {
      reason: reason,
      latitude: userCoords ? userCoords.latitude : null,
      longitude: userCoords ? userCoords.longitude : null,
      accuracy_m: userCoords ? Math.round(userCoords.accuracy) : null,
      distance_m: lastScanErrorData ? lastScanErrorData.distance_m : null
    };

    const res = await fetch('../api/location-exception.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': '<?= csrfToken() ?>',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(payload)
    });

    const result = await res.json();
    if (result.success) {
      showToast(result.message, 'success');
      setTimeout(() => {
        window.location.href = '<?= BASE_URL ?>/member/dashboard.php';
      }, 1500);
    } else {
      showToast(result.message, 'danger');
      submitBtn.disabled = false;
    }
  } catch (err) {
    showToast('Failed to submit exception request.', 'danger');
    submitBtn.disabled = false;
  }
});

async function stopScanner(silentOverlay = false) {
  const placeholder = document.getElementById('scannerPlaceholder');
  const readerEl = document.getElementById('reader');
  const btnStart = document.getElementById('btnStartScan');
  const btnStop = document.getElementById('btnStopScan');
  const feedback = document.getElementById('scanFeedback');

  if (html5QrCode && html5QrCode.isScanning) {
    try {
      await html5QrCode.stop();
    } catch (e) {}
  }
  if (!silentOverlay && placeholder) {
    placeholder.style.removeProperty('display');
    placeholder.classList.remove('d-none');
    placeholder.classList.add('d-flex');
    placeholder.innerHTML = `
      <div class="text-center px-2">
        <i data-lucide="camera-off" class="mb-2 text-white-50" style="width: 32px; height: 32px;"></i>
        <div class="text-white small fw-semibold">Camera stopped</div>
      </div>
    `;
    if (window.lucide) lucide.createIcons();
  }
  if (btnStop) btnStop.classList.add('d-none');
  if (btnStart) {
    btnStart.classList.remove('d-none');
    btnStart.disabled = !isLocationReady();
  }
  if (!silentOverlay && feedback) feedback.textContent = 'Camera stopped.';
}

// Camera Start / Stop Controls
document.getElementById('btnStopScan').addEventListener('click', () => {
  stopScanner();
});

document.getElementById('btnStartScan').addEventListener('click', () => {
  startScanner();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
