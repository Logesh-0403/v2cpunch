-- =========================================================================
-- VibeTrack Migration: GPS Geofencing & Office Location Verification
-- file: database/migrations/003_gps_geofencing.sql
-- =========================================================================

-- 1. Office Location Settings Table
CREATE TABLE IF NOT EXISTS office_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    office_name VARCHAR(150) NOT NULL DEFAULT 'Vibe2Code Headquarters',
    latitude DECIMAL(10, 8) NOT NULL DEFAULT 13.08268020,
    longitude DECIMAL(11, 8) NOT NULL DEFAULT 80.27071840,
    allowed_radius_m INT UNSIGNED NOT NULL DEFAULT 100,
    max_accuracy_m INT UNSIGNED NOT NULL DEFAULT 80,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default office location if table is empty
INSERT INTO office_settings (id, office_name, latitude, longitude, allowed_radius_m, max_accuracy_m, is_active)
VALUES (1, 'Vibe2Code Headquarters', 13.08268020, 80.27071840, 100, 80, 1)
ON DUPLICATE KEY UPDATE id=id;

-- 2. Extend attendance table with location verification columns
ALTER TABLE attendance 
ADD COLUMN IF NOT EXISTS location_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER is_corrected,
ADD COLUMN IF NOT EXISTS location_distance_m INT UNSIGNED NULL AFTER location_verified,
ADD COLUMN IF NOT EXISTS location_accuracy_m INT UNSIGNED NULL AFTER location_distance_m,
ADD COLUMN IF NOT EXISTS latitude DECIMAL(10, 8) NULL AFTER location_accuracy_m,
ADD COLUMN IF NOT EXISTS longitude DECIMAL(11, 8) NULL AFTER latitude;

-- 3. Extend correction_requests table with location exception columns
ALTER TABLE correction_requests
ADD COLUMN IF NOT EXISTS latitude DECIMAL(10, 8) NULL AFTER reason,
ADD COLUMN IF NOT EXISTS longitude DECIMAL(11, 8) NULL AFTER latitude,
ADD COLUMN IF NOT EXISTS distance_m INT UNSIGNED NULL AFTER longitude,
ADD COLUMN IF NOT EXISTS accuracy_m INT UNSIGNED NULL AFTER distance_m;

