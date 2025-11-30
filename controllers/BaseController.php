<?php
// Suppress any output that might interfere with JSON responses
if (ob_get_level() > 0) {
    ob_clean();
}

require_once '../config/database.php';

abstract class BaseController {
    protected $db;
    protected $user;
    
    public function __construct() {
        // Suppress error display during API calls
        $is_api = strpos($_SERVER['REQUEST_URI'] ?? '', '/actions/') !== false;
        if ($is_api) {
            $old_display_errors = ini_get('display_errors');
            ini_set('display_errors', 0);
        }
        
        try {
            $database = new Database();
            $this->db = $database->getConnection();
            $this->user = getCurrentUser();
        } catch (Exception $e) {
            if ($is_api) {
                ini_set('display_errors', $old_display_errors ?? 1);
            }
            throw $e;
        }
        
        if ($is_api) {
            ini_set('display_errors', $old_display_errors ?? 1);
        }
    }
    
    protected function requireAuth() {
        if (!isLoggedIn()) {
            $this->sendResponse(false, 'Authentication required', null, 401);
            exit;
        }
    }
    
    protected function sendResponse($success, $message, $data = null, $httpCode = 200) {
        // Clear any previous output
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        
        http_response_code($httpCode);
        header('Content-Type: application/json');
        header('Cache-Control: no-cache, must-revalidate');
        
        $response = [
            'success' => $success,
            'message' => $message
        ];
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    protected function validateRequired($data, $required_fields) {
        foreach ($required_fields as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                throw new Exception("Field '$field' is required");
            }
        }
    }
    
    protected function sanitizeInput($data) {
        if (is_array($data)) {
            return array_map([$this, 'sanitizeInput'], $data);
        }
        return htmlspecialchars(strip_tags(trim($data)));
    }
}
?>
