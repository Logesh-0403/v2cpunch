-- =========================================================================
-- VibeTrack Migration: Password Resets & Google OAuth Settings
-- file: database/migrations/004_password_resets_and_google_oauth.sql
-- =========================================================================

CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_type` ENUM('admin','member') NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `token` VARCHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_token` (`token`),
    KEY `idx_user` (`user_type`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `attendance_settings` (`setting_key`, `setting_value`, `setting_description`) VALUES
('google_oauth_client_id',     '', 'Google OAuth 2.0 Client ID for Continue with Google'),
('google_oauth_client_secret', '', 'Google OAuth 2.0 Client Secret for Continue with Google');
