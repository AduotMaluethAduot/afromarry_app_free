<?php
require_once '../config/database.php';
require_once '../helpers/csrf.php';

requireAdmin();
$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

// Handle order actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    checkCSRF();
    
    $action = $_POST['action'];
    $order_id = intval($_POST['order_id']);
    
    try {
        if ($action === 'update_status') {
            $new_status = sanitize($_POST['status']);
            $notes = sanitize($_POST['notes'] ?? '');
            
            // Get old values for logging
            $query = "SELECT * FROM orders WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $order_id]);
            $old_values = $stmt->fetch();
            
            $query = "UPDATE orders SET status = :status, notes = :notes WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([
                ':status' => $new_status,
                ':notes' => $notes,
                ':id' => $order_id
            ]);
            
            // Create notification for user
            $query = "INSERT INTO notifications (user_id, title, message, type) 
                     SELECT user_id, 'Order Status Updated', 
                            CONCAT('Your order #', :order_id, ' status has been updated to: ', :status), 'info'
                     FROM orders WHERE id = :order_id";
            $stmt = $db->prepare($query);
            $stmt->execute([
                ':order_id' => $order_id,
                ':status' => ucfirst($new_status)
            ]);
            
            logAdminAction('Order Status Updated', 'orders', $order_id, $old_values, [
                'status' => $new_status,
                'notes' => $notes
            ]);
            
            $success_message = "Order status updated successfully!";
            
        } elseif ($action === 'add_notes') {
            $notes = sanitize($_POST['notes']);
            
            $query = "UPDATE orders SET notes = :notes WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([
                ':notes' => $notes,
                ':id' => $order_id
            ]);
            
            logAdminAction('Order Notes Updated', 'orders', $order_id, null, ['notes' => $notes]);
            
            $success_message = "Order notes updated successfully!";
            
        } elseif ($action === 'process_refund') {
            // Get order details
            $query = "SELECT * FROM orders WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $order_id]);
            $order = $stmt->fetch();
            
            if (!$order) {
                throw new Exception('Order not found');
            }
            
            if ($order['status'] === 'cancelled') {
                throw new Exception('Order is already cancelled');
            }
            
            $refund_amount = floatval($_POST['refund_amount'] ?? $order['total_amount']);
            $refund_reason = sanitize($_POST['refund_reason'] ?? '');
            $refund_method = sanitize($_POST['refund_method'] ?? 'original_payment');
            $refund_reference = sanitize($_POST['refund_reference'] ?? '');
            
            // Validate refund amount
            if ($refund_amount <= 0 || $refund_amount > $order['total_amount']) {
                throw new Exception('Invalid refund amount');
            }
            
            $db->beginTransaction();
            
            try {
                // Create refund record
                $query = "INSERT INTO refunds (order_id, amount, currency, reason, status, refund_method, refund_reference, processed_by, processed_at)
                         VALUES (:order_id, :amount, :currency, :reason, 'approved', :refund_method, :refund_reference, :admin_id, NOW())";
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':order_id' => $order_id,
                    ':amount' => $refund_amount,
                    ':currency' => $order['currency'],
                    ':reason' => $refund_reason,
                    ':refund_method' => $refund_method,
                    ':refund_reference' => $refund_reference,
                    ':admin_id' => $user['id']
                ]);
                
                $refund_id = $db->lastInsertId();
                
                // Update order status to cancelled
                $query = "UPDATE orders SET status = 'cancelled', refund_id = :refund_id WHERE id = :order_id";
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':refund_id' => $refund_id,
                    ':order_id' => $order_id
                ]);
                
                // Update invoice if exists
                $query = "SELECT id FROM invoices WHERE order_id = :order_id LIMIT 1";
                $stmt = $db->prepare($query);
                $stmt->execute([':order_id' => $order_id]);
                $invoice = $stmt->fetch();
                
                if ($invoice) {
                    $query = "UPDATE invoices SET status = 'cancelled', cancellation_reason = :reason, cancelled_at = NOW(), cancelled_by = :admin_id 
                             WHERE id = :invoice_id";
                    $stmt = $db->prepare($query);
                    $stmt->execute([
                        ':reason' => 'Order refunded: ' . $refund_reason,
                        ':admin_id' => $user['id'],
                        ':invoice_id' => $invoice['id']
                    ]);
                }
                
                // Create notification for user
                $query = "INSERT INTO notifications (user_id, title, message, type) 
                         VALUES (:user_id, 'Order Refunded', 
                                CONCAT('Your order #', :order_id, ' has been refunded. Amount: ', :currency, ' ', :amount, '. Reason: ', :reason), 'info')";
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':user_id' => $order['user_id'],
                    ':order_id' => $order_id,
                    ':currency' => $order['currency'],
                    ':amount' => number_format($refund_amount, 2),
                    ':reason' => $refund_reason
                ]);
                
                logAdminAction('Order Refunded', 'orders', $order_id, $order, [
                    'refund_id' => $refund_id,
                    'refund_amount' => $refund_amount,
                    'refund_reason' => $refund_reason
                ]);
                
                $db->commit();
                $success_message = "Refund processed successfully! Refund ID: #{$refund_id}";
                
            } catch (Exception $e) {
                $db->rollBack();
                throw $e;
            }
        }
        
    } catch (Exception $e) {
        $error_message = "Error: " . $e->getMessage();
    }
}

// Get filter parameters
$status = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Build query
$where_conditions = [];
$params = [];

if ($status !== 'all') {
    $where_conditions[] = "o.status = :status";
    $params[':status'] = $status;
}

if (!empty($search)) {
    $where_conditions[] = "(u.full_name LIKE :search OR u.email LIKE :search OR o.id = :search_id)";
    $params[':search'] = "%$search%";
    $params[':search_id'] = $search;
}

if (!empty($date_from)) {
    $where_conditions[] = "DATE(o.created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = "DATE(o.created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get orders with refund information
$query = "SELECT o.*, u.full_name, u.email, u.phone,
                 COUNT(oi.id) as item_count,
                 SUM(oi.quantity * oi.price) as calculated_total,
                 r.id as refund_id, r.amount as refund_amount, r.status as refund_status, r.reason as refund_reason
          FROM orders o 
          JOIN users u ON o.user_id = u.id 
          LEFT JOIN order_items oi ON o.id = oi.order_id
          LEFT JOIN refunds r ON o.refund_id = r.id
          $where_clause
          GROUP BY o.id
          ORDER BY o.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Get statistics
$stats = [];
$query = "SELECT status, COUNT(*) as count FROM orders GROUP BY status";
$stmt = $db->prepare($query);
$stmt->execute();
$status_counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$stats['pending'] = $status_counts['pending'] ?? 0;
$stats['paid'] = $status_counts['paid'] ?? 0;
$stats['shipped'] = $status_counts['shipped'] ?? 0;
$stats['delivered'] = $status_counts['delivered'] ?? 0;
$stats['cancelled'] = $status_counts['cancelled'] ?? 0;
$stats['total'] = array_sum($status_counts);

$query = "SELECT SUM(total_amount) as revenue FROM orders WHERE status IN ('paid', 'shipped', 'delivered')";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['revenue'] = $stmt->fetch()['revenue'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Management - Admin</title>
    <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="nav-container">
            <div class="nav-logo">
                <a href="../index.php">
                    <i class="fas fa-heart"></i>
                    <span>AfroMarry Admin</span>
                </a>
            </div>
            <div class="nav-menu">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="users.php" class="nav-link">Users</a>
                <a href="orders.php" class="nav-link active">Orders</a>
                <a href="products.php" class="nav-link">Products</a>
                <a href="payments.php" class="nav-link">Payments</a>
                <a href="../auth/logout.php" class="nav-link">Logout</a>
            </div>
        </div>
    </nav>

    <div class="admin-container">
        <div class="admin-sidebar">
            <div class="admin-profile">
                <div class="profile-avatar">
                    <i class="fas fa-user-shield"></i>
                </div>
                <h3><?php echo $user['full_name']; ?></h3>
                <p><?php echo ucfirst($user['role']); ?></p>
            </div>
            
            <nav class="admin-nav">
                <a href="dashboard.php" class="nav-item">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="users.php" class="nav-item">
                    <i class="fas fa-users"></i>
                    Users Management
                </a>
                <a href="orders.php" class="nav-item active">
                    <i class="fas fa-shopping-bag"></i>
                    Orders Management
                </a>
                <a href="products.php" class="nav-item">
                    <i class="fas fa-box"></i>
                    Products Management
                </a>
                <a href="experts.php" class="nav-item">
                    <i class="fas fa-user-tie"></i>
                    Experts Management
                </a>
                <a href="payments.php" class="nav-item">
                    <i class="fas fa-credit-card"></i>
                    Payment Verification
                </a>
                <a href="invoices.php" class="nav-item">
                    <i class="fas fa-file-invoice"></i>
                    Invoices
                </a>
                <a href="reports.php" class="nav-item">
                    <i class="fas fa-chart-bar"></i>
                    Reports
                </a>
                <div class="nav-divider"></div>
                <a href="legal-documents.php" class="nav-item">
                    <i class="fas fa-file-contract"></i>
                    Legal Documents
                </a>
                <a href="settings.php" class="nav-item">
                    <i class="fas fa-cog"></i>
                    Settings
                </a>
            </nav>
        </div>

        <div class="admin-content">
            <div class="admin-header">
                <h1>Order Management</h1>
                <p>Manage customer orders and track fulfillment</p>
            </div>

            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $success_message; ?>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['pending']; ?></h3>
                        <p>Pending</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['paid']; ?></h3>
                        <p>Paid</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-shipping-fast"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['shipped']; ?></h3>
                        <p>Shipped</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-check-double"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['delivered']; ?></h3>
                        <p>Delivered</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo $stats['cancelled']; ?></h3>
                        <p>Cancelled</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-content">
                        <h3>₵ <?php echo number_format($stats['revenue']); ?></h3>
                        <p>Revenue</p>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filters-section">
                <form method="GET" class="filters-form">
                    <div class="filter-group">
                        <label for="status">Status:</label>
                        <select name="status" id="status">
                            <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="shipped" <?php echo $status === 'shipped' ? 'selected' : ''; ?>>Shipped</option>
                            <option value="delivered" <?php echo $status === 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                            <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">Search:</label>
                        <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Customer name, email, or order ID">
                    </div>
                    
                    <div class="filter-group">
                        <label for="date_from">From Date:</label>
                        <input type="date" name="date_from" id="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="date_to">To Date:</label>
                        <input type="date" name="date_to" id="date_to" value="<?php echo $date_to; ?>">
                    </div>
                    
                    <button type="submit" class="btn-primary">Filter</button>
                    <a href="orders.php" class="btn-secondary">Clear</a>
                </form>
            </div>

            <!-- Orders Table -->
            <div class="admin-section">
                <div class="table-container">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Amount</th>
                                <th>Items</th>
                                <th>Status</th>
                                <th>Payment</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>#<?php echo $order['id']; ?></td>
                                <td>
                                    <div>
                                        <strong><?php echo $order['full_name']; ?></strong>
                                        <br>
                                        <small><?php echo $order['email']; ?></small>
                                        <br>
                                        <small><?php echo $order['phone']; ?></small>
                                    </div>
                                </td>
                                <td>₵ <?php echo number_format($order['total_amount']); ?></td>
                                <td><?php echo $order['item_count']; ?> items</td>
                                <td>
                                    <span class="status <?php echo $order['status']; ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($order['payment_verified']): ?>
                                        <span class="payment-verified">Verified</span>
                                    <?php else: ?>
                                        <span class="payment-pending">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <button class="btn-small btn-primary" onclick="viewOrder(<?php echo $order['id']; ?>)">
                                        View
                                    </button>
                                    <button class="btn-small btn-secondary" onclick="updateStatus(<?php echo $order['id']; ?>, '<?php echo $order['status']; ?>')">
                                        Update
                                    </button>
                                    <?php if ($order['status'] !== 'cancelled' && $order['status'] !== 'delivered' && empty($order['refund_id'])): ?>
                                    <button class="btn-small btn-warning" onclick="processRefund(<?php echo $order['id']; ?>, <?php echo $order['total_amount']; ?>)">
                                        Refund
                                    </button>
                                    <?php elseif (!empty($order['refund_id'])): ?>
                                    <span class="refund-badge" title="Refunded: ₵<?php echo number_format($order['refund_amount'] ?? 0, 2); ?>">
                                        <i class="fas fa-money-bill-wave"></i> Refunded
                                    </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Details Modal -->
    <div id="orderModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Order Details</h3>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <div id="orderDetails" class="modal-body">
                <!-- Order details will be loaded here -->
            </div>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div id="statusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Update Order Status</h3>
                <span class="close" onclick="closeStatusModal()">&times;</span>
            </div>
            <form method="POST" id="statusForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="order_id" id="statusOrderId">
                
                <div class="form-group">
                    <label for="status">New Status:</label>
                    <select name="status" id="statusSelect" required>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="shipped">Shipped</option>
                        <option value="delivered">Delivered</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="notes">Notes (Optional):</label>
                    <textarea name="notes" id="statusNotes" rows="4" placeholder="Add any notes about this status change..."></textarea>
                </div>
                
                <div class="modal-actions">
                    <button type="submit" class="btn-primary">Update Status</button>
                    <button type="button" class="btn-secondary" onclick="closeStatusModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Refund Processing Modal -->
    <div id="refundModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Process Refund</h3>
                <span class="close" onclick="closeRefundModal()">&times;</span>
            </div>
            <form method="POST" id="refundForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="process_refund">
                <input type="hidden" name="order_id" id="refundOrderId">
                
                <div class="form-group">
                    <label for="refund_amount">Refund Amount (₵) *</label>
                    <input type="number" name="refund_amount" id="refund_amount" step="0.01" required>
                    <small>Maximum: <span id="max_refund_amount"></span></small>
                </div>
                
                <div class="form-group">
                    <label for="refund_reason">Refund Reason *</label>
                    <textarea name="refund_reason" id="refund_reason" rows="4" required placeholder="Enter the reason for this refund..."></textarea>
                </div>
                
                <div class="form-group">
                    <label for="refund_method">Refund Method *</label>
                    <select name="refund_method" id="refund_method" required>
                        <option value="original_payment">Original Payment Method</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="mobile_money">Mobile Money</option>
                        <option value="cash">Cash</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="refund_reference">Refund Reference (Optional)</label>
                    <input type="text" name="refund_reference" id="refund_reference" placeholder="Transaction reference or receipt number">
                </div>
                
                <div class="modal-actions">
                    <button type="submit" class="btn-primary">Process Refund</button>
                    <button type="button" class="btn-secondary" onclick="closeRefundModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        .admin-container {
            display: flex;
            min-height: 100vh;
            background: #f8fafc;
        }
        
        .admin-sidebar {
            width: 300px;
            background: white;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            padding: 2rem;
        }
        
        .admin-profile {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .profile-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            color: white;
            font-size: 2rem;
        }
        
        .admin-nav {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-radius: 10px;
            text-decoration: none;
            color: #6b7280;
            transition: all 0.3s ease;
        }
        
        .nav-item:hover,
        .nav-item.active {
            background: #f3f4f6;
            color: #dc2626;
        }
        
        .admin-content {
            flex: 1;
            padding: 2rem;
        }
        
        .admin-header {
            margin-bottom: 2rem;
        }
        
        .admin-header h1 {
            color: #1f2937;
            margin-bottom: 0.5rem;
        }
        
        .admin-header p {
            color: #6b7280;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .stat-content h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 0.25rem;
        }
        
        .stat-content p {
            color: #6b7280;
            font-size: 0.9rem;
        }
        
        .filters-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        
        .filters-form {
            display: flex;
            gap: 1rem;
            align-items: end;
            flex-wrap: wrap;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .filter-group label {
            font-weight: 600;
            color: #374151;
        }
        
        .filter-group input,
        .filter-group select {
            padding: 0.75rem;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        
        .admin-section {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        .admin-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .admin-table th,
        .admin-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .admin-table th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
        }
        
        .admin-table td {
            color: #6b7280;
        }
        
        .status {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status.pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .status.paid {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status.shipped {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .status.delivered {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status.cancelled {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .payment-verified {
            color: #10b981;
            font-weight: 600;
        }
        
        .payment-pending {
            color: #f59e0b;
            font-weight: 600;
        }
        
        .btn-small {
            padding: 0.5rem 1rem;
            border-radius: 5px;
            text-decoration: none;
            font-size: 0.8rem;
            font-weight: 600;
            margin-right: 0.5rem;
            border: none;
            cursor: pointer;
        }
        
        .btn-small.btn-primary {
            background: #3b82f6;
            color: white;
        }
        
        .btn-small.btn-secondary {
            background: #6b7280;
            color: white;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 15px;
            width: 90%;
            max-width: 800px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .modal-header h3 {
            color: #1f2937;
            margin: 0;
        }
        
        .close {
            color: #6b7280;
            font-size: 2rem;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover {
            color: #374151;
        }
        
        .modal-body {
            padding: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            color: #374151;
            margin-bottom: 0.5rem;
        }
        
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 1rem;
        }
        
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #3b82f6;
        }
        
        .modal-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            padding: 1.5rem;
            border-top: 1px solid #e5e7eb;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #8B5CF6, #EC4899);
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 92, 246, 0.3);
        }
        
        .btn-secondary {
            background: #6b7280;
            color: white;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-secondary:hover {
            background: #4b5563;
        }
        
        .btn-warning {
            background: #f59e0b;
            color: white;
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn-warning:hover {
            background: #d97706;
        }
        
        .refund-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: #fef3c7;
            color: #92400e;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .form-group input[type="number"],
        .form-group input[type="text"] {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 1rem;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #3b82f6;
        }
        
        .form-group small {
            display: block;
            color: #6b7280;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        
        @media (max-width: 768px) {
            .admin-container {
                flex-direction: column;
            }
            
            .admin-sidebar {
                width: 100%;
            }
            
            .filters-form {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>

    <script>
        function viewOrder(orderId) {
            // In a real implementation, you would fetch order details via AJAX
            document.getElementById('orderDetails').innerHTML = `
                <div class="order-details">
                    <h4>Order #${orderId}</h4>
                    <p>Order details would be loaded here via AJAX in a real implementation.</p>
                </div>
            `;
            document.getElementById('orderModal').style.display = 'block';
        }
        
        function updateStatus(orderId, currentStatus) {
            document.getElementById('statusOrderId').value = orderId;
            document.getElementById('statusSelect').value = currentStatus;
            document.getElementById('statusModal').style.display = 'block';
        }
        
        function closeModal() {
            document.getElementById('orderModal').style.display = 'none';
        }
        
        function closeStatusModal() {
            document.getElementById('statusModal').style.display = 'none';
        }
        
        function processRefund(orderId, totalAmount) {
            document.getElementById('refundOrderId').value = orderId;
            document.getElementById('refund_amount').value = totalAmount;
            document.getElementById('refund_amount').max = totalAmount;
            document.getElementById('max_refund_amount').textContent = '₵' + totalAmount.toLocaleString();
            document.getElementById('refundModal').style.display = 'block';
        }
        
        function closeRefundModal() {
            document.getElementById('refundModal').style.display = 'none';
            document.getElementById('refundForm').reset();
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const orderModal = document.getElementById('orderModal');
            const statusModal = document.getElementById('statusModal');
            const refundModal = document.getElementById('refundModal');
            if (event.target === orderModal) {
                closeModal();
            }
            if (event.target === statusModal) {
                closeStatusModal();
            }
            if (event.target === refundModal) {
                closeRefundModal();
            }
        }
    </script>
</body>
</html>
