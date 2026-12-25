<?php
/**
 * VibeTrack – Funny Comments Bulk Excel Import API
 * file: api/comments-import.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/CommentEngine.php';
require_once dirname(__DIR__) . '/includes/ExcelImporter.php';

requireAdmin();

$action = $_GET['action'] ?? '';

// Download Comments Excel Template
if ($action === 'template') {
    ExcelImporter::downloadCommentsTemplate();
    exit;
}

// Process Upload
csrfVerify();

if (empty($_FILES['excel_file']['tmp_name'])) {
    jsonResponse(false, 'Please select an Excel or CSV file to upload.');
}

$file = $_FILES['excel_file'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($ext, ALLOWED_EXCEL_TYPES, true)) {
    jsonResponse(false, 'Invalid file format. Only .xlsx, .xls, and .csv files are supported.');
}

if ($file['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
    jsonResponse(false, 'File size exceeds maximum allowed 10MB.');
}

$db = getDB();
$adminId = (int) $_SESSION['user_id'];

$targetDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, UPLOADS_PATH), DIRECTORY_SEPARATOR);
if (!is_dir($targetDir)) {
    @mkdir($targetDir, 0777, true);
}

$targetName = 'comments_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$targetPath = $targetDir . DIRECTORY_SEPARATOR . $targetName;
$saved = false;

if (is_uploaded_file($file['tmp_name'])) {
    $saved = @move_uploaded_file($file['tmp_name'], $targetPath);
}
if (!$saved && is_uploaded_file($file['tmp_name'])) {
    usleep(150000);
    $saved = @move_uploaded_file($file['tmp_name'], $targetPath);
}
if (!$saved && file_exists($file['tmp_name'])) {
    if (@copy($file['tmp_name'], $targetPath)) {
        $saved = true;
        @unlink($file['tmp_name']);
    }
}
if (!$saved && file_exists($file['tmp_name'])) {
    $fallbackPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $targetName;
    if (@copy($file['tmp_name'], $fallbackPath) || @move_uploaded_file($file['tmp_name'], $fallbackPath)) {
        $targetPath = $fallbackPath;
        $saved = true;
    }
}

if (!$saved) {
    jsonResponse(false, 'Failed to save uploaded file on server.');
}

$result = ExcelImporter::importComments($db, $targetPath, $adminId);

if ($result['success']) {
    jsonResponse(true, "Successfully imported {$result['imported']} funny comments!", $result);
} else {
    jsonResponse(false, $result['message'], $result, 400);
}

