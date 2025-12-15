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

    // Get logged-in HOD's username and department
    $hod_username = $_SESSION['username'] ?? '';
    
    // Get HOD's department from employees table
    $check_hod_sql = "SELECT role, department FROM employees WHERE username = ? AND (role = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
    $check_stmt = $conn->prepare($check_hod_sql);
    $check_stmt->bind_param("s", $hod_username);
    $check_stmt->execute();
    $hod_result = $check_stmt->get_result();
    
    if ($hod_result->num_rows === 0) {
        // Fallback: Try to get department from users table
        $fallback_sql = "SELECT department FROM users WHERE username = ? AND (role = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
        $fallback_stmt = $conn->prepare($fallback_sql);
        $fallback_stmt->bind_param("s", $hod_username);
        $fallback_stmt->execute();
        $fallback_result = $fallback_stmt->get_result();
        
        if ($fallback_result->num_rows > 0) {
            $fallback_data = $fallback_result->fetch_assoc();
            $hod_department = $fallback_data['department'];
        } else {
            $hod_department = null;
        }
        $fallback_stmt->close();
    } else {
        $hod_data = $hod_result->fetch_assoc();
        $hod_department = $hod_data['department'];
    }
    $check_stmt->close();
    
    if (!$hod_department) {
        $response['success'] = true;
        $response['targets'] = [];
        $response['message'] = 'HOD department not found';
        echo json_encode($response);
        $conn->close();
        exit;
    }
    
    // Get all team employee names (from HOD's department, excluding HOD)
    $team_employees_sql = "SELECT CONCAT(first_name, ' ', last_name) as employee_name 
                          FROM employees 
                          WHERE department = ? AND username != ? 
                          AND (role = 'Employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
    $team_stmt = $conn->prepare($team_employees_sql);
    $team_stmt->bind_param("ss", $hod_department, $hod_username);
    $team_stmt->execute();
    $team_result = $team_stmt->get_result();
    
    $team_employee_names = [];
    while ($team_row = $team_result->fetch_assoc()) {
        $team_employee_names[] = $team_row['employee_name'];
    }
    $team_stmt->close();
    
    if (empty($team_employee_names)) {
        $response['success'] = true;
        $response['targets'] = [];
        $response['message'] = 'No team members found';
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
    
    // Build query to fetch performance targets only for team members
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
    
    // Create placeholders for IN clause and LIKE conditions
    // Handle both exact matches and partial matches (in case saved name has extra formatting)
    $conditions = [];
    $params = [];
    $types = '';
    
    if (count($team_employee_names) > 0) {
        // Add exact matches
        $placeholders = str_repeat('?,', count($team_employee_names) - 1) . '?';
        $conditions[] = "hod_employee IN ({$placeholders})";
        $params = array_merge($params, $team_employee_names);
        $types .= str_repeat('s', count($team_employee_names));
        
        // Add LIKE conditions for partial matches (handles cases like "First Last (Designation - Department)")
        foreach ($team_employee_names as $name) {
            $conditions[] = "hod_employee LIKE ?";
            $params[] = $name . '%';
            $types .= 's';
        }
        
        $sql = "SELECT {$select_columns} FROM performance_targets WHERE (" . implode(' OR ', $conditions) . ") ORDER BY created_at DESC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        // No team members, return empty result
        $result = null;
    }

    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }

    $targets = [];
    if ($result) {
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
        
        if (isset($stmt)) {
            $stmt->close();
        }
    }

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

