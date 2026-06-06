<?php
/**
 * Student – Attendance History
 * Shows the logged‑in student's own attendance records per term.
 * Uses term_id (with date‑range fallback for older NULL records).
 * The current term is always shown, even if it has no records yet.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
if (!isLoggedIn()) {
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}
$userRole = getUserRole();
if ($userRole !== 'student' && $userRole !== 'admin') {
    if ($userRole === 'teacher') header('Location: ' . BASE_PATH . '/teacher/dashboard.php');
    elseif ($userRole === 'bursar') header('Location: ' . BASE_PATH . '/bursar/dashboard.php');
    else header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

// ----- ADMIN PLACEHOLDER -----
if ($userRole === 'admin') {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Attendance History — <?= e(APP_SHORT) ?></title>
        <link rel="stylesheet" href="../assets/css/global.css">
        <style>
            body { background:#f4f7fa; margin:0; font-family:'Segoe UI',Arial,sans-serif; }
            .admin-placeholder { max-width:700px; margin:50px auto; background:#fff; padding:40px; border-radius:12px; text-align:center; box-shadow:0 4px 12px rgba(0,0,0,0.05); }
            .btn-back { display:inline-block; padding:12px 24px; background:#3b82f6; color:#fff; text-decoration:none; border-radius:8px; font-weight:600; }
        </style>
    </head>
    <body>
        <div class="admin-placeholder">
            <h2>📋 Student Attendance History</h2>
            <p>This page is for students only. Use the <a href="../teacher/attendance_history.php">Teacher Attendance History</a> page for full search.</p>
            <a href="../admin/dashboard.php" class="btn-back">← Back to Admin Dashboard</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ========== STUDENT VIEW ==========
$userId = $_SESSION['user_id'];

$student = DB::fetchOne(
    "SELECT s.student_id, s.first_name, s.last_name, s.registration_number
     FROM students s WHERE s.user_id = ?",
    [$userId]
);
if (!$student) {
    session_destroy();
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$studentId = $student['student_id'];
$fullName  = $student['first_name'] . ' ' . $student['last_name'];

// ----- CURRENT TERM -----
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$currentTermId = $currentTerm['term_id'] ?? null;

// ----- FETCH ALL TERMS (newest first) -----
$allTerms = DB::fetchAll(
    "SELECT t.term_id, t.term_number, y.year_label, t.start_date, t.end_date
     FROM terms t
     JOIN academic_years y ON t.year_id = y.year_id
     ORDER BY y.year_label DESC, t.term_number DESC"
);

// ----- BUILD LIST OF TERMS THAT HAVE ATTENDANCE RECORDS FOR THIS STUDENT -----
$availableTerms = [];
$currentTermIncluded = false;
foreach ($allTerms as $t) {
    $count = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM attendance
         WHERE student_id = ? AND (term_id = ? OR (term_id IS NULL AND attendance_date BETWEEN ? AND ?))",
        [$studentId, $t['term_id'], $t['start_date'], $t['end_date']]
    );
    if ($count && (int)$count['cnt'] > 0) {
        $availableTerms[] = $t;
        if ($t['term_id'] == $currentTermId) {
            $currentTermIncluded = true;
        }
    }
}

// Always include the current term even if it has no records
if (!$currentTermIncluded && $currentTermId) {
    // Find the current term in the allTerms list
    foreach ($allTerms as $t) {
        if ($t['term_id'] == $currentTermId) {
            array_unshift($availableTerms, $t); // put it first
            break;
        }
    }
}

// ----- SELECTED TERM -----
$selectedTermId = isset($_GET['term_id']) ? (int)$_GET['term_id'] : 0;
if (!$selectedTermId) {
    $selectedTermId = $currentTermId ?: ($availableTerms[0]['term_id'] ?? 0);
}

$termInfo = null;
foreach ($availableTerms as $t) {
    if ($t['term_id'] == $selectedTermId) {
        $termInfo = $t;
        break;
    }
}
if (!$termInfo && !empty($availableTerms)) {
    $termInfo = $availableTerms[0];
    $selectedTermId = $termInfo['term_id'];
}

// ----- FETCH ATTENDANCE DATA FOR SELECTED TERM -----
$attendanceRows = [];
if ($termInfo) {
    $start = $termInfo['start_date'];
    $end   = $termInfo['end_date'];

    $raw = DB::fetchAll(
        "SELECT attendance_date, status
         FROM attendance
         WHERE student_id = ? AND (term_id = ? OR (term_id IS NULL AND attendance_date BETWEEN ? AND ?))
         ORDER BY attendance_date",
        [$studentId, $selectedTermId, $start, $end]
    );

    $byDate = [];
    foreach ($raw as $r) {
        $byDate[$r['attendance_date']] = $r['status'];
    }

    $period = new DatePeriod(
        new DateTime($start),
        new DateInterval('P1D'),
        (new DateTime($end))->modify('+1 day')
    );

    $weekNumber = 1;
    $lastMonth = '';
    foreach ($period as $date) {
        $dateStr = $date->format('Y-m-d');
        $dayOfWeek = $date->format('N');
        if ($dayOfWeek == 1 && $dateStr != $start) {
            $weekNumber++;
        }
        $monthName = $date->format('F Y');
        $monthChange = ($monthName !== $lastMonth);
        $lastMonth = $monthName;

        $status = $byDate[$dateStr] ?? null;
        $attendanceRows[] = [
            'date'         => $dateStr,
            'day'          => $date->format('D'),
            'week'         => $weekNumber,
            'month'        => $monthName,
            'month_change' => $monthChange,
            'status'       => $status
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance History — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; color:#2c3e50; }
        .header { background:#667eea; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:900px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); margin-bottom:25px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#667eea; font-weight:600; text-decoration:none; }
        .term-selector { margin-bottom:20px; }
        .term-selector select { padding:8px 12px; border-radius:5px; border:1px solid #ccc; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:10px 12px; text-align:center; border-bottom:1px solid #ecf0f1; font-size:0.9rem; }
        th { background:#f8f9fa; color:#2c3e50; font-weight:700; position:sticky; top:0; }
        .present { background:#d4edda; color:#155724; font-weight:bold; }
        .absent { background:#f8d7da; color:#721c24; font-weight:bold; }
        .not-marked { background:#fff3cd; color:#856404; }
        .month-header { background:#e9ecef; font-weight:bold; }
        .week-header { background:#f8f9fa; font-weight:600; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Attendance History</h1>
    <a href="../auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="back-link">&larr; Back to Dashboard</a>

    <div class="card">
        <h3>Attendance History for <?= e($fullName) ?></h3>
        <?php if (!empty($availableTerms)): ?>
            <div class="term-selector">
                <form method="get">
                    <label for="term_id">Select Term:</label>
                    <select name="term_id" id="term_id" onchange="this.form.submit()">
                        <?php foreach ($availableTerms as $t): ?>
                            <option value="<?= $t['term_id'] ?>" <?= $t['term_id'] == $selectedTermId ? 'selected' : '' ?>>
                                <?= e($t['year_label']) ?> — Term <?= $t['term_number'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        <?php else: ?>
            <p>No terms available.</p>
        <?php endif; ?>

        <?php if ($selectedTermId && !empty($attendanceRows)): ?>
            <div style="max-height:500px; overflow-y:auto; border:1px solid #ecf0f1; border-radius:6px;">
                <table>
                    <thead>
                        <tr>
                            <th>Week</th>
                            <th>Date</th>
                            <th>Day</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $currentWeek = 0; $currentMonth = ''; ?>
                        <?php foreach ($attendanceRows as $row): ?>
                            <?php if ($row['month_change']): ?>
                                <tr class="month-header">
                                    <td colspan="4"><strong><?= e($row['month']) ?></strong></td>
                                </tr>
                                <?php $currentWeek = 0; ?>
                            <?php endif; ?>
                            <?php if ($row['week'] != $currentWeek): ?>
                                <tr class="week-header">
                                    <td colspan="4" style="text-align:left; padding-left:10px;">Week <?= $row['week'] ?></td>
                                </tr>
                                <?php $currentWeek = $row['week']; ?>
                            <?php endif; ?>
                            <tr>
                                <td></td>
                                <td><?= e(date('d M Y', strtotime($row['date']))) ?></td>
                                <td><?= e($row['day']) ?></td>
                                <td class="<?= $row['status'] === null ? 'not-marked' : ($row['status'] == 1 ? 'present' : 'absent') ?>">
                                    <?= $row['status'] === null ? '—' : ($row['status'] == 1 ? 'Present' : 'Absent') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($selectedTermId): ?>
            <p>No attendance records found for this term.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>