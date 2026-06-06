<?php
/**
 * Teacher Dashboard
 * Overview of classes, subjects, and quick actions.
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

// ----- FETCH TEACHER RECORD -----
$teacher = DB::fetchOne(
    "SELECT t.teacher_id, t.first_name, t.last_name, t.position, t.assigned_class_id
     FROM teachers t
     WHERE t.user_id = ?",
    [$userId]
);
if (!$teacher) {
    // teacher record missing – force logout
    session_destroy();
    redirectToLogin();
}
$teacherId   = $teacher['teacher_id'];
$teacherName = $teacher['first_name'] . ' ' . $teacher['last_name'];

// ----- CURRENT ACADEMIC YEAR & TERM -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

// ----- TEACHER'S ASSIGNMENTS (subjects & classes) for current year -----
$assignments = DB::fetchAll(
    "SELECT tsa.subject_id, s.subject_name, tsa.class_id, c.class_name, c.exam_board
     FROM teacher_subject_assignments tsa
     JOIN subjects s ON tsa.subject_id = s.subject_id
     JOIN classes c ON tsa.class_id = c.class_id
     WHERE tsa.teacher_id = ? AND tsa.year_id = ?
     ORDER BY c.class_name, s.subject_name",
    [$teacherId, $yearId]
);

// Summary statistics
$totalClassesAssigned  = count(array_unique(array_column($assignments, 'class_id')));
$totalSubjectsAssigned = count($assignments);

// ----- RESULTS SUBMITTED THIS TERM (by this teacher) -----
$resultsSubmitted = 0;
if ($termId) {
    $countRow = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM exam_results WHERE submitted_by = ? AND term_id = ?",
        [$userId, $termId]
    );
    $resultsSubmitted = (int)($countRow['cnt'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header {
            background:#2c3e50; color:#fff; padding:15px 25px;
            display:flex; justify-content:space-between; align-items:center;
        }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1100px; margin:30px auto; padding:0 20px; }

        .quick-actions { display:flex; gap:20px; flex-wrap:wrap; margin-bottom:30px; }
        .quick-actions a {
            padding:12px 24px; background:#2c3e50; color:#fff;
            text-decoration:none; border-radius:8px; font-weight:600;
            transition: background 0.3s;
        }
        .quick-actions a:hover { background:#1a252f; }

        .stats-grid {
            display:grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap:20px;
            margin-bottom:30px;
        }
        .stat-card {
            background:#fff; border-radius:10px; padding:25px 20px;
            text-align:center; box-shadow:0 2px 8px rgba(0,0,0,0.06);
            animation: fadeInUp 0.6s ease-out;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .stat-card:hover { transform:translateY(-4px); box-shadow:0 12px 24px rgba(0,0,0,0.1); }
        .stat-card h3 { margin:0 0 10px; font-size:0.85rem; text-transform:uppercase; color:#888; }
        .stat-card .value { font-size:2rem; font-weight:700; color:#333; }
        @keyframes fadeInUp {
            from { opacity:0; transform:translateY(20px); }
            to { opacity:1; transform:translateY(0); }
        }

        .card {
            background:#fff; border-radius:10px; padding:25px;
            box-shadow:0 2px 8px rgba(0,0,0,0.06); margin-bottom:25px;
        }
        .card h3 { margin-top:0; }

        table { width:100%; border-collapse:collapse; margin-top:10px; }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #eee; }
        th { background:#2c3e50; color:#fff; font-weight:600; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Teacher Dashboard</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <!-- Welcome message -->
    <div style="margin-bottom:20px; font-size:1.1rem; color:#2c3e50; font-weight:600;">
        Welcome, <?= e($teacherName) ?> (<?= e($teacher['position']) ?>)
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
        <a href="<?= BASE_PATH ?>/teacher/my_classes.php">My Classes</a>
        <a href="<?= BASE_PATH ?>/teacher/my_subjects.php">My Subjects</a>
        <a href="<?= BASE_PATH ?>/teacher/enter_results.php">Enter Results</a>
        <a href="<?= BASE_PATH ?>/teacher/reports.php">Reports</a>
        <a href="<?= BASE_PATH ?>/teacher/assign_subjects.php">Assign Subjects</a>
        <a href="<?= BASE_PATH ?>/teacher/attendance.php">Attendance</a>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Classes Assigned</h3>
            <div class="value"><?= $totalClassesAssigned ?></div>
        </div>
        <div class="stat-card">
            <h3>Subjects Assigned</h3>
            <div class="value"><?= $totalSubjectsAssigned ?></div>
        </div>
        <div class="stat-card">
            <h3>Results Submitted (this term)</h3>
            <div class="value"><?= $resultsSubmitted ?></div>
        </div>
    </div>

    <!-- My Assignments Table -->
    <div class="card">
        <h3>My Assignments (<?= e($currentYear['year_label'] ?? 'N/A') ?>)</h3>
        <?php if (!empty($assignments)): ?>
        <table>
            <thead>
                <tr>
                    <th>Subject</th>
                    <th>Class</th>
                    <th>Exam Board</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignments as $ass): ?>
                <tr>
                    <td><?= e($ass['subject_name']) ?></td>
                    <td><?= e($ass['class_name']) ?></td>
                    <td><?= e($ass['exam_board']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p>No subject assignments for this academic year.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>