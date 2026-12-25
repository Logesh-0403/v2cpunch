<?php
/**
 * VibeTrack – Admin Device Management & Approvals
 * file: admin/devices.php
 * Enforces V2C LogIn Device Registration Policy:
 * 1. One mandatory primary device + one optional secondary device (Max 2 approved devices).
 * 2. Scanning is only permitted from admin-approved devices.
 * 3. Direct registration of a 3rd device is blocked.
 * 4. Replacements require admin approval; old device is revoked only AFTER approval.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Device Approvals & Management';
$activeNav = 'devices.php';

$db = getDB();
require_once dirname(__DIR__) . '/includes/DeviceManager.php';
DeviceManager::ensureTables($db);

// Fetch All Devices with Member Details
$stmt = $db->query(
    "SELECT d.*, m.member_id AS m_code, m.full_name, m.email, m.phone, m.role, m.avatar
     FROM member_devices d
     JOIN members m ON m.id = d.member_id
     ORDER BY (d.status = 'pending') DESC, d.created_at DESC"
);
$allDevices = $stmt->fetchAll();

// Fetch All Replacement Requests
$stmtRepl = $db->query(
    "SELECT r.*, m.member_id AS m_code, m.full_name, m.email, m.phone, m.role, m.avatar,
            old_d.device_name AS old_device_name, old_d.device_type AS old_device_type, old_d.platform AS old_platform, old_d.browser AS old_browser, old_d.status AS old_status
     FROM device_replacement_requests r
     JOIN members m ON m.id = r.member_id
     JOIN member_devices old_d ON old_d.id = r.old_device_id
     ORDER BY (r.status = 'pending') DESC, r.created_at DESC"
);
$allReplacements = $stmtRepl->fetchAll();

// Calculate Key Metrics
$totalApproved = 0;
$pendingRegistrations = 0;
$revokedCount = 0;
$pendingReplacements = 0;

foreach ($allDevices as $d) {
    if ($d['status'] === 'approved') $totalApproved++;
    elseif ($d['status'] === 'pending') $pendingRegistrations++;
    elseif ($d['status'] === 'revoked') $revokedCount++;
}

foreach ($allReplacements as $r) {
    if ($r['status'] === 'pending') $pendingReplacements++;
}

// Calculate Device Count Breakdown by Member (1 vs 2 approved devices)
$stmtCounts = $db->query(
    "SELECT member_id, COUNT(*) AS approved_count 
     FROM member_devices 
     WHERE status = 'approved' 
     GROUP BY member_id"
);
$memberDevCounts = $stmtCounts->fetchAll();
$singleDeviceMembers = 0;
$dualDeviceMembers = 0;
foreach ($memberDevCounts as $mc) {
    if ((int)$mc['approved_count'] === 1) $singleDeviceMembers++;
    elseif ((int)$mc['approved_count'] >= 2) $dualDeviceMembers++;
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<style>
  .dev-table {
    width: 100%;
    table-layout: fixed;
  }
  .dev-table th,
  .dev-table td {
    padding: 0.68rem 0.6rem !important;
    vertical-align: middle;
  }
  .dev-table th {
    white-space: normal !important;
    line-height: 1.25;
  }
  .dev-table td {
    overflow-wrap: anywhere;
    word-break: break-word;
  }
  .dev-actions-stack {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    align-items: stretch;
  }
  .dev-actions-stack .btn {
    font-size: 0.75rem;
    padding: 0.28rem 0.5rem;
    justify-content: center;
  }
  @media (max-width: 991.98px) {
    .dev-table {
      table-layout: auto;
      min-width: 760px;
    }
  }
</style>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Device Approvals & Policy Management</h2>
    <p class="text-muted m-0">Enforce V2C LogIn Device Security Policy: 1 mandatory primary + 1 optional secondary device per member.</p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php if ($pendingRegistrations > 0 || $pendingReplacements > 0): ?>
      <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-2 fs-6">
        <i data-lucide="bell" style="width: 16px; height: 16px;"></i> <?= ($pendingRegistrations + $pendingReplacements) ?> Action Required
      </span>
    <?php else: ?>
      <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 fs-6">
        <i data-lucide="shield-check" style="width: 16px; height: 16px;"></i> All Devices Synced
      </span>
    <?php endif; ?>
  </div>
</div>

<!-- Real-Time KPI Stat Cards (Matching Platform Unified Theme) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="smartphone" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Approved Devices</div>
        <div class="kpi-card-value" id="kpiApprovedCount"><?= $totalApproved ?></div>
        <div class="kpi-card-sub">Active for scanning</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Pending Approval</div>
        <div class="kpi-card-value text-success" id="kpiPendingRegCount"><?= $pendingRegistrations ?></div>
        <div class="kpi-card-sub">New devices</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="repeat" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Replacement Reqs</div>
        <div class="kpi-card-value" id="kpiPendingReplCount"><?= $pendingReplacements ?></div>
        <div class="kpi-card-sub">Swaps requested</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-orange">
      <div class="kpi-icon-circle">
        <i data-lucide="shield-off" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Revoked Devices</div>
        <div class="kpi-card-value" id="kpiRevokedCount"><?= $revokedCount ?></div>
        <div class="kpi-card-sub">Decommissioned</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="layers" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Dual Devices</div>
        <div class="kpi-card-value"><?= $dualDeviceMembers ?></div>
        <div class="kpi-card-sub">Primary + Secondary</div>
      </div>
    </div>
  </div>

  <div class="col-6 col-md-4 col-xl-2">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="user-check" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Single Device</div>
        <div class="kpi-card-value"><?= $singleDeviceMembers ?></div>
        <div class="kpi-card-sub">Primary only</div>
      </div>
    </div>
  </div>
</div>

<!-- Policy Notice Card -->
<div class="alert alert-light border rounded-3 py-2 px-3 mb-3 shadow-sm">
  <div class="d-flex align-items-center gap-2">
    <div class="rounded-circle bg-primary bg-opacity-10 p-2 text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 34px; height: 34px;">
      <i data-lucide="info" style="width: 17px; height: 17px;"></i>
    </div>
    <div class="small" style="font-size: 0.8rem;">
      <strong>Device Security Policy:</strong> Max 2 approved devices per member (1 Primary + 1 Secondary). Replacement swaps revoke the old device automatically upon approval.
    </div>
  </div>
</div>

<!-- Main Tabs -->
<div class="card-vt">
  <ul class="nav nav-tabs nav-tabs-bordered flex-wrap mb-3" id="deviceTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active fw-bold position-relative px-3 py-2" id="pending-reg-tab" data-bs-toggle="tab" data-bs-target="#tabPendingReg" type="button" role="tab">
        <i data-lucide="clock" style="width: 16px; height: 16px;" class="me-1"></i> Pending Registrations
        <?php if ($pendingRegistrations > 0): ?>
          <span class="badge bg-warning text-dark rounded-pill ms-1"><?= $pendingRegistrations ?></span>
        <?php endif; ?>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link fw-bold position-relative px-3 py-2" id="pending-repl-tab" data-bs-toggle="tab" data-bs-target="#tabPendingRepl" type="button" role="tab">
        <i data-lucide="repeat" style="width: 16px; height: 16px;" class="me-1"></i> Replacement Requests
        <?php if ($pendingReplacements > 0): ?>
          <span class="badge bg-primary text-white rounded-pill ms-1"><?= $pendingReplacements ?></span>
        <?php endif; ?>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link fw-bold px-3 py-2" id="approved-tab" data-bs-toggle="tab" data-bs-target="#tabApproved" type="button" role="tab">
        <i data-lucide="smartphone" style="width: 16px; height: 16px;" class="me-1"></i> All Approved Devices
        <span class="badge bg-secondary-subtle text-secondary rounded-pill ms-1"><?= $totalApproved ?></span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button class="nav-link fw-bold px-3 py-2" id="history-tab" data-bs-toggle="tab" data-bs-target="#tabHistory" type="button" role="tab">
        <i data-lucide="history" style="width: 16px; height: 16px;" class="me-1"></i> Replacement History
      </button>
    </li>
  </ul>

  <div class="tab-content" id="deviceTabContent">
    <!-- TAB 1: PENDING REGISTRATIONS -->
    <div class="tab-pane fade show active" id="tabPendingReg" role="tabpanel">
      <?php
      $pendingRegList = array_filter($allDevices, fn($d) => $d['status'] === 'pending');
      ?>
      <?php if (empty($pendingRegList)): ?>
        <div class="text-center py-5">
          <div class="rounded-circle bg-light d-inline-flex p-3 mb-2 text-muted">
            <i data-lucide="check-circle" style="width: 32px; height: 32px;"></i>
          </div>
          <h6 class="fw-bold mb-1">No Pending Device Registrations</h6>
          <p class="text-muted small">All member devices have been reviewed and approved.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover table-vt-dark-head align-middle mb-0 dev-table">
            <thead>
              <tr>
                <th style="width: 28%;">Person &amp; Details</th>
                <th style="width: 25%;">Device &amp; Type</th>
                <th style="width: 18%;">Network &amp; ID</th>
                <th style="width: 15%;">Requested</th>
                <th class="text-end" style="width: 14%;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pendingRegList as $d): ?>
                <tr id="device-row-<?= $d['id'] ?>">
                  <td>
                    <div class="d-flex align-items-start gap-2">
                      <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 34px; height: 34px; font-size: 0.8rem;">
                        <?= strtoupper(substr($d['full_name'], 0, 1)) ?>
                      </div>
                      <div class="min-w-0">
                        <div class="fw-bold text-dark lh-sm"><?= htmlspecialchars($d['full_name']) ?></div>
                        <div class="small text-primary fw-semibold" style="font-size: 0.74rem;">
                          <?= htmlspecialchars($d['m_code']) ?><?= !empty($d['role']) ? ' &middot; ' . htmlspecialchars($d['role']) : '' ?>
                        </div>
                        <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($d['email']) ?></div>
                        <?php if (!empty($d['phone'])): ?>
                          <div class="text-muted" style="font-size: 0.74rem;">Tel: <?= htmlspecialchars($d['phone']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td>
                    <div class="fw-bold text-dark small mb-1"><?= htmlspecialchars($d['device_name'] ?: 'Unnamed Device') ?></div>
                    <div class="mb-1">
                      <?php if ($d['device_type'] === 'primary'): ?>
                        <span class="badge bg-primary text-white"><i data-lucide="shield" style="width: 11px; height: 11px;"></i> Primary</span>
                      <?php else: ?>
                        <span class="badge bg-info-subtle text-info border border-info-subtle"><i data-lucide="smartphone" style="width: 11px; height: 11px;"></i> Secondary</span>
                      <?php endif; ?>
                    </div>
                    <div class="text-muted" style="font-size: 0.74rem;">
                      <?= htmlspecialchars($d['platform'] ?: 'Unknown') ?> &bull; <?= htmlspecialchars($d['browser'] ?: 'Browser') ?>
                    </div>
                  </td>
                  <td>
                    <div class="small text-dark mb-1" style="font-size: 0.76rem;">IP: <?= htmlspecialchars($d['ip_address'] ?: 'N/A') ?></div>
                    <code class="text-muted d-block" style="font-size: 0.72rem;" title="<?= htmlspecialchars($d['device_uuid']) ?>">
                      <?= substr($d['device_uuid'], 0, 8) ?>...<?= substr($d['device_uuid'], -6) ?>
                    </code>
                  </td>
                  <td class="small text-muted" style="font-size: 0.78rem;">
                    <?= date('d M Y', strtotime($d['created_at'])) ?><br>
                    <?= date('h:i A', strtotime($d['created_at'])) ?>
                  </td>
                  <td class="text-end">
                    <div class="dev-actions-stack">
                      <button type="button" class="btn btn-sm btn-lime-vt fw-bold btn-approve-dev" data-id="<?= $d['id'] ?>" data-name="<?= htmlspecialchars($d['device_name']) ?>" data-member="<?= htmlspecialchars($d['full_name']) ?>">
                        <i data-lucide="check" style="width: 13px; height: 13px;"></i> Approve
                      </button>
                      <button type="button" class="btn btn-sm btn-outline-danger btn-reject-dev" data-id="<?= $d['id'] ?>" data-name="<?= htmlspecialchars($d['device_name']) ?>" data-member="<?= htmlspecialchars($d['full_name']) ?>">
                        <i data-lucide="x" style="width: 13px; height: 13px;"></i> Reject
                      </button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- TAB 2: PENDING REPLACEMENT REQUESTS -->
    <div class="tab-pane fade" id="tabPendingRepl" role="tabpanel">
      <?php
      $pendingReplList = array_filter($allReplacements, fn($r) => $r['status'] === 'pending');
      ?>
      <?php if (empty($pendingReplList)): ?>
        <div class="text-center py-5">
          <div class="rounded-circle bg-light d-inline-flex p-3 mb-2 text-muted">
            <i data-lucide="repeat" style="width: 32px; height: 32px;"></i>
          </div>
          <h6 class="fw-bold mb-1">No Pending Device Replacement Requests</h6>
          <p class="text-muted small">No member is currently requesting to swap an existing registered device.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover table-vt-dark-head align-middle mb-0 dev-table">
            <thead>
              <tr>
                <th style="width: 24%;">Person &amp; Details</th>
                <th style="width: 21%;">Old Device (Revoke)</th>
                <th style="width: 21%;">New Device (Activate)</th>
                <th style="width: 19%;">Reason &amp; Date</th>
                <th class="text-end" style="width: 15%;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pendingReplList as $r): ?>
                <tr id="repl-row-<?= $r['id'] ?>">
                  <td>
                    <div class="d-flex align-items-start gap-2">
                      <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 34px; height: 34px; font-size: 0.8rem;">
                        <?= strtoupper(substr($r['full_name'], 0, 1)) ?>
                      </div>
                      <div class="min-w-0">
                        <div class="fw-bold text-dark lh-sm"><?= htmlspecialchars($r['full_name']) ?></div>
                        <div class="small text-primary fw-semibold" style="font-size: 0.74rem;">
                          <?= htmlspecialchars($r['m_code']) ?><?= !empty($r['role']) ? ' &middot; ' . htmlspecialchars($r['role']) : '' ?>
                        </div>
                        <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($r['email']) ?></div>
                        <?php if (!empty($r['phone'])): ?>
                          <div class="text-muted" style="font-size: 0.74rem;">Tel: <?= htmlspecialchars($r['phone']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td>
                    <div class="p-2 rounded bg-danger-subtle border border-danger-subtle small">
                      <div class="fw-bold text-danger"><i data-lucide="smartphone" style="width: 12px; height: 12px;"></i> <?= htmlspecialchars($r['old_device_name']) ?></div>
                      <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($r['old_platform']) ?> &bull; <?= ucfirst($r['old_device_type']) ?></div>
                    </div>
                  </td>
                  <td>
                    <div class="p-2 rounded bg-success-subtle border border-success-subtle small">
                      <div class="fw-bold text-success"><i data-lucide="smartphone" style="width: 12px; height: 12px;"></i> <?= htmlspecialchars($r['new_device_name']) ?></div>
                      <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($r['new_platform']) ?> &bull; <?= htmlspecialchars($r['new_browser']) ?></div>
                    </div>
                  </td>
                  <td>
                    <div class="small text-dark fw-medium mb-1"><?= nl2br(htmlspecialchars($r['reason'] ?: 'No reason specified')) ?></div>
                    <div class="text-muted" style="font-size: 0.72rem;"><?= date('d M Y, h:i A', strtotime($r['created_at'])) ?></div>
                  </td>
                  <td class="text-end">
                    <div class="dev-actions-stack">
                      <button type="button" class="btn btn-sm btn-lime-vt fw-bold btn-approve-repl" data-id="<?= $r['id'] ?>" data-member="<?= htmlspecialchars($r['full_name']) ?>" data-old="<?= htmlspecialchars($r['old_device_name']) ?>" data-new="<?= htmlspecialchars($r['new_device_name']) ?>">
                        <i data-lucide="check" style="width: 13px; height: 13px;"></i> Approve Swap
                      </button>
                      <button type="button" class="btn btn-sm btn-outline-danger btn-reject-repl" data-id="<?= $r['id'] ?>" data-member="<?= htmlspecialchars($r['full_name']) ?>">
                        <i data-lucide="x" style="width: 13px; height: 13px;"></i> Reject
                      </button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- TAB 3: ALL APPROVED DEVICES -->
    <div class="tab-pane fade" id="tabApproved" role="tabpanel">
      <!-- Search & Filters -->
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
        <div class="input-group" style="max-width: 320px;">
          <span class="input-group-text bg-light border-end-0"><i data-lucide="search" style="width: 15px; height: 15px;"></i></span>
          <input type="text" class="form-control form-control-sm border-start-0" id="searchApprovedDevices" placeholder="Filter by member, device name, platform...">
        </div>
        <div class="d-flex align-items-center gap-2">
          <select class="form-select form-select-sm" id="filterDeviceType" style="width: 170px;">
            <option value="all">All Device Types</option>
            <option value="primary">Primary Devices Only</option>
            <option value="secondary">Secondary Devices Only</option>
          </select>
        </div>
      </div>

      <?php
      $approvedList = array_filter($allDevices, fn($d) => $d['status'] === 'approved');
      ?>
      <?php if (empty($approvedList)): ?>
        <div class="text-center py-5">
          <div class="rounded-circle bg-light d-inline-flex p-3 mb-2 text-muted">
            <i data-lucide="smartphone" style="width: 32px; height: 32px;"></i>
          </div>
          <h6 class="fw-bold mb-1">No Approved Devices Registered</h6>
          <p class="text-muted small">Members will appear here once their primary or secondary devices are approved.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover table-vt-dark-head align-middle mb-0 dev-table" id="tableApprovedDevices">
            <thead>
              <tr>
                <th style="width: 28%;">Person &amp; Details</th>
                <th style="width: 24%;">Device &amp; Slot</th>
                <th style="width: 18%;">Fingerprint &amp; IP</th>
                <th style="width: 18%;">Activity</th>
                <th class="text-end" style="width: 12%;">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($approvedList as $d): ?>
                <tr class="approved-device-row" data-type="<?= $d['device_type'] ?>" data-search="<?= strtolower(htmlspecialchars($d['full_name'] . ' ' . $d['m_code'] . ' ' . $d['email'] . ' ' . ($d['phone'] ?? '') . ' ' . ($d['role'] ?? '') . ' ' . $d['device_name'] . ' ' . $d['platform'])) ?>">
                  <td>
                    <div class="d-flex align-items-start gap-2">
                      <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 34px; height: 34px; font-size: 0.8rem;">
                        <?= strtoupper(substr($d['full_name'], 0, 1)) ?>
                      </div>
                      <div class="min-w-0">
                        <div class="fw-bold text-dark lh-sm"><?= htmlspecialchars($d['full_name']) ?></div>
                        <div class="small text-primary fw-semibold" style="font-size: 0.74rem;">
                          <?= htmlspecialchars($d['m_code']) ?><?= !empty($d['role']) ? ' &middot; ' . htmlspecialchars($d['role']) : '' ?>
                        </div>
                        <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($d['email']) ?></div>
                        <?php if (!empty($d['phone'])): ?>
                          <div class="text-muted" style="font-size: 0.74rem;">Tel: <?= htmlspecialchars($d['phone']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td>
                    <div class="fw-bold text-dark small mb-1"><?= htmlspecialchars($d['device_name'] ?: 'Unnamed Device') ?></div>
                    <div class="mb-1">
                      <?php if ($d['device_type'] === 'primary'): ?>
                        <span class="badge bg-primary text-white"><i data-lucide="shield" style="width: 11px; height: 11px;"></i> Primary</span>
                      <?php else: ?>
                        <span class="badge bg-info-subtle text-info border border-info-subtle"><i data-lucide="smartphone" style="width: 11px; height: 11px;"></i> Secondary</span>
                      <?php endif; ?>
                    </div>
                    <div class="text-muted" style="font-size: 0.74rem;">
                      <?= htmlspecialchars($d['platform'] ?: 'Unknown') ?> &bull; <?= htmlspecialchars($d['browser'] ?: 'Browser') ?>
                    </div>
                  </td>
                  <td>
                    <code class="text-muted d-block mb-1" style="font-size: 0.72rem;" title="<?= htmlspecialchars($d['device_uuid']) ?>">
                      <?= substr($d['device_uuid'], 0, 8) ?>...<?= substr($d['device_uuid'], -6) ?>
                    </code>
                    <div class="text-muted" style="font-size: 0.74rem;">IP: <?= htmlspecialchars($d['ip_address'] ?: 'N/A') ?></div>
                  </td>
                  <td style="font-size: 0.76rem;">
                    <div>
                      <span class="text-muted">Last scan:</span><br>
                      <?php if ($d['last_scanned_at']): ?>
                        <span class="text-success fw-semibold"><?= date('d M Y, h:i A', strtotime($d['last_scanned_at'])) ?></span>
                      <?php else: ?>
                        <span class="text-muted">Never scanned</span>
                      <?php endif; ?>
                    </div>
                    <div class="text-muted mt-1">Added: <?= date('d M Y', strtotime($d['created_at'])) ?></div>
                  </td>
                  <td class="text-end">
                    <button type="button" class="btn btn-sm btn-outline-danger btn-revoke-dev" data-id="<?= $d['id'] ?>" data-name="<?= htmlspecialchars($d['device_name']) ?>" data-member="<?= htmlspecialchars($d['full_name']) ?>">
                      <i data-lucide="slash" style="width: 13px; height: 13px;"></i> Revoke
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- TAB 4: REPLACEMENT & REVOCATION HISTORY -->
    <div class="tab-pane fade" id="tabHistory" role="tabpanel">
      <?php
      $historyList = array_filter($allReplacements, fn($r) => $r['status'] !== 'pending');
      $revokedDevices = array_filter($allDevices, fn($d) => $d['status'] === 'revoked');
      ?>
      <h6 class="fw-bold mb-3"><i data-lucide="repeat" style="width: 16px; height: 16px;"></i> Completed Replacement Requests</h6>
      <?php if (empty($historyList)): ?>
        <p class="text-muted small mb-4">No completed replacement history yet.</p>
      <?php else: ?>
        <div class="table-responsive mb-4">
          <table class="table table-hover table-vt-dark-head align-middle mb-0 dev-table">
            <thead>
              <tr>
                <th style="width: 24%;">Person &amp; Details</th>
                <th style="width: 19%;">Old Device</th>
                <th style="width: 19%;">Replacement Device</th>
                <th style="width: 16%;">Reason</th>
                <th style="width: 10%;">Status</th>
                <th style="width: 12%;">Reviewed At</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($historyList as $r): ?>
                <tr>
                  <td>
                    <div class="fw-bold text-dark lh-sm"><?= htmlspecialchars($r['full_name']) ?></div>
                    <div class="small text-primary fw-semibold" style="font-size: 0.74rem;">
                      <?= htmlspecialchars($r['m_code']) ?><?= !empty($r['role']) ? ' &middot; ' . htmlspecialchars($r['role']) : '' ?>
                    </div>
                    <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($r['email']) ?></div>
                    <?php if (!empty($r['phone'])): ?>
                      <div class="text-muted" style="font-size: 0.74rem;">Tel: <?= htmlspecialchars($r['phone']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="small fw-semibold text-danger"><?= htmlspecialchars($r['old_device_name']) ?></div>
                    <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($r['old_platform']) ?></div>
                  </td>
                  <td>
                    <div class="small fw-semibold text-success"><?= htmlspecialchars($r['new_device_name']) ?></div>
                    <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($r['new_platform']) ?></div>
                  </td>
                  <td class="small">
                    <div><?= htmlspecialchars($r['reason']) ?></div>
                    <?php $revNote = $r['review_notes'] ?? ($r['review_note'] ?? ''); if (!empty($revNote)): ?>
                      <div class="text-muted" style="font-size: 0.73rem;">Admin note: <?= htmlspecialchars($revNote) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($r['status'] === 'approved'): ?>
                      <span class="badge bg-success-subtle text-success border border-success-subtle"><i data-lucide="check" style="width: 11px; height: 11px;"></i> Approved</span>
                    <?php else: ?>
                      <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i data-lucide="x" style="width: 11px; height: 11px;"></i> Rejected</span>
                    <?php endif; ?>
                  </td>
                  <td class="small text-muted" style="font-size: 0.76rem;">
                    <?= $r['reviewed_at'] ? date('d M Y, h:i A', strtotime($r['reviewed_at'])) : '--' ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <h6 class="fw-bold mb-3"><i data-lucide="shield-off" style="width: 16px; height: 16px;"></i> All Revoked Devices</h6>
      <?php if (empty($revokedDevices)): ?>
        <p class="text-muted small">No revoked devices recorded.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover table-vt-dark-head align-middle mb-0 dev-table">
            <thead>
              <tr>
                <th style="width: 26%;">Person &amp; Details</th>
                <th style="width: 20%;">Device Name</th>
                <th style="width: 18%;">Platform</th>
                <th style="width: 14%;">UUID</th>
                <th style="width: 10%;">Status</th>
                <th style="width: 12%;">Revoked At</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($revokedDevices as $d): ?>
                <tr>
                  <td>
                    <div class="fw-bold text-dark lh-sm"><?= htmlspecialchars($d['full_name']) ?></div>
                    <div class="small text-primary fw-semibold" style="font-size: 0.74rem;">
                      <?= htmlspecialchars($d['m_code']) ?><?= !empty($d['role']) ? ' &middot; ' . htmlspecialchars($d['role']) : '' ?>
                    </div>
                    <div class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($d['email']) ?></div>
                    <?php if (!empty($d['phone'])): ?>
                      <div class="text-muted" style="font-size: 0.74rem;">Tel: <?= htmlspecialchars($d['phone']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="small fw-semibold"><?= htmlspecialchars($d['device_name']) ?></td>
                  <td class="small"><?= htmlspecialchars($d['platform']) ?> &bull; <?= htmlspecialchars($d['browser']) ?></td>
                  <td><code class="text-muted small" style="font-size: 0.72rem;"><?= substr($d['device_uuid'], 0, 8) ?>...<?= substr($d['device_uuid'], -6) ?></code></td>
                  <td><span class="badge bg-secondary">Revoked</span></td>
                  <td class="small text-muted" style="font-size: 0.76rem;"><?= date('d M Y, h:i A', strtotime($d['updated_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Modal: Reject Registration -->
<div class="modal fade" id="modalRejectDev" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold text-danger"><i data-lucide="x-circle" style="width: 20px; height: 20px;"></i> Reject Device Registration</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <p class="small text-muted mb-3" id="rejectDevPrompt">Are you sure you want to reject this device registration?</p>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Reason for Rejection (Optional)</label>
          <textarea class="form-control" id="rejectDevReason" rows="3" placeholder="Provide reason to notify the member..."></textarea>
        </div>
      </div>
      <div class="modal-footer border-top">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm fw-bold" id="btnConfirmRejectDev">Reject Device</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Reject Replacement -->
<div class="modal fade" id="modalRejectRepl" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 rounded-4 shadow">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold text-danger"><i data-lucide="x-circle" style="width: 20px; height: 20px;"></i> Reject Replacement Request</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <p class="small text-muted mb-3" id="rejectReplPrompt">Are you sure you want to reject this device replacement request?</p>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Review / Rejection Note</label>
          <textarea class="form-control" id="rejectReplNote" rows="3" placeholder="Explain why the replacement was denied..."></textarea>
        </div>
      </div>
      <div class="modal-footer border-top">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm fw-bold" id="btnConfirmRejectRepl">Reject Request</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  let activeRejectDevId = null;
  let activeRejectReplId = null;

  // Search in Approved Devices
  const searchInput = document.getElementById('searchApprovedDevices');
  const typeFilter = document.getElementById('filterDeviceType');

  function filterApprovedTable() {
    const term = (searchInput?.value || '').toLowerCase().trim();
    const type = typeFilter?.value || 'all';
    const rows = document.querySelectorAll('.approved-device-row');

    rows.forEach(row => {
      const rowSearch = row.getAttribute('data-search') || '';
      const rowType = row.getAttribute('data-type') || '';
      const matchSearch = !term || rowSearch.includes(term);
      const matchType = (type === 'all') || (rowType === type);

      if (matchSearch && matchType) {
        row.style.display = '';
      } else {
        row.style.display = 'none';
      }
    });
  }

  if (searchInput) searchInput.addEventListener('input', filterApprovedTable);
  if (typeFilter) typeFilter.addEventListener('change', filterApprovedTable);

  // Approve Device Registration
  document.querySelectorAll('.btn-approve-dev').forEach(btn => {
    btn.addEventListener('click', async function() {
      const id = this.getAttribute('data-id');
      const devName = this.getAttribute('data-name');
      const member = this.getAttribute('data-member');

      if (!confirm(`Approve device "${devName}" for ${member}? Attendance scanning will be enabled for this device.`)) {
        return;
      }

      this.disabled = true;
      try {
        const res = await fetch('<?= BASE_URL ?>/api/devices.php?action=approve_device', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({ device_id: id })
        });
        const result = await res.json();
        if (result.success) {
          showToast(result.message, 'success');
          setTimeout(() => location.reload(), 1000);
        } else {
          showToast(result.message || 'Approval failed.', 'danger');
          this.disabled = false;
        }
      } catch (err) {
        showToast('Network error processing approval.', 'danger');
        this.disabled = false;
      }
    });
  });

  // Reject Device Registration (Open Modal)
  document.querySelectorAll('.btn-reject-dev').forEach(btn => {
    btn.addEventListener('click', function() {
      activeRejectDevId = this.getAttribute('data-id');
      const devName = this.getAttribute('data-name');
      const member = this.getAttribute('data-member');
      document.getElementById('rejectDevPrompt').textContent = `Are you sure you want to reject registration of "${devName}" for ${member}?`;
      document.getElementById('rejectDevReason').value = '';
      const modal = new bootstrap.Modal(document.getElementById('modalRejectDev'));
      modal.show();
    });
  });

  // Confirm Reject Device Registration
  document.getElementById('btnConfirmRejectDev')?.addEventListener('click', async function() {
    if (!activeRejectDevId) return;
    this.disabled = true;
    const reason = document.getElementById('rejectDevReason').value.trim();

    try {
      const res = await fetch('<?= BASE_URL ?>/api/devices.php?action=reject_device', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ device_id: activeRejectDevId, reason: reason })
      });
      const result = await res.json();
      if (result.success) {
        showToast(result.message, 'success');
        setTimeout(() => location.reload(), 1000);
      } else {
        showToast(result.message || 'Rejection failed.', 'danger');
        this.disabled = false;
      }
    } catch (err) {
      showToast('Network error processing rejection.', 'danger');
      this.disabled = false;
    }
  });

  // Approve Replacement Request (Atomic Swap)
  document.querySelectorAll('.btn-approve-repl').forEach(btn => {
    btn.addEventListener('click', async function() {
      const id = this.getAttribute('data-id');
      const member = this.getAttribute('data-member');
      const oldDev = this.getAttribute('data-old');
      const newDev = this.getAttribute('data-new');

      if (!confirm(`POLICY WARNING: Approving replacement for ${member} will activate "${newDev}" and permanently revoke "${oldDev}". Proceed?`)) {
        return;
      }

      this.disabled = true;
      try {
        const res = await fetch('<?= BASE_URL ?>/api/devices.php?action=approve_replacement', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({ request_id: id })
        });
        const result = await res.json();
        if (result.success) {
          showToast(result.message, 'success');
          setTimeout(() => location.reload(), 1000);
        } else {
          showToast(result.message || 'Replacement approval failed.', 'danger');
          this.disabled = false;
        }
      } catch (err) {
        showToast('Network error processing replacement.', 'danger');
        this.disabled = false;
      }
    });
  });

  // Reject Replacement Request (Open Modal)
  document.querySelectorAll('.btn-reject-repl').forEach(btn => {
    btn.addEventListener('click', function() {
      activeRejectReplId = this.getAttribute('data-id');
      const member = this.getAttribute('data-member');
      document.getElementById('rejectReplPrompt').textContent = `Are you sure you want to reject the device replacement request for ${member}?`;
      document.getElementById('rejectReplNote').value = '';
      const modal = new bootstrap.Modal(document.getElementById('modalRejectRepl'));
      modal.show();
    });
  });

  // Confirm Reject Replacement
  document.getElementById('btnConfirmRejectRepl')?.addEventListener('click', async function() {
    if (!activeRejectReplId) return;
    this.disabled = true;
    const note = document.getElementById('rejectReplNote').value.trim();

    try {
      const res = await fetch('<?= BASE_URL ?>/api/devices.php?action=reject_replacement', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ request_id: activeRejectReplId, review_note: note })
      });
      const result = await res.json();
      if (result.success) {
        showToast(result.message, 'success');
        setTimeout(() => location.reload(), 1000);
      } else {
        showToast(result.message || 'Rejection failed.', 'danger');
        this.disabled = false;
      }
    } catch (err) {
      showToast('Network error processing rejection.', 'danger');
      this.disabled = false;
    }
  });

  // Revoke Approved Device
  document.querySelectorAll('.btn-revoke-dev').forEach(btn => {
    btn.addEventListener('click', async function() {
      const id = this.getAttribute('data-id');
      const devName = this.getAttribute('data-name');
      const member = this.getAttribute('data-member');

      if (!confirm(`Are you sure you want to revoke "${devName}" for ${member}? Attendance scanning from this device will be immediately blocked.`)) {
        return;
      }

      this.disabled = true;
      try {
        const res = await fetch('<?= BASE_URL ?>/api/devices.php?action=revoke_device', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({ device_id: id })
        });
        const result = await res.json();
        if (result.success) {
          showToast(result.message, 'success');
          setTimeout(() => location.reload(), 1000);
        } else {
          showToast(result.message || 'Revocation failed.', 'danger');
          this.disabled = false;
        }
      } catch (err) {
        showToast('Network error revoking device.', 'danger');
        this.disabled = false;
      }
    });
  });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
