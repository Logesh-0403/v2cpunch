<?php
/**
 * VibeTrack – Holiday Calendar Management
 * file: admin/holidays.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Holiday Management';
$activeNav = 'holidays.php';

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $date = clean($_POST['holiday_date'] ?? '');
    $title = clean($_POST['title'] ?? '');
    $desc = clean($_POST['description'] ?? '');

    if (!empty($date) && !empty($title)) {
        try {
            $stmt = $db->prepare("INSERT INTO holidays (holiday_date, title, description, created_by) VALUES (?, ?, ?, ?)");
            $stmt->execute([$date, $title, $desc, $adminId]);
            $message = 'Holiday added successfully!';
        } catch (Throwable $e) {
            $message = 'Error: That holiday date already exists.';
        }
    }
}

$stmt = $db->query("SELECT * FROM holidays ORDER BY holiday_date ASC");
$holidays = $stmt->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Holiday Management</h2>
    <p class="text-muted m-0">Mark scheduled holidays so non-working days are distinguished on team calendars.</p>
  </div>
  <button class="btn btn-primary-vt" data-bs-toggle="modal" data-bs-target="#addHolidayModal">
    <i data-lucide="calendar-plus"></i>
    <span>Add Holiday</span>
  </button>
</div>

<?php if ($message): ?>
  <div class="alert alert-info alert-dismissible fade show">
    <?= htmlspecialchars($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="card-vt">
  <div class="table-responsive">
    <table class="table-vt">
      <thead>
        <tr>
          <th>Holiday Date</th>
          <th>Title</th>
          <th>Description</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($holidays)): ?>
          <tr><td colspan="3" class="text-center text-muted py-4">No holidays declared yet.</td></tr>
        <?php else: ?>
          <?php foreach ($holidays as $h): ?>
            <tr>
              <td class="fw-semibold text-primary"><?= date('l, M d, Y', strtotime($h['holiday_date'])) ?></td>
              <td class="fw-medium text-dark"><?= htmlspecialchars($h['title']) ?></td>
              <td class="text-muted"><?= htmlspecialchars($h['description'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Add Holiday -->
<div class="modal fade" id="addHolidayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Declare New Holiday</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <?= csrfField() ?>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Date *</label>
            <input type="date" name="holiday_date" class="form-control" required value="<?= todayIST() ?>">
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Title / Occasion *</label>
            <input type="text" name="title" class="form-control" placeholder="e.g. New Year's Day" required>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Description</label>
            <textarea name="description" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">Add Holiday</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

