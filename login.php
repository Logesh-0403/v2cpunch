<?php
/**
 * VibeTrack – Login Page
 * file: login.php
 *
 * Unified login for admin and member.
 * Role is determined by credentials, not by a separate selection.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/GoogleAuth.php';

// Already logged in? Redirect to dashboard
if (isLoggedIn()) {
    redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
}

$error      = '';
if (!empty($_SESSION['login_error'])) {
    $error = (string) $_SESSION['login_error'];
    unset($_SESSION['login_error']);
}
$formValues = ['identifier' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();

    $identifier = clean($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';
    $remember   = !empty($_POST['remember_me']);
    $formValues['identifier'] = $identifier;

    if (empty($identifier) || empty($password)) {
        $error = 'Please enter your ID/email and password.';
    } else {
        // Try admin first (admin uses username/email)
        $result = loginAdmin($identifier, $password, $remember);
        if (!$result['success']) {
            // Try member login
            $result = loginMember($identifier, $password, $remember);
        }

        if ($result['success']) {
            $redirect = GoogleAuth::sanitizeRedirect($_GET['redirect'] ?? '');
            if ($redirect !== '') {
                redirect(BASE_URL . '/' . $redirect);
            }
            redirect(isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php');
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login – <?= APP_NAME ?></title>
  <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/images/logo.jpg">
  <?= csrfMeta() ?>

  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@600;700&display=swap" rel="stylesheet">

  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

  <!-- GSAP -->
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>

  <style>
    /* ── Design Tokens ─────────────────────────────────────────────── */
    :root {
      --primary:    #13264A;
      --primary-dk: #0F1F3D;
      --secondary:  #B6E600;
      --bg:         #F4F6FA;
      --card:       #FFFFFF;
      --text:       #0F1F3D;
      --muted:      #64748B;
      --success:    #16A34A;
      --danger:     #DC2626;
      --border:     #E2E8F0;
      --radius:     12px;
      --shadow:     0 12px 36px rgba(15, 31, 61, .14);
    }

    /* ── Reset ─────────────────────────────────────────────────────── */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Inter', sans-serif;
      background: var(--bg);
      color: var(--text);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
      position: relative;
      overflow: hidden;
    }

    /* ── Background decoration ─────────────────────────────────────── */
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      background:
        radial-gradient(ellipse 60% 50% at 20% 20%, rgba(19,38,74,.07) 0%, transparent 60%),
        radial-gradient(ellipse 50% 40% at 80% 80%, rgba(182,230,0,.08) 0%, transparent 60%);
      pointer-events: none;
    }

    /* ── Card ──────────────────────────────────────────────────────── */
    .login-card {
      background: var(--card);
      border-radius: 20px;
      box-shadow: var(--shadow);
      width: 100%;
      max-width: 460px;
      padding: 2.75rem 2.5rem;
      position: relative;
      z-index: 1;
      opacity: 0;
      transform: translateY(24px);
    }

    /* ── Logo ──────────────────────────────────────────────────────── */
    .logo-wrap {
      display: flex;
      align-items: center;
      gap: .875rem;
      margin-bottom: 2rem;
    }
    .logo-icon {
      width: 52px;
      height: 52px;
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      border-radius: 14px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      box-shadow: 0 4px 16px rgba(109,40,217,.3);
    }
    .logo-icon svg { width: 26px; height: 26px; }
    .logo-text h1 {
      font-family: 'Poppins', sans-serif;
      font-size: 1.6rem;
      font-weight: 700;
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
      line-height: 1.2;
    }
    .logo-text p {
      font-size: .8rem;
      color: var(--muted);
      margin-top: 2px;
    }

    
    .logo-img-container {
      width: 56px;
      height: 56px;
      border-radius: 14px;
      overflow: hidden;
      background: #FFFFFF;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      box-shadow: 0 4px 16px rgba(19, 38, 74, .2);
      border: 2px solid #13264A;
    }
    .login-logo-img {
      width: 100%;
      height: 100%;
      object-fit: contain;
    }
    .logo-text h1 {
      color: #0F1F3D !important;
      background: none !important;
      -webkit-text-fill-color: initial !important;
      font-size: 1.65rem;
      font-weight: 700;
    }
    .btn-login {
      background: #13264A !important;
      border: 2px solid #13264A !important;
      box-shadow: 0 4px 14px rgba(19, 38, 74, .25) !important;
    }
    .btn-login:hover {
      background: #0F1F3D !important;
      border-color: #B6E600 !important;
      box-shadow: 0 6px 20px rgba(182, 230, 0, .35) !important;
    }
    .form-control-vt:focus {
      border-color: #13264A !important;
      box-shadow: 0 0 0 3.5px rgba(182, 230, 0, .3) !important;
    }

    /* ── Form ──────────────────────────────────────────────────────── */
    .form-title {
      font-size: 1.25rem;
      font-weight: 700;
      color: var(--text);
      margin-bottom: .25rem;
    }
    .form-subtitle {
      font-size: .875rem;
      color: var(--muted);
      margin-bottom: 1.75rem;
    }

    .form-label {
      font-size: .8125rem;
      font-weight: 600;
      color: var(--text);
      margin-bottom: .4rem;
    }

    .input-group-vt {
      position: relative;
      margin-bottom: 1.1rem;
    }
    .input-icon {
      position: absolute;
      left: .875rem;
      top: 50%;
      transform: translateY(-50%);
      color: var(--muted);
      pointer-events: none;
    }
    .input-icon svg { width: 18px; height: 18px; }

    .form-control-vt {
      width: 100%;
      padding: .7rem .875rem .7rem 2.75rem;
      border: 1.5px solid var(--border);
      border-radius: 10px;
      font-size: .9rem;
      font-family: 'Inter', sans-serif;
      color: var(--text);
      background: #FAFBFC;
      transition: border .18s, box-shadow .18s, background .18s;
    }
    .form-control-vt:focus {
      outline: none;
      border-color: var(--primary);
      background: #fff;
      box-shadow: 0 0 0 3.5px rgba(109,40,217,.12);
    }
    .form-control-vt::placeholder { color: #94A3B8; }

    /* password toggle */
    .pwd-toggle {
      position: absolute;
      right: .875rem;
      top: 50%;
      transform: translateY(-50%);
      background: none;
      border: none;
      color: var(--muted);
      cursor: pointer;
      padding: 0;
      line-height: 1;
    }
    .pwd-toggle svg { width: 18px; height: 18px; }

    /* remember me */
    .remember-row {
      display: flex;
      align-items: center;
      gap: .5rem;
      margin-bottom: 1.5rem;
    }
    .remember-row input[type="checkbox"] {
      width: 16px; height: 16px;
      accent-color: var(--primary);
      cursor: pointer;
    }
    .remember-row label {
      font-size: .875rem;
      color: var(--muted);
      cursor: pointer;
      margin: 0;
    }

    /* submit button */
    .btn-login {
      width: 100%;
      padding: .85rem 1rem;
      background: linear-gradient(135deg, var(--primary), var(--primary-dk));
      color: #fff;
      border: none;
      border-radius: 10px;
      font-size: .95rem;
      font-weight: 600;
      font-family: 'Inter', sans-serif;
      cursor: pointer;
      transition: transform .15s ease, box-shadow .2s ease, background .2s ease;
      box-shadow: 0 6px 18px rgba(19, 38, 74, .22);
      position: relative;
      overflow: hidden;
    }
    .btn-login:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 24px rgba(19, 38, 74, .28);
    }
    .btn-login:active { transform: translateY(0); }
    .role-pills {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: .45rem;
      background: #F4F6FA;
      padding: .3rem;
      border-radius: 10px;
      border: 1px solid var(--border);
      margin-bottom: 1.25rem;
    }
    .role-pill {
      border: none;
      background: transparent;
      padding: .5rem .75rem;
      border-radius: 8px;
      font-size: .82rem;
      font-weight: 600;
      color: var(--muted);
      cursor: pointer;
      transition: all .18s ease;
    }
    .role-pill.active {
      background: var(--primary);
      color: #FFFFFF;
      box-shadow: 0 2px 8px rgba(19, 38, 74, .18);
    }
    .caps-warning {
      display: none;
      align-items: center;
      gap: .35rem;
      font-size: .76rem;
      font-weight: 600;
      color: #B45309;
      background: #FEF3C7;
      border: 1px solid #FDE68A;
      border-radius: 6px;
      padding: .3rem .6rem;
      margin-top: -.65rem;
      margin-bottom: 1rem;
    }
    .caps-warning.show { display: inline-flex; }
    .live-greeting-pill {
      display: inline-flex;
      align-items: center;
      gap: .45rem;
      font-size: .76rem;
      font-weight: 600;
      color: var(--primary);
      background: #F4FCE0;
      border: 1px solid #D9F275;
      padding: .28rem .7rem;
      border-radius: 999px;
      margin-bottom: .9rem;
    }
    .oauth-divider {
      display: flex;
      align-items: center;
      gap: .75rem;
      margin: 1.15rem 0;
      color: #94A3B8;
      font-size: .78rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: .04em;
    }
    .oauth-divider::before,
    .oauth-divider::after {
      content: '';
      flex: 1;
      height: 1px;
      background: var(--border);
    }
    .btn-google-vt {
      width: 100%;
      padding: .75rem 1rem;
      background: #FFFFFF;
      color: #1E293B;
      border: 1.5px solid #CBD5E1;
      border-radius: 10px;
      font-size: .92rem;
      font-weight: 600;
      font-family: 'Inter', sans-serif;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: .65rem;
      text-decoration: none;
      transition: background .18s ease, border-color .18s ease, transform .15s ease, box-shadow .18s ease;
    }
    .btn-google-vt:hover {
      background: #F8FAFC;
      border-color: var(--primary);
      color: var(--primary);
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(19, 38, 74, .1);
    }
    .btn-login:hover  { opacity: .92; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(109,40,217,.35); }
    .btn-login:active { transform: translateY(0); }
    .btn-login .spinner { display: none; }
    .btn-login.loading .btn-text { display: none; }
    .btn-login.loading .spinner { display: inline-block; }

    /* error alert */
    .alert-vt {
      padding: .75rem 1rem;
      border-radius: 10px;
      font-size: .875rem;
      margin-bottom: 1.25rem;
      display: flex;
      align-items: center;
      gap: .5rem;
    }
    .alert-danger-vt {
      background: #FEF2F2;
      border: 1.5px solid #FECACA;
      color: var(--danger);
    }

    /* footer hint */
    .login-footer {
      text-align: center;
      margin-top: 1.75rem;
      font-size: .8rem;
      color: #94A3B8;
    }
    .login-footer a { color: var(--primary); text-decoration: none; font-weight: 500; }

    /* ── Responsive ────────────────────────────────────────────────── */
    @media (max-width: 480px) {
      .login-card { padding: 2rem 1.5rem; }
    }
  </style>
</head>
<body>

<div class="login-card" id="loginCard">

  <!-- Logo -->
  <div class="logo-wrap">
    <div class="logo-img-container">
      <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="<?= APP_NAME ?>" class="login-logo-img">
    </div>
    <div class="logo-text">
      <h1>V2C <span style="color:#84CC16;">Punch</span></h1>
      <p>Attendance Management System</p>
    </div>
  </div>

  <div class="form-title">Welcome back 👋</div>
  <div class="form-subtitle">Sign in with your Member ID or email</div>

  <!-- Error -->
  <?php if (!empty($error)): ?>
  <div class="alert-vt alert-danger-vt" id="errorAlert">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
      <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
    </svg>
    <?= e($error) ?>
  </div>
  <?php endif; ?>

  <div class="live-greeting-pill" id="liveGreetingPill">
    <span style="width:7px;height:7px;border-radius:50%;background:#16A34A;display:inline-block;"></span>
    <span id="liveGreetingText">Welcome back</span>
  </div>

  <!-- Role Quick-Hint Switcher -->
  <div class="role-pills" role="tablist" aria-label="Account hint">
    <button type="button" class="role-pill active" id="pillMember">Team Member</button>
    <button type="button" class="role-pill" id="pillAdmin">Administrator</button>
  </div>

  <!-- Login Form -->
  <form method="POST" action="login.php<?= !empty($_GET['redirect']) ? '?redirect=' . urlencode($_GET['redirect']) : '' ?>" id="loginForm" novalidate>
    <?= csrfField() ?>

    <!-- Identifier -->
    <label class="form-label" for="identifier" id="identifierLabel">Member ID or Email</label>
    <div class="input-group-vt">
      <span class="input-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>
        </svg>
      </span>
      <input
        type="text"
        id="identifier"
        name="identifier"
        class="form-control-vt"
        placeholder="V2C001 or your email"
        value="<?= e($formValues['identifier']) ?>"
        autocomplete="username"
        required
      >
    </div>

    <!-- Password -->
    <label class="form-label" for="password">Password</label>
    <div class="input-group-vt">
      <span class="input-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>
        </svg>
      </span>
      <input
        type="password"
        id="password"
        name="password"
        class="form-control-vt"
        placeholder="Enter your password"
        autocomplete="current-password"
        required
        style="padding-right: 3rem;"
      >
      <button type="button" class="pwd-toggle" id="pwdToggle" aria-label="Toggle password visibility">
        <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
        </svg>
      </button>
    </div>
    <div class="caps-warning" id="capsWarning">Caps Lock is ON</div>

    <!-- Remember Me & Forgot Password -->
    <div class="remember-row" style="justify-content: space-between; flex-wrap: wrap;">
      <div style="display: flex; align-items: center; gap: .5rem;">
        <input type="checkbox" id="remember_me" name="remember_me" value="1">
        <label for="remember_me">Keep me signed in for 30 days</label>
      </div>
      <a href="forgot-password.php" style="font-size: .85rem; font-weight: 600; color: var(--primary); text-decoration: none;">Forgot Password?</a>
    </div>

    <!-- Submit -->
    <button type="submit" class="btn-login" id="loginBtn">
      <span class="btn-text">Sign In →</span>
      <span class="spinner">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18" style="animation:spin .7s linear infinite">
          <circle cx="12" cy="12" r="10" stroke-opacity=".3"/>
          <path d="M12 2a10 10 0 0110 10" stroke-linecap="round"/>
        </svg>
        Signing in...
      </span>
    </button>

    <div class="oauth-divider"><span>or</span></div>

    <a href="google-login.php<?= !empty($_GET['redirect']) ? '?redirect=' . urlencode($_GET['redirect']) : '' ?>" class="btn-google-vt" id="btnContinueGoogle">
      <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
        <path fill="#FFC107" d="M43.611 20.083H42V20H24v8h11.303C33.654 32.657 29.247 36 24 36c-6.627 0-12-5.373-12-12s5.373-12 12-12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.046 6.053 29.268 4 24 4 12.955 4 4 12.955 4 24s8.955 20 20 20 20-8.955 20-20c0-1.341-.138-2.65-.389-3.917z"/>
        <path fill="#FF3D00" d="M6.306 14.691l6.571 4.819C14.655 15.108 18.961 12 24 12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.046 6.053 29.268 4 24 4 16.318 4 9.656 8.337 6.306 14.691z"/>
        <path fill="#4CAF50" d="M24 44c5.166 0 9.86-1.977 13.409-5.192l-6.19-5.238C29.211 35.091 26.715 36 24 36c-5.225 0-9.619-3.317-11.283-7.946l-6.522 5.025C9.505 39.556 16.227 44 24 44z"/>
        <path fill="#1976D2" d="M43.611 20.083H42V20H24v8h11.303a12.04 12.04 0 01-4.087 5.571l.003-.002 6.19 5.238C36.971 39.205 44 34 44 24c0-1.341-.138-2.65-.389-3.917z"/>
      </svg>
      <span>Continue with Google</span>
    </a>
  </form>
</div>

<style>
@keyframes spin { to { transform: rotate(360deg); } }
</style>

<script>
// ── Live Greeting & Clock ──────────────────────────────────────────────────
function updateGreetingPill() {
  const el = document.getElementById('liveGreetingText');
  if (!el) return;
  const now = new Date();
  const h = now.getHours();
  const greeting = h < 12 ? 'Good Morning' : (h < 17 ? 'Good Afternoon' : 'Good Evening');
  const timeStr = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  el.textContent = `${greeting} · ${timeStr}`;
}
updateGreetingPill();
setInterval(updateGreetingPill, 30000);

// ── Role Quick-Hint Switcher ───────────────────────────────────────────────
const pillMember = document.getElementById('pillMember');
const pillAdmin = document.getElementById('pillAdmin');
const idLabel = document.getElementById('identifierLabel');
const idInput = document.getElementById('identifier');

pillMember.addEventListener('click', () => {
  pillMember.classList.add('active');
  pillAdmin.classList.remove('active');
  idLabel.textContent = 'Member ID or Email';
  idInput.placeholder = 'V2C001 or your email';
  idInput.focus();
});

pillAdmin.addEventListener('click', () => {
  pillAdmin.classList.add('active');
  pillMember.classList.remove('active');
  idLabel.textContent = 'Admin Username or Email';
  idInput.placeholder = 'admin or admin@company.com';
  idInput.focus();
});

// ── Caps Lock Detector ─────────────────────────────────────────────────────
const pwdInput = document.getElementById('password');
const capsWarning = document.getElementById('capsWarning');
['keydown', 'keyup'].forEach(evt => {
  pwdInput.addEventListener(evt, (e) => {
    if (e.getModifierState && e.getModifierState('CapsLock')) {
      capsWarning.classList.add('show');
    } else {
      capsWarning.classList.remove('show');
    }
  });
});

// ── GSAP entrance animation ────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  gsap.to('#loginCard', {
    opacity: 1,
    y: 0,
    duration: .6,
    ease: 'power3.out',
    delay: .1
  });

  // Shake card on error
  <?php if (!empty($error)): ?>
  gsap.fromTo('#loginCard',
    { x: -8 },
    { x: 0, duration: .5, ease: 'elastic.out(1, .4)' }
  );
  <?php endif; ?>
});

// ── Password visibility toggle ─────────────────────────────────────────────
document.getElementById('pwdToggle').addEventListener('click', function() {
  const input = document.getElementById('password');
  const isPassword = input.type === 'password';
  input.type = isPassword ? 'text' : 'password';
  document.getElementById('eyeIcon').innerHTML = isPassword
    ? '<path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>'
    : '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
});

// ── Loading state & friendly validation on submit ──────────────────────────
document.getElementById('loginForm').addEventListener('submit', function(e) {
  const id  = idInput.value.trim();
  const pwd = pwdInput.value;
  if (!id || !pwd) {
    e.preventDefault();
    if (!id) { idInput.focus(); } else { pwdInput.focus(); }
    gsap.fromTo('#loginCard', { x: -6 }, { x: 0, duration: .35, ease: 'elastic.out(1, .4)' });
    return;
  }
  document.getElementById('loginBtn').classList.add('loading');
});

// ── Continue with Google (passes current role hint & remember preference) ──
document.getElementById('btnContinueGoogle')?.addEventListener('click', function(e) {
  const params = new URLSearchParams();
  const currentRedirect = new URLSearchParams(window.location.search).get('redirect');
  if (currentRedirect) params.set('redirect', currentRedirect);
  params.set('role', pillAdmin.classList.contains('active') ? 'admin' : 'member');
  if (document.getElementById('remember_me')?.checked) {
    params.set('remember', '1');
  }
  this.href = 'google-login.php?' + params.toString();
});
</script>
</body>
</html>

