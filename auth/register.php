<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start output buffering
ob_start();

try {
    require_once '../config/database.php';
} catch (Exception $e) {
    ob_end_clean();
    die('Error loading configuration: ' . htmlspecialchars($e->getMessage()));
}

// Clear any output that might have been generated
ob_clean();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // CSRF Protection
        require_once '../helpers/csrf.php';
        checkCSRF();
        
        // Basic validation - simplified
        // require_once '../helpers/validation.php';
        // require_once '../config/security.php';
        
        $database = new Database();
        $db = $database->getConnection();
        
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $phone = trim($_POST['phone'] ?? '');
        
        // Basic validation
        if (empty($full_name) || empty($email) || empty($password)) {
            throw new Exception('All required fields must be filled');
        }
        
        if (strlen($full_name) < 3) {
            throw new Exception('Full name must be at least 3 characters');
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email format');
        }
        
        if (strlen($password) < 8) {
            throw new Exception('Password must be at least 8 characters long');
        }
        
        // Sanitize inputs
        $full_name = htmlspecialchars(trim($full_name), ENT_QUOTES, 'UTF-8');
        $email = filter_var($email, FILTER_SANITIZE_EMAIL);
        if (!empty($phone)) {
            $phone = htmlspecialchars(trim($phone), ENT_QUOTES, 'UTF-8');
        }
        
        // Check if email already exists
        $query = "SELECT id FROM users WHERE email = :email";
        $stmt = $db->prepare($query);
        $stmt->execute([':email' => $email]);
        
        if ($stmt->fetch()) {
            // According to project specification, we should show a generalized error message
            throw new Exception('Registration failed. Please complete all fields correctly.');
        }

        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert user (always as customer)
        $query = "INSERT INTO users (full_name, email, password, phone, role) VALUES (:full_name, :email, :password, :phone, 'customer')";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':full_name' => $full_name,
            ':email' => $email,
            ':password' => $hashed_password,
            ':phone' => $phone
        ]);
        
        // Set success message in session
        $_SESSION['registration_success'] = 'Registration successful! Please login to continue.';
        
        // Redirect to login page directly instead of returning JSON
        header('Location: ' . auth_url('login.php'));
        exit;
        
    } catch (Exception $e) {
        // Store error message in session to display on the form
        $_SESSION['register_error'] = $e->getMessage();
        // Redirect back to register page
        header('Location: ' . auth_url('register.php'));
        exit;
    } finally {
        // Ensure no additional output
        ob_end_flush();
        exit;
    }
} else {
    // Show registration form
    // Clear output buffer before showing HTML
    ob_end_clean();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Register - AfroMarry</title>
        <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    </head>
    <body>
        <div class="auth-container">
            <div class="auth-card">
                <div class="auth-header">
                    <h2>Create Account</h2>
                    <p>Join AfroMarry to explore African traditions</p>
                </div>
                
                <?php if (isset($_SESSION['register_error'])): ?>
                    <div class="alert alert-error" style="background:#fee2e2;color:#991b1b;padding:1rem;border-radius:8px;margin-bottom:1rem;">
                        <strong>Error:</strong> <?php 
                        // Apply project specification for error messaging
                        echo htmlspecialchars($_SESSION['register_error']);
                        unset($_SESSION['register_error']); // Clear the error message
                        ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['csrf_error'])): ?>
                    <div class="alert alert-error" style="background:#fee2e2;color:#991b1b;padding:1rem;border-radius:8px;margin-bottom:1rem;">
                        <strong>Security Error:</strong> <?php 
                        echo htmlspecialchars($_SESSION['csrf_error']);
                        unset($_SESSION['csrf_error']); // Clear the error message
                        ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['registration_success'])): ?>
                    <div class="alert alert-success" style="background:#d1fae5;color:#065f46;padding:1rem;border-radius:8px;margin-bottom:1rem;">
                        <?php 
                        echo htmlspecialchars($_SESSION['registration_success']);
                        unset($_SESSION['registration_success']); // Clear the success message
                        ?>
                    </div>
                <?php endif; ?>
                
                <?php require_once '../helpers/csrf.php'; ?>
                <form id="register-form" method="post" action="<?php echo auth_url('register.php'); ?>" class="auth-form" data-validate>
                    <?php echo csrfField(); ?>
                    <div class="form-group">
                        <label for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" 
                               placeholder="Full Name" 
                               required 
                               data-validation="required|min:3|max:100"
                               value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" 
                               placeholder="Email Address" 
                               required 
                               data-validation="required|email|max:255"
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" 
                               placeholder="Password (min 8 characters)" 
                               required 
                               data-validation="required|min:8|max:255">
                        <small style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem; display: block;">
                            Password must be at least 8 characters with uppercase, lowercase, number, and special character
                        </small>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" 
                               placeholder="Phone Number (Optional)"
                               data-validation="phone|max:20"
                               value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                    </div>
                    <button type="submit" class="btn-primary btn-large">Create Account</button>
                </form>
                
                <div class="go-back-home" style="text-align:center;margin-top:0.5rem;margin-bottom:0.5rem;">
                    <a href="<?php echo base_url('index.php'); ?>" class="btn-primary">&larr; Go Back to Home</a>
                </div>
                
                <div class="auth-footer">
                    <p>Already have an account? <a href="login.php">Sign In</a></p>
                </div>
            </div>
        </div>
        
        <?php $ver = time(); ?>
        <script src="<?php echo asset_url('js/config.js?v=<?php echo $ver; ?>'); ?>"></script>
        <script src="<?php echo asset_url('js/validation.js?v=<?php echo $ver; ?>'); ?>"></script>
        <script src="<?php echo asset_url('js/auth.js?v=<?php echo $ver; ?>'); ?>"></script>
    </body>
    </html>
    <?php
}
?>