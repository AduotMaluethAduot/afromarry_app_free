<?php
/**
 * Check Region Customs Table
 * Quick script to verify region_marriage_customs table exists and has data
 */

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

try {
    // Check if table exists
    $tableCheck = $db->query("SHOW TABLES LIKE 'region_marriage_customs'");
    if ($tableCheck->rowCount() == 0) {
        echo "❌ Table 'region_marriage_customs' does not exist.\n";
        echo "Please run the SQL statements from database.sql to create it.\n";
        exit(1);
    }
    
    echo "✅ Table 'region_marriage_customs' exists.\n";
    
    // Check data count
    $countQuery = "SELECT COUNT(*) as count FROM region_marriage_customs";
    $stmt = $db->prepare($countQuery);
    $stmt->execute();
    $result = $stmt->fetch();
    
    echo "📊 Region customs count: " . $result['count'] . "\n\n";
    
    if ($result['count'] == 0) {
        echo "⚠️  No region customs data found.\n";
        echo "The INSERT statements are in database.sql. Please import them.\n";
        exit(1);
    }
    
    // List all regions
    $listQuery = "SELECT region, key_countries FROM region_marriage_customs ORDER BY region";
    $stmt = $db->prepare($listQuery);
    $stmt->execute();
    $regions = $stmt->fetchAll();
    
    echo "🌍 Available regions:\n";
    foreach ($regions as $region) {
        $countries = substr($region['key_countries'], 0, 60);
        echo "   • " . $region['region'] . " (" . $countries . "...)\n";
    }
    
    echo "\n✅ Region customs are ready for the chatbot!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

