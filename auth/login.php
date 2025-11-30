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

// Redirect already logged-in users to their dashboard
if (isLoggedIn() && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isAdmin()) {
        redirect(admin_url('dashboard.php'));
    } else {
        redirect(page_url('dashboard.php'));
    }
}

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
        
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        // Basic validation
        if (empty($email) || empty($password)) {
            throw new Exception('Email and password are required');
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email format');
        }
        
        // Sanitize email
        $email = filter_var($email, FILTER_SANITIZE_EMAIL);
        
        // Get user
        $query = "SELECT * FROM users WHERE email = :email";
        $stmt = $db->prepare($query);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($password, $user['password'])) {
            throw new Exception('Invalid email or password');
        }
        
        // Set session (include role/premium fields used by helpers)
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user'] = [
            'id' => $user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'role' => $user['role'] ?? 'customer',
            'is_premium' => (bool)($user['is_premium'] ?? false),
            'premium_expires_at' => $user['premium_expires_at'] ?? null
        ];
        
        // Set customer session activity time (for timeout tracking)
        if ($user['role'] !== 'admin') {
            $_SESSION['customer_last_activity'] = time();
        }
        
        // Block admin access from customer login page
        if ($user['role'] === 'admin') {
            throw new Exception('Admin accounts must use the admin login page');
        }
        
        // Redirect to dashboard directly instead of returning JSON
        header('Location: ' . page_url('dashboard.php'));
        exit;
        
    } catch (Exception $e) {
        // Store error message in session to display on the form
        $_SESSION['login_error'] = $e->getMessage();
        // Redirect back to login page
        header('Location: ' . auth_url('login.php'));
        exit;
    } finally {
        // Ensure no additional output
        ob_end_flush();
        exit;
    }
} else {
    // Show login form
    // Clear output buffer before showing HTML
    ob_end_clean();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login - AfroMarry</title>
        <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    </head>
    <body>
        <div class="auth-container">
            <div class="auth-card">
                <div class="auth-header">
                    <h2>Welcome Back</h2>
                    <p>Sign in to your AfroMarry account</p>
                </div>
                
                <?php if (isset($_GET['timeout']) && $_GET['timeout'] == '1'): ?>
                    <div class="alert alert-warning" style="background: #fef3c7; color: #92400e; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; border: 1px solid #fbbf24;">
                        <i class="fas fa-clock"></i> <strong>Session Expired:</strong> Your session has expired due to inactivity. Please log in again to continue.
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['login_error'])): ?>
                    <div class="alert alert-error" style="background:#fee2e2;color:#991b1b;padding:1rem;border-radius:8px;margin-bottom:1rem;">
                        <strong>Error:</strong> <?php 
                        echo htmlspecialchars($_SESSION['login_error']);
                        unset($_SESSION['login_error']); // Clear the error message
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
                
                <?php require_once '../helpers/csrf.php'; ?>
                <form id="login-form" method="post" action="<?php echo auth_url('login.php'); ?>" class="auth-form" data-validate>
                    <?php echo csrfField(); ?>
                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" 
                               placeholder="Email Address" 
                               required 
                               data-validation="required|email"
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" 
                               placeholder="Password" 
                               required 
                               data-validation="required|min:1">
                        <a href="forgot-password.php" style="display:block;text-align:right;margin-top:0.5rem;color:#8B5CF6;font-size:0.9rem;text-decoration:none;">Forgot Password?</a>
                    </div>
                    <button type="submit" class="btn-primary btn-large">Sign In</button>
                </form>
                
                <div class="go-back-home" style="text-align:center;margin-top:0.5rem;margin-bottom:0.5rem;">
                    <a href="<?php echo base_url('index.php'); ?>" class="btn-primary">&larr; Go Back to Home</a>
                </div>
                
                <div class="auth-footer">
                    <p>Don't have an account? <a href="register.php">Create Account</a></p>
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