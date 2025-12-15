<?php
header('Content-Type: application/json');
session_start();
require 'db.php';

$response = ['success' => false, 'targets' => []];

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        $response['success'] = false;
        $response['message'] = 'User not logged in';
        echo json_encode($response);
        exit;
    }

    // Get logged-in employee's name
    $employee_username = $_SESSION['username'] ?? '';
    $employee_id = $_SESSION['user_id'] ?? null;
    
    // Get employee name from users table
    $employee_name = null;
    if ($employee_id) {
        $name_sql = "SELECT name FROM users WHERE id = ?";
        $name_stmt = $conn->prepare($name_sql);
        $name_stmt->bind_param("i", $employee_id);
        $name_stmt->execute();
        $name_result = $name_stmt->get_result();
        
        if ($name_result->num_rows > 0) {
            $name_row = $name_result->fetch_assoc();
            $employee_name = $name_row['name'];
        }
        $name_stmt->close();
    }
    
    // Fallback: Try to get name from employees table
    if (!$employee_name && $employee_username) {
        $emp_sql = "SELECT CONCAT(first_name, ' ', last_name) as name FROM employees WHERE username = ?";
        $emp_stmt = $conn->prepare($emp_sql);
        $emp_stmt->bind_param("s", $employee_username);
        $emp_stmt->execute();
        $emp_result = $emp_stmt->get_result();
        
        if ($emp_result->num_rows > 0) {
            $emp_row = $emp_result->fetch_assoc();
            $employee_name = $emp_row['name'];
        }
        $emp_stmt->close();
    }
    
    if (!$employee_name) {
        $response['success'] = true;
        $response['targets'] = [];
        $response['message'] = 'Employee name not found';
        echo json_encode($response);
        $conn->close();
        exit;
    }
    
    // Check if table exists
    $check_table = $conn->query("SHOW TABLES LIKE 'performance_targets'");
    if ($check_table->num_rows == 0) {
        $response['success'] = true;
        $response['targets'] = [];
        echo json_encode($response);
        $conn->close();
        exit;
    }

    // Check if achieved, weightage, comment, and file_upload columns exist
    $check_achieved = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'achieved'");
    $has_achieved = $check_achieved->num_rows > 0;
    
    $check_weightage = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'weightage'");
    $has_weightage = $check_weightage->num_rows > 0;
    
    $check_comment = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'comment'");
    $has_comment = $check_comment->num_rows > 0;
    
    $check_file_upload = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'file_upload'");
    $has_file_upload = $check_file_upload->num_rows > 0;
    
    // Build query to fetch performance targets for logged-in employee
    $select_columns = "id, title, hod_employee, monthly_target";
    if ($has_achieved) {
        $select_columns .= ", achieved";
    }
    if ($has_weightage) {
        $select_columns .= ", weightage";
    }
    if ($has_comment) {
        $select_columns .= ", comment";
    }
    if ($has_file_upload) {
        $select_columns .= ", file_upload";
    }
    $select_columns .= ", created_at, updated_at";
    
    // Query to fetch targets where hod_employee matches employee name
    // Use both exact match and LIKE for partial matches (in case name has extra formatting)
    $sql = "SELECT {$select_columns} FROM performance_targets 
            WHERE hod_employee = ? OR hod_employee LIKE ? 
            ORDER BY created_at DESC";
    
    $employee_name_like = $employee_name . '%';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $employee_name, $employee_name_like);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }

    $targets = [];
    while ($row = $result->fetch_assoc()) {
        $target = [
            'id' => $row['id'],
            'title' => $row['title'],
            'hod_employee' => $row['hod_employee'],
            'monthly_target' => $row['monthly_target'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        ];
        
        if ($has_achieved) {
            $target['achieved'] = $row['achieved'] ?? 0;
        } else {
            $target['achieved'] = 0;
        }
        
        if ($has_weightage) {
            $target['weightage'] = $row['weightage'] ?? 0;
        } else {
            $target['weightage'] = 0;
        }
        
        if ($has_comment) {
            $target['comment'] = $row['comment'] ?? null;
        } else {
            $target['comment'] = null;
        }
        
        if ($has_file_upload) {
            $target['file_upload'] = $row['file_upload'] ?? null;
        } else {
            $target['file_upload'] = null;
        }
        
        $targets[] = $target;
    }
    
    $stmt->close();

    $response['success'] = true;
    $response['targets'] = $targets;
    $response['count'] = count($targets);

} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    http_response_code(500);
}

echo json_encode($response);
$conn->close();
?>

