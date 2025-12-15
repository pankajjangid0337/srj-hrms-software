<?php
header('Content-Type: application/json');
require 'db.php';

$response = ['success' => false, 'message' => ''];

try {
    // Check if table exists, if not create it
    $check_table = $conn->query("SHOW TABLES LIKE 'performance_targets'");
    if ($check_table->num_rows == 0) {
        $create_table = "CREATE TABLE IF NOT EXISTS performance_targets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            hod_employee VARCHAR(255) NOT NULL,
            monthly_target DECIMAL(10,2) NOT NULL,
            achieved DECIMAL(10,2) DEFAULT 0,
            weightage DECIMAL(5,2) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        if (!$conn->query($create_table)) {
            throw new Exception("Failed to create table: " . $conn->error);
        }
    }

    // Check and add achieved and weightage columns if they don't exist
    $check_achieved = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'achieved'");
    if ($check_achieved->num_rows == 0) {
        $conn->query("ALTER TABLE performance_targets ADD COLUMN achieved DECIMAL(10,2) DEFAULT 0");
    }
    
    $check_weightage = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'weightage'");
    if ($check_weightage->num_rows == 0) {
        $conn->query("ALTER TABLE performance_targets ADD COLUMN weightage DECIMAL(5,2) DEFAULT 0");
    }
    
    // Check and add comment column if it doesn't exist
    $check_comment = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'comment'");
    if ($check_comment->num_rows == 0) {
        $conn->query("ALTER TABLE performance_targets ADD COLUMN comment TEXT NULL");
    }
    
    // Check and add file_upload column if it doesn't exist
    $check_file_upload = $conn->query("SHOW COLUMNS FROM performance_targets LIKE 'file_upload'");
    if ($check_file_upload->num_rows == 0) {
        $conn->query("ALTER TABLE performance_targets ADD COLUMN file_upload TEXT NULL");
    }

    // Get POST data
    $id = isset($_POST['id']) ? intval($_POST['id']) : null;
    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $hod_employee = isset($_POST['hod_employee']) ? trim($_POST['hod_employee']) : '';
    $monthly_target = isset($_POST['monthly_target']) ? floatval($_POST['monthly_target']) : 0;
    $achieved = isset($_POST['achieved']) ? floatval($_POST['achieved']) : 0;
    $weightage = isset($_POST['weightage']) ? floatval($_POST['weightage']) : 0;
    $comment = isset($_POST['comment']) ? trim($_POST['comment']) : null;
    
    // Handle file uploads
    $uploaded_files = [];
    $upload_dir = 'uploads/performance_targets/';
    
    // Create upload directory if it doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    // Process uploaded files
    // FormData sends files as files[] array
    if (isset($_FILES['files'])) {
        // Handle both single file and multiple files
        if (is_array($_FILES['files']['name'])) {
            // Multiple files
            $file_count = count($_FILES['files']['name']);
            
            for ($i = 0; $i < $file_count; $i++) {
                if (isset($_FILES['files']['error'][$i]) && $_FILES['files']['error'][$i] === UPLOAD_ERR_OK) {
                    $file_name = $_FILES['files']['name'][$i];
                    $file_tmp = $_FILES['files']['tmp_name'][$i];
                    $file_size = $_FILES['files']['size'][$i];
                    
                    // Validate file size (max 10MB)
                    if ($file_size > 10 * 1024 * 1024) {
                        continue; // Skip files larger than 10MB
                    }
                    
                    // Generate unique filename
                    $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);
                    $unique_name = uniqid() . '_' . time() . '_' . $i . '.' . $file_ext;
                    $file_path = $upload_dir . $unique_name;
                    
                    // Move uploaded file
                    if (move_uploaded_file($file_tmp, $file_path)) {
                        $uploaded_files[] = $file_path;
                    }
                }
            }
        } else {
            // Single file (fallback)
            if ($_FILES['files']['error'] === UPLOAD_ERR_OK) {
                $file_name = $_FILES['files']['name'];
                $file_tmp = $_FILES['files']['tmp_name'];
                $file_size = $_FILES['files']['size'];
                
                // Validate file size (max 10MB)
                if ($file_size <= 10 * 1024 * 1024) {
                    // Generate unique filename
                    $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);
                    $unique_name = uniqid() . '_' . time() . '.' . $file_ext;
                    $file_path = $upload_dir . $unique_name;
                    
                    // Move uploaded file
                    if (move_uploaded_file($file_tmp, $file_path)) {
                        $uploaded_files[] = $file_path;
                    }
                }
            }
        }
    }
    
    // Get existing file_upload value if updating
    $existing_files = [];
    if ($id) {
        $check_existing = $conn->query("SELECT file_upload FROM performance_targets WHERE id = $id");
        if ($check_existing && $check_existing->num_rows > 0) {
            $existing_row = $check_existing->fetch_assoc();
            if (!empty($existing_row['file_upload'])) {
                $existing_files = json_decode($existing_row['file_upload'], true) ?: [];
            }
        }
    }
    
    // Merge existing files with new uploaded files
    $all_files = array_merge($existing_files, $uploaded_files);
    $file_upload_json = !empty($all_files) ? json_encode($all_files) : null;

    // Validation
    if (empty($title)) {
        throw new Exception('Title is required');
    }

    if (empty($hod_employee)) {
        throw new Exception('HOD/Employee is required');
    }

    if ($monthly_target < 0) {
        throw new Exception('Monthly target must be a positive number');
    }

    if ($id) {
        // Update existing record
        $stmt = $conn->prepare("UPDATE performance_targets SET title = ?, hod_employee = ?, monthly_target = ?, achieved = ?, weightage = ?, comment = ?, file_upload = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        if (!$stmt) {
            throw new Exception("Failed to prepare update statement: " . $conn->error);
        }
        $stmt->bind_param("ssdddssi", $title, $hod_employee, $monthly_target, $achieved, $weightage, $comment, $file_upload_json, $id);
        
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Target updated successfully';
            $response['id'] = $id;
            if ($file_upload_json) {
                $response['file_upload'] = $file_upload_json;
            }
        } else {
            throw new Exception("Failed to update: " . $stmt->error);
        }
        $stmt->close();
    } else {
        // Insert new record
        $stmt = $conn->prepare("INSERT INTO performance_targets (title, hod_employee, monthly_target, achieved, weightage, comment, file_upload) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            throw new Exception("Failed to prepare insert statement: " . $conn->error);
        }
        $stmt->bind_param("ssdddss", $title, $hod_employee, $monthly_target, $achieved, $weightage, $comment, $file_upload_json);
        
        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Target added successfully';
            $response['id'] = $conn->insert_id;
            if ($file_upload_json) {
                $response['file_upload'] = $file_upload_json;
            }
        } else {
            throw new Exception("Failed to insert: " . $stmt->error);
        }
        $stmt->close();
    }

} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    http_response_code(400);
}

echo json_encode($response);
$conn->close();
?>

