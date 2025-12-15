<?php
// Session configuration
ini_set('session.cookie_lifetime', 86400);
ini_set('session.gc_maxlifetime', 86400);

// Error suppression for clean JSON
error_reporting(0);
ini_set('display_errors', 0);

session_start();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode([
        'success' => false,
        'error' => 'User not logged in'
    ]);
    exit;
}

// Return current user ID and info
echo json_encode([
    'success' => true,
    'user_id' => $_SESSION['user_id'],
    'name' => $_SESSION['name'] ?? '',
    'role' => $_SESSION['role'] ?? '',
    'username' => $_SESSION['username'] ?? ''
]);
?>

