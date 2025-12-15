<?php
session_start();
require_once 'db.php';
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    $hod_id = $_SESSION['user_id'];
    $hod_username = $_SESSION['username'] ?? '';

    // Get HOD's department from users table
    $sql = "SELECT u.role, u.department_id, d.name as department_name 
            FROM users u 
            LEFT JOIN departments d ON u.department_id = d.id 
            WHERE u.id = ? AND (u.role = 'HOD' OR u.role LIKE 'HBM-%' OR u.role LIKE 'HSM-%' OR u.role LIKE 'PTM-%' OR u.role LIKE 'SMS-%')";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hod_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $hod_data = $result->fetch_assoc();
        $department_name = $hod_data['department_name'];
        
        // If no department in users table, try to get from employees table
        if (!$department_name) {
            $emp_sql = "SELECT department FROM employees WHERE username = ? AND (role = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
            $emp_stmt = $conn->prepare($emp_sql);
            $emp_stmt->bind_param("s", $hod_username);
            $emp_stmt->execute();
            $emp_result = $emp_stmt->get_result();
            
            if ($emp_result->num_rows > 0) {
                $emp_data = $emp_result->fetch_assoc();
                $department_name = $emp_data['department'];
            }
            $emp_stmt->close();
        }
        
        echo json_encode([
            'success' => true,
            'department' => $department_name,
            'hod_id' => $hod_id,
            'username' => $hod_username
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'HOD not found']);
    }
    
    $stmt->close();
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
} finally {
    if (isset($conn)) $conn->close();
}
?>
