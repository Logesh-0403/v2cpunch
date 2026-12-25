<?php
/**
 * V2C Punch – Google OAuth 2.0 Authentication Helper
 * file: includes/GoogleAuth.php
 *
 * Supports unified "Continue with Google" login for both Admins and Members.
 */

class GoogleAuth
{
    private const AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL    = 'https://oauth2.googleapis.com/token';
    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    /**
     * Load Google OAuth configuration from DB settings with .env fallback.
     */
    public static function getConfig(PDO $db): array
    {
        $clientId = trim(getSetting($db, 'google_oauth_client_id', ''));
        if ($clientId === '') {
            $clientId = trim((string) (getenv('GOOGLE_CLIENT_ID') ?: ''));
        }

        $clientSecret = trim(getSetting($db, 'google_oauth_client_secret', ''));
        if ($clientSecret === '') {
            $clientSecret = trim((string) (getenv('GOOGLE_CLIENT_SECRET') ?: ''));
        }

        $redirectUri = trim((string) (getenv('GOOGLE_REDIRECT_URI') ?: ''));
        if ($redirectUri === '') {
            $redirectUri = rtrim(BASE_URL, '/') . '/google-callback.php';
        }

        return [
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri'  => $redirectUri,
        ];
    }

    /**
     * Check whether Google OAuth credentials are configured.
     */
    public static function isConfigured(PDO $db): bool
    {
        $cfg = self::getConfig($db);
        return $cfg['client_id'] !== '' && $cfg['client_secret'] !== '';
    }

    /**
     * Build Google OAuth 2.0 authorization redirect URL.
     */
    public static function getAuthUrl(PDO $db, string $state): string
    {
        $cfg = self::getConfig($db);
        $params = [
            'client_id'     => $cfg['client_id'],
            'redirect_uri'  => $cfg['redirect_uri'],
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'prompt'        => 'select_account',
            'access_type'   => 'online',
        ];
        return self::AUTH_URL . '?' . http_build_query($params);
    }

    /**
     * Exchange an OAuth authorization code for verified user profile data.
     *
     * @return array{success:bool, message?:string, email?:string, name?:string}
     */
    public static function exchangeCodeForUser(PDO $db, string $code): array
    {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'message' => 'PHP cURL extension is required for Google Sign-In.'];
        }

        $cfg = self::getConfig($db);
        if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return ['success' => false, 'message' => 'Google Sign-In is not configured on this server.'];
        }

        // 1. Exchange authorization code for access token
        $ch = curl_init(self::TOKEN_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'code'          => $code,
                'client_id'     => $cfg['client_id'],
                'client_secret' => $cfg['client_secret'],
                'redirect_uri'  => $cfg['redirect_uri'],
                'grant_type'    => 'authorization_code',
            ]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $tokenRaw = curl_exec($ch);
        $tokenCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'message' => 'Failed to reach Google authentication server: ' . $curlErr];
        }

        $tokenData = json_decode((string) $tokenRaw, true);
        if ($tokenCode < 200 || $tokenCode >= 300 || empty($tokenData['access_token'])) {
            $errDesc = $tokenData['error_description'] ?? ($tokenData['error'] ?? 'Token exchange failed.');
            return ['success' => false, 'message' => 'Google sign-in failed: ' . $errDesc];
        }

        // 2. Fetch verified user profile from OpenID Connect userinfo endpoint
        $ch2 = curl_init(self::USERINFO_URL);
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']],
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $userRaw = curl_exec($ch2);
        $userCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        $curlErr2 = curl_error($ch2);
        curl_close($ch2);

        if ($curlErr2 || $userCode < 200 || $userCode >= 300) {
            return ['success' => false, 'message' => 'Unable to fetch Google account profile.'];
        }

        $userInfo = json_decode((string) $userRaw, true);
        $email = trim((string) ($userInfo['email'] ?? ''));
        $verified = !empty($userInfo['email_verified']);

        if ($email === '' || !$verified) {
            return ['success' => false, 'message' => 'Your Google account must have a verified email address.'];
        }

        return [
            'success' => true,
            'email'   => $email,
            'name'    => trim((string) ($userInfo['name'] ?? '')),
        ];
    }

    /**
     * Sanitize an in-app relative redirect path to prevent open redirects.
     */
    public static function sanitizeRedirect(?string $redirect): string
    {
        $redirect = clean($redirect ?? '');
        if ($redirect === '') {
            return '';
        }
        $basePath = parse_url(BASE_URL, PHP_URL_PATH) ?: '/vibetrack';
        if ($basePath !== '' && strpos($redirect, $basePath) === 0) {
            $redirect = substr($redirect, strlen($basePath));
        }
        $redirect = preg_replace('#^/?vibetrack/#i', '', $redirect);
        $redirect = ltrim($redirect, '/');
        if ($redirect === '' || strpos($redirect, '//') !== false || strpos($redirect, '://') !== false) {
            return '';
        }
        return $redirect;
    }
}
