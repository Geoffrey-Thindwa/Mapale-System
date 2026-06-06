<?php
/**
 * Session management functions
 * Handles secure session initialization and utilities
 */

/**
 * Initialize secure session
 */
function initSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        // Determine secure flag: prefer `isHttps()` if available, otherwise fallback
        $secureFlag = (function_exists('isHttps')
            ? isHttps()
            : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        );

        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path' => BASE_PATH . '/',
            'domain' => $_SERVER['HTTP_HOST'] ?? 'localhost',
            'secure' => $secureFlag,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Destroy session completely
 */
function destroySession(): void
{
    $_SESSION = [];
    
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    
    session_destroy();
}

/**
 * Check if user is logged in
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Get user's role
 */
function getUserRole(): string
{
    return $_SESSION['role'] ?? '';
}

/**
 * Get user's ID
 */
function getUserId(): int
{
    return $_SESSION['user_id'] ?? 0;
}

/**
 * Get user's name
 */
function getUserName(): string
{
    return $_SESSION['name'] ?? 'User';
}

/**
 * Get session value
 */
function session(string $key, mixed $default = null): mixed
{
    return $_SESSION[$key] ?? $default;
}

/**
 * Set session value
 */
function setSession(string $key, mixed $value): void
{
    $_SESSION[$key] = $value;
}

// Initialize session when this file is included
initSession();
