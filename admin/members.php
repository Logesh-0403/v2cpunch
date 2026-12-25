<?php
/**
 * VibeTrack – Team Members Management
 * file: admin/members.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Team Members Management';
$activeNav = 'members.php';

$db = getDB();
$stmt = $db->query(
    "SELECT m.*, 
            (SELECT COUNT(*) FROM attendance a WHERE a.member_id = m.id) AS total_sessions,
            (SELECT COUNT(*) FROM member_devices d WHERE d.member_id = m.id AND d.status = 'approved') AS approved_devices
     FROM members m
     ORDER BY m.id DESC"
);
$members = $stmt->fetchAll();

$totalCount = count($members);
$activeCount = 0;
$inactiveCount = 0;
$totalSessionsAll = 0;
foreach ($members as $m) {
    if (!empty($m['is_active'])) $activeCount++;
    else $inactiveCount++;
    $totalSessionsAll += (int) ($m['total_sessions'] ?? 0);
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Team Members (<?= count($members) ?>)</h2>
    <p class="text-muted m-0">View, add, edit, or deactivate team members and manage their system credentials.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= BASE_URL ?>/admin/excel-import.php" class="btn btn-outline-secondary">
      <i data-lucide="file-spreadsheet"></i>
      <span>Bulk Import</span>
    </a>
    <button class="btn btn-primary-vt" data-bs-toggle="modal" data-bs-target="#addMemberModal">
      <i data-lucide="user-plus"></i>
      <span>Add New Member</span>
    </button>
  </div>
</div>

<!-- Summary Metric Cards (Unified KPI Theme) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-blue">
      <div class="kpi-icon-circle">
        <i data-lucide="users" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Roster</div>
        <div class="kpi-card-value"><?= $totalCount ?></div>
        <div class="kpi-card-sub">Registered accounts</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-green">
      <div class="kpi-icon-circle">
        <i data-lucide="user-check" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Active Members</div>
        <div class="kpi-card-value text-success"><?= $activeCount ?></div>
        <div class="kpi-card-sub">Eligible to scan</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-navy">
      <div class="kpi-icon-circle">
        <i data-lucide="user-x" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Inactive</div>
        <div class="kpi-card-value"><?= $inactiveCount ?></div>
        <div class="kpi-card-sub">Deactivated members</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="kpi-grad-card kpi-grad-teal">
      <div class="kpi-icon-circle">
        <i data-lucide="history" style="width: 22px; height: 22px;"></i>
      </div>
      <div class="kpi-card-body">
        <div class="kpi-card-label">Total Sessions</div>
        <div class="kpi-card-value"><?= number_format($totalSessionsAll) ?></div>
        <div class="kpi-card-sub">Lifetime sessions</div>
      </div>
    </div>
  </div>
</div>

<div class="card-vt">
  <!-- Table Filter & Sorting Controls -->
  <div class="row g-2 justify-content-between align-items-center mb-3">
    <div class="col-12 col-md-5">
      <div class="input-group">
        <span class="input-group-text bg-light border-end-0 text-muted"><i data-lucide="search" style="width: 16px; height: 16px;"></i></span>
        <input type="text" class="form-control border-start-0 ps-0 table-search-input" data-table="#membersTable" placeholder="Search by name, ID, email, role...">
      </div>
    </div>
    <div class="col-12 col-md-4 d-flex align-items-center gap-2">
      <label class="text-muted text-nowrap mb-0" style="font-size: 0.85rem;"><i data-lucide="arrow-up-down" style="width: 14px; height: 14px;"></i> Sort by:</label>
      <select class="form-select table-sort-select" data-table="#membersTable">
        <option value="1:asc:str">Full Name (A to Z)</option>
        <option value="1:desc:str">Full Name (Z to A)</option>
        <option value="0:asc:str">Member ID (Ascending)</option>
        <option value="0:desc:str">Member ID (Descending)</option>
        <option value="4:desc:num">Most Sessions</option>
        <option value="5:asc:str">Status (Active first)</option>
      </select>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table-vt table-sortable" id="membersTable">
      <thead>
        <tr>
          <th class="sortable" data-sort-type="str">Member ID</th>
          <th class="sortable" data-sort-type="str">Full Name</th>
          <th class="sortable" data-sort-type="str">Email & Phone</th>
          <th class="sortable" data-sort-type="str">Role</th>
          <th class="sortable" data-sort-type="num">Sessions</th>
          <th>Devices</th>
          <th class="sortable" data-sort-type="str">Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($members)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No members registered yet.</td></tr>
        <?php else: ?>
          <?php foreach ($members as $m): ?>
            <tr>
              <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($m['member_id']) ?></span></td>
              <td>
                <div class="fw-semibold text-dark"><?= htmlspecialchars($m['full_name']) ?></div>
                <small class="text-muted">Joined <?= date('M Y', strtotime($m['created_at'])) ?></small>
              </td>
              <td style="font-size: 0.825rem;">
                <div><?= htmlspecialchars($m['email']) ?></div>
                <small class="text-muted"><?= htmlspecialchars($m['phone'] ?? '—') ?></small>
              </td>
              <td><span class="badge bg-secondary-subtle text-secondary"><?= htmlspecialchars($m['role']) ?></span></td>
              <td><span class="fw-semibold"><?= $m['total_sessions'] ?></span></td>
              <td>
                <?php $devCnt = (int) ($m['approved_devices'] ?? 0); ?>
                <?php if ($devCnt >= 2): ?>
                  <a href="<?= BASE_URL ?>/admin/devices.php" class="badge bg-success-subtle text-success border border-success-subtle text-decoration-none" title="2 of 2 devices registered (Max limit)">
                    <i data-lucide="smartphone" style="width: 11px; height: 11px;"></i> 2 / 2
                  </a>
                <?php elseif ($devCnt === 1): ?>
                  <a href="<?= BASE_URL ?>/admin/devices.php" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none" title="1 Primary device registered (Secondary optional)">
                    <i data-lucide="smartphone" style="width: 11px; height: 11px;"></i> 1 / 2
                  </a>
                <?php else: ?>
                  <a href="<?= BASE_URL ?>/admin/devices.php" class="badge bg-warning-subtle text-warning border border-warning-subtle text-decoration-none" title="No approved devices yet">
                    <i data-lucide="alert-circle" style="width: 11px; height: 11px;"></i> 0 / 2
                  </a>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($m['is_active']): ?>
                  <span class="badge bg-success-subtle text-success">Active</span>
                <?php else: ?>
                  <span class="badge bg-danger-subtle text-danger">Deactivated</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <button class="btn btn-sm btn-light border edit-member-btn"
                        data-id="<?= $m['id'] ?>"
                        data-member-id="<?= htmlspecialchars($m['member_id']) ?>"
                        data-full-name="<?= htmlspecialchars($m['full_name']) ?>"
                        data-email="<?= htmlspecialchars($m['email']) ?>"
                        data-phone="<?= htmlspecialchars($m['phone'] ?? '') ?>"
                        data-role="<?= htmlspecialchars($m['role']) ?>"
                        data-active="<?= $m['is_active'] ? '1' : '0' ?>"
                        title="Edit Member Details">
                  <i data-lucide="edit-2" style="width: 14px; height: 14px;"></i>
                </button>
                <button class="btn btn-sm btn-light border reset-pwd-btn ms-1" data-id="<?= $m['id'] ?>" title="Reset Password">
                  <i data-lucide="key" style="width: 14px; height: 14px;"></i>
                </button>
                <button class="btn btn-sm btn-light border toggle-status-btn ms-1" data-id="<?= $m['id'] ?>" data-active="<?= $m['is_active'] ? '0' : '1' ?>" title="<?= $m['is_active'] ? 'Deactivate' : 'Activate' ?>">
                  <i data-lucide="<?= $m['is_active'] ? 'user-x' : 'user-check' ?>" style="width: 14px; height: 14px; color: <?= $m['is_active'] ? '#DC2626' : '#16A34A' ?>;"></i>
                </button>
                <button class="btn btn-sm btn-outline-danger ms-1 delete-member-btn"
                        data-id="<?= $m['id'] ?>"
                        data-member-id="<?= htmlspecialchars($m['member_id']) ?>"
                        data-full-name="<?= htmlspecialchars($m['full_name']) ?>"
                        data-email="<?= htmlspecialchars($m['email']) ?>"
                        data-sessions="<?= (int)$m['total_sessions'] ?>"
                        title="Permanently Delete Member">
                  <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Add Single Member -->
<div class="modal fade" id="addMemberModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Register New Member</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="addMemberForm">
        <?= csrfField() ?>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Member ID (Optional, auto-generated)</label>
            <input type="text" name="member_id" class="form-control" placeholder="e.g. <?= generateMemberId($db) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Full Name *</label>
            <input type="text" name="full_name" class="form-control" required placeholder="Alex Rivera">
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Email Address *</label>
            <input type="email" name="email" class="form-control" required placeholder="alex@vibetrack.local">
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Phone Number</label>
            <input type="text" name="phone" class="form-control" placeholder="+91 9876543210">
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Role / Designation</label>
            <input type="text" name="role" class="form-control" value="Member">
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">Register Member</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Edit Member -->
<div class="modal fade" id="editMemberModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Edit Member Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="editMemberForm">
        <input type="hidden" name="id" id="editMemberDbId">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Member ID *</label>
            <input type="text" name="member_id" id="editMemberCode" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Full Name *</label>
            <input type="text" name="full_name" id="editMemberName" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Email Address *</label>
            <input type="email" name="email" id="editMemberEmail" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Phone Number</label>
            <input type="text" name="phone" id="editMemberPhone" class="form-control" placeholder="+91 9876543210">
          </div>
          <div class="row g-3 mb-3">
            <div class="col-12 col-sm-7">
              <label class="form-label text-muted" style="font-size: 0.85rem;">Role / Designation</label>
              <input type="text" name="role" id="editMemberRole" class="form-control" required>
            </div>
            <div class="col-12 col-sm-5">
              <label class="form-label text-muted" style="font-size: 0.85rem;">Status</label>
              <select name="is_active" id="editMemberActive" class="form-select">
                <option value="1">Active</option>
                <option value="0">Deactivated</option>
              </select>
            </div>
          </div>
          <div class="pt-2 border-top">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Set New Password (Optional)</label>
            <input type="password" name="new_password" id="editMemberNewPassword" class="form-control" placeholder="Leave blank to keep current password">
            <div class="form-check mt-2">
              <input class="form-check-input" type="checkbox" id="editMemberMustChangePwd">
              <label class="form-check-label text-muted" for="editMemberMustChangePwd" style="font-size: 0.8rem;">
                Require user to change password on next login
              </label>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0 d-flex justify-content-between">
          <button type="button" class="btn btn-outline-danger btn-sm" id="btnDeleteFromEditModal">
            <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i> Delete Member
          </button>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary-vt">Save Changes</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Permanently Delete Member Confirmation -->
<div class="modal fade" id="deleteMemberModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
      <div class="modal-header bg-danger text-white p-3 border-0">
        <h5 class="modal-title fw-bold d-flex align-items-center gap-2">
          <i data-lucide="alert-triangle"></i>
          <span>Permanently Delete Member?</span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div class="alert alert-danger py-2 px-3 small mb-3">
          <strong>Irreversible Action:</strong> This will completely remove this member and all their recorded attendance logs from the system.
        </div>
        <p class="text-dark mb-2">
          Are you sure you want to permanently delete:
        </p>
        <div class="p-3 rounded-3 bg-light border mb-3">
          <div class="fw-bold fs-6 text-dark" id="delMemberName">--</div>
          <div class="text-muted small">
            ID: <span class="badge bg-secondary-subtle text-secondary" id="delMemberCode">--</span> &bull; 
            Email: <span id="delMemberEmail">--</span>
          </div>
          <div class="text-danger small mt-2 fw-semibold">
            <i data-lucide="clock" style="width: 13px; height: 13px;"></i>
            All <span id="delMemberSessions">0</span> recorded attendance session(s) will be permanently deleted.
          </div>
        </div>
        <p class="text-muted small mb-1">
          To confirm, please type <strong>DELETE</strong> below:
        </p>
        <input type="text" class="form-control" id="deleteConfirmText" placeholder="Type DELETE to confirm" autocomplete="off">
      </div>
      <div class="modal-footer bg-light border-0 p-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger fw-bold" id="btnConfirmDeleteMember" disabled>
          <i data-lucide="trash-2" class="me-1"></i> Permanently Delete Member
        </button>
      </div>
    </div>
  </div>
</div>

<script>
// Open Edit Member Modal (using event delegation + lazy Bootstrap instance since Bootstrap loads in footer.php)
document.addEventListener('click', (e) => {
  const btn = e.target.closest('.edit-member-btn');
  if (!btn) return;
  document.getElementById('editMemberDbId').value = btn.dataset.id;
  document.getElementById('editMemberCode').value = btn.dataset.memberId;
  document.getElementById('editMemberName').value = btn.dataset.fullName;
  document.getElementById('editMemberEmail').value = btn.dataset.email;
  document.getElementById('editMemberPhone').value = btn.dataset.phone;
  document.getElementById('editMemberRole').value = btn.dataset.role;
  document.getElementById('editMemberActive').value = btn.dataset.active;
  document.getElementById('editMemberNewPassword').value = '';
  document.getElementById('editMemberMustChangePwd').checked = false;
  bootstrap.Modal.getOrCreateInstance(document.getElementById('editMemberModal')).show();
});

// Submit Edit Member Form
document.getElementById('editMemberForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  const payload = {
    action: 'update_member',
    id: document.getElementById('editMemberDbId').value,
    member_id: document.getElementById('editMemberCode').value,
    full_name: document.getElementById('editMemberName').value,
    email: document.getElementById('editMemberEmail').value,
    phone: document.getElementById('editMemberPhone').value,
    role: document.getElementById('editMemberRole').value,
    is_active: document.getElementById('editMemberActive').value === '1',
    new_password: document.getElementById('editMemberNewPassword').value,
    must_change_pwd: document.getElementById('editMemberMustChangePwd').checked
  };

  try {
    const res = await fetch('<?= BASE_URL ?>/api/members.php', {
      method: 'PUT',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': '<?= csrfToken() ?>'
      },
      body: JSON.stringify(payload)
    });
    const result = await res.json();
    if (result.success) {
      showToast(result.message, 'success');
      setTimeout(() => location.reload(), 600);
    } else {
      showToast(result.message, 'danger');
    }
  } catch (err) {
    showToast('Failed to update member details.', 'danger');
  }
});
// Add member form
document.getElementById('addMemberForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  const formData = new FormData(this);

  try {
    const res = await fetch('<?= BASE_URL ?>/api/members.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      alert(result.message);
      location.reload();
    } else {
      showToast(result.message, 'danger');
    }
  } catch (err) {
    showToast('Failed to create member.', 'danger');
  }
});

// Toggle member status
document.querySelectorAll('.toggle-status-btn').forEach(btn => {
  btn.addEventListener('click', async () => {
    const id = btn.dataset.id;
    const is_active = btn.dataset.active;

    try {
      const res = await fetch('<?= BASE_URL ?>/api/members.php', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?= csrfToken() ?>'
        },
        body: JSON.stringify({ id, action: 'toggle_status', is_active })
      });
      const result = await res.json();
      if (result.success) {
        showToast(result.message, 'success');
        setTimeout(() => location.reload(), 700);
      }
    } catch (err) {
      showToast('Failed to update status.', 'danger');
    }
  });
});

// Reset password
document.querySelectorAll('.reset-pwd-btn').forEach(btn => {
  btn.addEventListener('click', async () => {
    if (!confirm('Are you sure you want to reset this member\'s password?')) return;
    const id = btn.dataset.id;

    try {
      const res = await fetch('<?= BASE_URL ?>/api/members.php', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?= csrfToken() ?>'
        },
        body: JSON.stringify({ id, action: 'reset_password' })
      });
      const result = await res.json();
      if (result.success) {
        alert(result.message);
      }
    } catch (err) {
      showToast('Failed to reset password.', 'danger');
    }
  });
});

// ── Delete Member Modal Handling ──────────────────────────────────────────────
let targetDeleteMemberId = null;

function openDeleteMemberModal(id, name, code, email, sessions) {
  targetDeleteMemberId = id;
  document.getElementById('delMemberName').textContent = name || 'Member';
  document.getElementById('delMemberCode').textContent = code || '--';
  document.getElementById('delMemberEmail').textContent = email || '—';
  document.getElementById('delMemberSessions').textContent = sessions !== undefined ? sessions : '0';
  document.getElementById('deleteConfirmText').value = '';
  document.getElementById('btnConfirmDeleteMember').disabled = true;

  bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteMemberModal')).show();
  if (window.lucide) lucide.createIcons();
}

document.addEventListener('click', (e) => {
  const btn = e.target.closest('.delete-member-btn');
  if (!btn) return;
  const d = btn.dataset;
  openDeleteMemberModal(d.id, d.fullName, d.memberId, d.email, d.sessions);
});

document.getElementById('btnDeleteFromEditModal')?.addEventListener('click', () => {
  const id = document.getElementById('editMemberDbId').value;
  const name = document.getElementById('editMemberName').value;
  const code = document.getElementById('editMemberCode').value;
  const email = document.getElementById('editMemberEmail').value;

  const editModalEl = document.getElementById('editMemberModal');
  const editModal = bootstrap.Modal.getInstance(editModalEl);
  if (editModal) editModal.hide();

  openDeleteMemberModal(id, name, code, email, 'all');
});

document.getElementById('deleteConfirmText')?.addEventListener('input', function() {
  const isMatch = this.value.trim().toUpperCase() === 'DELETE';
  document.getElementById('btnConfirmDeleteMember').disabled = !isMatch;
});

document.getElementById('btnConfirmDeleteMember')?.addEventListener('click', async function() {
  if (!targetDeleteMemberId) return;
  this.disabled = true;
  this.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Deleting...';

  try {
    const res = await fetch('<?= BASE_URL ?>/api/members.php', {
      method: 'PUT',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': '<?= csrfToken() ?>'
      },
      body: JSON.stringify({ id: targetDeleteMemberId, action: 'delete_member' })
    });
    const result = await res.json();
    if (result.success) {
      showToast(result.message, 'success');
      setTimeout(() => location.reload(), 700);
    } else {
      showToast(result.message, 'danger');
      this.disabled = false;
      this.innerHTML = '<i data-lucide="trash-2" class="me-1"></i> Permanently Delete Member';
      if (window.lucide) lucide.createIcons();
    }
  } catch (err) {
    showToast('Failed to delete member.', 'danger');
    this.disabled = false;
    this.innerHTML = '<i data-lucide="trash-2" class="me-1"></i> Permanently Delete Member';
    if (window.lucide) lucide.createIcons();
  }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

