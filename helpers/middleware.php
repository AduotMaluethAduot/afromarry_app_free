<?php
/**
 * Security Middleware
 * 
 * Provides security checks and input sanitization for all requests
 */

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/csrf.php';

class SecurityMiddleware {
    
    /**
     * Apply security checks to request
     */
    public static function apply() {
        // Set security headers
        setSecurityHeaders();
        
        // Secure session
        secureSession();
        
        // Check CSRF for POST requests
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCSRF();
        }
        
        // Sanitize GET and POST data
        self::sanitizeInput();
    }
    
    /**
     * Sanitize all input data
     */
    private static function sanitizeInput() {
        // Sanitize $_GET
        foreach ($_GET as $key => $value) {
            if (is_string($value)) {
                $_GET[$key] = sanitize($value);
            } elseif (is_array($value)) {
                $_GET[$key] = self::sanitizeArray($value);
            }
        }
        
        // Sanitize $_POST (except password fields which should be handled separately)
        foreach ($_POST as $key => $value) {
            if ($key === 'password' || $key === 'password_confirmation' || $key === 'csrf_token') {
                continue; // Don't sanitize passwords or CSRF tokens
            }
            if (is_string($value)) {
                $_POST[$key] = sanitize($value);
            } elseif (is_array($value)) {
                $_POST[$key] = self::sanitizeArray($value);
            }
        }
    }
    
    /**
     * Recursively sanitize array
     */
    private static function sanitizeArray($array) {
        foreach ($array as $key => $value) {
            if (is_string($value)) {
                $array[$key] = sanitize($value);
            } elseif (is_array($value)) {
                $array[$key] = self::sanitizeArray($value);
            }
        }
        return $array;
    }
    
    /**
     * Validate and sanitize JSON input
     */
    public static function sanitizeJsonInput() {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON input: ' . json_last_error_msg());
        }
        
        return self::sanitizeArray($data);
    }
    
    /**
     * Rate limiting check
     */
    public static function checkRateLimit($action, $max_attempts = 5, $time_window = 300) {
        return checkRateLimit($action, $max_attempts, $time_window);
    }
}

// Auto-apply security middleware
SecurityMiddleware::apply();

?>

