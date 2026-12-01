<?php
/**
 * V2C LogIn — Excel Import API
 * file: api/excel-import.php
 *
 * Supports:
 * - Monthly Attendance Matrix Import (S.No, Name, YYYY-MM-01..31 with P/A/H)
 * - Bulk Member Registration Import
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/ExcelImporter.php';

requireAdmin();

$action = $_GET['action'] ?? '';

// Download Templates
if ($action === 'template') {
    $db = getDB();
    $rows = isset($_GET['rows']) && $_GET['rows'] !== '' ? (int) $_GET['rows'] : 10;
    $autoIds = !isset($_GET['auto_ids']) || $_GET['auto_ids'] === '1';
    ExcelImporter::downloadMemberTemplate($db, $rows, $autoIds);
    exit;
}

if ($action === 'template_matrix') {
    $db = getDB();
    $startDate = $_GET['start_date'] ?? null;
    $days = isset($_GET['days']) && $_GET['days'] !== '' ? (int) $_GET['days'] : null;
    ExcelImporter::downloadMonthlyMatrixTemplate($db, $startDate, $days);
    exit;
}

// Process Upload
csrfVerify();

if (!isset($_FILES['excel_file']) || empty($_FILES['excel_file']['tmp_name'])) {
    $errCode = $_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    $errMessages = [
        UPLOAD_ERR_INI_SIZE   => 'File exceeds upload_max_filesize limit in php.ini.',
        UPLOAD_ERR_FORM_SIZE  => 'File exceeds MAX_FILE_SIZE limit in the upload form.',
        UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded. Please try again.',
        UPLOAD_ERR_NO_FILE    => 'Please select an Excel or CSV file to upload.',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload directory on server.',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write upload file to server disk.',
        UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.'
    ];
    jsonResponse(false, $errMessages[$errCode] ?? 'Upload failed (Error Code: ' . $errCode . ').');
}

$file = $_FILES['excel_file'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($ext, ALLOWED_EXCEL_TYPES, true)) {
    jsonResponse(false, 'Invalid file type. Only .xlsx, .xls, and .csv files are supported.');
}

if ($file['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
    jsonResponse(false, 'File size exceeds the 10MB limit.');
}

$db = getDB();
$adminId = (int) $_SESSION['user_id'];
$importType = clean($_POST['import_type'] ?? 'auto');

// Ensure upload directory exists
$targetDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, UPLOADS_PATH), DIRECTORY_SEPARATOR);
if (!is_dir($targetDir)) {
    @mkdir($targetDir, 0777, true);
}

// Save file temporarily with multi-layer fallback for Windows file locks & permissions
$targetName = 'import_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$targetPath = $targetDir . DIRECTORY_SEPARATOR . $targetName;
$saved = false;

if (is_uploaded_file($file['tmp_name'])) {
    $saved = @move_uploaded_file($file['tmp_name'], $targetPath);
}

// Fallback 1: Windows file lock / antivirus scan delay retry
if (!$saved && is_uploaded_file($file['tmp_name'])) {
    usleep(150000); // 150ms delay
    $saved = @move_uploaded_file($file['tmp_name'], $targetPath);
}

// Fallback 2: Direct copy if move_uploaded_file failed
if (!$saved && file_exists($file['tmp_name'])) {
    if (@copy($file['tmp_name'], $targetPath)) {
        $saved = true;
        @unlink($file['tmp_name']);
    }
}

// Fallback 3: System temp directory if uploads/imports is blocked
if (!$saved && file_exists($file['tmp_name'])) {
    $fallbackPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $targetName;
    if (@copy($file['tmp_name'], $fallbackPath) || @move_uploaded_file($file['tmp_name'], $fallbackPath)) {
        $targetPath = $fallbackPath;
        $saved = true;
    }
}

if (!$saved) {
    $lastErr = error_get_last();
    $details = !empty($lastErr['message']) ? ': ' . $lastErr['message'] : '';
    error_log("Failed to save uploaded Excel file" . $details);
    jsonResponse(false, 'Failed to save uploaded file on server' . $details);
}

// Detect format if 'auto'
$isMatrix = ($importType === 'matrix');
if (!$isMatrix) {
    try {
        $sampleSpreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($targetPath);
        $firstRow = $sampleSpreadsheet->getActiveSheet()->toArray(null, true, false, false)[0] ?? [];
        $col0 = strtolower(trim((string)($firstRow[0] ?? '')));
        $col1 = strtolower(trim((string)($firstRow[1] ?? '')));
        $col2 = $firstRow[2] ?? '';
        $col3 = $firstRow[3] ?? '';

        $hasSNo = in_array($col0, ['s.no', 'sno', 'sl no', 'sl.no', 's no'], true);
        $hasMemberIdCol = in_array($col1, ['member id', 'member_id', 'memberid', 'id', 'code'], true);
        $hasDateInCol2 = ExcelImporter::parseFlexibleDate($col2) !== null;
        $hasDateInCol3 = ExcelImporter::parseFlexibleDate($col3) !== null;

        if ($hasSNo && (($hasMemberIdCol && $hasDateInCol3) || (!$hasMemberIdCol && $hasDateInCol2))) {
            $isMatrix = true;
        }
    } catch (Throwable $e) {}
}

if ($isMatrix) {
    $result = ExcelImporter::importMonthlyAttendanceMatrix($db, $targetPath, $adminId);
    if ($result['success']) {
        jsonResponse(true, $result['message'], $result);
    } else {
        jsonResponse(false, $result['message'], $result, 400);
    }
} else {
    $result = ExcelImporter::importMembers($db, $targetPath, $adminId);
    if ($result['success']) {
        jsonResponse(true, "Successfully imported {$result['imported']} members!", $result);
    } else {
        jsonResponse(false, $result['message'], $result, 400);
    }
}
