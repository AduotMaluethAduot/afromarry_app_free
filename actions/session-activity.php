<?php
/**
 * Session Activity Endpoint
 * Receives activity pings from JavaScript to keep session alive
 */
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

while (ob_get_level() > 0) {
    ob_end_clean();
}
ob_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

require_once '../config/database.php';
require_once '../config/customer_session.php';

// Only update if user is logged in
if (isLoggedIn() && !isAdmin()) {
    updateCustomerSessionActivity();
    
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    echo json_encode([
        'success' => true,
        'remaining' => getCustomerSessionTimeRemaining()
    ]);
} else {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Not authenticated'
    ]);
}
?>

