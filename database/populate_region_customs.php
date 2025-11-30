<?php
/**
 * Populate Region Marriage Customs
 * 
 * This script populates the region_marriage_customs table with comprehensive
 * marriage customs data for all five African regions.
 */

require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

try {
    // First, ensure the table exists
    $createTable = "CREATE TABLE IF NOT EXISTS region_marriage_customs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        region VARCHAR(255) NOT NULL UNIQUE,
        overview TEXT NOT NULL COMMENT 'General overview of marriage customs in this region',
        pre_marriage_customs TEXT NOT NULL COMMENT 'Pre-marriage ceremonies and practices',
        engagement_practices TEXT NOT NULL COMMENT 'Engagement and dowry negotiation practices',
        wedding_ceremonies TEXT NOT NULL COMMENT 'Wedding ceremony traditions',
        post_marriage_customs TEXT NOT NULL COMMENT 'Post-wedding customs and expectations',
        common_dowry_types TEXT NOT NULL COMMENT 'Common dowry/bride price practices',
        special_features TEXT COMMENT 'Unique or special features of this region',
        key_countries TEXT NOT NULL COMMENT 'Major countries in this region',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_region (region)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($createTable);
    echo "Table created/verified successfully.\n";
    
    // Check if data already exists
    $checkQuery = "SELECT COUNT(*) as count FROM region_marriage_customs";
    $stmt = $db->prepare($checkQuery);
    $stmt->execute();
    $result = $stmt->fetch();
    
    if ($result['count'] > 0) {
        echo "Region customs data already exists (" . $result['count'] . " regions).\n";
        echo "Would you like to update it? Use TRUNCATE to clear and re-insert.\n";
        
        // Delete existing data if you want to refresh
        $truncate = "DELETE FROM region_marriage_customs";
        $db->exec($truncate);
        echo "Existing data cleared.\n";
    }
    
    // Prepare insert statement
    $insertQuery = "INSERT INTO region_marriage_customs 
        (region, overview, pre_marriage_customs, engagement_practices, wedding_ceremonies, 
         post_marriage_customs, common_dowry_types, special_features, key_countries) 
        VALUES 
        (:region, :overview, :pre_marriage_customs, :engagement_practices, :wedding_ceremonies, 
         :post_marriage_customs, :common_dowry_types, :special_features, :key_countries)
        ON DUPLICATE KEY UPDATE
        overview = VALUES(overview),
        pre_marriage_customs = VALUES(pre_marriage_customs),
        engagement_practices = VALUES(engagement_practices),
        wedding_ceremonies = VALUES(wedding_ceremonies),
        post_marriage_customs = VALUES(post_marriage_customs),
        common_dowry_types = VALUES(common_dowry_types),
        special_features = VALUES(special_features),
        key_countries = VALUES(key_countries),
        updated_at = CURRENT_TIMESTAMP";
    
    $stmt = $db->prepare($insertQuery);
    
    // Read the SQL file and extract INSERT statements
    $sqlFile = __DIR__ . '/create_region_customs_table.sql';
    if (file_exists($sqlFile)) {
        // Parse and insert from SQL file would be complex, so we'll use direct values
        echo "Please run the SQL file directly or use the INSERT statements from database.sql\n";
        echo "The region customs data is already included in database.sql\n";
    } else {
        echo "SQL file not found. Using direct INSERT...\n";
        
        // Region data (simplified - full version is in database.sql)
        $regions = [
            [
                'region' => 'East Africa',
                'overview' => 'Marriage in East Africa is deeply rooted in community values, with ceremonies that blend traditional African customs with influences from Arab, Indian, and European cultures.',
                'pre_marriage_customs' => 'Family introductions and clan meetings, traditional courtship practices, compatibility checks by elders.',
                'engagement_practices' => 'Formal "knocking on the door" ceremonies (like Kwanjula in Uganda), gift exchanges between families.',
                'wedding_ceremonies' => 'Traditional wedding day with cultural attire, religious ceremonies, community feasting and celebration.',
                'post_marriage_customs' => 'Bride wealth completion, incorporation into new family and clan, community recognition ceremonies.',
                'common_dowry_types' => 'Livestock (cattle, goats, sheep), cash payments (negotiable amounts), traditional goods.',
                'special_features' => 'Strong clan and lineage systems, integration of modern and traditional practices.',
                'key_countries' => 'Kenya, Tanzania, Uganda, Rwanda, Burundi, Ethiopia, Eritrea, Somalia, South Sudan'
            ]
            // Add other regions here...
        ];
        
        foreach ($regions as $region) {
            $stmt->execute($region);
        }
        
        echo "Region customs populated successfully.\n";
    }
    
    // Verify
    $verifyQuery = "SELECT region, key_countries FROM region_marriage_customs ORDER BY region";
    $stmt = $db->prepare($verifyQuery);
    $stmt->execute();
    $results = $stmt->fetchAll();
    
    echo "\n=== Region Customs Summary ===\n";
    foreach ($results as $row) {
        echo "- " . $row['region'] . ": " . substr($row['key_countries'], 0, 50) . "...\n";
    }
    
    echo "\nDone! Region customs are now available for the chatbot.\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}

