<?php
/**
 * Admin Configuration
 * 
 * PERMANENT ADMIN CREDENTIALS
 * These credentials are permanent and should not be changed.
 */

// Load paths if not already loaded
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/paths.php';
}

// PERMANENT ADMIN CREDENTIALS - DO NOT CHANGE
define('ADMIN_EMAIL', 'admin@afromarry.com');
define('ADMIN_PASSWORD', 'admin123');
define('ADMIN_FULL_NAME', 'System Administrator');
define('ADMIN_ROLE', 'admin');

// Admin login path (hidden from public)
define('ADMIN_LOGIN_PATH', BASE_PATH . '/admin/login.php');

// Rate limiting for admin login
if (!function_exists('env')) {
    require_once __DIR__ . '/env_loader.php';
}
define('ADMIN_LOGIN_RATE_LIMIT', (int)env('ADMIN_LOGIN_RATE_LIMIT', 5)); // Attempts per hour
define('ADMIN_LOGIN_RATE_WINDOW', (int)env('ADMIN_LOGIN_RATE_WINDOW', 3600)); // Time window in seconds

// Admin session timeout (in seconds)
define('ADMIN_SESSION_TIMEOUT', (int)env('ADMIN_SESSION_TIMEOUT', 1800)); // Default: 30 minutes

?>
