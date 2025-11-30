<?php
/**
 * Get Admin Information
 * Simple script to check admin user and provide login credentials
 */

// Try to use app database config first
$db = null;
try {
    require_once __DIR__ . '/../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
} catch (Exception $e) {
    // Fallback: direct connection
    $host = 'localhost';
    $db_name = 'afromarry';
    $username = 'root';
    $password = '';
    
    try {
        $db = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8mb4", $username, $password);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $pdoError) {
        die("Database connection failed: " . $pdoError->getMessage() . "\n");
    }
}

try {
    // Get admin user
    $query = "SELECT id, full_name, email, role FROM users WHERE role = 'admin' LIMIT 1";
    $stmt = $db->query($query);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($admin) {
        echo "=== ADMIN USER FOUND ===\n\n";
        echo "Email: " . $admin['email'] . "\n";
        echo "Name: " . $admin['full_name'] . "\n";
        echo "Role: " . $admin['role'] . "\n\n";
        echo "PERMANENT ADMIN CREDENTIALS:\n";
        echo "Email: admin@afromarry.com\n";
        echo "Password: admin123\n\n";
        echo "If you can't login, run: database/reset_admin_password.php\n";
        echo "Or visit: http://localhost/afromarry/database/fix_admin_login.php\n";
    } else {
        echo "ERROR: No admin user found in database.\n";
        echo "Please run database.sql to create the default admin user.\n";
    }
} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

