<?php
/**
 * Admin Dashboard – Full System Control
 * Classic responsive layout with animated cards and complete oversight.
 * (Dashboard cards removed from modules – direct links only)
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION (Admin only) -----
if (!isLoggedIn()) {
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}
if (getUserRole() !== 'admin') {
    redirectToDashboard(getUserRole());
    exit;
}

$userId   = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Admin';

// ----- QUICK STATISTICS -----
$stats = [];
$stats['students'] = DB::fetchOne("SELECT COUNT(*) AS cnt FROM students WHERE status = 'active'")['cnt'] ?? 0;
$stats['teachers'] = DB::fetchOne("SELECT COUNT(*) AS cnt FROM teachers")['cnt'] ?? 0;
$stats['bursars']  = DB::fetchOne("SELECT COUNT(*) AS cnt FROM users WHERE role_id = (SELECT role_id FROM roles WHERE role_name = 'bursar')")['cnt'] ?? 0;
$stats['classes']  = DB::fetchOne("SELECT COUNT(*) AS cnt FROM classes")['cnt'] ?? 0;
$stats['subjects'] = DB::fetchOne("SELECT COUNT(*) AS cnt FROM subjects WHERE is_active = 1")['cnt'] ?? 0;
$stats['bursaries'] = DB::fetchOne("SELECT COUNT(*) AS cnt FROM bursary_records WHERE status = 'active'")['cnt'] ?? 0;

$currentYear = DB::fetchOne("SELECT year_label FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT term_number FROM terms WHERE is_current = 1");
$academicInfo = ($currentYear['year_label'] ?? 'N/A') . ' — Term ' . ($currentTerm['term_number'] ?? 'N/A');

// Get current date
$today = new DateTime();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Admin Dashboard — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f1f5f9;
            color: #1e293b;
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: 260px;
            background: #0f172a;
            color: #cbd5e1;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            overflow-y: auto;
            padding: 25px 0;
            box-shadow: 4px 0 12px rgba(0,0,0,0.15);
            transition: transform 0.3s ease;
            z-index: 100;
        }
        .sidebar h2 {
            color: #fff;
            font-size: 1.5rem;
            padding: 0 25px 20px;
            margin: 0;
            border-bottom: 1px solid #334155;
        }
        .sidebar nav ul {
            list-style: none;
            padding: 10px 0;
            margin: 0;
        }
        .sidebar nav ul li a {
            display: block;
            padding: 14px 25px;
            color: #cbd5e1;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            border-left: 4px solid transparent;
        }
        .sidebar nav ul li a:hover,
        .sidebar nav ul li a.active {
            background: #1e293b;
            color: #fff;
            border-left-color: #3b82f6;
        }
        .sidebar nav ul li a i { margin-right: 10px; }

        /* Main content */
        .main {
            margin-left: 260px;
            flex: 1;
            padding: 30px;
            transition: margin-left 0.3s ease;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        .header h1 { font-size: 2rem; font-weight: 700; color: #0f172a; }
        .header .user-info {
            background: #fff;
            padding: 10px 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .header .user-info span { color: #64748b; }
        .header .user-info a { color: #3b82f6; text-decoration: none; margin-left: 15px; font-weight: 600; }

        /* Animated stat cards */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 25px 20px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            animation: fadeInUp 0.6s ease-out;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 24px rgba(0,0,0,0.1);
        }
        .stat-card h3 {
            margin: 0 0 12px;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
        }
        .stat-card .value {
            font-size: 2.2rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 4px;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Sections */
        .section {
            margin-bottom: 35px;
        }
        .section h2 {
            font-size: 1.4rem;
            border-left: 5px solid #3b82f6;
            padding-left: 15px;
            margin-bottom: 20px;
            color: #0f172a;
        }
        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 15px;
        }
        .link-card {
            background: #fff;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            text-decoration: none;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.3s;
            border: 1px solid #e2e8f0;
        }
        .link-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            border-color: #3b82f6;
        }
        .link-card .icon {
            font-size: 1.8rem;
            width: 45px;
            height: 45px;
            background: #eff6ff;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #3b82f6;
        }
        .link-card .label {
            font-weight: 600;
            font-size: 1rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); }
            .main { margin-left: 0; }
            .sidebar.open { transform: translateX(0); }
            .hamburger {
                display: block;
                position: fixed;
                top: 20px;
                left: 20px;
                background: #0f172a;
                color: #fff;
                border: none;
                font-size: 1.5rem;
                padding: 10px;
                border-radius: 8px;
                cursor: pointer;
                z-index: 200;
            }
        }
        @media (min-width: 769px) {
            .hamburger { display: none; }
        }
    </style>
</head>
<body>

<!-- Mobile hamburger -->
<button class="hamburger" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>

<!-- Sidebar -->
<div class="sidebar">
    <h2><?= e(APP_SHORT) ?> Admin</h2>
    <nav>
        <ul>
            <li><a href="#" class="active"><i>🏠</i> Dashboard</a></li>
            <li><a href="#teacher-module"><i>🧑‍🏫</i> Teacher</a></li>
            <li><a href="#bursar-module"><i>💰</i> Bursar</a></li>
            <li><a href="#student-module"><i>🎒</i> Student</a></li>
            <li><a href="#user-management"><i>👥</i> Users</a></li>
            <li><a href="#settings"><i>⚙️</i> Settings & Promotions</a></li>
            <li><a href="<?= BASE_PATH ?>/auth/logout.php"><i>🚪</i> Logout</a></li>
        </ul>
    </nav>
</div>

<!-- Main Content -->
<div class="main">
    <div class="header">
        <h1>Admin Dashboard</h1>
        <div class="user-info">
            <span><?= e($username) ?></span>
            <span><?= e($academicInfo) ?></span>
            <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
        </div>
    </div>

    <!-- Quick Statistics -->
    <div class="stat-grid">
        <div class="stat-card"><h3>Active Students</h3><div class="value"><?= $stats['students'] ?></div></div>
        <div class="stat-card"><h3>Teachers</h3><div class="value"><?= $stats['teachers'] ?></div></div>
        <div class="stat-card"><h3>Bursars</h3><div class="value"><?= $stats['bursars'] ?></div></div>
        <div class="stat-card"><h3>Classes</h3><div class="value"><?= $stats['classes'] ?></div></div>
        <div class="stat-card"><h3>Active Subjects</h3><div class="value"><?= $stats['subjects'] ?></div></div>
        <div class="stat-card"><h3>Active Bursaries</h3><div class="value"><?= $stats['bursaries'] ?></div></div>
    </div>

    <!-- Teacher Module (without Dashboard card) -->
    <div id="teacher-module" class="section">
        <h2>🧑‍🏫 Teacher Module</h2>
        <div class="card-grid">
            <a href="<?= BASE_PATH ?>/teacher/my_classes.php" class="link-card"><span class="icon">🏫</span><span class="label">My Classes</span></a>
            <a href="<?= BASE_PATH ?>/teacher/my_subjects.php" class="link-card"><span class="icon">📚</span><span class="label">My Subjects</span></a>
            <a href="<?= BASE_PATH ?>/teacher/enter_results.php" class="link-card"><span class="icon">📝</span><span class="label">Enter Results</span></a>
            <a href="<?= BASE_PATH ?>/teacher/reports.php" class="link-card"><span class="icon">📈</span><span class="label">Reports</span></a>
            <a href="<?= BASE_PATH ?>/teacher/attendance.php" class="link-card"><span class="icon">🗓️</span><span class="label">Attendance</span></a>
            <a href="<?= BASE_PATH ?>/teacher/assign_subjects.php" class="link-card"><span class="icon">📘</span><span class="label">Assign Subjects to Students</span></a>
        </div>
    </div>

    <!-- Bursar Module (without Dashboard card) -->
    <div id="bursar-module" class="section">
        <h2>💰 Bursar Module</h2>
        <div class="card-grid">
            <a href="<?= BASE_PATH ?>/bursar/payments.php" class="link-card"><span class="icon">💳</span><span class="label">Record Payment</span></a>
            <a href="<?= BASE_PATH ?>/bursar/bursaries.php" class="link-card"><span class="icon">🎓</span><span class="label">Manage Bursaries</span></a>
            <a href="<?= BASE_PATH ?>/bursar/balances.php" class="link-card"><span class="icon">⚖️</span><span class="label">Student Balances</span></a>
            <a href="<?= BASE_PATH ?>/bursar/reports.php" class="link-card"><span class="icon">📑</span><span class="label">Financial Reports</span></a>
            <a href="<?= BASE_PATH ?>/bursar/payment_check.php" class="link-card"><span class="icon">🔍</span><span class="label">Payment Check</span></a>
            <a href="<?= BASE_PATH ?>/bursar/register_student.php" class="link-card"><span class="icon">🆕</span><span class="label">Register Student</span></a>
        </div>
    </div>

    <!-- Student Module (without Dashboard card) -->
    <div id="student-module" class="section">
        <h2>🎒 Student Portal</h2>
        <div class="card-grid">
            <a href="<?= BASE_PATH ?>/student/results.php" class="link-card"><span class="icon">📄</span><span class="label">Results</span></a>
            <a href="<?= BASE_PATH ?>/student/fees.php" class="link-card"><span class="icon">💵</span><span class="label">Fee Details</span></a>
            <a href="<?= BASE_PATH ?>/student/profile.php" class="link-card"><span class="icon">👤</span><span class="label">Profile</span></a>
            <a href="<?= BASE_PATH ?>/student/subjects.php" class="link-card"><span class="icon">📖</span><span class="label">Subjects</span></a>
        </div>
    </div>

    <!-- User Management -->
    <div id="user-management" class="section">
        <h2>👥 User Management</h2>
        <div class="card-grid">
            <a href="<?= BASE_PATH ?>/admin/manage_users.php?action=add_teacher" class="link-card"><span class="icon">➕</span><span class="label">Add Stuff Members</span></a>
            <a href="<?= BASE_PATH ?>/admin/manage_subjects.php?action=manage_subjects" class="link-card"><span class="icon">➕</span><span class="label">Add Subjects</span></a>
            <a href="<?= BASE_PATH ?>/admin/manage_students.php" class="link-card"><span class="icon">📝</span><span class="label">Manage Students</span></a>
            <a href="<?= BASE_PATH ?>/admin/assign_teacher_subjects.php" class="link-card"><span class="icon">🔗</span><span class="label">Assign Subjects to Teachers</span></a>
        </div>
    </div>

    <!-- Settings & Promotions -->
    <div id="settings" class="section">
        <h2>⚙️ Settings &amp; Promotions</h2>
        <div class="card-grid">
            <a href="<?= BASE_PATH ?>/admin/settings.php?section=academic_year" class="link-card"><span class="icon">📅</span><span class="label">Set Academic Year</span></a>
            <a href="<?= BASE_PATH ?>/admin/promote.php" class="link-card"><span class="icon">⬆️</span><span class="label">Promote Students</span></a>
            <a href="<?= BASE_PATH ?>/admin/archive_f4.php" class="link-card"><span class="icon">📦</span><span class="label">Archive Form 4 Graduates</span></a>
            <a href="<?= BASE_PATH ?>/admin/archived_students.php" class="link-card"><span class="icon">🗄️</span><span class="label">Archived Students</span></a>
        </div>
    </div>

</div>

<!-- Smooth scroll for sidebar links -->
<script>
    document.querySelectorAll('.sidebar a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) target.scrollIntoView({ behavior: 'smooth' });
            // Close sidebar on mobile after click
            document.querySelector('.sidebar').classList.remove('open');
        });
    });
</script>
</body>
</html>