<?php
require_once '../config/database.php';
require_once '../config/paths.php';
require_once '../helpers/invoice.php';
require_once '../helpers/email.php';

// This page handles payment verification redirects from payment gateways
requireAuth();
$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

// Get order ID from URL (for Paystack redirect)
$order_id = $_GET['order_id'] ?? null;
$reference = $_GET['reference'] ?? $_GET['trxref'] ?? null;
$status = $_GET['status'] ?? null;

// If we have a reference from Paystack, verify the transaction
if ($reference && !$order_id) {
    try {
        // Find order by reference
        $query = "SELECT id FROM orders WHERE payment_reference = :reference AND user_id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':reference' => $reference, ':user_id' => $user['id']]);
        $order_result = $stmt->fetch();
        
        if ($order_result) {
            $order_id = $order_result['id'];
        }
    } catch (Exception $e) {
        error_log("Error finding order by reference: " . $e->getMessage());
    }
}

// Verify Paystack transaction if reference is provided
if ($reference && ($status === 'success' || !$status)) {
    // Call verification endpoint to ensure order is marked as paid
    $verify_data = ['reference' => $reference];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, base_url('actions/paystack-verify-transaction.php'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($verify_data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $verify_response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $verify_result = json_decode($verify_response, true);
    
    if ($verify_result && $verify_result['success'] && isset($verify_result['order_id'])) {
        $order_id = $verify_result['order_id'];
    } else {
        error_log("Payment verification failed in payment-verification.php: " . json_encode($verify_result));
    }
}

if (!$order_id) {
    redirect(page_url('dashboard.php'));
}

// Get order details
$query = "SELECT o.*, u.email, u.full_name 
         FROM orders o 
         JOIN users u ON o.user_id = u.id 
         WHERE o.id = :order_id AND o.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->execute([':order_id' => $order_id, ':user_id' => $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    redirect(page_url('dashboard.php'));
}

// Get order items
$query = "SELECT oi.*, p.name, p.price, p.image, p.is_digital, dp.id as digital_product_id
         FROM order_items oi 
         JOIN products p ON oi.product_id = p.id 
         LEFT JOIN digital_products dp ON p.digital_product_id = dp.id
         WHERE oi.order_id = :order_id";
$stmt = $db->prepare($query);
$stmt->execute([':order_id' => $order_id]);
$order_items = $stmt->fetchAll();

// Get invoice
$query = "SELECT * FROM invoices WHERE order_id = :order_id LIMIT 1";
$stmt = $db->prepare($query);
$stmt->execute([':order_id' => $order_id]);
$invoice = $stmt->fetch();

// Get digital product downloads
$digital_downloads = [];
if ($order['status'] === 'paid') {
    $query = "SELECT d.*, dp.file_path, p.name as product_name
             FROM digital_product_downloads d
             JOIN digital_products dp ON d.digital_product_id = dp.id
             JOIN products p ON dp.product_id = p.id
             WHERE d.order_id = :order_id AND d.user_id = :user_id
             AND (d.expires_at IS NULL OR d.expires_at > NOW())";
    $stmt = $db->prepare($query);
    $stmt->execute([':order_id' => $order_id, ':user_id' => $user['id']]);
    $digital_downloads = $stmt->fetchAll();
}

// Calculate totals
$subtotal = 0;
foreach ($order_items as $item) {
    $subtotal += $item['price'] * $item['quantity'];
}
$shipping = 2000;
$tax = $subtotal * 0.05;
$total = $subtotal + $shipping + $tax;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Verification - AfroMarry</title>
    <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <a href="<?php echo base_url('index.php'); ?>">
                    <i class="fas fa-heart"></i>
                    <span>AfroMarry</span>
                </a>
            </div>
            <div class="nav-menu">
                <a href="<?php echo page_url('dashboard.php'); ?>" class="nav-link">Dashboard</a>
                <a href="<?php echo page_url('orders.php'); ?>" class="nav-link">My Orders</a>
                <a href="<?php echo auth_url('logout.php'); ?>" class="nav-link">Logout</a>
            </div>
        </div>
    </nav>

    <div class="payment-verification-container" style="max-width: 900px; margin: 2rem auto; padding: 0 1rem;">
        <?php if ($order['status'] === 'paid' && $order['payment_verified']): ?>
            <!-- Payment Successful -->
            <div class="success-content" style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1); text-align: center; margin-bottom: 2rem;">
                <div class="success-icon" style="font-size: 4rem; color: #10B981; margin-bottom: 1rem;">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h1 style="color: #1f2937; margin-bottom: 0.5rem;">Payment Successful!</h1>
                <p style="color: #6b7280; margin-bottom: 2rem;">Your payment has been verified and your order is being processed.</p>
            </div>
            
            <!-- Order Details -->
            <div class="order-details-card" style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1); margin-bottom: 2rem;">
                <h2 style="color: #1f2937; margin-bottom: 1.5rem; border-bottom: 2px solid #e5e7eb; padding-bottom: 1rem;">Order Details</h2>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                    <div>
                        <strong style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Order ID</strong>
                        <span style="color: #1f2937; font-weight: 600;">#<?php echo $order['id']; ?></span>
                    </div>
                    <div>
                        <strong style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Order Reference</strong>
                        <span style="color: #1f2937; font-weight: 600;"><?php echo $order['payment_reference'] ?? 'N/A'; ?></span>
                    </div>
                    <div>
                        <strong style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Total Amount</strong>
                        <span style="color: #1f2937; font-weight: 600; font-size: 1.2em;">₵ <?php echo number_format($order['total_amount'], 2); ?></span>
                    </div>
                    <div>
                        <strong style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Payment Status</strong>
                        <span style="background: #d1fae5; color: #065f46; padding: 0.25rem 0.75rem; border-radius: 5px; font-weight: 600; display: inline-block;">Paid</span>
                    </div>
                </div>
                
                <!-- Order Items -->
                <h3 style="color: #1f2937; margin-bottom: 1rem; margin-top: 2rem;">Order Items</h3>
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="background: #f3f4f6;">
                                <th style="padding: 1rem; text-align: left; border-bottom: 2px solid #e5e7eb;">Product</th>
                                <th style="padding: 1rem; text-align: center; border-bottom: 2px solid #e5e7eb;">Quantity</th>
                                <th style="padding: 1rem; text-align: right; border-bottom: 2px solid #e5e7eb;">Price</th>
                                <th style="padding: 1rem; text-align: right; border-bottom: 2px solid #e5e7eb;">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($order_items as $item): ?>
                            <tr>
                                <td style="padding: 1rem; border-bottom: 1px solid #e5e7eb;">
                                    <div style="display: flex; align-items: center; gap: 1rem;">
                                        <?php if (!empty($item['image'])): ?>
                                        <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" style="width: 60px; height: 60px; object-fit: cover; border-radius: 5px;">
                                        <?php endif; ?>
                                        <div>
                                            <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                            <?php if ($item['is_digital']): ?>
                                            <span style="background: #dbeafe; color: #1e40af; padding: 0.125rem 0.5rem; border-radius: 3px; font-size: 0.75rem; margin-left: 0.5rem;">Digital</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td style="padding: 1rem; text-align: center; border-bottom: 1px solid #e5e7eb;"><?php echo $item['quantity']; ?></td>
                                <td style="padding: 1rem; text-align: right; border-bottom: 1px solid #e5e7eb;">₵ <?php echo number_format($item['price'], 2); ?></td>
                                <td style="padding: 1rem; text-align: right; border-bottom: 1px solid #e5e7eb; font-weight: 600;">₵ <?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" style="padding: 1rem; text-align: right; font-weight: 600; border-top: 2px solid #e5e7eb;">Subtotal:</td>
                                <td style="padding: 1rem; text-align: right; font-weight: 600; border-top: 2px solid #e5e7eb;">₵ <?php echo number_format($subtotal, 2); ?></td>
                            </tr>
                            <tr>
                                <td colspan="3" style="padding: 1rem; text-align: right;">Shipping:</td>
                                <td style="padding: 1rem; text-align: right;">$ <?php echo number_format($shipping, 2); ?></td>
                            </tr>
                            <tr>
                                <td colspan="3" style="padding: 1rem; text-align: right;">Tax:</td>
                                <td style="padding: 1rem; text-align: right;">$ <?php echo number_format($tax, 2); ?></td>
                            </tr>
                            <tr style="background: #f3f4f6;">
                                <td colspan="3" style="padding: 1rem; text-align: right; font-weight: 600; font-size: 1.1em; border-top: 2px solid #e5e7eb;">Total:</td>
                                <td style="padding: 1rem; text-align: right; font-weight: 600; font-size: 1.1em; border-top: 2px solid #e5e7eb;">₵ <?php echo number_format($total, 2); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            
            <!-- Digital Downloads -->
            <?php if (!empty($digital_downloads)): ?>
            <div class="digital-downloads-card" style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1); margin-bottom: 2rem;">
                <h2 style="color: #1f2937; margin-bottom: 1.5rem; border-bottom: 2px solid #e5e7eb; padding-bottom: 1rem;">
                    <i class="fas fa-download"></i> Digital Downloads
                </h2>
                <p style="color: #6b7280; margin-bottom: 1.5rem;">Your digital products are ready for download:</p>
                <div style="display: grid; gap: 1rem;">
                    <?php foreach ($digital_downloads as $download): ?>
                    <div style="background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 10px; padding: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <strong style="color: #1e40af; display: block; margin-bottom: 0.5rem;"><?php echo htmlspecialchars($download['product_name']); ?></strong>
                            <small style="color: #6b7280;">Downloads remaining: <?php echo max(0, 5 - $download['download_count']); ?>/5</small>
                        </div>
                        <a href="<?php echo base_url('actions/download.php?token=' . $download['download_token']); ?>" 
                           class="btn-primary" 
                           style="background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; padding: 0.75rem 1.5rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-download"></i> Download
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Invoice -->
            <?php if ($invoice): ?>
            <div class="invoice-card" style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1); margin-bottom: 2rem;">
                <h2 style="color: #1f2937; margin-bottom: 1.5rem; border-bottom: 2px solid #e5e7eb; padding-bottom: 1rem;">
                    <i class="fas fa-file-invoice"></i> Invoice
                </h2>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <div>
                        <strong style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Invoice Number</strong>
                        <span style="color: #1f2937; font-weight: 600; font-size: 1.1em;"><?php echo htmlspecialchars($invoice['invoice_number']); ?></span>
                    </div>
                    <div>
                        <strong style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Status</strong>
                        <span style="background: #d1fae5; color: #065f46; padding: 0.25rem 0.75rem; border-radius: 5px; font-weight: 600;"><?php echo ucfirst($invoice['status']); ?></span>
                    </div>
                </div>
                <a href="<?php echo base_url('pages/invoice.php?id=' . $invoice['id']); ?>" 
                   class="btn-secondary" 
                   style="background: #6b7280; color: white; padding: 0.75rem 1.5rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-file-pdf"></i> View/Download Invoice
                </a>
            </div>
            <?php endif; ?>
            
            <!-- Actions -->
            <div class="success-actions" style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; margin-top: 2rem;">
                <a href="<?php echo page_url('order-success.php?order_id=' . $order_id); ?>" class="btn-primary" style="background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; padding: 1rem 2rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-shopping-bag"></i> View Order Details
                </a>
                <a href="<?php echo page_url('orders.php'); ?>" class="btn-secondary" style="background: #6b7280; color: white; padding: 1rem 2rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-list"></i> My Orders
                </a>
                <a href="<?php echo base_url('index.php'); ?>" class="btn-secondary" style="background: #6b7280; color: white; padding: 1rem 2rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-home"></i> Continue Shopping
                </a>
            </div>
            
        <?php else: ?>
            <!-- Payment Pending -->
            <div class="pending-content" style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1); text-align: center;">
                <div style="font-size: 4rem; color: #F59E0B; margin-bottom: 1rem;">
                    <i class="fas fa-clock"></i>
                </div>
                <h1 style="color: #1f2937; margin-bottom: 0.5rem;">Payment Verification Pending</h1>
                <p style="color: #6b7280; margin-bottom: 2rem;">Your payment is being verified. You'll receive a confirmation email once it's processed.</p>
                
                <div style="background: #f3f4f6; border-radius: 10px; padding: 1.5rem; margin-bottom: 2rem; text-align: left;">
                    <h3 style="color: #1f2937; margin-bottom: 1rem;">Order Information</h3>
                    <div style="display: grid; gap: 0.5rem;">
                        <div style="display: flex; justify-content: space-between;">
                            <strong style="color: #6b7280;">Order ID:</strong>
                            <span style="color: #1f2937; font-weight: 600;">#<?php echo $order['id']; ?></span>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <strong style="color: #6b7280;">Total Amount:</strong>
                            <span style="color: #1f2937; font-weight: 600;">₵ <?php echo number_format($order['total_amount'], 2); ?></span>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <strong style="color: #6b7280;">Status:</strong>
                            <span style="background: #FEF3C7; color: #92400E; padding: 0.25rem 0.75rem; border-radius: 5px; font-weight: 600;">Pending</span>
                        </div>
                    </div>
                </div>
                
                <div class="actions" style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
                    <a href="<?php echo page_url('orders.php'); ?>" class="btn-primary" style="background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; padding: 1rem 2rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                        <i class="fas fa-list"></i> View My Orders
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
