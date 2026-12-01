<?php
/**
 * VibeTrack – Admin Profile & Credentials
 * file: admin/profile.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Admin Profile';
$activeNav = 'profile.php';

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$admin = currentUser();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = clean($_POST['action'] ?? 'change_password');

    if ($action === 'update_admin_profile') {
        $fullName = clean($_POST['full_name'] ?? '');
        $username = clean($_POST['username'] ?? '');
        $email    = clean($_POST['email'] ?? '');

        if (empty($fullName) || empty($username) || empty($email)) {
            $error = 'Full Name, Username, and Email Address are required.';
        } elseif (!isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            $dup = $db->prepare("SELECT id FROM admins WHERE (username = ? OR email = ?) AND id != ? LIMIT 1");
            $dup->execute([$username, $email, $adminId]);
            if ($dup->fetch()) {
                $error = 'Username or Email Address is already in use by another administrator.';
            } else {
                $stmt = $db->prepare("UPDATE admins SET full_name = ?, username = ?, email = ? WHERE id = ?");
                $stmt->execute([$fullName, $username, $email, $adminId]);
                $_SESSION['full_name'] = $fullName;
                $admin['full_name'] = $fullName;
                $admin['username']  = $username;
                $admin['email']     = $email;
                logActivity($db, 'admin', $adminId, 'update_admin_profile', 'admin', $adminId, 'Updated administrator profile details');
                $message = 'Administrator details updated successfully!';
            }
        }
    } else {
        $curPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($newPass !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $res = changeAdminPassword($adminId, $curPass, $newPass);
            if ($res['success']) {
                $message = 'Admin password changed successfully!';
            } else {
                $error = $res['message'];
            }
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Administrator Profile</h2>
    <p class="text-muted m-0">Manage system administrator details and change password.</p>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert alert-success alert-dismissible fade show">
    <?= htmlspecialchars($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<?php if ($error): ?>
  <div class="alert alert-danger alert-dismissible fade show">
    <?= htmlspecialchars($error) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="row g-4 justify-content-center">
  <div class="col-12 col-md-5">
    <div class="card-vt">
      <h5 class="mb-3">Admin Details</h5>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_admin_profile">
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Full Name</label>
          <input type="text" name="full_name" class="form-control" required value="<?= htmlspecialchars($admin['full_name'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Username</label>
          <input type="text" name="username" class="form-control" required value="<?= htmlspecialchars($admin['username'] ?? '') ?>">
        </div>
        <div class="mb-4">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Email Address</label>
          <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($admin['email'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary-vt w-100 py-2">
          <i data-lucide="save"></i>
          <span>Save Admin Details</span>
        </button>
      </form>
    </div>
  </div>

  <div class="col-12 col-md-6">
    <div class="card-vt">
      <h5 class="mb-3">Update Administrator Password</h5>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="change_password">
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Current Password</label>
          <input type="password" name="current_password" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">New Password</label>
          <input type="password" name="new_password" class="form-control" required placeholder="Min 8 chars, 1 uppercase, 1 number">
        </div>
        <div class="mb-4">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary-vt w-100 py-2">
          <i data-lucide="lock"></i>
          <span>Change Admin Password</span>
        </button>
      </form>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

