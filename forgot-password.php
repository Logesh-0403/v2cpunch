<?php
/**
 * VibeTrack – Forgot Password (Admin & Member)
 * file: forgot-password.php
 */
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
}

$db = getDB();
$db->exec(
    "CREATE TABLE IF NOT EXISTS `password_resets` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_type` ENUM('admin','member') NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `token` VARCHAR(64) NOT NULL,
        `expires_at` DATETIME NOT NULL,
        `used_at` DATETIME DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_token` (`token`),
        KEY `idx_user` (`user_type`, `user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$accountType = clean($_POST['account_type'] ?? 'member');
if (!in_array($accountType, ['member', 'admin'], true)) {
    $accountType = 'member';
}
$identifier = clean($_POST['identifier'] ?? '');
$error = '';
$successMsg = '';
$localResetLink = '';

$host = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
$isLocal = ($host === 'localhost' || $host === '127.0.0.1' || strpos($host, 'localhost:') === 0 || strpos($host, '127.0.0.1:') === 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();

    if ($identifier === '') {
        $error = $accountType === 'admin'
            ? 'Please enter your Admin Username or Email address.'
            : 'Please enter your Member ID or Email address.';
    } else {
        $user = null;
        if ($accountType === 'admin') {
            $stmt = $db->prepare("SELECT id, full_name, email FROM admins WHERE username = ? OR email = ? LIMIT 1");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();
        } else {
            $stmt = $db->prepare("SELECT id, full_name, email FROM members WHERE (member_id = ? OR email = ?) AND is_active = 1 LIMIT 1");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();
        }

        if ($user && !empty($user['email'])) {
            $userId = (int) $user['id'];
            // Invalidate previous unused tokens for this user
            $db->prepare("UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_type = ? AND user_id = ? AND used_at IS NULL")
               ->execute([$accountType, $userId]);

            $token = bin2hex(random_bytes(32));
            $expiresAt = gmdate('Y-m-d H:i:s', time() + 1800); // 30 minutes
            $db->prepare("INSERT INTO password_resets (user_type, user_id, token, expires_at) VALUES (?, ?, ?, ?)")
               ->execute([$accountType, $userId, $token, $expiresAt]);

            $resetUrl = rtrim(BASE_URL, '/') . '/reset-password.php?token=' . urlencode($token);

            $subject = APP_NAME . ' - Password Reset Request';
            $body = "Hello {$user['full_name']},\n\n"
                  . "We received a request to reset your " . APP_NAME . " password.\n"
                  . "Click the link below to set a new password (valid for 30 minutes):\n\n"
                  . "{$resetUrl}\n\n"
                  . "If you did not request this, you can safely ignore this email.\n";
            $headers = "From: no-reply@" . preg_replace('/:\d+$/', '', $host) . "\r\nContent-Type: text/plain; charset=UTF-8\r\n";

            @mail($user['email'], $subject, $body, $headers);
            logActivity($db, $accountType, $userId, 'request_password_reset', $accountType, $userId, 'Requested password reset link');

            if ($isLocal) {
                $localResetLink = $resetUrl;
            }
        }

        // Generic confirmation to avoid leaking account existence on production
        $successMsg = 'If a matching active account was found, a password reset link has been sent to the registered email address (valid for 30 minutes).';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password – <?= e(APP_NAME) ?></title>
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
    .type-toggle {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 0.5rem;
      background: var(--bg);
      padding: 0.3rem;
      border-radius: 10px;
      border: 1px solid var(--border);
      margin-bottom: 1.25rem;
    }
    .type-toggle label {
      text-align: center;
      padding: 0.55rem;
      border-radius: 8px;
      font-size: 0.85rem;
      font-weight: 600;
      cursor: pointer;
      color: var(--muted);
      transition: all 0.18s;
      user-select: none;
    }
    .type-toggle input { display: none; }
    .type-toggle input:checked + label {
      background: var(--primary);
      color: #FFFFFF;
      box-shadow: 0 2px 8px rgba(19, 38, 74, 0.2);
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
      margin-bottom: 1.25rem;
    }
    .form-input:focus {
      outline: none;
      border-color: var(--primary);
      background: #FFFFFF;
    }
    .btn-submit {
      width: 100%;
      padding: 0.82rem 1rem;
      border: none;
      border-radius: 10px;
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      color: #FFFFFF;
      font-size: 0.95rem;
      font-weight: 600;
      cursor: pointer;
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
    .local-box {
      margin-top: 0.75rem;
      padding: 0.75rem;
      background: #F4FCE0;
      border: 1px solid #CBE768;
      border-radius: 8px;
      font-size: 0.82rem;
      word-break: break-all;
    }
    .local-box a {
      color: var(--primary);
      font-weight: 700;
    }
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
    <h1>Forgot Password</h1>
    <p class="subtitle">Select your account type and enter your ID, username, or registered email to reset your password.</p>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($successMsg): ?>
      <div class="alert alert-success">
        <?= e($successMsg) ?>
        <?php if ($localResetLink): ?>
          <div class="local-box">
            <strong>Localhost Reset Link:</strong><br>
            <a href="<?= e($localResetLink) ?>">Click here to reset your password &rarr;</a>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="forgot-password.php">
      <?= csrfField() ?>

      <div class="type-toggle">
        <input type="radio" id="typeMember" name="account_type" value="member" <?= $accountType === 'member' ? 'checked' : '' ?>>
        <label for="typeMember">Team Member</label>

        <input type="radio" id="typeAdmin" name="account_type" value="admin" <?= $accountType === 'admin' ? 'checked' : '' ?>>
        <label for="typeAdmin">Administrator</label>
      </div>

      <label class="form-label" for="identifier" id="identifierLabel">
        <?= $accountType === 'admin' ? 'Admin Username or Email' : 'Member ID or Email' ?>
      </label>
      <input
        type="text"
        id="identifier"
        name="identifier"
        class="form-input"
        placeholder="<?= $accountType === 'admin' ? 'admin or admin@company.com' : 'V2C001 or your email' ?>"
        value="<?= e($identifier) ?>"
        required
      >

      <button type="submit" class="btn-submit">Send Password Reset Link</button>
    </form>

    <a href="login.php" class="back-link">&larr; Back to Sign In</a>
  </div>

  <script>
    const typeMember = document.getElementById('typeMember');
    const typeAdmin = document.getElementById('typeAdmin');
    const label = document.getElementById('identifierLabel');
    const input = document.getElementById('identifier');

    function syncPlaceholder() {
      if (typeAdmin.checked) {
        label.textContent = 'Admin Username or Email';
        input.placeholder = 'admin or admin@company.com';
      } else {
        label.textContent = 'Member ID or Email';
        input.placeholder = 'V2C001 or your email';
      }
    }
    typeMember.addEventListener('change', syncPlaceholder);
    typeAdmin.addEventListener('change', syncPlaceholder);
  </script>
</body>
</html>

