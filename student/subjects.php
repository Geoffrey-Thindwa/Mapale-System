<?php
/**
 * Student Registered Subjects – Admin can view all students; student sees own subjects only.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['student', 'admin']);

$userId   = $_SESSION['user_id'];
$isAdmin  = (getUserRole() === 'admin');

// ======================== ADMIN VIEW ========================
if ($isAdmin) {
    $currentYear = DB::fetchOne("SELECT year_id FROM academic_years WHERE is_current = 1");
    $yearId = $currentYear['year_id'] ?? null;
    if (!$yearId) die("No current academic year set.");

    $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
    $search  = $_GET['q'] ?? '';
    $selectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

    $classes = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");

    $students = [];
    $studentData = null;
    $subjects = [];

    if ($selectedStudentId) {
        // Get student info and the enrolled class_id
        $studentData = DB::fetchOne(
            "SELECT s.first_name, s.last_name, s.registration_number,
                    c.class_name, c.exam_board, e.class_id
             FROM students s
             JOIN student_class_enrollments e ON s.student_id = e.student_id
                AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
             JOIN classes c ON e.class_id = c.class_id
             WHERE s.student_id = ?",
            [$yearId, $selectedStudentId]
        );
        if ($studentData) {
            $subjects = DB::fetchAll(
                "SELECT su.subject_name, su.is_compulsory
                 FROM student_subject_selections ss
                 JOIN subjects su ON ss.subject_id = su.subject_id
                 WHERE ss.student_id = ? AND ss.class_id = ? AND ss.year_id = ?
                 ORDER BY su.is_compulsory DESC, su.subject_name ASC",
                [$selectedStudentId, $studentData['class_id'], $yearId]
            );
        }
    } else {
        // Build student list with filters
        $sql = "SELECT s.student_id, s.first_name, s.last_name, s.registration_number, c.class_name
                FROM students s
                JOIN student_class_enrollments e ON s.student_id = e.student_id
                    AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
                JOIN classes c ON e.class_id = c.class_id
                WHERE s.status = 'active'";
        $params = [$yearId];

        if ($classId > 0) {
            $sql .= " AND c.class_id = ?";
            $params[] = $classId;
        }
        if (!empty($search)) {
            $sql .= " AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        $sql .= " ORDER BY s.last_name, s.first_name";

        $students = DB::fetchAll($sql, $params);
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Student Subjects — Admin</title>
        <link rel="stylesheet" href="../assets/css/global.css">
        <style>
            body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
            .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
            .header h1 { margin:0; font-size:1.3rem; }
            .container { max-width:1200px; margin:30px auto; padding:0 20px; }
            .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
            .filter-bar { display:flex; gap:15px; flex-wrap:wrap; margin-bottom:20px; align-items:center; }
            .filter-bar select, .filter-bar input { padding:10px 15px; border-radius:8px; border:1px solid #cbd5e1; font-size:0.9rem; }
            .btn { padding:10px 20px; background:#3b82f6; color:#fff; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; }
            table { width:100%; border-collapse:collapse; }
            th, td { padding:12px 15px; text-align:left; border-bottom:1px solid #e2e8f0; }
            th { background:#f8fafc; font-weight:600; color:#334155; }
            .badge { display:inline-block; padding:3px 12px; border-radius:12px; font-size:0.8rem; font-weight:600; color:#fff; }
            .badge-compulsory { background:#0ea5e9; }
            .badge-elective { background:#6b7280; }
            .back-link { display:inline-block; margin-bottom:15px; color:#3b82f6; font-weight:600; text-decoration:none; }
        </style>
    </head>
    <body>
    <div class="header">
        <h1><?= e(APP_SHORT) ?> — Student Subjects (Admin)</h1>
        <a href="../auth/logout.php" style="color:#fff; text-decoration:none; font-weight:600;">Logout</a>
    </div>
    <div class="container">
        <a href="../admin/dashboard.php" class="back-link">&larr; Back to Admin Dashboard</a>

        <?php if ($selectedStudentId && $studentData): ?>
            <!-- Single student's subjects -->
            <div class="card">
                <h3>Registered Subjects — <?= e($studentData['first_name'].' '.$studentData['last_name']) ?> (<?= e($studentData['registration_number']) ?>)</h3>
                <p><strong>Class:</strong> <?= e($studentData['class_name']) ?> (<?= e($studentData['exam_board']) ?>)</p>
                <?php if (!empty($subjects)): ?>
                <table>
                    <thead><tr><th>Subject</th><th>Type</th><th>Exam Board</th></tr></thead>
                    <tbody>
                        <?php foreach ($subjects as $sub): ?>
                        <tr>
                            <td><?= e($sub['subject_name']) ?></td>
                            <td><span class="badge <?= $sub['is_compulsory'] ? 'badge-compulsory' : 'badge-elective' ?>"><?= $sub['is_compulsory'] ? 'Compulsory' : 'Elective' ?></span></td>
                            <td><?= e($studentData['exam_board']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <p>No subjects registered for this academic year.</p>
                <?php endif; ?>
                <a href="subjects.php" class="btn" style="background:#6b7280;">← Back to List</a>
            </div>
        <?php else: ?>
            <!-- Student list -->
            <div class="card">
                <div class="filter-bar">
                    <form method="get">
                        <select name="class_id" onchange="this.form.submit()">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?= $cls['class_id'] ?>" <?= $cls['class_id']==$classId?'selected':'' ?>><?= e($cls['class_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="q" placeholder="Search name or reg..." value="<?= e($search) ?>">
                        <button type="submit" class="btn">Search</button>
                    </form>
                </div>
                <?php if (!empty($students)): ?>
                <table>
                    <thead><tr><th>Name</th><th>Reg No</th><th>Class</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($students as $stu): ?>
                        <tr>
                            <td><?= e($stu['first_name'].' '.$stu['last_name']) ?></td>
                            <td><?= e($stu['registration_number']) ?></td>
                            <td><?= e($stu['class_name']) ?></td>
                            <td><a href="?student_id=<?= $stu['student_id'] ?>" class="btn" style="background:#16a34a;">View Subjects</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?><p>No students found.</p><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    </body>
    </html>
    <?php
    exit;
}

// ======================== STUDENT VIEW ========================
$student = DB::fetchOne(
    "SELECT s.*, u.username FROM students s
     JOIN users u ON s.user_id = u.user_id
     WHERE s.user_id = ?",
    [$userId]
);
if (!$student) {
    session_destroy();
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$studentId    = $student['student_id'];
$fullName     = $student['first_name'] . ' ' . $student['last_name'];
$regNumber    = $student['registration_number'];

// ----- CURRENT ACADEMIC YEAR & CLASS -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
if (!$currentYear) {
    die("No current academic year set.");
}
$yearId = $currentYear['year_id'];

$enrollment = DB::fetchOne(
    "SELECT e.class_id, c.class_name, c.exam_board
     FROM student_class_enrollments e
     JOIN classes c ON e.class_id = c.class_id
     WHERE e.student_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')",
    [$studentId, $yearId]
);
if (!$enrollment) {
    die("You are not enrolled for the current academic year.");
}
$classId   = $enrollment['class_id'];
$className = $enrollment['class_name'];
$examBoard = $enrollment['exam_board'];

// ----- FETCH STUDENT'S SUBJECT SELECTIONS -----
$subjects = DB::fetchAll(
    "SELECT s.subject_name, s.is_compulsory
     FROM student_subject_selections ss
     JOIN subjects s ON ss.subject_id = s.subject_id
     WHERE ss.student_id = ? AND ss.class_id = ? AND ss.year_id = ?
     ORDER BY s.is_compulsory DESC, s.subject_name ASC",
    [$studentId, $classId, $yearId]
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Subjects — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body {
            margin: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f4f7fa;
        }
        .header {
            background: #667eea;
            color: #fff;
            padding: 15px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 { margin: 0; font-size: 1.3rem; }
        .header a { color: #fff; text-decoration: none; font-weight: 600; }
        .container {
            max-width: 700px;
            margin: 30px auto;
            padding: 0 20px;
        }
        .card {
            background: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }
        .card h3 {
            margin-top: 0;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
            color: #333;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            padding: 12px 10px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        th {
            background: #667eea;
            color: #fff;
            font-weight: 600;
        }
        .badge {
            display: inline-block;
            padding: 3px 12px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            color: #fff;
        }
        .badge-compulsory { background: #17a2b8; }
        .badge-elective { background: #6c757d; }
        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            color: #667eea;
            font-weight: 600;
            text-decoration: none;
        }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — My Subjects</h1>
    <a href="../auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="back-link">&larr; Back to Dashboard</a>

    <div class="card">
        <h3>Registered Subjects — <?= e($className) ?> (<?= e($examBoard) ?>)</h3>
        <p style="margin-bottom:15px;">
            <strong>Student:</strong> <?= e($fullName) ?> (<?= e($regNumber) ?>)
        </p>
        <?php if (!empty($subjects)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Type</th>
                        <th>Exam Board</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $sub): ?>
                        <tr>
                            <td><?= e($sub['subject_name']) ?></td>
                            <td>
                                <span class="badge <?= $sub['is_compulsory'] ? 'badge-compulsory' : 'badge-elective' ?>">
                                    <?= $sub['is_compulsory'] ? 'Compulsory' : 'Elective' ?>
                                </span>
                            </td>
                            <td><?= e($examBoard) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No subjects registered for this academic year.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>