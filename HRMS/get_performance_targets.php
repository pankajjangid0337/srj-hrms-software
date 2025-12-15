<?php
header('Content-Type: application/json');
require 'db.php';

$response = ['success' => false, 'targets' => []];

try {
    // Check if table exists
    $check_table = $conn->query("SHOW TABLES LIKE 'performance_targets'");
    if ($check_table->num_rows == 0) {
        // Table doesn't exist, return empty array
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
    
    // Fetch all performance targets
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
    
    $sql = "SELECT {$select_columns} FROM performance_targets ORDER BY created_at DESC";
    $result = $conn->query($sql);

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

