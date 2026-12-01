<?php
/**
 * VibeTrack – Admin Interactive Attendance Calendar
 * file: admin/calendar.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdmin();

$pageTitle = 'Attendance Calendar';
$activeNav = 'calendar.php';

$db = getDB();
$adminId = (int) $_SESSION['user_id'];

// Minimum date floor: July 2026
$minYear = 2026;
$minMonth = 7;
$minDate = '2026-07-01';

$todayStr = date('Y-m-d');
$currYear = (int) date('Y');
$currMonth = (int) date('m');

$year = isset($_GET['year']) ? max($minYear, min(2035, (int) $_GET['year'])) : $currYear;
$month = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : $currMonth;

// Clamping to min floor
if ($year < $minYear || ($year === $minYear && $month < $minMonth)) {
    $year = $minYear;
    $month = $minMonth;
}

$startDate = sprintf('%04d-%02d-01', $year, $month);
$daysInMonth = (int) date('t', strtotime($startDate));
$endDate = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);
$firstDayOfWeek = (int) date('w', strtotime($startDate)); // 0 (Sun) to 6 (Sat)
$monthTitle = date('F Y', strtotime($startDate));

$heroDayNum = ($year === $currYear && $month === $currMonth) ? (int) date('j') : 1;
$heroOrdinal = date('S', strtotime(sprintf('%04d-%02d-%02d', $year, $month, $heroDayNum)));
$heroDayPadded = str_pad((string) $heroDayNum, 2, '0', STR_PAD_LEFT);

// Prev & Next Month navigation
$isAtMinMonth = ($year === $minYear && $month === $minMonth);
$prevMonth = ($month === 1) ? 12 : $month - 1;
$prevYear = ($month === 1) ? $year - 1 : $year;
$prevMonthDays = (int) date('t', strtotime(sprintf('%04d-%02d-01', $prevYear, $prevMonth)));

$nextMonth = ($month === 12) ? 1 : $month + 1;
$nextYear = ($month === 12) ? $year + 1 : $year;

// 1. Fetch all active members
$mStmt = $db->query(
    "SELECT id, member_id AS m_code, full_name, email, role, avatar 
     FROM members 
     WHERE is_active = 1 
     ORDER BY full_name ASC"
);
$activeMembers = $mStmt->fetchAll();
$totalMembers = count($activeMembers);

// 2. Fetch all attendance sessions in this calendar month
$attStmt = $db->prepare(
    "SELECT a.*, m.member_id AS m_code, m.full_name, m.role, m.avatar 
     FROM attendance a
     JOIN members m ON m.id = a.member_id
     WHERE a.session_date BETWEEN ? AND ?
     ORDER BY a.check_in_at ASC"
);
$attStmt->execute([$startDate, $endDate]);
$monthAttendance = $attStmt->fetchAll();

// 3. Fetch holidays in this calendar month
$holStmt = $db->prepare(
    "SELECT holiday_date, title, description 
     FROM holidays 
     WHERE holiday_date BETWEEN ? AND ?
     ORDER BY holiday_date ASC"
);
$holStmt->execute([$startDate, $endDate]);
$monthHolidays = [];
foreach ($holStmt->fetchAll() as $h) {
    $monthHolidays[$h['holiday_date']] = $h;
}

// Group sessions by date
$sessionsByDate = [];
foreach ($monthAttendance as $rec) {
    $sessionsByDate[$rec['session_date']][] = $rec;
}

// 4. Build daily structured records & calculate month statistics
$daysData = [];
$monthPresentScans = 0;
$monthTotalMinutes = 0;
$highestTurnoutCount = 0;
$highestTurnoutDate = null;
$daysWithAttendance = 0;

for ($d = 1; $d <= $daysInMonth; $d++) {
    $dStr = sprintf('%04d-%02d-%02d', $year, $month, $d);
    $dow = (int) date('w', strtotime($dStr));
    $isSunday = ($dow === 0);
    $isToday = ($dStr === $todayStr);
    $isPast = ($dStr < $todayStr);
    $isFuture = ($dStr > $todayStr);
    $holiday = $monthHolidays[$dStr] ?? null;

    $sessions = $sessionsByDate[$dStr] ?? [];
    $presentMap = [];
    $dayWorkingCount = 0;
    $dayCompletedCount = 0;
    $dayMinutes = 0;

    foreach ($sessions as $s) {
        $mid = (int) $s['member_id'];
        if (!isset($presentMap[$mid])) {
            $presentMap[$mid] = $s;
        }
        if (empty($s['check_out_at'])) {
            $dayWorkingCount++;
        } else {
            $dayCompletedCount++;
        }
        $dayMinutes += (int) ($s['duration_mins'] ?? 0);
    }

    $presentCount = count($presentMap);
    $absentCount = $totalMembers - $presentCount;
    if ($absentCount < 0) $absentCount = 0;

    $turnoutPercent = $totalMembers > 0 ? round(($presentCount / $totalMembers) * 100) : 0;

    if ($presentCount > $highestTurnoutCount) {
        $highestTurnoutCount = $presentCount;
        $highestTurnoutDate = $dStr;
    }
    if ($presentCount > 0) {
        $daysWithAttendance++;
        $monthPresentScans += $presentCount;
        $monthTotalMinutes += $dayMinutes;
    }

    // Status and dot color:
    // - Sunday is NOT a mandatory holiday
    // - If members attended (present > 0): Green dot (Present)
    // - If everyone is absent on a past day: Holiday with Red dot
    // - If scheduled holiday from DB: Holiday with Red dot (if past/all absent) or Orange (future)
    if ($presentCount > 0) {
        $statusKey = 'present';
        $statusLabel = $presentCount . ' Present, ' . $absentCount . ' Absent';
        $dotColor = '#14B8A6'; // Green / Teal
    } elseif ($holiday !== null) {
        $statusKey = 'holiday';
        $statusLabel = 'Holiday: ' . $holiday['title'];
        $dotColor = $isPast ? '#EF4444' : '#F59E0B'; // Red if past/all absent, Orange if future
    } elseif ($isPast) {
        // Everyone is absent on a past day -> Holiday (Red dot)
        $statusKey = 'holiday';
        $statusLabel = $isSunday ? 'Holiday (Sunday - All Absent)' : 'Holiday (All Absent)';
        $dotColor = '#EF4444'; // Red dot
    } else {
        $statusKey = 'not_marked';
        $statusLabel = $isToday ? 'Today (Not Marked Yet)' : 'Upcoming';
        $dotColor = '#1E293B'; // Dark
    }

    // Build member roster for this specific day
    $roster = [];
    foreach ($activeMembers as $m) {
        $mid = (int) $m['id'];
        if (isset($presentMap[$mid])) {
            $s = $presentMap[$mid];
            $inIst = toIST($s['check_in_at'], 'h:i A');
            $isWorking = empty($s['check_out_at']);
            $outIst = $isWorking ? 'Still Working' : toIST($s['check_out_at'], 'h:i A');
            $durStr = !empty($s['duration_mins']) ? formatDuration($s['duration_mins']) : ($isWorking ? 'In Progress' : '—');

            $method = 'Standard';
            if (!empty($s['notes']) && stripos($s['notes'], 'Matrix') !== false) {
                $method = 'Matrix Import';
            } elseif (!empty($s['notes']) && stripos($s['notes'], 'Admin') !== false) {
                $method = 'Manual Admin';
            } elseif (!empty($s['qr_token_id'])) {
                $method = 'QR Scan';
            } elseif (!empty($s['location_verified'])) {
                $method = 'Geofenced';
            }

            $roster[] = [
                'member_id'    => $mid,
                'code'         => $m['m_code'],
                'name'         => $m['full_name'],
                'role'         => $m['role'],
                'avatar'       => $m['avatar'],
                'status'       => $isWorking ? 'working' : 'present',
                'status_label' => $isWorking ? 'Working Now' : 'Present',
                'check_in'     => $inIst,
                'check_out'    => $outIst,
                'duration'     => $durStr,
                'method'       => $method,
                'notes'        => $s['notes'] ?? '',
                'record_id'    => $s['id']
            ];
        } else {
            $roster[] = [
                'member_id'    => $mid,
                'code'         => $m['m_code'],
                'name'         => $m['full_name'],
                'role'         => $m['role'],
                'avatar'       => $m['avatar'],
                'status'       => $isFuture ? 'upcoming' : 'absent',
                'status_label' => $isFuture ? 'Upcoming' : 'Absent',
                'check_in'     => '—',
                'check_out'    => '—',
                'duration'     => '—',
                'method'       => '—',
                'notes'        => $isFuture ? 'Upcoming day' : ($isSunday ? 'Sunday Off' : ($holiday ? $holiday['title'] : 'No scan recorded')),
                'record_id'    => null
            ];
        }
    }

    $daysData[$dStr] = [
        'date'            => $dStr,
        'day'             => $d,
        'formatted_date'  => date('l, d F Y', strtotime($dStr)),
        'short_date'      => date('d M Y', strtotime($dStr)),
        'day_ordinal'     => date('S', strtotime($dStr)),
        'is_today'        => $isToday,
        'is_past'         => $isPast,
        'is_future'       => $isFuture,
        'is_sunday'       => $isSunday,
        'status_key'      => $statusKey,
        'status_label'    => $statusLabel,
        'dot_color'       => $dotColor,
        'holiday'         => $holiday ? $holiday['title'] : null,
        'holiday_desc'    => $holiday ? $holiday['description'] : null,
        'present_count'   => $presentCount,
        'absent_count'    => $absentCount,
        'working_count'   => $dayWorkingCount,
        'completed_count' => $dayCompletedCount,
        'turnout_percent' => $turnoutPercent,
        'total_minutes'   => $dayMinutes,
        'team_hours_str'  => formatDuration($dayMinutes),
        'roster'          => $roster
    ];
}

$avgDailyTurnout = $daysWithAttendance > 0 ? round(($monthPresentScans / ($daysWithAttendance * $totalMembers)) * 100) : 0;
$strMonthHours = formatDuration($monthTotalMinutes);
$highestTurnoutStr = $highestTurnoutDate ? date('d M', strtotime($highestTurnoutDate)) . " ({$highestTurnoutCount} Present)" : '—';

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<style>
/* Exact Matching Calendar Shell from Reference */
.vt-cal-shell {
  width: 100%;
  background: #FFFFFF;
  border-radius: 20px;
  overflow: hidden;
  border: 1px solid #E2EAF4;
  box-shadow: 0 10px 30px rgba(19, 38, 74, 0.06);
}

.vt-cal-hero {
  position: relative;
  padding: 1.4rem 1.5rem 1.25rem;
  color: #FFFFFF;
  background: linear-gradient(135deg, #0D1B36 0%, #13264A 55%, #1E3A6D 100%);
  overflow: hidden;
}

.vt-cal-hero::after {
  content: '';
  position: absolute;
  inset: 0;
  background-image: radial-gradient(rgba(182, 230, 0, 0.14) 1px, transparent 1px);
  background-size: 18px 18px;
  pointer-events: none;
}

.vt-cal-hero-day {
  font-family: 'Poppins', sans-serif;
  font-size: 1.85rem;
  font-weight: 700;
  line-height: 1.1;
}

.vt-cal-hero-day sup {
  font-size: 0.9rem;
  font-weight: 500;
  margin-left: 2px;
}

.vt-cal-hero-month {
  font-family: 'Poppins', sans-serif;
  font-size: 1.4rem;
  font-weight: 600;
  color: #B6E600;
  letter-spacing: -0.01em;
}

.vt-cal-nav-btn {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  border: 1px solid rgba(255, 255, 255, 0.22);
  background: rgba(255, 255, 255, 0.08);
  color: #FFFFFF;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  transition: all 0.2s;
}

.vt-cal-nav-btn:hover {
  background: rgba(182, 230, 0, 0.22);
  border-color: #B6E600;
  color: #B6E600;
}

.vt-cal-nav-btn.disabled {
  opacity: 0.35;
  pointer-events: none;
}

.vt-cal-month-select {
  background: rgba(255, 255, 255, 0.1);
  color: #FFFFFF;
  border: 1px solid rgba(255, 255, 255, 0.22);
  border-radius: 10px;
  padding: 0.3rem 0.6rem;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
}

.vt-cal-month-select option {
  color: #13264A;
  background: #FFFFFF;
}

.vt-cal-weekdays {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  text-align: center;
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: #13264A;
  padding: 1rem 0.85rem 0.45rem;
}

.vt-cal-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 0.3rem;
  padding: 0.25rem 0.85rem 0.85rem;
}

.vt-cal-cell {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 0.55rem 0.2rem;
  border-radius: 12px;
  min-height: 56px;
  user-select: none;
  transition: background 0.15s ease, transform 0.12s ease;
}

.vt-cal-cell.is-current {
  cursor: pointer;
}

.vt-cal-cell.is-current:hover {
  background: #F1F6FD;
  transform: translateY(-2px);
}

.vt-cal-cell.is-muted .vt-cal-num {
  color: #94A3B8;
  font-weight: 400;
}

.vt-cal-num {
  width: 34px;
  height: 34px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  font-size: 0.95rem;
  font-weight: 500;
  color: #1E293B;
  transition: all 0.15s ease;
}

.vt-cal-num.is-today {
  border: 2px solid #F59E0B;
  font-weight: 700;
}

.vt-cal-num.is-absent {
  color: #EF4444;
  font-weight: 600;
}

.vt-cal-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  margin-top: 3px;
}

.vt-cal-legend {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.65rem 1rem;
  padding: 0.9rem 1.25rem 1.05rem;
  border-top: 1px solid #EEF2F7;
  font-size: 0.85rem;
  font-weight: 500;
  color: #1E293B;
  background: #FAFBFD;
}

.vt-cal-legend-item {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
}

.vt-cal-legend-dot {
  width: 13px;
  height: 13px;
  border-radius: 50%;
  flex-shrink: 0;
}

.vt-avatar-circle-sm {
  width: 32px;
  height: 32px;
  min-width: 32px;
  border-radius: 50%;
  background: #EEF2F8;
  color: #13264A;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 0.8rem;
  border: 1px solid #CBD5E1;
}

@media (max-width: 575.98px) {
  .vt-cal-hero {
    padding: 1.15rem 1rem 1rem;
  }
  .vt-cal-hero-day {
    font-size: 1.55rem;
  }
  .vt-cal-hero-month {
    font-size: 1.15rem;
  }
  .vt-cal-weekdays {
    padding: 0.75rem 0.35rem 0.3rem;
    font-size: 0.7rem;
  }
  .vt-cal-grid {
    padding: 0.15rem 0.35rem 0.55rem;
    gap: 0.1rem;
  }
  .vt-cal-cell {
    min-height: 46px;
    padding: 0.35rem 0.1rem;
  }
  .vt-cal-num {
    width: 28px;
    height: 28px;
    font-size: 0.85rem;
  }
  .vt-cal-legend {
    padding: 0.75rem 1rem;
    font-size: 0.78rem;
  }
}
</style>

<!-- Top Title Bar -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1" style="font-family: 'Poppins', sans-serif; font-weight: 700; color: #13264A;">
      <i data-lucide="calendar-days" style="width: 28px; height: 28px; display: inline-block; vertical-align: -4px; color: #84CC16;"></i>
      Attendance Calendar
    </h2>
    <p class="text-muted m-0">Click any date on the calendar to instantly popup the number of present and absent members.</p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <a href="<?= BASE_URL ?>/admin/attendance.php" class="btn btn-outline-secondary">
      <i data-lucide="list"></i>
      <span>Attendance Logs</span>
    </a>
    <a href="?year=<?= (int) date('Y') ?>&month=<?= (int) date('m') ?>" class="btn btn-primary-vt">
      <i data-lucide="calendar"></i>
      <span>Go to Today</span>
    </a>
  </div>
</div>

<!-- Main 2-Column Layout -->
<div class="row g-4 align-items-stretch">
  <!-- Left Column: The Reference Calendar Shell -->
  <div class="col-12 col-xl-7">
    <div class="vt-cal-shell h-100 d-flex flex-column justify-content-between">
      <div>
        <!-- Hero Banner Header -->
        <div class="vt-cal-hero">
          <div class="position-relative d-flex flex-wrap justify-content-between align-items-end gap-3" style="z-index: 2;">
            <div>
              <div class="vt-cal-hero-day" id="calHeroDay"><?= $heroDayPadded ?><sup><?= $heroOrdinal ?></sup></div>
              <div class="vt-cal-hero-month"><?= htmlspecialchars($monthTitle) ?></div>
            </div>

            <div class="d-flex align-items-center gap-2">
              <a href="?year=<?= $prevYear ?>&month=<?= $prevMonth ?>"
                 class="vt-cal-nav-btn <?= $isAtMinMonth ? 'disabled' : '' ?>"
                 aria-label="Previous Month"
                 title="Previous Month">
                <i data-lucide="chevron-left" style="width: 18px; height: 18px;"></i>
              </a>

              <form method="GET" class="d-flex align-items-center gap-1 m-0">
                <select name="month" class="vt-cal-month-select" onchange="this.form.submit()" aria-label="Select Month">
                  <?php
                    $startM = ($year === $minYear) ? $minMonth : 1;
                    for ($m = $startM; $m <= 12; $m++):
                  ?>
                    <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= date('M', mktime(0, 0, 0, $m, 1)) ?></option>
                  <?php endfor; ?>
                </select>
                <select name="year" class="vt-cal-month-select" onchange="this.form.submit()" aria-label="Select Year">
                  <?php for ($y = $minYear; $y <= (int) date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                  <?php endfor; ?>
                </select>
              </form>

              <a href="?year=<?= $nextYear ?>&month=<?= $nextMonth ?>" class="vt-cal-nav-btn" aria-label="Next Month" title="Next Month">
                <i data-lucide="chevron-right" style="width: 18px; height: 18px;"></i>
              </a>
            </div>
          </div>
        </div>

        <!-- Weekday Header -->
        <div class="vt-cal-weekdays">
          <div>SUN</div>
          <div>MON</div>
          <div>TUE</div>
          <div>WED</div>
          <div>THU</div>
          <div>FRI</div>
          <div>SAT</div>
        </div>

        <!-- Calendar Grid -->
        <div class="vt-cal-grid">
          <!-- Leading Previous-Month Days -->
          <?php for ($i = $firstDayOfWeek - 1; $i >= 0; $i--): ?>
            <div class="vt-cal-cell is-muted">
              <span class="vt-cal-num"><?= $prevMonthDays - $i ?></span>
            </div>
          <?php endfor; ?>

          <!-- Current Month Days -->
          <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
            <?php
              $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
              $dInfo = $daysData[$dateStr];

              $numClasses = 'vt-cal-num';
              if ($dInfo['is_today']) $numClasses .= ' is-today';
              if ($dInfo['dot_color'] === '#EF4444') $numClasses .= ' is-absent';
            ?>
            <div class="vt-cal-cell is-current" 
                 data-date="<?= $dateStr ?>" 
                 onclick="popupDayDetails('<?= $dateStr ?>')" 
                 title="Click to view Present & Absent for <?= htmlspecialchars($dInfo['short_date']) ?>">
              <span class="<?= $numClasses ?>"><?= $day ?></span>
              <span class="vt-cal-dot" style="background: <?= $dInfo['dot_color'] ?>;"></span>
            </div>
          <?php endfor; ?>

          <!-- Trailing Next-Month Days -->
          <?php
            $totalCells = $firstDayOfWeek + $daysInMonth;
            $trailing = (7 - ($totalCells % 7)) % 7;
            for ($n = 1; $n <= $trailing; $n++):
          ?>
            <div class="vt-cal-cell is-muted">
              <span class="vt-cal-num"><?= $n ?></span>
            </div>
          <?php endfor; ?>
        </div>
      </div>

      <!-- Color Legend (Exact Matching Reference) -->
      <div class="vt-cal-legend">
        <div class="vt-cal-legend-item">
          <span class="vt-cal-legend-dot" style="background: #14B8A6;"></span>
          <span>Present</span>
        </div>
        <div class="vt-cal-legend-item">
          <span class="vt-cal-legend-dot" style="background: #EF4444;"></span>
          <span>Holiday (All Absent)</span>
        </div>
        <div class="vt-cal-legend-item">
          <span class="vt-cal-legend-dot" style="background: #F59E0B;"></span>
          <span>Scheduled Holiday</span>
        </div>
        <div class="vt-cal-legend-item">
          <span class="vt-cal-legend-dot" style="background: #1E293B;"></span>
          <span>Not Marked</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Right Column: Month Summary & Stats -->
  <div class="col-12 col-xl-5">
    <div class="card-vt h-100 d-flex flex-column justify-content-between p-4">
      <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
          <div>
            <h5 class="mb-0 fw-bold" style="color: #13264A;">Month Attendance Overview</h5>
            <small class="text-muted"><?= htmlspecialchars($monthTitle) ?></small>
          </div>
          <span class="badge px-3 py-2" style="background: #EBF8DA; color: #325800; border: 1px solid #B6E600;">
            <?= $avgDailyTurnout ?>% Avg Turnout
          </span>
        </div>

        <!-- 4 Summary KPI Stat Tiles -->
        <div class="row g-3 mb-4">
          <div class="col-6">
            <div class="p-3 rounded-3" style="background: #F6F9FD; border: 1px solid #E5EBF4;">
              <div class="text-muted small mb-1 fw-semibold">Active Members</div>
              <div class="fs-3 fw-bold" style="color: #13264A;"><?= str_pad((string) $totalMembers, 2, '0', STR_PAD_LEFT) ?></div>
              <small class="text-muted" style="font-size: 0.75rem;">Registered roster</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded-3" style="background: #F6F9FD; border: 1px solid #E5EBF4;">
              <div class="text-muted small mb-1 fw-semibold">Workdays with Scans</div>
              <div class="fs-3 fw-bold text-success"><?= str_pad((string) $daysWithAttendance, 2, '0', STR_PAD_LEFT) ?></div>
              <small class="text-muted" style="font-size: 0.75rem;">Active scan days</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded-3" style="background: #F6F9FD; border: 1px solid #E5EBF4;">
              <div class="text-muted small mb-1 fw-semibold">Peak Turnout</div>
              <div class="fs-4 fw-bold" style="color: #13264A;"><?= htmlspecialchars($highestTurnoutStr) ?></div>
              <small class="text-muted" style="font-size: 0.75rem;">Highest present count</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded-3" style="background: #F6F9FD; border: 1px solid #E5EBF4;">
              <div class="text-muted small mb-1 fw-semibold">Month Team Hours</div>
              <div class="fs-3 fw-bold" style="color: #13264A;"><?= htmlspecialchars($strMonthHours) ?></div>
              <small class="text-muted" style="font-size: 0.75rem;">Logged this month</small>
            </div>
          </div>
        </div>

        <!-- Month Holidays -->
        <?php if (!empty($monthHolidays)): ?>
          <div class="mb-4">
            <div class="fw-bold mb-2" style="font-size: 0.85rem; color: #13264A;">
              <i data-lucide="sparkles" style="width: 15px; height: 15px; color: #F59E0B; display: inline;"></i>
              Holidays in <?= date('F', strtotime($startDate)) ?>
            </div>
            <div class="d-flex flex-column gap-2">
              <?php foreach ($monthHolidays as $hDate => $h): ?>
                <div class="d-flex justify-content-between align-items-center p-2 rounded-3 bg-warning-subtle border border-warning-subtle small">
                  <span class="fw-semibold text-dark"><?= htmlspecialchars($h['title']) ?></span>
                  <span class="text-muted"><?= date('d M', strtotime($hDate)) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- Quick Tip -->
        <div class="p-3 rounded-3 mb-2" style="background: #FAFFF2; border: 1px solid #84CC16;">
          <div class="d-flex align-items-start gap-2">
            <i data-lucide="help-circle" style="width: 18px; height: 18px; color: #4D7C0F; flex-shrink: 0; margin-top: 2px;"></i>
            <div style="font-size: 0.82rem; color: #285404;">
              <strong>Interactive Calendar Tip:</strong> Click any day on the left to see the popup showing the exact number of present and absent members, check-in IST times, and who was missing!
            </div>
          </div>
        </div>
      </div>

      <div class="mt-3 pt-3 border-top d-flex justify-content-between align-items-center">
        <a href="<?= BASE_URL ?>/admin/attendance.php" class="btn btn-sm btn-outline-primary">
          <i data-lucide="calendar-check" style="width: 14px; height: 14px;"></i> View Daily Attendance
        </a>
        <a href="<?= BASE_URL ?>/admin/excel-import.php" class="btn btn-sm btn-outline-secondary">
          <i data-lucide="upload" style="width: 14px; height: 14px;"></i> Import Matrix
        </a>
      </div>
    </div>
  </div>
</div>

<!-- ======================================================== -->
<!-- Day Attendance Popup Modal (Opens when ANY day is clicked) -->
<!-- ======================================================== -->
<div class="modal fade" id="adminDayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
      <!-- Modal Header (Navy Gradient Banner) -->
      <div class="modal-header border-0 text-white p-3 p-md-4" style="background: linear-gradient(135deg, #0D1B36 0%, #13264A 55%, #1E3A6D 100%);">
        <div>
          <div class="d-flex align-items-center gap-2 mb-1">
            <h5 class="modal-title fw-bold text-white mb-0" id="modalDayTitle">Monday, 30 November 2026</h5>
            <span id="modalDayStatusBadge"></span>
          </div>
          <small class="text-white-50" id="modalDaySubtitle">Attendance summary for this day</small>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <!-- Modal Body -->
      <div class="modal-body p-3 p-md-4">
        <!-- Prominent Present & Absent Stat Tiles -->
        <div class="row g-2 g-md-3 mb-4">
          <!-- Present Stat Card -->
          <div class="col-6 col-md-3">
            <div class="p-3 rounded-3 text-center border" style="background: #F4FCE0; border-color: #84CC16 !important;">
              <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.72rem;">Present</div>
              <div class="fs-2 fw-bold text-success my-1" id="modalPresentCount">8</div>
              <span class="badge bg-success-subtle text-success border border-success" id="modalTurnoutRate">89% Turnout</span>
            </div>
          </div>

          <!-- Absent Stat Card -->
          <div class="col-6 col-md-3">
            <div class="p-3 rounded-3 text-center border" style="background: #FEF2F2; border-color: #F87171 !important;">
              <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.72rem;">Absent</div>
              <div class="fs-2 fw-bold text-danger my-1" id="modalAbsentCount">1</div>
              <span class="badge bg-danger-subtle text-danger border border-danger" id="modalAbsentRate">11% Absent</span>
            </div>
          </div>

          <!-- Working Now Stat Card -->
          <div class="col-6 col-md-3">
            <div class="p-3 rounded-3 text-center border" style="background: #FFFBEB; border-color: #FBBF24 !important;">
              <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.72rem;">Working Now</div>
              <div class="fs-2 fw-bold text-warning my-1" id="modalWorkingCount">0</div>
              <span class="badge bg-warning-subtle text-warning border border-warning">Live Active</span>
            </div>
          </div>

          <!-- Team Hours Stat Card -->
          <div class="col-6 col-md-3">
            <div class="p-3 rounded-3 text-center border" style="background: #EEF2F8; border-color: #13264A !important;">
              <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.72rem;">Team Hours</div>
              <div class="fs-2 fw-bold text-primary my-1" id="modalHours">40h</div>
              <span class="badge bg-primary-subtle text-primary border border-primary">Logged</span>
            </div>
          </div>
        </div>

        <!-- Filter Buttons & Search -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-primary active" id="modalTabAll" onclick="setModalFilter('all')">
              All Members (<span id="modalCountAll"><?= $totalMembers ?></span>)
            </button>
            <button type="button" class="btn btn-outline-success" id="modalTabPresent" onclick="setModalFilter('present')">
              ✓ Present (<span id="modalCountPresent">8</span>)
            </button>
            <button type="button" class="btn btn-outline-danger" id="modalTabAbsent" onclick="setModalFilter('absent')">
              ✗ Absent (<span id="modalCountAbsent">1</span>)
            </button>
          </div>

          <div style="min-width: 200px;">
            <input type="text" id="modalMemberSearch" class="form-control form-control-sm" placeholder="Search member name or code..." oninput="renderModalRoster()">
          </div>
        </div>

        <!-- Member Roster Table -->
        <div class="border rounded-3 overflow-hidden" style="max-height: 330px; overflow-y: auto;">
          <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
            <thead class="table-light sticky-top">
              <tr>
                <th style="min-width: 170px;">Member</th>
                <th>Status</th>
                <th>Check-In (IST)</th>
                <th>Check-Out (IST)</th>
                <th>Duration</th>
              </tr>
            </thead>
            <tbody id="modalRosterBody">
              <!-- Rendered via JavaScript -->
            </tbody>
          </table>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="modal-footer bg-light border-top d-flex justify-content-between align-items-center p-3">
        <a href="#" id="modalOpenRecordsBtn" class="btn btn-sm btn-outline-primary">
          <i data-lucide="external-link" style="width: 14px; height: 14px; display: inline;"></i> Open in Attendance Logs
        </a>
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script>
  window.MONTH_CALENDAR_DATA = <?= json_encode($daysData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  window.TOTAL_ACTIVE_MEMBERS = <?= (int) $totalMembers ?>;
  window.ACTIVE_POPUP_DATE = null;
  window.ACTIVE_MODAL_FILTER = 'all';

  function popupDayDetails(dateStr) {
    if (!window.MONTH_CALENDAR_DATA || !window.MONTH_CALENDAR_DATA[dateStr]) return;

    window.ACTIVE_POPUP_DATE = dateStr;
    const data = window.MONTH_CALENDAR_DATA[dateStr];

    // Update hero banner day
    const heroDayEl = document.getElementById('calHeroDay');
    if (heroDayEl) {
      const paddedDay = String(data.day).padStart(2, '0');
      heroDayEl.innerHTML = paddedDay + '<sup>' + data.day_ordinal + '</sup>';
    }

    // Modal Title & Subtitle
    document.getElementById('modalDayTitle').textContent = data.formatted_date;
    document.getElementById('modalDaySubtitle').textContent = 'Roster attendance for ' + data.short_date;

    // Status Badge
    const tagBadge = document.getElementById('modalDayStatusBadge');
    if (data.is_today) {
      tagBadge.className = 'badge bg-success text-white px-2 py-1';
      tagBadge.textContent = 'Today';
    } else if (data.holiday) {
      tagBadge.className = 'badge bg-warning text-dark px-2 py-1';
      tagBadge.textContent = data.holiday;
    } else if (data.present_count === 0 && !data.is_future) {
      tagBadge.className = 'badge bg-danger text-white px-2 py-1';
      tagBadge.textContent = 'Holiday (All Absent)';
    } else if (data.is_future) {
      tagBadge.className = 'badge bg-light text-muted border px-2 py-1';
      tagBadge.textContent = 'Upcoming';
    } else {
      tagBadge.className = 'badge bg-primary text-white px-2 py-1';
      tagBadge.textContent = 'Workday';
    }

    if (data.present_count === 0 && !data.is_future) {
      document.getElementById('modalDaySubtitle').textContent = 'Holiday: No attendance recorded for ' + data.short_date;
    } else {
      document.getElementById('modalDaySubtitle').textContent = 'Roster attendance for ' + data.short_date;
    }

    // Number of Present & Absent
    document.getElementById('modalPresentCount').textContent = data.present_count;
    document.getElementById('modalAbsentCount').textContent = data.absent_count;
    document.getElementById('modalTurnoutRate').textContent = data.turnout_percent + '% Turnout';
    const absentPercent = (100 - data.turnout_percent);
    document.getElementById('modalAbsentRate').textContent = absentPercent + '% Absent';

    document.getElementById('modalWorkingCount').textContent = data.working_count;
    document.getElementById('modalHours').textContent = data.team_hours_str;

    // Filter counts
    document.getElementById('modalCountAll').textContent = data.roster.length;
    document.getElementById('modalCountPresent').textContent = data.present_count;
    document.getElementById('modalCountAbsent').textContent = data.absent_count;

    // Link to daily attendance
    document.getElementById('modalOpenRecordsBtn').href = '<?= BASE_URL ?>/admin/attendance.php?date=' + data.date;

    // Reset filter to all
    window.ACTIVE_MODAL_FILTER = 'all';
    document.getElementById('modalTabAll').classList.add('active');
    document.getElementById('modalTabPresent').classList.remove('active');
    document.getElementById('modalTabAbsent').classList.remove('active');
    document.getElementById('modalMemberSearch').value = '';

    renderModalRoster();

    // Show Bootstrap Modal
    const modalEl = document.getElementById('adminDayModal');
    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();
  }

  function setModalFilter(filter) {
    window.ACTIVE_MODAL_FILTER = filter;
    document.getElementById('modalTabAll').classList.toggle('active', filter === 'all');
    document.getElementById('modalTabPresent').classList.toggle('active', filter === 'present');
    document.getElementById('modalTabAbsent').classList.toggle('active', filter === 'absent');
    renderModalRoster();
  }

  function renderModalRoster() {
    if (!window.ACTIVE_POPUP_DATE) return;
    const data = window.MONTH_CALENDAR_DATA[window.ACTIVE_POPUP_DATE];
    if (!data) return;

    const tbody = document.getElementById('modalRosterBody');
    const search = (document.getElementById('modalMemberSearch').value || '').trim().toLowerCase();
    const filter = window.ACTIVE_MODAL_FILTER;

    const items = data.roster.filter(m => {
      if (filter === 'present' && m.status !== 'present' && m.status !== 'working') return false;
      if (filter === 'absent' && m.status !== 'absent' && m.status !== 'upcoming') return false;

      if (search) {
        const fullStr = (m.name + ' ' + m.code + ' ' + m.role).toLowerCase();
        if (!fullStr.includes(search)) return false;
      }
      return true;
    });

    if (items.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="5" class="text-center py-4 text-muted">
            <i data-lucide="info" style="width: 24px; height: 24px; stroke-width: 1.5;" class="mb-1 d-block mx-auto text-secondary"></i>
            No members found matching filter.
          </td>
        </tr>`;
      if (window.lucide) lucide.createIcons();
      return;
    }

    let html = '';
    items.forEach(m => {
      const initial = m.name ? m.name.charAt(0).toUpperCase() : '?';

      let statusBadge = '';
      if (m.status === 'working') {
        statusBadge = '<span class="badge" style="background:#FEF3C7; color:#92400E; border:1px solid #FCD34D;">Working Now</span>';
      } else if (m.status === 'present') {
        statusBadge = '<span class="badge" style="background:#EBF8DA; color:#2E6814; border:1px solid #B6E600;">✓ Present</span>';
      } else if (m.status === 'upcoming') {
        statusBadge = '<span class="badge bg-light text-muted border">Upcoming</span>';
      } else {
        statusBadge = '<span class="badge" style="background:#FEE2E2; color:#B91C1C; border:1px solid #FCA5A5;">✗ Absent</span>';
      }

      html += `
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <div class="vt-avatar-circle-sm">${escapeHtml(initial)}</div>
              <div>
                <div class="fw-semibold text-dark">${escapeHtml(m.name)}</div>
                <small class="text-muted">${escapeHtml(m.code)} • ${escapeHtml(m.role || 'Member')}</small>
              </div>
            </div>
          </td>
          <td>${statusBadge}</td>
          <td><span class="fw-medium">${escapeHtml(m.check_in)}</span></td>
          <td><span class="fw-medium">${escapeHtml(m.check_out)}</span></td>
          <td><span class="fw-semibold text-primary">${escapeHtml(m.duration)}</span></td>
        </tr>`;
    });

    tbody.innerHTML = html;
    if (window.lucide) lucide.createIcons();
  }

  function escapeHtml(text) {
    if (!text) return '';
    return String(text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
