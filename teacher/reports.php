<?php
/**
 * Teacher / Admin – Reports
 * Top 10, Failing Students, Subject Performance. Printable PDF export.
 * Admin sees all classes and subjects.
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

// ----- ROLE‑BASED SETUP -----
$isAdmin = (getUserRole() === 'admin');
$teacherId = 0;

if (!$isAdmin) {
    $teacher = DB::fetchOne("SELECT teacher_id FROM teachers WHERE user_id = ?", [$userId]);
    if (!$teacher) {
        session_destroy();
        header('Location: ' . BASE_PATH . '/auth/login.php');
        exit;
    }
    $teacherId = $teacher['teacher_id'];
}

// ----- CURRENT YEAR & TERM -----
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

// ----- CLASSES (admin sees all, teacher sees assigned) -----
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

// ----- FILTERS -----
$classId    = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$termId     = isset($_GET['term_id']) ? (int)$_GET['term_id'] : ($termId ?? 0);
$reportType = $_GET['report'] ?? 'top10';
$subjectId  = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

// Validate class
$validClass = false;
$classBoard = '';
$className  = '';
foreach ($assignedClasses as $c) {
    if ($c['class_id'] == $classId) {
        $validClass = true;
        $classBoard = $c['exam_board'];
        $className = $c['class_name'];
        break;
    }
}
if (!$validClass) $classId = 0;

// ----- AVAILABLE TERMS (for selected class) -----
if ($classId) {
    if ($isAdmin) {
        $availableTerms = DB::fetchAll(
            "SELECT DISTINCT t.term_id, t.term_number, y.year_label
             FROM exam_results er
             JOIN terms t ON er.term_id = t.term_id
             JOIN academic_years y ON t.year_id = y.year_id
             WHERE er.class_id = ?
             ORDER BY y.year_label, t.term_number",
            [$classId]
        );
    } else {
        $availableTerms = DB::fetchAll(
            "SELECT DISTINCT t.term_id, t.term_number, y.year_label
             FROM exam_results er
             JOIN terms t ON er.term_id = t.term_id
             JOIN academic_years y ON t.year_id = y.year_id
             WHERE er.class_id = ? AND er.submitted_by = ?
             ORDER BY y.year_label, t.term_number",
            [$classId, $userId]
        );
    }
} else {
    $availableTerms = [];
}

// ----- SUBJECTS FOR SELECTED CLASS -----
$assignedSubjects = [];
if ($classId && $validClass) {
    if ($isAdmin) {
        $assignedSubjects = DB::fetchAll(
            "SELECT s.subject_id, s.subject_name
             FROM class_subjects cs
             JOIN subjects s ON cs.subject_id = s.subject_id
             WHERE cs.class_id = ?
             ORDER BY s.subject_name",
            [$classId]
        );
    } else {
        $assignedSubjects = DB::fetchAll(
            "SELECT s.subject_id, s.subject_name
             FROM teacher_subject_assignments tsa
             JOIN subjects s ON tsa.subject_id = s.subject_id
             WHERE tsa.teacher_id = ? AND tsa.class_id = ? AND tsa.year_id = ?
             ORDER BY s.subject_name",
            [$teacherId, $classId, $yearId]
        );
    }
}

// ----- REPORT DATA -----
$reportData = [];
$reportTitle = '';
$showReport = ($classId && $termId);

if ($showReport) {
    // Fetch class board (already in $classBoard)
    $board = $classBoard;

    if ($reportType === 'top10') {
        $termInfo = DB::fetchOne("SELECT t.term_number, y.year_label FROM terms t JOIN academic_years y ON t.year_id = y.year_id WHERE t.term_id = ?", [$termId]);
        $termNumber = $termInfo['term_number'] ?? '';
        $yearLabel  = $termInfo['year_label'] ?? '';
        $reportTitle = "Top 10 Students – $className, Term $termNumber ($yearLabel)";
        if ($board === 'JCE') {
            $reportData = DB::fetchAll(
                "SELECT s.first_name, s.last_name, s.registration_number,
                        ROUND(AVG(er.score), 1) AS average_score,
                        COUNT(DISTINCT er.subject_id) AS subjects_taken,
                        SUM(CASE WHEN gs.is_pass = 1 THEN 1 ELSE 0 END) AS subjects_passed
                 FROM exam_results er
                 JOIN students s ON er.student_id = s.student_id
                 JOIN grading_scales gs ON gs.exam_board = ? AND er.score BETWEEN gs.min_score AND gs.max_score
                 WHERE er.class_id = ? AND er.term_id = ?
                 GROUP BY er.student_id
                 ORDER BY average_score DESC
                 LIMIT 10",
                [$board, $classId, $termId]
            );
        } else { // MSCE
            $reportData = DB::fetchAll(
                "SELECT s.first_name, s.last_name, s.registration_number,
                        ROUND(AVG(CAST(gs.grade_label AS UNSIGNED)), 1) AS average_grade,
                        COUNT(DISTINCT er.subject_id) AS subjects_taken
                 FROM exam_results er
                 JOIN students s ON er.student_id = s.student_id
                 JOIN grading_scales gs ON gs.exam_board = ? AND er.score BETWEEN gs.min_score AND gs.max_score
                 WHERE er.class_id = ? AND er.term_id = ?
                 GROUP BY er.student_id
                 ORDER BY average_grade ASC
                 LIMIT 10",
                [$board, $classId, $termId]
            );
        }
    } elseif ($reportType === 'failing') {
        $termNumber = DB::fetchOne("SELECT term_number FROM terms WHERE term_id = ?", [$termId])['term_number'];
        $reportTitle = "Failing Students (average < 50) – $className, Term $termNumber";
        $reportData = DB::fetchAll(
            "SELECT s.first_name, s.last_name, s.registration_number,
                    ROUND(AVG(er.score), 1) AS average_score,
                    COUNT(DISTINCT er.subject_id) AS subjects_taken,
                    SUM(CASE WHEN gs.is_pass = 1 THEN 1 ELSE 0 END) AS subjects_passed
             FROM exam_results er
             JOIN students s ON er.student_id = s.student_id
             JOIN grading_scales gs ON gs.exam_board = ? AND er.score BETWEEN gs.min_score AND gs.max_score
             WHERE er.class_id = ? AND er.term_id = ?
             GROUP BY er.student_id
             HAVING average_score < 50
             ORDER BY average_score ASC",
            [$board, $classId, $termId]
        );
    } elseif ($reportType === 'subject' && $subjectId) {
        $subjectName = DB::fetchOne("SELECT subject_name FROM subjects WHERE subject_id = ?", [$subjectId])['subject_name'] ?? 'Unknown';
        $termNumber = DB::fetchOne("SELECT term_number FROM terms WHERE term_id = ?", [$termId])['term_number'];
        $reportTitle = "Subject Performance – $subjectName ($className), Term $termNumber";
        $reportData = DB::fetchAll(
            "SELECT s.first_name, s.last_name, s.registration_number,
                    er.score, er.grade
             FROM exam_results er
             JOIN students s ON er.student_id = s.student_id
             WHERE er.class_id = ? AND er.term_id = ? AND er.subject_id = ?
             ORDER BY s.last_name, s.first_name",
            [$classId, $termId, $subjectId]
        );
        if (empty($reportData)) {
            $showReport = false;
        }
    }
}

// ----- PDF EXPORT -----
if (isset($_GET['export']) && $_GET['export'] === 'pdf' && $showReport) {
    require_once SMS_ROOT . '/vendor/dompdf/vendor/autoload.php'; // adjust to your actual autoload path

    ob_start();
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="utf-8">
        <title>Report</title>
        <style>
            body { font-family: 'Segoe UI', Arial, sans-serif; margin: 20px; font-size: 13px; }
            h2 { text-align: center; margin-bottom: 5px; }
            table { width: 100%; border-collapse: collapse; margin-top: 15px; }
            th, td { border: 1px solid #000; padding: 6px 8px; text-align: left; }
            th { background: #eee; }
        </style>
    </head>
    <body>
        <h2><?= e($reportTitle) ?></h2>
        <?php if ($reportType === 'top10' || $reportType === 'failing'): ?>
            <table>
                <thead><tr><th>#</th><th>Student</th><th>Reg No</th><th>Average</th><th>Subjects</th><th>Passed</th></tr></thead>
                <tbody>
                    <?php $i=1; foreach ($reportData as $r): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= e($r['first_name'].' '.$r['last_name']) ?></td>
                            <td><?= e($r['registration_number']) ?></td>
                            <td><?= isset($r['average_score']) ? $r['average_score'].'%' : $r['average_grade'] ?></td>
                            <td><?= $r['subjects_taken'] ?></td>
                            <td><?= $r['subjects_passed'] ?? '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif ($reportType === 'subject'): ?>
            <table>
                <thead><tr><th>#</th><th>Student</th><th>Reg No</th><th>Score</th><th>Grade</th></tr></thead>
                <tbody>
                    <?php $i=1; foreach ($reportData as $r): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= e($r['first_name'].' '.$r['last_name']) ?></td>
                            <td><?= e($r['registration_number']) ?></td>
                            <td><?= $r['score'] ?>%</td>
                            <td><?= e($r['grade']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </body>
    </html>
    <?php
    $html = ob_get_clean();

    $dompdf = new \Dompdf\Dompdf();
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $filename = 'Report_' . date('Ymd_His') . '.pdf';
    $dompdf->stream($filename, ['Attachment' => 1]);
    exit;
}

// Back link
$backLink = $isAdmin ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#eef2f5; color:#2c3e50; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; box-shadow:0 2px 6px rgba(0,0,0,0.1); }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1100px; margin:20px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:8px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid #dce4ec; margin-bottom:25px; }
        .filter-row { display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end; margin-bottom:20px; }
        .filter-group { display:flex; flex-direction:column; }
        .filter-group label { font-weight:600; margin-bottom:5px; font-size:0.9rem; }
        .filter-group select, .filter-group input { padding:8px 12px; border:1px solid #dce4ec; border-radius:6px; font-size:0.9rem; }
        .btn { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:6px; font-weight:600; cursor:pointer; }
        .btn:hover { background:#1a252f; }
        .btn-export { background:#27ae60; margin-left:10px; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th { background:#f8f9fa; color:#2c3e50; font-weight:700; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Reports</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <!-- Filter Card -->
    <div class="card">
        <h3>Generate Report</h3>
        <form method="get" action="">
            <div class="filter-row">
                <div class="filter-group">
                    <label>Class *</label>
                    <select name="class_id" required>
                        <option value="">-- Choose Class --</option>
                        <?php foreach ($assignedClasses as $c): ?>
                            <option value="<?= $c['class_id'] ?>" <?= $c['class_id']==$classId?'selected':'' ?>>
                                <?= e($c['class_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Term *</label>
                    <select name="term_id" required>
                        <option value="">-- Choose Term --</option>
                        <?php foreach ($availableTerms as $t): ?>
                            <option value="<?= $t['term_id'] ?>" <?= $t['term_id']==$termId?'selected':'' ?>>
                                <?= e($t['year_label']) ?> – Term <?= $t['term_number'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Report Type *</label>
                    <select name="report" onchange="this.form.submit()">
                        <option value="top10" <?= $reportType=='top10'?'selected':'' ?>>Top 10 Students</option>
                        <option value="failing" <?= $reportType=='failing'?'selected':'' ?>>Failing Students</option>
                        <option value="subject" <?= $reportType=='subject'?'selected':'' ?>>Subject Performance</option>
                    </select>
                </div>
                <?php if ($reportType === 'subject'): ?>
                <div class="filter-group">
                    <label>Subject *</label>
                    <select name="subject_id" required>
                        <option value="">-- Choose Subject --</option>
                        <?php foreach ($assignedSubjects as $sub): ?>
                            <option value="<?= $sub['subject_id'] ?>" <?= $sub['subject_id']==$subjectId?'selected':'' ?>>
                                <?= e($sub['subject_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="filter-group" style="align-self:flex-end;">
                    <button type="submit" class="btn">View Report</button>
                </div>
            </div>
        </form>
    </div>

    <!-- Report Output -->
    <?php if ($showReport): ?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h3><?= e($reportTitle) ?></h3>
            <a href="?class_id=<?= $classId ?>&term_id=<?= $termId ?>&report=<?= $reportType ?>&subject_id=<?= $subjectId ?>&export=pdf" class="btn btn-export">Export PDF</a>
        </div>

        <?php if ($reportType === 'top10' || $reportType === 'failing'): ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Reg No</th>
                        <?php if ($reportType === 'top10' && $board === 'MSCE'): ?>
                            <th>Avg Grade</th>
                        <?php else: ?>
                            <th>Average Score</th>
                        <?php endif; ?>
                        <th>Subjects Taken</th>
                        <th>Passed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($reportData)): $i=1; foreach ($reportData as $r): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= e($r['first_name'].' '.$r['last_name']) ?></td>
                            <td><?= e($r['registration_number']) ?></td>
                            <?php if ($reportType === 'top10' && $board === 'MSCE'): ?>
                                <td><?= $r['average_grade'] ?></td>
                            <?php else: ?>
                                <td><?= $r['average_score'] ?>%</td>
                            <?php endif; ?>
                            <td><?= $r['subjects_taken'] ?></td>
                            <td><?= $r['subjects_passed'] ?? '-' ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="6">No data found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

        <?php elseif ($reportType === 'subject'): ?>
            <table>
                <thead>
                    <tr><th>#</th><th>Student</th><th>Reg No</th><th>Score (%)</th><th>Grade</th></tr>
                </thead>
                <tbody>
                    <?php if (!empty($reportData)): $i=1; foreach ($reportData as $r): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= e($r['first_name'].' '.$r['last_name']) ?></td>
                            <td><?= e($r['registration_number']) ?></td>
                            <td><?= $r['score'] ?>%</td>
                            <td><?= e($r['grade']) ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="5">No results found for this subject and term.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</body>
</html>