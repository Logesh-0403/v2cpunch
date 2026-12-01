<?php
/**
 * VibeTrack – Member Correction Requests
 * file: member/corrections.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'Attendance Correction Requests';
$activeNav = 'corrections.php';

$db = getDB();
$memberId = (int) $_SESSION['user_id'];
$prefillAttId = isset($_GET['att_id']) ? (int) $_GET['att_id'] : null;

// Fetch existing requests for this member
$stmt = $db->prepare(
    "SELECT * FROM correction_requests 
     WHERE member_id = ? 
     ORDER BY id DESC"
);
$stmt->execute([$memberId]);
$myRequests = $stmt->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Attendance Correction Requests</h2>
    <p class="text-muted m-0">Forgot to scan out or had technical difficulties? Submit a correction for administrator approval.</p>
  </div>
  <button class="btn btn-primary-vt" data-bs-toggle="modal" data-bs-target="#newCorrectionModal">
    <i data-lucide="plus-circle"></i>
    <span>Submit Correction</span>
  </button>
</div>

<!-- My Correction Requests Table -->
<div class="card-vt">
  <div class="table-responsive">
    <table class="table-vt">
      <thead>
        <tr>
          <th>Date Affected</th>
          <th>Requested IN</th>
          <th>Requested OUT</th>
          <th style="width: 30%;">Reason</th>
          <th>Status</th>
          <th>Admin Feedback</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($myRequests)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">No correction requests submitted yet.</td></tr>
        <?php else: ?>
          <?php foreach ($myRequests as $r): ?>
            <tr>
              <td class="fw-medium"><?= date('M d, Y', strtotime($r['request_date'])) ?></td>
              <td><?= toIST($r['requested_check_in'], 'h:i A') ?></td>
              <td><?= toIST($r['requested_check_out'], 'h:i A') ?></td>
              <td style="font-size: 0.85rem;">"<?= htmlspecialchars($r['reason']) ?>"</td>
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
              <td style="font-size: 0.85rem;" class="text-muted">
                <?= htmlspecialchars($r['review_notes'] ?? 'Pending review') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: New Correction Request -->
<div class="modal fade" id="newCorrectionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Submit Correction Request</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="newCorrectionForm">
        <input type="hidden" name="attendance_id" value="<?= $prefillAttId ?>">
        <?= csrfField() ?>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Affected Date</label>
            <input type="date" name="request_date" class="form-control" value="<?= todayIST() ?>" required>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label text-muted" style="font-size: 0.85rem;">Corrected Check-In</label>
              <input type="time" name="requested_in" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label text-muted" style="font-size: 0.85rem;">Corrected Check-Out</label>
              <input type="time" name="requested_out" class="form-control">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Reason for Correction</label>
            <textarea name="reason" class="form-control" rows="3" placeholder="e.g. Forgot to scan out before leaving the client meeting." required></textarea>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">Submit for Review</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('newCorrectionForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  const formData = new FormData(this);

  try {
    const res = await fetch('<?= BASE_URL ?>/api/corrections.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      showToast(result.message, 'success');
      setTimeout(() => location.reload(), 800);
    } else {
      showToast(result.message, 'danger');
    }
  } catch (err) {
    showToast('Failed to submit correction request.', 'danger');
  }
});

// Auto-open modal if att_id was passed
<?php if ($prefillAttId): ?>
document.addEventListener('DOMContentLoaded', () => {
  new bootstrap.Modal(document.getElementById('newCorrectionModal')).show();
});
<?php endif; ?>
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

