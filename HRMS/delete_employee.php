<?php
include 'db.php';

// Enable error logging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method";
    exit;
}

// Check if ID is provided
if (empty($_POST['id'])) {
    echo "Employee ID is required";
    exit;
}

$id = intval($_POST['id']);

error_log("Attempting to delete employee with ID: " . $id);
error_log("POST data received: " . print_r($_POST, true));

// Check in both users and employees tables
// First, check in users table (for HODs, HBMs)
$check_users = $conn->prepare("SELECT id, name as first_name, username FROM users WHERE id = ?");
$check_users->bind_param("i", $id);
$check_users->execute();
$user_result = $check_users->get_result();

$is_from_users_table = false;
$username = null;

if ($user_result->num_rows > 0) {
    // Found in users table
    $employee = $user_result->fetch_assoc();
    $username = $employee['username'];
    $is_from_users_table = true;
    error_log("Employee found in USERS table - ID: " . $id . ", Username: " . $username);
} else {
    // Not in users table, check employees table
    $check_employees = $conn->prepare("SELECT id, first_name, last_name, username FROM employees WHERE id = ?");
    $check_employees->bind_param("i", $id);
    $check_employees->execute();
    $emp_result = $check_employees->get_result();
    
    if ($emp_result->num_rows > 0) {
        $employee = $emp_result->fetch_assoc();
        $username = $employee['username'];
        $is_from_users_table = false;
        error_log("Employee found in EMPLOYEES table - ID: " . $id . ", Username: " . $username);
    } else {
        error_log("Employee not found in either table with ID: " . $id);
        echo "Employee not found";
        $check_employees->close();
        $check_users->close();
        exit;
    }
    $check_employees->close();
}

$check_users->close();

error_log("Employee found - ID: " . $id . ", Username: " . $username . ", From users table: " . ($is_from_users_table ? 'Yes' : 'No'));

// Start transaction
$conn->begin_transaction();

try {
    if ($is_from_users_table) {
        // Delete from users table only (for HODs, HBMs)
        error_log("Deleting from users table only");
        
        $user_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        
        if (!$user_stmt) {
            throw new Exception("Database error deleting user: " . $conn->error);
        }
        
        $user_stmt->bind_param("i", $id);
        
        if (!$user_stmt->execute()) {
            throw new Exception("Error deleting user: " . $user_stmt->error);
        }
        
        $deleted_users = $user_stmt->affected_rows;
        error_log("Deleted from users table - affected rows: " . $deleted_users);
        $user_stmt->close();
        
    } else {
        // Delete from both tables (for regular employees)
        error_log("Deleting from both users and employees tables");
        
        // Delete from users table first
        $user_stmt = $conn->prepare("DELETE FROM users WHERE username = ?");
        
        if (!$user_stmt) {
            throw new Exception("Database error deleting user account: " . $conn->error);
        }
        
        $user_stmt->bind_param("s", $username);
        
        if (!$user_stmt->execute()) {
            throw new Exception("Error deleting user account: " . $user_stmt->error);
        }
        
        $deleted_users = $user_stmt->affected_rows;
        error_log("Deleted from users table - affected rows: " . $deleted_users);
        $user_stmt->close();

        // Delete from employees table
        $stmt = $conn->prepare("DELETE FROM employees WHERE id = ?");

        if (!$stmt) {
            throw new Exception("Database error: " . $conn->error);
        }

        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            throw new Exception("Error deleting employee: " . $stmt->error);
        }

        $deleted_employees = $stmt->affected_rows;
        error_log("Deleted from employees table - affected rows: " . $deleted_employees);
        $stmt->close();
    }

    // Commit transaction
    $conn->commit();
    
    error_log("Delete successful for employee ID: " . $id);
    echo "success";

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    error_log("Delete failed with exception: " . $e->getMessage());
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>

