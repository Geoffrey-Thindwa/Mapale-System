<?php
/**
 * Bursar – Register New Student
 * Generates a unique registration number (maps/xxNNN), saves
 * student, guardian, and enrollment records, and auto-assigns
 * subjects for JCE students (F1/F2).
 * Admin back‑link goes to Admin Dashboard.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['bursar', 'admin']);

$userId   = $_SESSION['user_id'];
$error    = '';
$success  = '';
$newRegNumber = '';

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
if (!$yearId) {
    die("No current academic year set. Please contact the admin.");
}

// ----- FETCH CLASSES -----
$classes = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");

// ----- HANDLE FORM SUBMISSION -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register_student') {
    validateCsrf();

    // Student personal details
    $firstName = clean($_POST['first_name'] ?? '');
    $lastName  = clean($_POST['last_name'] ?? '');
    $gender    = $_POST['gender'] ?? '';
    $dob       = $_POST['date_of_birth'] ?? '';
    $classId   = (int)($_POST['class_id'] ?? 0);

    // Guardian details
    $guardianName    = clean($_POST['guardian_name'] ?? '');
    $relationship    = clean($_POST['relationship'] ?? '');
    $guardianPhone   = clean($_POST['guardian_phone'] ?? '');
    $guardianAddress = clean($_POST['guardian_address'] ?? '');

    // Validation
    if (empty($firstName) || empty($lastName) || empty($gender) || empty($dob) || empty($classId)) {
        $error = 'Please fill in all required student fields.';
    } elseif (!in_array($gender, ['Male', 'Female'])) {
        $error = 'Invalid gender.';
    } elseif (empty($guardianName) || empty($relationship) || empty($guardianPhone)) {
        $error = 'Please fill in guardian name, relationship, and phone.';
    } else {
        // Generate unique registration number
        $prefix = 'maps/' . strtolower($firstName[0]) . strtolower($lastName[0]);
        $regNumber = '';
        $attempts = 0;
        $maxAttempts = 100;
        do {
            $randomDigits = str_pad(random_int(0, 999), 3, '0', STR_PAD_LEFT);
            $regNumber = $prefix . $randomDigits;
            $exists = DB::fetchOne("SELECT 1 FROM students WHERE registration_number = ?", [$regNumber]);
            $attempts++;
        } while ($exists && $attempts < $maxAttempts);

        if ($exists) {
            $error = 'Could not generate a unique registration number. Please try again.';
        } else {
            // Fetch class exam board
            $classRow = DB::fetchOne("SELECT class_name, exam_board FROM classes WHERE class_id = ?", [$classId]);
            if (!$classRow) {
                $error = 'Invalid class selected.';
            } else {
                $examBoard = $classRow['exam_board'];

                DB::beginTransaction();
                try {
                    // 1. Create user account (no password, role = student)
                    DB::execute(
                        "INSERT INTO users (username, password_hash, role_id, is_active)
                         VALUES (?, '', (SELECT role_id FROM roles WHERE role_name = 'student'), 1)",
                        [$regNumber]
                    );
                    $newUserId = DB::lastInsertId();

                    // 2. Insert student
                    DB::execute(
                        "INSERT INTO students (user_id, first_name, last_name, date_of_birth, gender, registration_number, status)
                         VALUES (?, ?, ?, ?, ?, ?, 'active')",
                        [$newUserId, $firstName, $lastName, $dob, $gender, $regNumber]
                    );
                    $newStudentId = DB::lastInsertId();

                    // 3. Insert guardian
                    DB::execute(
                        "INSERT INTO guardians (student_id, full_name, relationship, phone, address)
                         VALUES (?, ?, ?, ?, ?)",
                        [$newStudentId, $guardianName, $relationship, $guardianPhone, $guardianAddress]
                    );

                    // 4. Enrol in current academic year & class
                    DB::execute(
                        "INSERT INTO student_class_enrollments (student_id, class_id, year_id, enrollment_date, status)
                         VALUES (?, ?, ?, CURDATE(), 'active')",
                        [$newStudentId, $classId, $yearId]
                    );

                    // 5. Auto-assign subjects for JCE students (F1/F2)
                    if ($examBoard === 'JCE') {
                        $subjects = DB::fetchAll(
                            "SELECT cs.subject_id
                             FROM class_subjects cs
                             WHERE cs.class_id = ?",
                            [$classId]
                        );
                        foreach ($subjects as $sub) {
                            DB::execute(
                                "INSERT INTO student_subject_selections (student_id, class_id, subject_id, year_id)
                                 VALUES (?, ?, ?, ?)",
                                [$newStudentId, $classId, $sub['subject_id'], $yearId]
                            );
                        }
                    }

                    DB::commit();
                    $newRegNumber = $regNumber;
                    $success = 'Student registered successfully.';
                } catch (Exception $e) {
                    DB::rollback();
                    $error = 'Registration failed: ' . $e->getMessage();
                }
            }
        }
    }
}

// ----- DYNAMIC BACK LINK -----
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/bursar/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Register Student — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body {
            margin: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f4f7fa;
            color: #2c3e50;
        }
        .header {
            background: #2c3e50;
            color: #fff;
            padding: 15px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 { margin: 0; font-size: 1.3rem; }
        .header a { color: #fff; text-decoration: none; font-weight: 600; }
        .container { max-width: 700px; margin: 30px auto; padding: 0 20px; }
        .back-link { display: inline-block; margin-bottom: 15px; color: #2c3e50; font-weight: 600; text-decoration: none; }
        .card {
            background: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: 600; }
        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-sizing: border-box;
        }
        .row { display: flex; gap: 15px; }
        .row .form-group { flex: 1; }
        button {
            padding: 12px 24px;
            background: #27ae60;
            color: #fff;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
        }
        .alert { padding: 12px; border-radius: 5px; margin-bottom: 15px; }
        .alert-error { background: #f8d7da; color: #721c24; }
        .alert-success { background: #d4edda; color: #155724; }
        .reg-number {
            font-size: 1.6rem;
            font-weight: 700;
            color: #27ae60;
            text-align: center;
            margin: 20px 0;
        }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Register New Student</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success && $newRegNumber): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
        <div class="card" style="text-align:center;">
            <h3>Student Registration Number</h3>
            <p>Give this number to the student immediately:</p>
            <div class="reg-number"><?= e($newRegNumber) ?></div>
            <p><small>This is used to log in to the student portal.</small></p>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3>Student Details</h3>
        <form method="post" action="">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="register_student">

            <div class="row">
                <div class="form-group">
                    <label>First Name *</label>
                    <input type="text" name="first_name" required maxlength="50"
                           value="<?= e($_POST['first_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Last Name *</label>
                    <input type="text" name="last_name" required maxlength="50"
                           value="<?= e($_POST['last_name'] ?? '') ?>">
                </div>
            </div>

            <div class="row">
                <div class="form-group">
                    <label>Gender *</label>
                    <select name="gender" required>
                        <option value="">-- Select --</option>
                        <option value="Male" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Male') ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Female') ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Date of Birth *</label>
                    <input type="date" name="date_of_birth" required
                           value="<?= e($_POST['date_of_birth'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Class *</label>
                <select name="class_id" required>
                    <option value="">-- Choose Class --</option>
                    <?php foreach ($classes as $cls): ?>
                        <option value="<?= $cls['class_id'] ?>"
                            <?= (isset($_POST['class_id']) && $_POST['class_id'] == $cls['class_id']) ? 'selected' : '' ?>>
                            <?= e($cls['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <h3 style="margin-top: 25px;">Guardian Details</h3>

            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="guardian_name" required maxlength="100"
                       value="<?= e($_POST['guardian_name'] ?? '') ?>">
            </div>

            <div class="row">
                <div class="form-group">
                    <label>Relationship *</label>
                    <select name="relationship" required>
                        <option value="">-- Select --</option>
                        <?php
                        $relations = ['Father', 'Mother', 'Guardian', 'Uncle', 'Aunt'];
                        foreach ($relations as $rel):
                            $selected = (isset($_POST['relationship']) && $_POST['relationship'] === $rel) ? 'selected' : '';
                        ?>
                            <option value="<?= $rel ?>" <?= $selected ?>><?= $rel ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Phone Number *</label>
                    <input type="text" name="guardian_phone" required maxlength="20"
                           value="<?= e($_POST['guardian_phone'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Address</label>
                <textarea name="guardian_address" rows="2"><?= e($_POST['guardian_address'] ?? '') ?></textarea>
            </div>

            <button type="submit">Register Student</button>
        </form>
    </div>
</div>
</body>
</html>