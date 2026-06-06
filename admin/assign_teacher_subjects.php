<?php
/**
 * Admin – Assign Subjects to Teachers
 * Add or remove subject-class assignments for any teacher in the current academic year.
 * When a class is selected, only unassigned subjects for that class are shown.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$userId  = $_SESSION['user_id'];
$error   = '';
$success = '';
$warning = '';

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
if (!$yearId) {
    die("No current academic year set.");
}

// ----- FETCH ALL TEACHERS -----
$teachers = DB::fetchAll(
    "SELECT t.teacher_id, t.first_name, t.last_name
     FROM teachers t
     ORDER BY t.last_name, t.first_name"
);

// ----- SELECTED TEACHER & CLASS FOR FILTERING -----
$selectedTeacherId = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$selectedClassId   = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// Validate teacher exists
$teacherExists = false;
foreach ($teachers as $t) {
    if ($t['teacher_id'] == $selectedTeacherId) {
        $teacherExists = true;
        break;
    }
}
if (!$teacherExists) $selectedTeacherId = 0;

// Validate class exists (optional, but useful)
$classExists = false;
if ($selectedClassId) {
    $c = DB::fetchOne("SELECT 1 FROM classes WHERE class_id = ?", [$selectedClassId]);
    $classExists = $c ? true : false;
}
if (!$classExists) $selectedClassId = 0;

// ----- FETCH CURRENT ASSIGNMENTS FOR SELECTED TEACHER -----
$currentAssignments = [];
if ($selectedTeacherId) {
    $currentAssignments = DB::fetchAll(
        "SELECT tsa.assignment_id, tsa.subject_id, s.subject_name,
                tsa.class_id, c.class_name
         FROM teacher_subject_assignments tsa
         JOIN subjects s ON tsa.subject_id = s.subject_id
         JOIN classes c ON tsa.class_id = c.class_id
         WHERE tsa.teacher_id = ? AND tsa.year_id = ?
         ORDER BY c.class_name, s.subject_name",
        [$selectedTeacherId, $yearId]
    );
}

// ----- ALL SUBJECTS AND CLASSES (for reference) -----
$allSubjects = DB::fetchAll("SELECT subject_id, subject_name FROM subjects WHERE is_active = 1 ORDER BY subject_name");
$allClasses  = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");

// ----- AVAILABLE (UNASSIGNED) SUBJECTS FOR THE SELECTED CLASS -----
$availableSubjects = [];
if ($selectedClassId) {
    // Subjects that belong to the class (from class_subjects)
    $classSubjects = DB::fetchAll(
        "SELECT cs.subject_id FROM class_subjects cs WHERE cs.class_id = ?",
        [$selectedClassId]
    );
    $classSubjectIds = array_column($classSubjects, 'subject_id');

    if (!empty($classSubjectIds)) {
        // Subjects already assigned to ANY teacher for this class & year
        $assignedSubjects = DB::fetchAll(
            "SELECT DISTINCT tsa.subject_id
             FROM teacher_subject_assignments tsa
             WHERE tsa.class_id = ? AND tsa.year_id = ?",
            [$selectedClassId, $yearId]
        );
        $assignedSubjectIds = array_column($assignedSubjects, 'subject_id');

        // Available = class subjects minus already assigned
        $availableSubjectIds = array_diff($classSubjectIds, $assignedSubjectIds);

        // Fetch full subject details for those IDs
        if (!empty($availableSubjectIds)) {
            $placeholders = implode(',', array_fill(0, count($availableSubjectIds), '?'));
            $availableSubjects = DB::fetchAll(
                "SELECT subject_id, subject_name FROM subjects
                 WHERE subject_id IN ($placeholders) AND is_active = 1
                 ORDER BY subject_name",
                array_values($availableSubjectIds)
            );
        }
    }
}

// ----- HANDLE ADD ASSIGNMENT -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_assignment') {
    validateCsrf();

    $postTeacherId = (int)($_POST['teacher_id'] ?? 0);
    $postClassId   = (int)($_POST['class_id'] ?? 0);
    $subjectIds    = $_POST['subject_ids'] ?? []; // array of subject IDs

    if (!$postTeacherId || !$postClassId || empty($subjectIds)) {
        $error = 'Please select a teacher, class, and at least one subject.';
    } else {
        $addedCount = 0;
        $skippedSubjects = [];

        foreach ($subjectIds as $sid) {
            $sid = (int)$sid;
            // Check if already exists
            $exists = DB::fetchOne(
                "SELECT 1 FROM teacher_subject_assignments
                 WHERE teacher_id = ? AND subject_id = ? AND class_id = ? AND year_id = ?",
                [$postTeacherId, $sid, $postClassId, $yearId]
            );
            if ($exists) {
                // Find subject name for message
                $subName = '';
                foreach ($allSubjects as $s) {
                    if ($s['subject_id'] == $sid) { $subName = $s['subject_name']; break; }
                }
                $skippedSubjects[] = $subName;
            } else {
                DB::execute(
                    "INSERT INTO teacher_subject_assignments (teacher_id, subject_id, class_id, year_id)
                     VALUES (?, ?, ?, ?)",
                    [$postTeacherId, $sid, $postClassId, $yearId]
                );
                $addedCount++;
            }
        }

        if ($addedCount > 0) {
            $success = "$addedCount subject(s) assigned successfully.";
        }
        if (!empty($skippedSubjects)) {
            $warning = 'These subjects were already assigned: ' . implode(', ', $skippedSubjects) . '. They were skipped.';
        }
        // Redirect to show updated list, preserving the class filter
        $redirect = "assign_teacher_subjects.php?teacher_id=$postTeacherId&class_id=$postClassId";
        header("Location: $redirect");
        exit;
    }
}

// ----- HANDLE DELETE ASSIGNMENT -----
if (isset($_GET['delete_assignment']) && is_numeric($_GET['delete_assignment'])) {
    $assignmentId = (int)$_GET['delete_assignment'];
    // Optional: verify it belongs to selected teacher for security
    DB::execute("DELETE FROM teacher_subject_assignments WHERE assignment_id = ?", [$assignmentId]);
    $success = 'Assignment removed successfully.';
    $redirect = "assign_teacher_subjects.php?teacher_id=$selectedTeacherId&class_id=$selectedClassId";
    header("Location: $redirect");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Assign Subjects to Teachers — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:1100px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
        .btn { padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-primary { background:#3b82f6; color:#fff; }
        .btn-danger { background:#dc2626; color:#fff; }
        .btn-success { background:#16a34a; color:#fff; }
        .btn-sm { padding:6px 14px; font-size:0.85rem; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 15px; text-align:left; border-bottom:1px solid #e2e8f0; }
        th { background:#f8fafc; font-weight:600; color:#334155; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; }
        .form-group select, .form-group input { width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; }
        .subject-checkboxes { display:flex; flex-wrap:wrap; gap:12px; max-height:200px; overflow-y:auto; border:1px solid #e2e8f0; padding:12px; border-radius:8px; }
        .subject-checkboxes label { display:flex; align-items:center; gap:5px; font-weight:normal; }
        .alert { padding:12px; border-radius:8px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        .alert-warning { background:#fff3cd; color:#856404; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Assign Subjects to Teachers</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($warning): ?><div class="alert alert-warning"><?= e($warning) ?></div><?php endif; ?>

    <!-- Teacher Selection -->
    <div class="card">
        <h3>Select Teacher</h3>
        <form method="get" class="form-group">
            <!-- Preserve class_id when changing teacher -->
            <input type="hidden" name="class_id" value="<?= $selectedClassId ?>">
            <select name="teacher_id" onchange="this.form.submit()" style="max-width:300px;">
                <option value="">-- Choose Teacher --</option>
                <?php foreach ($teachers as $t): ?>
                    <option value="<?= $t['teacher_id'] ?>" <?= $t['teacher_id'] == $selectedTeacherId ? 'selected' : '' ?>>
                        <?= e($t['first_name'] . ' ' . $t['last_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($selectedTeacherId): ?>
        <!-- Current Assignments -->
        <div class="card">
            <h3>Current Assignments (<?= e($currentYear['year_label']) ?>)</h3>
            <?php if (!empty($currentAssignments)): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Class</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($currentAssignments as $ass): ?>
                            <tr>
                                <td><?= e($ass['subject_name']) ?></td>
                                <td><?= e($ass['class_name']) ?></td>
                                <td>
                                    <a href="?teacher_id=<?= $selectedTeacherId ?>&class_id=<?= $selectedClassId ?>&delete_assignment=<?= $ass['assignment_id'] ?>"
                                       class="btn btn-danger btn-sm"
                                       onclick="return confirm('Remove this assignment?')">Remove</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No subjects assigned yet.</p>
            <?php endif; ?>
        </div>

        <!-- Add New Assignment -->
        <div class="card">
            <h3>Add New Assignment</h3>
            <form method="get" style="margin-bottom:20px;">
                <!-- Keep teacher_id and change class_id -->
                <input type="hidden" name="teacher_id" value="<?= $selectedTeacherId ?>">
                <div class="form-group">
                    <label>Select Class *</label>
                    <select name="class_id" onchange="this.form.submit()" style="max-width:300px;">
                        <option value="">-- Choose Class --</option>
                        <?php foreach ($allClasses as $cls): ?>
                            <option value="<?= $cls['class_id'] ?>" <?= $cls['class_id'] == $selectedClassId ? 'selected' : '' ?>>
                                <?= e($cls['class_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>

            <?php if ($selectedClassId): ?>
                <form method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_assignment">
                    <input type="hidden" name="teacher_id" value="<?= $selectedTeacherId ?>">
                    <input type="hidden" name="class_id" value="<?= $selectedClassId ?>">

                    <div class="form-group">
                        <label>Available Subjects (not yet assigned to any teacher for this class)</label>
                        <?php if (!empty($availableSubjects)): ?>
                            <div class="subject-checkboxes">
                                <?php foreach ($availableSubjects as $sub): ?>
                                    <label>
                                        <input type="checkbox" name="subject_ids[]" value="<?= $sub['subject_id'] ?>">
                                        <?= e($sub['subject_name']) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <small>Only subjects that are unassigned appear. Already assigned subjects are hidden.</small>
                        <?php else: ?>
                            <p style="color:#16a34a; font-weight:600;">All subjects for this class have already been assigned to teachers.</p>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($availableSubjects)): ?>
                        <button type="submit" class="btn btn-success">Assign Selected Subjects</button>
                    <?php endif; ?>
                </form>
            <?php else: ?>
                <p>Please select a class above to see available subjects.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>