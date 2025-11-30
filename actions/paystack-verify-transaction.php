<?php
require_once '../config/database.php';
require_once '../config/payment_config.php';
require_once '../helpers/invoice.php';
require_once '../helpers/email.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['reference'])) {
        throw new Exception('Transaction reference is required');
    }
    
    $reference = $data['reference'];
    
    // Verify transaction with Paystack API
    $curl = curl_init();
    
    curl_setopt_array($curl, array(
        CURLOPT_URL => PAYSTACK_VERIFY_ENDPOINT . $reference,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => "",
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => "GET",
        CURLOPT_HTTPHEADER => array(
            "Authorization: Bearer " . PAYSTACK_SECRET_KEY,
            "Cache-Control: no-cache",
        ),
    ));
    
    $response = curl_exec($curl);
    $err = curl_error($curl);
    curl_close($curl);
    
    if ($err) {
        throw new Exception("cURL Error: " . $err);
    }
    
    $transaction = json_decode($response, true);
    
    if (!$transaction['status']) {
        throw new Exception('Transaction verification failed: ' . $transaction['message']);
    }
    
    $transactionData = $transaction['data'];
    
    // Check if transaction was successful
    if ($transactionData['status'] !== 'success') {
        throw new Exception('Transaction was not successful');
    }
    
    // Get order details before updating - try multiple lookup methods
    $query = "SELECT o.*, u.email, u.full_name 
             FROM orders o 
             JOIN users u ON o.user_id = u.id 
             WHERE o.payment_reference = :reference 
             OR o.payment_reference LIKE :reference_pattern
             ORDER BY o.created_at DESC LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->execute([
        ':reference' => $reference,
        ':reference_pattern' => '%' . $reference . '%'
    ]);
    $order = $stmt->fetch();
    
    // If still not found, try finding by order ID if reference contains it
    if (!$order && preg_match('/order[_-]?(\d+)/i', $reference, $matches)) {
        $order_id = $matches[1];
        $query = "SELECT o.*, u.email, u.full_name 
                 FROM orders o 
                 JOIN users u ON o.user_id = u.id 
                 WHERE o.id = :order_id LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([':order_id' => $order_id]);
        $order = $stmt->fetch();
    }
    
    if (!$order) {
        error_log("Payment verification failed: Order not found for reference: " . $reference);
        throw new Exception('Order not found for this transaction reference: ' . $reference);
    }
    
    // Check if order is already paid
    if ($order['status'] === 'paid' && $order['payment_verified']) {
        echo json_encode([
            'success' => true,
            'message' => 'Transaction already verified',
            'order_id' => $order['id']
        ]);
        exit;
    }
    
    // Start transaction
    $db->beginTransaction();
    
    try {
        // Update order status to paid and mark as verified
        $query = "UPDATE orders 
                 SET status = 'paid', 
                     payment_verified = TRUE, 
                     payment_reference = :reference, 
                     payment_method = COALESCE(payment_method, 'paystack'),
                     updated_at = NOW() 
                 WHERE id = :order_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':reference' => $reference, ':order_id' => $order['id']]);
        
        // Verify the update was successful
        if ($stmt->rowCount() === 0) {
            throw new Exception('Failed to update order status');
        }
        
        error_log("Payment verified: Order #{$order['id']} status updated to paid with reference: {$reference}");
        
        // Get order items for digital products
        $query = "SELECT oi.*, p.name, p.is_digital, dp.id as digital_product_id, dp.file_path
                 FROM order_items oi
                 JOIN products p ON oi.product_id = p.id
                 LEFT JOIN digital_products dp ON p.digital_product_id = dp.id
                 WHERE oi.order_id = :order_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':order_id' => $order['id']]);
        $order_items = $stmt->fetchAll();
        
        // Process digital product delivery
        $digital_products = [];
        foreach ($order_items as $item) {
            if ($item['is_digital'] && $item['digital_product_id']) {
                // Check if download record already exists
                $query = "SELECT * FROM digital_product_downloads 
                         WHERE order_id = :order_id AND digital_product_id = :digital_product_id";
                $checkStmt = $db->prepare($query);
                $checkStmt->execute([
                    ':order_id' => $order['id'],
                    ':digital_product_id' => $item['digital_product_id']
                ]);
                
                if (!$checkStmt->fetch()) {
                    // Create download token if it doesn't exist
                    $download_token = bin2hex(random_bytes(32));
                    $expires_at = date('Y-m-d H:i:s', strtotime('+30 days'));
                    
                    $query = "INSERT INTO digital_product_downloads 
                             (order_id, digital_product_id, user_id, download_token, expires_at) 
                             VALUES (:order_id, :digital_product_id, :user_id, :download_token, :expires_at)";
                    $insertStmt = $db->prepare($query);
                    $insertStmt->execute([
                        ':order_id' => $order['id'],
                        ':digital_product_id' => $item['digital_product_id'],
                        ':user_id' => $order['user_id'],
                        ':download_token' => $download_token,
                        ':expires_at' => $expires_at
                    ]);
                }
                
                // Get download token for email
                $query = "SELECT download_token FROM digital_product_downloads 
                         WHERE order_id = :order_id AND digital_product_id = :digital_product_id LIMIT 1";
                $tokenStmt = $db->prepare($query);
                $tokenStmt->execute([
                    ':order_id' => $order['id'],
                    ':digital_product_id' => $item['digital_product_id']
                ]);
                $download = $tokenStmt->fetch();
                
                if ($download) {
                    $download_url = base_url("actions/download.php?token=" . $download['download_token']);
                    $digital_products[] = [
                        'name' => $item['name'],
                        'download_url' => $download_url
                    ];
                }
            }
        }
        
        // Generate invoice if it doesn't exist
        $invoice = generateInvoice($order['id']);
        
        // Update invoice status to paid if invoice exists
        if ($invoice) {
            $updateResult = updateInvoiceStatus($invoice['id'], 'paid');
            if ($updateResult) {
                error_log("Invoice #{$invoice['invoice_number']} status updated to paid for order #{$order['id']}");
            } else {
                error_log("Warning: Failed to update invoice status for order #{$order['id']}");
            }
        } else {
            error_log("Warning: Invoice generation failed or returned null for order #{$order['id']}");
            // Try to generate invoice again with error handling
            try {
                $invoice = generateInvoice($order['id']);
                if ($invoice) {
                    updateInvoiceStatus($invoice['id'], 'paid');
                }
            } catch (Exception $invError) {
                error_log("Error generating invoice for order #{$order['id']}: " . $invError->getMessage());
            }
        }
        
        // Commit transaction
        $db->commit();
        
        // Send email notifications (outside transaction)
        try {
            // Get order items for email
            $query = "SELECT oi.*, p.name, p.price 
                     FROM order_items oi 
                     JOIN products p ON oi.product_id = p.id 
                     WHERE oi.order_id = :order_id";
            $stmt = $db->prepare($query);
            $stmt->execute([':order_id' => $order['id']]);
            $items = $stmt->fetchAll();
            
            // Calculate totals for email
            $subtotal = 0;
            $formatted_items = [];
            foreach ($items as $item) {
                $item_total = $item['price'] * $item['quantity'];
                $subtotal += $item_total;
                $formatted_items[] = [
                    'name' => $item['name'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'total' => $item_total
                ];
            }
            
            $shipping = 2000;
            $tax = $subtotal * 0.05;
            $total = $subtotal + $shipping + $tax;
            
            // Prepare order data for email
            $order_data = [
                'user_name' => $order['full_name'],
                'order_reference' => $reference,
                'items' => $formatted_items,
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'tax' => $tax,
                'total' => $total,
                'payment_status' => 'Paid',
                'digital_products' => $digital_products
            ];
            
            // Send order receipt email
            sendOrderReceiptEmail($order['id'], $order['email'], $order_data);
            
            // Send payment confirmation
            sendPaymentConfirmationEmail($order['email'], [
                'user_name' => $order['full_name'],
                'order_id' => $order['id'],
                'amount' => $order['total_amount'],
                'payment_method' => 'Paystack',
                'reference' => $reference,
                'date' => date('Y-m-d H:i:s')
            ]);
            
        } catch (Exception $emailError) {
            // Log email error but don't fail the transaction
            error_log("Email sending error: " . $emailError->getMessage());
        }
        
        // Create notification for user
        $notificationQuery = "INSERT INTO notifications (user_id, title, message, type) 
                             VALUES (:user_id, 'Payment Successful', 'Your payment has been verified and your order is being processed.', 'success')";
        $notificationStmt = $db->prepare($notificationQuery);
        $notificationStmt->execute([':user_id' => $order['user_id']]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Transaction verified successfully',
            'order_id' => $order['id'],
            'data' => $transactionData
        ]);
        
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>