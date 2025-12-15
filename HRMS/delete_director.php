<?php
header('Content-Type: text/plain');
require 'db.php';
session_start();

// TEMPORARILY DISABLE SESSION CHECK FOR TESTING
// TODO: Re-enable session check after fixing session issues
/*
// Check if user is logged in as Admin or HR
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['Admin', 'HR', 'Director'])) {
    echo "Access denied. Only Admin/HR/Director can delete directors.";
    exit;
}
*/

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method";
    exit;
}

// Check if ID is provided
if (empty($_POST['id'])) {
    echo "Director ID is required";
    exit;
}

$id = intval($_POST['id']);

try {
    // Debug logging
    error_log("Delete Director Debug: Attempting to delete director ID: $id");
    
    // Delete from users table where role = 'Director'
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'Director'");
    
    if (!$stmt) {
        throw new Exception("Database error: " . $conn->error);
    }
    
    $stmt->bind_param("i", $id);
    
    if (!$stmt->execute()) {
        throw new Exception("Error deleting director: " . $stmt->error);
    }
    
    if ($stmt->affected_rows === 0) {
        throw new Exception("Director not found or already deleted");
    }
    
    $stmt->close();
    
    // Debug logging
    error_log("Delete Director Debug: Director deleted successfully with ID: $id");
    
    echo "success";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>

