<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');
require 'db.php';

// Debug: Log the request
error_log("Update Task Status Request - POST data: " . print_r($_POST, true));

// Get and sanitize input
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$status = filter_input(INPUT_POST, 'status', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

// Debug: Log the parsed values
error_log("Update Task Status - ID: $id, Status: $status");

// Validate inputs
if (!$id || !$status) {
    error_log("Update Task Status - Invalid parameters: ID=$id, Status=$status");
    http_response_code(400);
    die(json_encode(['success' => false, 'error' => 'Invalid or missing parameters', 'debug' => ['id' => $id, 'status' => $status]]));
}

// Validate status against allowed values
$allowedStatuses = ['Pending', 'In Progress', 'Completed'];
if (!in_array($status, $allowedStatuses)) {
    error_log("Update Task Status - Invalid status: $status");
    http_response_code(400);
    die(json_encode(['success' => false, 'error' => 'Invalid status value', 'debug' => ['status' => $status, 'allowed' => $allowedStatuses]]));
}

try {
    // Debug: Check database connection
    if (!$conn) {
        throw new Exception("Database connection failed");
    }
    
    // Debug: Log the query
    error_log("Update Task Status - Executing query: UPDATE tasks SET status = '$status', updated_at = NOW() WHERE id = $id");
    
    // Prepare and execute query
    $stmt = $conn->prepare("UPDATE tasks SET status = ?, updated_at = NOW() WHERE id = ?");
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $stmt->bind_param("si", $status, $id);
    
    if ($stmt->execute()) {
        // Check if any row was actually updated
        if ($stmt->affected_rows > 0) {
            error_log("Update Task Status - Success: Updated task $id to status $status");
            echo json_encode(['success' => true, 'message' => 'Task status updated successfully']);
        } else {
            error_log("Update Task Status - Warning: No rows affected for task $id");
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Task not found or no changes made', 'debug' => ['task_id' => $id, 'status' => $status]]);
        }
    } else {
        throw new Exception($stmt->error);
    }
} catch (Exception $e) {
    error_log("Update Task Status - Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage(), 'debug' => ['task_id' => $id, 'status' => $status]]);
} finally {
    // Close connections
    if (isset($stmt)) $stmt->close();
    if (isset($conn)) $conn->close();
}
?>