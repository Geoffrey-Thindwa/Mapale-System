<?php
/**
 * Utility functions for the SMS application
 */

/**
 * HTML escape output
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Clean and trim input
 */
function clean(string $input): string
{
    return trim(strip_tags($input));
}

/**
 * Clean integer input
 */
function cleanInt(mixed $input): int
{
    return (int)$input;
}

/**
 * Clean float input
 */
function cleanFloat(mixed $input): float
{
    return (float)$input;
}

/**
 * Hash password using bcrypt
 */
function hashPassword(string $plain): string
{
    return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 10]);
}

/**
 * Verify password (handles both bcrypt and SHA256 legacy)
 */
function verifyPassword(string $plain, string $stored): bool
{
    // Check if it's a bcrypt hash
    if (preg_match('/^\$2[aby]\$/', $stored)) {
        return password_verify($plain, $stored);
    }
    
    // Check if it's SHA256 hex (64 characters)
    if (strlen($stored) === 64 && ctype_xdigit($stored)) {
        return hash_equals($stored, hash('sha256', $plain));
    }
    
    return false;
}

/**
 * Generate CSRF token
 */
function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output CSRF hidden field
 */
function csrfField(): string
{
    return sprintf(
        '<input type="hidden" name="csrf_token" value="%s">',
        e(csrfToken())
    );
}

/**
 * Validate CSRF token
 */
function validateCsrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    
    if (empty($token) || !hash_equals($token, csrfToken())) {
        http_response_code(403);
        die('CSRF token validation failed');
    }
}

/**
 * Set alert message in session
 */
function setAlert(string $type, string $message): void
{
    $_SESSION['alert'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Get and clear alert message
 */
function getAlert(): ?array
{
    if (isset($_SESSION['alert'])) {
        $alert = $_SESSION['alert'];
        unset($_SESSION['alert']);
        return $alert;
    }
    return null;
}

/**
 * Redirect to URL
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Redirect to dashboard based on role
 */
function redirectToDashboard(string $role): never
{
    $routes = [
        'admin' => BASE_PATH . '/admin/dashboard.php',
        'teacher' => BASE_PATH . '/teacher/dashboard.php',
        'bursar' => BASE_PATH . '/bursar/dashboard.php',
        'student' => BASE_PATH . '/student/dashboard.php',
    ];
    
    $url = $routes[$role] ?? BASE_PATH . '/landing/index.php';
    redirect($url);
}

/**
 * Restrict page to allowed roles. Call at the top of every page that should
 * allow additional roles (e.g., requireRole(['teacher', 'admin'])).
 */
function requireRole(array $allowedRoles): void
{
    if (!isLoggedIn()) {
        redirect(BASE_PATH . '/auth/login.php');
    }
    if (!in_array(getUserRole(), $allowedRoles)) {
        redirectToDashboard(getUserRole());
    }
}

/**
 * Universal role check that never kills the session for admins.
 * Call with the primary role and optional secondary role (usually 'admin').
 */
function allowRole(string $primaryRole): void
{
    // Already logged in?
    if (!isLoggedIn()) {
        redirect(BASE_PATH . '/auth/login.php');
    }

    $userRole = getUserRole();

    // Admin is allowed everywhere
    if ($userRole === 'admin') {
        return;
    }

    // If user's role matches the primary role, allow
    if ($userRole === $primaryRole) {
        return;
    }

    // Otherwise, send them to their own dashboard
    redirectToDashboard($userRole);
}


/**
 * Send security headers
 */
function sendSecurityHeaders(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/**
 * Format money value
 */
function money(float $amount): string
{
    return 'MWK ' . number_format($amount, 2, '.', ',');
}

/**
 * Format date for display
 */
function formatDate(string $date): string
{
    try {
        $d = new DateTime($date);
        return $d->format('d M Y');
    } catch (Exception $e) {
        return $date;
    }
}

/**
 * Get current term
 */
function currentTerm(): ?array
{
    return DB::fetchOne(
        'SELECT * FROM terms WHERE is_current = TRUE LIMIT 1'
    );
}

/**
 * Get current academic year
 */
function currentYear(): ?array
{
    return DB::fetchOne(
        'SELECT * FROM academic_years WHERE is_current = TRUE LIMIT 1'
    );
}

/**
 * Check if HTTPS is enabled
 */
function isHttps(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/**
 * Validate email format
 */
function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Get age from date of birth
 */
function getAge(string $dateOfBirth): int
{
    try {
        $dob = new DateTime($dateOfBirth);
        $today = new DateTime();
        $age = $today->diff($dob)->y;
        return $age;
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Format time for display
 */
function formatTime(string $time): string
{
    try {
        $t = new DateTime($time);
        return $t->format('H:i');
    } catch (Exception $e) {
        return $time;
    }
}

/**
 * Get class name with form number
 */
function getClassLabel(string $classId): string
{
    $class = DB::fetchOne(
        'SELECT class_name FROM classes WHERE class_id = ?',
        [$classId]
    );
    return $class ? e($class['class_name']) : 'Unknown';
}

/**
 * Get subject name
 */
function getSubjectName(string $subjectId): string
{
    $subject = DB::fetchOne(
        'SELECT subject_name FROM subjects WHERE subject_id = ?',
        [$subjectId]
    );
    return $subject ? e($subject['subject_name']) : 'Unknown';
}
