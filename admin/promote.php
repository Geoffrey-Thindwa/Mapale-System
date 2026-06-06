<?php
/**
 * Admin – Promote Students
 * Moves ALL F1→F2, F2→F3, F3→F4 into a NEW academic year,
 * then makes that new year (and Term 1) the current academic session.
 * F4 students must be archived first – promotion is blocked if any active F4 exist.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

if (!isLoggedIn() || getUserRole() !== 'admin') {
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
if (!$currentYear) {
    die("No current academic year set.");
}
$currentYearId    = $currentYear['year_id'];
$currentYearLabel = $currentYear['year_label'];

// ----- Find class IDs for F1–F4 (supports 'F1' and 'Form 1') -----
$f1 = DB::fetchOne("SELECT class_id, class_name FROM classes WHERE class_name IN ('F1','Form 1')");
$f2 = DB::fetchOne("SELECT class_id, class_name FROM classes WHERE class_name IN ('F2','Form 2')");
$f3 = DB::fetchOne("SELECT class_id, class_name FROM classes WHERE class_name IN ('F3','Form 3')");
$f4 = DB::fetchOne("SELECT class_id, class_name FROM classes WHERE class_name IN ('F4','Form 4')");

// Build promotion map (current class ID → next class ID)
$promotionMap = [];
if ($f1 && $f2) $promotionMap[$f1['class_id']] = $f2['class_id'];
if ($f2 && $f3) $promotionMap[$f2['class_id']] = $f3['class_id'];
if ($f3 && $f4) $promotionMap[$f3['class_id']] = $f4['class_id'];

// ----- Count students per class (current year, active/repeated) -----
$counts = [];
$allClasses = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
foreach ($allClasses as $cls) {
    $cnt = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM student_class_enrollments e
         WHERE e.class_id = ? AND e.year_id = ? AND e.status IN ('active','repeated')",
        [$cls['class_id'], $currentYearId]
    )['cnt'] ?? 0;
    $counts[$cls['class_name']] = (int)$cnt;
}
$f4Active = ($f4 && ($counts[$f4['class_name']] ?? 0) > 0);

// ----- Handle promotion -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
    validateCsrf();

    if ($f4Active) {
        setAlert('error', 'Cannot promote while there are active Form 4 students. Please archive F4 graduates first.');
        header("Location: promote.php");
        exit;
    }

    if (empty($promotionMap)) {
        setAlert('error', 'Class mapping error – please check that classes F1–F4 exist in the database.');
        header("Location: promote.php");
        exit;
    }

    DB::beginTransaction();
    try {
        // 1. Get or create the next academic year
        $nextYearLabel = (string)((int)$currentYearLabel + 1);
        $nextYear = DB::fetchOne("SELECT year_id FROM academic_years WHERE year_label = ?", [$nextYearLabel]);
        if (!$nextYear) {
            DB::execute(
                "INSERT INTO academic_years (year_label, start_date, end_date, is_current) VALUES (?, ?, ?, 0)",
                [$nextYearLabel, "$nextYearLabel-01-01", "$nextYearLabel-12-31"]
            );
            $nextYearId = DB::lastInsertId();
        } else {
            $nextYearId = $nextYear['year_id'];
        }

        // 2. Ensure Term 1 exists for the next academic year
        $term1 = DB::fetchOne("SELECT term_id FROM terms WHERE year_id = ? AND term_number = 1", [$nextYearId]);
        if (!$term1) {
            DB::execute(
                "INSERT INTO terms (year_id, term_number, start_date, end_date, is_current) VALUES (?, 1, ?, ?, 0)",
                [$nextYearId, "$nextYearLabel-01-01", "$nextYearLabel-04-30"]
            );
        }

        // 3. Fetch ALL students in F1, F2, F3 (active/repeated) in current year
        $students = DB::fetchAll(
            "SELECT e.enrollment_id, e.student_id, e.class_id
             FROM student_class_enrollments e
             WHERE e.year_id = ? AND e.status IN ('active','repeated')
               AND e.class_id IN (?, ?, ?)",
            [$currentYearId,
             $f1['class_id'] ?? 0,
             $f2['class_id'] ?? 0,
             $f3['class_id'] ?? 0]
        );

        $promotedCount = 0;
        foreach ($students as $stu) {
            $currentClassId = $stu['class_id'];
            if (!isset($promotionMap[$currentClassId])) continue;
            $newClassId = $promotionMap[$currentClassId];

            // Mark current enrollment as promoted
            DB::execute(
                "UPDATE student_class_enrollments SET status = 'promoted' WHERE enrollment_id = ?",
                [$stu['enrollment_id']]
            );

            // Create new enrollment in the next academic year, new class
            DB::execute(
                "INSERT INTO student_class_enrollments (student_id, class_id, year_id, enrollment_date, status)
                 VALUES (?, ?, ?, CURDATE(), 'active')",
                [$stu['student_id'], $newClassId, $nextYearId]
            );

            $promotedCount++;
        }

        // 4. Switch to the new academic year
        DB::execute("UPDATE academic_years SET is_current = 0");
        DB::execute("UPDATE academic_years SET is_current = 1 WHERE year_id = ?", [$nextYearId]);

        // 5. Make Term 1 of the new year current
        DB::execute("UPDATE terms SET is_current = 0");
        $newTerm1Id = DB::fetchOne("SELECT term_id FROM terms WHERE year_id = ? AND term_number = 1", [$nextYearId]);
        if ($newTerm1Id) {
            DB::execute("UPDATE terms SET is_current = 1 WHERE term_id = ?", [$newTerm1Id['term_id']]);
        }

        DB::commit();
        setAlert('success', "$promotedCount student(s) promoted to academic year $nextYearLabel. The new year is now active.");
    } catch (Exception $e) {
        DB::rollback();
        setAlert('error', 'Promotion failed: ' . $e->getMessage());
    }

    // Reload to display the new year's counts
    header("Location: promote.php");
    exit;
}

// Retrieve alerts (the page now shows the new current year's stats)
$alert = getAlert();
$error   = ($alert && $alert['type'] === 'error') ? $alert['message'] : '';
$success = ($alert && $alert['type'] === 'success') ? $alert['message'] : '';

// Re-fetch counts after possible promotion (the year might have changed)
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$currentYearId    = $currentYear['year_id'];
$currentYearLabel = $currentYear['year_label'];
$counts = [];
foreach ($allClasses as $cls) {
    $cnt = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM student_class_enrollments e
         WHERE e.class_id = ? AND e.year_id = ? AND e.status IN ('active','repeated')",
        [$cls['class_id'], $currentYearId]
    )['cnt'] ?? 0;
    $counts[$cls['class_name']] = (int)$cnt;
}
$f4Active = ($f4 && ($counts[$f4['class_name']] ?? 0) > 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Promote Students — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:700px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; text-align:center; }
        .btn { padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-primary { background:#3b82f6; color:#fff; }
        .btn-success { background:#16a34a; color:#fff; }
        .btn:disabled { opacity:0.5; cursor:not-allowed; }
        .alert { padding:12px; border-radius:8px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        .class-counts { text-align:left; margin:20px 0; display:inline-block; }
        .class-counts li { margin-bottom:5px; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Promote Students</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <div class="card">
        <h3>End‑of‑Year Promotion</h3>
        <p>
            This will promote all students currently in <strong>F1 → F2</strong>, <strong>F2 → F3</strong>, and <strong>F3 → F4</strong><br>
            into the <strong>next academic year (<?= e((string)((int)$currentYearLabel + 1)) ?>)</strong>, starting <strong>Term 1</strong>.
        </p>
        <p>
            After promotion the system will automatically switch to the new academic year.
        </p>

        <!-- Live class counts (from the CURRENT academic year) -->
        <ul class="class-counts">
            <?php foreach ($counts as $className => $cnt): ?>
                <li><strong><?= e($className) ?>:</strong> <?= $cnt ?> student(s)
                    <?= ($className === ($f4['class_name']??'') && $cnt > 0) ? ' ⚠️ (must be archived first)' : '' ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <p>Current Academic Year: <strong><?= e($currentYearLabel) ?></strong></p>

        <form method="post" onsubmit="return confirm('Promote ALL F1, F2, and F3 students to the next academic year? The new year will become the current session.');">
            <?= csrfField() ?>
            <input type="hidden" name="confirm" value="yes">
            <button type="submit" class="btn btn-success" style="font-size:1.1rem; padding:15px 30px;"
                    <?= ($f4Active || empty($promotionMap)) ? 'disabled' : '' ?>>
                Promote All Students
            </button>
        </form>
        <?php if ($f4Active): ?>
            <p class="text-danger mt-3">You must archive Form 4 graduates before promoting.</p>
        <?php elseif (empty($promotionMap)): ?>
            <p class="text-danger mt-3">Class mapping error – please check that classes F1–F4 exist in the database.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>