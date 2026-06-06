<?php
/**
 * Admin – Archive Form 4 Graduates
 * Captures all data, stores in archive as JSON, removes from active tables.
 * Auto-creates required archive columns if missing.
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

$userId      = $_SESSION['user_id'];
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$yearId      = $currentYear['year_id'] ?? null;
if (!$yearId) {
    die("No current academic year set.");
}

// ----- ENSURE ARCHIVE TABLE HAS THE REQUIRED JSON COLUMNS -----
$requiredColumns = [
    'academic_record'     => "LONGTEXT DEFAULT NULL COMMENT 'JSON: full academic history per term'",
    'enrollment_history'  => "LONGTEXT DEFAULT NULL COMMENT 'JSON: class enrollments per year'",
    'payment_history'     => "LONGTEXT DEFAULT NULL COMMENT 'JSON: all fee payments'",
    'attendance_summary'  => "LONGTEXT DEFAULT NULL COMMENT 'JSON: attendance records'",
];

foreach ($requiredColumns as $col => $def) {
    $colExists = DB::fetchOne("SHOW COLUMNS FROM student_archive WHERE Field = '$col'");
    if (!$colExists) {
        DB::execute("ALTER TABLE student_archive ADD COLUMN `$col` $def");
    }
}

// Count active F4 students
$f4Class = DB::fetchOne("SELECT class_id FROM classes WHERE class_name = 'F4'");
$f4Count = 0;
if ($f4Class) {
    $f4Count = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         WHERE s.status = 'active'",
        [$f4Class['class_id'], $yearId]
    )['cnt'] ?? 0;
}

// ----- HANDLE ARCHIVING -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
    validateCsrf();

    $f4Class = DB::fetchOne("SELECT class_id FROM classes WHERE class_name = 'F4'");
    if (!$f4Class) {
        setAlert('error', 'Form 4 class not found.');
        header("Location: archive_f4.php");
        exit;
    }

    $f4Students = DB::fetchAll(
        "SELECT s.student_id, s.user_id, s.first_name, s.last_name,
                s.registration_number, s.date_of_birth, s.gender,
                g.guardian_id, g.full_name AS guardian_name,
                g.phone AS guardian_phone, g.address AS guardian_address
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         LEFT JOIN guardians g ON s.student_id = g.student_id
         WHERE s.status = 'active'",
        [$f4Class['class_id'], $yearId]
    );

    if (empty($f4Students)) {
        setAlert('error', 'No active F4 students found to archive.');
        header("Location: archive_f4.php");
        exit;
    }

    DB::beginTransaction();
    try {
        $archivedCount = 0;
        foreach ($f4Students as $stu) {
            $sid = $stu['student_id'];
            $uid = $stu['user_id'];

            // 1. Enrollment history
            $enrollments = DB::fetchAll(
                "SELECT e.class_id, c.class_name, e.year_id, y.year_label, e.enrollment_date
                 FROM student_class_enrollments e
                 JOIN classes c ON e.class_id = c.class_id
                 JOIN academic_years y ON e.year_id = y.year_id
                 WHERE e.student_id = ?
                 ORDER BY y.start_date",
                [$sid]
            );
            $enrollmentJson = json_encode($enrollments, JSON_UNESCAPED_UNICODE);

            // 2. Academic history
            $academicHistory = [];
            foreach ($enrollments as $enr) {
                $terms = DB::fetchAll(
                    "SELECT t.term_id, t.term_number
                     FROM terms t
                     WHERE t.year_id = ?
                     ORDER BY t.term_number",
                    [$enr['year_id']]
                );
                $yearData = [
                    'year_label' => $enr['year_label'],
                    'class'      => $enr['class_name'],
                    'terms'      => []
                ];
                foreach ($terms as $term) {
                    $results = DB::fetchAll(
                        "SELECT s.subject_name, r.score, r.grade
                         FROM exam_results r
                         JOIN subjects s ON r.subject_id = s.subject_id
                         WHERE r.student_id = ? AND r.term_id = ?
                         ORDER BY s.subject_name",
                        [$sid, $term['term_id']]
                    );
                    $yearData['terms'][] = [
                        'term_number' => $term['term_number'],
                        'subjects'    => $results
                    ];
                }
                $academicHistory[] = $yearData;
            }
            $academicJson = json_encode($academicHistory, JSON_UNESCAPED_UNICODE);

            // 3. Payment history
            $payments = DB::fetchAll(
                "SELECT fp.amount_paid, fp.payment_date, fp.payment_method, fp.reference_number,
                        t.term_number, y.year_label
                 FROM fee_payments fp
                 JOIN terms t ON fp.term_id = t.term_id
                 JOIN academic_years y ON t.year_id = y.year_id
                 WHERE fp.student_id = ?
                 ORDER BY fp.payment_date",
                [$sid]
            );
            $paymentJson = json_encode($payments, JSON_UNESCAPED_UNICODE);

            // 4. Attendance summary
            $attendance = DB::fetchAll(
                "SELECT a.attendance_date, a.status, c.class_name
                 FROM attendance a
                 JOIN classes c ON a.class_id = c.class_id
                 WHERE a.student_id = ?
                 ORDER BY a.attendance_date",
                [$sid]
            );
            $attendanceJson = json_encode($attendance, JSON_UNESCAPED_UNICODE);

            // 5. Insert into archive
            DB::execute(
                "INSERT INTO student_archive 
                    (student_id, registration_number, full_name, date_of_birth, gender,
                     guardian_name, guardian_phone, guardian_address,
                     graduation_year_id, archived_by,
                     academic_record, enrollment_history, payment_history, attendance_summary)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $sid,
                    $stu['registration_number'],
                    $stu['first_name'] . ' ' . $stu['last_name'],
                    $stu['date_of_birth'],
                    $stu['gender'],
                    $stu['guardian_name'],
                    $stu['guardian_phone'],
                    $stu['guardian_address'],
                    $yearId,
                    $userId,
                    $academicJson,
                    $enrollmentJson,
                    $paymentJson,
                    $attendanceJson
                ]
            );

            // 6. Remove from active tables (order matters for FK)
            DB::execute("SET SQL_SAFE_UPDATES = 0");

            DB::execute("DELETE rel FROM result_edit_log rel
                         JOIN exam_results er ON rel.result_id = er.result_id
                         WHERE er.student_id = ?", [$sid]);
            DB::execute("DELETE FROM exam_results WHERE student_id = ?", [$sid]);
            DB::execute("DELETE FROM fee_payments WHERE student_id = ?", [$sid]);
            DB::execute("DELETE FROM attendance WHERE student_id = ?", [$sid]);
            DB::execute("DELETE FROM student_subject_selections WHERE student_id = ?", [$sid]);
            DB::execute("DELETE FROM student_class_enrollments WHERE student_id = ?", [$sid]);
            DB::execute("DELETE FROM student_academic_summary WHERE student_id = ?", [$sid]);  // ← added
            DB::execute("DELETE FROM bursary_records WHERE student_id = ?", [$sid]);           // ← added
            if ($stu['guardian_id']) {
                DB::execute("DELETE FROM guardians WHERE guardian_id = ?", [$stu['guardian_id']]);
            }
            DB::execute("DELETE FROM students WHERE student_id = ?", [$sid]);
            DB::execute("DELETE FROM users WHERE user_id = ?", [$uid]);

            DB::execute("SET SQL_SAFE_UPDATES = 1");

            $archivedCount++;
        }

        DB::commit();
        setAlert('success', "$archivedCount F4 student(s) fully archived and removed from active tables.");
    } catch (Exception $e) {
        DB::rollback();
        DB::execute("SET SQL_SAFE_UPDATES = 1");
        setAlert('error', 'Archiving failed: ' . $e->getMessage());
    }

    header("Location: archive_f4.php");
    exit;
}

// Retrieve alerts
$alert = getAlert();
$error   = ($alert && $alert['type'] === 'error') ? $alert['message'] : '';
$success = ($alert && $alert['type'] === 'success') ? $alert['message'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Archive F4 Graduates — <?= e(APP_SHORT) ?></title>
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
        .alert { padding:12px; border-radius:8px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        .badge { background:#e2e8f0; padding:5px 12px; border-radius:20px; font-weight:600; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Archive F4 Graduates</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <div class="card">
        <h3>Archive Form 4 Graduates</h3>
        <p>
            This will <strong>permanently save every detail</strong> of each Form 4 student
            (enrollment history, all exam results, payments, attendance) into the archive,
            then <strong>completely remove them from all active tables</strong>.
        </p>
        <p>
            Active F4 students found: <span class="badge"><?= (int)$f4Count ?></span>
        </p>
        <p>Academic Year: <strong><?= e($currentYear['year_label'] ?? 'N/A') ?></strong></p>

        <form method="post" onsubmit="return confirm('This will DELETE all active Form 4 students and ALL their active data permanently. Are you absolutely sure?');">
            <?= csrfField() ?>
            <input type="hidden" name="confirm" value="yes">
            <button type="submit" class="btn btn-success" style="font-size:1.1rem; padding:15px 30px;"
                    <?= $f4Count == 0 ? 'disabled' : '' ?>>
                Archive &amp; Remove F4 Students
            </button>
        </form>
        <?php if ($f4Count == 0): ?>
            <p class="text-muted mt-3">There are no active Form 4 students to archive.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>