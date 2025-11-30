<?php
/**
 * Fix Admin Login
 * 
 * This script ensures admin user exists with correct password
 * Run this in your browser: http://localhost/afromarry/database/fix_admin_login.php
 */

// Try multiple database names
$host = 'localhost';
$username = 'root';
$password = '';
    $possible_db_names = ['ecommerce_2025A_aduot_jok', 'afromarry'];
$db = null;
$db_name = '';

// Try to connect to database
foreach ($possible_db_names as $db_name) {
    try {
        $db = new PDO("mysql:host=$host;dbname=$db_name;charset=utf8mb4", $username, $password);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Test connection
        $db->query("SELECT 1");
        break; // Success, exit loop
    } catch (PDOException $e) {
        continue; // Try next database name
    }
}

if (!$db) {
    die("ERROR: Could not connect to any database. Please check:\n1. MySQL is running\n2. Database exists\n3. Database name is correct");
}

try {
    
    echo "<!DOCTYPE html><html><head><title>Fix Admin Login</title>";
    echo "<style>body{font-family:Arial;max-width:800px;margin:50px auto;padding:20px;}";
    echo ".success{background:#d1fae5;color:#065f46;padding:15px;border-radius:8px;margin:10px 0;}";
    echo ".error{background:#fee2e2;color:#991b1b;padding:15px;border-radius:8px;margin:10px 0;}";
    echo ".info{background:#dbeafe;color:#1e40af;padding:15px;border-radius:8px;margin:10px 0;}";
    echo "h1{color:#8B5CF6;}";
    echo "code{background:#f3f4f6;padding:2px 6px;border-radius:4px;}";
    echo "</style></head><body>";
    echo "<h1>🔧 Fix Admin Login</h1>";
    
    // Load permanent admin credentials from config
    require_once __DIR__ . '/../config/admin_config.php';
    
    // Use permanent admin credentials
    $email = ADMIN_EMAIL;
    $new_password = ADMIN_PASSWORD;
    
    // Hash the password
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    // Check if admin exists
    $checkQuery = "SELECT id, email, full_name, role, password FROM users WHERE email = :email AND role = 'admin'";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->execute([':email' => $email]);
    $admin = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$admin) {
        // Create admin user
        echo "<div class='info'>Admin user not found. Creating new admin user...</div>";
        
        $query = "INSERT INTO users (full_name, email, password, role, is_verified, is_premium) 
                 VALUES (:full_name, :email, :password, 'admin', 1, 1)";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':full_name' => ADMIN_FULL_NAME,
            ':email' => $email,
            ':password' => $hashed_password
        ]);
        
        echo "<div class='success'><strong>✓ Admin user created successfully!</strong></div>";
    } else {
        // Update admin password
        echo "<div class='info'>Admin user found. Resetting password...</div>";
        
        $query = "UPDATE users SET password = :password WHERE email = :email AND role = 'admin'";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':password' => $hashed_password,
            ':email' => $email
        ]);
        
        echo "<div class='success'><strong>✓ Admin password reset successfully!</strong></div>";
    }
    
    // Verify password works
    $verifyQuery = "SELECT password FROM users WHERE email = :email AND role = 'admin'";
    $verifyStmt = $db->prepare($verifyQuery);
    $verifyStmt->execute([':email' => $email]);
    $user = $verifyStmt->fetch();
    
    $password_works = password_verify($new_password, $user['password']);
    
    echo "<div class='success' style='padding:20px;margin:20px 0;'>";
    echo "<h2>✅ Admin Login Credentials</h2>";
    echo "<table style='width:100%;border-collapse:collapse;margin:15px 0;'>";
    echo "<tr><td style='padding:10px;border-bottom:1px solid #ddd;'><strong>Email:</strong></td><td style='padding:10px;border-bottom:1px solid #ddd;'><code>$email</code></td></tr>";
    echo "<tr><td style='padding:10px;border-bottom:1px solid #ddd;'><strong>Password:</strong></td><td style='padding:10px;border-bottom:1px solid #ddd;'><code>$new_password</code></td></tr>";
    echo "<tr><td style='padding:10px;border-bottom:1px solid #ddd;'><strong>Role:</strong></td><td style='padding:10px;border-bottom:1px solid #ddd;'>admin</td></tr>";
    echo "<tr><td style='padding:10px;'><strong>Password Verified:</strong></td><td style='padding:10px;'>" . ($password_works ? "✓ YES" : "✗ NO") . "</td></tr>";
    echo "</table>";
    echo "</div>";
    
    echo "<div class='info'>";
    echo "<h3>🔗 Login URLs:</h3>";
    echo "<ul>";
    echo "<li><a href='/afromarry/admin/login.php' target='_blank'>Admin Login Page</a></li>";
    echo "</ul>";
    echo "</div>";
    
    if (!$password_works) {
        echo "<div class='error'>";
        echo "<strong>⚠️ WARNING:</strong> Password verification failed. Please try again or check database.";
        echo "</div>";
    }
    
    echo "</body></html>";
    
} catch (PDOException $e) {
    echo "<!DOCTYPE html><html><head><title>Error</title></head><body>";
    echo "<div style='background:#fee2e2;color:#991b1b;padding:20px;border-radius:8px;margin:50px auto;max-width:800px;'>";
    echo "<h2>Database Connection Error</h2>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><strong>Possible issues:</strong></p>";
    echo "<ul>";
    echo "<li>Database name is incorrect (current: <code>$db_name</code>)</li>";
    echo "<li>MySQL service is not running in XAMPP</li>";
    echo "<li>Wrong username/password</li>";
    echo "</ul>";
    echo "<p><strong>Check your database name in:</strong> <code>config/database.php</code></p>";
    echo "</div></body></html>";
}
?>

