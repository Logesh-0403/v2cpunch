<?php
/**
 * VibeTrack – CSRF Protection
 * file: includes/csrf.php
 *
 * Synchronizer token pattern.
 * Every state-changing request (POST/PUT/DELETE) must carry a valid CSRF token.
 */

/**
 * Generate (or retrieve existing) CSRF token for this session.
 */
function csrfToken(): string
{
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

/**
 * Output a hidden CSRF input field — use inside every <form>.
 */
function csrfField(): string
{
    return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . htmlspecialchars(csrfToken()) . '">';
}

/**
 * Output just the token value (for AJAX meta tag or JS variable).
 */
function csrfMeta(): string
{
    return '<meta name="csrf-token" content="' . htmlspecialchars(csrfToken()) . '">';
}

/**
 * Validate the CSRF token from a form submission or AJAX header.
 * Accepts token from POST body OR from X-CSRF-Token header.
 *
 * @throws RuntimeException on invalid token
 */
function csrfVerify(): void
{
    $submitted = $_POST[CSRF_TOKEN_NAME]
              ?? $_SERVER['HTTP_X_CSRF_TOKEN']
              ?? '';

    if (empty($submitted) || !hash_equals(csrfToken(), $submitted)) {
        http_response_code(403);
        if (isAjaxRequest()) {
            jsonResponse(false, 'Invalid CSRF token. Please refresh the page.', [], 403);
        }
        die('<h2>403 – Invalid CSRF Token</h2><p>Please <a href="javascript:history.back()">go back</a> and try again.</p>');
    }
}

/**
 * Rotate the CSRF token after successful sensitive operations.
 */
function csrfRotate(): void
{
    $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
}

