<?php
// Order Actions: Cancel Order, Request Refund
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

while (ob_get_level() > 0) {
    ob_end_clean();
}
ob_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Register shutdown function to ensure JSON response
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_CORE_ERROR)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'An error occurred. Please try again later.'
        ]);
    }
});

require_once '../config/database.php';
require_once '../helpers/csrf.php';

if (!isLoggedIn()) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required']);
    exit;
}

$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : (isset($_GET['order_id']) ? intval($_GET['order_id']) : null);

if (!$order_id) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Order ID required']);
    exit;
}

try {
    // Verify order belongs to user
    $query = "SELECT * FROM orders WHERE id = :order_id AND user_id = :user_id";
    $stmt = $db->prepare($query);
    $stmt->execute([':order_id' => $order_id, ':user_id' => $user['id']]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        throw new Exception('Order not found or access denied');
    }

    if ($action === 'cancel') {
        // Cancel order - only if pending or paid but not shipped
        if (!in_array($order['status'], ['pending', 'paid'])) {
            throw new Exception('Order cannot be cancelled. Current status: ' . $order['status']);
        }

        $reason = sanitize($_POST['reason'] ?? 'Customer requested cancellation');
        
        $db->beginTransaction();
        
        // Update order status
        $query = "UPDATE orders SET status = 'cancelled', notes = CONCAT(COALESCE(notes, ''), '\nCancelled: ', :reason) WHERE id = :order_id";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':order_id' => $order_id,
            ':reason' => $reason
        ]);

        // If order was paid, create refund request automatically
        if ($order['status'] === 'paid') {
            $refund_query = "INSERT INTO refunds (order_id, amount, currency, reason, status, created_at) 
                           VALUES (:order_id, :amount, :currency, :reason, 'pending', NOW())";
            $refund_stmt = $db->prepare($refund_query);
            $refund_stmt->execute([
                ':order_id' => $order_id,
                ':amount' => $order['total_amount'],
                ':currency' => $order['currency'] ?? 'GHS',
                ':reason' => 'Automatic refund request due to order cancellation: ' . $reason
            ]);
        }

        // Update invoice if exists
        $invoice_query = "UPDATE invoices SET status = 'cancelled', cancellation_reason = :reason, cancelled_at = NOW() 
                         WHERE order_id = :order_id";
        $invoice_stmt = $db->prepare($invoice_query);
        $invoice_stmt->execute([
            ':order_id' => $order_id,
            ':reason' => $reason
        ]);

        $db->commit();
        
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode([
            'success' => true,
            'message' => 'Order cancelled successfully' . ($order['status'] === 'paid' ? '. Refund request has been submitted automatically.' : '')
        ]);

    } elseif ($action === 'request_refund') {
        // Request refund
        $reason = sanitize($_POST['reason'] ?? 'Customer requested refund');
        $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : $order['total_amount'];
        
        // Validate amount
        if ($amount <= 0 || $amount > $order['total_amount']) {
            throw new Exception('Invalid refund amount');
        }

        // Check if refund already exists
        $check_query = "SELECT id FROM refunds WHERE order_id = :order_id";
        $check_stmt = $db->prepare($check_query);
        $check_stmt->execute([':order_id' => $order_id]);
        
        if ($check_stmt->fetch()) {
            throw new Exception('Refund request already exists for this order');
        }

        // Create refund request
        $refund_query = "INSERT INTO refunds (order_id, amount, currency, reason, status, created_at) 
                        VALUES (:order_id, :amount, :currency, :reason, 'pending', NOW())";
        $refund_stmt = $db->prepare($refund_query);
        $refund_stmt->execute([
            ':order_id' => $order_id,
            ':amount' => $amount,
            ':currency' => $order['currency'] ?? 'GHS',
            ':reason' => $reason
        ]);

        // Link refund to order
        $refund_id = $db->lastInsertId();
        $update_query = "UPDATE orders SET refund_id = :refund_id WHERE id = :order_id";
        $update_stmt = $db->prepare($update_query);
        $update_stmt->execute([
            ':refund_id' => $refund_id,
            ':order_id' => $order_id
        ]);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode([
            'success' => true,
            'message' => 'Refund request submitted successfully. Our team will review it shortly.',
            'refund_id' => $refund_id
        ]);

    } else {
        throw new Exception('Invalid action');
    }

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} catch (Error $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error occurred'
    ]);
}

function sanitize($string) {
    return htmlspecialchars(strip_tags(trim($string)), ENT_QUOTES, 'UTF-8');
}
?>

