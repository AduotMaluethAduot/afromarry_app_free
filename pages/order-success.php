<?php
require_once '../config/database.php';
require_once '../config/paths.php';
require_once '../helpers/invoice.php';

requireAuth();
$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

// Get order ID from URL
$order_id = $_GET['order_id'] ?? null;

if (!$order_id) {
    redirect('dashboard.php');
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
    redirect('dashboard.php');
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

// Get digital product downloads if order is paid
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
    <title>Order Success - AfroMarry</title>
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

    <div class="order-success-container" style="max-width: 900px; margin: 2rem auto; padding: 0 1rem;">
        <div class="success-content" style="background: white; border-radius: 15px; padding: 2rem; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1); text-align: center; margin-bottom: 2rem;">
            <div class="success-icon" style="font-size: 4rem; color: #10B981; margin-bottom: 1rem;">
                <i class="fas fa-check-circle"></i>
            </div>
            <h1 style="color: #1f2937; margin-bottom: 0.5rem;">Order Placed Successfully!</h1>
            <p style="color: #6b7280; margin-bottom: 2rem;">Thank you for your purchase. Your order has been placed successfully.</p>
            
            <div class="order-details" style="background: #f8fafc; border-radius: 10px; padding: 1.5rem; margin-bottom: 2rem; text-align: left;">
                <h3 style="color: #1f2937; margin-bottom: 1rem; text-align: center; border-bottom: 2px solid #e5e7eb; padding-bottom: 1rem;">Order Summary</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                    <div class="detail-item">
                        <span style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Order ID:</span>
                        <span style="color: #1f2937; font-weight: 600;">#<?php echo $order['id']; ?></span>
                    </div>
                    <div class="detail-item">
                        <span style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Order Reference:</span>
                        <span style="color: #1f2937; font-weight: 600;"><?php echo $order['payment_reference'] ?? ('AFM' . str_pad($order['id'], 6, '0', STR_PAD_LEFT)); ?></span>
                    </div>
                    <div class="detail-item">
                        <span style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Total Amount:</span>
                        <span style="color: #1f2937; font-weight: 600; font-size: 1.2em;">₵ <?php echo number_format($order['total_amount'], 2); ?></span>
                    </div>
                    <div class="detail-item">
                        <span style="color: #6b7280; display: block; margin-bottom: 0.5rem;">Payment Status:</span>
                        <span class="status paid" style="background: #d1fae5; color: #065f46; padding: 0.25rem 0.75rem; border-radius: 5px; font-weight: 600; display: inline-block;">
                            <?php echo ucfirst($order['status']); ?>
                        </span>
                    </div>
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
            
            <div class="success-actions" style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; margin-top: 2rem;">
                <a href="<?php echo page_url('orders.php'); ?>" class="btn-primary" style="background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; padding: 1rem 2rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-shopping-bag"></i>
                    View My Orders
                </a>
                <a href="<?php echo base_url('index.php'); ?>" class="btn-secondary" style="background: #6b7280; color: white; padding: 1rem 2rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-home"></i>
                    Continue Shopping
                </a>
            </div>
        </div>
    </div>

    <style>
        .order-success-container {
            max-width: 600px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .success-content {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        
        .success-icon {
            font-size: 4rem;
            color: #10B981;
            margin-bottom: 1rem;
        }
        
        .success-content h1 {
            color: #1f2937;
            margin-bottom: 0.5rem;
        }
        
        .success-content p {
            color: #6b7280;
            margin-bottom: 2rem;
        }
        
        .order-details {
            background: #f8fafc;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            text-align: left;
        }
        
        .order-details h3 {
            color: #1f2937;
            margin-bottom: 1rem;
            text-align: center;
        }
        
        .detail-item {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .detail-item:last-child {
            border-bottom: none;
        }
        
        .detail-item span:first-child {
            color: #6b7280;
        }
        
        .detail-item span:last-child {
            font-weight: 600;
            color: #1f2937;
        }
        
        .status {
            padding: 0.25rem 0.5rem;
            border-radius: 5px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status.paid {
            background: #d1fae5;
            color: #065f46;
        }
        
        .success-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .btn-primary, .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 1rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #8B5CF6, #EC4899);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.3);
        }
        
        .btn-secondary {
            background: #6b7280;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #4b5563;
        }
        
        @media (max-width: 768px) {
            .order-success-container {
                margin: 1rem;
            }
            
            .success-content {
                padding: 1rem;
            }
            
            .success-actions {
                flex-direction: column;
            }
        }
    </style>
</body>
</html>