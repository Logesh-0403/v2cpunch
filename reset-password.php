<?php
/**
 * VibeTrack – Reset Password (Admin & Member)
 * file: reset-password.php
 */
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
}

$db = getDB();
$token = clean($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$successMsg = '';
$resetRecord = null;

if ($token !== '') {
    $stmt = $db->prepare(
        "SELECT * FROM password_resets
         WHERE token = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()
         LIMIT 1"
    );
    $stmt->execute([$token]);
    $resetRecord = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $newPass = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$resetRecord) {
        $error = 'This password reset link is invalid or has expired. Please request a new one.';
    } elseif ($newPass !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!isStrongPassword($newPass)) {
        $error = 'Password must be at least 8 characters with uppercase, lowercase, number, and special character.';
    } else {
        $hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $userType = $resetRecord['user_type'];
        $userId = (int) $resetRecord['user_id'];

        if ($userType === 'admin') {
            $db->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")->execute([$hash, $userId]);
        } else {
            $db->prepare("UPDATE members SET password_hash = ?, must_change_pwd = 0, temp_password = NULL WHERE id = ?")
               ->execute([$hash, $userId]);
            $db->prepare("DELETE FROM member_sessions WHERE member_id = ?")->execute([$userId]);
        }

        $db->prepare("UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = ?")
           ->execute([(int) $resetRecord['id']]);

        logActivity($db, $userType, $userId, 'reset_password_via_link', $userType, $userId, 'Password reset via forgot-password link');
        $successMsg = 'Your password has been reset successfully! You can now sign in with your new password.';
        $resetRecord = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password – <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/images/logo.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --primary: #13264A;
      --secondary: #0F1F3D;
      --accent: #B6E600;
      --bg: #F5F7FA;
      --surface: #FFFFFF;
      --text: #13264A;
      --muted: #64748B;
      --border: #E5EAF0;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      min-height: 100vh;
      font-family: 'Inter', sans-serif;
      background: var(--bg);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.25rem;
      color: var(--text);
    }
    .auth-card {
      width: 100%;
      max-width: 440px;
      background: var(--surface);
      border-radius: 16px;
      padding: 2rem;
      box-shadow: 0 12px 36px rgba(15, 31, 61, 0.12);
      border: 1px solid var(--border);
      border-top: 4px solid var(--accent);
    }
    .brand-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      font-family: 'Poppins', sans-serif;
      font-weight: 800;
      font-size: 1.25rem;
      color: var(--primary);
      margin-bottom: 1rem;
    }
    .brand-dot {
      width: 12px;
      height: 12px;
      border-radius: 50%;
      background: var(--accent);
      display: inline-block;
    }
    h1 {
      font-family: 'Poppins', sans-serif;
      font-size: 1.4rem;
      font-weight: 700;
      margin-bottom: 0.35rem;
    }
    .subtitle {
      font-size: 0.875rem;
      color: var(--muted);
      margin-bottom: 1.5rem;
      line-height: 1.5;
    }
    .form-label {
      display: block;
      font-size: 0.82rem;
      font-weight: 600;
      color: var(--primary);
      margin-bottom: 0.4rem;
    }
    .form-input {
      width: 100%;
      padding: 0.75rem 0.9rem;
      border: 1.5px solid var(--border);
      border-radius: 10px;
      font-size: 0.92rem;
      font-family: inherit;
      color: var(--text);
      background: #FAFBFC;
      margin-bottom: 1.15rem;
    }
    .form-input:focus {
      outline: none;
      border-color: var(--primary);
      background: #FFFFFF;
    }
    .btn-submit {
      display: block;
      width: 100%;
      padding: 0.82rem 1rem;
      border: none;
      border-radius: 10px;
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      color: #FFFFFF;
      font-size: 0.95rem;
      font-weight: 600;
      cursor: pointer;
      text-align: center;
      text-decoration: none;
    }
    .alert {
      padding: 0.85rem 1rem;
      border-radius: 10px;
      font-size: 0.85rem;
      line-height: 1.45;
      margin-bottom: 1.15rem;
    }
    .alert-danger { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
    .alert-success { background: #F0FDF4; color: #166534; border: 1px solid #BBF7D0; }
    .back-link {
      display: block;
      text-align: center;
      margin-top: 1.25rem;
      font-size: 0.85rem;
      color: var(--muted);
      text-decoration: none;
      font-weight: 500;
    }
    .back-link:hover { color: var(--primary); }
  </style>
</head>
<body>
  <div class="auth-card">
    <div class="brand-badge">
      <span class="brand-dot"></span>
      <span><?= e(APP_NAME) ?></span>
    </div>
    <h1>Reset Password</h1>
    <p class="subtitle">Choose a strong new password (at least 8 characters with uppercase, lowercase, number, and symbol).</p>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($successMsg): ?>
      <div class="alert alert-success"><?= e($successMsg) ?></div>
      <a href="login.php" class="btn-submit">Go to Sign In &rarr;</a>
    <?php elseif ($resetRecord): ?>
      <form method="POST" action="reset-password.php?token=<?= urlencode($token) ?>">
        <?= csrfField() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <label class="form-label" for="new_password">New Password</label>
        <input type="password" id="new_password" name="new_password" class="form-input" required placeholder="Enter new password">

        <label class="form-label" for="confirm_password">Confirm New Password</label>
        <input type="password" id="confirm_password" name="confirm_password" class="form-input" required placeholder="Re-enter new password">

        <button type="submit" class="btn-submit">Reset Password</button>
      </form>
    <?php else: ?>
      <div class="alert alert-danger">This password reset link is invalid or has expired.</div>
      <a href="forgot-password.php" class="btn-submit">Request New Reset Link</a>
    <?php endif; ?>

    <a href="login.php" class="back-link">&larr; Back to Sign In</a>
  </div>
</body>
</html>

