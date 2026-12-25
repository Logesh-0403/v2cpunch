<?php
/**
 * Holiday Management removed — redirect to Admin Dashboard.
 * file: admin/holidays.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();
redirect(BASE_URL . '/admin/dashboard.php');
