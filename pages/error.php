<?php
/**
 * Error Page
 * Displays user-friendly error messages
 */

$error_code = http_response_code();
if ($error_code === 200) {
    $error_code = 500;
}

$error_title = 'An Error Occurred';
$error_message = 'Something went wrong. Please try again later.';

switch ($error_code) {
    case 400:
        $error_title = 'Bad Request';
        $error_message = 'The request was invalid. Please check your input and try again.';
        break;
    case 401:
        $error_title = 'Unauthorized';
        $error_message = 'You must be logged in to access this page.';
        break;
    case 403:
        $error_title = 'Forbidden';
        $error_message = 'You do not have permission to access this resource.';
        break;
    case 404:
        $error_title = 'Page Not Found';
        $error_message = 'The page you are looking for does not exist.';
        break;
    case 500:
        $error_title = 'Internal Server Error';
        $error_message = 'An error occurred on our server. We have been notified and are working on a fix.';
        break;
    case 503:
        $error_title = 'Service Unavailable';
        $error_message = 'The service is temporarily unavailable. Please try again later.';
        break;
}

// Get error message from session if available
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

require_once '../config/paths.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $error_title; ?> - AfroMarry</title>
    <link rel="stylesheet" href="<?php echo asset_url('css/style.css'); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .error-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #8B5CF6, #EC4899);
            padding: 2rem;
        }
        
        .error-content {
            background: white;
            border-radius: 20px;
            padding: 3rem;
            text-align: center;
            max-width: 600px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        
        .error-icon {
            font-size: 5rem;
            color: #EF4444;
            margin-bottom: 1rem;
        }
        
        .error-code {
            font-size: 3rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 0.5rem;
        }
        
        .error-title {
            font-size: 2rem;
            color: #1f2937;
            margin-bottom: 1rem;
        }
        
        .error-message {
            color: #6b7280;
            font-size: 1.1rem;
            margin-bottom: 2rem;
            line-height: 1.6;
        }
        
        .error-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        @media (max-width: 600px) {
            .error-content {
                padding: 2rem 1.5rem;
            }
            
            .error-icon {
                font-size: 4rem;
            }
            
            .error-code {
                font-size: 2rem;
            }
            
            .error-title {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="error-container">
        <div class="error-content">
            <div class="error-icon">
                <?php if ($error_code === 404): ?>
                    <i class="fas fa-exclamation-triangle"></i>
                <?php elseif ($error_code === 403): ?>
                    <i class="fas fa-lock"></i>
                <?php elseif ($error_code === 401): ?>
                    <i class="fas fa-user-slash"></i>
                <?php else: ?>
                    <i class="fas fa-times-circle"></i>
                <?php endif; ?>
            </div>
            
            <div class="error-code"><?php echo $error_code; ?></div>
            <h1 class="error-title"><?php echo htmlspecialchars($error_title); ?></h1>
            <p class="error-message"><?php echo htmlspecialchars($error_message); ?></p>
            
            <div class="error-actions">
                <a href="<?php echo base_url('index.php'); ?>" class="btn-primary">
                    <i class="fas fa-home"></i> Go Home
                </a>
                <button onclick="window.history.back()" class="btn-secondary">
                    <i class="fas fa-arrow-left"></i> Go Back
                </button>
            </div>
        </div>
    </div>
</body>
</html>

