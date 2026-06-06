<?php
/**
 * Teacher / Admin – My Classes
 * Classic layout: vertical sidebar + scrollable student list with live search.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
allowRole('teacher');

$userId = $_SESSION['user_id'];
$isAdmin = (getUserRole() === 'admin');

// ----- TEACHER RECORD (admin bypass) -----
$teacherId = 0;
if (!$isAdmin) {
    $teacher = DB::fetchOne(
        "SELECT teacher_id, first_name, last_name FROM teachers WHERE user_id = ?",
        [$userId]
    );
    if (!$teacher) {
        session_destroy();
        header('Location: ' . BASE_PATH . '/auth/login.php');
        exit;
    }
    $teacherId = $teacher['teacher_id'];
}

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;

// ----- CLASSES: admin sees all, teacher sees assigned classes -----
if ($isAdmin) {
    $assignedClasses = DB::fetchAll(
        "SELECT c.class_id, c.class_name, c.exam_board
         FROM classes c
         ORDER BY c.class_name"
    );
} else {
    $assignedClasses = DB::fetchAll(
        "SELECT DISTINCT c.class_id, c.class_name, c.exam_board
         FROM teacher_subject_assignments tsa
         JOIN classes c ON tsa.class_id = c.class_id
         WHERE tsa.teacher_id = ? AND tsa.year_id = ?
         ORDER BY c.class_name",
        [$teacherId, $yearId]
    );
}

// Determine selected class (default to first)
$selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;
if ($selectedClassId && !in_array($selectedClassId, array_column($assignedClasses, 'class_id'))) {
    $selectedClassId = null;
}
if (!$selectedClassId && !empty($assignedClasses)) {
    $selectedClassId = $assignedClasses[0]['class_id'];
}

// Fetch students for selected class
$students = [];
if ($selectedClassId) {
    $students = DB::fetchAll(
        "SELECT s.first_name, s.last_name, s.registration_number, s.gender
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
         WHERE e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         ORDER BY s.last_name, s.first_name",
        [$selectedClassId, $yearId]
    );
}

// Get selected class name & board
$selectedClassName = '';
$selectedExamBoard = '';
foreach ($assignedClasses as $cls) {
    if ($cls['class_id'] == $selectedClassId) {
        $selectedClassName = $cls['class_name'];
        $selectedExamBoard = $cls['exam_board'];
        break;
    }
}

// Back link
$backLink = $isAdmin ? '../admin/dashboard.php' : 'dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Classes — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body {
            margin:0; font-family:'Segoe UI',Arial,sans-serif;
            background:#eef2f5; color:#2c3e50;
        }
        .header {
            background:#2c3e50; color:#fff; padding:15px 25px;
            display:flex; justify-content:space-between; align-items:center;
            box-shadow:0 2px 6px rgba(0,0,0,0.1);
        }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container {
            max-width:1200px; margin:20px auto; padding:0 20px;
            display:flex; gap:25px;
        }
        .back-link {
            display:inline-block; margin:20px 20px 10px;
            color:#2c3e50; font-weight:600; text-decoration:none;
        }
        .back-link:hover { text-decoration:underline; }

        /* Sidebar */
        .sidebar {
            width:240px; background:#fff; border-radius:8px;
            padding:20px 0; box-shadow:0 2px 8px rgba(0,0,0,0.06);
            align-self:flex-start;
            border:1px solid #dce4ec;
        }
        .sidebar h3 {
            margin:0 0 15px 20px; font-size:0.95rem; color:#2c3e50;
            text-transform:uppercase; letter-spacing:0.5px;
        }
        .sidebar ul { list-style:none; padding:0; margin:0; }
        .sidebar li { margin:0; }
        .sidebar a {
            display:block; padding:12px 20px; text-decoration:none;
            font-weight:600; color:#2c3e50; transition: all 0.2s;
            border-left:4px solid transparent;
        }
        .sidebar a:hover { background:#f4f7fa; border-left-color:#2c3e50; }
        .sidebar a.active {
            background:#2c3e50; color:#fff; border-left-color:#2c3e50;
        }

        /* Main panel */
        .main-panel {
            flex:1; background:#fff; border-radius:8px;
            padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06);
            border:1px solid #dce4ec;
        }
        .main-panel h3 {
            margin:0 0 20px; font-size:1.2rem; color:#2c3e50;
            border-bottom:2px solid #ecf0f1; padding-bottom:12px;
        }

        /* Search bar */
        .search-box {
            display:flex; justify-content:flex-end; margin-bottom:15px;
        }
        .search-box input {
            padding:8px 12px; border:1px solid #dce4ec; border-radius:6px;
            width:240px; font-size:0.9rem;
        }
        .search-box input:focus { outline:none; border-color:#2c3e50; }

        /* Fixed-height scrollable table */
        .table-wrapper {
            max-height:400px; overflow-y:auto; border:1px solid #ecf0f1;
            border-radius:6px;
        }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 12px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th {
            background:#f8f9fa; color:#2c3e50; font-weight:700;
            position:sticky; top:0; z-index:1;
        }
        tr:last-child td { border-bottom:none; }
        tr:hover td { background:#f4f7fa; }

        @media (max-width:768px) {
            .container { flex-direction:column; }
            .sidebar { width:100%; }
        }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — My Classes</h1>
    <a href="../auth/logout.php">Logout</a>
</div>

<a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

<div class="container">
    <?php if (empty($assignedClasses)): ?>
        <div class="main-panel" style="flex:1;">
            <p>No classes available for the current academic year.</p>
        </div>
    <?php else: ?>
        <!-- Sidebar Navigation -->
        <div class="sidebar">
            <h3><?= $isAdmin ? 'All Classes' : 'My Classes' ?></h3>
            <ul>
                <?php foreach ($assignedClasses as $cls): ?>
                    <li>
                        <a href="?class_id=<?= $cls['class_id'] ?>"
                           class="<?= $cls['class_id'] == $selectedClassId ? 'active' : '' ?>">
                            <?= e($cls['class_name']) ?> (<?= e($cls['exam_board']) ?>)
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Student List -->
        <div class="main-panel">
            <h3><?= e($selectedClassName) ?> — Enrolled Students (<?= e($currentYear['year_label'] ?? '') ?>)</h3>

            <!-- Search -->
            <div class="search-box">
                <input type="text" id="studentSearch" placeholder="Search by name or reg number..." 
                       onkeyup="filterTable()" autocomplete="off">
            </div>

            <div class="table-wrapper">
                <table id="studentTable">
                    <thead>
                        <tr>
                            <th style="width:50px;">#</th>
                            <th>Student Name</th>
                            <th>Registration Number</th>
                            <th>Gender</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($students)): ?>
                            <?php $counter = 1; ?>
                            <?php foreach ($students as $stu): ?>
                            <tr>
                                <td><?= $counter++ ?></td>
                                <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                                <td><?= e($stu['registration_number']) ?></td>
                                <td><?= e($stu['gender']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" style="text-align:center; padding:20px;">No students found for this class.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    function filterTable() {
        const input = document.getElementById('studentSearch');
        const filter = input.value.toUpperCase();
        const table = document.getElementById('studentTable');
        const rows = table.getElementsByTagName('tr');

        for (let i = 1; i < rows.length; i++) { // skip header row
            const cells = rows[i].getElementsByTagName('td');
            if (cells.length > 0) {
                const nameText = cells[1]?.textContent || cells[1]?.innerText || '';
                const regText = cells[2]?.textContent || cells[2]?.innerText || '';
                if (nameText.toUpperCase().indexOf(filter) > -1 || regText.toUpperCase().indexOf(filter) > -1) {
                    rows[i].style.display = '';
                } else {
                    rows[i].style.display = 'none';
                }
            }
        }
    }
</script>
</body>
</html>