<?php
/**
 * VibeTrack – Admin Correction, Early Check-In & Location Exception Requests Management
 * file: admin/corrections.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Attendance Requests & Approvals';
$activeNav = 'corrections.php';

$db = getDB();
$stmt = $db->query(
    "SELECT c.*, m.member_id AS m_code, m.full_name, a.check_in_at AS orig_in, a.check_out_at AS orig_out
     FROM correction_requests c
     JOIN members m ON m.id = c.member_id
     LEFT JOIN attendance a ON a.id = c.attendance_id
     ORDER BY c.status = 'pending' DESC, c.id DESC"
);
$allRequests = $stmt->fetchAll();

// Calculate counts
$totalCount = count($allRequests);
$pendingCount = 0;
$earlyCount = 0;
$locationCount = 0;
$standardCount = 0;

foreach ($allRequests as $r) {
    if ($r['status'] === 'pending') $pendingCount++;
    $type = $r['request_type'] ?? '';
    if ($type === 'early_check_in') {
        $earlyCount++;
    } elseif ($type === 'location_exception') {
        $locationCount++;
    } else {
        $standardCount++;
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Attendance Requests & Approvals</h2>
    <p class="text-muted m-0">Review early check-in scans, GPS geofencing exceptions, and manual attendance correction requests.</p>
  </div>
  <?php if ($pendingCount > 0): ?>
    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-2 fs-6">
      <i data-lucide="bell" style="width: 16px; height: 16px;"></i> <?= $pendingCount ?> Pending Review
    </span>
  <?php endif; ?>
</div>

<!-- Summary Metric Cards (Unified KPI Theme) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="inbox" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Requests</div>
        <div class="kpi-card-value"><?= $totalCount ?></div>
        <div class="kpi-card-sub">All submissions</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="map-pin-off" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Location Exceptions</div>
        <div class="kpi-card-value text-success"><?= $locationCount ?></div>
        <div class="kpi-card-sub">Outside geofence</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-purple">
      <div class="kpi-icon-circle">
        <i data-lucide="clock" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Early Check-Ins</div>
        <div class="kpi-card-value"><?= $earlyCount ?></div>
        <div class="kpi-card-sub">Pre-window scans</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="alert-circle" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Pending Review</div>
        <div class="kpi-card-value <?= $pendingCount > 0 ? 'text-warning' : '' ?>"><?= $pendingCount ?></div>
        <div class="kpi-card-sub">Awaiting decision</div>
      </div>
    </div>
  </div>
</div>

<div class="card-vt">
  <!-- Toolbar: Filter Pills + Search + Sort -->
  <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-3">
    <!-- Filter Pills -->
    <div class="d-flex flex-wrap gap-2" id="requestFilterPills">
      <button class="btn btn-sm btn-primary filter-pill active" data-filter="all">
        All Requests <span class="badge bg-white text-primary ms-1"><?= $totalCount ?></span>
      </button>
      <button class="btn btn-sm btn-outline-danger filter-pill" data-filter="location">
        <i data-lucide="map-pin-off" style="width: 13px; height: 13px;"></i> Location Exceptions
        <span class="badge bg-danger text-white ms-1"><?= $locationCount ?></span>
      </button>
      <button class="btn btn-sm btn-outline-warning filter-pill" data-filter="early">
        <i data-lucide="clock" style="width: 13px; height: 13px;"></i> Early Check-Ins
        <span class="badge bg-warning text-dark ms-1"><?= $earlyCount ?></span>
      </button>
      <button class="btn btn-sm btn-outline-secondary filter-pill" data-filter="standard">
        <i data-lucide="edit-3" style="width: 13px; height: 13px;"></i> Manual Corrections
        <span class="badge bg-secondary text-white ms-1"><?= $standardCount ?></span>
      </button>
      <button class="btn btn-sm btn-outline-dark filter-pill" data-filter="pending">
        <i data-lucide="alert-circle" style="width: 13px; height: 13px;"></i> Pending Only
        <span class="badge bg-dark text-white ms-1"><?= $pendingCount ?></span>
      </button>
    </div>

    <!-- Search and Sort By -->
    <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-2">
      <div class="input-group input-group-sm" style="min-width: 200px;">
        <span class="input-group-text bg-light border-end-0 text-muted"><i data-lucide="search" style="width: 14px; height: 14px;"></i></span>
        <input type="text" class="form-control border-start-0 ps-0 table-search-input" data-table="#requestsTable" placeholder="Search member, ID, notes...">
      </div>
      <div class="d-flex align-items-center gap-1">
        <label class="text-muted text-nowrap mb-0" style="font-size: 0.8rem;"><i data-lucide="arrow-up-down" style="width: 12px; height: 12px;"></i> Sort:</label>
        <select class="form-select form-select-sm table-sort-select" data-table="#requestsTable" style="min-width: 175px;">
          <option value="0:asc:str">Member Name (A to Z)</option>
          <option value="0:desc:str">Member Name (Z to A)</option>
          <option value="2:desc:num">Date (Newest First)</option>
          <option value="2:asc:num">Date (Oldest First)</option>
          <option value="5:asc:str">Status (Pending First)</option>
        </select>
      </div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-sortable" id="requestsTable">
      <thead>
        <tr>
          <th class="sortable" data-sort-type="str">Member</th>
          <th class="sortable" data-sort-type="str">Type</th>
          <th class="sortable" data-sort-type="num">Date</th>
          <th>Timestamps & Details</th>
          <th style="width: 25%;">Reason / Notes</th>
          <th class="sortable" data-sort-type="str">Status</th>
          <th class="text-end">Review Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($allRequests)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No requests found.</td></tr>
        <?php else: ?>
          <?php foreach ($allRequests as $r): ?>
            <?php
              $type = $r['request_type'] ?? '';
              if ($type === 'early_check_in') $reqCategory = 'early';
              elseif ($type === 'location_exception') $reqCategory = 'location';
              else $reqCategory = 'standard';

              $reqStatus = $r['status'];
            ?>
            <tr data-type="<?= $reqCategory ?>" data-status="<?= $reqStatus ?>">
              <td>
                <div class="fw-semibold text-dark"><?= htmlspecialchars($r['full_name']) ?></div>
                <small class="text-muted"><?= htmlspecialchars($r['m_code']) ?></small>
              </td>
              <td>
                <?php if ($type === 'location_exception'): ?>
                  <span class="badge bg-danger-subtle text-danger border border-danger-subtle text-nowrap">
                    <i data-lucide="map-pin-off" style="width: 12px; height: 12px;"></i> Location Exception
                  </span>
                <?php elseif ($type === 'early_check_in'): ?>
                  <span class="badge bg-warning-subtle text-warning border border-warning-subtle text-nowrap">
                    <i data-lucide="clock" style="width: 12px; height: 12px;"></i> Early Check-In
                  </span>
                <?php else: ?>
                  <span class="badge bg-purple-subtle text-purple border border-purple-subtle text-nowrap">
                    <i data-lucide="edit-3" style="width: 12px; height: 12px;"></i> Correction
                  </span>
                <?php endif; ?>
              </td>
              <td><?= date('M d, Y', strtotime($r['request_date'])) ?></td>
              <td style="font-size: 0.8rem;">
                <?php if ($type === 'location_exception'): ?>
                  <div class="text-danger fw-semibold">
                    <i data-lucide="navigation" style="width: 11px; height: 11px;"></i> Distance: <?= (int)$r['distance_m'] ?>m away
                  </div>
                  <?php if (!empty($r['accuracy_m'])): ?>
                    <small class="text-muted">Signal: ±<?= (int)$r['accuracy_m'] ?>m</small><br>
                  <?php endif; ?>
                  <?php if (!empty($r['latitude']) && !empty($r['longitude'])): ?>
                    <a href="https://www.google.com/maps?q=<?= $r['latitude'] ?>,<?= $r['longitude'] ?>" target="_blank" class="text-primary text-decoration-none">
                      <i data-lucide="external-link" style="width: 11px; height: 11px;"></i> View on Map
                    </a>
                  <?php endif; ?>
                <?php elseif ($type === 'early_check_in'): ?>
                  <span class="text-warning fw-semibold">Early Scan:</span> <?= toIST($r['requested_check_in'], 'h:i:s A') ?>
                <?php else: ?>
                  <div class="text-muted">Orig: <?= toIST($r['orig_in'], 'h:i A') ?> – <?= toIST($r['orig_out'], 'h:i A') ?></div>
                  <div class="text-primary fw-medium">Req: <?= toIST($r['requested_check_in'], 'h:i A') ?> – <?= toIST($r['requested_check_out'], 'h:i A') ?></div>
                <?php endif; ?>
              </td>
              <td style="font-size: 0.825rem;">
                <span class="text-dark">"<?= htmlspecialchars($r['reason']) ?>"</span>
                <?php if (!empty($r['review_notes'])): ?>
                  <div class="text-muted mt-1" style="font-size: 0.75rem;">Admin Note: <?= htmlspecialchars($r['review_notes']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php
                  $badges = [
                    'pending'  => 'badge-pending',
                    'approved' => 'badge-checked-in',
                    'rejected' => 'badge-no-attendance'
                  ];
                  $badgeCls = $badges[$r['status']] ?? 'badge-checked-out';
                ?>
                <span class="badge <?= $badgeCls ?>"><?= strtoupper($r['status']) ?></span>
              </td>
              <td class="text-end text-nowrap">
                <?php if ($r['status'] === 'pending'): ?>
                  <button class="btn btn-sm btn-success btn-action" data-id="<?= $r['id'] ?>" data-action="approved" title="Approve Request">
                    <i data-lucide="check" style="width: 14px; height: 14px;"></i> Approve
                  </button>
                  <button class="btn btn-sm btn-outline-danger btn-action ms-1" data-id="<?= $r['id'] ?>" data-action="rejected" title="Reject Request">
                    <i data-lucide="x" style="width: 14px; height: 14px;"></i> Reject
                  </button>
                <?php else: ?>
                  <small class="text-muted"><?= ucfirst($r['status']) ?> on <?= toIST($r['reviewed_at'], 'M d, h:i A') ?></small>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
// Filter Pills interaction
document.querySelectorAll('#requestFilterPills .filter-pill').forEach(pill => {
  pill.addEventListener('click', () => {
    document.querySelectorAll('#requestFilterPills .filter-pill').forEach(p => p.classList.remove('active', 'btn-primary'));
    pill.classList.add('active', 'btn-primary');

    const filter = pill.dataset.filter;
    const rows = document.querySelectorAll('#requestsTable tbody tr');

    rows.forEach(row => {
      if (row.querySelector('td[colspan]')) return;
      const type = row.dataset.type;
      const status = row.dataset.status;

      let show = false;
      if (filter === 'all') show = true;
      else if (filter === 'location') show = (type === 'location');
      else if (filter === 'early') show = (type === 'early');
      else if (filter === 'standard') show = (type === 'standard');
      else if (filter === 'pending') show = (status === 'pending');

      row.style.display = show ? '' : 'none';
    });
  });
});

// Action buttons (Approve / Reject)
document.querySelectorAll('.btn-action').forEach(btn => {
  btn.addEventListener('click', async () => {
    const id = btn.dataset.id;
    const action = btn.dataset.action;
    const notes = prompt(`Please enter any notes for this ${action} decision (optional):`, '');
    if (notes === null) return;

    btn.disabled = true;
    try {
      const res = await fetch('<?= BASE_URL ?>/api/corrections.php', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?= csrfToken() ?>'
        },
        body: JSON.stringify({ id, status: action, review_notes: notes })
      });
      const result = await res.json();
      if (result.success) {
        showToast(result.message, 'success');
        setTimeout(() => location.reload(), 700);
      } else {
        showToast(result.message, 'danger');
        btn.disabled = false;
      }
    } catch (err) {
      showToast('Failed to submit decision.', 'danger');
      btn.disabled = false;
    }
  });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
