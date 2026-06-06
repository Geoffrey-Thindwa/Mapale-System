<?php
/**
 * Teacher – Assign Subjects to Students (CT / Admin only)
 * Includes search, class‑wide “Mark All / Unmark All”, and per‑row “All / None”.
 * HT are redirected – only CT and admin can assign.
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

// ----- ROLE‑BASED LOGIC (only CT and admin allowed) -----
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

    // Only CT can proceed – HT is redirected
    if ($position !== 'CT') {
        header('Location: ' . BASE_PATH . '/teacher/dashboard.php');
        exit;
    }
    $isCT = true;
} else {
    // Admin – full access
    $isCT = false; // admin has no restriction
}

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
if (!$yearId) {
    die("No current academic year set.");
}

// ----- CLASS SELECTION -----
if (getUserRole() === 'admin') {
    // Admin sees all classes
    $availableClasses = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
} else {
    // CT sees only their assigned class
    $availableClasses = DB::fetchAll("SELECT class_id, class_name FROM classes WHERE class_id = ?", [$assignedClassId]);
}

$selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
if (!$selectedClassId && !empty($availableClasses)) {
    $selectedClassId = $availableClasses[0]['class_id'];
}

$validClass = false;
foreach ($availableClasses as $c) {
    if ($c['class_id'] == $selectedClassId) {
        $validClass = true;
        break;
    }
}
if (!$validClass) $selectedClassId = 0;

// ----- SEARCH QUERY -----
$searchQuery = $_GET['q'] ?? '';

// ----- AVAILABLE SUBJECTS FOR THIS CLASS (only active) -----
$availableSubjects = [];
if ($selectedClassId) {
    $availableSubjects = DB::fetchAll(
        "SELECT cs.subject_id, s.subject_name, s.is_compulsory
         FROM class_subjects cs
         JOIN subjects s ON cs.subject_id = s.subject_id
         WHERE cs.class_id = ? AND s.is_active = 1
         ORDER BY s.is_compulsory DESC, s.subject_name",
        [$selectedClassId]
    );
}

// ----- FETCH STUDENTS (filtered by search) -----
$students = [];
if ($selectedClassId) {
    $baseSql = "SELECT s.student_id, s.first_name, s.last_name, s.registration_number
                FROM students s
                JOIN student_class_enrollments e ON s.student_id = e.student_id
                WHERE e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')";
    $params = [$selectedClassId, $yearId];
    if (!empty($searchQuery)) {
        $baseSql .= " AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)";
        $params[] = "%$searchQuery%";
        $params[] = "%$searchQuery%";
    }
    $baseSql .= " ORDER BY s.last_name, s.first_name";

    $students = DB::fetchAll($baseSql, $params);

    // Attach already selected subjects for each student
    foreach ($students as &$student) {
        $selectedSubjects = DB::fetchAll(
            "SELECT subject_id FROM student_subject_selections
             WHERE student_id = ? AND class_id = ? AND year_id = ?",
            [$student['student_id'], $selectedClassId, $yearId]
        );
        $student['selected_subjects'] = array_column($selectedSubjects, 'subject_id');
    }
    unset($student);
}

// ----- HANDLE FORM SUBMISSION -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_subjects') {
    validateCsrf();

    $postClassId = (int)($_POST['class_id'] ?? 0);

    // CT restriction only applies to actual CTs
    if ($isCT && $postClassId != $assignedClassId) {
        $error = 'You can only assign subjects for your own class.';
    } else {
        $postStudents = DB::fetchAll(
            "SELECT s.student_id
             FROM students s
             JOIN student_class_enrollments e ON s.student_id = e.student_id
             WHERE e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
             ORDER BY s.last_name, s.first_name",
            [$postClassId, $yearId]
        );

        $availableSubjectIds = array_column($availableSubjects, 'subject_id');

        DB::beginTransaction();
        try {
            foreach ($postStudents as $stu) {
                $sid = $stu['student_id'];
                $selected = $_POST['subjects_' . $sid] ?? [];

                DB::execute(
                    "DELETE FROM student_subject_selections
                     WHERE student_id = ? AND class_id = ? AND year_id = ?",
                    [$sid, $postClassId, $yearId]
                );

                foreach ($selected as $subjId) {
                    $subjId = (int)$subjId;
                    if (in_array($subjId, $availableSubjectIds)) {
                        DB::execute(
                            "INSERT INTO student_subject_selections (student_id, class_id, subject_id, year_id)
                             VALUES (?, ?, ?, ?)",
                            [$sid, $postClassId, $subjId, $yearId]
                        );
                    }
                }
            }
            DB::commit();
            $success = 'Subject assignments saved successfully.';
        } catch (Exception $e) {
            DB::rollback();
            $error = 'Error saving assignments: ' . $e->getMessage();
        }
    }

    $redirectUrl = "?class_id=$postClassId";
    if (!empty($searchQuery)) {
        $redirectUrl .= "&q=" . urlencode($searchQuery);
    }
    header("Location: $redirectUrl");
    exit;
}

$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Assign Subjects — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#eef2f5; color:#2c3e50; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1000px; margin:20px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:8px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid #dce4ec; margin-bottom:25px; }
        .filter-row { display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end; margin-bottom:20px; }
        .filter-group { display:flex; flex-direction:column; }
        .filter-group label { font-weight:600; margin-bottom:5px; font-size:0.9rem; }
        .filter-group input, .filter-group select { padding:8px 12px; border:1px solid #dce4ec; border-radius:6px; font-size:0.9rem; }
        .btn { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:6px; font-weight:600; cursor:pointer; }
        .btn-save { background:#27ae60; margin-top:20px; }
        .btn-mark { background:#0d6efd; color:#fff; border:none; padding:6px 12px; border-radius:4px; cursor:pointer; font-size:0.8rem; margin-right:6px; }
        .btn-unmark { background:#dc3545; color:#fff; border:none; padding:6px 12px; border-radius:4px; cursor:pointer; font-size:0.8rem; }
        .alert { padding:12px; border-radius:5px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:10px 8px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th { background:#f8f9fa; color:#2c3e50; font-weight:700; }
        .subject-checkboxes { display:flex; flex-wrap:wrap; gap:8px; }
        .subject-checkboxes label { font-weight:normal; display:flex; align-items:center; gap:4px; }
        .row-actions a { text-decoration:none; font-size:0.8rem; font-weight:600; margin-right:6px; }
        .row-mark { color:#0d6efd; }
        .row-unmark { color:#dc3545; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Assign Subjects</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <?php if ($error): ?> <div class="alert alert-error"><?= e($error) ?></div> <?php endif; ?>
    <?php if ($success): ?> <div class="alert alert-success"><?= e($success) ?></div> <?php endif; ?>

    <!-- Class and Search Filters -->
    <div class="card">
        <h3>Select Class &amp; Search Student</h3>
        <form method="get" class="filter-row">
            <div class="filter-group">
                <label>Class</label>
                <select name="class_id" onchange="this.form.submit()">
                    <?php foreach ($availableClasses as $cls): ?>
                        <option value="<?= $cls['class_id'] ?>" <?= $cls['class_id'] == $selectedClassId ? 'selected' : '' ?>>
                            <?= e($cls['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Search Student</label>
                <input type="text" name="q" placeholder="Name or Reg Number…" value="<?= e($searchQuery) ?>">
            </div>
            <div class="filter-group" style="align-self:flex-end;">
                <button type="submit" class="btn">Search</button>
            </div>
        </form>
    </div>

    <?php if ($selectedClassId && !empty($students)): ?>
    <div class="card">
        <h3>Assign Subjects – <?= e($availableClasses[array_search($selectedClassId, array_column($availableClasses, 'class_id'))]['class_name'] ?? '') ?></h3>

        <!-- CLASS‑WIDE MARK / UNMARK ALL BUTTONS -->
        <div style="margin-bottom: 12px;">
            <button type="button" class="btn-mark" onclick="markAllStudents()">
                ✅ Mark All Subjects for All Students
            </button>
            <button type="button" class="btn-unmark" onclick="unmarkAllStudents()">
                ❌ Unmark All Subjects for All Students
            </button>
        </div>

        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_subjects">
            <input type="hidden" name="class_id" value="<?= $selectedClassId ?>">
            <input type="hidden" name="q" value="<?= e($searchQuery) ?>">

            <table>
                <thead>
                    <tr>
                        <th style="width:30px;">#</th>
                        <th>Student Name</th>
                        <th>Reg No</th>
                        <th>Subjects</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $counter = 1; foreach ($students as $stu): ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                            <td><?= e($stu['registration_number']) ?></td>
                            <td>
                                <!-- PER‑ROW MARK / UNMARK LINKS -->
                                <span class="row-actions">
                                    <a href="#" class="row-mark" onclick="markRow(this); return false;">All</a>
                                    <a href="#" class="row-unmark" onclick="unmarkRow(this); return false;">None</a>
                                </span>
                                <div class="subject-checkboxes" style="display:inline-flex; margin-left:6px;">
                                    <?php foreach ($availableSubjects as $subj): ?>
                                        <label>
                                            <input type="checkbox" name="subjects_<?= $stu['student_id'] ?>[]"
                                                   value="<?= $subj['subject_id'] ?>"
                                                   <?= in_array($subj['subject_id'], $stu['selected_subjects']) ? 'checked' : '' ?>>
                                            <?= e($subj['subject_name']) ?>
                                            <?php if ($subj['is_compulsory']): ?><span style="color:#e74c3c;">*</span><?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <button type="submit" class="btn btn-save">Save Assignments</button>
        </form>
    </div>
    <?php elseif ($selectedClassId): ?>
        <p>No students found matching your search.</p>
    <?php endif; ?>
</div>

<script>
    // Mark all subjects for every student
    function markAllStudents() {
        const checkboxes = document.querySelectorAll('input[type="checkbox"]');
        checkboxes.forEach(cb => cb.checked = true);
    }

    // Unmark all subjects for every student
    function unmarkAllStudents() {
        const checkboxes = document.querySelectorAll('input[type="checkbox"]');
        checkboxes.forEach(cb => cb.checked = false);
    }

    // Mark all subjects for a single student row
    function markRow(link) {
        const row = link.closest('tr');
        const checkboxes = row.querySelectorAll('input[type="checkbox"]');
        checkboxes.forEach(cb => cb.checked = true);
    }

    // Unmark all subjects for a single student row
    function unmarkRow(link) {
        const row = link.closest('tr');
        const checkboxes = row.querySelectorAll('input[type="checkbox"]');
        checkboxes.forEach(cb => cb.checked = false);
    }
</script>
</body>
</html>