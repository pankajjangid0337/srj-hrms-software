<?php
session_start();
header('Content-Type: application/json');
require 'db.php';

$response = ['success' => false, 'targets' => []];

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    $userId = $_SESSION['user_id'];
    
    // Get logged-in HOD's name from users table
    $user_sql = "SELECT name, username FROM users WHERE id = ?";
    $user_stmt = $conn->prepare($user_sql);
    $user_stmt->bind_param("i", $userId);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    
    if ($user_result->num_rows === 0) {
        throw new Exception('User not found');
    }
    
    $user_data = $user_result->fetch_assoc();
    $hodName = $user_data['name'];
    $hodUsername = $user_data['username'];
    $user_stmt->close();
    
    // Also check employees table for HOD name
    $emp_sql = "SELECT first_name, last_name FROM employees WHERE username = ? AND (role = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%')";
    $emp_stmt = $conn->prepare($emp_sql);
    $emp_stmt->bind_param("s", $hodUsername);
    $emp_stmt->execute();
    $emp_result = $emp_stmt->get_result();
    
    $hodEmployeeName = $hodName; // Default to users.name
    
    if ($emp_result->num_rows > 0) {
        $emp_data = $emp_result->fetch_assoc();
        $hodEmployeeName = trim(($emp_data['first_name'] ?? '') . ' ' . ($emp_data['last_name'] ?? ''));
        if (empty($hodEmployeeName)) {
            $hodEmployeeName = $hodName;
        }
    }
    $emp_stmt->close();
    
    // Check if table exists
    $check_table = $conn->query("SHOW TABLES LIKE 'performance_targets'");
    if ($check_table->num_rows == 0) {
        $response['success'] = true;
        $response['targets'] = [];
        echo json_encode($response);
        $conn->close();
        exit;
    }

    // Check if achieved and weightage columns exist
    $check_achieved = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'achieved'");
    $has_achieved = $check_achieved->num_rows > 0;
    
    $check_weightage = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'weightage'");
    $has_weightage = $check_weightage->num_rows > 0;
    
    $check_comment = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'comment'");
    $has_comment = $check_comment->num_rows > 0;
    
    $check_file_upload = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'file_upload'");
    $has_file_upload = $check_file_upload->num_rows > 0;
    
    // Fetch performance targets for this HOD only
    // Match by hod_employee name (case-insensitive, partial match)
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
    
    // Match HOD by name - try exact match first, then partial match
    $sql = "SELECT {$select_columns} FROM performance_targets 
            WHERE LOWER(TRIM(hod_employee)) LIKE LOWER(?) 
            OR LOWER(TRIM(hod_employee)) LIKE LOWER(?)
            OR LOWER(TRIM(hod_employee)) LIKE LOWER(?)
            ORDER BY created_at DESC";
    
    $stmt = $conn->prepare($sql);
    
    // Clean HOD name for matching (remove role info like "(HOD)")
    $cleanHodName = preg_replace('/\s*\([^)]*\)\s*/', '', $hodEmployeeName);
    $cleanHodName = trim($cleanHodName);
    
    // Create search patterns
    $exactMatch = '%' . $cleanHodName . '%';
    $firstNameMatch = '%' . explode(' ', $cleanHodName)[0] . '%';
    $fullMatch = '%' . $hodEmployeeName . '%';
    
    $stmt->bind_param("sss", $exactMatch, $firstNameMatch, $fullMatch);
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
        }
        
        if ($has_file_upload) {
            $target['file_upload'] = $row['file_upload'] ?? null;
        }
        
        $targets[] = $target;
    }
    
    $stmt->close();

    $response['success'] = true;
    $response['targets'] = $targets;
    $response['count'] = count($targets);
    $response['hod_name'] = $hodEmployeeName; // For debugging

} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    http_response_code(500);
}

echo json_encode($response);
$conn->close();
?>

