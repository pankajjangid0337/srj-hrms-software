<?php
session_start();
require 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([
            'success' => false, 
            'error' => 'User not logged in',
            'session_data' => $_SESSION
        ]);
        exit;
    }

    $user_id = $_SESSION['user_id'];
    
    // Get employee name from users table
    $stmt = $conn->prepare("SELECT name FROM users WHERE id = ? AND role = 'Employee'");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $employee_name = $row['name'];
        
        echo json_encode([
            'success' => true, 
            'employee_name' => $employee_name,
            'user_id' => $user_id
        ]);
    } else {
        // Try to get from employees table as fallback
        $stmt = $conn->prepare("SELECT CONCAT(first_name, ' ', last_name) as name FROM employees WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $employee_name = $row['name'];
            
            echo json_encode([
                'success' => true, 
                'employee_name' => $employee_name,
                'user_id' => $user_id,
                'source' => 'employees_table'
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'error' => 'Employee not found',
                'user_id' => $user_id
            ]);
        }
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'error' => 'Error getting employee name: ' . $e->getMessage(),
        'user_id' => isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'not_set'
    ]);
}

$conn->close();
?>
