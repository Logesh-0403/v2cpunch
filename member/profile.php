<?php
/**
 * VibeTrack – Member Profile & Security
 * file: member/profile.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'My Profile & Security';
$activeNav = 'profile.php';

$db = getDB();
$memberId = (int) $_SESSION['user_id'];
$member = currentUser();
$message = '';
$error = '';
$isForced = !empty($_GET['force']) || !empty($_SESSION['must_change_pwd']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = clean($_POST['action'] ?? '');

    if ($action === 'change_password') {
        $curPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($newPass !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $res = changeMemberPassword($memberId, $newPass, $isForced, $isForced ? null : $curPass);
            if ($res['success']) {
                $message = 'Password changed successfully! You can now use your new password.';
                $isForced = false;
            } else {
                $error = $res['message'];
            }
        }
    } elseif ($action === 'update_profile') {
        $fullName = clean($_POST['full_name'] ?? '');
        $email    = clean($_POST['email'] ?? '');
        $phone    = clean($_POST['phone'] ?? '');

        if (empty($fullName) || empty($email)) {
            $error = 'Full Name and Email Address are required.';
        } elseif (!isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            $dup = $db->prepare("SELECT id FROM members WHERE email = ? AND id != ? LIMIT 1");
            $dup->execute([$email, $memberId]);
            if ($dup->fetch()) {
                $error = 'This email address is already used by another member.';
            } else {
                $stmt = $db->prepare("UPDATE members SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                $stmt->execute([$fullName, $email, $phone !== '' ? $phone : null, $memberId]);
                $_SESSION['full_name'] = $fullName;
                $member['full_name'] = $fullName;
                $member['email']     = $email;
                $member['phone']     = $phone;
                logActivity($db, 'member', $memberId, 'update_profile', 'member', $memberId, 'Updated personal profile details');
                $message = 'Personal information updated successfully.';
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
    <h2 class="mb-1">My Profile & Security</h2>
    <p class="text-muted m-0">Manage your password and profile settings.</p>
  </div>
</div>

<?php if ($isForced): ?>
  <div class="alert alert-warning border-warning">
    <i data-lucide="shield-alert" style="width: 18px; height: 18px; margin-right: 6px;"></i>
    <strong>Action Required:</strong> Please change your temporary password to secure your account.
  </div>
<?php endif; ?>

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
  <!-- Profile Info -->
  <div class="col-12 col-md-5">
    <div class="card-vt mb-4">
      <h5 class="mb-3">Personal Information</h5>
      <div class="d-flex flex-wrap gap-3 mb-3 pb-3 border-bottom">
        <div>
          <label class="text-muted d-block" style="font-size: 0.78rem;">Member ID</label>
          <span class="badge bg-light text-dark border fs-6"><?= htmlspecialchars($member['member_id']) ?></span>
        </div>
        <div>
          <label class="text-muted d-block" style="font-size: 0.78rem;">Role</label>
          <span class="badge bg-primary-subtle text-primary fs-6"><?= htmlspecialchars($member['role']) ?></span>
        </div>
      </div>

      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_profile">
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Full Name</label>
          <input type="text" name="full_name" class="form-control" required value="<?= htmlspecialchars($member['full_name'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Email Address</label>
          <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($member['email'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Phone Number</label>
          <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($member['phone'] ?? '') ?>" placeholder="+91 9876543210">
        </div>
        <button type="submit" class="btn btn-primary-vt w-100 py-2">
          <i data-lucide="save"></i>
          <span>Save Personal Info</span>
        </button>
      </form>
    </div>
  </div>

  <!-- Change Password -->
  <div class="col-12 col-md-6">
    <div class="card-vt">
      <h5 class="mb-3">Change Password</h5>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="change_password">

        <?php if (!$isForced): ?>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Current Password</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
        <?php endif; ?>

        <div class="mb-3">
          <label class="form-label text-muted" style="font-size: 0.85rem;">New Password</label>
          <input type="password" name="new_password" class="form-control" placeholder="Min 8 characters, uppercase, number" required>
        </div>

        <div class="mb-4">
          <label class="form-label text-muted" style="font-size: 0.85rem;">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" required>
        </div>

        <button type="submit" class="btn btn-primary-vt w-100 py-2">
          <i data-lucide="lock"></i>
          <span>Update Password</span>
        </button>
      </form>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

