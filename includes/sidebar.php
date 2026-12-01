<?php
/**
 * VibeTrack – Responsive Sidebar Navigation
 * file: includes/sidebar.php
 */

$currentScript = basename($_SERVER['PHP_SELF']);
$isAdmin = isAdmin();
$activeNav = $activeNav ?? $currentScript;

$initials = '';
$words = explode(' ', trim($displayName));
foreach ($words as $w) {
    if (!empty($w)) $initials .= strtoupper($w[0]);
    if (strlen($initials) >= 2) break;
}
?>
<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
  <!-- Brand Logo -->
  <div class="sidebar-brand">
    <div class="brand-logo-wrap">
      <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="<?= APP_NAME ?>" class="brand-logo-img">
    </div>
    <div class="brand-text">
      <h4>V2C <span style="color:#84CC16;">Punch</span></h4>
      <span>Attendance System</span>
    </div>
  </div>

  <!-- Navigation Menu -->
  <div class="sidebar-menu">
    <?php if ($isAdmin): ?>
      <div class="menu-label">Main Menu</div>
      <a href="<?= BASE_URL ?>/admin/dashboard.php" class="nav-item-vt <?= ($activeNav === 'dashboard.php') ? 'active' : '' ?>">
        <i data-lucide="layout-dashboard"></i>
        <span>Dashboard</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/members.php" class="nav-item-vt <?= ($activeNav === 'members.php') ? 'active' : '' ?>">
        <i data-lucide="users"></i>
        <span>Team Members</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/attendance.php" class="nav-item-vt <?= ($activeNav === 'attendance.php') ? 'active' : '' ?>">
        <i data-lucide="calendar-check"></i>
        <span>Attendance</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/calendar.php" class="nav-item-vt <?= ($activeNav === 'calendar.php') ? 'active' : '' ?>">
        <i data-lucide="calendar-days"></i>
        <span>Attendance Calendar</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/qr-management.php" class="nav-item-vt <?= ($activeNav === 'qr-management.php') ? 'active' : '' ?>">
        <i data-lucide="qr-code"></i>
        <span>QR Management</span>
      </a>

      <div class="menu-label">Analytics & Data</div>
      <a href="<?= BASE_URL ?>/admin/reports.php" class="nav-item-vt <?= ($activeNav === 'reports.php') ? 'active' : '' ?>">
        <i data-lucide="file-bar-chart"></i>
        <span>Attendance Reports</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/excel-import.php" class="nav-item-vt <?= ($activeNav === 'excel-import.php') ? 'active' : '' ?>">
        <i data-lucide="file-spreadsheet"></i>
        <span>Excel Import</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/comments.php" class="nav-item-vt <?= ($activeNav === 'comments.php') ? 'active' : '' ?>">
        <i data-lucide="smile"></i>
        <span>Funny Comments</span>
      </a>

      <div class="menu-label">Management</div>
      <a href="<?= BASE_URL ?>/admin/location-settings.php" class="nav-item-vt <?= ($activeNav === 'location-settings.php') ? 'active' : '' ?>">
        <i data-lucide="map-pin"></i>
        <span>Office Geofencing</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/settings.php" class="nav-item-vt <?= ($activeNav === 'settings.php') ? 'active' : '' ?>">
        <i data-lucide="settings"></i>
        <span>Attendance Settings</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/holidays.php" class="nav-item-vt <?= ($activeNav === 'holidays.php') ? 'active' : '' ?>">
        <i data-lucide="calendar"></i>
        <span>Holidays</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/corrections.php" class="nav-item-vt <?= ($activeNav === 'corrections.php') ? 'active' : '' ?>">
        <i data-lucide="clipboard-edit"></i>
        <span>Correction Requests</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/devices.php" class="nav-item-vt <?= ($activeNav === 'devices.php') ? 'active' : '' ?>">
        <i data-lucide="smartphone"></i>
        <span>Device Approvals</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/activity-logs.php" class="nav-item-vt <?= ($activeNav === 'activity-logs.php') ? 'active' : '' ?>">
        <i data-lucide="activity"></i>
        <span>Activity Logs</span>
      </a>
      <a href="<?= BASE_URL ?>/admin/profile.php" class="nav-item-vt <?= ($activeNav === 'profile.php') ? 'active' : '' ?>">
        <i data-lucide="user"></i>
        <span>Profile</span>
      </a>

    <?php else: ?>
      <!-- Member Menu -->
      <div class="menu-label">Member Portal</div>
      <a href="<?= BASE_URL ?>/member/dashboard.php" class="nav-item-vt <?= ($activeNav === 'dashboard.php') ? 'active' : '' ?>">
        <i data-lucide="layout-dashboard"></i>
        <span>Dashboard</span>
      </a>
      <a href="<?= BASE_URL ?>/member/scan.php" class="nav-item-vt <?= ($activeNav === 'scan.php') ? 'active' : '' ?>">
        <i data-lucide="qr-code"></i>
        <span>Scan QR</span>
        <span class="badge ms-auto badge-scan-pill">SCAN</span>
      </a>
      <a href="<?= BASE_URL ?>/member/attendance.php" class="nav-item-vt <?= ($activeNav === 'attendance.php') ? 'active' : '' ?>">
        <i data-lucide="clock"></i>
        <span>My Attendance</span>
      </a>
      <a href="<?= BASE_URL ?>/member/calendar.php" class="nav-item-vt <?= ($activeNav === 'calendar.php') ? 'active' : '' ?>">
        <i data-lucide="calendar-days"></i>
        <span>Attendance Calendar</span>
      </a>
      <a href="<?= BASE_URL ?>/member/reports.php" class="nav-item-vt <?= ($activeNav === 'reports.php') ? 'active' : '' ?>">
        <i data-lucide="bar-chart-3"></i>
        <span>My Reports</span>
      </a>
      <a href="<?= BASE_URL ?>/member/corrections.php" class="nav-item-vt <?= ($activeNav === 'corrections.php') ? 'active' : '' ?>">
        <i data-lucide="file-edit"></i>
        <span>Correction Requests</span>
      </a>
      <a href="<?= BASE_URL ?>/member/devices.php" class="nav-item-vt <?= ($activeNav === 'devices.php') ? 'active' : '' ?>">
        <i data-lucide="smartphone"></i>
        <span>Registered Devices</span>
      </a>
      <a href="<?= BASE_URL ?>/member/profile.php" class="nav-item-vt <?= ($activeNav === 'profile.php') ? 'active' : '' ?>">
        <i data-lucide="user"></i>
        <span>My Profile</span>
      </a>
    <?php endif; ?>

    <a href="<?= BASE_URL ?>/logout.php" class="nav-item-vt text-danger mt-3">
      <i data-lucide="log-out"></i>
      <span>Logout</span>
    </a>
  </div>

  <!-- Sidebar User Profile Footer -->
  <div class="sidebar-footer">
    <div class="d-flex align-items-center">
      <div class="user-avatar"><?= $initials ?: 'U' ?></div>
      <div class="user-info">
        <div class="user-name"><?= htmlspecialchars($displayName) ?></div>
        <div class="user-role"><?= $isAdmin ? 'Administrator' : ($_SESSION['member_id'] ?? 'Member') ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>/logout.php" title="Logout" style="color: var(--text-muted);">
      <i data-lucide="power" style="width: 16px; height: 16px;"></i>
    </a>
  </div>
</aside>

<!-- Main Wrapper Begin -->
<div class="main-content">
  <!-- Topbar -->
  <header class="topbar">
    <div class="d-flex align-items-center gap-2 gap-sm-3 min-w-0 flex-grow-1">
      <button class="btn btn-sm d-lg-none p-1 border-0 flex-shrink-0" id="sidebarToggle" aria-label="Toggle navigation">
        <i data-lucide="menu" style="width: 24px; height: 24px;"></i>
      </button>
      <h5 class="m-0 d-none d-sm-block text-truncate"><?= htmlspecialchars($pageTitle) ?></h5>
    </div>

    <div class="d-flex align-items-center gap-2 gap-sm-3 flex-shrink-0">
      <!-- Live Clock Display -->
      <div class="topbar-clock-pill d-flex align-items-center gap-2 bg-light px-2 px-sm-3 py-1 rounded-pill border flex-shrink-0">
        <span class="pulse-indicator"></span>
        <span id="liveClock" class="fw-semibold text-secondary" style="font-size: 0.85rem; font-family: monospace;">--:--:--</span>
      </div>

      <?php if (!$isAdmin): ?>
        <a href="<?= BASE_URL ?>/member/scan.php" class="btn btn-sm btn-lime-vt topbar-action-btn flex-shrink-0 text-nowrap">
          <i data-lucide="camera" style="width: 16px; height: 16px;"></i>
          <span>Scan QR</span>
        </a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/admin/qr-management.php" class="btn btn-sm btn-primary-vt topbar-action-btn flex-shrink-0 text-nowrap">
          <i data-lucide="qr-code" style="width: 16px; height: 16px;"></i>
          <span>Show QR</span>
        </a>
      <?php endif; ?>
    </div>
  </header>

  <main class="page-body">

