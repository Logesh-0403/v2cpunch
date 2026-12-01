<?php
/**
 * VibeTrack – Office Location Verification & Geofencing Manager
 * file: includes/LocationManager.php
 *
 * Implements server-side GPS geofencing verification:
 * - Haversine distance formula (in meters)
 * - Proximity validation against registered office coordinates
 * - Accuracy threshold validation
 * - Server-authoritative calculation (never trust client distance)
 */

class LocationManager
{
    /**
     * Fetch active office location settings from database.
     */
    public static function getOfficeSettings(PDO $db): array
    {
        $stmt = $db->query("SELECT * FROM office_settings WHERE id = 1 LIMIT 1");
        $settings = $stmt->fetch();

        if (!$settings) {
            // Fallback default office settings if unseeded
            return [
                'id'               => 1,
                'office_name'      => 'Vibe2Code Headquarters',
                'latitude'         => 13.08268020,
                'longitude'        => 80.27071840,
                'allowed_radius_m' => 100,
                'max_accuracy_m'   => 80,
                'is_active'        => 1
            ];
        }

        return $settings;
    }

    /**
     * Calculate great-circle distance between two GPS coordinates using the Haversine formula.
     * Returns distance in meters (rounded to nearest integer).
     */
    public static function calculateDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $earthRadius = 6371000; // Earth's mean radius in meters

        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lon1);
        $latTo   = deg2rad($lat2);
        $lonTo   = deg2rad($lon2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(
            pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)
        ));

        return (int) round($angle * $earthRadius);
    }

    /**
     * Validate reported GPS coordinates against registered office geofence.
     *
     * @param PDO $db
     * @param float|null $userLat
     * @param float|null $userLon
     * @param float|null $accuracyMeters
     * @return array Verification result with status, distances, and descriptive message.
     */
    public static function verifyLocation(PDO $db, ?float $userLat, ?float $userLon, ?float $accuracyMeters = null): array
    {
        $office = self::getOfficeSettings($db);

        // 1. If geofencing is deactivated by administrator, bypass verification
        if (empty($office['is_active'])) {
            return [
                'enabled'          => false,
                'verified'         => true,
                'distance_m'       => null,
                'accuracy_m'       => null,
                'allowed_radius_m' => (int) $office['allowed_radius_m'],
                'office_name'      => $office['office_name'],
                'message'          => 'Office geofencing is currently inactive.'
            ];
        }

        // 2. Validate presence of coordinates
        if ($userLat === null || $userLon === null) {
            return [
                'enabled'          => true,
                'verified'         => false,
                'error_code'       => 'missing_coordinates',
                'distance_m'       => null,
                'accuracy_m'       => null,
                'allowed_radius_m' => (int) $office['allowed_radius_m'],
                'office_name'      => $office['office_name'],
                'message'          => 'GPS location was not provided. Location verification is mandatory to record attendance.'
            ];
        }

        // 3. Validate coordinate bounds
        if ($userLat < -90.0 || $userLat > 90.0 || $userLon < -180.0 || $userLon > 180.0) {
            return [
                'enabled'          => true,
                'verified'         => false,
                'error_code'       => 'invalid_coordinates',
                'distance_m'       => null,
                'accuracy_m'       => null,
                'allowed_radius_m' => (int) $office['allowed_radius_m'],
                'office_name'      => $office['office_name'],
                'message'          => 'Invalid GPS coordinates detected.'
            ];
        }

        // 4. Validate GPS signal accuracy threshold
        $maxAccuracy = (int) ($office['max_accuracy_m'] ?? 80);
        if ($accuracyMeters !== null && $accuracyMeters > $maxAccuracy && $maxAccuracy > 0) {
            return [
                'enabled'          => true,
                'verified'         => false,
                'error_code'       => 'poor_accuracy',
                'distance_m'       => null,
                'accuracy_m'       => (int) round($accuracyMeters),
                'max_accuracy_m'   => $maxAccuracy,
                'allowed_radius_m' => (int) $office['allowed_radius_m'],
                'office_name'      => $office['office_name'],
                'message'          => "GPS accuracy is too weak (±" . round($accuracyMeters) . "m, required < {$maxAccuracy}m). Please move closer to a window or outdoors and retry."
            ];
        }

        // 5. Server-side Haversine distance calculation
        $officeLat = (float) $office['latitude'];
        $officeLon = (float) $office['longitude'];
        $distanceMeters = self::calculateDistanceMeters($officeLat, $officeLon, $userLat, $userLon);
        $allowedRadius = (int) $office['allowed_radius_m'];

        if ($distanceMeters <= $allowedRadius) {
            return [
                'enabled'          => true,
                'verified'         => true,
                'distance_m'       => $distanceMeters,
                'accuracy_m'       => ($accuracyMeters !== null) ? (int) round($accuracyMeters) : null,
                'allowed_radius_m' => $allowedRadius,
                'office_name'      => $office['office_name'],
                'message'          => "Location verified! You are {$distanceMeters}m from {$office['office_name']} (permitted: {$allowedRadius}m)."
            ];
        }

        // 6. Outside allowed radius
        return [
            'enabled'          => true,
            'verified'         => false,
            'error_code'       => 'outside_radius',
            'distance_m'       => $distanceMeters,
            'accuracy_m'       => ($accuracyMeters !== null) ? (int) round($accuracyMeters) : null,
            'allowed_radius_m' => $allowedRadius,
            'office_name'      => $office['office_name'],
            'can_request_exception' => true,
            'message'          => "You are {$distanceMeters}m away from {$office['office_name']}. Permitted radius is {$allowedRadius}m."
        ];
    }
}

