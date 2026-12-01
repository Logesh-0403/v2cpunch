<?php
/**
 * VibeTrack – System Activity Audit Logs
 * file: admin/activity-logs.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Activity Logs';
$activeNav = 'activity-logs.php';

$db = getDB();
$stmt = $db->query(
    "SELECT * FROM activity_logs 
     ORDER BY id DESC LIMIT 100"
);
$logs = $stmt->fetchAll();

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Security & Activity Audit Logs</h2>
    <p class="text-muted m-0">Traceable audit record of logins, scans, imports, settings changes, and admin reviews.</p>
  </div>
</div>

<div class="card-vt">
  <div class="table-responsive">
    <table class="table-vt">
      <thead>
        <tr>
          <th>Timestamp (IST)</th>
          <th>Actor</th>
          <th>Action</th>
          <th>Target</th>
          <th>Details</th>
          <th>IP Address</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">No activity logged yet.</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td style="font-size: 0.825rem;" class="text-muted"><?= toIST($l['created_at'], 'M d, Y h:i:s A') ?></td>
              <td>
                <span class="badge <?= ($l['actor_type'] === 'admin') ? 'bg-primary-subtle text-primary' : 'bg-light text-dark' ?> border">
                  <?= strtoupper($l['actor_type']) ?> #<?= $l['actor_id'] ?>
                </span>
              </td>
              <td class="fw-medium text-dark"><code class="text-purple"><?= htmlspecialchars($l['action']) ?></code></td>
              <td class="text-muted" style="font-size: 0.85rem;"><?= htmlspecialchars($l['target_type'] ?? '—') ?></td>
              <td style="font-size: 0.85rem;"><?= htmlspecialchars($l['description'] ?? '—') ?></td>
              <td style="font-size: 0.8rem;" class="text-muted"><?= htmlspecialchars($l['ip_address'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

