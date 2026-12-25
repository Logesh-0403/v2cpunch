<?php
/**
 * VibeTrack – Member Interactive Attendance Calendar
 * file: member/calendar.php
 */
require_once dirname(__DIR__) . '/includes/auth.php';
requireMember();

$pageTitle = 'Attendance Calendar';
$activeNav = 'calendar.php';

$db = getDB();
$memberId = (int) $_SESSION['user_id'];

$minDate = '2026-07-01';
$minYear = 2026;
$minMonth = 7;

$year = isset($_GET['year']) ? max($minYear, min(2100, (int) $_GET['year'])) : (int) date('Y');
$month = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : (int) date('m');

// Enforce July 2026 minimum floor
if ($year < $minYear || ($year === $minYear && $month < $minMonth)) {
    $year = $minYear;
    $month = $minMonth;
}

$startDate = sprintf('%04d-%02d-01', $year, $month);
$daysInMonth = (int) date('t', strtotime($startDate));
$endDate = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);
$firstDayOfWeek = (int) date('w', strtotime($startDate)); // 0 (Sun) to 6 (Sat)
$monthTitle = date('F Y', strtotime($startDate));

$todayStr = date('Y-m-d');
$heroDayNum = ($year === (int) date('Y') && $month === (int) date('m')) ? (int) date('j') : 1;
$heroOrdinal = date('S', strtotime(sprintf('%04d-%02d-%02d', $year, $month, $heroDayNum)));
$heroDayPadded = str_pad((string) $heroDayNum, 2, '0', STR_PAD_LEFT);

$isAtMinMonth = ($year === $minYear && $month === $minMonth);
$prevMonth = ($month === 1) ? 12 : $month - 1;
$prevYear = ($month === 1) ? $year - 1 : $year;
$prevMonthDays = (int) date('t', strtotime(sprintf('%04d-%02d-01', $prevYear, $prevMonth)));
$nextMonth = ($month === 12) ? 1 : $month + 1;
$nextYear = ($month === 12) ? $year + 1 : $year;

// Fetch attendance records for the displayed calendar month (from July 2026 onwards only)
$stmt = $db->prepare(
    "SELECT * FROM attendance
     WHERE member_id = ? AND session_date BETWEEN ? AND ? AND session_date >= ?
     ORDER BY check_in_at ASC"
);
$stmt->execute([$memberId, $startDate, $endDate, $minDate]);
$monthRecords = $stmt->fetchAll();

$daySessions = [];
$monthTotalMins = 0;
foreach ($monthRecords as $r) {
    $d = (int) date('j', strtotime($r['session_date']));
    $daySessions[$d][] = $r;
    $monthTotalMins += (int) ($r['duration_mins'] ?? 0);
}

// Fetch holidays for the displayed month
$holidayStmt = $db->prepare(
    "SELECT holiday_date, title, description FROM holidays
     WHERE holiday_date BETWEEN ? AND ?
     ORDER BY holiday_date ASC"
);
$holidayStmt->execute([$startDate, $endDate]);
$monthHolidays = [];
foreach ($holidayStmt->fetchAll() as $h) {
    $monthHolidays[$h['holiday_date']] = $h;
}

// Summary Date Range (clamped to >= 2026-07-01, defaults to selected month 1st -> end of month)
$sumFrom = isset($_GET['sum_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['sum_from']) ? $_GET['sum_from'] : $startDate;
$sumTo   = isset($_GET['sum_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['sum_to']) ? $_GET['sum_to'] : $endDate;
if ($sumFrom < $minDate) $sumFrom = $minDate;
if ($sumTo < $minDate)   $sumTo = $minDate;
if ($sumFrom > $sumTo) {
    [$sumFrom, $sumTo] = [$sumTo, $sumFrom];
}

// Fetch attendance & holidays for the summary range (from July 2026 onwards only)
$sumAttStmt = $db->prepare(
    "SELECT DISTINCT session_date FROM attendance
     WHERE member_id = ? AND session_date BETWEEN ? AND ? AND session_date >= ?"
);
$sumAttStmt->execute([$memberId, $sumFrom, $sumTo, $minDate]);
$presentDateMap = array_flip($sumAttStmt->fetchAll(PDO::FETCH_COLUMN));

$sumHolStmt = $db->prepare(
    "SELECT holiday_date FROM holidays WHERE holiday_date BETWEEN ? AND ?"
);
$sumHolStmt->execute([$sumFrom, $sumTo]);
$sumHolidayMap = array_flip($sumHolStmt->fetchAll(PDO::FETCH_COLUMN));

$totalWorkingDays = 0;
$daysPresent = 0;
$daysAbsent = 0;
$daysNotMarked = 0;

$cursor = strtotime($sumFrom);
$endTs  = strtotime($sumTo);
while ($cursor <= $endTs) {
    $dStr = date('Y-m-d', $cursor);
    // Sunday is not a mandatory holiday; only scheduled holidays in DB count as holidays
    $isHoliday = isset($sumHolidayMap[$dStr]);

    if (!$isHoliday) {
        $totalWorkingDays++;
        if (isset($presentDateMap[$dStr])) {
            $daysPresent++;
        } elseif ($dStr < $todayStr) {
            $daysAbsent++;
        } else {
            $daysNotMarked++;
        }
    }
    $cursor = strtotime('+1 day', $cursor);
}

$evaluatedDays = $daysPresent + $daysAbsent;
$attendanceRate = $evaluatedDays > 0 ? round(($daysPresent / $evaluatedDays) * 100, 1) : 0;

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<style>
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
  transition: background 0.15s ease;
}
.vt-cal-cell.is-current {
  cursor: pointer;
}
.vt-cal-cell.is-current:hover {
  background: #F1F6FD;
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
.vt-cal-range-input {
  border: 1px solid #DCE5F0;
  border-radius: 10px;
  padding: 0.42rem 0.65rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #13264A;
  background: #FFFFFF;
  width: 100%;
}
.vt-cal-stat-box {
  background: #F6F9FD;
  border: 1px solid #E5EBF4;
  border-radius: 14px;
  padding: 0.9rem 1rem;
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

<div class="row g-4 align-items-stretch">
  <!-- Left Column: Calendar Grid -->
  <div class="col-12 col-xl-7">
    <div class="vt-cal-shell h-100 d-flex flex-column justify-content-between">
      <div>
        <!-- Hero Banner Header -->
        <div class="vt-cal-hero">
          <div class="position-relative d-flex flex-wrap justify-content-between align-items-end gap-3" style="z-index: 2;">
            <div>
              <div class="vt-cal-hero-day"><?= $heroDayPadded ?><sup><?= $heroOrdinal ?></sup></div>
              <div class="vt-cal-hero-month"><?= htmlspecialchars($monthTitle) ?></div>
            </div>

            <div class="d-flex align-items-center gap-2">
              <a href="?year=<?= $prevYear ?>&month=<?= $prevMonth ?>"
                 class="vt-cal-nav-btn <?= $isAtMinMonth ? 'disabled' : '' ?>"
                 aria-label="Previous Month">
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

              <a href="?year=<?= $nextYear ?>&month=<?= $nextMonth ?>" class="vt-cal-nav-btn" aria-label="Next Month">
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
              $isToday = ($dateStr === $todayStr);
              $dow = (int) date('w', strtotime($dateStr));
              $isSunday = ($dow === 0);
              $holidayInfo = $monthHolidays[$dateStr] ?? null;
              $sessions = $daySessions[$day] ?? [];
              $hasSessions = !empty($sessions);

              // Sunday is not a mandatory holiday.
              // If member attended: Green dot (Present)
              // If absent / everyone absent on a past date: Holiday / Absent with Red dot
              if ($hasSessions) {
                  $statusKey = 'present';
                  $statusLabel = 'Present';
                  $dotColor = '#14B8A6';
              } elseif ($dateStr < $todayStr) {
                  $statusKey = 'holiday';
                  $statusLabel = $holidayInfo ? 'Holiday: ' . $holidayInfo['title'] : 'Holiday (Absent)';
                  $dotColor = '#EF4444';
              } elseif ($holidayInfo !== null) {
                  $statusKey = 'holiday';
                  $statusLabel = 'Holiday: ' . $holidayInfo['title'];
                  $dotColor = '#F59E0B';
              } else {
                  $statusKey = 'not_marked';
                  $statusLabel = 'Not Marked';
                  $dotColor = '#1E293B';
              }

              $numClasses = 'vt-cal-num';
              if ($isToday) $numClasses .= ' is-today';
              if ($dotColor === '#EF4444') $numClasses .= ' is-absent';

              $modalPayload = [
                  'date' => date('l, d M Y', strtotime($dateStr)),
                  'status' => $statusLabel,
                  'statusKey' => $statusKey,
                  'sessions' => array_map(fn($s) => [
                      'in' => toIST($s['check_in_at'], 'h:i A'),
                      'out' => !empty($s['check_out_at']) ? toIST($s['check_out_at'], 'h:i A') : 'Still Working',
                      'duration' => !empty($s['duration_mins']) ? formatDuration($s['duration_mins']) : 'In Progress'
                  ], $sessions)
              ];
            ?>
            <div class="vt-cal-cell is-current" onclick='showDayDetails(<?= json_encode($modalPayload, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
              <span class="<?= $numClasses ?>"><?= $day ?></span>
              <span class="vt-cal-dot" style="background: <?= $dotColor ?>;"></span>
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

      <!-- Color Legend -->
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

  <!-- Right Column: Date-Range Filter, Attendance Summary & Holidays -->
  <div class="col-12 col-xl-5">
    <div class="card-vt h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
          <div>
            <h5 class="mb-0 fw-bold" style="color: #13264A;">Attendance Summary</h5>
            <small class="text-muted">Records available from July 2026 onwards</small>
          </div>
          <span class="badge px-3 py-2" style="background: #EBF8DA; color: #325800; border: 1px solid #B6E600;">
            <?= $attendanceRate ?>% Rate
          </span>
        </div>

        <!-- Date-Range Selector -->
        <form method="GET" class="row g-2 mb-4">
          <input type="hidden" name="year" value="<?= $year ?>">
          <input type="hidden" name="month" value="<?= $month ?>">

          <div class="col-12 col-sm-6">
            <label class="form-label text-muted mb-1" style="font-size: 0.78rem;">From Date</label>
            <input type="date" name="sum_from" class="vt-cal-range-input" min="<?= $minDate ?>" value="<?= htmlspecialchars($sumFrom) ?>" onchange="this.form.submit()" aria-label="Summary Start Date">
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label text-muted mb-1" style="font-size: 0.78rem;">To Date</label>
            <input type="date" name="sum_to" class="vt-cal-range-input" min="<?= $minDate ?>" value="<?= htmlspecialchars($sumTo) ?>" onchange="this.form.submit()" aria-label="Summary End Date">
          </div>
        </form>

        <!-- 4 Summary Stat Tiles -->
        <div class="row g-3 mb-4">
          <div class="col-6">
            <div class="vt-cal-stat-box">
              <div class="text-muted small mb-1">Total Working Days</div>
              <div class="fs-3 fw-bold" style="color: #13264A;"><?= str_pad((string) $totalWorkingDays, 2, '0', STR_PAD_LEFT) ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="vt-cal-stat-box">
              <div class="text-muted small mb-1">Days Present</div>
              <div class="fs-3 fw-bold text-success"><?= str_pad((string) $daysPresent, 2, '0', STR_PAD_LEFT) ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="vt-cal-stat-box">
              <div class="text-muted small mb-1">Days Absent</div>
              <div class="fs-3 fw-bold text-danger"><?= str_pad((string) $daysAbsent, 2, '0', STR_PAD_LEFT) ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="vt-cal-stat-box">
              <div class="text-muted small mb-1">Not Marked</div>
              <div class="fs-3 fw-bold text-secondary"><?= str_pad((string) $daysNotMarked, 2, '0', STR_PAD_LEFT) ?></div>
            </div>
          </div>
        </div>

        <!-- Month Working Hours & Holidays -->
        <div class="p-3 rounded-3 mb-3 d-flex justify-content-between align-items-center" style="background: #F6F9FD; border: 1px solid #E2EAF4;">
          <div>
            <div class="text-muted small">Logged Hours in <?= htmlspecialchars(date('M Y', strtotime($startDate))) ?></div>
            <div class="fw-bold fs-5" style="color: #13264A;"><?= formatDuration($monthTotalMins) ?></div>
          </div>
          <i data-lucide="clock" style="width: 24px; height: 24px; color: #13264A; opacity: 0.7;"></i>
        </div>

        <?php if (!empty($monthHolidays)): ?>
          <div>
            <h6 class="text-muted text-uppercase fw-bold mb-2" style="font-size: 0.75rem;">Holidays in <?= htmlspecialchars(date('F', strtotime($startDate))) ?></h6>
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
      </div>

      <div class="mt-4 pt-3 border-top text-muted small d-flex align-items-center gap-2">
        <i data-lucide="info" style="width: 15px; height: 15px; flex-shrink: 0;"></i>
        <span>Tap any date on the calendar to inspect your exact check-in &amp; check-out times.</span>
      </div>
    </div>
  </div>
</div>

<!-- Day Detail Modal -->
<div class="modal fade" id="dayDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-bold" id="dayModalTitle">Day Details</h5>
          <span class="badge mt-1" id="dayModalStatusBadge"></span>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="dayModalSessions" class="d-flex flex-column gap-2"></div>
      </div>
    </div>
  </div>
</div>

<script>
function showDayDetails(data) {
  document.getElementById('dayModalTitle').textContent = data.date;
  const badge = document.getElementById('dayModalStatusBadge');
  const badgeStyles = {
    present: 'bg-success-subtle text-success border border-success-subtle',
    absent: 'bg-danger-subtle text-danger border border-danger-subtle',
    holiday: 'bg-warning-subtle text-warning border border-warning-subtle',
    not_marked: 'bg-secondary-subtle text-secondary border border-secondary-subtle'
  };
  badge.className = 'badge mt-1 ' + (badgeStyles[data.statusKey] || badgeStyles.not_marked);
  badge.textContent = data.status;

  const container = document.getElementById('dayModalSessions');
  if (data.sessions.length === 0) {
    container.innerHTML = `<p class="text-muted text-center py-3 mb-0">No attendance sessions recorded for this day.</p>`;
  } else {
    container.innerHTML = data.sessions.map((s, idx) => `
      <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center">
        <div>
          <small class="text-muted d-block fw-semibold" style="font-size: 0.75rem;">SESSION #${idx + 1}</small>
          <div class="fw-medium">${s.in} → ${s.out}</div>
        </div>
        <span class="badge bg-primary text-white">${s.duration}</span>
      </div>
    `).join('');
  }

  new bootstrap.Modal(document.getElementById('dayDetailModal')).show();
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
