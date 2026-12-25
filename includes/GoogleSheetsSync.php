<?php
/**
 * V2C LogIn – Real-Time Google Sheets Auto-Sync Engine (Option 3)
 * file: includes/GoogleSheetsSync.php
 *
 * Automatically pushes attendance scan events in real-time to a Google Sheet
 * with automatic monthly tabs (e.g. "November 2026", "December 2026").
 */

class GoogleSheetsSync
{
    /**
     * Check if Google Sheets Real-Time Sync is enabled and configured.
     */
    public static function isEnabled(PDO $db): bool
    {
        $enabled = getSetting($db, 'google_sheets_sync_enabled', '0');
        $url = trim(getSetting($db, 'google_sheets_webhook_url', ''));
        return ($enabled === '1' && !empty($url));
    }

    /**
     * Get the configured Webhook URL.
     */
    public static function getWebhookUrl(PDO $db): string
    {
        return trim(getSetting($db, 'google_sheets_webhook_url', ''));
    }

    /**
     * Push a real-time QR scan event to the Google Sheet.
     * Non-intrusive: Fails silently to prevent blocking the user's scan experience.
     */
    public static function pushScan(PDO $db, array $data): bool
    {
        if (!self::isEnabled($db)) {
            return false;
        }

        $webhookUrl = self::getWebhookUrl($db);
        if (empty($webhookUrl)) {
            return false;
        }

        $payload = [
            'event'       => 'qr_scan',
            'action'      => $data['action'] ?? 'SCAN',
            'date'        => $data['date'] ?? todayIST(),
            'timestamp'   => $data['timestamp'] ?? date('h:i A'),
            'datetime'    => toIST(nowUTC(), 'Y-m-d H:i:s'),
            'member_id'   => $data['member_code'] ?? 'MEMBER',
            'member_name' => $data['member_name'] ?? 'Team Member',
            'status'      => $data['status'] ?? 'Verified',
            'duration'    => $data['duration'] ?? '—',
            'comment'     => $data['comment'] ?? '',
            'location'    => $data['location'] ?? 'On-Site Verified'
        ];

        return self::sendPayload($webhookUrl, $payload);
    }

    /**
     * Test a webhook URL by sending a test ping row.
     */
    public static function testConnection(string $webhookUrl): array
    {
        if (empty(trim($webhookUrl))) {
            return [
                'success' => false,
                'message' => 'Please enter a valid Google Apps Script Webhook URL.'
            ];
        }

        $payload = [
            'event'       => 'test',
            'action'      => 'TEST_PING',
            'date'        => todayIST(),
            'timestamp'   => date('h:i A'),
            'datetime'    => toIST(nowUTC(), 'Y-m-d H:i:s'),
            'member_id'   => 'V2C000',
            'member_name' => 'V2C LogIn Test Ping',
            'status'      => 'Connected Successfully',
            'duration'    => '—',
            'comment'     => 'Real-time Google Sheets auto-sync is active! 🎉',
            'location'    => 'Verified'
        ];

        $ch = curl_init(trim($webhookUrl));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            return [
                'success' => false,
                'message' => 'Connection failed: ' . $curlError
            ];
        }

        if ($httpCode >= 200 && $httpCode < 400) {
            return [
                'success'   => true,
                'message'   => 'Successfully connected to Google Sheet! Test record logged.',
                'http_code' => $httpCode,
                'raw'       => $response
            ];
        }

        return [
            'success'   => false,
            'message'   => "Google Webhook returned HTTP {$httpCode}. Verify your Web App deployment settings.",
            'http_code' => $httpCode
        ];
    }

    /**
     * Execute HTTP POST payload to Google Apps Script Webhook.
     */
    private static function sendPayload(string $url, array $payload): bool
    {
        try {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $result = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            return ($httpCode >= 200 && $httpCode < 400);
        } catch (Throwable $e) {
            error_log('GoogleSheetsSync error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Return ready-to-copy Google Apps Script code snippet for the user.
     * Generates and routes attendance rows into separate monthly tabs (e.g. "November 2026").
     */
    public static function getAppsScriptCode(): string
    {
        return <<<'JS'
/**
 * V2C LogIn – Real-Time Google Sheets Attendance Webhook
 * Multi-Month Architecture: Automatically routes every scan to its monthly tab
 * (e.g. "November 2026", "December 2026", "January 2027").
 */

function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    var ss = SpreadsheetApp.getActiveSpreadsheet();
    
    // Determine monthly sheet name from the scan date (e.g. "November 2026")
    var sheetName = getMonthlySheetName(data.date);
    var sheet = ss.getSheetByName(sheetName);
    
    // Auto-create monthly sheet tab if it doesn't exist yet
    if (!sheet) {
      var active = ss.getActiveSheet();
      // If current sheet is default empty sheet, rename it; otherwise insert a new tab
      if (active && active.getLastRow() === 0 && ss.getSheets().length === 1) {
        active.setName(sheetName);
        sheet = active;
      } else {
        sheet = ss.insertSheet(sheetName);
      }
    }
    
    // Auto-create styled Navy header row if sheet is fresh/empty
    if (sheet.getLastRow() === 0) {
      sheet.appendRow([
        "Timestamp",
        "Date",
        "Time",
        "Member ID",
        "Full Name",
        "Action",
        "Punctuality / Status",
        "Duration",
        "Punchline / Comment",
        "Location Verification"
      ]);
      
      var headerRange = sheet.getRange(1, 1, 1, 10);
      headerRange.setBackground("#13264A");
      headerRange.setFontColor("#FFFFFF");
      headerRange.setFontWeight("bold");
      headerRange.setHorizontalAlignment("center");
      sheet.setFrozenRows(1);
    }
    
    // Handle test connection ping
    if (data.event === "test") {
      sheet.appendRow([
        new Date().toLocaleString("en-IN", { timeZone: "Asia/Kolkata" }),
        data.date || "TEST-DATE",
        data.timestamp || "TEST-TIME",
        data.member_id || "V2C000",
        data.member_name || "Test Connection",
        "TEST_PING",
        "Connected Successfully",
        "—",
        data.comment || "Real-time Google Sheets auto-sync is active! 🎉",
        "Verified"
      ]);
      
      var testRowIdx = sheet.getLastRow();
      var testBadge = sheet.getRange(testRowIdx, 6);
      testBadge.setBackground("#FEF3C7");
      testBadge.setFontColor("#92400E");
      testBadge.setFontWeight("bold");
      
      for (var c = 1; c <= 10; c++) {
        sheet.autoResizeColumn(c);
      }
      
      return ContentService.createTextOutput(JSON.stringify({
        status: "success",
        sheet: sheetName,
        message: "Test event logged in tab: " + sheetName
      })).setMimeType(ContentService.MimeType.JSON);
    }
    
    // Append real-time scan row
    var row = [
      new Date().toLocaleString("en-IN", { timeZone: "Asia/Kolkata" }),
      data.date || "",
      data.timestamp || "",
      data.member_id || "",
      data.member_name || "",
      data.action || "",
      data.status || "",
      data.duration || "—",
      data.comment || "",
      data.location || "Verified"
    ];
    
    sheet.appendRow(row);
    var newRowIndex = sheet.getLastRow();
    
    // Highlight action column (Check-In = Soft Lime, Check-Out = Soft Indigo)
    var actionCell = sheet.getRange(newRowIndex, 6);
    if (data.action === "CHECK_IN") {
      actionCell.setBackground("#EBF8DA");
      actionCell.setFontColor("#2E5388");
      actionCell.setFontWeight("bold");
    } else if (data.action === "CHECK_OUT") {
      actionCell.setBackground("#E0E7FF");
      actionCell.setFontColor("#4338CA");
      actionCell.setFontWeight("bold");
    }
    
    // Auto-fit column widths
    for (var col = 1; col <= 10; col++) {
      sheet.autoResizeColumn(col);
    }
    
    return ContentService.createTextOutput(JSON.stringify({
      status: "success",
      sheet: sheetName,
      row: newRowIndex
    })).setMimeType(ContentService.MimeType.JSON);
    
  } catch (err) {
    return ContentService.createTextOutput(JSON.stringify({
      status: "error",
      message: err.toString()
    })).setMimeType(ContentService.MimeType.JSON);
  }
}

/**
 * Convert "YYYY-MM-DD" to monthly tab label (e.g. "November 2026")
 */
function getMonthlySheetName(dateStr) {
  var d = new Date();
  if (dateStr && typeof dateStr === "string") {
    var parts = dateStr.split("-");
    if (parts.length === 3) {
      d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
    }
  }
  var months = [
    "January", "February", "March", "April", "May", "June",
    "July", "August", "September", "October", "November", "December"
  ];
  return months[d.getMonth()] + " " + d.getFullYear();
}
JS;
    }
}
