<?php
/**
 * V2C LogIn – Google Sheets Webhook Connection Test API
 * file: api/google-sheets-test.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/GoogleSheetsSync.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed', null, 405);
}

requireAdmin();
csrfVerify();

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$webhookUrl = trim($input['webhook_url'] ?? '');

$db = getDB();
if (empty($webhookUrl)) {
    $webhookUrl = GoogleSheetsSync::getWebhookUrl($db);
}

if (empty($webhookUrl)) {
    jsonResponse(false, 'Please provide or save a Google Apps Script Webhook URL first.');
}

$result = GoogleSheetsSync::testConnection($webhookUrl);

if (!empty($result['success'])) {
    jsonResponse(true, $result['message'], $result);
} else {
    jsonResponse(false, $result['message'] ?? 'Failed to connect to Google Sheets Webhook.', $result, 400);
}

