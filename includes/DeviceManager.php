<?php
/**
 * V2C LogIn – Device Registration & Replacement Policy Manager
 * file: includes/DeviceManager.php
 *
 * Implements Policy:
 * - Each member must register at least one primary device.
 * - Registering a secondary device is optional.
 * - Maximum of two devices (primary + secondary) allowed per member.
 * - Attendance scanning is permitted only from admin-approved devices.
 * - Members cannot directly register a third device.
 * - To change an existing device, members must submit a device replacement request.
 * - All new device registrations and replacement requests require admin approval.
 * - The old device will be revoked only after the replacement is successfully approved.
 * - Members using only one registered device can continue using attendance without registering secondary device.
 */

require_once __DIR__ . '/functions.php';

class DeviceManager
{
    /**
     * Ensure database tables exist automatically
     */
    public static function ensureTables(PDO $db): void
    {
        static $checked = false;
        if ($checked) return;

        try {
            $db->exec("CREATE TABLE IF NOT EXISTS `member_devices` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `member_id` INT UNSIGNED NOT NULL,
                `device_uuid` VARCHAR(64) NOT NULL,
                `device_fingerprint` VARCHAR(128) DEFAULT NULL,
                `device_type` ENUM('primary', 'secondary') NOT NULL DEFAULT 'primary',
                `device_name` VARCHAR(100) NOT NULL,
                `platform` VARCHAR(50) DEFAULT NULL,
                `browser` VARCHAR(50) DEFAULT NULL,
                `user_agent` TEXT DEFAULT NULL,
                `ip_address` VARCHAR(45) DEFAULT NULL,
                `status` ENUM('pending', 'approved', 'rejected', 'revoked') NOT NULL DEFAULT 'pending',
                `approved_by` INT UNSIGNED DEFAULT NULL,
                `approved_at` DATETIME DEFAULT NULL,
                `rejected_reason` VARCHAR(255) DEFAULT NULL,
                `last_active_at` DATETIME DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_member_status` (`member_id`, `status`),
                KEY `idx_device_uuid` (`device_uuid`),
                KEY `idx_member_device_uuid` (`member_id`, `device_uuid`),
                CONSTRAINT `fk_member_devices_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $db->exec("CREATE TABLE IF NOT EXISTS `device_replacement_requests` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `member_id` INT UNSIGNED NOT NULL,
                `old_device_id` INT UNSIGNED NOT NULL,
                `new_device_uuid` VARCHAR(64) NOT NULL,
                `new_device_fingerprint` VARCHAR(128) DEFAULT NULL,
                `new_device_name` VARCHAR(100) NOT NULL,
                `new_platform` VARCHAR(50) DEFAULT NULL,
                `new_browser` VARCHAR(50) DEFAULT NULL,
                `new_user_agent` TEXT DEFAULT NULL,
                `new_ip_address` VARCHAR(45) DEFAULT NULL,
                `reason` TEXT NOT NULL,
                `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
                `reviewed_by` INT UNSIGNED DEFAULT NULL,
                `reviewed_at` DATETIME DEFAULT NULL,
                `review_notes` TEXT DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_member_request` (`member_id`, `status`),
                CONSTRAINT `fk_device_repl_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_device_repl_old_device` FOREIGN KEY (`old_device_id`) REFERENCES `member_devices` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $checked = true;
        } catch (Throwable $e) {
            // Fallback without foreign key constraints if server table engine/column signedness differs
            try {
                $db->exec("CREATE TABLE IF NOT EXISTS `member_devices` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `member_id` INT UNSIGNED NOT NULL,
                    `device_uuid` VARCHAR(64) NOT NULL,
                    `device_fingerprint` VARCHAR(128) DEFAULT NULL,
                    `device_type` ENUM('primary', 'secondary') NOT NULL DEFAULT 'primary',
                    `device_name` VARCHAR(100) NOT NULL,
                    `platform` VARCHAR(50) DEFAULT NULL,
                    `browser` VARCHAR(50) DEFAULT NULL,
                    `user_agent` TEXT DEFAULT NULL,
                    `ip_address` VARCHAR(45) DEFAULT NULL,
                    `status` ENUM('pending', 'approved', 'rejected', 'revoked') NOT NULL DEFAULT 'pending',
                    `approved_by` INT UNSIGNED DEFAULT NULL,
                    `approved_at` DATETIME DEFAULT NULL,
                    `rejected_reason` VARCHAR(255) DEFAULT NULL,
                    `last_active_at` DATETIME DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY `idx_member_status` (`member_id`, `status`),
                    KEY `idx_device_uuid` (`device_uuid`),
                    KEY `idx_member_device_uuid` (`member_id`, `device_uuid`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                $db->exec("CREATE TABLE IF NOT EXISTS `device_replacement_requests` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `member_id` INT UNSIGNED NOT NULL,
                    `old_device_id` INT UNSIGNED NOT NULL,
                    `new_device_uuid` VARCHAR(64) NOT NULL,
                    `new_device_fingerprint` VARCHAR(128) DEFAULT NULL,
                    `new_device_name` VARCHAR(100) NOT NULL,
                    `new_platform` VARCHAR(50) DEFAULT NULL,
                    `new_browser` VARCHAR(50) DEFAULT NULL,
                    `new_user_agent` TEXT DEFAULT NULL,
                    `new_ip_address` VARCHAR(45) DEFAULT NULL,
                    `reason` TEXT NOT NULL,
                    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
                    `reviewed_by` INT UNSIGNED DEFAULT NULL,
                    `reviewed_at` DATETIME DEFAULT NULL,
                    `review_notes` TEXT DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY `idx_member_request` (`member_id`, `status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                $checked = true;
            } catch (Throwable $e2) {
                error_log('DeviceManager ensureTables failed: ' . $e2->getMessage());
            }
        }
    }

    /**
     * Alias for ensureTables
     */
    public static function ensureTablesExist(PDO $db): void
    {
        self::ensureTables($db);
    }

    /**
     * Get all devices belonging to a member
     */
    public static function getMemberDevices(PDO $db, int $memberId): array
    {
        self::ensureTables($db);
        $stmt = $db->prepare(
            "SELECT d.*, a.full_name AS approved_by_name
             FROM member_devices d
             LEFT JOIN admins a ON a.id = d.approved_by
             WHERE d.member_id = ?
             ORDER BY FIELD(d.status, 'approved', 'pending', 'rejected', 'revoked'), 
                      FIELD(d.device_type, 'primary', 'secondary'), 
                      d.id DESC"
        );
        $stmt->execute([$memberId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get active approved devices for a member (max 2)
     */
    public static function getApprovedDevices(PDO $db, int $memberId): array
    {
        self::ensureTables($db);
        $stmt = $db->prepare(
            "SELECT * FROM member_devices 
             WHERE member_id = ? AND status = 'approved'
             ORDER BY FIELD(device_type, 'primary', 'secondary'), id ASC"
        );
        $stmt->execute([$memberId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get member's primary device (approved or pending)
     */
    public static function getPrimaryDevice(PDO $db, int $memberId): ?array
    {
        self::ensureTables($db);
        $stmt = $db->prepare(
            "SELECT * FROM member_devices 
             WHERE member_id = ? AND device_type = 'primary' AND status IN ('approved', 'pending')
             LIMIT 1"
        );
        $stmt->execute([$memberId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get member's secondary device (approved or pending)
     */
    public static function getSecondaryDevice(PDO $db, int $memberId): ?array
    {
        self::ensureTables($db);
        $stmt = $db->prepare(
            "SELECT * FROM member_devices 
             WHERE member_id = ? AND device_type = 'secondary' AND status IN ('approved', 'pending')
             LIMIT 1"
        );
        $stmt->execute([$memberId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get single device by ID
     */
    public static function getDeviceById(PDO $db, int $deviceId): ?array
    {
        self::ensureTables($db);
        $stmt = $db->prepare("SELECT * FROM member_devices WHERE id = ? LIMIT 1");
        $stmt->execute([$deviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Find device by UUID for a member
     */
    public static function getDeviceByUuid(PDO $db, int $memberId, string $deviceUuid): ?array
    {
        self::ensureTables($db);
        $stmt = $db->prepare("SELECT * FROM member_devices WHERE member_id = ? AND device_uuid = ? LIMIT 1");
        $stmt->execute([$memberId, $deviceUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Verify whether a device is authorized to scan attendance
     */
    public static function verifyDeviceForScan(PDO $db, int $memberId, ?string $deviceUuid): array
    {
        self::ensureTables($db);

        $deviceUuid = trim((string) $deviceUuid);
        if (empty($deviceUuid)) {
            return [
                'allowed'        => false,
                'device_error'   => true,
                'error_code'     => 'no_device_id',
                'message'        => 'Device identification could not be verified. Please allow browser cookies and refresh.'
            ];
        }

        $device = self::getDeviceByUuid($db, $memberId, $deviceUuid);

        // Device not registered yet
        if (!$device) {
            $approvedDevices = self::getApprovedDevices($db, $memberId);
            $totalActive = count($approvedDevices);

            // Also count pending devices
            $pendingStmt = $db->prepare("SELECT COUNT(*) FROM member_devices WHERE member_id = ? AND status = 'pending'");
            $pendingStmt->execute([$memberId]);
            $pendingCount = (int) $pendingStmt->fetchColumn();

            $totalRegistered = $totalActive + $pendingCount;
            $canRegister = ($totalRegistered < 2);
            $suggestedType = ($totalRegistered === 0) ? 'primary' : 'secondary';

            return [
                'allowed'          => false,
                'device_error'     => true,
                'error_code'       => 'unregistered_device',
                'device_uuid'      => $deviceUuid,
                'total_registered' => $totalRegistered,
                'can_register'     => $canRegister,
                'suggested_type'   => $suggestedType,
                'message'          => $canRegister 
                    ? ($suggestedType === 'primary' 
                        ? 'You must register this device as your Primary Device before scanning attendance.' 
                        : 'This device is not registered. You can register it as your optional Secondary Device.')
                    : 'Device limit reached (2/2 devices registered). To use this device, you must submit a Device Replacement Request.'
            ];
        }

        // Device registered, check status
        if ($device['status'] === 'approved') {
            // Update last_active_at
            $upd = $db->prepare("UPDATE member_devices SET last_active_at = NOW() WHERE id = ?");
            $upd->execute([$device['id']]);

            return [
                'allowed' => true,
                'device'  => $device
            ];
        }

        if ($device['status'] === 'pending') {
            return [
                'allowed'      => false,
                'device_error' => true,
                'error_code'   => 'device_pending',
                'device'       => $device,
                'message'      => "Your device ({$device['device_name']}) registration is pending admin approval before you can scan."
            ];
        }

        if ($device['status'] === 'rejected') {
            $reason = !empty($device['rejected_reason']) ? ": {$device['rejected_reason']}" : '.';
            return [
                'allowed'      => false,
                'device_error' => true,
                'error_code'   => 'device_rejected',
                'device'       => $device,
                'message'      => "This device registration was rejected by administrator{$reason}"
            ];
        }

        // Revoked
        return [
            'allowed'      => false,
            'device_error' => true,
            'error_code'   => 'device_revoked',
            'device'       => $device,
            'message'      => "This device has been revoked and can no longer be used for attendance."
        ];
    }

    /**
     * Register a new device for a member
     */
    public static function registerDevice(PDO $db, int $memberId, array $data): array
    {
        self::ensureTables($db);

        $deviceUuid = trim($data['device_uuid'] ?? '');
        $deviceName = trim($data['device_name'] ?? '');
        $platform   = trim($data['platform'] ?? '');
        $browser    = trim($data['browser'] ?? '');
        $userAgent  = trim($data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $ipAddress  = trim($data['ip_address'] ?? (function_exists('clientIP') ? clientIP() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')));
        $fingerprint= trim($data['device_fingerprint'] ?? '');

        if (empty($deviceUuid)) {
            return ['success' => false, 'message' => 'Device UUID is missing.'];
        }

        if (empty($deviceName)) {
            $deviceName = (!empty($platform) && !empty($browser)) ? "{$platform} ({$browser})" : 'Personal Device';
        }

        // Check if this exact UUID is already registered for this member
        $existing = self::getDeviceByUuid($db, $memberId, $deviceUuid);
        if ($existing) {
            if ($existing['status'] === 'approved') {
                return ['success' => true, 'already_approved' => true, 'message' => 'This device is already approved and ready to use!'];
            }
            if ($existing['status'] === 'pending') {
                return ['success' => false, 'already_pending' => true, 'message' => 'This device is already awaiting administrator approval.'];
            }
            if ($existing['status'] === 'revoked' || $existing['status'] === 'rejected') {
                // Member can re-request approval for this device if quota allows
                // Check active devices count
                $activeCount = self::getActiveDevicesCount($db, $memberId);
                if ($activeCount >= 2) {
                    return ['success' => false, 'message' => 'Device limit reached (2/2 devices registered). Please request a replacement instead.'];
                }

                $newType = ($activeCount === 0) ? 'primary' : 'secondary';
                $reStmt = $db->prepare(
                    "UPDATE member_devices 
                     SET device_name = ?, platform = ?, browser = ?, user_agent = ?, ip_address = ?,
                         status = 'pending', device_type = ?, rejected_reason = NULL, created_at = NOW() 
                     WHERE id = ?"
                );
                $reStmt->execute([$deviceName, $platform, $browser, $userAgent, $ipAddress, $newType, $existing['id']]);
                
                logActivity($db, 'member', $memberId, 'reregister_device', 'member_devices', $existing['id'], "Resubmitted device registration: {$deviceName} ({$newType})");
                return ['success' => true, 'message' => "Device resubmitted for approval as {$newType} device."];
            }
        }

        // Check active / pending device quota (Max 2 devices)
        $activeCount = self::getActiveDevicesCount($db, $memberId);
        if ($activeCount >= 2) {
            return [
                'success'       => false, 
                'limit_reached' => true,
                'message'       => 'Maximum device limit (2 devices) reached. Members cannot directly register a third device. To replace a device, please submit a Device Replacement Request.'
            ];
        }

        // Determine device type: 1st device is mandatory Primary, 2nd device is optional Secondary
        $deviceType = ($activeCount === 0) ? 'primary' : 'secondary';

        $stmt = $db->prepare(
            "INSERT INTO member_devices 
             (member_id, device_uuid, device_fingerprint, device_type, device_name, platform, browser, user_agent, ip_address, status) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([
            $memberId,
            $deviceUuid,
            $fingerprint,
            $deviceType,
            $deviceName,
            $platform,
            $browser,
            $userAgent,
            $ipAddress
        ]);

        $newId = (int) $db->lastInsertId();
        logActivity($db, 'member', $memberId, 'register_device', 'member_devices', $newId, "Requested new {$deviceType} device approval: {$deviceName}");

        return [
            'success'     => true,
            'device_id'   => $newId,
            'device_type' => $deviceType,
            'status'      => 'pending',
            'message'     => "Device registered as {$deviceType} device. It is now awaiting administrator approval."
        ];
    }

    /**
     * Submit a Device Replacement Request
     * (Old device remains active until the replacement is approved)
     */
    public static function requestReplacement(PDO $db, int $memberId, int $oldDeviceId, array $newDeviceData, string $reason): array
    {
        self::ensureTables($db);

        $reason = trim($reason);
        if (empty($reason)) {
            return ['success' => false, 'message' => 'Please provide a reason for the device replacement.'];
        }

        // Verify old device belongs to this member and is approved
        $oldDevice = self::getDeviceById($db, $oldDeviceId);
        if (!$oldDevice || (int) $oldDevice['member_id'] !== $memberId) {
            return ['success' => false, 'message' => 'Invalid source device selected for replacement.'];
        }

        if ($oldDevice['status'] !== 'approved') {
            return ['success' => false, 'message' => 'Only active, approved devices can be replaced.'];
        }

        // Check if there is already an active pending replacement request for this device
        $chk = $db->prepare("SELECT id FROM device_replacement_requests WHERE old_device_id = ? AND status = 'pending' LIMIT 1");
        $chk->execute([$oldDeviceId]);
        if ($chk->fetch()) {
            return ['success' => false, 'message' => 'A replacement request for this device is already pending administrator approval.'];
        }

        $newUuid       = trim($newDeviceData['device_uuid'] ?? '');
        $newFingerprint= trim($newDeviceData['device_fingerprint'] ?? '');
        $newName       = trim($newDeviceData['device_name'] ?? '');
        $newPlatform   = trim($newDeviceData['platform'] ?? '');
        $newBrowser    = trim($newDeviceData['browser'] ?? '');
        $newUserAgent  = trim($newDeviceData['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $newIpAddress  = trim($newDeviceData['ip_address'] ?? (function_exists('clientIP') ? clientIP() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')));

        if (empty($newUuid)) {
            return ['success' => false, 'message' => 'New device identification could not be generated.'];
        }

        if (empty($newName)) {
            $newName = (!empty($newPlatform) && !empty($newBrowser)) ? "{$newPlatform} ({$newBrowser})" : 'Replacement Device';
        }

        // Prevent replacing with the exact same active UUID
        if ($newUuid === $oldDevice['device_uuid']) {
            return ['success' => false, 'message' => 'The replacement device is identical to your existing registered device.'];
        }

        $stmt = $db->prepare(
            "INSERT INTO device_replacement_requests 
             (member_id, old_device_id, new_device_uuid, new_device_fingerprint, new_device_name, new_platform, new_browser, new_user_agent, new_ip_address, reason, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([
            $memberId,
            $oldDeviceId,
            $newUuid,
            $newFingerprint,
            $newName,
            $newPlatform,
            $newBrowser,
            $newUserAgent,
            $newIpAddress,
            $reason
        ]);

        $reqId = (int) $db->lastInsertId();
        logActivity($db, 'member', $memberId, 'request_device_replacement', 'device_replacement_requests', $reqId, "Requested replacement for {$oldDevice['device_name']} ({$oldDevice['device_type']}) with {$newName}");

        return [
            'success'    => true,
            'request_id' => $reqId,
            'message'    => "Device replacement request submitted successfully. Your current device remains active until the replacement is approved."
        ];
    }

    /**
     * Admin: Approve a new device registration
     */
    public static function approveDevice(PDO $db, int $deviceId, int $adminId): array
    {
        self::ensureTables($db);
        $device = self::getDeviceById($db, $deviceId);
        if (!$device) {
            return ['success' => false, 'message' => 'Device not found.'];
        }

        if ($device['status'] === 'approved') {
            return ['success' => true, 'message' => 'Device is already approved.'];
        }

        // Verify active devices limit for member (Max 2)
        $memberId = (int) $device['member_id'];
        $approvedCount = count(self::getApprovedDevices($db, $memberId));
        if ($approvedCount >= 2) {
            return ['success' => false, 'message' => 'This member already has 2 approved devices. Cannot approve a third device.'];
        }

        $stmt = $db->prepare("UPDATE member_devices SET status = 'approved', approved_by = ?, approved_at = NOW(), rejected_reason = NULL WHERE id = ?");
        $stmt->execute([$adminId, $deviceId]);

        logActivity($db, 'admin', $adminId, 'approve_device', 'member_devices', $deviceId, "Approved {$device['device_type']} device: {$device['device_name']} for Member #{$memberId}");

        return ['success' => true, 'message' => "Device '{$device['device_name']}' approved successfully!"];
    }

    /**
     * Admin: Reject a new device registration
     */
    public static function rejectDevice(PDO $db, int $deviceId, int $adminId, string $reason): array
    {
        self::ensureTables($db);
        $device = self::getDeviceById($db, $deviceId);
        if (!$device) {
            return ['success' => false, 'message' => 'Device not found.'];
        }

        $reason = trim($reason) ?: 'Registration request rejected by administrator.';

        $stmt = $db->prepare("UPDATE member_devices SET status = 'rejected', rejected_reason = ?, approved_by = ?, approved_at = NOW() WHERE id = ?");
        $stmt->execute([$reason, $adminId, $deviceId]);

        logActivity($db, 'admin', $adminId, 'reject_device', 'member_devices', $deviceId, "Rejected {$device['device_type']} device: {$device['device_name']}. Reason: {$reason}");

        return ['success' => true, 'message' => "Device registration rejected."];
    }

    /**
     * Admin: Approve a Device Replacement Request
     * (Old device is revoked ONLY now, and new device is atomically approved)
     */
    public static function approveReplacement(PDO $db, int $requestId, int $adminId, ?string $notes = null): array
    {
        self::ensureTables($db);

        $stmt = $db->prepare(
            "SELECT r.*, d.device_name AS old_device_name, d.device_type AS old_device_type, d.member_id 
             FROM device_replacement_requests r
             JOIN member_devices d ON d.id = r.old_device_id
             WHERE r.id = ? LIMIT 1"
        );
        $stmt->execute([$requestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            return ['success' => false, 'message' => 'Replacement request not found.'];
        }

        if ($req['status'] !== 'pending') {
            return ['success' => false, 'message' => "This request has already been {$req['status']}."];
        }

        $memberId = (int) $req['member_id'];
        $oldDeviceId = (int) $req['old_device_id'];
        $oldDeviceType = $req['old_device_type'];

        $db->beginTransaction();
        try {
            // 1. Revoke the old device
            $revokeStmt = $db->prepare(
                "UPDATE member_devices 
                 SET status = 'revoked', rejected_reason = ? 
                 WHERE id = ?"
            );
            $revokeStmt->execute(["Replaced by request #{$requestId}", $oldDeviceId]);

            // 2. Insert new device as approved with same device_type (primary or secondary)
            $newDeviceStmt = $db->prepare(
                "INSERT INTO member_devices 
                 (member_id, device_uuid, device_fingerprint, device_type, device_name, platform, browser, user_agent, ip_address, status, approved_by, approved_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?, NOW())"
            );
            $newDeviceStmt->execute([
                $memberId,
                $req['new_device_uuid'],
                $req['new_device_fingerprint'],
                $oldDeviceType,
                $req['new_device_name'],
                $req['new_platform'],
                $req['new_browser'],
                $req['new_user_agent'],
                $req['new_ip_address'],
                $adminId
            ]);
            $newDeviceId = (int) $db->lastInsertId();

            // 3. Mark replacement request as approved
            $reqUpd = $db->prepare(
                "UPDATE device_replacement_requests 
                 SET status = 'approved', reviewed_by = ?, reviewed_at = NOW(), review_notes = ? 
                 WHERE id = ?"
            );
            $reqUpd->execute([$adminId, $notes, $requestId]);

            $db->commit();

            logActivity($db, 'admin', $adminId, 'approve_device_replacement', 'device_replacement_requests', $requestId, 
                "Approved replacement: Revoked old {$oldDeviceType} '{$req['old_device_name']}' and activated new device '{$req['new_device_name']}' for Member #{$memberId}");

            return [
                'success' => true,
                'message' => "Replacement approved successfully! Old device was revoked and new device '{$req['new_device_name']}' is now approved."
            ];
        } catch (Throwable $e) {
            $db->rollBack();
            return ['success' => false, 'message' => 'Failed to process replacement: ' . $e->getMessage()];
        }
    }

    /**
     * Admin: Reject a Device Replacement Request
     * (Old device remains active and untouched)
     */
    public static function rejectReplacement(PDO $db, int $requestId, int $adminId, ?string $notes = null): array
    {
        self::ensureTables($db);

        $stmt = $db->prepare("SELECT * FROM device_replacement_requests WHERE id = ? LIMIT 1");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            return ['success' => false, 'message' => 'Replacement request not found.'];
        }

        if ($req['status'] !== 'pending') {
            return ['success' => false, 'message' => "This request has already been {$req['status']}."];
        }

        $notes = trim((string) $notes) ?: 'Replacement request rejected by administrator.';

        $upd = $db->prepare(
            "UPDATE device_replacement_requests 
             SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), review_notes = ? 
             WHERE id = ?"
        );
        $upd->execute([$adminId, $notes, $requestId]);

        logActivity($db, 'admin', $adminId, 'reject_device_replacement', 'device_replacement_requests', $requestId, 
            "Rejected replacement request for Device #{$req['old_device_id']}. Notes: {$notes}");

        return [
            'success' => true,
            'message' => 'Device replacement request rejected. Member\'s existing device remains active.'
        ];
    }

    /**
     * Admin: Revoke an existing approved device
     */
    public static function revokeDevice(PDO $db, int $deviceId, int $adminId, ?string $reason = null): array
    {
        self::ensureTables($db);
        $device = self::getDeviceById($db, $deviceId);
        if (!$device) {
            return ['success' => false, 'message' => 'Device not found.'];
        }

        $reason = trim((string) $reason) ?: 'Revoked by administrator.';

        $stmt = $db->prepare("UPDATE member_devices SET status = 'revoked', rejected_reason = ? WHERE id = ?");
        $stmt->execute([$reason, $deviceId]);

        logActivity($db, 'admin', $adminId, 'revoke_device', 'member_devices', $deviceId, "Revoked device '{$device['device_name']}' for Member #{$device['member_id']}. Reason: {$reason}");

        return ['success' => true, 'message' => "Device '{$device['device_name']}' has been revoked."];
    }

    /**
     * Helper: Count active/approved/pending devices for a member
     */
    public static function getActiveDevicesCount(PDO $db, int $memberId): int
    {
        $stmt = $db->prepare("SELECT COUNT(*) FROM member_devices WHERE member_id = ? AND status IN ('approved', 'pending')");
        $stmt->execute([$memberId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Helper: Get member's pending replacement requests
     */
    public static function getMemberReplacementRequests(PDO $db, int $memberId): array
    {
        self::ensureTables($db);
        $stmt = $db->prepare(
            "SELECT r.*, d.device_name AS old_device_name, d.device_type AS old_device_type, a.full_name AS reviewer_name
             FROM device_replacement_requests r
             JOIN member_devices d ON d.id = r.old_device_id
             LEFT JOIN admins a ON a.id = r.reviewed_by
             WHERE r.member_id = ?
             ORDER BY r.id DESC"
        );
        $stmt->execute([$memberId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Helper: Get counts of pending approvals for Admin Dashboard
     */
    public static function getPendingCounts(PDO $db): array
    {
        self::ensureTables($db);
        try {
            $regStmt = $db->query("SELECT COUNT(*) FROM member_devices WHERE status = 'pending'");
            $regCount = (int) $regStmt->fetchColumn();

            $repStmt = $db->query("SELECT COUNT(*) FROM device_replacement_requests WHERE status = 'pending'");
            $repCount = (int) $repStmt->fetchColumn();

            return [
                'registrations' => $regCount,
                'replacements'  => $repCount,
                'total'         => $regCount + $repCount
            ];
        } catch (Throwable $e) {
            return ['registrations' => 0, 'replacements' => 0, 'total' => 0];
        }
    }
}
