<?php
/**
 * Attendance Dashboard
 * - Frequency polygon of attendance trend
 * - Real‑time calendar
 * - Links to Mark / View attendance
 * Admin access granted.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['teacher', 'admin']);

$userId = $_SESSION['user_id'];

// ----- ROLE‑BASED LOGIC -----
$isHT = false;
$isCT = false;
$assignedClassId = null;
$teacherId = 0;
if (getUserRole() === 'teacher') {
    $teacher = DB::fetchOne(
        "SELECT t.teacher_id, t.position, t.assigned_class_id
         FROM teachers t WHERE t.user_id = ?",
        [$userId]
    );
    if (!$teacher) {
        session_destroy();
        header('Location: ' . BASE_PATH . '/auth/login.php');
        exit;
    }
    $position        = $teacher['position'];
    $assignedClassId = $teacher['assigned_class_id'];
    $teacherId       = $teacher['teacher_id'];
    $isHT = ($position === 'HT');
    $isCT = ($position === 'CT');
} else {
    // Admin – full access like HT
    $isHT = true;
    $isCT = false;
}

$canMark = ($isHT || $isCT); // admin can also mark (isHT true)

// ----- CURRENT TERM -----
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$termStart = $currentTerm['start_date'] ?? date('Y-m-01');
$termEnd   = $currentTerm['end_date'] ?? date('Y-m-t');

// ----- CLASS SELECTION FOR CHART -----
$availableClasses = [];
if ($isHT) {
    $availableClasses = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
} else {
    $availableClasses = DB::fetchAll(
        "SELECT DISTINCT c.class_id, c.class_name
         FROM teacher_subject_assignments tsa
         JOIN classes c ON tsa.class_id = c.class_id
         WHERE tsa.teacher_id = ? AND tsa.year_id = (SELECT year_id FROM academic_years WHERE is_current = 1)
         ORDER BY c.class_name",
        [$teacherId]
    );
}

$chartClassId = isset($_GET['chart_class']) ? (int)$_GET['chart_class'] : 0;
if (!$chartClassId && !empty($availableClasses)) {
    // default for CT to their assigned class, otherwise first available
    if ($isCT && $assignedClassId) {
        $chartClassId = $assignedClassId;
    } else {
        $chartClassId = $availableClasses[0]['class_id'];
    }
}

// ----- ATTENDANCE DATA FOR FREQUENCY POLYGON -----
$startDate = date('Y-m-d', strtotime('-30 days'));
if ($termStart > $startDate) $startDate = $termStart;
$endDate = date('Y-m-d');

$attendanceTrend = [];
if ($chartClassId) {
    $rows = DB::fetchAll(
        "SELECT attendance_date, COUNT(*) AS present_count
         FROM attendance
         WHERE class_id = ? AND attendance_date BETWEEN ? AND ? AND status = 1
         GROUP BY attendance_date
         ORDER BY attendance_date",
        [$chartClassId, $startDate, $endDate]
    );

    $period = new DatePeriod(
        new DateTime($startDate),
        new DateInterval('P1D'),
        (new DateTime($endDate))->modify('+1 day')
    );
    foreach ($period as $date) {
        $d = $date->format('Y-m-d');
        $attendanceTrend[$d] = 0;
    }
    foreach ($rows as $row) {
        $attendanceTrend[$row['attendance_date']] = (int)$row['present_count'];
    }
}

$chartLabels = json_encode(array_keys($attendanceTrend));
$chartData   = json_encode(array_values($attendanceTrend));

// ----- CALENDAR (current month) -----
$today = new DateTime();
$currentMonth = $today->format('Y-m');
$firstDay = new DateTime($currentMonth . '-01');
$lastDay  = (clone $firstDay)->modify('last day of this month');
$startDayOfWeek = $firstDay->format('N');
$daysInMonth = $lastDay->format('j');

$calendarDays = [];
for ($i = 1; $i < $startDayOfWeek; $i++) {
    $calendarDays[] = null;
}
for ($d = 1; $d <= $daysInMonth; $d++) {
    $calendarDays[] = $d;
}
$weeks = array_chunk($calendarDays, 7);

// ----- BACK LINK -----
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#eef2f5; color:#2c3e50; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1100px; margin:20px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:8px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid #dce4ec; margin-bottom:25px; }
        .quick-links { display:flex; gap:20px; flex-wrap:wrap; margin-bottom:25px; }
        .quick-links a {
            padding:12px 24px; background:#2c3e50; color:#fff; text-decoration:none;
            border-radius:8px; font-weight:600;
        }
        .quick-links a:hover { background:#1a252f; }
        .chart-row { display:flex; gap:25px; flex-wrap:wrap; }
        .chart-box { flex:2; min-width:300px; }
        .calendar-box { flex:1; min-width:250px; }
        table.calendar { width:100%; border-collapse:collapse; }
        table.calendar th, table.calendar td { text-align:center; padding:8px; border:1px solid #ecf0f1; }
        table.calendar th { background:#f8f9fa; }
        .today { background:#2c3e50; color:#fff; border-radius:50%; font-weight:bold; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Attendance</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <!-- Quick Links -->
    <div class="quick-links">
        <?php if ($canMark): ?>
            <a href="<?= BASE_PATH ?>/teacher/attendance_mark.php">📝 Mark Attendance</a>
        <?php endif; ?>
        <a href="<?= BASE_PATH ?>/teacher/attendance_view.php">👁️ Todays Attendance</a>
        <a href="<?= BASE_PATH ?>/teacher/attendance_history.php">📋 Attendance History</a>
    </div>

    <div class="chart-row">
        <!-- Frequency Polygon -->
        <div class="card chart-box">
            <h3>Attendance Trend (<?= e($availableClasses[array_search($chartClassId, array_column($availableClasses, 'class_id'))]['class_name'] ?? '') ?>)</h3>
            <form method="get" style="margin-bottom:15px;">
                <select name="chart_class" onchange="this.form.submit()">
                    <?php foreach ($availableClasses as $cls): ?>
                        <option value="<?= $cls['class_id'] ?>" <?= $cls['class_id']==$chartClassId?'selected':'' ?>>
                            <?= e($cls['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <canvas id="attendanceChart" height="200"></canvas>
        </div>

        <!-- Calendar -->
        <div class="card calendar-box">
            <h3><?= $today->format('F Y') ?></h3>
            <table class="calendar">
                <thead>
                    <tr><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th><th>Sun</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($weeks as $week): ?>
                    <tr>
                        <?php foreach ($week as $day): ?>
                            <td class="<?= ($day == $today->format('j')) ? 'today' : '' ?>">
                                <?= $day ?? '' ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    const ctx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= $chartLabels ?>,
            datasets: [{
                label: 'Present Students',
                data: <?= $chartData ?>,
                borderColor: '#27ae60',
                backgroundColor: 'rgba(39,174,96,0.1)',
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'Students Present' } },
                x: { title: { display: true, text: 'Date' } }
            }
        }
    });
</script>
</body>
</html>