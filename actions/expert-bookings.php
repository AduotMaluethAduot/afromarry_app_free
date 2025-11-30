<?php
// Suppress ALL output and errors immediately
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Start output buffering BEFORE anything else
while (ob_get_level() > 0) {
    ob_end_clean();
}
if (!ob_get_level()) {
    ob_start();
}

// Ensure we always send clean JSON even on fatal errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        // Clear all output
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        
        // Send clean JSON error
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Internal server error'
        ], JSON_UNESCAPED_UNICODE);
    }
});

try {
    // Set JSON header immediately
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    
    require_once '../controllers/ExpertBookingController.php';

    $method = $_SERVER['REQUEST_METHOD'];
    $controller = new ExpertBookingController();

    // Parse URL to get ID if present
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $path_parts = explode('/', trim($path, '/'));
    $last = end($path_parts);
    $id = (is_numeric($last)) ? (int)$last : null;

    // Clear any buffered output before calling controller
    if (ob_get_level() > 0) {
        ob_clean();
    }
    
    switch ($method) {
        case 'GET':
            $controller->index();
            break;
        case 'POST':
            $controller->store();
            break;
        case 'PUT':
            if ($id) {
                $controller->update($id);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID required for update']);
            }
            break;
        case 'DELETE':
            if ($id) {
                $controller->destroy($id);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID required for delete']);
            }
            break;
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    // Clear ALL output buffers
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Log the error
    error_log('Expert booking exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    
    // Send clean JSON response
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Error $e) {
    // Clear ALL output buffers
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    // Log the fatal error
    error_log('Expert booking fatal error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    
    // Send clean JSON response
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Fatal error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>
