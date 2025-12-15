<?php
header('Content-Type: application/json');
require_once 'config.php';

try {
    // Get current user ID from session
    $current_user_id = $_SESSION['user_id'];
    
    // Query to get employee details
    $sql = "
        SELECT 
            id,
            name,
            designation,
            CONCAT(name, ' (', designation, ')') as display_name
        FROM employees 
        WHERE id = :user_id
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':user_id', $current_user_id, PDO::PARAM_INT);
    $stmt->execute();
    
    $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($employee) {
        echo json_encode([
            'success' => true,
            'user_id' => $employee['id'],
            'employee_name' => $employee['name'],
            'display_name' => $employee['display_name']
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Employee not found'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching employee data: ' . $e->getMessage()
    ]);
}
?>