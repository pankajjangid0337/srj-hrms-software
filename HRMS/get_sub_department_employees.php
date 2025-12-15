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

    $user_id = $_SESSION['user_id'];
    $username = $_SESSION['username'];
    
    // Get user's role and department - check both users and employees tables
    $check_user_sql = "SELECT id, name, role, designation, department_id FROM users WHERE id = ? AND (role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role = 'Employee' OR role = 'sub-hod/employee')";
    $check_stmt = $conn->prepare($check_user_sql);
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $user_result = $check_stmt->get_result();
    
    $user_data = null;
    $user_role = null;
    $department_id = null;
    
    if ($user_result->num_rows > 0) {
        $user_data = $user_result->fetch_assoc();
        $user_role = $user_data['role'];
        $department_id = $user_data['department_id'];
    } else {
        // Check employees table
        $check_emp_sql = "SELECT id, first_name, last_name, role, designation, department FROM employees WHERE id = ? AND (role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role = 'Employee' OR role = 'sub-hod/employee')";
        $check_emp_stmt = $conn->prepare($check_emp_sql);
        $check_emp_stmt->bind_param("i", $user_id);
        $check_emp_stmt->execute();
        $emp_result = $check_emp_stmt->get_result();
        
        if ($emp_result->num_rows > 0) {
            $emp_data = $emp_result->fetch_assoc();
            $user_data = [
                'id' => $emp_data['id'],
                'name' => $emp_data['first_name'] . ' ' . $emp_data['last_name'],
                'role' => $emp_data['role'],
                'designation' => $emp_data['designation']
            ];
            $user_role = $emp_data['role'];
            $department_id = $emp_data['department'];
        }
        $check_emp_stmt->close();
    }
    
    if (!$user_data) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    
    // Determine department from role or department_id
    if (!$department_id && $user_role) {
        if (strpos($user_role, 'HBM-') === 0) {
            $department_id = 'HBM';
        } elseif (strpos($user_role, 'HSM-') === 0) {
            $department_id = 'HSM';
        } elseif (strpos($user_role, 'PTM-') === 0) {
            $department_id = 'PTM';
        } elseif (strpos($user_role, 'SMS-') === 0) {
            $department_id = 'SMS';
        }
    }
    
    // Debug logging
    error_log("Sub Department Employees Debug - User ID: $user_id, Role: $user_role, Department: $department_id");
    
    // Fetch employees from the same department as user
    if (!$department_id) {
        // If no department found, return empty array
        error_log("Sub Department Employees Debug - No department found for user");
        echo json_encode([
            'success' => true,
            'employees' => [],
            'count' => 0
        ]);
        exit;
    }
    
    $sql = "SELECT e.id, e.first_name, e.last_name, e.designation, e.role, e.username, e.department,
            CONCAT(e.first_name, ' ', e.last_name, ' (', e.designation, ' - ', e.department, ')') as display_text
            FROM employees e
            WHERE e.department = ? AND e.role = 'Employee'
            ORDER BY e.first_name, e.last_name";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $department_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $employees = [];
    while ($row = $result->fetch_assoc()) {
        $employees[] = [
            'id' => $row['id'],
            'name' => $row['first_name'] . ' ' . $row['last_name'],
            'designation' => $row['designation'],
            'role' => $row['role'],
            'username' => $row['username'],
            'department_name' => $row['department'],
            'display_text' => $row['display_text']
        ];
    }
    
    // Debug logging
    error_log("Sub Department Employees Debug - Found " . count($employees) . " employees in department: $department_id");
    
    // Return response in consistent format
    echo json_encode([
        'success' => true,
        'employees' => $employees,
        'count' => count($employees)
    ]);
    
    $stmt->close();
    $check_stmt->close();
    
} catch (Exception $e) {
    // Return error response in consistent format
    echo json_encode([
        'success' => false,
        'employees' => [],
        'count' => 0,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
