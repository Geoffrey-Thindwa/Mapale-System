<?php
/**
 * Mark Attendance – CT / HT / Admin
 * Includes "Mark All Present" and "Clear All" buttons for fast marking.
 * Admin has full access like an HT.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['teacher', 'admin']);

$userId   = $_SESSION['user_id'];
$error    = '';
$success  = '';

// ----- ROLE‑BASED LOGIC -----
$isHT = false;
$isCT = false;
$assignedClassId = null;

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
    $isHT = ($position === 'HT');
    $isCT = ($position === 'CT');

    if (!$isHT && !$isCT) {
        header('Location: ' . BASE_PATH . '/teacher/attendance.php');
        exit;
    }
} else {
    // Admin – full access like HT
    $isHT = true;
    $isCT = false;
}

// ----- CURRENT TERM & DAYS LEFT -----
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$termStart   = $currentTerm['start_date'] ?? date('Y-m-d');
$termEnd     = $currentTerm['end_date'] ?? date('Y-m-d');

$today = new DateTime();
$end   = new DateTime($termEnd);
$daysLeft = 0;
if ($today <= $end) {
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($today, $interval, $end->modify('+1 day'));
    foreach ($period as $date) {
        if ($date->format('N') < 6) $daysLeft++;
    }
}

// ----- HANDLE MARKING -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_attendance') {
    validateCsrf();

    $postClassId = (int)($_POST['class_id'] ?? 0);
    $postDate    = $_POST['attendance_date'] ?? date('Y-m-d');

    $allowedToMark = $isHT || ($isCT && $postClassId == $assignedClassId);
    if (!$allowedToMark) {
        $error = 'You do not have permission to mark attendance for this class.';
    } else {
        $students = DB::fetchAll(
            "SELECT s.student_id
             FROM students s
             JOIN student_class_enrollments e ON s.student_id = e.student_id
             WHERE e.class_id = ? AND e.year_id = (SELECT year_id FROM academic_years WHERE is_current = 1)
                   AND e.status IN ('active','promoted','repeated')
             ORDER BY s.last_name, s.first_name",
            [$postClassId]
        );

        $markedCount = 0;
        foreach ($students as $stu) {
            $sid = $stu['student_id'];
            $statusKey = 'status_' . $sid;
            $status = isset($_POST[$statusKey]) ? 1 : 0;

            DB::execute(
                "INSERT INTO attendance (student_id, class_id, attendance_date, status, marked_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)",
                [$sid, $postClassId, $postDate, $status, $userId]
            );
            $markedCount++;
        }
        $success = "Attendance saved for $markedCount students.";
    }
}

// ----- CLASS SELECTION -----
if ($isHT) {
    // HT or admin sees all classes
    $availableClasses = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
} else {
    // CT sees only their own class
    $availableClasses = DB::fetchAll("SELECT class_id, class_name FROM classes WHERE class_id = ?", [$assignedClassId]);
}

$viewClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : ($isCT ? $assignedClassId : ($availableClasses[0]['class_id'] ?? 0));
$viewDate    = $_GET['date'] ?? date('Y-m-d');
$sortOrder   = $_GET['sort'] ?? 'last_name';
if (!in_array($sortOrder, ['first_name', 'last_name'])) {
    $sortOrder = 'last_name';
}

// Validate class
$validClass = false;
foreach ($availableClasses as $c) {
    if ($c['class_id'] == $viewClassId) {
        $validClass = true;
        break;
    }
}
if (!$validClass) $viewClassId = 0;

// Admin and HT can mark any class; CT only their own
$canMarkThisClass = ($isHT) || ($isCT && $viewClassId == $assignedClassId);

// ----- FETCH STUDENTS -----
$students = [];
if ($viewClassId) {
    $orderBy = $sortOrder === 'first_name' ? "s.first_name, s.last_name" : "s.last_name, s.first_name";
    $students = DB::fetchAll(
        "SELECT s.student_id, s.first_name, s.last_name, s.registration_number,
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

// Back link
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/attendance.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Mark Attendance — <?= e(APP_SHORT) ?></title>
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
        .btn-save { background:#27ae60; }
        .btn-mark { padding:8px 16px; border:none; border-radius:6px; font-weight:600; cursor:pointer; margin-right:10px; }
        .btn-mark-all { background:#27ae60; color:#fff; }
        .btn-clear-all { background:#e74c3c; color:#fff; }
        .days-left { font-size:0.9rem; color:#27ae60; font-weight:600; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:10px 8px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th { background:#f8f9fa; color:#2c3e50; font-weight:700; }
        .present { color:#27ae60; font-weight:bold; }
        .absent { color:#e74c3c; font-weight:bold; }
        .att-checkbox { width:20px; height:20px; cursor:pointer; }
        .alert { padding:12px; border-radius:5px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        @media (max-width:600px) { .filter-row { flex-direction:column; } }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Mark Attendance</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <?php if ($error): ?> <div class="alert alert-error"><?= e($error) ?></div> <?php endif; ?>
    <?php if ($success): ?> <div class="alert alert-success"><?= e($success) ?></div> <?php endif; ?>

    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap;">
            <h3 style="margin:0;">📝 Mark Attendance</h3>
            <span class="days-left">📅 <?= $daysLeft ?> school days left in term</span>
        </div>

        <form method="get" class="filter-row" style="margin-top:20px;">
            <?php if ($isHT): ?>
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
            <?php endif; ?>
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

        <?php if ($viewClassId && $canMarkThisClass): ?>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save_attendance">
                <input type="hidden" name="class_id" value="<?= $viewClassId ?>">
                <input type="hidden" name="attendance_date" value="<?= e($viewDate) ?>">

                <!-- Mark All / Clear All Buttons -->
                <div style="margin-bottom:10px;">
                    <button type="button" onclick="markAll()" class="btn-mark btn-mark-all">✅ Mark All Present</button>
                    <button type="button" onclick="clearAll()" class="btn-mark btn-clear-all">❌ Clear All</button>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Reg No</th>
                            <th>Status</th>
                            <th style="width:50px;">Present?</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; foreach ($students as $stu): 
                            $isPresent = ($stu['status'] == 1);
                        ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                            <td><?= e($stu['registration_number']) ?></td>
                            <td>
                                <?php if ($stu['status'] === null): ?>
                                    <span class="absent">Not marked</span>
                                <?php elseif ($isPresent): ?>
                                    <span class="present">✅ Present</span>
                                <?php else: ?>
                                    <span class="absent">❌ Absent</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center;">
                                <input type="checkbox" name="status_<?= $stu['student_id'] ?>" class="att-checkbox"
                                       <?= $isPresent ? 'checked' : '' ?>>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <button type="submit" class="btn btn-save" style="margin-top:20px;">💾 Save Attendance</button>
            </form>
        <?php else: ?>
            <p>You can only mark attendance for your assigned class.</p>
        <?php endif; ?>
    </div>
</div>

<script>
    function markAll() {
        const checkboxes = document.querySelectorAll('.att-checkbox');
        checkboxes.forEach(cb => cb.checked = true);
    }
    function clearAll() {
        const checkboxes = document.querySelectorAll('.att-checkbox');
        checkboxes.forEach(cb => cb.checked = false);
    }
</script>
</body>
</html>