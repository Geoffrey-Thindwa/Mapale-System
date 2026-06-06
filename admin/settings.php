<?php
/**
 * Admin – Settings: Academic Year & Term Management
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

$error   = '';
$success = '';

// ----- HANDLE ACADEMIC YEAR ACTIONS -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['section']) && $_POST['section'] === 'academic_year') {
    validateCsrf();
    $action = $_POST['year_action'] ?? '';

    if ($action === 'set_current') {
        $yearId = (int)($_POST['year_id'] ?? 0);
        // Reset all, then set the chosen one
        DB::execute("UPDATE academic_years SET is_current = 0");
        DB::execute("UPDATE academic_years SET is_current = 1 WHERE year_id = ?", [$yearId]);
        $success = 'Current academic year updated.';
    } elseif ($action === 'add') {
        $label     = clean($_POST['year_label'] ?? '');
        $startDate = $_POST['start_date'] ?? '';
        $endDate   = $_POST['end_date'] ?? '';
        if (empty($label) || empty($startDate) || empty($endDate)) {
            $error = 'All fields are required.';
        } elseif ($endDate <= $startDate) {
            $error = 'End date must be after start date.';
        } else {
            DB::execute(
                "INSERT INTO academic_years (year_label, start_date, end_date, is_current) VALUES (?, ?, ?, 0)",
                [$label, $startDate, $endDate]
            );
            $success = 'Academic year added.';
        }
    }
    header("Location: settings.php?section=academic_year");
    exit;
}

// ----- HANDLE TERM ACTIONS -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['section']) && $_POST['section'] === 'term') {
    validateCsrf();
    $action = $_POST['term_action'] ?? '';

    if ($action === 'set_current') {
        $termId = (int)($_POST['term_id'] ?? 0);
        DB::execute("UPDATE terms SET is_current = 0");
        DB::execute("UPDATE terms SET is_current = 1 WHERE term_id = ?", [$termId]);
        $success = 'Current term updated.';
    } elseif ($action === 'add') {
        $yearId    = (int)($_POST['year_id'] ?? 0);
        $termNum   = (int)($_POST['term_number'] ?? 0);
        $startDate = $_POST['start_date'] ?? '';
        $endDate   = $_POST['end_date'] ?? '';
        if (!$yearId || !$termNum || empty($startDate) || empty($endDate)) {
            $error = 'All fields are required.';
        } elseif ($endDate <= $startDate) {
            $error = 'End date must be after start date.';
        } elseif (!in_array($termNum, [1,2,3])) {
            $error = 'Term number must be 1, 2, or 3.';
        } else {
            // Check for duplicate term in same year
            $exists = DB::fetchOne("SELECT 1 FROM terms WHERE year_id = ? AND term_number = ?", [$yearId, $termNum]);
            if ($exists) {
                $error = 'That term already exists for this academic year.';
            } else {
                DB::execute(
                    "INSERT INTO terms (year_id, term_number, start_date, end_date, is_current) VALUES (?, ?, ?, ?, 0)",
                    [$yearId, $termNum, $startDate, $endDate]
                );
                $success = 'Term added.';
            }
        }
    }
    header("Location: settings.php?section=term");
    exit;
}

// ----- FETCH DATA -----
$academicYears = DB::fetchAll("SELECT * FROM academic_years ORDER BY start_date DESC");
$terms         = DB::fetchAll("SELECT t.*, y.year_label FROM terms t JOIN academic_years y ON t.year_id = y.year_id ORDER BY y.start_date DESC, t.term_number");

$section = $_GET['section'] ?? 'academic_year';
if (!in_array($section, ['academic_year', 'term'])) {
    $section = 'academic_year';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Settings — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:900px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
        .btn { padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-primary { background:#3b82f6; color:#fff; }
        .btn-success { background:#16a34a; color:#fff; }
        .tab-nav { display:flex; gap:10px; margin-bottom:25px; }
        .tab-nav a { padding:10px 20px; background:#e2e8f0; border-radius:8px; text-decoration:none; color:#334155; font-weight:600; }
        .tab-nav a.active { background:#3b82f6; color:#fff; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 15px; text-align:left; border-bottom:1px solid #e2e8f0; }
        th { background:#f8fafc; font-weight:600; color:#334155; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; }
        .form-group input, .form-group select { width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; }
        .row { display:flex; gap:15px; }
        .row .form-group { flex:1; }
        .alert { padding:12px; border-radius:8px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Settings</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <div class="tab-nav">
        <a href="settings.php?section=academic_year" class="<?= $section=='academic_year' ? 'active' : '' ?>">Academic Year</a>
        <a href="settings.php?section=term" class="<?= $section=='term' ? 'active' : '' ?>">Term</a>
    </div>

    <?php if ($section === 'academic_year'): ?>
        <!-- Set Current Academic Year -->
        <div class="card">
            <h3>Set Current Academic Year</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="academic_year">
                <input type="hidden" name="year_action" value="set_current">
                <div class="form-group">
                    <select name="year_id" required>
                        <option value="">-- Select Year --</option>
                        <?php foreach ($academicYears as $y): ?>
                            <option value="<?= $y['year_id'] ?>" <?= $y['is_current'] ? 'selected' : '' ?>>
                                <?= e($y['year_label']) ?> (<?= e($y['start_date']) ?> to <?= e($y['end_date']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-success">Set as Current</button>
            </form>
        </div>

        <!-- Add New Academic Year -->
        <div class="card">
            <h3>Add New Academic Year</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="academic_year">
                <input type="hidden" name="year_action" value="add">
                <div class="row">
                    <div class="form-group">
                        <label>Label (e.g., 2025)</label>
                        <input type="text" name="year_label" required>
                    </div>
                    <div class="form-group">
                        <label>Start Date</label>
                        <input type="date" name="start_date" required>
                    </div>
                    <div class="form-group">
                        <label>End Date</label>
                        <input type="date" name="end_date" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-success">Add Year</button>
            </form>
        </div>

    <?php else: ?>
        <!-- Set Current Term -->
        <div class="card">
            <h3>Set Current Term</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="term">
                <input type="hidden" name="term_action" value="set_current">
                <div class="form-group">
                    <select name="term_id" required>
                        <option value="">-- Select Term --</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?= $t['term_id'] ?>" <?= $t['is_current'] ? 'selected' : '' ?>>
                                <?= e($t['year_label'] . ' - Term ' . $t['term_number'] . ' (' . $t['start_date'] . ' to ' . $t['end_date'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-success">Set as Current</button>
            </form>
        </div>

        <!-- Add New Term -->
        <div class="card">
            <h3>Add New Term</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="term">
                <input type="hidden" name="term_action" value="add">
                <div class="form-group">
                    <label>Academic Year</label>
                    <select name="year_id" required>
                        <option value="">-- Select Year --</option>
                        <?php foreach ($academicYears as $y): ?>
                            <option value="<?= $y['year_id'] ?>"><?= e($y['year_label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="form-group">
                        <label>Term Number (1-3)</label>
                        <input type="number" name="term_number" min="1" max="3" required>
                    </div>
                    <div class="form-group">
                        <label>Start Date</label>
                        <input type="date" name="start_date" required>
                    </div>
                    <div class="form-group">
                        <label>End Date</label>
                        <input type="date" name="end_date" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-success">Add Term</button>
            </form>
        </div>
    <?php endif; ?>
</div>
</body>
</html>