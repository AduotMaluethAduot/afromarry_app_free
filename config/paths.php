<?php
/**
 * Path Configuration for AfroMarry
 * Automatically detects the base path based on project location
 */

// Absolute project root
if (!defined('BASE_DIR')) {
    define('BASE_DIR', str_replace('\\', '/', realpath(__DIR__ . '/..')));
}

function project_path($path = '') {
    $path = ltrim(str_replace('\\', '/', $path), '/');
    if ($path === '') {
        return BASE_DIR;
    }
    return BASE_DIR . '/' . $path;
}

function ensure_directory($path) {
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
    }
}

function image_storage_path($path = '') {
    return project_path('images/' . ltrim(str_replace('\\', '/', $path), '/'));
}

// Detect base path automatically
function getBasePath() {
    // Check if manually set via environment variable
    if (function_exists('env') && $env_path = env('BASE_PATH')) {
        return rtrim($env_path, '/');
    }
    
    // Method 1: Use SCRIPT_NAME to detect base path (most reliable)
    $script_name = $_SERVER['SCRIPT_NAME'] ?? '';
    if (preg_match('#^/([^/]+)/#', $script_name, $matches)) {
        return '/' . $matches[1];
    }
    
    // Method 2: Use REQUEST_URI if available
    $request_uri = $_SERVER['REQUEST_URI'] ?? '';
    if ($request_uri) {
        $request_path = parse_url($request_uri, PHP_URL_PATH);
        if ($request_path && preg_match('#^/([^/]+)/#', $request_path, $matches)) {
            return '/' . $matches[1];
        }
    }
    
    // Method 3: Calculate from document root and project root
    if (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT']) {
        $doc_root = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']));
        $doc_root = rtrim($doc_root, '/');
        
        $project_root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
        $project_root = rtrim($project_root, '/');
        
        // Calculate relative path from document root
        if ($doc_root && $project_root && strpos($project_root, $doc_root) === 0) {
            $relative_path = substr($project_root, strlen($doc_root));
            $relative_path = trim($relative_path, '/');
            
            if (!empty($relative_path)) {
                return '/' . $relative_path;
            }
        }
    }
    
    // Method 4: Check common project folder names
    $common_names = ['afromarry', 'AfroMarry'];
    foreach ($common_names as $name) {
        if (isset($_SERVER['DOCUMENT_ROOT']) && file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $name . '/index.php')) {
            return '/' . $name;
        }
    }
    
    // Default: empty string for root installation
    return '';
}

// Set base path constant
if (!defined('BASE_PATH')) {
    define('BASE_PATH', getBasePath());
}

// Helper functions for URL generation
function base_url($path = '') {
    $path = ltrim($path, '/');
    return BASE_PATH . '/' . $path;
}

function asset_url($path = '') {
    $path = ltrim($path, '/');
    if (empty(BASE_PATH)) {
        // Root installation - no base path prefix needed
        return '/assets/' . $path;
    }
    return BASE_PATH . '/assets/' . $path;
}

function page_url($path = '') {
    return base_url('pages/' . ltrim($path, '/'));
}

function action_url($path = '') {
    return base_url('actions/' . ltrim($path, '/'));
}

function auth_url($path = '') {
    return base_url('auth/' . ltrim($path, '/'));
}

function admin_url($path = '') {
    return base_url('admin/' . ltrim($path, '/'));
}

function image_url($path = '') {
    return base_url('images/' . ltrim($path, '/'));
}

?>

