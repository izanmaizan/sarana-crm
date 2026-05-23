<?php
// config.php - Database Configuration
session_start();

// Database configuration
define('DB_HOST', 'db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sarana_smartphone_crm');

// Create connection with retry mechanism
function getConnection() {
    $max_retries = 5;
    $retry_delay = 2; // seconds
    
    for ($i = 0; $i < $max_retries; $i++) {
        $conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        
        if ($conn) {
            mysqli_set_charset($conn, "utf8mb4");
            // Set proper SQL mode for better compatibility
            mysqli_query($conn, "SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            return $conn;
        }
        
        if ($i < $max_retries - 1) {
            error_log("Database connection failed, retrying in {$retry_delay} seconds... (attempt " . ($i + 1) . "/{$max_retries})");
            sleep($retry_delay);
        }
    }
    
    die("Koneksi database gagal setelah {$max_retries} percobaan: " . mysqli_connect_error());
}

// Base URL configuration
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
define('BASE_URL', $protocol . '://' . $host . '/');

// Upload path
define('UPLOAD_PATH', 'uploads/');

// Create upload directories if they don't exist
function createUploadDirs() {
    $dirs = [
        UPLOAD_PATH,
        UPLOAD_PATH . 'products/',
        UPLOAD_PATH . 'users/',
        UPLOAD_PATH . 'temp/'
    ];
    
    foreach ($dirs as $dir) {
        if (!file_exists($dir)) {
            if (!mkdir($dir, 0775, true)) {
                error_log("Failed to create directory: $dir");
                continue;
            }
            chmod($dir, 0775);
        }
    }
}

// Initialize upload directories
createUploadDirs();

// Helper functions
// function redirect($url) {
//     header("Location: " . BASE_URL . $url);
//     exit();
// }

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'admin';
}

function requireLogin() {
    if (!isLoggedIn()) {
        redirect('login.php');
    }
}

function requireAdmin() {
    if (!isAdmin()) {
        redirect('index.php');
    }
}

function formatRupiah($amount) {
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if ($time < 60) return 'baru saja';
    if ($time < 3600) return floor($time/60) . ' menit lalu';
    if ($time < 86400) return floor($time/3600) . ' jam lalu';
    if ($time < 2592000) return floor($time/86400) . ' hari lalu';
    
    return date('d M Y', strtotime($datetime));
}

function generateOrderId() {
    return 'ORD' . date('Ymd') . rand(1000, 9999);
}

function uploadImage($file, $folder = 'products') {
    $target_dir = UPLOAD_PATH . $folder . '/';
    
    if (!file_exists($target_dir)) {
        if (!mkdir($target_dir, 0775, true)) {
            return false;
        }
        chmod($target_dir, 0775);
    }
    
    // Validate file
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return false;
    }
    
    $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $new_filename = uniqid() . '.' . $file_extension;
    $target_file = $target_dir . $new_filename;
    
    // Check if image file is actual image
    $check = getimagesize($file["tmp_name"]);
    if ($check === false) {
        return false;
    }
    
    // Check file size (5MB max)
    if ($file["size"] > 5000000) {
        return false;
    }
    
    // Allow certain file formats
    if (!in_array($file_extension, ["jpg", "jpeg", "png", "gif", "webp"])) {
        return false;
    }
    
    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        chmod($target_file, 0644);
        return $folder . '/' . $new_filename;
    }
    
    return false;
}

// Sanitize input with better validation
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// Hash password using PHP's password_hash (more secure than MD5)
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Generate CSRF token
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Close connection function
function closeConnection($conn) {
    if ($conn && $conn instanceof mysqli) {
        mysqli_close($conn);
    }
}

// Error handling
function handleError($message, $code = 500) {
    http_response_code($code);
    error_log("Error {$code}: {$message}");
    
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => $message,
            'code' => $code
        ]);
    } else {
        echo "<h1>Error {$code}</h1><p>{$message}</p>";
    }
    exit();
}

// Set timezone
date_default_timezone_set('Asia/Jakarta');

// Global constants for JavaScript
// if (!defined('AJAX_REQUEST')) {
//     echo "<script>
//         const IS_LOGGED_IN = " . (isLoggedIn() ? 'true' : 'false') . ";
//         const IS_ADMIN = " . (isAdmin() ? 'true' : 'false') . ";
//         const BASE_URL = '" . BASE_URL . "';
//         const CSRF_TOKEN = '" . generateCSRFToken() . "';
//     </script>";
// }
?>