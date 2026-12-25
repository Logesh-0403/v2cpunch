-- Device Registration & Replacement Policy Migration for V2C LogIn
-- File: database/devices_migration.sql

CREATE TABLE IF NOT EXISTS `member_devices` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `device_replacement_requests` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
