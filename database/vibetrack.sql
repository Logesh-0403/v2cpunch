-- ============================================================
-- VibeTrack Database Schema v1.0
-- Engine: MySQL 8+  |  Charset: utf8mb4
-- Run this in phpMyAdmin or MySQL CLI
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

CREATE DATABASE IF NOT EXISTS `vibetrack`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `vibetrack`;

-- ------------------------------------------------------------
-- 1. ADMINS
-- ------------------------------------------------------------
CREATE TABLE `admins` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username`      VARCHAR(50)  NOT NULL UNIQUE,
    `email`         VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name`     VARCHAR(100) NOT NULL,
    `avatar`        VARCHAR(255) DEFAULT NULL,
    `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
    `last_login_at` DATETIME     DEFAULT NULL,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. MEMBERS
-- ------------------------------------------------------------
CREATE TABLE `members` (
    `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `member_id`       VARCHAR(20)  NOT NULL UNIQUE,
    `full_name`       VARCHAR(100) NOT NULL,
    `email`           VARCHAR(100) NOT NULL UNIQUE,
    `phone`           VARCHAR(20)  DEFAULT NULL,
    `role`            VARCHAR(50)  NOT NULL DEFAULT 'Member',
    `password_hash`   VARCHAR(255) NOT NULL,
    `temp_password`   VARCHAR(100) DEFAULT NULL,
    `must_change_pwd` TINYINT(1)   NOT NULL DEFAULT 1,
    `avatar`          VARCHAR(255) DEFAULT NULL,
    `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
    `import_batch_id` INT UNSIGNED DEFAULT NULL,
    `last_login_at`   DATETIME     DEFAULT NULL,
    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_member_id` (`member_id`),
    INDEX `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. MEMBER SESSIONS  (persistent remember-me tokens)
-- ------------------------------------------------------------
CREATE TABLE `member_sessions` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `member_id`   INT UNSIGNED NOT NULL,
    `token_hash`  VARCHAR(255) NOT NULL UNIQUE,
    `expires_at`  DATETIME     NOT NULL,
    `user_agent`  VARCHAR(255) DEFAULT NULL,
    `ip_address`  VARCHAR(45)  DEFAULT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`member_id`) REFERENCES `members`(`id`) ON DELETE CASCADE,
    INDEX `idx_token_hash` (`token_hash`),
    INDEX `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. ADMIN SESSIONS  (persistent remember-me tokens)
-- ------------------------------------------------------------
CREATE TABLE `admin_sessions` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_id`   INT UNSIGNED NOT NULL,
    `token_hash` VARCHAR(255) NOT NULL UNIQUE,
    `expires_at` DATETIME     NOT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `ip_address` VARCHAR(45)  DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE,
    INDEX `idx_token_hash` (`token_hash`),
    INDEX `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. ATTENDANCE SETTINGS
-- ------------------------------------------------------------
CREATE TABLE `attendance_settings` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_key`         VARCHAR(100) NOT NULL UNIQUE,
    `setting_value`       TEXT         DEFAULT NULL,
    `setting_description` VARCHAR(255) DEFAULT NULL,
    `updated_by`          INT UNSIGNED DEFAULT NULL,
    `updated_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. QR TOKENS
-- ------------------------------------------------------------
CREATE TABLE `qr_tokens` (
    `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `token`          VARCHAR(128) NOT NULL UNIQUE,
    `qr_image_path`  VARCHAR(255) DEFAULT NULL,
    `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
    `expires_at`     DATETIME     NOT NULL,
    `generated_by`   INT UNSIGNED NOT NULL,
    `scan_count`     INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deactivated_at` DATETIME     DEFAULT NULL,
    FOREIGN KEY (`generated_by`) REFERENCES `admins`(`id`),
    INDEX `idx_is_active`  (`is_active`),
    INDEX `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. ATTENDANCE  (core table — afternoon session & GPS verified)
-- ------------------------------------------------------------
CREATE TABLE `attendance` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `member_id`           INT UNSIGNED NOT NULL,
    `session_date`        DATE         NOT NULL,
    `check_in_at`         DATETIME     NOT NULL,
    `check_out_at`        DATETIME     DEFAULT NULL,
    `duration_mins`       INT UNSIGNED DEFAULT NULL,
    `qr_token_id`         INT UNSIGNED DEFAULT NULL,
    `check_in_ip`         VARCHAR(45)  DEFAULT NULL,
    `check_out_ip`        VARCHAR(45)  DEFAULT NULL,
    `is_corrected`        TINYINT(1)   NOT NULL DEFAULT 0,
    `correction_id`       INT UNSIGNED DEFAULT NULL,
    `notes`               TEXT         DEFAULT NULL,
    `location_verified`   TINYINT(1)   NOT NULL DEFAULT 0,
    `location_distance_m` INT UNSIGNED DEFAULT NULL,
    `location_accuracy_m` INT UNSIGNED DEFAULT NULL,
    `latitude`            DECIMAL(10, 8) DEFAULT NULL,
    `longitude`           DECIMAL(11, 8) DEFAULT NULL,
    `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`member_id`)   REFERENCES `members`(`id`),
    FOREIGN KEY (`qr_token_id`) REFERENCES `qr_tokens`(`id`),
    INDEX `idx_member_date`  (`member_id`, `session_date`),
    INDEX `idx_session_date` (`session_date`),
    INDEX `idx_check_in_at`  (`check_in_at`),
    INDEX `idx_loc_verified` (`location_verified`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. COMMENTS (Check-In Funny Comments: on_time, slightly_late, very_late)
-- ------------------------------------------------------------
CREATE TABLE `comments` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `content`    TEXT         NOT NULL,
    `category`   VARCHAR(50)  NOT NULL,
    `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `admins`(`id`),
    INDEX `idx_category`  (`category`),
    INDEX `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. COMMENT DISPLAY LOG  (prevents consecutive duplicate comments)
-- ------------------------------------------------------------
CREATE TABLE `comment_display_log` (
    `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `member_id`    INT UNSIGNED NOT NULL,
    `comment_id`   INT UNSIGNED NOT NULL,
    `displayed_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`member_id`)  REFERENCES `members`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`comment_id`) REFERENCES `comments`(`id`) ON DELETE CASCADE,
    INDEX `idx_member_recent` (`member_id`, `displayed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. CORRECTION & LOCATION EXCEPTION REQUESTS
-- ------------------------------------------------------------
CREATE TABLE `correction_requests` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `member_id`           INT UNSIGNED NOT NULL,
    `attendance_id`       INT UNSIGNED DEFAULT NULL,
    `request_date`        DATE         NOT NULL,
    `requested_check_in`  DATETIME     DEFAULT NULL,
    `requested_check_out` DATETIME     DEFAULT NULL,
    `reason`              TEXT         NOT NULL,
    `status`              ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `request_type`        VARCHAR(50)  NOT NULL DEFAULT 'correction',
    `latitude`            DECIMAL(10, 8) DEFAULT NULL,
    `longitude`           DECIMAL(11, 8) DEFAULT NULL,
    `distance_m`          INT UNSIGNED DEFAULT NULL,
    `accuracy_m`          INT UNSIGNED DEFAULT NULL,
    `reviewed_by`         INT UNSIGNED DEFAULT NULL,
    `review_notes`        TEXT         DEFAULT NULL,
    `reviewed_at`         DATETIME     DEFAULT NULL,
    `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`member_id`)     REFERENCES `members`(`id`),
    FOREIGN KEY (`attendance_id`) REFERENCES `attendance`(`id`),
    FOREIGN KEY (`reviewed_by`)   REFERENCES `admins`(`id`),
    INDEX `idx_member_id`    (`member_id`),
    INDEX `idx_status`       (`status`),
    INDEX `idx_request_type` (`request_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add back-reference in attendance
ALTER TABLE `attendance`
    ADD CONSTRAINT `fk_att_correction`
    FOREIGN KEY (`correction_id`) REFERENCES `correction_requests`(`id`);

-- ------------------------------------------------------------
-- 12. HOLIDAYS
-- ------------------------------------------------------------
CREATE TABLE `holidays` (
    `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `holiday_date` DATE         NOT NULL UNIQUE,
    `title`        VARCHAR(100) NOT NULL,
    `description`  TEXT         DEFAULT NULL,
    `created_by`   INT UNSIGNED NOT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `admins`(`id`),
    INDEX `idx_holiday_date` (`holiday_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 13. ACTIVITY LOGS
-- ------------------------------------------------------------
CREATE TABLE `activity_logs` (
    `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `actor_type`  ENUM('admin','member') NOT NULL,
    `actor_id`    INT UNSIGNED NOT NULL,
    `action`      VARCHAR(100) NOT NULL,
    `target_type` VARCHAR(50)  DEFAULT NULL,
    `target_id`   INT UNSIGNED DEFAULT NULL,
    `description` TEXT         DEFAULT NULL,
    `ip_address`  VARCHAR(45)  DEFAULT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_actor`   (`actor_type`, `actor_id`),
    INDEX `idx_action`  (`action`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 14. IMPORT LOGS
-- ------------------------------------------------------------
CREATE TABLE `import_logs` (
    `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_id`       INT UNSIGNED NOT NULL,
    `import_type`    ENUM('members','attendance') NOT NULL,
    `file_name`      VARCHAR(255) NOT NULL,
    `total_rows`     INT UNSIGNED NOT NULL DEFAULT 0,
    `success_rows`   INT UNSIGNED NOT NULL DEFAULT 0,
    `failed_rows`    INT UNSIGNED NOT NULL DEFAULT 0,
    `status`         ENUM('processing','completed','failed') NOT NULL DEFAULT 'processing',
    `error_details`  JSON         DEFAULT NULL,
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`),
    INDEX `idx_admin_id` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 15. OFFICE SETTINGS (GPS Geofencing)
-- ------------------------------------------------------------
CREATE TABLE `office_settings` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `office_name`      VARCHAR(150) NOT NULL DEFAULT 'Vibe2Code Headquarters',
    `latitude`         DECIMAL(10, 8) NOT NULL DEFAULT 13.08268020,
    `longitude`        DECIMAL(11, 8) NOT NULL DEFAULT 80.27071840,
    `allowed_radius_m` INT UNSIGNED NOT NULL DEFAULT 100,
    `max_accuracy_m`   INT UNSIGNED NOT NULL DEFAULT 250,
    `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `updated_by`       INT UNSIGNED DEFAULT NULL,
    `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`updated_by`) REFERENCES `admins`(`id`),
    INDEX `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEEDS
-- ============================================================

-- Default admin — password set by setup.php on first run
-- (placeholder hash replaced during setup)
INSERT INTO `admins` (`username`, `email`, `password_hash`, `full_name`) VALUES
('admin', 'admin@vibetrack.local', 'PLACEHOLDER', 'System Administrator');

-- Default attendance settings
INSERT INTO `attendance_settings` (`setting_key`, `setting_value`, `setting_description`) VALUES
('attendance_window_start',      '13:00',        'Attendance QR opening time (1:00 PM in Asia/Kolkata)'),
('attendance_window_end',        '18:00',        'Attendance QR closing time (6:00 PM in Asia/Kolkata)'),
('expected_check_in_time',       '13:00',        'Target expected work start time (1:00 PM in Asia/Kolkata)'),
('slightly_late_threshold_mins', '30',           'Minutes after 1:00 PM considered Slightly Late before Very Late'),
('qr_expiry_minutes',            '60',           'QR code validity in minutes'),
('qr_auto_regenerate',           '0',            'Auto-regenerate expired QR (0=no, 1=yes)'),
('min_session_minutes',          '1',            'Minimum minutes for a valid session'),
('short_session_threshold',      '120',          'Sessions under this (mins) = short comment'),
('long_session_threshold',       '480',          'Sessions over this (mins) = long comment'),
('timezone',                     'Asia/Kolkata', 'Display timezone'),
('app_name',                     'VibeTrack',    'Application name'),
('remember_me_days',             '30',           'Persistent login validity (days)');

