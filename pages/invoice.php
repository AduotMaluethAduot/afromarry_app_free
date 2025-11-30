<?php
require_once '../config/database.php';
require_once '../config/paths.php';
require_once '../helpers/invoice.php';

requireAuth();
$user = getCurrentUser();
$database = new Database();
$db = $database->getConnection();

// Get invoice ID from URL
$invoice_id = $_GET['id'] ?? null;

if (!$invoice_id) {
    redirect(page_url('dashboard.php'));
}

// Get invoice details
$invoice_data = getInvoiceDetails($invoice_id);

if (!$invoice_data) {
    redirect(page_url('dashboard.php'));
}

// Check if user owns this invoice
$invoice_user_id = $invoice_data['user_id'] ?? null;
if (!$invoice_user_id || $invoice_user_id != $user['id']) {
    redirect(page_url('dashboard.php'));
}

$invoice = $invoice_data['invoice'];
$items = $invoice_data['items'];
$subtotal = $invoice_data['subtotal'];
$tax = $invoice_data['tax'];
$discount = $invoice_data['discount'];
$total = $invoice_data['total'];

// Generate invoice HTML
$invoice_html = generateInvoiceHTML($invoice_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?php echo htmlspecialchars($invoice['invoice_number']); ?> - AfroMarry</title>
    <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white;
            }
        }
        .invoice-container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        .print-button {
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar no-print">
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

    <div class="invoice-container">
        <div class="no-print print-button" style="text-align: right; margin-bottom: 1rem;">
            <button onclick="window.print()" class="btn-primary" style="background: linear-gradient(135deg, #8B5CF6, #EC4899); color: white; padding: 0.75rem 1.5rem; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem;">
                <i class="fas fa-print"></i> Print Invoice
            </button>
            <a href="<?php echo page_url('orders.php'); ?>" class="btn-secondary" style="background: #6b7280; color: white; padding: 0.75rem 1.5rem; border-radius: 10px; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem; margin-left: 0.5rem;">
                <i class="fas fa-arrow-left"></i> Back to Orders
            </a>
        </div>
        
        <?php echo $invoice_html; ?>
    </div>
</body>
</html>

