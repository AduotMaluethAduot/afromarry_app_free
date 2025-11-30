<?php
// Ensure clean output
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors, return JSON instead

// Start output buffering
while (ob_get_level()) {
    ob_end_clean();
}
ob_start();

// Set JSON header immediately
header('Content-Type: application/json');

try {
    require_once '../controllers/OrderController.php';
    
    $method = $_SERVER['REQUEST_METHOD'];
    $controller = new OrderController();
    
    // Parse URL to get ID if present
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $path_parts = explode('/', trim($path, '/'));
    $id = isset($path_parts[2]) ? $path_parts[2] : null;
    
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
                ob_end_clean();
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID required for update']);
            }
            break;
        default:
            ob_end_clean();
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    // Clear output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Return JSON error
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred: ' . $e->getMessage()
    ]);
} catch (Error $e) {
    // Clear output buffer
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Return JSON error for fatal errors
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
?>
