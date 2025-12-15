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

    // Check if logged-in user is HOD and get their department
    $hod_id = $_SESSION['user_id'];
    $hod_username = $_SESSION['username'];
    
    // Get HOD's department from employees table
    $check_hod_sql = "SELECT role, department FROM employees WHERE username = ? AND (role = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
    $check_stmt = $conn->prepare($check_hod_sql);
    $check_stmt->bind_param("s", $hod_username);
    $check_stmt->execute();
    $hod_result = $check_stmt->get_result();
    
    // Debug: Log all HODs found
    error_log("HOD Search Debug: Username=" . $hod_username);
    if ($hod_result->num_rows > 0) {
        while($debug_row = $hod_result->fetch_assoc()) {
            error_log("HOD Found: Role=" . $debug_row['role'] . ", Department=" . $debug_row['department']);
        }
        $hod_result->data_seek(0); // Reset result pointer
    }
    
    if ($hod_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'HOD not found in employees table']);
        exit;
    }
    
    $hod_data = $hod_result->fetch_assoc();
    $hod_department = $hod_data['department'];
    
    // Debug: Log HOD department
    error_log("HOD Department Debug: Username=" . $hod_username . ", Department=" . $hod_department);
    
    if (!$hod_department) {
        // Fallback: Try to get department from users table
        $fallback_sql = "SELECT department FROM users WHERE username = ? AND (role = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
        $fallback_stmt = $conn->prepare($fallback_sql);
        $fallback_stmt->bind_param("s", $hod_username);
        $fallback_stmt->execute();
        $fallback_result = $fallback_stmt->get_result();
        
        if ($fallback_result->num_rows > 0) {
            $fallback_data = $fallback_result->fetch_assoc();
            $hod_department = $fallback_data['department'];
        }
        $fallback_stmt->close();
        
        if (!$hod_department) {
            // Final fallback: Return empty array but success
            echo json_encode([
                'success' => true,
                'employees' => [],
                'count' => 0,
                'hod_department' => null,
                'message' => 'HOD is not assigned to any department'
            ]);
            exit;
        }
    }
    
    // Debug: Log HOD department before query
    error_log("HOD Department Filter Debug: hod_department = '$hod_department'");
    
    // Fetch employees from HOD's department only - use LEFT JOIN to include employees even if not in users table
    if ($hod_department) {
        $sql = "SELECT COALESCE(u.id, e.id) as id, e.first_name, e.last_name, e.designation, e.role, e.username, e.department,
                CONCAT(e.first_name, ' ', e.last_name, ' (', e.designation, ' - ', e.department, ')') as display_text
                FROM employees e
                LEFT JOIN users u ON e.username = u.username
                WHERE e.department = ? AND e.username != ?
                ORDER BY e.first_name, e.last_name";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $hod_department, $hod_username);
    } else {
        // Fallback: Show all employees if HOD department not set - use LEFT JOIN to include employees even if not in users table
        $sql = "SELECT COALESCE(u.id, e.id) as id, e.first_name, e.last_name, e.designation, e.role, e.username, e.department,
                CONCAT(e.first_name, ' ', e.last_name, ' (', e.designation, ' - ', e.department, ')') as display_text
                FROM employees e
                LEFT JOIN users u ON e.username = u.username
                WHERE (e.role = 'Employee' OR e.role LIKE 'HBM-%' OR e.role LIKE 'HSM-%' OR e.role LIKE 'PTM-%' OR e.role LIKE 'SMS-%') 
                ORDER BY e.first_name, e.last_name";
        
        $stmt = $conn->prepare($sql);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    if (!$result) {
        throw new Exception('Database error: ' . $stmt->error);
    }
    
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
    
    // Debug: Log employees count
    error_log("Employees found: " . count($employees) . " in department: " . $hod_department);
    
    echo json_encode([
        'success' => true,
        'employees' => $employees,
        'count' => count($employees),
        'hod_department' => $hod_department,
        'message' => 'Employees fetched successfully from HOD department'
    ]);
    
    $stmt->close();
    $check_stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>