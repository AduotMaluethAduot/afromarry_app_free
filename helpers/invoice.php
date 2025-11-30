<?php
/**
 * Invoice Generation Helper
 * 
 * Generates invoices for orders and handles invoice management
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/email.php';

/**
 * Generate invoice for an order
 */
function generateInvoice($order_id) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        // Get order details
        $query = "SELECT o.*, u.full_name, u.email, u.phone 
                 FROM orders o 
                 JOIN users u ON o.user_id = u.id 
                 WHERE o.id = :order_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':order_id' => $order_id]);
        $order = $stmt->fetch();
        
        if (!$order) {
            error_log("Invoice generation failed: Order #{$order_id} not found");
            throw new Exception("Order not found");
        }
        
        // Check if invoice already exists
        $query = "SELECT * FROM invoices WHERE order_id = :order_id LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute([':order_id' => $order_id]);
        $existing_invoice = $stmt->fetch();
        
        if ($existing_invoice) {
            error_log("Invoice already exists for order #{$order_id}: Invoice #{$existing_invoice['id']}");
            // Update invoice status if order is paid
            if ($order['status'] === 'paid' && $existing_invoice['status'] !== 'paid') {
                updateInvoiceStatus($existing_invoice['id'], 'paid');
            }
            return $existing_invoice;
        }
        
        // Get order items
        $query = "SELECT oi.*, p.name as product_name 
                 FROM order_items oi 
                 JOIN products p ON oi.product_id = p.id 
                 WHERE oi.order_id = :order_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':order_id' => $order_id]);
        $items = $stmt->fetchAll();
        
        // Calculate totals
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }
        
        // Calculate tax (5% of subtotal)
        $tax_rate = 0.05;
        $tax_amount = $subtotal * $tax_rate;
        
        // Calculate total
        $total_amount = $subtotal + $tax_amount;
        
        // Generate invoice number
        $invoice_number = generateInvoiceNumber();
        
        // Create invoice record
        $query = "INSERT INTO invoices (order_id, invoice_number, total_amount, tax_amount, status, due_date) 
                 VALUES (:order_id, :invoice_number, :total_amount, :tax_amount, :status, :due_date)";
        
        $due_date = date('Y-m-d', strtotime('+30 days'));
        $status = ($order['status'] === 'paid') ? 'paid' : 'sent';
        
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':order_id' => $order_id,
            ':invoice_number' => $invoice_number,
            ':total_amount' => $total_amount,
            ':tax_amount' => $tax_amount,
            ':status' => $status,
            ':due_date' => $due_date
        ]);
        
        $invoice_id = $db->lastInsertId();
        
        // Get the created invoice
        $query = "SELECT * FROM invoices WHERE id = :invoice_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':invoice_id' => $invoice_id]);
        $invoice = $stmt->fetch();
        
        return $invoice;
        
    } catch (Exception $e) {
        error_log("Error generating invoice: " . $e->getMessage());
        return null;
    }
}

/**
 * Generate invoice number
 */
function generateInvoiceNumber() {
    $year = date('Y');
    $month = date('m');
    
    $database = new Database();
    $db = $database->getConnection();
    
    // Get count of invoices this month
    $query = "SELECT COUNT(*) as count FROM invoices WHERE invoice_number LIKE :pattern";
    $pattern = "INV-{$year}{$month}%";
    $stmt = $db->prepare($query);
    $stmt->execute([':pattern' => $pattern]);
    $result = $stmt->fetch();
    
    $count = ($result['count'] ?? 0) + 1;
    $number = str_pad($count, 4, '0', STR_PAD_LEFT);
    
    return "INV-{$year}{$month}{$number}";
}

/**
 * Get invoice details for display/email
 */
function getInvoiceDetails($invoice_id) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        // Get invoice
        $query = "SELECT i.*, o.*, u.id as user_id, u.full_name, u.email, u.phone 
                 FROM invoices i 
                 JOIN orders o ON i.order_id = o.id 
                 JOIN users u ON o.user_id = u.id 
                 WHERE i.id = :invoice_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':invoice_id' => $invoice_id]);
        $invoice = $stmt->fetch();
        
        if (!$invoice) {
            return null;
        }
        
        // Get order items
        $query = "SELECT oi.*, p.name as product_name, p.description 
                 FROM order_items oi 
                 JOIN products p ON oi.product_id = p.id 
                 WHERE oi.order_id = :order_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':order_id' => $invoice['order_id']]);
        $items = $stmt->fetchAll();
        
        // Format items for display
        $formatted_items = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $item_total = $item['price'] * $item['quantity'];
            $subtotal += $item_total;
            
            $formatted_items[] = [
                'name' => $item['product_name'],
                'description' => $item['description'] ?? '',
                'quantity' => $item['quantity'],
                'price' => $item['price'],
                'total' => $item_total
            ];
        }
        
        return [
            'invoice' => $invoice,
            'items' => $formatted_items,
            'subtotal' => $subtotal,
            'tax' => $invoice['tax_amount'],
            'discount' => $invoice['discount_amount'] ?? 0,
            'total' => $invoice['total_amount'],
            'user_id' => $invoice['user_id'],
            'user_name' => $invoice['full_name'],
            'user_email' => $invoice['email'],
            'user_phone' => $invoice['phone']
        ];
        
    } catch (Exception $e) {
        error_log("Error getting invoice details: " . $e->getMessage());
        return null;
    }
}

/**
 * Generate invoice PDF (HTML format that can be converted to PDF)
 */
function generateInvoiceHTML($invoice_id) {
    $details = getInvoiceDetails($invoice_id);
    
    if (!$details) {
        return null;
    }
    
    $invoice = $details['invoice'];
    $site_name = getSetting('site_name', 'AfroMarry');
    $site_email = getSetting('site_email', 'admin@afromarry.com');
    $site_address = getSetting('site_address', '');
    
    $items_html = '';
    foreach ($details['items'] as $item) {
        $items_html .= "
            <tr>
                <td>{$item['name']}</td>
                <td>{$item['quantity']}</td>
                <td>₵" . number_format($item['price'], 2) . "</td>
                <td>₵" . number_format($item['total'], 2) . "</td>
            </tr>
        ";
    }
    
    $html = "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body {
                font-family: Arial, sans-serif;
                margin: 0;
                padding: 40px;
                color: #333;
            }
            .invoice-header {
                display: flex;
                justify-content: space-between;
                margin-bottom: 40px;
                border-bottom: 2px solid #8B5CF6;
                padding-bottom: 20px;
            }
            .invoice-info {
                text-align: right;
            }
            .invoice-details {
                margin-bottom: 40px;
            }
            .invoice-details table {
                width: 100%;
                border-collapse: collapse;
            }
            .invoice-details th,
            .invoice-details td {
                padding: 12px;
                text-align: left;
                border-bottom: 1px solid #ddd;
            }
            .invoice-details th {
                background: #8B5CF6;
                color: white;
            }
            .invoice-totals {
                margin-top: 20px;
                text-align: right;
            }
            .invoice-totals table {
                width: 300px;
                margin-left: auto;
                border-collapse: collapse;
            }
            .invoice-totals td {
                padding: 8px;
                border-bottom: 1px solid #ddd;
            }
            .total-row {
                font-weight: bold;
                font-size: 1.2em;
                background: #f0f0f0;
            }
            .invoice-footer {
                margin-top: 60px;
                padding-top: 20px;
                border-top: 1px solid #ddd;
                text-align: center;
                color: #666;
                font-size: 12px;
            }
        </style>
    </head>
    <body>
        <div class='invoice-header'>
            <div>
                <h1>{$site_name}</h1>
                <p>{$site_address}</p>
                <p>Email: {$site_email}</p>
            </div>
            <div class='invoice-info'>
                <h2>INVOICE</h2>
                <p><strong>Invoice #:</strong> {$invoice['invoice_number']}</p>
                <p><strong>Date:</strong> " . date('F j, Y', strtotime($invoice['created_at'])) . "</p>
                <p><strong>Due Date:</strong> " . date('F j, Y', strtotime($invoice['due_date'])) . "</p>
                <p><strong>Status:</strong> " . strtoupper($invoice['status']) . "</p>
            </div>
        </div>
        
        <div class='invoice-details'>
            <h3>Bill To:</h3>
            <p>
                <strong>{$details['user_name']}</strong><br>
                {$details['user_email']}<br>
                " . (!empty($details['user_phone']) ? "{$details['user_phone']}<br>" : "") . "
            </p>
            
            <h3 style='margin-top: 30px;'>Items:</h3>
            <table>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    {$items_html}
                </tbody>
            </table>
            
            <div class='invoice-totals'>
                <table>
                    <tr>
                        <td>Subtotal:</td>
                        <td>₵" . number_format($details['subtotal'], 2) . "</td>
                    </tr>
                    <tr>
                        <td>Tax:</td>
                        <td>$" . number_format($details['tax'], 2) . "</td>
                    </tr>
                    " . ($details['discount'] > 0 ? "
                    <tr>
                        <td>Discount:</td>
                        <td>-$" . number_format($details['discount'], 2) . "</td>
                    </tr>
                    " : "") . "
                    <tr class='total-row'>
                        <td>Total:</td>
                        <td>₵" . number_format($details['total'], 2) . "</td>
                    </tr>
                </table>
            </div>
        </div>
        
        <div class='invoice-footer'>
            <p>Thank you for your business!</p>
            <p>&copy; " . date('Y') . " {$site_name}. All rights reserved.</p>
        </div>
    </body>
    </html>
    ";
    
    return $html;
}

/**
 * Update invoice status
 */
function updateInvoiceStatus($invoice_id, $status) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $query = "UPDATE invoices SET status = :status";
        
        $params = [':status' => $status, ':invoice_id' => $invoice_id];
        
        if ($status === 'paid') {
            $query .= ", paid_at = NOW()";
        } elseif ($status === 'sent') {
            $query .= ", sent_at = NOW()";
        }
        
        $query .= " WHERE id = :invoice_id";
        
        $stmt = $db->prepare($query);
        return $stmt->execute($params);
        
    } catch (Exception $e) {
        error_log("Error updating invoice status: " . $e->getMessage());
        return false;
    }
}

?>

