<?php
/**
 * Landing Page – Mapale Secondary School
 * Professional, premium-style public website.
 */

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';   // APP_NAME, APP_SHORT, BASE_PATH
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e(APP_NAME) ?> – Transforming school administration into a seamless digital experience.">
    <title><?= e(APP_NAME) ?> – School Management System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/landing.css">
</head>
<body>

    <!-- Dynamic Background (image1–image6, scroll-driven, untouched) -->
    <div class="bg-section" id="bg-section" style="background-image: url('../assets/images/landing/image1.jpg');"></div>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg fixed-top" id="navbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="#">
                <img src="../assets/images/logo/logo.jpg" alt="School Logo" class="navbar-logo me-2">
                <span><?= e(APP_NAME) ?></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" style="color:white;">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item"><a class="nav-link" href="#home">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                    <li class="nav-item"><a class="nav-link" href="#modules">Modules</a></li>
                    <li class="nav-item"><a class="nav-link" href="#about">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                    <li class="nav-item ms-3"><a href="<?= BASE_PATH ?>/auth/login.php" class="btn btn-login">Staff Login</a></li>
                    <li class="nav-item ms-2"><a href="<?= BASE_PATH ?>/auth/student_login.php" class="btn btn-login btn-student">Student Portal</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero">
        <div class="hero-left" data-aos="fade-right" data-aos-duration="1000">
            <!--
                Showcase slider — img1 to img10.
                Each image has a data-anim index that maps to a unique
                entrance effect defined in landing.css and driven by landing.js.
            -->
            <div class="showcase-container" id="showcase">
                <img src="../assets/images/landing/img1.jpg"  alt="School 1"  class="showcase-image" data-anim="fx-drop">
                <img src="../assets/images/landing/img2.jpg"  alt="School 2"  class="showcase-image" data-anim="fx-rise">
                <img src="../assets/images/landing/img3.jpg"  alt="School 3"  class="showcase-image" data-anim="fx-left">
                <img src="../assets/images/landing/img4.jpg"  alt="School 4"  class="showcase-image" data-anim="fx-right">
                <img src="../assets/images/landing/img5.jpg"  alt="School 5"  class="showcase-image" data-anim="fx-zoom">
                <img src="../assets/images/landing/img6.jpg"  alt="School 6"  class="showcase-image" data-anim="fx-flip">
                <img src="../assets/images/landing/img7.jpg"  alt="School 7"  class="showcase-image" data-anim="fx-blur">
                <img src="../assets/images/landing/img8.jpg"  alt="School 8"  class="showcase-image" data-anim="fx-rotate">
                <img src="../assets/images/landing/img9.jpg"  alt="School 9"  class="showcase-image" data-anim="fx-diagonal">
                <img src="../assets/images/landing/img10.jpg" alt="School 10" class="showcase-image" data-anim="fx-fade">
            </div>
        </div>
        <div class="hero-right" data-aos="fade-left" data-aos-duration="1200">
            <div class="hero-badge"><i class="fas fa-star me-2"></i> Modern School Management System</div>
            <h1 class="hero-title">Transforming School Administration Into A Seamless Digital Experience</h1>
            <p class="hero-subtitle">Manage students, academic performance, examinations, fees, attendance, reports, and communication from one intelligent platform.</p>
            <div>
                <a href="#contact" class="btn btn-hero btn-primary-hero">Get Started</a>
                <a href="#features" class="btn btn-hero btn-secondary-hero">Learn More</a>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="section-padding">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Powerful Features</h2>
            <p class="section-subtitle" data-aos="fade-up">Everything you need to run your school efficiently</p>
            <div class="row g-4">
                <?php
                $features = [
                    ['icon' => 'fa-user-graduate',      'title' => 'Student Management'],
                    ['icon' => 'fa-book-open',           'title' => 'Academic Records'],
                    ['icon' => 'fa-money-bill-wave',     'title' => 'School Fees Management'],
                    ['icon' => 'fa-calendar-check',      'title' => 'Attendance Tracking'],
                    ['icon' => 'fa-file-alt',            'title' => 'Examination Management'],
                    ['icon' => 'fa-chart-bar',           'title' => 'Report Generation'],
                    ['icon' => 'fa-chalkboard-teacher',  'title' => 'Teacher Management'],
                    ['icon' => 'fa-comments',            'title' => 'Parent Communication']
                ];
                foreach ($features as $f): ?>
                <div class="col-lg-3 col-md-6" data-aos="zoom-in-up" data-aos-delay="100">
                    <div class="feature-card">
                        <div class="feature-icon"><i class="fas <?= $f['icon'] ?>"></i></div>
                        <h5 class="fw-bold mb-3"><?= e($f['title']) ?></h5>
                        <p class="text-muted">Comprehensive tools to manage every aspect of school life.</p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Modules Section -->
    <section id="modules" class="section-padding" style="background: var(--light-gray);">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">System Modules</h2>
            <p class="section-subtitle" data-aos="fade-up">Tailored for different roles in the school</p>
            <div class="row g-4">
                <div class="col-md-4" data-aos="flip-left" data-aos-duration="800">
                    <div class="module-card">
                        <div class="module-img" style="background-image: url('../assets/images/landing/img1.jpg');"></div>
                        <div class="module-body">
                            <h4 class="fw-bold">Admin Module</h4>
                            <p class="text-muted">Full control over the entire system. Manage users, settings, academic years, and generate reports.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4" data-aos="flip-up" data-aos-duration="800" data-aos-delay="200">
                    <div class="module-card">
                        <div class="module-img" style="background-image: url('../assets/images/landing/img2.jpg');"></div>
                        <div class="module-body">
                            <h4 class="fw-bold">Teacher Module</h4>
                            <p class="text-muted">Enter results, track attendance, view assigned classes and subjects with ease.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4" data-aos="flip-right" data-aos-duration="800" data-aos-delay="400">
                    <div class="module-card">
                        <div class="module-img" style="background-image: url('../assets/images/landing/img3.jpg');"></div>
                        <div class="module-body">
                            <h4 class="fw-bold">Student Portal</h4>
                            <p class="text-muted">Students can view results, fee status, attendance history, and download report cards.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Why Choose Us -->
    <section id="about" class="section-padding">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6" data-aos="fade-right">
                    <img src="../assets/images/landing/img4.jpg" alt="Why Choose Us" class="img-fluid rounded-4 shadow-lg">
                </div>
                <div class="col-lg-6" data-aos="fade-left">
                    <h2 class="section-title text-start mb-4">Why Choose <?= e(APP_NAME) ?>?</h2>
                    <div class="row g-3">
                        <?php
                        $benefits = [
                            'Secure System', 'Easy To Use', 'Fast Performance', 'Academic Tracking',
                            'Fee Management', 'Modern Reports', 'Mobile Friendly', 'Professional Design'
                        ];
                        foreach ($benefits as $b): ?>
                        <div class="col-6">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-check-circle text-success me-2 fs-5"></i>
                                <span><?= e($b) ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section class="section-padding" style="background: var(--light-gray);">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">What People Say</h2>
            <p class="section-subtitle" data-aos="fade-up">Hear from our community</p>
            <div class="row g-4">
                <?php
                $testimonials = [
                    ['quote' => 'This system has revolutionized how we manage academic records and fees. Truly a game-changer.', 'name' => 'Mrs. Banda',  'role' => 'Principal'],
                    ['quote' => 'Entering results and tracking attendance is now so easy. I love the report generation feature.',  'name' => 'Mr. Chirwa',  'role' => 'Teacher'],
                    ['quote' => 'I can check my child\'s progress and fee payments anytime. Excellent communication tool.',        'name' => 'Mrs. Phiri',  'role' => 'Parent'],
                ];
                foreach ($testimonials as $t): ?>
                <div class="col-md-4" data-aos="flip-up">
                    <div class="testimonial-card text-center">
                        <i class="fas fa-quote-left text-muted mb-3 fs-2"></i>
                        <p class="mb-3">"<?= e($t['quote']) ?>"</p>
                        <h5 class="fw-bold mb-0"><?= e($t['name']) ?></h5>
                        <small class="text-muted"><?= e($t['role']) ?></small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Call to Action -->
    <div class="container" id="contact">
        <div class="cta-section" data-aos="zoom-in">
            <h2 class="fw-bold mb-3">Ready To Digitize Your School?</h2>
            <p class="mb-4">Join hundreds of schools already using our platform to streamline administration.</p>
            <a href="#" class="btn btn-light btn-lg px-5 py-3 rounded-pill fw-bold me-2">Request Demo</a>
            <a href="<?= BASE_PATH ?>/auth/login.php" class="btn btn-outline-light btn-lg px-5 py-3 rounded-pill fw-bold ms-2">Staff Login</a>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <h5 class="fw-bold"><i class="fas fa-graduation-cap me-2"></i> <?= e(APP_NAME) ?></h5>
                    <p class="text-white-50">Transforming school administration into a seamless digital experience.</p>
                </div>
                <div class="col-md-4 mb-3">
                    <h5 class="fw-bold">Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="#home">Home</a></li>
                        <li><a href="#features">Features</a></li>
                        <li><a href="#modules">Modules</a></li>
                        <li><a href="#about">About</a></li>
                        <li><a href="#contact">Contact</a></li>
                    </ul>
                </div>
                <div class="col-md-4">
                    <h5 class="fw-bold">Contact Us</h5>
                    <p><i class="fas fa-phone me-2"></i> +265 881 393 986</p>
                    <p><i class="fas fa-envelope me-2"></i> info@mapale.edu.mw</p>
                    <p><i class="fas fa-map-marker-alt me-2"></i> P.O. Box 16, Mzuzu, Malawi</p>
                    <div class="mt-3">
                        <a href="#" class="text-white me-3"><i class="fab fa-facebook fa-lg"></i></a>
                        <a href="#" class="text-white me-3"><i class="fab fa-whatsapp fa-lg"></i></a>
                        <a href="#" class="text-white me-3"><i class="fab fa-instagram fa-lg"></i></a>
                        <a href="#" class="text-white"><i class="fab fa-linkedin fa-lg"></i></a>
                    </div>
                </div>
            </div>
            <hr class="text-white-50">
            <p class="text-center text-white-50 mb-0">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <script src="../assets/js/landing.js"></script>
</body>
</html>