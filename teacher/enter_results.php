<?php
/**
 * Teacher / Admin – Enter Results
 * - Admin has unlimited edits, full class & subject access.
 * - Teacher: edit limit per student, assigned classes only.
 * - Live grade calculation, remarks (predefined + custom pen)
 * - Visual display of selected remark (badge next to dropdown)
 * - MANEB block for F2/T3 and F4/T3
 * - Robust CSRF handling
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

// ----- ONE‑TIME CHECK: remarks column -----
if (!isset($_SESSION['remarks_column_checked'])) {
    $colCheck = DB::fetchOne("SHOW COLUMNS FROM exam_results LIKE 'remarks'");
    if (!$colCheck) {
        $error = 'Database column "remarks" is missing. Please run: ALTER TABLE exam_results ADD COLUMN remarks VARCHAR(255) DEFAULT NULL;';
    }
    $_SESSION['remarks_column_checked'] = 1;
}

// ----- ROLE‑BASED SETUP -----
$isAdmin = (getUserRole() === 'admin');
$teacherId = 0;

if (!$isAdmin) {
    // Teacher must have a teacher record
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
$yearId      = $currentYear['year_id'] ?? null;
$termId      = $currentTerm['term_id'] ?? null;
$termNumber  = $currentTerm['term_number'] ?? 0;

// ----- CLASS & SUBJECT SELECTION -----
if ($isAdmin) {
    // Admin sees all classes
    $assignedClasses = DB::fetchAll(
        "SELECT c.class_id, c.class_name, c.exam_board
         FROM classes c
         ORDER BY c.class_name"
    );
} else {
    // Teacher sees only their assigned classes
    $assignedClasses = DB::fetchAll(
        "SELECT DISTINCT c.class_id, c.class_name, c.exam_board
         FROM teacher_subject_assignments tsa
         JOIN classes c ON tsa.class_id = c.class_id
         WHERE tsa.teacher_id = ? AND tsa.year_id = ?
         ORDER BY c.class_name",
        [$teacherId, $yearId]
    );
}

// ----- FILTERS & SORTING -----
$classId   = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$subjectId = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;
$sortOrder = $_GET['sort'] ?? 'last_name';
if (!in_array($sortOrder, ['first_name', 'last_name'])) {
    $sortOrder = 'last_name';
}

// Validate selected class
$validClass = false;
$classBoard = '';
foreach ($assignedClasses as $c) {
    if ($c['class_id'] == $classId) {
        $validClass = true;
        $classBoard = $c['exam_board'];
        break;
    }
}
if (!$validClass) $classId = 0;

// Fetch subjects for selected class
$assignedSubjects = [];
if ($classId && $validClass) {
    if ($isAdmin) {
        // Admin sees all subjects for the class
        $assignedSubjects = DB::fetchAll(
            "SELECT s.subject_id, s.subject_name
             FROM class_subjects cs
             JOIN subjects s ON cs.subject_id = s.subject_id
             WHERE cs.class_id = ?
             ORDER BY s.subject_name",
            [$classId]
        );
    } else {
        // Teacher sees only subjects they are assigned to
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

// ----- MANEB RESTRICTION (for F2/T3 and F4/T3) -----
$manebBlocked = false;
$manebMessage = '';
if ($classId && $validClass) {
    $classRow = DB::fetchOne("SELECT class_name FROM classes WHERE class_id = ?", [$classId]);
    $className = $classRow['class_name'] ?? '';
    if (($className === 'F2' && $termNumber == 3) || ($className === 'F4' && $termNumber == 3)) {
        $manebBlocked = true;
        $manebMessage = "Result entry is blocked for $className Term 3 due to MANEB external examination.";
    }
}

// ----- FETCH STUDENTS & EXISTING RESULTS -----
$students = [];
if ($classId && $subjectId && $validClass && !$manebBlocked) {
    $orderBy = $sortOrder === 'first_name' ? "s.first_name, s.last_name" : "s.last_name, s.first_name";
    $students = DB::fetchAll(
        "SELECT s.student_id, s.first_name, s.last_name, s.registration_number,
                er.score, er.grade, er.edit_count, er.result_id, er.remarks
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         LEFT JOIN exam_results er ON er.student_id = s.student_id
            AND er.subject_id = ? AND er.term_id = ?
         ORDER BY $orderBy",
        [$classId, $yearId, $subjectId, $termId]
    );
}

// ----- GRADE SCALES -----
$gradeScale = [];
if ($classBoard) {
    $gradeScale = DB::fetchAll(
        "SELECT min_score, max_score, grade_label FROM grading_scales
         WHERE exam_board = ? ORDER BY min_score DESC",
        [$classBoard]
    );
}

// ----- PREDEFINED REMARKS -----
$predefinedRemarks = ['Good', 'Well Done', 'Can Do Better', 'Keep It Up', 'Excellent', 'Needs Improvement'];

// ----- EDIT LIMIT LOGIC (admin bypasses limit) -----
// For teacher, use the constant; for admin, set to a huge number to effectively disable lock.
$maxEdits = $isAdmin ? 9999 : MAX_TEACHER_EDITS;

// ----- HANDLE FORM SUBMISSION -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_results') {

    try {
        validateCsrf();
    } catch (Exception $e) {
        $error = 'Security token expired or invalid. Please reload the page and try again.';
    }

    if (!$error) {
        $postClassId   = (int)($_POST['class_id'] ?? 0);
        $postSubjectId = (int)($_POST['subject_id'] ?? 0);

        $postStudents = DB::fetchAll(
            "SELECT s.student_id, er.result_id, er.edit_count, er.score AS old_score
             FROM students s
             JOIN student_class_enrollments e ON s.student_id = e.student_id
                AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
             LEFT JOIN exam_results er ON er.student_id = s.student_id
                AND er.subject_id = ? AND er.term_id = ?
             WHERE s.status = 'active'",
            [$postClassId, $yearId, $postSubjectId, $termId]
        );

        $updateCount = 0;
        foreach ($postStudents as $stu) {
            $sid = $stu['student_id'];
            $scoreKey       = 'score_' . $sid;
            $remarkFinalKey = 'remark_final_' . $sid;

            if (!isset($_POST[$scoreKey])) continue;
            $newScore = trim($_POST[$scoreKey]);
            if ($newScore === '') continue;

            $newScore = (float)$newScore;
            if ($newScore < 0 || $newScore > 100) {
                $error = "Score for student ID $sid is out of range (0‑100).";
                continue;
            }

            // Determine grade
            $gradeLabel = '';
            foreach ($gradeScale as $g) {
                if ($newScore >= $g['min_score'] && $newScore <= $g['max_score']) {
                    $gradeLabel = $g['grade_label'];
                    break;
                }
            }
            if ($gradeLabel === '') {
                $error = "Could not determine grade for score $newScore.";
                continue;
            }

            // Use the hidden final remark (already resolved by JavaScript)
            $remark = clean($_POST[$remarkFinalKey] ?? '');

            $existingResultId = $stu['result_id'];
            $currentEditCount = (int)($stu['edit_count'] ?? 0);
            $oldScore = $stu['old_score'] !== null ? (float)$stu['old_score'] : null;
            $scoreChanged = ($oldScore === null) || (abs($newScore - $oldScore) > 0.001);

            if ($existingResultId) {
                // Check edit limit only for non‑admin
                if (!$isAdmin && $scoreChanged && $currentEditCount >= $maxEdits) {
                    $error = "Result for student ID $sid has reached the maximum edit limit ($maxEdits). Only admin can change it.";
                    continue;
                }
                if ($scoreChanged) {
                    // Log edit
                    DB::execute(
                        "INSERT INTO result_edit_log (result_id, edited_by, old_score, new_score, edit_reason)
                         VALUES (?, ?, ?, ?, ?)",
                        [$existingResultId, $userId, $oldScore ?? 0, $newScore, ($isAdmin ? 'Admin override' : 'Teacher update')]
                    );
                    // Increment edit count for teachers, but admin can edit without increment? We'll still increment for tracking, but no lock.
                    // If admin, we can leave edit_count unchanged or increment; we'll increment for history.
                    DB::execute(
                        "UPDATE exam_results SET score = ?, grade = ?, edit_count = edit_count + 1,
                                remarks = ?, last_modified_at = NOW()
                         WHERE result_id = ?",
                        [$newScore, $gradeLabel, $remark, $existingResultId]
                    );
                } else {
                    // Score unchanged – only update remarks
                    DB::execute(
                        "UPDATE exam_results SET remarks = ?, last_modified_at = NOW()
                         WHERE result_id = ?",
                        [$remark, $existingResultId]
                    );
                }
            } else {
                // New result
                DB::execute(
                    "INSERT INTO exam_results (student_id, subject_id, class_id, term_id, score, grade, edit_count, submitted_by, remarks)
                     VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)",
                    [$sid, $postSubjectId, $postClassId, $termId, $newScore, $gradeLabel, $userId, $remark]
                );
            }
            $updateCount++;
        }

        if ($updateCount > 0 && !$error) {
            $success = "$updateCount result(s) saved successfully.";
        }

        if (!$error) {
            header("Location: ?class_id=$classId&subject_id=$subjectId&sort=$sortOrder");
            exit;
        }
    }
}

// Back link
$backLink = $isAdmin ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Enter Results — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#eef2f5; color:#2c3e50; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; box-shadow:0 2px 6px rgba(0,0,0,0.1); }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1200px; margin:20px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:8px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid #dce4ec; margin-bottom:25px; }
        .filter-row { display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end; margin-bottom:20px; }
        .filter-group { display:flex; flex-direction:column; }
        .filter-group label { font-weight:600; margin-bottom:5px; font-size:0.9rem; }
        .filter-group select, .filter-group input { padding:8px 12px; border:1px solid #dce4ec; border-radius:6px; font-size:0.9rem; }
        .btn { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:6px; font-weight:600; cursor:pointer; }
        .btn:hover { background:#1a252f; }
        .btn-sort { background:#fff; color:#2c3e50; border:1px solid #2c3e50; padding:6px 12px; border-radius:4px; margin-left:10px; cursor:pointer; font-weight:600; font-size:0.85rem; }
        .btn-sort.active { background:#2c3e50; color:#fff; }
        .alert { padding:12px; border-radius:5px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        .warning { background:#fff3cd; color:#856404; padding:15px; border-radius:6px; margin-bottom:20px; font-weight:600; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:10px 8px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th { background:#f8f9fa; color:#2c3e50; font-weight:700; position:sticky; top:0; }
        .score-input { width:80px; padding:6px; border:1px solid #ccc; border-radius:4px; text-align:center; }
        .grade-display { font-weight:600; }
        .edit-locked { color:#e74c3c; font-weight:600; }
        .remaining-edits { color:#f39c12; font-weight:600; }
        .remark-select { max-width:140px; }
        .custom-remark-input { width:130px; padding:6px; }
        .pen-icon { cursor:pointer; font-size:1.1rem; margin-left:5px; user-select:none; }
        .remark-cell { white-space:nowrap; display:flex; align-items:center; gap:6px; }
        .remark-badge {
            display:inline-block; padding:4px 10px; background:#27ae60; color:#fff;
            border-radius:12px; font-size:0.8rem; font-weight:600; margin-left:5px;
        }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Enter Results</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <?php if ($error): ?> <div class="alert alert-error"><?= e($error) ?></div> <?php endif; ?>
    <?php if ($success): ?> <div class="alert alert-success"><?= e($success) ?></div> <?php endif; ?>

    <!-- Filter Card -->
    <div class="card">
        <h3>Select Class & Subject</h3>
        <form method="get" action="">
            <div class="filter-row">
                <div class="filter-group">
                    <label>Class *</label>
                    <select name="class_id" onchange="this.form.submit()" required>
                        <option value="">-- Choose Class --</option>
                        <?php foreach ($assignedClasses as $c): ?>
                            <option value="<?= $c['class_id'] ?>" <?= $c['class_id']==$classId?'selected':'' ?>>
                                <?= e($c['class_name']) ?> (<?= $c['exam_board'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($classId && $validClass): ?>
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
                <div class="filter-group">
                    <label>Sort by</label>
                    <div>
                        <button type="submit" name="sort" value="last_name" class="btn-sort <?= $sortOrder=='last_name'?'active':'' ?>">Last Name</button>
                        <button type="submit" name="sort" value="first_name" class="btn-sort <?= $sortOrder=='first_name'?'active':'' ?>">First Name</button>
                    </div>
                </div>
                <div class="filter-group" style="align-self:flex-end;">
                    <button type="submit" class="btn">Load Students</button>
                </div>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if ($manebBlocked): ?>
        <div class="warning"><?= e($manebMessage) ?></div>
    <?php elseif ($classId && $subjectId && !empty($students)): ?>

    <!-- Results Table -->
    <div class="card">
        <h3>Enter Results</h3>
        <form method="post" id="resultsForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_results">
            <input type="hidden" name="class_id" value="<?= $classId ?>">
            <input type="hidden" name="subject_id" value="<?= $subjectId ?>">

            <div style="max-height:500px; overflow-y:auto; border:1px solid #ecf0f1; border-radius:6px;">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Reg No</th>
                            <th>Score</th>
                            <th>Grade</th>
                            <th>Remarks</th>
                            <th>Edit Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; ?>
                        <?php foreach ($students as $stu): 
                            $existingScore  = $stu['score'] !== null ? (float)$stu['score'] : null;
                            $editCount      = (int)($stu['edit_count'] ?? 0);
                            $remainingEdits = $isAdmin ? '∞' : $maxEdits - $editCount;
                            $locked         = !$isAdmin && ($stu['result_id'] && ($maxEdits - $editCount) <= 0);
                            $existingRemark = $stu['remarks'] ?? '';
                            $isCustom       = !in_array($existingRemark, $predefinedRemarks) && $existingRemark !== '';
                            $finalRemark    = $existingRemark;
                        ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                            <td><?= e($stu['registration_number']) ?></td>
                            <td>
                                <input type="number" name="score_<?= $stu['student_id'] ?>" 
                                       class="score-input" step="0.01" min="0" max="100"
                                       value="<?= $existingScore !== null ? number_format($existingScore,1) : '' ?>"
                                       oninput="calcGrade(this, <?= $stu['student_id'] ?>)"
                                       <?= $locked ? 'disabled' : '' ?>>
                            </td>
                            <td>
                                <span id="grade_<?= $stu['student_id'] ?>" class="grade-display">
                                    <?= $stu['grade'] ?? '' ?>
                                </span>
                            </td>
                            <td class="remark-cell">
                                <!-- Hidden field stores final remark for submission -->
                                <input type="hidden" name="remark_final_<?= $stu['student_id'] ?>" id="remark_final_<?= $stu['student_id'] ?>" value="<?= e($finalRemark) ?>">

                                <select id="remark_select_<?= $stu['student_id'] ?>" class="remark-select"
                                        onchange="handleRemarkChange(<?= $stu['student_id'] ?>)"
                                        <?= $locked ? 'disabled' : '' ?>>
                                    <option value="">-- Select --</option>
                                    <?php foreach ($predefinedRemarks as $pr): ?>
                                        <option value="<?= e($pr) ?>" <?= ($existingRemark === $pr && !$isCustom) ? 'selected' : '' ?>><?= e($pr) ?></option>
                                    <?php endforeach; ?>
                                    <option value="__custom__" <?= $isCustom ? 'selected' : '' ?>>Custom...</option>
                                </select>

                                <!-- Visual display badge for predefined remarks -->
                                <span id="remark_display_<?= $stu['student_id'] ?>" class="remark-badge"
                                      style="display:<?= (!$isCustom && $existingRemark !== '') ? 'inline-block' : 'none' ?>;">
                                    <?= e($existingRemark) ?>
                                </span>

                                <!-- Custom input -->
                                <input type="text" id="custom_remark_<?= $stu['student_id'] ?>" 
                                       class="custom-remark-input" 
                                       value="<?= $isCustom ? e($existingRemark) : '' ?>"
                                       style="display:<?= $isCustom ? 'inline-block' : 'none' ?>;"
                                       oninput="updateFinalRemark(<?= $stu['student_id'] ?>)"
                                       <?= $locked ? 'disabled' : '' ?>>

                                <span class="pen-icon" title="Write custom remark" onclick="enableCustom(<?= $stu['student_id'] ?>)"
                                      style="<?= $locked ? 'pointer-events:none; color:#ccc;' : '' ?>">✎</span>
                            </td>
                            <td>
                                <?php if ($locked): ?>
                                    <span class="edit-locked">LOCKED</span>
                                <?php elseif ($stu['result_id']): ?>
                                    <span class="remaining-edits">Remaining: <?= $remainingEdits ?></span>
                                <?php else: ?>
                                    <span class="remaining-edits">New</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn" style="margin-top:20px;">Save All Results</button>
        </form>
    </div>
    <?php elseif ($classId && $subjectId): ?>
        <p>No students found for this class/subject.</p>
    <?php endif; ?>
</div>

<script>
    const gradeScale = <?= json_encode($gradeScale) ?>;

    function calcGrade(input, studentId) {
        const score = parseFloat(input.value);
        const gradeSpan = document.getElementById('grade_' + studentId);
        if (isNaN(score) || score < 0 || score > 100) { gradeSpan.textContent = ''; return; }
        for (let g of gradeScale) {
            if (score >= parseFloat(g.min_score) && score <= parseFloat(g.max_score)) {
                gradeSpan.textContent = g.grade_label;
                return;
            }
        }
        gradeSpan.textContent = 'N/A';
    }

    function updateFinalRemark(studentId) {
        const select = document.getElementById('remark_select_' + studentId);
        const customInput = document.getElementById('custom_remark_' + studentId);
        const hidden = document.getElementById('remark_final_' + studentId);
        const badge = document.getElementById('remark_display_' + studentId);

        if (select.value === '__custom__') {
            hidden.value = customInput.value;
            badge.style.display = 'none';
        } else {
            hidden.value = select.value;
            customInput.value = '';
            customInput.style.display = 'none';
            badge.textContent = select.value;
            badge.style.display = 'inline-block';
        }
    }

    function handleRemarkChange(studentId) {
        const select = document.getElementById('remark_select_' + studentId);
        const customInput = document.getElementById('custom_remark_' + studentId);
        const badge = document.getElementById('remark_display_' + studentId);
        const hidden = document.getElementById('remark_final_' + studentId);

        if (select.value === '__custom__') {
            customInput.style.display = 'inline-block';
            customInput.focus();
            badge.style.display = 'none';
            hidden.value = customInput.value;
        } else {
            customInput.style.display = 'none';
            customInput.value = '';
            hidden.value = select.value;
            badge.textContent = select.value;
            badge.style.display = 'inline-block';
        }
    }

    function enableCustom(studentId) {
        const select = document.getElementById('remark_select_' + studentId);
        if (select) {
            select.value = '__custom__';
            handleRemarkChange(studentId);
        }
    }
</script>
</body>
</html>