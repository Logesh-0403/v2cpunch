<?php
/**
 * VibeTrack – General Helper Functions
 * file: includes/functions.php
 *
 * Pure utility functions used across the entire application.
 * No side effects — no DB calls, no session reads here.
 */

// ── Timezone & Time ───────────────────────────────────────────────────────────

/**
 * Convert a UTC datetime string to IST (Asia/Kolkata) for display.
 * Returns formatted string using the given format.
 */
function toIST(?string $utcDatetime, string $format = 'Y-m-d H:i:s'): string
{
    if (empty($utcDatetime) || $utcDatetime === '0000-00-00 00:00:00') {
        return '—';
    }
    try {
        $dt = new DateTime($utcDatetime, new DateTimeZone('UTC'));
        $dt->setTimezone(new DateTimeZone(APP_TIMEZONE));
        return $dt->format($format);
    } catch (Exception $e) {
        return '—';
    }
}

/**
 * Convert an IST (Asia/Kolkata) datetime string to UTC for DB storage.
 */
function toUTC(?string $istDatetime): ?string
{
    if (empty($istDatetime) || $istDatetime === '0000-00-00 00:00:00') {
        return null;
    }
    try {
        $dt = new DateTime($istDatetime, new DateTimeZone(APP_TIMEZONE));
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Return current UTC datetime string for DB insertion.
 */
function nowUTC(): string
{
    return gmdate('Y-m-d H:i:s');
}

/**
 * Return current IST date string (Y-m-d) for session_date column.
 */
function todayIST(): string
{
    $dt = new DateTime('now', new DateTimeZone(APP_TIMEZONE));
    return $dt->format('Y-m-d');
}

/**
 * Format duration in minutes to human-readable string.
 * e.g. 150 → "2h 30m"
 */
function formatDuration(?int $minutes): string
{
    if ($minutes === null || $minutes < 0) return '—';
    if ($minutes === 0) return '0m';
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return ($h > 0 ? "{$h}h " : '') . ($m > 0 ? "{$m}m" : '');
}

/**
 * Calculate minutes between two UTC datetime strings.
 * Returns null if either is empty.
 */
function minutesBetween(?string $start, ?string $end): ?int
{
    if (empty($start) || empty($end)) return null;
    try {
        $s = new DateTime($start, new DateTimeZone('UTC'));
        $e = new DateTime($end, new DateTimeZone('UTC'));
        $diff = $e->getTimestamp() - $s->getTimestamp();
        return max(0, intdiv($diff, 60));
    } catch (Exception $e) {
        return null;
    }
}

// ── String Helpers ────────────────────────────────────────────────────────────

/**
 * Safely escape HTML for output.
 */
function e(string $str): string
{
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sanitize a string: trim + strip tags.
 */
function clean(?string $value): string
{
    return trim(strip_tags((string)($value ?? '')));
}

/**
 * Generate the next Member ID in sequence.
 * Reads max existing member_id from DB and increments.
 */
function generateMemberId(PDO $db): string
{
    $prefix  = MEMBER_ID_PREFIX;
    $padding = MEMBER_ID_PADDING;
    $stmt = $db->prepare(
        "SELECT member_id FROM members WHERE member_id LIKE ? ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    if ($last) {
        $num = (int) substr($last, strlen($prefix));
        $num++;
    } else {
        $num = 1;
    }
    return $prefix . str_pad($num, $padding, '0', STR_PAD_LEFT);
}

/**
 * Generate a secure random temporary password.
 * Pattern: 3 uppercase + 3 digits + 2 special
 */
function generateTempPassword(): string
{
    $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower   = 'abcdefghjkmnpqrstuvwxyz';
    $digits  = '23456789';
    $special = '@#!$';
    $pass  = '';
    $pass .= $upper[random_int(0, strlen($upper) - 1)];
    $pass .= $upper[random_int(0, strlen($upper) - 1)];
    $pass .= $lower[random_int(0, strlen($lower) - 1)];
    $pass .= $digits[random_int(0, strlen($digits) - 1)];
    $pass .= $digits[random_int(0, strlen($digits) - 1)];
    $pass .= $digits[random_int(0, strlen($digits) - 1)];
    $pass .= $special[random_int(0, strlen($special) - 1)];
    $pass .= $lower[random_int(0, strlen($lower) - 1)];
    // Shuffle to avoid predictable pattern
    return str_shuffle($pass);
}

// ── HTTP / Request Helpers ───────────────────────────────────────────────────

/**
 * Detect AJAX requests.
 */
function isAjaxRequest(): bool
{
    return (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false)
        || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
}

/**
 * Send a standardized JSON response and terminate.
 */
function jsonResponse(bool $success, string $message = '', array $data = [], int $code = 200): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    $flags = JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
    echo json_encode([
        'success'   => $success,
        'message'   => $message,
        'data'      => $data,
        'timestamp' => date('c'),
    ], $flags);
    exit;
}

/**
 * Redirect and terminate.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Get the client IP address.
 */
function clientIP(): string
{
    foreach (['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = trim(explode(',', $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

// ── Activity Logging ──────────────────────────────────────────────────────────

/**
 * Write an entry to activity_logs.
 *
 * @param PDO    $db
 * @param string $actorType  'admin' | 'member'
 * @param int    $actorId
 * @param string $action     e.g. 'check_in', 'correction_approved'
 * @param string $targetType e.g. 'attendance', 'member'
 * @param int|null $targetId
 * @param string $description Human-readable details
 */
function logActivity(
    PDO $db,
    string $actorType,
    int $actorId,
    string $action,
    string $targetType = '',
    ?int $targetId = null,
    string $description = ''
): void {
    try {
        $stmt = $db->prepare(
            "INSERT INTO activity_logs
             (actor_type, actor_id, action, target_type, target_id, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $actorType, $actorId, $action,
            $targetType ?: null, $targetId, $description ?: null, clientIP()
        ]);
    } catch (Throwable $e) {
        error_log('logActivity failed: ' . $e->getMessage());
    }
}

// ── Validation ────────────────────────────────────────────────────────────────

/**
 * Validate email format.
 */
function isValidEmail(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Validate password strength:
 * min 8 chars, at least 1 uppercase, 1 lowercase, 1 digit, 1 special char.
 */
function isStrongPassword(string $password): bool
{
    return strlen($password) >= 8
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[a-z]/', $password)
        && preg_match('/[0-9]/', $password)
        && preg_match('/[@#!$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $password);
}

/**
 * Validate a datetime string format.
 */
function isValidDatetime(?string $value, string $format = 'Y-m-d H:i:s'): bool
{
    if (empty($value)) return false;
    $d = DateTime::createFromFormat($format, $value);
    return $d && $d->format($format) === $value;
}

// ── Pagination ────────────────────────────────────────────────────────────────

/**
 * Calculate pagination offset.
 */
function paginationOffset(int $page, int $perPage): int
{
    return max(0, ($page - 1) * $perPage);
}

/**
 * Build simple pagination data array.
 */
function paginationData(int $total, int $page, int $perPage): array
{
    $totalPages = (int) ceil($total / $perPage);
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current_page'=> $page,
        'total_pages' => $totalPages,
        'has_prev'    => $page > 1,
        'has_next'    => $page < $totalPages,
    ];
}

// ── Settings ──────────────────────────────────────────────────────────────────

/**
 * Get a single setting value from attendance_settings table.
 * Cached in a static array for the request lifetime.
 */
function getSetting(PDO $db, string $key, string $default = ''): string
{
    static $cache = [];
    if (!isset($cache[$key])) {
        $stmt = $db->prepare("SELECT setting_value FROM attendance_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        $cache[$key] = ($val !== false) ? $val : $default;
    }
    return $cache[$key];
}

/**
 * Update or insert a setting value.
 */
function setSetting(PDO $db, string $key, string $value, int $adminId): bool
{
    $stmt = $db->prepare(
        "INSERT INTO attendance_settings (setting_key, setting_value, updated_by) 
         VALUES (?, ?, ?) 
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)"
    );
    return $stmt->execute([$key, $value, $adminId]);
}
