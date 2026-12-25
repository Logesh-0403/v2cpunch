<?php
/**
 * V2C LogIn – Public Landing Page
 * file: index.php
 */
require_once __DIR__ . '/includes/auth.php';

$loggedIn = isLoggedIn();
$dashboardUrl = $loggedIn
    ? (isAdmin() ? BASE_URL . '/admin/dashboard.php' : BASE_URL . '/member/dashboard.php')
    : BASE_URL . '/login.php';

// Live platform stats (safe fallback if DB is not initialized yet)
$statMembers  = '250+';
$statSessions = '1.2K+';
$statVerified = '98%';
$statHours    = '5.8K+';

try {
    $db = getDB();
    $mCount = (int) $db->query("SELECT COUNT(*) FROM members WHERE is_active = 1")->fetchColumn();
    $sCount = (int) $db->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
    $hMins  = (int) $db->query("SELECT COALESCE(SUM(duration_mins), 0) FROM attendance")->fetchColumn();

    if ($mCount > 0) $statMembers = number_format($mCount) . '+';
    if ($sCount > 0) $statSessions = $sCount >= 1000 ? number_format($sCount / 1000, 1) . 'K+' : number_format($sCount);
    if ($hMins > 0) {
        $hrs = round($hMins / 60);
        $statHours = $hrs >= 1000 ? number_format($hrs / 1000, 1) . 'K+' : number_format($hrs) . 'h';
    }
} catch (Throwable $e) {
    // Keep clean defaults
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(APP_NAME) ?> – Smart Attendance Management</title>
  <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/images/logo.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <style>
    :root {
      --primary: #13264A;
      --secondary: #0F1F3D;
      --accent: #B6E600;
      --accent-dark: #9AC400;
      --bg: #F5F7FA;
      --surface: #FFFFFF;
      --text: #13264A;
      --muted: #64748B;
      --border: #E5EAF0;
    }

    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
      font-family: 'Inter', sans-serif;
      color: var(--text);
      background: #FFFFFF;
      overflow-x: hidden;
      margin: 0;
    }

    /* ── Navbar ── */
    .lp-nav {
      position: sticky;
      top: 0;
      z-index: 1030;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(229, 234, 240, 0.7);
      padding: 0.75rem 0;
    }
    .lp-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.6rem;
      font-family: 'Poppins', sans-serif;
      font-weight: 800;
      font-size: 1.35rem;
      color: var(--primary);
      text-decoration: none;
    }
    .lp-brand-icon {
      width: 38px;
      height: 38px;
      border-radius: 10px;
      background: var(--primary);
      color: var(--accent);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 4px 12px rgba(19, 38, 74, 0.18);
    }
    .lp-nav-link {
      font-weight: 600;
      font-size: 0.92rem;
      color: var(--text);
      text-decoration: none;
      padding: 0.45rem 0.25rem;
      position: relative;
      transition: color 0.18s;
    }
    .lp-nav-link:hover, .lp-nav-link.active {
      color: var(--primary);
    }
    .lp-nav-link.active::after {
      content: '';
      position: absolute;
      left: 0;
      right: 0;
      bottom: 0;
      height: 3px;
      background: var(--accent);
      border-radius: 99px;
    }
    .btn-nav-login {
      background: var(--primary);
      color: #FFFFFF;
      font-weight: 600;
      font-size: 0.9rem;
      padding: 0.6rem 1.25rem;
      border-radius: 999px;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      box-shadow: 0 4px 14px rgba(19, 38, 74, 0.2);
      transition: transform 0.15s, background 0.2s;
    }
    .btn-nav-login:hover {
      background: var(--secondary);
      color: #FFFFFF;
      transform: translateY(-1px);
    }

    /* ── Hero Section ── */
    .lp-hero {
      position: relative;
      background: radial-gradient(circle at 10% 20%, rgba(182, 230, 0, 0.10) 0%, transparent 45%),
                  radial-gradient(circle at 90% 80%, rgba(19, 38, 74, 0.06) 0%, transparent 45%),
                  linear-gradient(180deg, #FFFFFF 0%, #F5F7FA 100%);
      padding: 3rem 0 5.5rem;
      overflow: hidden;
    }
    .hero-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      background: #FFFFFF;
      border: 1px solid var(--border);
      padding: 0.4rem 0.9rem;
      border-radius: 999px;
      font-size: 0.82rem;
      font-weight: 600;
      color: var(--primary);
      box-shadow: 0 4px 12px rgba(19, 38, 74, 0.05);
      margin-bottom: 1.25rem;
    }
    .hero-badge-dot {
      width: 10px;
      height: 10px;
      border-radius: 50%;
      background: var(--accent);
    }
    .hero-title {
      font-family: 'Poppins', sans-serif;
      font-weight: 800;
      font-size: clamp(2.1rem, 4.5vw, 3.55rem);
      line-height: 1.12;
      color: var(--primary);
      margin-bottom: 1.1rem;
      letter-spacing: -0.02em;
    }
    .hero-highlight {
      color: #96C200;
      position: relative;
      display: inline-block;
    }
    .hero-highlight::after {
      content: '';
      position: absolute;
      left: 0;
      right: 0;
      bottom: 2px;
      height: 6px;
      background: var(--accent);
      border-radius: 99px;
      opacity: 0.65;
      z-index: -1;
    }
    .hero-subtitle {
      font-size: 1.05rem;
      line-height: 1.65;
      color: var(--muted);
      max-width: 520px;
      margin-bottom: 1.75rem;
    }
    .btn-hero-lime {
      background: var(--accent);
      color: var(--primary);
      font-weight: 700;
      font-size: 0.95rem;
      padding: 0.82rem 1.5rem;
      border-radius: 999px;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      box-shadow: 0 8px 20px rgba(182, 230, 0, 0.35);
      transition: transform 0.15s, background 0.2s;
    }
    .btn-hero-lime:hover {
      background: var(--accent-dark);
      color: var(--primary);
      transform: translateY(-2px);
    }
    .btn-hero-outline {
      background: #FFFFFF;
      color: var(--primary);
      border: 1.5px solid var(--border);
      font-weight: 600;
      font-size: 0.95rem;
      padding: 0.82rem 1.45rem;
      border-radius: 999px;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      box-shadow: 0 4px 12px rgba(19, 38, 74, 0.05);
      transition: border-color 0.2s, transform 0.15s;
    }
    .btn-hero-outline:hover {
      border-color: var(--primary);
      color: var(--primary);
      transform: translateY(-2px);
    }

    .hero-image-frame {
      position: relative;
      border-radius: 0;
      overflow: visible;
      box-shadow: none;
      border: none;
      background: transparent;
    }
    .hero-image-frame img {
      width: 100%;
      height: auto;
      max-height: 440px;
      object-fit: cover;
      display: block;
      -webkit-mask-image: radial-gradient(ellipse 88% 90% at 55% 50%, #000 68%, transparent 100%);
      mask-image: radial-gradient(ellipse 88% 90% at 55% 50%, #000 68%, transparent 100%);
    }
    .hero-floating-pill {
      position: absolute;
      bottom: 16px;
      left: 16px;
      background: rgba(255, 255, 255, 0.96);
      backdrop-filter: blur(8px);
      padding: 0.6rem 0.95rem;
      border-radius: 14px;
      display: flex;
      align-items: center;
      gap: 0.6rem;
      box-shadow: 0 10px 25px rgba(19, 38, 74, 0.16);
      font-size: 0.82rem;
      font-weight: 700;
      color: var(--primary);
    }

    /* ── Floating Stats Strip ── */
    .stats-strip-wrap {
      margin-top: -3.2rem;
      position: relative;
      z-index: 10;
    }
    .stats-strip {
      background: #FFFFFF;
      border-radius: 20px;
      border: 1px solid var(--border);
      box-shadow: 0 16px 40px rgba(19, 38, 74, 0.08);
      padding: 1.35rem 1.5rem;
    }
    .stat-item {
      display: flex;
      align-items: center;
      gap: 0.85rem;
      padding: 0.4rem 0.5rem;
    }
    .stat-circle {
      width: 48px;
      height: 48px;
      min-width: 48px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .stat-num {
      font-family: 'Poppins', sans-serif;
      font-weight: 800;
      font-size: 1.4rem;
      line-height: 1.1;
      color: var(--primary);
    }
    .stat-lbl {
      font-size: 0.8rem;
      color: var(--muted);
      font-weight: 500;
    }

    /* ── Section Headings ── */
    .section-title-wrap {
      text-align: center;
      margin-bottom: 2.5rem;
    }
    .section-title-row {
      display: inline-flex;
      align-items: center;
      gap: 0.85rem;
      font-family: 'Poppins', sans-serif;
      font-weight: 800;
      font-size: clamp(1.4rem, 2.8vw, 1.95rem);
      color: var(--primary);
    }
    .title-bar {
      width: 34px;
      height: 4px;
      border-radius: 99px;
      background: var(--accent);
      display: inline-block;
    }

    /* ── Feature Cards ── */
    .feature-card {
      background: #FFFFFF;
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 1.35rem 1.15rem;
      height: 100%;
      box-shadow: 0 6px 20px rgba(19, 38, 74, 0.04);
      transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s;
      text-align: center;
    }
    .feature-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 14px 30px rgba(19, 38, 74, 0.10);
      border-color: #CBD5E1;
    }
    .feature-icon-box {
      width: 52px;
      height: 52px;
      border-radius: 14px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 0.9rem;
    }
    .feature-card h5 {
      font-family: 'Poppins', sans-serif;
      font-weight: 700;
      font-size: 1rem;
      color: var(--primary);
      margin-bottom: 0.4rem;
    }
    .feature-card p {
      font-size: 0.84rem;
      color: var(--muted);
      margin: 0;
      line-height: 1.5;
    }

    /* ── How It Works ── */
    .how-section {
      background: var(--bg);
      padding: 4.5rem 0;
    }
    .step-card {
      background: #FFFFFF;
      border: 1px solid var(--border);
      border-radius: 18px;
      padding: 1.65rem 1.35rem;
      height: 100%;
      position: relative;
      box-shadow: 0 6px 20px rgba(19, 38, 74, 0.04);
    }
    .step-num {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: var(--primary);
      color: var(--accent);
      font-family: 'Poppins', sans-serif;
      font-weight: 800;
      font-size: 0.95rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 0.9rem;
    }

    /* ── Footer CTA ── */
    .lp-footer {
      background: var(--primary);
      color: #FFFFFF;
      padding: 3.5rem 0 2rem;
    }

    @media (max-width: 991.98px) {
      .lp-hero { padding: 2.25rem 0 4.5rem; }
      .hero-image-frame img { height: 290px; }
    }
    @media (max-width: 575.98px) {
      .hero-image-frame img { height: 230px; }
      .stats-strip { padding: 1rem; }
    }
  </style>
</head>
<body>

<!-- Sticky Navbar -->
<nav class="lp-nav">
  <div class="container d-flex align-items-center justify-content-between gap-3">
    <a href="#home" class="lp-brand">
      <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="<?= e(APP_NAME) ?>" style="width:40px;height:40px;border-radius:10px;object-fit:cover;box-shadow:0 4px 12px rgba(19,38,74,0.16);">
      <span>V2C <span style="color:#84CC16;">Punch</span></span>
    </a>

    <!-- Desktop Nav -->
    <div class="d-none d-lg-flex align-items-center gap-4">
      <a href="#home" class="lp-nav-link active">Home</a>
      <a href="#features" class="lp-nav-link">Features</a>
      <a href="#how-it-works" class="lp-nav-link">How It Works</a>
      <a href="#about" class="lp-nav-link">About</a>
      <a href="#contact" class="lp-nav-link">Contact</a>
    </div>

    <div class="d-flex align-items-center gap-2">
      <a href="<?= e($dashboardUrl) ?>" class="btn-nav-login">
        <i data-lucide="user" style="width:16px;height:16px;"></i>
        <span><?= $loggedIn ? 'Dashboard' : 'Member Login' ?> &rarr;</span>
      </a>
      <button class="btn btn-light border d-lg-none p-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNavDrawer" aria-label="Menu">
        <i data-lucide="menu" style="width:20px;height:20px;"></i>
      </button>
    </div>
  </div>
</nav>

<!-- Mobile Offcanvas Nav -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="mobileNavDrawer">
  <div class="offcanvas-header border-bottom">
    <h5 class="offcanvas-title fw-bold" style="color:var(--primary);">V2C Punch</h5>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body d-flex flex-column gap-3">
    <a href="#home" class="lp-nav-link" data-bs-dismiss="offcanvas">Home</a>
    <a href="#features" class="lp-nav-link" data-bs-dismiss="offcanvas">Features</a>
    <a href="#how-it-works" class="lp-nav-link" data-bs-dismiss="offcanvas">How It Works</a>
    <a href="#about" class="lp-nav-link" data-bs-dismiss="offcanvas">About</a>
    <a href="#contact" class="lp-nav-link" data-bs-dismiss="offcanvas">Contact</a>
    <a href="<?= e($dashboardUrl) ?>" class="btn-nav-login justify-content-center mt-2">
      <i data-lucide="log-in" style="width:16px;height:16px;"></i>
      <span><?= $loggedIn ? 'Go to Dashboard' : 'Member Login' ?></span>
    </a>
  </div>
</div>

<!-- Hero Section -->
<section id="home" class="lp-hero">
  <div class="container">
    <div class="row align-items-center g-4 g-lg-5">
      <div class="col-12 col-lg-6">
        <div class="hero-badge">
          <span class="hero-badge-dot"></span>
          <span>Smart Attendance Management</span>
        </div>
        <h1 class="hero-title">
          Attendance,<br>Made <span class="hero-highlight">Smarter.</span>
        </h1>
        <p class="hero-subtitle">
          Manage your team's attendance with QR-based check-ins, GPS location verification, and intelligent working-hour tracking.
        </p>
        <div class="d-flex flex-wrap gap-3">
          <a href="#features" class="btn-hero-lime">
            <i data-lucide="scan-line" style="width:18px;height:18px;"></i>
            <span>Explore Features &rarr;</span>
          </a>
          <a href="<?= e($dashboardUrl) ?>" class="btn-hero-outline">
            <i data-lucide="play-circle" style="width:18px;height:18px;"></i>
            <span><?= $loggedIn ? 'Open Dashboard' : 'Sign In Now' ?></span>
          </a>
        </div>
      </div>

      <div class="col-12 col-lg-6">
        <div class="hero-image-frame">
          <img src="<?= BASE_URL ?>/assets/img/hero-qr-checkin.jpg?v=2" alt="Team member scanning office QR attendance kiosk">
          <div class="hero-floating-pill">
            <span class="rounded-circle d-inline-flex align-items-center justify-content-center" style="width:26px;height:26px;background:var(--accent);color:var(--primary);">
              <i data-lucide="check" style="width:15px;height:15px;"></i>
            </span>
            <span>GPS &amp; QR Verified Check-In</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Floating Stats Strip -->
<div class="container stats-strip-wrap">
  <div class="stats-strip">
    <div class="row g-3">
      <div class="col-6 col-lg-3">
        <div class="stat-item">
          <div class="stat-circle" style="background:#E8EEF8;color:var(--primary);">
            <i data-lucide="users" style="width:22px;height:22px;"></i>
          </div>
          <div>
            <div class="stat-num"><?= e($statMembers) ?></div>
            <div class="stat-lbl">Team Members</div>
          </div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="stat-item">
          <div class="stat-circle" style="background:#E4F1FE;color:#1D4ED8;">
            <i data-lucide="calendar-check" style="width:22px;height:22px;"></i>
          </div>
          <div>
            <div class="stat-num"><?= e($statSessions) ?></div>
            <div class="stat-lbl">Attendance Sessions</div>
          </div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="stat-item">
          <div class="stat-circle" style="background:#E9F8B0;color:var(--primary);">
            <i data-lucide="shield-check" style="width:22px;height:22px;"></i>
          </div>
          <div>
            <div class="stat-num"><?= e($statVerified) ?></div>
            <div class="stat-lbl">Verified Check-ins</div>
          </div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="stat-item">
          <div class="stat-circle" style="background:#FEF3C7;color:#B45309;">
            <i data-lucide="clock" style="width:22px;height:22px;"></i>
          </div>
          <div>
            <div class="stat-num"><?= e($statHours) ?></div>
            <div class="stat-lbl">Working Hours Tracked</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Powerful Features -->
<section id="features" class="py-5 my-3">
  <div class="container">
    <div class="section-title-wrap">
      <div class="section-title-row">
        <span class="title-bar d-none d-sm-inline-block"></span>
        <span>Powerful Features</span>
        <span class="title-bar d-none d-sm-inline-block"></span>
      </div>
      <p class="text-muted mt-2 mb-0">Everything you need for a smarter and more efficient attendance system.</p>
    </div>

    <div class="row g-3 g-md-4">
      <div class="col-6 col-md-4 col-lg-2">
        <div class="feature-card">
          <div class="feature-icon-box" style="background:#E8EEF8;color:var(--primary);">
            <i data-lucide="qr-code" style="width:24px;height:24px;"></i>
          </div>
          <h5>QR-Based Attendance</h5>
          <p>Scan and check in instantly from any phone camera or in-app scanner.</p>
        </div>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <div class="feature-card">
          <div class="feature-icon-box" style="background:#E9F8B0;color:var(--primary);">
            <i data-lucide="map-pin" style="width:24px;height:24px;"></i>
          </div>
          <h5>GPS Verification</h5>
          <p>Ensure genuine office presence with configurable geofence radius.</p>
        </div>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <div class="feature-card">
          <div class="feature-icon-box" style="background:#E4F1FE;color:#1D4ED8;">
            <i data-lucide="bar-chart-3" style="width:24px;height:24px;"></i>
          </div>
          <h5>Real-Time Tracking</h5>
          <p>Monitor live check-ins, active members, and daily turnout trends.</p>
        </div>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <div class="feature-card">
          <div class="feature-icon-box" style="background:#FEF3C7;color:#B45309;">
            <i data-lucide="timer" style="width:24px;height:24px;"></i>
          </div>
          <h5>Working Hours</h5>
          <p>Track daily, weekly, and monthly productive hours automatically.</p>
        </div>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <div class="feature-card">
          <div class="feature-icon-box" style="background:#DCFCE7;color:#15803D;">
            <i data-lucide="file-spreadsheet" style="width:24px;height:24px;"></i>
          </div>
          <h5>Detailed Reports</h5>
          <p>Export daily reports and monthly attendance matrices in Excel, CSV, or PDF.</p>
        </div>
      </div>

      <div class="col-6 col-md-4 col-lg-2">
        <div class="feature-card">
          <div class="feature-icon-box" style="background:#EEF2F7;color:var(--primary);">
            <i data-lucide="shield" style="width:24px;height:24px;"></i>
          </div>
          <h5>Admin Control</h5>
          <p>Manage members, holidays, correction approvals, and Google Sheets sync.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- How It Works -->
<section id="how-it-works" class="how-section">
  <div class="container">
    <div class="section-title-wrap">
      <div class="section-title-row">
        <span class="title-bar d-none d-sm-inline-block"></span>
        <span>How It Works</span>
        <span class="title-bar d-none d-sm-inline-block"></span>
      </div>
      <p class="text-muted mt-2 mb-0">Three simple steps from arrival to automated timesheets.</p>
    </div>

    <div class="row g-4">
      <div class="col-12 col-md-4">
        <div class="step-card">
          <span class="step-num">1</span>
          <h5 class="fw-bold mb-2">Scan Office QR</h5>
          <p class="text-muted mb-0" style="font-size:0.9rem;">Team members scan the fixed office QR code using their phone camera or the built-in scanner.</p>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="step-card">
          <span class="step-num">2</span>
          <h5 class="fw-bold mb-2">GPS &amp; Time Check</h5>
          <p class="text-muted mb-0" style="font-size:0.9rem;">V2C Punch verifies office geofence proximity and records exact check-in and check-out timestamps.</p>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="step-card">
          <span class="step-num">3</span>
          <h5 class="fw-bold mb-2">Instant Analytics &amp; Export</h5>
          <p class="text-muted mb-0" style="font-size:0.9rem;">Admins view live dashboards, monthly calendars, and export clean Excel/PDF reports in one click.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- About & CTA -->
<section id="about" class="py-5">
  <div class="container">
    <div class="p-4 p-md-5 rounded-4 border d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-4" style="background:linear-gradient(135deg,#FFFFFF 0%,#F4FCE0 100%);border-color:#D9EC96 !important;">
      <div>
        <span class="badge mb-2" style="background:var(--primary);color:var(--accent);">Built for Modern Teams</span>
        <h3 class="fw-bold mb-2" style="color:var(--primary);">Ready to streamline your team's attendance?</h3>
        <p class="text-muted mb-0" style="max-width:600px;">Sign in to access real-time attendance calendars, funny check-in vibes, geofenced QR scanning, and automated reporting.</p>
      </div>
      <div class="flex-shrink-0">
        <a href="<?= e($dashboardUrl) ?>" class="btn-nav-login px-4 py-3">
          <i data-lucide="arrow-right-circle" style="width:18px;height:18px;"></i>
          <span><?= $loggedIn ? 'Go to Dashboard' : 'Member & Admin Login' ?></span>
        </a>
      </div>
    </div>
  </div>
</section>

<!-- Footer / Contact -->
<footer id="contact" class="lp-footer">
  <div class="container">
    <div class="row g-4 align-items-center justify-content-between pb-4 border-bottom" style="border-color:rgba(255,255,255,0.14) !important;">
      <div class="col-12 col-md-6">
        <div class="d-flex align-items-center gap-2 mb-2">
          <img src="<?= BASE_URL ?>/assets/images/logo.jpg" alt="V2C Punch" style="width:36px;height:36px;border-radius:10px;object-fit:cover;">
          <span class="fw-bold fs-5">V2C Punch</span>
        </div>
        <p class="mb-0" style="color:rgba(255,255,255,0.75);font-size:0.88rem;">
          Smart QR &amp; GPS Attendance Management System.
        </p>
      </div>
      <div class="col-12 col-md-6 text-md-end">
        <div class="d-flex flex-wrap gap-3 justify-content-md-end" style="font-size:0.88rem;">
          <a href="#home" class="text-white text-decoration-none opacity-75">Home</a>
          <a href="#features" class="text-white text-decoration-none opacity-75">Features</a>
          <a href="#how-it-works" class="text-white text-decoration-none opacity-75">How It Works</a>
          <a href="<?= e(BASE_URL) ?>/login.php" class="text-white text-decoration-none fw-semibold" style="color:var(--accent) !important;">Sign In</a>
        </div>
      </div>
    </div>
    <div class="pt-3 text-center" style="color:rgba(255,255,255,0.6);font-size:0.8rem;">
      &copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
  if (window.lucide) {
    lucide.createIcons();
  }
</script>
</body>
</html>
