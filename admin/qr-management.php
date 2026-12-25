<?php
/**
 * VibeTrack — Fixed Office Attendance QR Management & Display
 * file: admin/qr-management.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/QRManager.php';
require_once dirname(__DIR__) . '/includes/LocationManager.php';

requireAdmin();

$pageTitle = 'Office QR Management';
$activeNav = 'qr-management.php';

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$activeQR = QRManager::getActiveToken($db, $adminId);
$office = LocationManager::getOfficeSettings($db);

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<style>
.qr-display-box {
  width: fit-content;
  max-width: 100%;
  padding: 0.85rem !important;
}
.qr-display-box svg {
  width: min(250px, 34vh);
  height: min(250px, 34vh);
  max-width: 100%;
  display: block;
  margin: 0 auto;
}
@media print {
  body * {
    visibility: hidden;
  }
  #printableArea, #printableArea * {
    visibility: visible;
  }
  #printableArea {
    position: absolute;
    left: 0;
    top: 0;
    width: 100%;
    margin: 0;
    padding: 2.5rem;
    box-shadow: none !important;
    border: none !important;
  }
  .qr-display-box svg {
    width: 320px;
    height: 320px;
  }
  .no-print {
    display: none !important;
  }
}
</style>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3 no-print">
  <div>
    <h2 class="mb-0" style="font-size: 1.45rem;">Fixed Office Attendance QR</h2>
    <p class="text-muted m-0" style="font-size: 0.85rem;">Permanent office QR code for team check-in and check-out.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">
      <i data-lucide="printer"></i>
      <span>Print QR Poster</span>
    </button>
    <button class="btn btn-sm btn-outline-secondary" id="btnDownloadSvg">
      <i data-lucide="download"></i>
      <span>Download SVG</span>
    </button>
    <button class="btn btn-sm btn-outline-secondary" id="btnToggleFullscreen">
      <i data-lucide="maximize"></i>
      <span>Fullscreen</span>
    </button>
  </div>
</div>

<div class="row g-3 justify-content-center align-items-start">
  <!-- Left Column: Fixed QR Code Display Card -->
  <div class="col-12 col-md-8 col-xl-6 text-center">
    <div class="card-vt shadow-lg p-3 p-md-4" id="printableArea">
      <!-- Title & Office Name -->
      <div class="mb-1">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 mb-1">
          <i data-lucide="building" style="width: 13px; height: 13px;"></i> <?= htmlspecialchars($office['office_name'] ?? 'Office Location') ?>
        </span>
        <h4 class="m-0 fw-bold text-dark">OFFICE ATTENDANCE QR</h4>
      </div>
      <p class="text-muted mb-2" style="font-size: 0.84rem;">
        Open <strong><?= APP_NAME ?></strong> on your phone &amp; tap <strong>Scan QR</strong> to Clock In or Out
      </p>

      <!-- SVG QR Code Wrapper -->
      <div id="qrCodeContainer" class="qr-display-box bg-white rounded-4 border shadow-sm my-2 mx-auto">
        <?= $activeQR['svg'] ?>
      </div>

      <!-- Instructions Under Code (Great for Print) -->
      <div class="mt-2 text-muted" style="font-size: 0.82rem;">
        <i data-lucide="map-pin" style="width: 14px; height: 14px;" class="text-success me-1"></i>
        <span>GPS Geofence Protected &bull; Must be scanned on-site within <?= (int)($office['allowed_radius_m'] ?? 100) ?>m</span>
      </div>

      <!-- Status & Stats Footer -->
      <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 gap-sm-4 mt-3 pt-2 border-top no-print">
        <div>
          <small class="text-muted d-block text-uppercase fw-semibold" style="font-size: 0.7rem;">QR Policy</small>
          <span id="qrStatusBadge" class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 mt-1">FIXED &amp; ACTIVE</span>
        </div>
        <div>
          <small class="text-muted d-block text-uppercase fw-semibold" style="font-size: 0.7rem;">Total Scans</small>
          <span id="qrScanCount" class="fw-bold fs-6 text-dark"><?= $activeQR['scan_count'] ?? 0 ?></span>
        </div>
        <div>
          <small class="text-muted d-block text-uppercase fw-semibold" style="font-size: 0.7rem;">Created On</small>
          <span id="qrCreatedIst" class="fw-semibold text-muted" style="font-size: 0.82rem;"><?= $activeQR['created_ist'] ?? 'Permanent' ?></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Right Column: Settings & Admin Controls -->
  <div class="col-12 col-md-8 col-xl-5 no-print">
    <?php if (strpos(BASE_URL, 'localhost') !== false || strpos(BASE_URL, '127.0.0.1') !== false): ?>
      <div class="alert alert-warning text-start mb-3 py-2 px-3 small border-warning-subtle">
        <div class="fw-bold mb-1"><i data-lucide="alert-triangle" style="width: 14px; height: 14px;"></i> Testing on Mobile?</div>
        This QR links to <code><?= htmlspecialchars(BASE_URL) ?></code>. To test with your phone camera, open this page using your computer's Wi-Fi IP or your live domain.
      </div>
    <?php endif; ?>
    <!-- Policy Card -->
    <div class="card-vt mb-4">
      <div class="d-flex align-items-center gap-2 mb-3">
        <div class="p-2 rounded bg-success-subtle text-success">
          <i data-lucide="shield-check" style="width: 20px; height: 20px;"></i>
        </div>
        <div>
          <h5 class="m-0 fw-bold">Fixed QR Architecture</h5>
          <small class="text-muted">Permanent check-in code</small>
        </div>
      </div>

      <div class="alert alert-info border-info-subtle small mb-3">
        <strong><i data-lucide="info" style="width: 14px; height: 14px;"></i> No Daily Rotation Needed:</strong><br>
        This QR code is static and permanent. You can print it on paper, stickers, or acrylic stands and place it at the office entrance. Members scan this exact code each day.
      </div>

      <p class="text-muted small mb-0">
        Physical attendance security is enforced by <strong>server-side GPS Geofencing</strong>, ensuring only members physically inside the office radius can submit scans.
      </p>
    </div>

    <!-- Admin Emergency Controls -->
    <div class="card-vt border-warning-subtle">
      <div class="d-flex align-items-center gap-2 mb-3 text-warning">
        <i data-lucide="alert-triangle" style="width: 20px; height: 20px;"></i>
        <h5 class="m-0 fw-bold text-dark">Admin QR Controls</h5>
      </div>

      <p class="text-muted small mb-3">
        The QR code should only be changed in rare circumstances (e.g. if the QR token is shared outside the office or during security audits).
      </p>

      <div class="d-grid gap-2">
        <button type="button" class="btn btn-outline-warning text-dark fw-semibold py-2" id="btnOpenRegenerateModal">
          <i data-lucide="refresh-cw" class="me-1"></i>
          <span>Regenerate Fixed QR Code</span>
        </button>

        <button type="button" class="btn btn-outline-danger py-2" id="btnDeactivateQR" data-token-id="<?= $activeQR['id'] ?>">
          <i data-lucide="shield-off" class="me-1"></i>
          <span>Deactivate QR (Suspend Attendance)</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Confirm Regenerate Fixed QR -->
<div class="modal fade" id="confirmRegenerateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold text-danger d-flex align-items-center gap-2">
          <i data-lucide="alert-triangle"></i>
          <span>Regenerate Fixed Office QR?</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="regenerateQRForm">
        <div class="modal-body">
          <div class="alert alert-danger py-2 px-3 mb-3 small">
            <strong>Warning:</strong> Regenerating the QR code will <strong>immediately invalidate</strong> the current QR code.
            Any printed posters or desk cards will stop working and must be reprinted.
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Reason for Regeneration <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="reason" id="regenerateReasonInput" placeholder="e.g. Routine security reset, suspected unauthorized photo" required>
            <small class="text-muted">This reason is logged in the administrative audit trail.</small>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger fw-semibold" id="btnConfirmRegenerate">
            <i data-lucide="refresh-cw" class="me-1"></i>
            <span>Yes, Invalidate Old &amp; Generate New QR</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
let currentTokenId = <?= $activeQR['id'] ?>;

// Fullscreen toggle for office display tablets
document.getElementById('btnToggleFullscreen').addEventListener('click', () => {
  const elem = document.getElementById('printableArea');
  if (!document.fullscreenElement) {
    elem.requestFullscreen().catch(err => alert(`Error entering fullscreen: ${err.message}`));
  } else {
    document.exitFullscreen();
  }
});

// Download SVG file
document.getElementById('btnDownloadSvg').addEventListener('click', () => {
  const svgEl = document.querySelector('#qrCodeContainer svg');
  if (!svgEl) {
    showToast('No SVG QR found to download.', 'warning');
    return;
  }
  const svgData = new XMLSerializer().serializeToString(svgEl);
  const blob = new Blob([svgData], { type: 'image/svg+xml;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const downloadLink = document.createElement('a');
  downloadLink.href = url;
  downloadLink.download = 'vibetrack-fixed-office-qr.svg';
  document.body.appendChild(downloadLink);
  downloadLink.click();
  document.body.removeChild(downloadLink);
  URL.revokeObjectURL(url);
  showToast('Fixed QR Code SVG downloaded!', 'success');
});

// Open Regenerate Confirmation Modal
const regenModalEl = document.getElementById('confirmRegenerateModal');
const regenModal = new bootstrap.Modal(regenModalEl);

document.getElementById('btnOpenRegenerateModal').addEventListener('click', () => {
  document.getElementById('regenerateReasonInput').value = '';
  regenModal.show();
});

// Submit Regenerate Form
document.getElementById('regenerateQRForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const reason = document.getElementById('regenerateReasonInput').value.trim();
  const submitBtn = document.getElementById('btnConfirmRegenerate');

  if (!reason) return;
  submitBtn.disabled = true;

  const formData = new FormData();
  formData.append('reason', reason);
  formData.append('<?= CSRF_TOKEN_NAME ?>', '<?= csrfToken() ?>');

  try {
    const res = await fetch('<?= BASE_URL ?>/api/qr-generate.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      document.getElementById('qrCodeContainer').innerHTML = result.data.svg;
      document.getElementById('qrScanCount').textContent = '0';
      document.getElementById('qrCreatedIst').textContent = result.data.created_ist || 'Just Now';
      document.getElementById('qrStatusBadge').textContent = 'FIXED & ACTIVE';
      document.getElementById('qrStatusBadge').className = 'badge bg-success-subtle text-success border border-success-subtle px-3 py-1 mt-1';
      currentTokenId = result.data.id;
      
      regenModal.hide();
      showToast('New Fixed Office QR Code Generated! Please reprint posters.', 'success');
      if (window.lucide) lucide.createIcons();
    } else {
      showToast(result.message, 'danger');
    }
  } catch (err) {
    showToast('Failed to regenerate fixed QR code.', 'danger');
  } finally {
    submitBtn.disabled = false;
  }
});

// Deactivate / Suspend QR
document.getElementById('btnDeactivateQR').addEventListener('click', async function () {
  if (!confirm('Suspend QR Attendance? Members will not be able to scan until re-activated.')) {
    return;
  }

  const formData = new FormData();
  formData.append('token_id', currentTokenId);
  formData.append('active', '0');
  formData.append('<?= CSRF_TOKEN_NAME ?>', '<?= csrfToken() ?>');

  try {
    const res = await fetch('<?= BASE_URL ?>/api/qr-toggle.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      document.getElementById('qrStatusBadge').textContent = 'SUSPENDED';
      document.getElementById('qrStatusBadge').className = 'badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1 mt-1';
      showToast('QR Attendance Suspended', 'warning');
    }
  } catch (err) {
    showToast('Failed to suspend QR.', 'danger');
  }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
