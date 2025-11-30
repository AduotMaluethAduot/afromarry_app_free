<?php
/**
 * Update Paystack Keys Script
 * 
 * This script updates the Paystack API keys in the database settings table
 * Run this script once to initialize the Paystack keys
 */

require_once '../config/database.php';
require_once '../config/settings.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Paystack API keys
    $paystack_keys = [
        'paystack_public_key' => 'pk_test_4543f3b9d82837aacfb26eb4815c6bea2e498554',
        'paystack_secret_key' => 'sk_test_340977d65daa6709c7d00a5fbbbb42f6316b61c5',
        'paystack_dashboard_url' => 'https://dashboard.paystack.com/#/dashboard'
    ];
    
    echo "Updating Paystack keys in database...\n\n";
    
    foreach ($paystack_keys as $key => $value) {
        // Check if setting exists
        $checkQuery = "SELECT id, setting_value FROM settings WHERE setting_key = :key";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->execute([':key' => $key]);
        $existing = $checkStmt->fetch();
        
        if ($existing) {
            // Update existing setting
            $updateQuery = "UPDATE settings SET setting_value = :value, updated_at = NOW() WHERE setting_key = :key";
            $updateStmt = $db->prepare($updateQuery);
            $updateStmt->execute([
                ':key' => $key,
                ':value' => $value
            ]);
            
            echo "✓ Updated setting: $key (was: " . $existing['setting_value'] . ")\n";
        } else {
            // Insert new setting
            $insertQuery = "INSERT INTO settings (setting_key, setting_value, setting_type, description) 
                           VALUES (:key, :value, 'string', :description)";
            $insertStmt = $db->prepare($insertQuery);
            
            $descriptions = [
                'paystack_public_key' => 'Paystack public key for payment processing',
                'paystack_secret_key' => 'Paystack secret key for payment verification',
                'paystack_dashboard_url' => 'Paystack dashboard URL'
            ];
            
            $insertStmt->execute([
                ':key' => $key,
                ':value' => $value,
                ':description' => $descriptions[$key] ?? ''
            ]);
            
            echo "✓ Created new setting: $key\n";
        }
    }
    
    echo "\n✅ Paystack keys have been successfully updated in the database!\n";
    echo "\n📝 Next steps:\n";
    echo "1. The keys are now saved in the database settings table\n";
    echo "2. They will be used by the payment_config.php file\n";
    echo "3. You can also update them via Admin Panel > Settings > Payment Settings\n";
    echo "4. Dashboard: https://dashboard.paystack.com/#/dashboard\n";
    
} catch (Exception $e) {
    echo "❌ Error updating Paystack keys: " . $e->getMessage() . "\n";
    echo "Stack trace: " . $e->getTraceAsString() . "\n";
    exit(1);
}
?>

