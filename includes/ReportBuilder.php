<?php
/**
 * VibeTrack – Attendance Report Builder & Exporter
 * file: includes/ReportBuilder.php
 *
 * Implements Daily, Weekly, Monthly, and Yearly attendance reporting.
 * Exports to Excel (PhpSpreadsheet) and PDF (Dompdf).
 */

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Dompdf\Dompdf;
use Dompdf\Options;

class ReportBuilder
{
    /**
     * Build Daily Attendance Report (includes Absent, Holiday, and No Status for future dates)
     */
    public static function getDailyReport(PDO $db, string $date, ?int $memberId = null): array
    {
        $today = todayIST();
        $isFutureDate = ($date > $today);
        $isPastDate = ($date < $today);

        // Check if the date is a holiday (company holiday or Sunday)
        $hStmt = $db->prepare("SELECT 1 FROM holidays WHERE holiday_date = ? LIMIT 1");
        $hStmt->execute([$date]);
        $isCompanyHoliday = (bool) $hStmt->fetchColumn();
        $dayOfWeek = (int) date('N', strtotime($date)); // 7 = Sunday
        $isHoliday = $isCompanyHoliday || ($dayOfWeek === 7);

        // For past days only: if nobody checked in at all, treat the day as Holiday until admin changes it
        if ($isPastDate && !$isHoliday) {
            $cStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE session_date = ?");
            $cStmt->execute([$date]);
            if ((int) $cStmt->fetchColumn() === 0) {
                $isHoliday = true;
            }
        }

        // Fetch active members
        $mSql = "SELECT id, member_id AS m_code, full_name, email FROM members WHERE is_active = 1";
        $mParams = [];
        if ($memberId) {
            $mSql .= " AND id = ?";
            $mParams[] = $memberId;
        }
        $mSql .= " ORDER BY member_id ASC";
        $mStmt = $db->prepare($mSql);
        $mStmt->execute($mParams);
        $members = $mStmt->fetchAll();

        // Fetch attendance sessions for the date
        $aSql = "SELECT * FROM attendance WHERE session_date = ?";
        $aParams = [$date];
        if ($memberId) {
            $aSql .= " AND member_id = ?";
            $aParams[] = $memberId;
        }
        $aSql .= " ORDER BY check_in_at ASC";
        $aStmt = $db->prepare($aSql);
        $aStmt->execute($aParams);

        $attByMember = [];
        foreach ($aStmt->fetchAll() as $r) {
            $attByMember[(int) $r['member_id']][] = $r;
        }

        $report = [];
        foreach ($members as $m) {
            $mId = (int) $m['id'];
            if (!empty($attByMember[$mId])) {
                foreach ($attByMember[$mId] as $r) {
                    $status = !empty($r['check_out_at']) ? 'Completed' : 'Working';
                    $report[] = [
                        'member_code'   => $m['m_code'],
                        'full_name'     => $m['full_name'],
                        'check_in'      => toIST($r['check_in_at'], 'h:i A'),
                        'check_out'     => !empty($r['check_out_at']) ? toIST($r['check_out_at'], 'h:i A') : '—',
                        'duration'      => formatDuration($r['duration_mins']),
                        'duration_mins' => (int) $r['duration_mins'],
                        'status'        => $status,
                        'is_corrected'  => (bool) $r['is_corrected']
                    ];
                }
            } else {
                $fallbackStatus = $isFutureDate ? 'No Status' : ($isHoliday ? 'Holiday' : 'Absent');
                $report[] = [
                    'member_code'   => $m['m_code'],
                    'full_name'     => $m['full_name'],
                    'check_in'      => '—',
                    'check_out'     => '—',
                    'duration'      => '—',
                    'duration_mins' => 0,
                    'status'        => $fallbackStatus,
                    'is_corrected'  => false
                ];
            }
        }

        return $report;
    }

    /**
     * Build Monthly Attendance Report
     */
    public static function getMonthlyReport(PDO $db, int $year, int $month, ?int $memberId = null): array
    {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));

        $sql = "SELECT m.id, m.member_id AS m_code, m.full_name,
                       COUNT(DISTINCT a.session_date) AS days_attended,
                       COUNT(a.id) AS total_sessions,
                       COALESCE(SUM(a.duration_mins), 0) AS total_mins
                FROM members m
                LEFT JOIN attendance a ON a.member_id = m.id AND a.session_date BETWEEN ? AND ?
                WHERE m.is_active = 1";
        $params = [$startDate, $endDate];

        if ($memberId) {
            $sql .= " AND m.id = ?";
            $params[] = $memberId;
        }

        $sql .= " GROUP BY m.id ORDER BY total_mins DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        // Calculate company-wide highest present count for common working days
        $highestPresentStmt = $db->prepare(
            "SELECT COUNT(DISTINCT a.session_date) AS pres_count
             FROM members m
             JOIN attendance a ON a.member_id = m.id AND a.session_date BETWEEN ? AND ?
             WHERE m.is_active = 1
             GROUP BY m.id
             ORDER BY pres_count DESC
             LIMIT 1"
        );
        $highestPresentStmt->execute([$startDate, $endDate]);
        $highestPresent = (int) $highestPresentStmt->fetchColumn();

        // The total number of working days is common to all (highest present count among all members)
        $commonWorkingDays = ($highestPresent > 0) ? $highestPresent : (int) date('t', strtotime($startDate));

        return array_map(function($r) use ($commonWorkingDays) {
            $totalMins = (int) $r['total_mins'];
            $days = (int) $r['days_attended'];
            $avgMins = ($days > 0) ? intdiv($totalMins, $days) : 0;
            $absent = max(0, $commonWorkingDays - $days);
            $pct = ($commonWorkingDays > 0) ? round(($days / $commonWorkingDays) * 100, 1) : 0;

            return [
                'member_code'   => $r['m_code'],
                'full_name'     => $r['full_name'],
                'working_days'  => $commonWorkingDays,
                'days_attended' => $days,
                'absent_days'   => $absent,
                'attendance_pct'=> $pct . '%',
                'sessions'      => (int) $r['total_sessions'],
                'total_hours'   => formatDuration($totalMins),
                'avg_daily'     => formatDuration($avgMins),
                'raw_mins'      => $totalMins
            ];
        }, $rows);
    }

    /**
     * Build Yearly Attendance Summary Report
     */
    public static function getYearlyReport(PDO $db, int $year, ?int $memberId = null): array
    {
        $startDate = sprintf('%04d-01-01', $year);
        $endDate = sprintf('%04d-12-31', $year);

        $sql = "SELECT m.id, m.member_id AS m_code, m.full_name,
                       COUNT(DISTINCT a.session_date) AS days_attended,
                       COUNT(DISTINCT DATE_FORMAT(a.session_date, '%Y-%m')) AS months_active,
                       COUNT(a.id) AS total_sessions,
                       COALESCE(SUM(a.duration_mins), 0) AS total_mins
                FROM members m
                LEFT JOIN attendance a ON a.member_id = m.id AND a.session_date BETWEEN ? AND ?
                WHERE m.is_active = 1";
        $params = [$startDate, $endDate];

        if ($memberId) {
            $sql .= " AND m.id = ?";
            $params[] = $memberId;
        }

        $sql .= " GROUP BY m.id ORDER BY total_mins DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $highestPresentStmt = $db->prepare(
            "SELECT COUNT(DISTINCT a.session_date) AS pres_count
             FROM members m
             JOIN attendance a ON a.member_id = m.id AND a.session_date BETWEEN ? AND ?
             WHERE m.is_active = 1
             GROUP BY m.id
             ORDER BY pres_count DESC
             LIMIT 1"
        );
        $highestPresentStmt->execute([$startDate, $endDate]);
        $highestPresent = (int) $highestPresentStmt->fetchColumn();

        $commonWorkingDays = ($highestPresent > 0) ? $highestPresent : 0;

        return array_map(function($r) use ($commonWorkingDays) {
            $totalMins = (int) $r['total_mins'];
            $days = (int) $r['days_attended'];
            $avgMins = ($days > 0) ? intdiv($totalMins, $days) : 0;
            $absent = ($commonWorkingDays > 0) ? max(0, $commonWorkingDays - $days) : 0;
            $pct = ($commonWorkingDays > 0) ? round(($days / $commonWorkingDays) * 100, 1) : 0;

            return [
                'member_code'   => $r['m_code'],
                'full_name'     => $r['full_name'],
                'months_active' => (int) $r['months_active'],
                'working_days'  => $commonWorkingDays,
                'days_attended' => $days,
                'absent_days'   => $absent,
                'attendance_pct'=> $pct . '%',
                'sessions'      => (int) $r['total_sessions'],
                'total_hours'   => formatDuration($totalMins),
                'avg_daily'     => formatDuration($avgMins),
                'raw_mins'      => $totalMins
            ];
        }, $rows);
    }

    /**
     * Build a member's day-by-day sessions for a given month
     */
    public static function getMemberMonthlyBreakdown(PDO $db, int $year, int $month, int $memberId): array
    {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));

        $stmt = $db->prepare(
            "SELECT session_date, check_in_at, check_out_at, duration_mins, is_corrected
             FROM attendance
             WHERE member_id = ? AND session_date BETWEEN ? AND ?
             ORDER BY session_date DESC, check_in_at DESC"
        );
        $stmt->execute([$memberId, $startDate, $endDate]);
        $rows = $stmt->fetchAll();

        return array_map(function($r) {
            return [
                'date'         => $r['session_date'],
                'day'          => date('D', strtotime($r['session_date'])),
                'check_in'     => toIST($r['check_in_at'], 'h:i A'),
                'check_out'    => !empty($r['check_out_at']) ? toIST($r['check_out_at'], 'h:i A') : '—',
                'duration'     => !empty($r['check_out_at']) ? formatDuration($r['duration_mins']) : 'In Progress',
                'status'       => !empty($r['check_out_at']) ? 'Completed' : 'Working',
                'is_corrected' => (bool) $r['is_corrected']
            ];
        }, $rows);
    }

    /**
     * Build a member's 12-month breakdown for a given year
     */
    public static function getMemberYearlyBreakdown(PDO $db, int $year, int $memberId): array
    {
        $startDate = sprintf('%04d-01-01', $year);
        $endDate = sprintf('%04d-12-31', $year);

        // Company-wide highest present days per month
        $wdStmt = $db->prepare(
            "SELECT m_month, MAX(pres_count) AS working_days
             FROM (
                 SELECT DATE_FORMAT(a.session_date, '%Y-%m') AS m_month, a.member_id, COUNT(DISTINCT a.session_date) AS pres_count
                 FROM attendance a
                 JOIN members m ON m.id = a.member_id
                 WHERE m.is_active = 1 AND a.session_date BETWEEN ? AND ?
                 GROUP BY m_month, a.member_id
             ) t
             GROUP BY m_month"
        );
        $wdStmt->execute([$startDate, $endDate]);
        $workingDaysByMonth = [];
        foreach ($wdStmt->fetchAll() as $w) {
            $workingDaysByMonth[$w['m_month']] = (int) $w['working_days'];
        }

        // Member's monthly stats
        $stmt = $db->prepare(
            "SELECT DATE_FORMAT(session_date, '%Y-%m') AS m_month,
                    COUNT(DISTINCT session_date) AS days_attended,
                    COUNT(id) AS total_sessions,
                    COALESCE(SUM(duration_mins), 0) AS total_mins
             FROM attendance
             WHERE member_id = ? AND session_date BETWEEN ? AND ?
             GROUP BY m_month"
        );
        $stmt->execute([$memberId, $startDate, $endDate]);
        $memberByMonth = [];
        foreach ($stmt->fetchAll() as $r) {
            $memberByMonth[$r['m_month']] = $r;
        }

        $result = [];
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d', $year, $m);
            $row = $memberByMonth[$ym] ?? null;
            $days = $row ? (int) $row['days_attended'] : 0;
            $mins = $row ? (int) $row['total_mins'] : 0;
            $sessions = $row ? (int) $row['total_sessions'] : 0;
            $wd = $workingDaysByMonth[$ym] ?? 0;
            $absent = ($wd > 0) ? max(0, $wd - $days) : 0;
            $pct = ($wd > 0) ? round(($days / $wd) * 100, 1) : 0;
            $avgMins = ($days > 0) ? intdiv($mins, $days) : 0;

            $result[] = [
                'month'         => $m,
                'month_name'    => date('F Y', strtotime($ym . '-01')),
                'working_days'  => $wd,
                'days_attended' => $days,
                'absent_days'   => $absent,
                'sessions'      => $sessions,
                'total_hours'   => formatDuration($mins),
                'avg_daily'     => formatDuration($avgMins),
                'attendance_pct'=> $pct . '%',
                'raw_mins'      => $mins
            ];
        }
        return $result;
    }

    /**
     * Export Report to Excel (.xlsx) using PhpSpreadsheet
     */
    public static function exportToExcel(string $title, array $headers, array $rows, string $filename = 'report.xlsx'): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($title, 0, 30));

        // Title Row
        $sheet->setCellValue('A1', $title);
        $sheet->mergeCells('A1:' . chr(64 + count($headers)) . '1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('6D28D9'));
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Header Row
        $colIdx = 1;
        foreach ($headers as $header) {
            $cell = chr(64 + $colIdx) . '3';
            $sheet->setCellValue($cell, $header);
            $sheet->getColumnDimension(chr(64 + $colIdx))->setAutoSize(true);
            $colIdx++;
        }

        $lastCol = chr(64 + count($headers));
        $sheet->getStyle("A3:{$lastCol}3")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '6D28D9']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
        ]);

        // Data Rows
        $rowIdx = 4;
        foreach ($rows as $row) {
            $colIdx = 1;
            foreach ($row as $val) {
                $sheet->setCellValue(chr(64 + $colIdx) . $rowIdx, $val);
                $colIdx++;
            }
            $rowIdx++;
        }

        // Output to Browser
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Export Report to PDF using Dompdf
     */
    public static function exportToPdf(string $title, string $htmlContent, string $filename = 'report.pdf'): void
    {
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);
        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #1E293B; margin: 20px; }
  .header { border-bottom: 2px solid #6D28D9; padding-bottom: 10px; margin-bottom: 20px; }
  h1 { color: #6D28D9; font-size: 18px; margin: 0; }
  .meta { color: #64748B; font-size: 10px; margin-top: 4px; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th { background-color: #6D28D9; color: #FFFFFF; font-weight: bold; padding: 7px 10px; text-align: left; }
  td { padding: 6px 10px; border-bottom: 1px solid #E2E8F0; }
  tr:nth-child(even) td { background-color: #F8FAFC; }
  .footer { margin-top: 30px; text-align: center; font-size: 9px; color: #94A3B8; }
</style>
</head>
<body>
  <div class="header">
    <h1>{$title}</h1>
    <div class="meta">Generated by VibeTrack Attendance System on: {$title}</div>
  </div>
  {$htmlContent}
  <div class="footer">VibeTrack Freelancing Team Attendance • Confidential</div>
</body>
</html>
HTML;

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream($filename, ['Attachment' => 1]);
        exit;
    }

    /**
     * Build Full Monthly Matrix (S.No, Name, Daily P/A/H, Daily Totals, and Monthly Summary)
     * Matches the specific user matrix format.
     */
    public static function getMonthlyMatrix(PDO $db, int $year, int $month): array
    {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $totalDays = (int) date('t', strtotime($startDate));
        $dates = [];
        for ($d = 1; $d <= $totalDays; $d++) {
            $dates[] = sprintf('%04d-%02d-%02d', $year, $month, $d);
        }

        // Fetch all active members ordered by member_id
        $membersStmt = $db->query("SELECT id, member_id AS m_code, full_name FROM members WHERE is_active = 1 ORDER BY member_id ASC");
        $members = $membersStmt->fetchAll();

        // Fetch company holidays for this month
        $holidaysStmt = $db->prepare("SELECT holiday_date FROM holidays WHERE holiday_date BETWEEN ? AND ?");
        $holidaysStmt->execute([$dates[0], end($dates)]);
        $holidayDates = $holidaysStmt->fetchAll(PDO::FETCH_COLUMN);
        $holidaySet = array_flip($holidayDates);

        // Fetch attendance records for this month
        $attStmt = $db->prepare(
            "SELECT member_id, session_date, check_in_at, check_out_at, duration_mins 
             FROM attendance 
             WHERE session_date BETWEEN ? AND ?"
        );
        $attStmt->execute([$dates[0], end($dates)]);
        $attRows = $attStmt->fetchAll();

        $attendanceMap = [];
        foreach ($attRows as $row) {
            $attendanceMap[$row['member_id']][$row['session_date']] = true;
        }

        // Determine working days vs holidays
        $dateTypes = [];
        $monthWorkingDays = 0;
        foreach ($dates as $date) {
            $dayOfWeek = (int) date('N', strtotime($date)); // 1 (Mon) to 7 (Sun)
            $isHoliday = isset($holidaySet[$date]) || ($dayOfWeek === 7); // Sundays are standard holidays
            $dateTypes[$date] = $isHoliday ? 'H' : 'W';
            if (!$isHoliday) {
                $monthWorkingDays++;
            }
        }

        // Build member attendance grid
        $matrixRows = [];
        $dailyPresentCounts = array_fill_keys($dates, 0);
        $dailyAbsentCounts = array_fill_keys($dates, 0);

        $sNo = 1;
        $maxPresent = 0;
        $tempStats = [];

        foreach ($members as $m) {
            $mId = (int) $m['id'];
            $memberGrid = [];
            $presentCount = 0;
            $absentCount = 0;

            foreach ($dates as $date) {
                $hasAttended = isset($attendanceMap[$mId][$date]);
                $isHolidayDay = ($dateTypes[$date] === 'H');

                if ($hasAttended) {
                    $status = 'P';
                    $presentCount++;
                    $dailyPresentCounts[$date]++;
                } elseif ($isHolidayDay) {
                    $status = 'H';
                } else {
                    $status = 'A';
                    $absentCount++;
                    $dailyAbsentCounts[$date]++;
                }
                $memberGrid[$date] = $status;
            }

            if ($presentCount > $maxPresent) {
                $maxPresent = $presentCount;
            }

            $matrixRows[] = [
                's_no'   => $sNo,
                'name'   => $m['full_name'],
                'm_code' => $m['m_code'],
                'grid'   => $memberGrid
            ];

            $tempStats[] = [
                's_no'    => $sNo,
                'name'    => $m['full_name'],
                'm_code'  => $m['m_code'],
                'present' => $presentCount
            ];

            $sNo++;
        }

        // The total number of working days is common to all (highest present count among all members)
        $commonWorkingDays = ($maxPresent > 0) ? $maxPresent : $monthWorkingDays;

        $memberSummaries = [];
        foreach ($tempStats as $ts) {
            $pres = $ts['present'];
            $abs = max(0, $commonWorkingDays - $pres);
            $pct = ($commonWorkingDays > 0) ? round($pres / $commonWorkingDays, 10) : 0;

            $memberSummaries[] = [
                's_no'         => $ts['s_no'],
                'name'         => $ts['name'],
                'm_code'       => $ts['m_code'],
                'working_days' => $commonWorkingDays,
                'present'      => $pres,
                'absent'       => $abs,
                'percentage'   => $pct
            ];
        }

        return [
            'year'                 => $year,
            'month'                => $month,
            'month_name'           => strtoupper(date('F', strtotime($startDate))),
            'dates'                => $dates,
            'matrix_rows'          => $matrixRows,
            'daily_present_counts' => $dailyPresentCounts,
            'daily_absent_counts'  => $dailyAbsentCounts,
            'member_summaries'     => $memberSummaries
        ];
    }

    /**
     * Export Specific Monthly Attendance Matrix to Excel (.xlsx)
     */
    public static function exportMonthlyMatrixToExcel(PDO $db, int $year, int $month, string $filename = ''): void
    {
        $data = self::getMonthlyMatrix($db, $year, $month);
        if (empty($filename)) {
            $filename = "attendance_matrix_{$year}_{$month}.xlsx";
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($data['month_name'] . ' Matrix', 0, 30));

        // Row 1: Header (S.No, Name, Dates...)
        $headers = array_merge(['S.No', 'Name'], $data['dates']);
        $sheet->fromArray([$headers], NULL, 'A1');

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1C3A66']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER]
        ]);
        $sheet->getStyle("B1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Data Rows: Members
        $currentRow = 2;
        foreach ($data['matrix_rows'] as $r) {
            $rowVals = array_merge([$r['s_no'], $r['name']], array_values($r['grid']));
            $sheet->fromArray([$rowVals], NULL, "A{$currentRow}");

            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $currentRow++;
        }

        // Summary Row: Daily Present
        $dailyPresentRow = array_merge(['', 'Daily Present'], array_values($data['daily_present_counts']));
        $sheet->fromArray([$dailyPresentRow], NULL, "A{$currentRow}");
        $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '2B5310']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EDF9CC']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
        ]);
        $currentRow++;

        // Summary Row: Daily Absent
        $dailyAbsentRow = array_merge(['', 'Daily Absent'], array_values($data['daily_absent_counts']));
        $sheet->fromArray([$dailyAbsentRow], NULL, "A{$currentRow}");
        $sheet->getStyle("B{$currentRow}:{$lastCol}{$currentRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '991B1B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEE2E2']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
        ]);
        $currentRow++;

        // Empty row
        $currentRow++;

        // Section Title: OCTOBER MONTH SUMMARY
        $sheet->setCellValue("C{$currentRow}", $data['month_name'] . ' MONTH SUMMARY');
        $sheet->getStyle("C{$currentRow}")->getFont()->setBold(true)->setSize(12)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('1C3A66'));
        $currentRow += 2;

        // Summary Table Header
        $summaryHeaders = ['', '', 'S.No', 'Name', 'Working Days', 'Total Present', 'Total Absent', 'Attendance %'];
        $sheet->fromArray([$summaryHeaders], NULL, "A{$currentRow}");
        $sheet->getStyle("C{$currentRow}:H{$currentRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '13264A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
        ]);
        $sheet->getStyle("D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $currentRow++;

        // Member Summary Rows
        foreach ($data['member_summaries'] as $ms) {
            $sheet->setCellValue("C{$currentRow}", $ms['s_no']);
            $sheet->setCellValue("D{$currentRow}", $ms['name']);
            $sheet->setCellValue("E{$currentRow}", $ms['working_days']);
            $sheet->setCellValue("F{$currentRow}", $ms['present']);
            $sheet->setCellValue("G{$currentRow}", $ms['absent']);
            $sheet->setCellValue("H{$currentRow}", $ms['percentage']);
            $sheet->getStyle("H{$currentRow}")->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle("C{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("E{$currentRow}:H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $currentRow++;
        }

        // Column widths
        $sheet->getColumnDimension('A')->setWidth(8);
        $sheet->getColumnDimension('B')->setAutoSize(true);
        for ($c = 3; $c <= count($headers); $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setWidth(12);
        }
        $sheet->getColumnDimension('D')->setAutoSize(true);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Export Specific Monthly Attendance Matrix to CSV
     */
    public static function exportMonthlyMatrixToCsv(PDO $db, int $year, int $month, string $filename = ''): void
    {
        $data = self::getMonthlyMatrix($db, $year, $month);
        if (empty($filename)) {
            $filename = "attendance_matrix_{$year}_{$month}.csv";
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $out = fopen('php://output', 'w');

        // Header Row
        fputcsv($out, array_merge(['S.No', 'Name'], $data['dates']));

        // Member Data Rows
        foreach ($data['matrix_rows'] as $r) {
            fputcsv($out, array_merge([$r['s_no'], $r['name']], array_values($r['grid'])));
        }

        // Daily Present
        fputcsv($out, array_merge(['', 'Daily Present'], array_values($data['daily_present_counts'])));

        // Daily Absent
        fputcsv($out, array_merge(['', 'Daily Absent'], array_values($data['daily_absent_counts'])));

        // Blank rows
        fputcsv($out, []);
        fputcsv($out, ['', '', $data['month_name'] . ' MONTH SUMMARY']);
        fputcsv($out, []);

        // Summary table header
        fputcsv($out, ['', '', 'S.No', 'Name', 'Working Days', 'Total Present', 'Total Absent', 'Attendance %']);

        // Member summary rows
        foreach ($data['member_summaries'] as $ms) {
            fputcsv($out, ['', '', $ms['s_no'], $ms['name'], $ms['working_days'], $ms['present'], $ms['absent'], $ms['percentage']]);
        }

        fclose($out);
        exit;
    }

    /**
     * Generic export to CSV
     */
    public static function exportToCsv(string $title, array $headers, array $data, string $filename = ''): void
    {
        if (empty($filename)) {
            $filename = 'report_' . date('Ymd_His') . '.csv';
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $out = fopen('php://output', 'w');
        fputcsv($out, [$title]);
        fputcsv($out, []);
        fputcsv($out, $headers);
        foreach ($data as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

}
