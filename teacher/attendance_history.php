<?php
/**
 * Student Attendance History
 * Search a student, view their attendance for a term with weeks, months, and date jump.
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

// ----- TEACHER RECORD (only needed for actual teachers) -----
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
}

// ----- AVAILABLE TERMS -----
$terms = DB::fetchAll(
    "SELECT t.term_id, t.term_number, y.year_label, t.start_date, t.end_date
     FROM terms t
     JOIN academic_years y ON t.year_id = y.year_id
     ORDER BY y.year_label DESC, t.term_number DESC"
);

// ----- SEARCH & FILTERS -----
$searchQuery   = $_GET['q'] ?? '';
$selectedTermId = isset($_GET['term_id']) ? (int)$_GET['term_id'] : 0;
$jumpDate      = $_GET['jump'] ?? '';

// If term not selected, default to current term
if (!$selectedTermId) {
    $currentTerm = DB::fetchOne("SELECT term_id FROM terms WHERE is_current = 1");
    $selectedTermId = $currentTerm['term_id'] ?? 0;
}

// Fetch student search results (no class restriction for admin)
$searchResults = [];
if (!empty($searchQuery)) {
    $searchResults = DB::fetchAll(
        "SELECT s.student_id, s.first_name, s.last_name, s.registration_number, c.class_name
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.year_id = (SELECT year_id FROM terms WHERE term_id = ?)
            AND e.status IN ('active','promoted','repeated')
         JOIN classes c ON e.class_id = c.class_id
         WHERE s.status = 'active'
           AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)
         ORDER BY s.last_name, s.first_name
         LIMIT 20",
        [$selectedTermId, "%$searchQuery%", "%$searchQuery%"]
    );
}

// Selected student
$selectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$studentInfo = null;
if ($selectedStudentId) {
    $studentInfo = DB::fetchOne(
        "SELECT s.first_name, s.last_name, s.registration_number, c.class_name
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.year_id = (SELECT year_id FROM terms WHERE term_id = ?)
            AND e.status IN ('active','promoted','repeated')
         JOIN classes c ON e.class_id = c.class_id
         WHERE s.student_id = ?",
        [$selectedTermId, $selectedStudentId]
    );
}

// Fetch attendance for selected student and term
$attendanceRows = [];
if ($selectedStudentId && $selectedTermId) {
    $termInfo = DB::fetchOne("SELECT start_date, end_date FROM terms WHERE term_id = ?", [$selectedTermId]);
    if ($termInfo) {
        $start = $termInfo['start_date'];
        $end   = $termInfo['end_date'];
        $raw = DB::fetchAll(
            "SELECT attendance_date, status
             FROM attendance
             WHERE student_id = ? AND attendance_date BETWEEN ? AND ?
             ORDER BY attendance_date",
            [$selectedStudentId, $start, $end]
        );
        $attendanceByDate = [];
        foreach ($raw as $r) {
            $attendanceByDate[$r['attendance_date']] = $r['status'];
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

            $status = $attendanceByDate[$dateStr] ?? null;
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
}

// Back link based on role
$backLink = (getUserRole() === 'admin')
    ? BASE_PATH . '/admin/dashboard.php'
    : BASE_PATH . '/teacher/attendance.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance History — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#eef2f5; color:#2c3e50; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1100px; margin:20px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:8px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid #dce4ec; margin-bottom:25px; }
        .filter-row { display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end; margin-bottom:20px; }
        .filter-group { display:flex; flex-direction:column; }
        .filter-group label { font-weight:600; margin-bottom:5px; font-size:0.9rem; }
        .filter-group input, .filter-group select { padding:8px 12px; border:1px solid #dce4ec; border-radius:6px; font-size:0.9rem; }
        .btn { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:6px; font-weight:600; cursor:pointer; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:8px 6px; text-align:center; border-bottom:1px solid #ecf0f1; font-size:0.9rem; }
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
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <!-- Search & Filters -->
    <div class="card">
        <h3>Search Student</h3>
        <form method="get" action="" class="filter-row">
            <div class="filter-group">
                <label>Term</label>
                <select name="term_id" onchange="this.form.submit()">
                    <?php foreach ($terms as $t): ?>
                        <option value="<?= $t['term_id'] ?>" <?= $t['term_id'] == $selectedTermId ? 'selected' : '' ?>>
                            <?= e($t['year_label'] . ' - Term ' . $t['term_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Search Name / Reg No</label>
                <input type="text" name="q" placeholder="Type to search..." value="<?= e($searchQuery) ?>">
                <input type="hidden" name="term_id" value="<?= $selectedTermId ?>">
            </div>
            <div class="filter-group" style="align-self:flex-end;">
                <button type="submit" class="btn">Search</button>
            </div>
        </form>

        <?php if (!empty($searchResults)): ?>
            <table>
                <thead><tr><th>Name</th><th>Reg No</th><th>Class</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($searchResults as $stu): ?>
                    <tr>
                        <td><?= e($stu['first_name'].' '.$stu['last_name']) ?></td>
                        <td><?= e($stu['registration_number']) ?></td>
                        <td><?= e($stu['class_name']) ?></td>
                        <td>
                            <a href="?student_id=<?= $stu['student_id'] ?>&term_id=<?= $selectedTermId ?>" class="btn" style="background:#27ae60;">View History</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif ($searchQuery !== ''): ?>
            <p>No students found.</p>
        <?php endif; ?>
    </div>

    <?php if ($selectedStudentId && $studentInfo): ?>
    <!-- Attendance History -->
    <div class="card">
        <h3>
            <?= e($studentInfo['first_name'].' '.$studentInfo['last_name']) ?>
            (<?= e($studentInfo['registration_number']) ?>, <?= e($studentInfo['class_name']) ?>)
        </h3>

        <!-- Date jump -->
        <form method="get" style="margin-bottom:15px;">
            <input type="hidden" name="student_id" value="<?= $selectedStudentId ?>">
            <input type="hidden" name="term_id" value="<?= $selectedTermId ?>">
            <label>Jump to date:</label>
            <input type="date" name="jump" value="<?= e($jumpDate) ?>" onchange="this.form.submit()">
        </form>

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
                            <?php $currentWeek = 0; // reset week counter visually ?>
                        <?php endif; ?>
                        <?php if ($row['week'] != $currentWeek): ?>
                            <tr class="week-header">
                                <td colspan="4" style="text-align:left; padding-left:10px;">Week <?= $row['week'] ?></td>
                            </tr>
                            <?php $currentWeek = $row['week']; ?>
                        <?php endif; ?>
                        <tr>
                            <td></td> <!-- week column already shown -->
                            <td><?= e(date('d M Y', strtotime($row['date']))) ?></td>
                            <td><?= e($row['day']) ?></td>
                            <td class="<?= 
                                $row['status'] === null ? 'not-marked' : ($row['status'] == 1 ? 'present' : 'absent')
                            ?>">
                                <?= $row['status'] === null ? '—' : ($row['status'] == 1 ? 'Present' : 'Absent') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
</body>
</html>