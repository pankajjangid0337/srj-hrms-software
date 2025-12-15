<?php
// Suppress all errors and warnings for clean JSON output
error_reporting(0);
ini_set('display_errors', 0);

// Configure session settings
ini_set('session.cookie_lifetime', 86400); // 24 hours
ini_set('session.gc_maxlifetime', 86400); // 24 hours

// Start session to get logged-in user info
session_start();

// Debug session info
error_log("Get Logged In Employee Debug - Session ID: " . session_id());
error_log("Get Logged In Employee Debug - Session User ID: " . ($_SESSION['user_id'] ?? 'Not set'));
error_log("Get Logged In Employee Debug - Session Role: " . ($_SESSION['role'] ?? 'Not set'));

// Include database connection
require_once 'db.php';

// Set JSON header
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'User not logged in'
        ]);
        exit;
    }
    
    $userId = $_SESSION['user_id'];
    
    // Fetch logged-in employee details
    $sql = "SELECT id, name, designation, role, username, employee_id FROM users WHERE id = ? AND (role IN ('Employee', 'HOD', 'Admin', 'HR', 'Director') OR role LIKE 'HBM-%')";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Database error: ' . $conn->error);
    }
    
    $stmt->bind_param("i", $userId);
    
    if (!$stmt->execute()) {
        throw new Exception('Error fetching employee: ' . $stmt->error);
    }
    
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $employee = $result->fetch_assoc();
        
        echo json_encode([
            'success' => true,
            'employee_id' => $employee['employee_id'] ?? $employee['id'],
            'name' => $employee['name'],
            'role' => $employee['designation'] ?: $employee['role'],
            'username' => $employee['username'] ?? '',
            'employee' => [
                'id' => $employee['id'],
                'name' => $employee['name'],
                'role' => $employee['designation'] ?: $employee['role'],
                'username' => $employee['username'] ?? ''
            ]
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Employee not found or invalid role'
        ]);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
