<?php
require 'db.php';
require 'send_telegram_message.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set JSON content type
header('Content-Type: application/json');

$id = $_POST['id'] ?? '';
$title = $_POST['title'] ?? '';
$description = $_POST['description'] ?? '';
$status = $_POST['status'] ?? '';
$priority = $_POST['priority'] ?? '';
$assigned_to = $_POST['assigned_to'] ?? '';
$assigned_by = $_POST['assigned_by'] ?? '';

$assigned_by_name = $_POST['assigned_by_name'] ?? '';
$assigned_by_role = $_POST['assigned_by_role'] ?? '';

// Debug: Log received values
error_log("🔍 Received assigned_to: " . $assigned_to);
error_log("🔍 Received assigned_by: " . $assigned_by);
error_log("🔍 Received assigned_by_name: " . $assigned_by_name);
error_log("🔍 Received assigned_by_role: " . $assigned_by_role);
$from_date = $_POST['from_date'] ?? '';
$due_date = $_POST['due_date'] ?? '';
$in_progress_date = $_POST['in_progress_date'] ?? ''; // New field
$department = $_POST['department'] ?? ''; // New field

// Temporary fix - remove department from queries if column doesn't exist
$has_department_column = false;
try {
    $check = $conn->query("SHOW COLUMNS FROM tasks LIKE 'department'");
    $has_department_column = $check->num_rows > 0;
} catch (Exception $e) {
    $has_department_column = false;
}

// Ensure status column accepts all required values
$required_statuses = [
    'Pending',
    'In Progress',
    'Completed',
    'Cancel',
    'Not Important',
    'Required team for make in House'
];

try {
    $status_check = $conn->query("SHOW COLUMNS FROM tasks LIKE 'status'");
    if ($status_check && $status_check->num_rows > 0) {
        $status_info = $status_check->fetch_assoc();
        $status_type = $status_info['Type'] ?? '';
        if (stripos($status_type, 'enum(') === 0) {
            $matches = [];
            preg_match_all("/'([^']*)'/", $status_type, $matches);
            $current_statuses = $matches[1] ?? [];
            $missing_statuses = array_diff($required_statuses, $current_statuses);
            if (!empty($missing_statuses)) {
                $updated_statuses = array_values(array_unique(array_merge($current_statuses, $required_statuses)));
                $sanitized_statuses = array_map(function($status) use ($conn) {
                    return $conn->real_escape_string($status);
                }, $updated_statuses);
                $enum_sql = "'" . implode("','", $sanitized_statuses) . "'";
                $default_clause = in_array('Pending', $updated_statuses, true) ? " DEFAULT 'Pending'" : '';
                $conn->query("ALTER TABLE tasks MODIFY status ENUM($enum_sql) NOT NULL$default_clause");
            }
        }
    }
} catch (Exception $e) {
    error_log("Failed to ensure status enum: " . $e->getMessage());
}

// Handle file uploads
$uploaded_files = [];
if (!empty($_FILES['task_attachments']['name'][0])) {
    $upload_dir = 'uploads/task_attachments/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $file_count = count($_FILES['task_attachments']['name']);
    for ($i = 0; $i < $file_count; $i++) {
        $file_name = $_FILES['task_attachments']['name'][$i];
        $file_tmp = $_FILES['task_attachments']['tmp_name'][$i];
        $file_size = $_FILES['task_attachments']['size'][$i];
        $file_error = $_FILES['task_attachments']['error'][$i];
        
        if ($file_error === UPLOAD_ERR_OK && $file_size > 0) {
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $allowed_exts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'txt'];
            
            if (in_array($file_ext, $allowed_exts)) {
                $new_file_name = uniqid() . '_' . $file_name;
                $file_path = $upload_dir . $new_file_name;
                
                if (move_uploaded_file($file_tmp, $file_path)) {
                    $uploaded_files[] = $file_path;
                }
            }
        }
    }
}

$attachments = !empty($uploaded_files) ? implode(',', $uploaded_files) : '';

// Log received data
error_log("Received data: " . print_r($_POST, true));
error_log("Save Task - assigned_by (User ID): " . $assigned_by);
error_log("Save Task - assigned_by_name: " . $assigned_by_name);

// Check if this is a limited edit (only id, description, status provided)
$isLimitedEdit = !empty($id) && !empty($description) && !empty($status) && empty($title) && empty($priority) && empty($assigned_to) && empty($from_date) && empty($due_date);

if (!$isLimitedEdit && (empty($title) || empty($status) || empty($priority) || empty($assigned_to) || empty($from_date) || empty($due_date))) {
    $missing = [];
    if (empty($title)) $missing[] = 'title';
    if (empty($status)) $missing[] = 'status';
    if (empty($priority)) $missing[] = 'priority';
    if (empty($assigned_to)) $missing[] = 'assigned_to';
    if (empty($from_date)) $missing[] = 'from_date';
    if (empty($due_date)) $missing[] = 'due_date';
    
    echo json_encode([
        'success' => false,
        'error' => 'Missing required fields: ' . implode(', ', $missing)
    ]);
    exit;
}

// Validate dates
if (!empty($in_progress_date)) {
    if ($in_progress_date < $from_date) {
        echo json_encode([
            'success' => false,
            'error' => 'In Progress Date cannot be before Assignment Date'
        ]);
        exit;
    }
    
    if ($due_date < $in_progress_date) {
        echo json_encode([
            'success' => false,
            'error' => 'Due Date cannot be before In Progress Date'
        ]);
        exit;
    }
}

// Function to trigger performance rating update for an employee
function updatePerformanceRating($conn, $employee_id) {
    try {
        // Get employee name from employees table first (since tasks are assigned using employees table IDs)
        $emp_stmt = $conn->prepare("SELECT first_name, last_name FROM employees WHERE id = ?");
        $emp_stmt->bind_param("i", $employee_id);
        $emp_stmt->execute();
        $emp_result = $emp_stmt->get_result();
        
        $employee_name = null;
        if ($emp_result->num_rows > 0) {
            $emp_data = $emp_result->fetch_assoc();
            $employee_name = $emp_data['first_name'] . ' ' . $emp_data['last_name'];
        } else {
            // Fallback to users table if not found in employees table
            $stmt = $conn->prepare("SELECT name FROM users WHERE id = ?");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $employee = $result->fetch_assoc();
                $employee_name = $employee['name'];
            }
            $stmt->close();
        }
        
        $emp_stmt->close();
        
        if ($employee_name) {
            // Call calculate_rating_fixed.php to update performance rating
            $url = "http://localhost/HRMS%20(2)/HRMS/calculate_rating_fixed.php?employee_name=" . urlencode($employee_name);
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($http_code === 200) {
                error_log("Performance rating updated for employee ID: $employee_id, Name: $employee_name");
                return true;
            } else {
                error_log("Failed to update performance rating for employee ID: $employee_id, HTTP Code: $http_code");
                return false;
            }
        }
        
        return false;
    } catch (Exception $e) {
        error_log("Error updating performance rating: " . $e->getMessage());
        return false;
    }
}

try {
    if (!empty($id)) {
        if ($isLimitedEdit) {
            // Limited edit - only update description and status
            $stmt = $conn->prepare("UPDATE tasks SET description=?, status=?, updated_at=NOW() WHERE id=?");
            $stmt->bind_param("ssi", $description, $status, $id);
        } else {
            // Full update - for editing, we assume single employee assignment
            if ($has_department_column) {
                $stmt = $conn->prepare("UPDATE tasks SET title=?, description=?, status=?, priority=?, assigned_to=?, from_date=?, due_date=?, in_progress_date=?, department=?, attachments=?, updated_at=NOW() WHERE id=?");
                $stmt->bind_param("ssssssssssi", $title, $description, $status, $priority, $assigned_to, $from_date, $due_date, $in_progress_date, $department, $attachments, $id);
            } else {
                $stmt = $conn->prepare("UPDATE tasks SET title=?, description=?, status=?, priority=?, assigned_to=?, from_date=?, due_date=?, in_progress_date=?, updated_at=NOW() WHERE id=?");
                $stmt->bind_param("ssssssssi", $title, $description, $status, $priority, $assigned_to, $from_date, $due_date, $in_progress_date, $id);
            }
        }
        
        if ($stmt->execute()) {
            // Update performance rating for the assigned employee (only for full updates)
            if (!$isLimitedEdit && !empty($assigned_to)) {
                updatePerformanceRating($conn, $assigned_to);
            }
            
            echo json_encode([
                'success' => true,
                'id' => $id,
                'message' => $isLimitedEdit ? 'Task updated successfully (limited edit)' : 'Task updated successfully'
            ]);
        } else {
            error_log("Database error: " . $stmt->error);
            echo json_encode([
                'success' => false,
                'error' => 'Database error: ' . $stmt->error
            ]);
        }
    } else {
        // Insert new task(s) - handle multiple employee assignments
        $assigned_to_array = [];
        
        // Check if assigned_to is a comma-separated string or array
        if (is_string($assigned_to)) {
            // Handle comma-separated employee IDs
            $assigned_to_array = array_map('trim', explode(',', $assigned_to));
        } elseif (is_array($assigned_to)) {
            // Handle array of employee IDs
            $assigned_to_array = $assigned_to;
        } else {
            // Single employee ID
            $assigned_to_array = [$assigned_to];
        }
        
        // Remove empty values and duplicates
        $assigned_to_array = array_filter($assigned_to_array);
        $assigned_to_array = array_unique($assigned_to_array);
        
        if (empty($assigned_to_array)) {
            echo json_encode([
                'success' => false,
                'error' => 'No valid employee IDs provided'
            ]);
            exit;
        }
        
        // Validate that all assigned IDs exist and are employees or HODs
        $valid_assigned_ids = [];
        $invalid_assigned_ids = [];
        
        
        foreach ($assigned_to_array as $assigned_id) {
            // Check both users and employees tables
            $check_stmt = $conn->prepare("SELECT id, role FROM users WHERE id = ? AND (role = 'Employee' OR role = 'HOD' OR role = 'Director' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role LIKE 'HSM-%')");
            $check_stmt->bind_param("s", $assigned_id);
            $check_stmt->execute();
            $result = $check_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user_data = $result->fetch_assoc();
                $valid_assigned_ids[] = $assigned_id;
            } else {
                // Check employees table if not found in users table
                $emp_check_stmt = $conn->prepare("SELECT id, role FROM employees WHERE id = ? AND (role = 'Employee' OR role = 'HOD' OR role = 'Head' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role LIKE 'HSM-%')");
                $emp_check_stmt->bind_param("s", $assigned_id);
                $emp_check_stmt->execute();
                $emp_result = $emp_check_stmt->get_result();
                
                if ($emp_result->num_rows > 0) {
                    $emp_data = $emp_result->fetch_assoc();
                    $valid_assigned_ids[] = $assigned_id;
                } else {
                    $invalid_assigned_ids[] = $assigned_id;
                }
                $emp_check_stmt->close();
            }
            $check_stmt->close();
        }
        
        if (!empty($invalid_assigned_ids)) {
            echo json_encode([
                'success' => false,
                'error' => 'Invalid user IDs: ' . implode(', ', $invalid_assigned_ids)
            ]);
            exit;
        }
        
        if (empty($valid_assigned_ids)) {
            echo json_encode([
                'success' => false,
                'error' => 'No valid user IDs provided'
            ]);
            exit;
        }
        
        // Prepare the insert statement
        if ($has_department_column) {
            $stmt = $conn->prepare("INSERT INTO tasks (title, description, status, priority, assigned_to, assigned_by, assigned_by_name, from_date, due_date, in_progress_date, department, attachments) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        } else {
            $stmt = $conn->prepare("INSERT INTO tasks (title, description, status, priority, assigned_to, assigned_by, assigned_by_name, from_date, due_date, in_progress_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        }
        
        $created_tasks = [];
        $success_count = 0;
        $error_messages = [];
        $updated_employees = [];
        
        // Create a task for each assigned user
        foreach ($valid_assigned_ids as $assigned_id) {
            if ($has_department_column) {
                $stmt->bind_param("ssssssssssss", $title, $description, $status, $priority, $assigned_id, $assigned_by, $assigned_by_name, $from_date, $due_date, $in_progress_date, $department, $attachments);
            } else {
                $stmt->bind_param("ssssssssss", $title, $description, $status, $priority, $assigned_id, $assigned_by, $assigned_by_name, $from_date, $due_date, $in_progress_date);
            }
            
            if ($stmt->execute()) {
                $task_id = $conn->insert_id;
                $created_tasks[] = $task_id;
                $success_count++;
                
                // Update performance rating for this user (if employee)
                if (updatePerformanceRating($conn, $assigned_id)) {
                    $updated_employees[] = $assigned_id;
                }
                
                // Send Telegram notification to assigned employee/HOD
                try {
                    // Get telegram_chat_id from employees or users table
                    $telegram_query = $conn->prepare("
                        SELECT COALESCE(e.telegram_chat_id, u.telegram_chat_id) as telegram_chat_id,
                               COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name) as employee_name
                        FROM users u
                        LEFT JOIN employees e ON u.username = e.username
                        WHERE u.id = ? OR e.id = ?
                        LIMIT 1
                    ");
                    $telegram_query->bind_param("ii", $assigned_id, $assigned_id);
                    $telegram_query->execute();
                    $telegram_result = $telegram_query->get_result();
                    
                    if ($telegram_result->num_rows > 0) {
                        $telegram_data = $telegram_result->fetch_assoc();
                        $telegram_chat_id = $telegram_data['telegram_chat_id'];
                        
                        if (!empty($telegram_chat_id)) {
                            // Format due date for display
                            $dueDateDisplay = !empty($due_date) ? date('d-m-Y', strtotime($due_date)) : 'Not set';
                            
                            // Format notification message
                            $notificationMessage = formatTaskNotification(
                                $title,
                                $description,
                                $dueDateDisplay,
                                $priority,
                                $assigned_by_name ?: 'Director'
                            );
                            
                            // Send Telegram message
                            $telegramResponse = sendTelegramMessage($telegram_chat_id, $notificationMessage);
                            
                            if (!$telegramResponse['success']) {
                                error_log("Failed to send Telegram notification to chat_id {$telegram_chat_id}: " . $telegramResponse['message']);
                            }
                        }
                    }
                    $telegram_query->close();
                } catch (Exception $telegramError) {
                    error_log("Error sending Telegram notification: " . $telegramError->getMessage());
                    // Don't fail the task creation if Telegram fails
                }
            } else {
                $error_messages[] = "Failed to create task for user ID $assigned_id: " . $stmt->error;
            }
        }
        
        if ($success_count > 0) {
            $response = [
                'success' => true,
                'task_count' => $success_count,
                'user_count' => count($valid_assigned_ids),
                'created_task_ids' => $created_tasks,
                'performance_updated_for' => $updated_employees,
                'message' => "Successfully created $success_count task(s) for " . count($valid_assigned_ids) . " user(s)"
            ];
            
            // Add error messages if any tasks failed
            if (!empty($error_messages)) {
                $response['partial_success'] = true;
                $response['errors'] = $error_messages;
            }
            
            echo json_encode($response);
        } else {
            echo json_encode([
                'success' => false,
                'error' => 'Failed to create any tasks: ' . implode('; ', $error_messages)
            ]);
        }
    }
} catch (Exception $e) {
    error_log("Exception: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Error: ' . $e->getMessage()
    ]);
}
?>