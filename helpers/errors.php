<?php
/**
 * Error Handling Helper
 * 
 * Provides comprehensive error handling and logging throughout the application
 */

require_once __DIR__ . '/../config/database.php';

class ErrorHandler {
    private static $error_log_file = __DIR__ . '/../logs/errors.log';
    private static $error_display = false; // Set to true for development
    
    /**
     * Initialize error handler
     */
    public static function init() {
        // Set error reporting based on environment
        $env = getenv('APP_ENV') ?? 'production';
        
        if ($env === 'development' || $env === 'local') {
            error_reporting(E_ALL);
            ini_set('display_errors', 1);
            self::$error_display = true;
        } else {
            error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
            ini_set('display_errors', 0);
            self::$error_display = false;
        }
        
        // Set custom error handler
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }
    
    /**
     * Handle PHP errors
     */
    public static function handleError($errno, $errstr, $errfile, $errline) {
        $error_types = [
            E_ERROR => 'ERROR',
            E_WARNING => 'WARNING',
            E_PARSE => 'PARSE',
            E_NOTICE => 'NOTICE',
            E_CORE_ERROR => 'CORE_ERROR',
            E_CORE_WARNING => 'CORE_WARNING',
            E_COMPILE_ERROR => 'COMPILE_ERROR',
            E_COMPILE_WARNING => 'COMPILE_WARNING',
            E_USER_ERROR => 'USER_ERROR',
            E_USER_WARNING => 'USER_WARNING',
            E_USER_NOTICE => 'USER_NOTICE',
            E_STRICT => 'STRICT',
            E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
            E_DEPRECATED => 'DEPRECATED',
            E_USER_DEPRECATED => 'USER_DEPRECATED'
        ];
        
        $error_type = $error_types[$errno] ?? 'UNKNOWN';
        
        $error_data = [
            'type' => $error_type,
            'message' => $errstr,
            'file' => $errfile,
            'line' => $errline,
            'timestamp' => date('Y-m-d H:i:s'),
            'url' => $_SERVER['REQUEST_URI'] ?? 'N/A',
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'N/A',
            'user_id' => $_SESSION['user_id'] ?? null
        ];
        
        self::logError($error_data);
        
        // Don't execute PHP internal error handler
        return true;
    }
    
    /**
     * Handle uncaught exceptions
     */
    public static function handleException($exception) {
        $error_data = [
            'type' => 'EXCEPTION',
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString(),
            'timestamp' => date('Y-m-d H:i:s'),
            'url' => $_SERVER['REQUEST_URI'] ?? 'N/A',
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'N/A',
            'user_id' => $_SESSION['user_id'] ?? null
        ];
        
        self::logError($error_data);
        
        // Show error page
        if (!headers_sent()) {
            http_response_code(500);
            self::showErrorPage($exception);
        }
    }
    
    /**
     * Handle fatal errors
     */
    public static function handleShutdown() {
        $error = error_get_last();
        
        if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE])) {
            $error_data = [
                'type' => 'FATAL',
                'message' => $error['message'],
                'file' => $error['file'],
                'line' => $error['line'],
                'timestamp' => date('Y-m-d H:i:s'),
                'url' => $_SERVER['REQUEST_URI'] ?? 'N/A',
                'user_id' => $_SESSION['user_id'] ?? null
            ];
            
            self::logError($error_data);
            
            if (!headers_sent()) {
                http_response_code(500);
                self::showErrorPage(new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']));
            }
        }
    }
    
    /**
     * Log error to file
     */
    private static function logError($error_data) {
        $log_dir = dirname(self::$error_log_file);
        
        if (!is_dir($log_dir)) {
            mkdir($log_dir, 0755, true);
        }
        
        $log_entry = json_encode($error_data) . "\n";
        file_put_contents(self::$error_log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Show error page
     */
    private static function showErrorPage($exception) {
        $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => 'An error occurred',
                'message' => self::$error_display ? $exception->getMessage() : 'Internal server error'
            ]);
            exit;
        }
        
        require_once __DIR__ . '/../pages/error.php';
        exit;
    }
    
    /**
     * Create user-friendly error response
     */
    public static function sendErrorResponse($message, $code = 400, $errors = []) {
        $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        
        http_response_code($code);
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => $message,
                'errors' => $errors
            ]);
        } else {
            $_SESSION['error_message'] = $message;
            $_SESSION['error_errors'] = $errors;
            if (isset($_SERVER['HTTP_REFERER'])) {
                header('Location: ' . $_SERVER['HTTP_REFERER']);
            } else {
                header('Location: /');
            }
        }
        exit;
    }
    
    /**
     * Create success response
     */
    public static function sendSuccessResponse($message, $data = null, $code = 200) {
        $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                   strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        
        http_response_code($code);
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'message' => $message,
                'data' => $data
            ]);
        } else {
            $_SESSION['success_message'] = $message;
            if (isset($data['redirect'])) {
                header('Location: ' . $data['redirect']);
            } elseif (isset($_SERVER['HTTP_REFERER'])) {
                header('Location: ' . $_SERVER['HTTP_REFERER']);
            }
        }
        exit;
    }
}

/**
 * Helper function to send error response
 */
function sendError($message, $code = 400, $errors = []) {
    ErrorHandler::sendErrorResponse($message, $code, $errors);
}

/**
 * Helper function to send success response
 */
function sendSuccess($message, $data = null, $code = 200) {
    ErrorHandler::sendSuccessResponse($message, $data, $code);
}

// Don't auto-initialize here to avoid conflicts
// ErrorHandler::init() should be called explicitly where needed

?>

