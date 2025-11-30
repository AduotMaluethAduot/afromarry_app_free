<?php
/**
 * Customer Session Timeout Management
 * Handles session timeout for customer users (non-admin)
 */

// Customer session timeout (in seconds) - default 30 minutes (1800 seconds)
define('CUSTOMER_SESSION_TIMEOUT', (int)env('CUSTOMER_SESSION_TIMEOUT', 1800)); // 30 minutes

/**
 * Check if customer session has timed out
 * Returns true if session is valid, false if timed out
 */
function checkCustomerSessionTimeout() {
    if (!isLoggedIn() || isAdmin()) {
        // Admin sessions are handled separately
        return isLoggedIn();
    }
    
    // Check if session has last activity time
    if (!isset($_SESSION['customer_last_activity'])) {
        $_SESSION['customer_last_activity'] = time();
        return true;
    }
    
    // Check if session has timed out
    $timeout = CUSTOMER_SESSION_TIMEOUT;
    $last_activity = $_SESSION['customer_last_activity'];
    
    if ((time() - $last_activity) > $timeout) {
        // Session timed out - destroy session
        session_destroy();
        return false;
    }
    
    // Update last activity time
    $_SESSION['customer_last_activity'] = time();
    return true;
}

/**
 * Get remaining session time in seconds
 */
function getCustomerSessionTimeRemaining() {
    if (!isLoggedIn() || isAdmin() || !isset($_SESSION['customer_last_activity'])) {
        return 0;
    }
    
    $timeout = CUSTOMER_SESSION_TIMEOUT;
    $last_activity = $_SESSION['customer_last_activity'];
    $elapsed = time() - $last_activity;
    $remaining = $timeout - $elapsed;
    
    return max(0, $remaining);
}

/**
 * Update customer session activity
 * Call this on each page load for authenticated customers
 */
function updateCustomerSessionActivity() {
    if (isLoggedIn() && !isAdmin()) {
        $_SESSION['customer_last_activity'] = time();
    }
}

/**
 * Check session timeout and redirect if expired
 * Call this in requireAuth() or at the start of customer pages
 */
function requireCustomerSession() {
    if (!isLoggedIn()) {
        return false;
    }
    
    if (!checkCustomerSessionTimeout()) {
        // Session timed out
        $redirect_url = auth_url('login.php?timeout=1');
        if (isset($_SERVER['REQUEST_URI'])) {
            $redirect_url .= '&redirect=' . urlencode($_SERVER['REQUEST_URI']);
        }
        redirect($redirect_url);
        return false;
    }
    
    // Update activity
    updateCustomerSessionActivity();
    return true;
}

// Load env function if not available
if (!function_exists('env')) {
    if (file_exists(__DIR__ . '/env_loader.php')) {
        require_once __DIR__ . '/env_loader.php';
    } else {
        function env($key, $default = null) {
            return getenv($key) ?: $default;
        }
    }
}

?>

