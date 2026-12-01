<?php
/**
 * VibeTrack – Excel Importer Engine
 * file: includes/ExcelImporter.php
 *
 * Imports members and historical attendance from Excel (.xlsx/.xls/.csv).
 * Supports template generation and detailed row-by-row validation.
 */

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . '/functions.php';

class ExcelImporter
{
    /**
     * Generate Styled Member Import Template (.xlsx) with optional custom row count and auto-sequenced IDs
     */
    public static function downloadMemberTemplate(?PDO $db = null, int $rowsCount = 10, bool $autoIds = true): void
    {
        $rowsCount = max(1, min(200, $rowsCount));

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Member Import');

        // Headers
        $headers = ['Member ID', 'Full Name', 'Email', 'Phone', 'Role', 'Status'];
        $sheet->fromArray([$headers], NULL, 'A1');

        // Style header row matching V2C LogIn navy theme
        $sheet->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '13264A'],
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->freezePane('A2');

        // Compute next sequential Member ID from DB if enabled
        $prefix = defined('MEMBER_ID_PREFIX') ? MEMBER_ID_PREFIX : 'V2C';
        $padding = defined('MEMBER_ID_PADDING') ? (int) MEMBER_ID_PADDING : 3;
        $nextNum = 1;
        if ($db !== null && $autoIds) {
            $stmt = $db->prepare("SELECT member_id FROM members WHERE member_id LIKE ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$prefix . '%']);
            $last = $stmt->fetchColumn();
            if ($last) {
                $nextNum = ((int) substr($last, strlen($prefix))) + 1;
            }
        }

        for ($i = 0; $i < $rowsCount; $i++) {
            $r = $i + 2;
            if ($autoIds) {
                $code = $prefix . str_pad((string) ($nextNum + $i), $padding, '0', STR_PAD_LEFT);
                $sheet->setCellValueExplicit('A' . $r, $code, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $sheet->setCellValue('F' . $r, 'Active');
        }

        $lastRow = $rowsCount + 1;
        // Status dropdown validation (Active, Inactive)
        $validation = $sheet->getCell('F2')->getDataValidation();
        $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
        $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_INFORMATION);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setShowErrorMessage(true);
        $validation->setShowDropDown(true);
        $validation->setPromptTitle('Member Status');
        $validation->setPrompt('Select Active or Inactive');
        $validation->setFormula1('"Active,Inactive"');
        $sheet->setDataValidation("F2:F{$lastRow}", $validation);

        $sheet->getColumnDimension('A')->setWidth(14);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(28);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(22);
        $sheet->getColumnDimension('F')->setWidth(14);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment;filename=\"v2c_member_template_{$rowsCount}rows.xlsx\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Process Uploaded Member Excel File
     */
    public static function importMembers(PDO $db, string $filePath, int $adminId): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        if (count($rows) < 2) {
            return ['success' => false, 'message' => 'The uploaded file contains no data rows.'];
        }

        $headerRow = array_shift($rows); // Remove header
        $successCount = 0;
        $failedCount = 0;
        $errors = [];
        $createdMembers = [];

        // Begin Transaction
        $db->beginTransaction();

        try {
            // Create import log record
            $logStmt = $db->prepare(
                "INSERT INTO import_logs (admin_id, import_type, file_name, total_rows, status)
                 VALUES (?, 'members', ?, ?, 'processing')"
            );
            $logStmt->execute([$adminId, basename($filePath), count($rows)]);
            $batchId = (int) $db->lastInsertId();

            $insertStmt = $db->prepare(
                "INSERT INTO members 
                 (member_id, full_name, email, phone, role, password_hash, temp_password, must_change_pwd, is_active, import_batch_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)"
            );

            $checkStmt = $db->prepare("SELECT id FROM members WHERE member_id = ? OR email = ?");

            $rowIdx = 2;
            foreach ($rows as $row) {
                $mCode = clean($row['A'] ?? '');
                $name  = clean($row['B'] ?? '');
                $email = clean($row['C'] ?? '');
                $phone = clean($row['D'] ?? '');
                $role  = clean($row['E'] ?? 'Member');
                $statusStr = strtolower(clean($row['F'] ?? 'active'));
                $isActive = ($statusStr === 'inactive' || $statusStr === '0') ? 0 : 1;

                if (empty($name) || empty($email)) {
                    $errors[] = "Row {$rowIdx}: Name and Email are required.";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }

                if (!isValidEmail($email)) {
                    $errors[] = "Row {$rowIdx}: Invalid email format ({$email}).";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }

                // If Member ID is blank, auto-generate next sequence
                if (empty($mCode)) {
                    $mCode = generateMemberId($db);
                }

                // Check duplicates
                $checkStmt->execute([$mCode, $email]);
                if ($checkStmt->fetch()) {
                    $errors[] = "Row {$rowIdx}: Member ID {$mCode} or Email {$email} already exists.";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }

                // Generate temporary password
                $tempPassword = generateTempPassword();
                $passwordHash = password_hash($tempPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);

                $insertStmt->execute([
                    $mCode, $name, $email, $phone ?: null, $role ?: 'Member',
                    $passwordHash, $tempPassword, $isActive, $batchId
                ]);

                $createdMembers[] = [
                    'member_id'     => $mCode,
                    'full_name'     => $name,
                    'email'         => $email,
                    'temp_password' => $tempPassword
                ];

                $successCount++;
                $rowIdx++;
            }

            // Update import log
            $db->prepare(
                "UPDATE import_logs 
                 SET success_rows = ?, failed_rows = ?, status = 'completed', error_details = ? 
                 WHERE id = ?"
            )->execute([$successCount, $failedCount, json_encode($errors), $batchId]);

            $db->commit();

            logActivity($db, 'admin', $adminId, 'import_members', 'import_log', $batchId, "Imported {$successCount} members");

            return [
                'success'       => true,
                'total'         => count($rows),
                'imported'      => $successCount,
                'failed'        => $failedCount,
                'errors'        => $errors,
                'members'       => $createdMembers
            ];
        } catch (Throwable $e) {
            $db->rollBack();
            error_log('Import members error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Import failed: ' . $e->getMessage()];
        }
    }

    /**
     * Generate Blank Comments Import Template
     */
    public static function downloadCommentsTemplate(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Comments Import');

        // Headers
        $headers = ['Comment', 'Category', 'Status'];
        $sheet->fromArray([$headers], NULL, 'A1');

        // Examples for the 3 categories
        $samples = [
            ['Arrived like a champion right on time! 🏆', 'On-Time Entry', 'Active'],
            ['Almost on time! That still counts in our book. 😉', 'Slightly Late Entry', 'Active'],
            ['Better late than never! Welcome to the grind. 🚀', 'Very Late Entry', 'Active'],
        ];
        $sheet->fromArray($samples, NULL, 'A2');

        foreach (range('A', 'C') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="vibetrack_comments_template.xlsx"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Process Uploaded Funny Comments Excel File
     */
    public static function importComments(PDO $db, string $filePath, int $adminId): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        if (count($rows) < 2) {
            return ['success' => false, 'message' => 'The uploaded file contains no comment rows.'];
        }

        $headerRow = array_shift($rows); // Remove header
        $successCount = 0;
        $failedCount = 0;
        $errors = [];
        $createdComments = [];

        $db->beginTransaction();

        try {
            $checkStmt = $db->prepare("SELECT id FROM comments WHERE content = ?");
            $insertStmt = $db->prepare(
                "INSERT INTO comments (content, category, is_active, created_by)
                 VALUES (?, ?, ?, ?)"
            );

            $rowIdx = 2;
            $seenInBatch = [];

            foreach ($rows as $row) {
                $content   = clean($row['A'] ?? '');
                $catRaw    = strtolower(trim((string)($row['B'] ?? '')));
                $statusRaw = strtolower(trim((string)($row['C'] ?? 'active')));
                $isActive  = ($statusRaw === 'inactive' || $statusRaw === '0') ? 0 : 1;

                if (empty($content)) {
                    $errors[] = "Row {$rowIdx}: Comment content cannot be empty.";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }

                // Map category strictly to on_time, slightly_late, very_late
                $category = null;
                if (strpos($catRaw, 'on') !== false) {
                    $category = 'on_time';
                } elseif (strpos($catRaw, 'slightly') !== false) {
                    $category = 'slightly_late';
                } elseif (strpos($catRaw, 'very') !== false) {
                    $category = 'very_late';
                }

                if (!$category) {
                    $errors[] = "Row {$rowIdx}: Invalid category '{$row['B']}'. Must be 'On-Time Entry', 'Slightly Late Entry', or 'Very Late Entry'.";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }

                // Deduplicate within batch
                if (isset($seenInBatch[$content])) {
                    $errors[] = "Row {$rowIdx}: Duplicate comment within the uploaded file.";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }
                $seenInBatch[$content] = true;

                // Deduplicate against database
                $checkStmt->execute([$content]);
                if ($checkStmt->fetch()) {
                    $errors[] = "Row {$rowIdx}: Comment already exists in database.";
                    $failedCount++;
                    $rowIdx++;
                    continue;
                }

                $insertStmt->execute([$content, $category, $isActive, $adminId]);
                $newId = (int) $db->lastInsertId();

                $createdComments[] = [
                    'id'            => $newId,
                    'content'       => $content,
                    'category'      => $category,
                    'category_name' => CommentEngine::getCategoryName($category),
                    'is_active'     => $isActive
                ];

                $successCount++;
                $rowIdx++;
            }

            $db->commit();
            logActivity($db, 'admin', $adminId, 'bulk_import_comments', 'comments', null, "Bulk imported {$successCount} funny comments");

            return [
                'success'       => true,
                'total'         => count($rows),
                'imported'      => $successCount,
                'failed'        => $failedCount,
                'errors'        => $errors,
                'comments'      => $createdComments
            ];
        } catch (Throwable $e) {
            $db->rollBack();
            error_log('Import comments error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Import failed: ' . $e->getMessage()];
        }
    }

    /**
     * Parse flexible date header values (YYYY-MM-DD, DD-MM-YYYY, DD/MM/YYYY, Excel serial numbers, etc.)
     */
    public static function parseFlexibleDate($value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Excel numeric serial date
        if (is_numeric($value)) {
            $num = (float) $value;
            if ($num >= 25569 && $num <= 80000) {
                try {
                    return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($num)->format('Y-m-d');
                } catch (Throwable $e) {
                    return null;
                }
            }
            return null;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        // Fast-path canonical YYYY-MM-DD
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            $dt = DateTime::createFromFormat('Y-m-d', $str);
            return ($dt && $dt->format('Y-m-d') === $str) ? $str : null;
        }

        $formats = ['Y/m/d', 'd-m-Y', 'd/m/Y', 'd-M-Y', 'd-M-y', 'j-M-Y', 'j-M-y', 'm/d/Y', 'Y-m-d H:i:s'];
        foreach ($formats as $fmt) {
            $dt = DateTime::createFromFormat('!' . $fmt, $str);
            if ($dt && $dt->format($fmt) === $str) {
                return $dt->format('Y-m-d');
            }
        }

        // Fallback strtotime only if string contains date separators and letters/digits (avoid plain numbers/words)
        if (preg_match('/[\/\-]/', $str) && preg_match('/\d/', $str)) {
            $ts = strtotime($str);
            if ($ts !== false) {
                return date('Y-m-d', $ts);
            }
        }

        return null;
    }

    /**
     * Download Custom Attendance Matrix Template (.xlsx) with any number of days (e.g. 10, 20, 30, etc.)
     * Pre-populates all active members from the database.
     */
    public static function downloadMonthlyMatrixTemplate(PDO $db, ?string $startDate = null, ?int $days = null): void
    {
        $parsedStart = self::parseFlexibleDate($startDate) ?? date('Y-m-01');
        if ($days === null || $days < 1) {
            $days = (int) date('t', strtotime($parsedStart));
        }
        $days = max(1, min(366, $days));

        $dates = [];
        $baseTs = strtotime($parsedStart);
        for ($d = 0; $d < $days; $d++) {
            $dates[] = date('Y-m-d', strtotime("+{$d} days", $baseTs));
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Attendance Matrix');

        // Header Row: S.No, Member ID, Name, <Dates...>
        $headers = array_merge(['S.No', 'Member ID', 'Name'], $dates);
        $colIdx = 1;
        foreach ($headers as $h) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $cell = $sheet->getCell($colLetter . '1');
            $cell->setValueExplicit((string) $h, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $cell->getStyle()->getNumberFormat()->setFormatCode('@');
            $colIdx++;
        }

        // Fetch active members from DB
        $dbMembers = $db->query("SELECT member_id, full_name FROM members WHERE is_active = 1 ORDER BY member_id ASC")->fetchAll();
        if (empty($dbMembers)) {
            $dbMembers = [
                ['member_id' => 'V2C001', 'full_name' => 'Sample Member A'],
                ['member_id' => 'V2C002', 'full_name' => 'Sample Member B'],
            ];
        }

        $rowNum = 2;
        $sNo = 1;
        foreach ($dbMembers as $m) {
            $sheet->setCellValue('A' . $rowNum, $sNo);
            $sheet->setCellValueExplicit('B' . $rowNum, (string) $m['member_id'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $rowNum, (string) $m['full_name']);
            $rowNum++;
            $sNo++;
        }
        $lastRow = $rowNum - 1;
        $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));

        // Style header row
        $sheet->getStyle("A1:{$lastColLetter}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '13264A'],
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        // Column widths & freeze panes (keep S.No, Member ID, Name & header frozen)
        $sheet->getColumnDimension('A')->setWidth(7);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(24);
        for ($c = 4; $c <= count($headers); $c++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setWidth(13);
        }
        $sheet->freezePane('D2');

        // Add dropdown validation (P, A, H) on all date cells
        if ($lastRow >= 2 && count($headers) >= 4) {
            $validation = $sheet->getCell('D2')->getDataValidation();
            $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST);
            $validation->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_INFORMATION);
            $validation->setAllowBlank(true);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(true);
            $validation->setShowDropDown(true);
            $validation->setErrorTitle('Invalid Attendance Code');
            $validation->setError('Use P (Present), A (Absent), or H (Holiday).');
            $validation->setPromptTitle('Attendance Status');
            $validation->setPrompt('Enter P = Present, A = Absent, H = Holiday');
            $validation->setFormula1('"P,A,H"');
            $sheet->setDataValidation("D2:{$lastColLetter}{$lastRow}", $validation);

            $sheet->getStyle("D2:{$lastColLetter}{$lastRow}")->getAlignment()->setHorizontal(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
            );
        }

        $safeStart = str_replace('-', '', $parsedStart);
        $filename = "v2c_attendance_matrix_{$safeStart}_{$days}days.xlsx";

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Process Uploaded Attendance Matrix (CSV/XLSX)
     * Supports both:
     * - S.No, Member ID, Name, <any date columns...>
     * - S.No, Name, <any date columns...>
     * Supports any number of days (10, 20, 30, etc.) and flexible date formats.
     */
    public static function importMonthlyAttendanceMatrix(PDO $db, string $filePath, int $adminId): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        // Use formatted=false so Excel serial dates remain numeric and parse cleanly, while strings stay strings
        $rawRows = $sheet->toArray(null, true, false, false);

        if (count($rawRows) < 2) {
            return ['success' => false, 'message' => 'The uploaded file is empty.'];
        }

        $headerRow = $rawRows[0];
        $col1Header = strtolower(trim((string) ($headerRow[1] ?? '')));
        $hasMemberIdCol = in_array($col1Header, ['member id', 'member_id', 'memberid', 'id', 'code'], true);
        $nameColIdx = $hasMemberIdCol ? 2 : 1;
        $firstDateColIdx = $hasMemberIdCol ? 3 : 2;

        // Collect all valid date columns starting from $firstDateColIdx (works for 10, 20, 30, or any count)
        $dateColumns = [];
        for ($c = $firstDateColIdx; $c < count($headerRow); $c++) {
            $parsedDate = self::parseFlexibleDate($headerRow[$c] ?? null);
            if ($parsedDate !== null) {
                $dateColumns[$c] = $parsedDate;
            }
        }

        if (empty($dateColumns)) {
            return [
                'success' => false,
                'message' => 'No valid date columns (e.g. YYYY-MM-DD or DD-MM-YYYY) found in the header row.'
            ];
        }

        // Fetch all active members from DB and build lookup maps
        $dbMembers = $db->query("SELECT id, member_id, full_name FROM members WHERE is_active = 1")->fetchAll();
        $byMemberCode = [];
        $byName = [];
        foreach ($dbMembers as $dm) {
            $byMemberCode[strtoupper(trim($dm['member_id']))] = $dm;
            $normName = preg_replace('/\s+/', ' ', strtolower(trim($dm['full_name'])));
            $byName[$normName] = $dm;
        }

        $matchedMembers = [];
        $memberSummaries = [];
        $totalPresentAdded = 0;
        $totalPresentUpdated = 0;
        $unmatchedRows = [];

        $db->beginTransaction();

        try {
            $checkStmt = $db->prepare("SELECT id FROM attendance WHERE member_id = ? AND session_date = ? LIMIT 1");
            $insertStmt = $db->prepare(
                "INSERT INTO attendance 
                   (member_id, session_date, check_in_at, check_out_at, duration_mins, location_verified, notes)
                 VALUES 
                   (?, ?, ?, ?, 300, 1, 'Imported from Attendance Matrix')"
            );
            $updateStmt = $db->prepare(
                "UPDATE attendance 
                 SET check_in_at = COALESCE(check_in_at, ?),
                     check_out_at = COALESCE(check_out_at, ?),
                     duration_mins = COALESCE(duration_mins, 300),
                     location_verified = 1,
                     notes = CONCAT(COALESCE(notes, ''), ' [Verified via Matrix Import]')
                 WHERE id = ?"
            );

            // Iterate member rows
            for ($r = 1; $r < count($rawRows); $r++) {
                $row = $rawRows[$r];
                $col0 = trim((string) ($row[0] ?? ''));
                $memberCodeCell = $hasMemberIdCol ? strtoupper(trim((string) ($row[1] ?? ''))) : '';
                $name = trim((string) ($row[$nameColIdx] ?? ''));

                // Stop when encountering summary rows
                if (stripos($name, 'Daily Present') !== false || stripos($name, 'MONTH SUMMARY') !== false ||
                    stripos($col0, 'Daily Present') !== false || stripos($col0, 'MONTH SUMMARY') !== false) {
                    break;
                }
                if ($col0 === '' && $memberCodeCell === '' && $name === '') {
                    continue;
                }
                if ($name === '' && $memberCodeCell === '') {
                    continue;
                }

                // Match by Member ID first (when present), then exact normalized Full Name
                $matchedMember = null;
                if ($memberCodeCell !== '' && isset($byMemberCode[$memberCodeCell])) {
                    $matchedMember = $byMemberCode[$memberCodeCell];
                } elseif ($name !== '') {
                    $normName = preg_replace('/\s+/', ' ', strtolower($name));
                    if (isset($byName[$normName])) {
                        $matchedMember = $byName[$normName];
                    }
                }

                if (!$matchedMember) {
                    $label = $memberCodeCell ? "{$memberCodeCell} / {$name}" : $name;
                    $unmatchedRows[] = "Row " . ($r + 1) . ": '{$label}' could not be matched to an active member.";
                    continue;
                }

                $memberId = (int) $matchedMember['id'];
                $matchedMembers[$memberId] = $matchedMember['full_name'];

                $presentCount = 0;
                $absentCount = 0;
                $workingDaysCount = 0;

                // Loop over date columns
                foreach ($dateColumns as $colIdx => $dateStr) {
                    $rawStatus = strtoupper(trim((string) ($row[$colIdx] ?? '')));

                    if ($rawStatus === 'P' || $rawStatus === 'PRESENT' || $rawStatus === '1') {
                        $workingDaysCount++;
                        $presentCount++;

                        // 1:00 PM to 6:00 PM IST converted to UTC
                        $ciUTC = toUTC("{$dateStr} 13:00:00");
                        $coUTC = toUTC("{$dateStr} 18:00:00");

                        $checkStmt->execute([$memberId, $dateStr]);
                        $existing = $checkStmt->fetch();

                        if ($existing) {
                            $updateStmt->execute([$ciUTC, $coUTC, $existing['id']]);
                            $totalPresentUpdated++;
                        } else {
                            $insertStmt->execute([$memberId, $dateStr, $ciUTC, $coUTC]);
                            $totalPresentAdded++;
                        }
                    } elseif ($rawStatus === 'A' || $rawStatus === 'ABSENT' || $rawStatus === '0') {
                        $workingDaysCount++;
                        $absentCount++;
                    }
                }

                $memberSummaries[] = [
                    's_no'         => is_numeric($col0) ? (int) $col0 : (count($memberSummaries) + 1),
                    'member_id'    => $matchedMember['member_id'],
                    'full_name'    => $matchedMember['full_name'],
                    'working_days' => $workingDaysCount,
                    'present'      => $presentCount,
                    'absent'       => $absentCount,
                    'percentage'   => $workingDaysCount > 0 ? ($presentCount / $workingDaysCount) : 0,
                ];
            }

            // The total number of working days is common to all (highest present count among all members)
            $maxPresent = 0;
            foreach ($memberSummaries as $ms) {
                if ($ms['present'] > $maxPresent) {
                    $maxPresent = $ms['present'];
                }
            }
            if ($maxPresent > 0) {
                foreach ($memberSummaries as &$ms) {
                    $ms['working_days'] = $maxPresent;
                    $ms['absent'] = max(0, $maxPresent - $ms['present']);
                    $ms['percentage'] = round($ms['present'] / $maxPresent, 4);
                }
                unset($ms);
            }

            // Create Import Log ('attendance' matches ENUM('members','attendance') in schema)
            $logStmt = $db->prepare(
                "INSERT INTO import_logs (admin_id, import_type, file_name, total_rows, success_rows, failed_rows, status, error_details)
                 VALUES (?, 'attendance', ?, ?, ?, ?, 'completed', ?)"
            );
            $totalProcessed = $totalPresentAdded + $totalPresentUpdated;
            $logStmt->execute([
                $adminId,
                basename($filePath),
                count($rawRows) - 1,
                $totalProcessed,
                count($unmatchedRows),
                json_encode($unmatchedRows)
            ]);

            $db->commit();

            $daysTotal = count($dateColumns);
            logActivity(
                $db, 'admin', $adminId, 'import_monthly_matrix', 'attendance', 0,
                "Imported attendance matrix ({$daysTotal} days): {$totalPresentAdded} new records, {$totalPresentUpdated} updated across " . count($matchedMembers) . " members"
            );

            return [
                'success'         => true,
                'format'          => 'monthly_matrix',
                'is_matrix'       => true,
                'imported'        => $totalProcessed,
                'members_count'   => count($matchedMembers),
                'members_matched' => count($matchedMembers),
                'days_count'      => count($dateColumns),
                'records_added'   => $totalPresentAdded,
                'records_updated' => $totalPresentUpdated,
                'members'         => $memberSummaries,
                'unmatched'       => $unmatchedRows,
                'errors'          => $unmatchedRows,
                'message'         => "Successfully imported " . count($dateColumns) . " days! Added {$totalPresentAdded} and updated {$totalPresentUpdated} records across " . count($matchedMembers) . " members."
            ];
        } catch (Throwable $e) {
            $db->rollBack();
            error_log('Monthly matrix import error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Import failed: ' . $e->getMessage()];
        }
    }

}
