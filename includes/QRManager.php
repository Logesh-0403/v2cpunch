<?php
/**
 * VibeTrack — Fixed QR Code Manager
 * file: includes/QRManager.php
 *
 * Handles creation, storage, fixed persistence, manual admin regeneration,
 * validation, and rendering of attendance QR tokens.
 *
 * Architecture:
 * - QR codes are FIXED & PERMANENT by default (never auto-expire).
 * - Can be printed on paper/stickers or displayed on office tablets.
 * - Only an Administrator can manually change / regenerate the QR in rare security cases.
 */

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

class QRManager
{
    /**
     * Generate a new active QR token row in DB.
     * Optionally deactivates any prior active tokens.
     * If $expiryMinutes is null, the QR is permanent (never expires).
     */
    public static function createToken(PDO $db, int $adminId, ?int $expiryMinutes = null, bool $deactivateOld = true): array
    {
        if ($deactivateOld) {
            $db->prepare("UPDATE qr_tokens SET is_active = 0, deactivated_at = ? WHERE is_active = 1")
               ->execute([nowUTC()]);
        }

        $token = bin2hex(random_bytes(32)); // 64 character hex string
        $expiresAt = ($expiryMinutes && $expiryMinutes > 0) 
            ? gmdate('Y-m-d H:i:s', time() + ($expiryMinutes * 60)) 
            : null;

        $stmt = $db->prepare(
            "INSERT INTO qr_tokens (token, is_active, expires_at, generated_by)
             VALUES (?, 1, ?, ?)"
        );
        $stmt->execute([$token, $expiresAt, $adminId]);
        $tokenId = (int) $db->lastInsertId();

        $desc = ($expiresAt === null) ? "Generated Fixed Permanent Office QR code" : "Generated QR token valid for {$expiryMinutes} mins";
        logActivity($db, 'admin', $adminId, 'generate_qr', 'qr_token', $tokenId, $desc);

        return [
            'id'          => $tokenId,
            'token'       => $token,
            'is_fixed'    => ($expiresAt === null),
            'expires_at'  => $expiresAt,
            'expires_ist' => $expiresAt ? toIST($expiresAt, 'h:i:s A') : 'Permanent (Never Expires)',
            'created_at'  => nowUTC(),
            'created_ist' => toIST(nowUTC(), 'h:i A, d M Y'),
            'scan_count'  => 0,
            'svg'         => self::renderSvg($token)
        ];
    }

    /**
     * Get the currently active fixed QR token, or create one if none exists.
     * Does NOT rotate or expire automatically.
     */
    public static function getActiveToken(PDO $db, int $adminId): array
    {
        $stmt = $db->query(
            "SELECT * FROM qr_tokens 
             WHERE is_active = 1 
             ORDER BY id DESC LIMIT 1"
        );
        $row = $stmt->fetch();

        if ($row) {
            $isFixed = empty($row['expires_at']);
            return [
                'id'          => (int) $row['id'],
                'token'       => $row['token'],
                'is_fixed'    => $isFixed,
                'expires_at'  => $row['expires_at'],
                'expires_ist' => $isFixed ? 'Permanent (Never Expires)' : toIST($row['expires_at'], 'h:i:s A'),
                'created_at'  => $row['created_at'],
                'created_ist' => toIST($row['created_at'], 'h:i A, d M Y'),
                'scan_count'  => (int) $row['scan_count'],
                'svg'         => self::renderSvg($row['token'])
            ];
        }

        // None active, create the initial permanent fixed QR code
        return self::createToken($db, $adminId, null, true);
    }

    /**
     * Toggle or deactivate a QR token.
     */
    public static function toggleActive(PDO $db, int $tokenId, bool $active, int $adminId): bool
    {
        $deactivatedAt = $active ? null : nowUTC();
        $stmt = $db->prepare("UPDATE qr_tokens SET is_active = ?, deactivated_at = ? WHERE id = ?");
        $res = $stmt->execute([$active ? 1 : 0, $deactivatedAt, $tokenId]);

        $action = $active ? 'activate_qr' : 'deactivate_qr';
        logActivity($db, 'admin', $adminId, $action, 'qr_token', $tokenId);
        return $res;
    }

    /**
     * Validate an incoming scanned token (accepts raw token or full scan URL with ?token=...).
     * Returns the token record if valid, or null.
     * Validates against the active fixed token (or unexpired token if expires_at is set).
     */
    public static function validateToken(PDO $db, string $token): ?array
    {
        $cleanToken = trim($token);
        if (stripos($cleanToken, 'token=') !== false) {
            $query = parse_url($cleanToken, PHP_URL_QUERY);
            if ($query) {
                parse_str($query, $params);
                if (!empty($params['token'])) {
                    $cleanToken = trim((string) $params['token']);
                }
            }
        }

        $stmt = $db->prepare(
            "SELECT * FROM qr_tokens 
             WHERE token = ? AND is_active = 1 AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())
             LIMIT 1"
        );
        $stmt->execute([$cleanToken]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Render the token as an SVG QR Code string.
     * Encodes the full member scan URL so standard camera/QR apps open it directly.
     */
    public static function renderSvg(string $token, int $size = 320): string
    {
        $qrPayload = defined('BASE_URL') && BASE_URL !== ''
            ? rtrim(BASE_URL, '/') . '/member/scan.php?token=' . urlencode($token)
            : $token;

        try {
            if (class_exists(QrCode::class) && class_exists(SvgWriter::class)) {
                $qrCode = new QrCode(data: $qrPayload, size: $size, margin: 10);
                $writer = new SvgWriter();
                $result = $writer->write($qrCode);
                return $result->getString();
            }
        } catch (Throwable $e) {
            error_log('Endroid QR Code error: ' . $e->getMessage());
        }

        // Fallback: render SVG with clean vector block
        $safeToken = htmlspecialchars($token);
        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 320" width="{$size}" height="{$size}">
  <rect width="320" height="320" fill="#ffffff" rx="16"/>
  <rect x="20" y="20" width="80" height="80" fill="none" stroke="#6D28D9" stroke-width="12" rx="8"/>
  <rect x="40" y="40" width="40" height="40" fill="#6D28D9" rx="4"/>
  <rect x="220" y="20" width="80" height="80" fill="none" stroke="#6D28D9" stroke-width="12" rx="8"/>
  <rect x="240" y="40" width="40" height="40" fill="#6D28D9" rx="4"/>
  <rect x="20" y="220" width="80" height="80" fill="none" stroke="#6D28D9" stroke-width="12" rx="8"/>
  <rect x="40" y="240" width="40" height="40" fill="#6D28D9" rx="4"/>
  <text x="160" y="165" font-family="sans-serif" font-size="12" fill="#6D28D9" font-weight="bold" text-anchor="middle">VIBETRACK SECURE QR</text>
  <text x="160" y="185" font-family="monospace" font-size="9" fill="#64748B" text-anchor="middle">FIXED TOKEN VALIDATED</text>
</svg>
SVG;
    }
}
