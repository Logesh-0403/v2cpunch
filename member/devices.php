<?php
/**
 * V2C LogIn – Member Registered Devices & Device Replacement
 * file: member/devices.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/DeviceManager.php';
requireMember();

$pageTitle = 'Registered Devices';
$activeNav = 'devices.php';

$db = getDB();
$memberId = (int) $_SESSION['user_id'];

$allDevices = DeviceManager::getMemberDevices($db, $memberId);
$primaryDevice = DeviceManager::getPrimaryDevice($db, $memberId);
$secondaryDevice = DeviceManager::getSecondaryDevice($db, $memberId);
$replacementRequests = DeviceManager::getMemberReplacementRequests($db, $memberId);

$approvedDevices = array_filter($allDevices, fn($d) => $d['status'] === 'approved');
$pendingDevices = array_filter($allDevices, fn($d) => $d['status'] === 'pending');
$activeCount = count($approvedDevices);
$totalRegistered = count($approvedDevices) + count($pendingDevices);
$canRegisterMore = ($totalRegistered < 2);

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Include Device Identification Helper -->
<script src="<?= BASE_URL ?>/assets/js/device-id.js"></script>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Registered Devices</h2>
    <p class="text-muted m-0">Manage your authorized devices for QR attendance scanning (Max 2 devices).</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($canRegisterMore): ?>
      <button class="btn btn-lime-vt" onclick="openRegisterCurrentDeviceModal()">
        <i data-lucide="smartphone"></i>
        <span>Register This Device</span>
      </button>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/member/scan.php" class="btn btn-primary-vt">
      <i data-lucide="qr-code"></i>
      <span>Go to Scanner</span>
    </a>
  </div>
</div>

<!-- Policy Notice Banner -->
<div class="alert alert-light border shadow-sm p-3 rounded-3 mb-4 d-flex align-items-start gap-3">
  <div class="rounded-circle bg-primary-subtle text-primary p-2 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px;">
    <i data-lucide="shield-check" style="width: 20px; height: 20px;"></i>
  </div>
  <div class="small">
    <div class="fw-bold text-dark mb-1">Device Registration Policy</div>
    <ul class="mb-0 ps-3 text-muted" style="line-height: 1.5;">
      <li><strong>1 Mandatory Primary Device:</strong> You must register at least one primary device to scan attendance.</li>
      <li><strong>1 Optional Secondary Device:</strong> You may register an optional secondary device as backup (max 2 approved devices total).</li>
      <li><strong>Admin Approval Required:</strong> Attendance scanning is permitted only from approved devices. New registrations and replacement requests require admin approval.</li>
      <li><strong>Device Replacement:</strong> To change a device, submit a replacement request. Your old device remains active until the replacement is approved.</li>
    </ul>
  </div>
</div>

<!-- Summary KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="smartphone" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Registered Devices</div>
        <div class="kpi-card-value"><?= $totalRegistered ?> / 2</div>
        <div class="kpi-card-sub"><?= $canRegisterMore ? 'Slot available' : 'Maximum reached' ?></div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="check-circle" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Primary Device</div>
        <div class="kpi-card-value" style="font-size: 1.15rem;">
          <?php if ($primaryDevice && $primaryDevice['status'] === 'approved'): ?>
            <span class="text-success">Approved</span>
          <?php elseif ($primaryDevice && $primaryDevice['status'] === 'pending'): ?>
            <span class="text-warning">Pending</span>
          <?php else: ?>
            <span class="text-danger">Not Set</span>
          <?php endif; ?>
        </div>
        <div class="kpi-card-sub text-truncate"><?= $primaryDevice ? htmlspecialchars($primaryDevice['device_name']) : 'Action required' ?></div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="tablet" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Secondary Device</div>
        <div class="kpi-card-value" style="font-size: 1.15rem;">
          <?php if ($secondaryDevice && $secondaryDevice['status'] === 'approved'): ?>
            <span class="text-success">Approved</span>
          <?php elseif ($secondaryDevice && $secondaryDevice['status'] === 'pending'): ?>
            <span class="text-warning">Pending</span>
          <?php else: ?>
            <span class="text-muted">Optional</span>
          <?php endif; ?>
        </div>
        <div class="kpi-card-sub text-truncate"><?= $secondaryDevice ? htmlspecialchars($secondaryDevice['device_name']) : 'Backup device' ?></div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="laptop" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">This Device Status</div>
        <div class="kpi-card-value" style="font-size: 1.05rem;" id="thisDeviceStatusValue">Checking...</div>
        <div class="kpi-card-sub" id="thisDeviceSubText">Detecting device ID...</div>
      </div>
    </div>
  </div>
</div>

<!-- Registered Devices Grid (Primary & Secondary) -->
<div class="row g-4 mb-4">
  <!-- Primary Device Card -->
  <div class="col-12 col-md-6">
    <div class="card-vt h-100 p-4 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div>
            <span class="badge bg-primary text-white mb-2">PRIMARY DEVICE (MANDATORY)</span>
            <h5 class="fw-bold mb-1">
              <?= $primaryDevice ? htmlspecialchars($primaryDevice['device_name']) : 'No Primary Device Registered' ?>
            </h5>
            <small class="text-muted">
              <?= $primaryDevice ? htmlspecialchars($primaryDevice['platform'] . ' • ' . $primaryDevice['browser']) : 'You must register a primary device to scan attendance' ?>
            </small>
          </div>
          <?php if ($primaryDevice): ?>
            <?php if ($primaryDevice['status'] === 'approved'): ?>
              <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                <i data-lucide="check-circle" style="width: 14px; height: 14px;"></i> Approved
              </span>
            <?php elseif ($primaryDevice['status'] === 'pending'): ?>
              <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">
                <i data-lucide="clock" style="width: 14px; height: 14px;"></i> Awaiting Approval
              </span>
            <?php elseif ($primaryDevice['status'] === 'revoked'): ?>
              <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">Revoked</span>
            <?php else: ?>
              <span class="badge bg-danger-subtle text-danger border px-2 py-1">Rejected</span>
            <?php endif; ?>
          <?php else: ?>
            <span class="badge bg-danger-subtle text-danger border px-2 py-1">Not Registered</span>
          <?php endif; ?>
        </div>

        <?php if ($primaryDevice): ?>
          <div class="bg-light p-3 rounded-3 small mb-3">
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Device UUID:</span>
              <code class="text-dark"><?= substr($primaryDevice['device_uuid'], 0, 16) ?>...</code>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Registered On:</span>
              <span class="fw-medium text-dark"><?= date('M d, Y h:i A', strtotime($primaryDevice['created_at'])) ?></span>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Last Active:</span>
              <span class="fw-medium text-dark"><?= $primaryDevice['last_active_at'] ? date('M d, Y h:i A', strtotime($primaryDevice['last_active_at'])) : 'Never' ?></span>
            </div>
            <?php if (!empty($primaryDevice['approved_at'])): ?>
              <div class="d-flex justify-content-between">
                <span class="text-muted">Approved Date:</span>
                <span class="text-success fw-medium"><?= date('M d, Y', strtotime($primaryDevice['approved_at'])) ?></span>
              </div>
            <?php endif; ?>
            <?php if (!empty($primaryDevice['rejected_reason'])): ?>
              <div class="d-flex justify-content-between mt-1 text-danger">
                <span>Note:</span>
                <span><?= htmlspecialchars($primaryDevice['rejected_reason']) ?></span>
              </div>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="text-center py-4 bg-light rounded-3 mb-3">
            <div class="text-muted mb-2"><i data-lucide="smartphone" style="width: 36px; height: 36px;"></i></div>
            <div class="text-muted small">You have not registered your primary device yet.</div>
          </div>
        <?php endif; ?>
      </div>

      <div class="pt-2 border-top">
        <?php if ($primaryDevice && $primaryDevice['status'] === 'approved'): ?>
          <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="openReplaceDeviceModal(<?= $primaryDevice['id'] ?>, 'Primary Device: <?= htmlspecialchars(addslashes($primaryDevice['device_name'])) ?>')">
            <i data-lucide="refresh-cw" style="width: 14px; height: 14px;"></i> Request Primary Device Replacement
          </button>
        <?php elseif (!$primaryDevice || $primaryDevice['status'] === 'revoked' || $primaryDevice['status'] === 'rejected'): ?>
          <button type="button" class="btn btn-sm btn-lime-vt w-100" onclick="openRegisterCurrentDeviceModal('primary')">
            <i data-lucide="plus-circle" style="width: 14px; height: 14px;"></i> Register This Device as Primary
          </button>
        <?php else: ?>
          <button type="button" class="btn btn-sm btn-light w-100 text-muted" disabled>
            <i data-lucide="clock" style="width: 14px; height: 14px;"></i> Pending Admin Review
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Secondary Device Card -->
  <div class="col-12 col-md-6">
    <div class="card-vt h-100 p-4 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div>
            <span class="badge bg-secondary text-white mb-2">SECONDARY DEVICE (OPTIONAL)</span>
            <h5 class="fw-bold mb-1">
              <?= $secondaryDevice ? htmlspecialchars($secondaryDevice['device_name']) : 'No Secondary Device Registered' ?>
            </h5>
            <small class="text-muted">
              <?= $secondaryDevice ? htmlspecialchars($secondaryDevice['platform'] . ' • ' . $secondaryDevice['browser']) : 'Optional backup device for attendance scanning' ?>
            </small>
          </div>
          <?php if ($secondaryDevice): ?>
            <?php if ($secondaryDevice['status'] === 'approved'): ?>
              <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                <i data-lucide="check-circle" style="width: 14px; height: 14px;"></i> Approved
              </span>
            <?php elseif ($secondaryDevice['status'] === 'pending'): ?>
              <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1">
                <i data-lucide="clock" style="width: 14px; height: 14px;"></i> Awaiting Approval
              </span>
            <?php elseif ($secondaryDevice['status'] === 'revoked'): ?>
              <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">Revoked</span>
            <?php else: ?>
              <span class="badge bg-danger-subtle text-danger border px-2 py-1">Rejected</span>
            <?php endif; ?>
          <?php else: ?>
            <span class="badge bg-light text-muted border px-2 py-1">Optional</span>
          <?php endif; ?>
        </div>

        <?php if ($secondaryDevice): ?>
          <div class="bg-light p-3 rounded-3 small mb-3">
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Device UUID:</span>
              <code class="text-dark"><?= substr($secondaryDevice['device_uuid'], 0, 16) ?>...</code>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Registered On:</span>
              <span class="fw-medium text-dark"><?= date('M d, Y h:i A', strtotime($secondaryDevice['created_at'])) ?></span>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Last Active:</span>
              <span class="fw-medium text-dark"><?= $secondaryDevice['last_active_at'] ? date('M d, Y h:i A', strtotime($secondaryDevice['last_active_at'])) : 'Never' ?></span>
            </div>
            <?php if (!empty($secondaryDevice['approved_at'])): ?>
              <div class="d-flex justify-content-between">
                <span class="text-muted">Approved Date:</span>
                <span class="text-success fw-medium"><?= date('M d, Y', strtotime($secondaryDevice['approved_at'])) ?></span>
              </div>
            <?php endif; ?>
            <?php if (!empty($secondaryDevice['rejected_reason'])): ?>
              <div class="d-flex justify-content-between mt-1 text-danger">
                <span>Note:</span>
                <span><?= htmlspecialchars($secondaryDevice['rejected_reason']) ?></span>
              </div>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="text-center py-4 bg-light rounded-3 mb-3">
            <div class="text-muted mb-2"><i data-lucide="tablet" style="width: 36px; height: 36px;"></i></div>
            <div class="text-muted small">You can optionally register a backup phone, tablet, or work laptop.</div>
          </div>
        <?php endif; ?>
      </div>

      <div class="pt-2 border-top">
        <?php if ($secondaryDevice && $secondaryDevice['status'] === 'approved'): ?>
          <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="openReplaceDeviceModal(<?= $secondaryDevice['id'] ?>, 'Secondary Device: <?= htmlspecialchars(addslashes($secondaryDevice['device_name'])) ?>')">
            <i data-lucide="refresh-cw" style="width: 14px; height: 14px;"></i> Request Secondary Device Replacement
          </button>
        <?php elseif (!$secondaryDevice && $primaryDevice && $primaryDevice['status'] === 'approved'): ?>
          <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="openRegisterCurrentDeviceModal('secondary')">
            <i data-lucide="plus-circle" style="width: 14px; height: 14px;"></i> Register This Device as Secondary
          </button>
        <?php elseif ($secondaryDevice && $secondaryDevice['status'] === 'pending'): ?>
          <button type="button" class="btn btn-sm btn-light w-100 text-muted" disabled>
            <i data-lucide="clock" style="width: 14px; height: 14px;"></i> Pending Admin Review
          </button>
        <?php else: ?>
          <button type="button" class="btn btn-sm btn-light w-100 text-muted" disabled>
            Register Primary Device First
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Device Replacement Requests History -->
<?php if (!empty($replacementRequests)): ?>
  <div class="card-vt mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="fw-bold mb-0">Device Replacement Requests</h5>
      <span class="badge bg-light text-dark border"><?= count($replacementRequests) ?> request(s)</span>
    </div>

    <div class="table-responsive">
      <table class="table-vt">
        <thead>
          <tr>
            <th>Date</th>
            <th>Old Device</th>
            <th>New Device</th>
            <th>Reason</th>
            <th>Status</th>
            <th>Admin Notes</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($replacementRequests as $req): ?>
            <tr>
              <td class="small text-muted"><?= date('M d, Y h:i A', strtotime($req['created_at'])) ?></td>
              <td>
                <span class="badge bg-light text-dark border me-1"><?= strtoupper($req['old_device_type']) ?></span>
                <span class="fw-medium"><?= htmlspecialchars($req['old_device_name']) ?></span>
              </td>
              <td>
                <span class="fw-bold text-dark"><?= htmlspecialchars($req['new_device_name']) ?></span>
                <small class="text-muted d-block"><?= htmlspecialchars($req['new_platform'] . ' • ' . $req['new_browser']) ?></small>
              </td>
              <td class="small"><?= htmlspecialchars($req['reason']) ?></td>
              <td>
                <?php if ($req['status'] === 'approved'): ?>
                  <span class="badge bg-success text-white">Approved</span>
                <?php elseif ($req['status'] === 'rejected'): ?>
                  <span class="badge bg-danger text-white">Rejected</span>
                <?php else: ?>
                  <span class="badge bg-warning text-dark">Pending Review</span>
                <?php endif; ?>
              </td>
              <td class="small text-muted"><?= htmlspecialchars($req['review_notes'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- Modal: Register Current Device -->
<div class="modal fade" id="registerDeviceModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold" id="registerModalTitle">Register This Device</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="formRegisterDevice">
        <div class="modal-body p-4">
          <div class="alert alert-info small mb-3">
            <i data-lucide="info" style="width: 16px; height: 16px;" class="me-1"></i>
            This device will be submitted to the administrator for approval. Once approved, you will be authorized to scan attendance from it.
          </div>

          <div class="mb-3">
            <label class="form-label small fw-bold">Device Name / Label</label>
            <input type="text" class="form-control" id="regDeviceName" required placeholder="e.g. My iPhone 15, Work Laptop">
            <div class="form-text">Give your device an identifiable name so you and your administrator can recognize it.</div>
          </div>

          <div class="bg-light p-3 rounded-3 small">
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Detected Platform:</span>
              <span class="fw-bold text-dark" id="regPlatformText">Detecting...</span>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Detected Browser:</span>
              <span class="fw-bold text-dark" id="regBrowserText">Detecting...</span>
            </div>
            <div class="d-flex justify-content-between">
              <span class="text-muted">Device UUID:</span>
              <code class="text-dark" id="regUuidText">...</code>
            </div>
          </div>
        </div>
        <div class="modal-footer border-top">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-lime-vt px-4" id="btnSubmitRegister">
            <i data-lucide="check" style="width: 16px; height: 16px;"></i> Submit for Approval
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Request Device Replacement -->
<div class="modal fade" id="replaceDeviceModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold">Request Device Replacement</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="formReplaceDevice">
        <input type="hidden" id="replaceOldDeviceId" value="">
        <div class="modal-body p-4">
          <div class="alert alert-warning small mb-3">
            <i data-lucide="shield-alert" style="width: 16px; height: 16px;" class="me-1"></i>
            <strong>Policy:</strong> Your old device will remain active until the administrator reviews and approves this replacement request. Once approved, the old device is revoked and this device becomes active.
          </div>

          <div class="mb-3">
            <label class="form-label small fw-bold">Device Being Replaced</label>
            <input type="text" class="form-control bg-light" id="replaceOldDeviceLabel" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-bold">New Device Name / Label</label>
            <input type="text" class="form-control" id="replaceNewDeviceName" required placeholder="e.g. New iPhone 16">
            <div class="form-text">Label for the current device replacing your old device.</div>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-bold">Reason for Replacement <span class="text-danger">*</span></label>
            <textarea class="form-control" id="replaceReason" rows="3" required placeholder="e.g. Upgraded to new phone, old phone damaged, changing primary work device..."></textarea>
          </div>

          <div class="bg-light p-3 rounded-3 small">
            <div class="fw-bold text-dark mb-1">New Device Detected:</div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Platform & Browser:</span>
              <span class="fw-medium text-dark" id="repDetectedInfo">...</span>
            </div>
            <div class="d-flex justify-content-between">
              <span class="text-muted">Device UUID:</span>
              <code class="text-dark" id="repDetectedUuid">...</code>
            </div>
          </div>
        </div>
        <div class="modal-footer border-top">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt px-4" id="btnSubmitReplace">
            <i data-lucide="send" style="width: 16px; height: 16px;"></i> Submit Replacement Request
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
window.BASE_URL = '<?= BASE_URL ?>';

document.addEventListener('DOMContentLoaded', () => {
  const info = V2CDevice.getDeviceInfo();
  const currentUuid = info.device_uuid;

  // Check matching device in server list
  const allDevices = <?= json_encode($allDevices) ?>;
  const match = allDevices.find(d => d.device_uuid === currentUuid);

  const statusEl = document.getElementById('thisDeviceStatusValue');
  const subEl = document.getElementById('thisDeviceSubText');

  if (match) {
    if (match.status === 'approved') {
      statusEl.innerHTML = `<span class="text-success"><i data-lucide="check-circle" style="width:16px;height:16px;"></i> Approved</span>`;
      subEl.textContent = `${match.device_type.toUpperCase()} • Ready to scan`;
    } else if (match.status === 'pending') {
      statusEl.innerHTML = `<span class="text-warning"><i data-lucide="clock" style="width:16px;height:16px;"></i> Pending</span>`;
      subEl.textContent = `Awaiting admin approval`;
    } else if (match.status === 'revoked') {
      statusEl.innerHTML = `<span class="text-secondary">Revoked</span>`;
      subEl.textContent = `Device has been revoked`;
    } else {
      statusEl.innerHTML = `<span class="text-danger">Rejected</span>`;
      subEl.textContent = `Registration denied`;
    }
  } else {
    statusEl.innerHTML = `<span class="text-muted"><i data-lucide="alert-circle" style="width:16px;height:16px;"></i> Unregistered</span>`;
    subEl.textContent = info.device_name;
  }

  if (window.lucide) lucide.createIcons();
});

function openRegisterCurrentDeviceModal(suggestedType) {
  const info = V2CDevice.getDeviceInfo();
  document.getElementById('regDeviceName').value = info.device_name;
  document.getElementById('regPlatformText').textContent = info.platform;
  document.getElementById('regBrowserText').textContent = info.browser;
  document.getElementById('regUuidText').textContent = info.device_uuid.substring(0, 20) + '...';

  const titleEl = document.getElementById('registerModalTitle');
  if (suggestedType === 'primary') {
    titleEl.textContent = 'Register Primary Device (Mandatory)';
  } else if (suggestedType === 'secondary') {
    titleEl.textContent = 'Register Secondary Device (Optional)';
  } else {
    titleEl.textContent = 'Register This Device';
  }

  const modal = new bootstrap.Modal(document.getElementById('registerDeviceModal'));
  modal.show();
}

function openReplaceDeviceModal(oldDeviceId, label) {
  const info = V2CDevice.getDeviceInfo();
  document.getElementById('replaceOldDeviceId').value = oldDeviceId;
  document.getElementById('replaceOldDeviceLabel').value = label;
  document.getElementById('replaceNewDeviceName').value = info.device_name;
  document.getElementById('repDetectedInfo').textContent = `${info.platform} (${info.browser})`;
  document.getElementById('repDetectedUuid').textContent = info.device_uuid.substring(0, 20) + '...';
  document.getElementById('replaceReason').value = '';

  const modal = new bootstrap.Modal(document.getElementById('replaceDeviceModal'));
  modal.show();
}

document.getElementById('formRegisterDevice').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('btnSubmitRegister');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Registering...';

  try {
    const customName = document.getElementById('regDeviceName').value;
    const res = await V2CDevice.register(customName);

    if (res.success) {
      showToast(res.message, 'success');
      setTimeout(() => location.reload(), 1200);
    } else {
      showToast(res.message || 'Registration failed', 'danger');
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="check" style="width: 16px; height: 16px;"></i> Submit for Approval';
      if (window.lucide) lucide.createIcons();
    }
  } catch (err) {
    showToast('Failed to connect to device server.', 'danger');
    btn.disabled = false;
    btn.innerHTML = '<i data-lucide="check" style="width: 16px; height: 16px;"></i> Submit for Approval';
  }
});

document.getElementById('formReplaceDevice').addEventListener('submit', async (e) => {
  e.preventDefault();
  const oldDeviceId = document.getElementById('replaceOldDeviceId').value;
  const reason = document.getElementById('replaceReason').value;
  const customName = document.getElementById('replaceNewDeviceName').value;

  const btn = document.getElementById('btnSubmitReplace');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting...';

  try {
    const res = await V2CDevice.requestReplacement(oldDeviceId, reason, customName);
    if (res.success) {
      showToast(res.message, 'success');
      setTimeout(() => location.reload(), 1400);
    } else {
      showToast(res.message || 'Request failed', 'danger');
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="send" style="width: 16px; height: 16px;"></i> Submit Replacement Request';
      if (window.lucide) lucide.createIcons();
    }
  } catch (err) {
    showToast('Failed to connect to device server.', 'danger');
    btn.disabled = false;
    btn.innerHTML = '<i data-lucide="send" style="width: 16px; height: 16px;"></i> Submit Replacement Request';
  }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
