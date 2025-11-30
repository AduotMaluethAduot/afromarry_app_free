<?php
// Validate coupon code
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

while (ob_get_level() > 0) {
    ob_end_clean();
}
ob_start();

header('Content-Type: application/json; charset=utf-8');

require_once '../config/database.php';

$coupon_code = isset($_POST['code']) ? strtoupper(trim($_POST['code'])) : (isset($_GET['code']) ? strtoupper(trim($_GET['code'])) : '');
$amount = isset($_POST['amount']) ? floatval($_POST['amount']) : (isset($_GET['amount']) ? floatval($_GET['amount']) : 0);

if (empty($coupon_code)) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Coupon code is required']);
    exit;
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get coupon
    $query = "SELECT * FROM coupons WHERE code = :code AND is_active = 1";
    $stmt = $db->prepare($query);
    $stmt->execute([':code' => $coupon_code]);
    $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$coupon) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode([
            'success' => false,
            'message' => 'Invalid or inactive coupon code'
        ]);
        exit;
    }
    
    // Check if coupon has expired
    if ($coupon['valid_until'] && strtotime($coupon['valid_until']) < time()) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode([
            'success' => false,
            'message' => 'This coupon has expired'
        ]);
        exit;
    }
    
    // Check if coupon has usage limit
    if ($coupon['usage_limit'] && $coupon['used_count'] >= $coupon['usage_limit']) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode([
            'success' => false,
            'message' => 'This coupon has reached its usage limit'
        ]);
        exit;
    }
    
    // Check minimum amount
    if ($amount > 0 && $coupon['minimum_amount'] > 0 && $amount < $coupon['minimum_amount']) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode([
            'success' => false,
            'message' => 'Minimum order amount of ₵' . number_format($coupon['minimum_amount']) . ' required for this coupon'
        ]);
        exit;
    }
    
    // Calculate discount
    $discount_amount = 0;
    if ($coupon['discount_type'] === 'percentage') {
        $discount_amount = ($amount * $coupon['discount_value']) / 100;
        
        // Apply maximum discount limit if set
        if ($coupon['maximum_discount'] && $discount_amount > $coupon['maximum_discount']) {
            $discount_amount = $coupon['maximum_discount'];
        }
    } else {
        $discount_amount = $coupon['discount_value'];
    }
    
    // Ensure discount doesn't exceed order amount
    if ($discount_amount > $amount) {
        $discount_amount = $amount;
    }
    
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode([
        'success' => true,
        'coupon' => [
            'code' => $coupon['code'],
            'description' => $coupon['description'],
            'discount_type' => $coupon['discount_type'],
            'discount_value' => floatval($coupon['discount_value']),
            'discount_amount' => round($discount_amount, 2),
            'minimum_amount' => floatval($coupon['minimum_amount'])
        ],
        'message' => 'Coupon applied successfully'
    ]);
    
} catch (Exception $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred: ' . $e->getMessage()
    ]);
}
?>

