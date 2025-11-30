<?php
/**
 * Reset Admin Password
 * 
 * This script resets the admin password to a default value
 */

// Database connection
try {
    require_once __DIR__ . '/../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
} catch (Exception $e) {
    // Fallback: try multiple database names
    $host = 'localhost';
    $username = 'root';
    $password = '';
    $possible_db_names = ['ecommerce_2025A_aduot_jok', 'afromarry'];
    $db = null;
    $connected_db_name = '';
    
    foreach ($possible_db_names as $db_name) {
        try {
            $db = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8mb4", $username, $password);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->query("SELECT 1"); // Test connection
            $connected_db_name = $db_name;
            break; // Success
        } catch (PDOException $pdoError) {
            continue; // Try next
        }
    }
    
    if (!$db) {
        die("ERROR: Database connection failed. Tried: " . implode(', ', $possible_db_names) . "\n\nPlease check:\n1. Database exists\n2. MySQL is running\n3. Database name in config/database.php");
    }
    
    echo "Connected to database: $connected_db_name\n\n";
}

// Load permanent admin credentials from config
require_once __DIR__ . '/../config/admin_config.php';

// Use permanent admin credentials
$email = ADMIN_EMAIL;
$new_password = ADMIN_PASSWORD;

// Hash the new password
$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

try {
    // Check if admin user exists
    $checkQuery = "SELECT id, email, full_name FROM users WHERE email = :email AND role = 'admin'";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->execute([':email' => $email]);
    $admin = $checkStmt->fetch();
    
    if (!$admin) {
        // Create admin user if it doesn't exist
        $query = "INSERT INTO users (full_name, email, password, role) VALUES (:full_name, :email, :password, 'admin')";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':full_name' => ADMIN_FULL_NAME,
            ':email' => $email,
            ':password' => $hashed_password
        ]);
        
        echo "SUCCESS: Admin user created!\n\n";
    } else {
        // Update existing admin password
        $query = "UPDATE users SET password = :password WHERE email = :email AND role = 'admin'";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':password' => $hashed_password,
            ':email' => $email
        ]);
        
        echo "SUCCESS: Admin password reset!\n\n";
    }
    
    echo "=== ADMIN LOGIN CREDENTIALS ===\n\n";
    echo "Email: $email\n";
    echo "Password: $new_password\n";
    echo "Role: admin\n\n";
    echo "Login URL: http://localhost/afromarry/admin/login.php\n";
    echo "\n";
    echo "ℹ️  NOTE: These are permanent admin credentials.\n";
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
