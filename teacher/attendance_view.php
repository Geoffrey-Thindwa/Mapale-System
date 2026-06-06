<?php
/**
 * View Attendance – All teachers & admin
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
if (getUserRole() === 'teacher') {
    $teacher = DB::fetchOne(
        "SELECT t.teacher_id, t.position, t.assigned_class_id FROM teachers t WHERE t.user_id = ?",
        [$userId]
    );
    if (!$teacher) {
        session_destroy();
        header('Location: ' . BASE_PATH . '/auth/login.php');
        exit;
    }
    $teacherId = $teacher['teacher_id'];
    $position  = $teacher['position'];
    $isHT = ($position === 'HT');
} else {
    // Admin – full access like HT
    $isHT = true;
    $teacherId = 0; // not used for admin
}

// ----- AVAILABLE CLASSES -----
if ($isHT) {
    // HT or admin sees all classes
    $availableClasses = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
} else {
    // Regular teacher: only classes they teach
    $availableClasses = DB::fetchAll(
        "SELECT DISTINCT c.class_id, c.class_name
         FROM teacher_subject_assignments tsa
         JOIN classes c ON tsa.class_id = c.class_id
         WHERE tsa.teacher_id = ? AND tsa.year_id = (SELECT year_id FROM academic_years WHERE is_current = 1)
         ORDER BY c.class_name",
        [$teacherId]
    );
}

// ----- FILTERS -----
$viewClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : ($availableClasses[0]['class_id'] ?? 0);
$viewDate    = $_GET['date'] ?? date('Y-m-d');
$sortOrder   = $_GET['sort'] ?? 'last_name';
if (!in_array($sortOrder, ['first_name', 'last_name'])) $sortOrder = 'last_name';

// Validate class
$validClass = false;
foreach ($availableClasses as $c) {
    if ($c['class_id'] == $viewClassId) { $validClass = true; break; }
}
if (!$validClass) $viewClassId = 0;

// ----- FETCH STUDENTS -----
$students = [];
if ($viewClassId) {
    $orderBy = $sortOrder === 'first_name' ? "s.first_name, s.last_name" : "s.last_name, s.first_name";
    $students = DB::fetchAll(
        "SELECT s.first_name, s.last_name, s.registration_number,
                a.status
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.class_id = ? AND e.year_id = (SELECT year_id FROM academic_years WHERE is_current = 1)
            AND e.status IN ('active','promoted','repeated')
         LEFT JOIN attendance a ON a.student_id = s.student_id AND a.attendance_date = ?
         ORDER BY $orderBy",
        [$viewClassId, $viewDate]
    );
}

// ----- BACK LINK -----
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/attendance.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Attendance — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#eef2f5; color:#2c3e50; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:900px; margin:20px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:8px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid #dce4ec; margin-bottom:25px; }
        .filter-row { display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end; margin-bottom:20px; }
        .filter-group { display:flex; flex-direction:column; }
        .filter-group label { font-weight:600; margin-bottom:5px; font-size:0.9rem; }
        .filter-group select, .filter-group input { padding:8px 12px; border:1px solid #dce4ec; border-radius:6px; font-size:0.9rem; }
        .btn { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:6px; font-weight:600; cursor:pointer; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:10px 8px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th { background:#f8f9fa; color:#2c3e50; font-weight:700; }
        .present { color:#27ae60; font-weight:bold; }
        .absent { color:#e74c3c; font-weight:bold; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — View Attendance</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <div class="card">
        <h3>👁️ View Attendance</h3>
        <form method="get" class="filter-row">
            <div class="filter-group">
                <label>Class</label>
                <select name="class_id" onchange="this.form.submit()">
                    <?php foreach ($availableClasses as $c): ?>
                        <option value="<?= $c['class_id'] ?>" <?= $c['class_id']==$viewClassId?'selected':'' ?>>
                            <?= e($c['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Date</label>
                <input type="date" name="date" value="<?= e($viewDate) ?>" onchange="this.form.submit()">
            </div>
            <div class="filter-group">
                <label>Sort by</label>
                <select name="sort" onchange="this.form.submit()">
                    <option value="last_name" <?= $sortOrder=='last_name'?'selected':'' ?>>Last Name</option>
                    <option value="first_name" <?= $sortOrder=='first_name'?'selected':'' ?>>First Name</option>
                </select>
            </div>
            <div class="filter-group" style="align-self:flex-end;">
                <button type="submit" class="btn">Load</button>
            </div>
        </form>

        <?php if ($viewClassId): ?>
            <table>
                <thead>
                    <tr><th>#</th><th>Student Name</th><th>Reg No</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php $counter = 1; foreach ($students as $stu): ?>
                    <tr>
                        <td><?= $counter++ ?></td>
                        <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                        <td><?= e($stu['registration_number']) ?></td>
                        <td>
                            <?php if ($stu['status'] === null): ?>
                                <span class="absent">Not marked</span>
                            <?php elseif ($stu['status'] == 1): ?>
                                <span class="present">✅ Present</span>
                            <?php else: ?>
                                <span class="absent">❌ Absent</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>Please select a class.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>