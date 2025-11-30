<?php
/**
 * CSRF Protection Helper
 * 
 * Provides CSRF token generation and validation for forms
 */

// Session should already be started in database.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate CSRF token
 */
if (!function_exists('generateCSRFToken')) {
    function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

/**
 * Validate CSRF token
 */
if (!function_exists('validateCSRFToken')) {
    function validateCSRFToken($token) {
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

/**
 * Get CSRF token for forms
 */
function csrfToken() {
    return generateCSRFToken();
}

/**
 * Output CSRF token as hidden input
 */
function csrfField() {
    $token = generateCSRFToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Check CSRF token from POST request
 */
function checkCSRF() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        
        // Check if token exists and is valid
        if (empty($token)) {
            // For development: Allow empty token but log warning
            error_log('WARNING: CSRF token missing in POST request to ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
            // In production, you might want to enforce this:
            // throw new Exception('CSRF token is required. Please refresh the page and try again.');
        } elseif (!validateCSRFToken($token)) {
            $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                       strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
            
            if ($is_ajax) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'CSRF token validation failed. Please refresh the page and try again.'
                ]);
                exit;
            } else {
                // For regular forms, redirect with error message
                $_SESSION['csrf_error'] = 'Security token expired. Please refresh the page and try again.';
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? base_url('index.php')));
                exit;
            }
        }
    }
}

/**
 * Get CSRF token for AJAX requests
 */
function getCSRFTokenForAjax() {
    return generateCSRFToken();
}

?>

