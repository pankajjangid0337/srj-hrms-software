<?php
session_start();
require_once 'db.php';
require_once 'send_telegram_message.php';
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    $hod_id = $_SESSION['user_id'];
    
    // Get form data
    $task_id = $_POST['id'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'Pending';
    $priority = $_POST['priority'] ?? 'medium';
    $assigned_to = $_POST['assigned_to'] ?? '';
    $from_date = $_POST['from_date'] ?? '';
    $in_progress_date = $_POST['in_progress_date'] ?? '';
    $due_date = $_POST['due_date'] ?? '';
    $department = $_POST['department'] ?? '';
    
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
    
    // Check if attachments column exists in tasks table
    $has_attachments_column = false;
    try {
        $check = $conn->query("SHOW COLUMNS FROM tasks LIKE 'attachments'");
        $has_attachments_column = $check->num_rows > 0;
    } catch (Exception $e) {
        $has_attachments_column = false;
    }

    // Check if this is a limited edit (only id, description, status provided)
    $isLimitedEdit = !empty($task_id) && !empty($description) && !empty($status) && empty($title) && empty($assigned_to) && empty($from_date) && empty($due_date);
    
    // Validate required fields (skip for limited edit)
    if (!$isLimitedEdit && (empty($title) || empty($description) || empty($assigned_to) || empty($from_date) || empty($due_date))) {
        echo json_encode(['success' => false, 'message' => 'All required fields must be filled']);
        exit;
    }

    // Validate assigned_to - check if employee exists (skip for limited edit)
    $assigned_employee_ids = [];
    $valid_employee_ids = [];
    
    if (!$isLimitedEdit && !empty($assigned_to)) {
        $assigned_employee_ids = explode(',', $assigned_to);
    }
    
    foreach ($assigned_employee_ids as $emp_id) {
        $emp_id = trim($emp_id);
        if (empty($emp_id)) continue;
        
        // Check if employee exists in either users or employees table
        $check_emp_sql = "SELECT id FROM users WHERE id = ?";
        $check_emp_stmt = $conn->prepare($check_emp_sql);
        $check_emp_stmt->bind_param("i", $emp_id);
        $check_emp_stmt->execute();
        $emp_result = $check_emp_stmt->get_result();
        
        if ($emp_result->num_rows > 0) {
            $valid_employee_ids[] = $emp_id;
        } else {
            // Check employees table
            $emp_table_sql = "SELECT id FROM employees WHERE id = ?";
            $emp_table_stmt = $conn->prepare($emp_table_sql);
            $emp_table_stmt->bind_param("i", $emp_id);
            $emp_table_stmt->execute();
            $emp_table_result = $emp_table_stmt->get_result();
            
            if ($emp_table_result->num_rows > 0) {
                $valid_employee_ids[] = $emp_id;
            } else {
                echo json_encode(['success' => false, 'message' => "Employee ID $emp_id is not valid"]);
                exit;
            }
            $emp_table_stmt->close();
        }
        $check_emp_stmt->close();
    }

    if (!$isLimitedEdit && empty($valid_employee_ids)) {
        echo json_encode(['success' => false, 'message' => 'No valid employees selected']);
        exit;
    }

    // Join valid employee IDs (only for non-limited edits)
    $assigned_to_final = !empty($valid_employee_ids) ? implode(',', $valid_employee_ids) : '';

    // Get HOD department
    $dept_sql = "SELECT department_id FROM users WHERE id = ?";
    $dept_stmt = $conn->prepare($dept_sql);
    $dept_stmt->bind_param("i", $hod_id);
    $dept_stmt->execute();
    $dept_result = $dept_stmt->get_result();
    $department_id = 1; // Default
    if ($dept_result->num_rows > 0) {
        $dept_data = $dept_result->fetch_assoc();
        $department_id = $dept_data['department_id'] ?? 1;
    }
    $dept_stmt->close();

    // Start transaction
    $conn->begin_transaction();

    try {
        if (empty($task_id)) {
            // Create new task
            if ($has_attachments_column) {
                $insert_sql = "INSERT INTO tasks (title, description, status, priority, assigned_to, assigned_by, department_id, from_date, in_progress_date, due_date, department, attachments, created_at) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                
                $insert_stmt = $conn->prepare($insert_sql);
                $insert_stmt->bind_param("sssssiisssss", 
                    $title, $description, $status, $priority, $assigned_to_final, 
                    $hod_id, $department_id, $from_date, $in_progress_date, $due_date, $department, $attachments
                );
            } else {
                $insert_sql = "INSERT INTO tasks (title, description, status, priority, assigned_to, assigned_by, department_id, from_date, in_progress_date, due_date, department, created_at) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                
                $insert_stmt = $conn->prepare($insert_sql);
                $insert_stmt->bind_param("sssssiissss", 
                    $title, $description, $status, $priority, $assigned_to_final, 
                    $hod_id, $department_id, $from_date, $in_progress_date, $due_date, $department
                );
            }
            
            if (!$insert_stmt->execute()) {
                throw new Exception('Failed to create task: ' . $insert_stmt->error);
            }
            
            $task_id = $conn->insert_id;
            $message = 'Task created successfully';
            
            // Send Telegram notifications to all assigned employees
            if (!empty($valid_employee_ids)) {
                // Get assigned_by_name (HOD name)
                $hod_name_query = $conn->prepare("SELECT name FROM users WHERE id = ?");
                $hod_name_query->bind_param("i", $hod_id);
                $hod_name_query->execute();
                $hod_name_result = $hod_name_query->get_result();
                $assigned_by_name = 'HOD';
                if ($hod_name_result->num_rows > 0) {
                    $hod_name_data = $hod_name_result->fetch_assoc();
                    $assigned_by_name = $hod_name_data['name'] ?? 'HOD';
                }
                $hod_name_query->close();
                
                // Send Telegram notification to each assigned employee
                foreach ($valid_employee_ids as $assigned_id) {
                    try {
                        // Get telegram_chat_id from employees or users table
                        $telegram_query = $conn->prepare("
                            SELECT COALESCE(e.telegram_chat_id, u.telegram_chat_id) as telegram_chat_id,
                                   COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name) as employee_name
                            FROM users u
                            LEFT JOIN employees e ON (u.id = e.id OR u.username = e.username)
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
                                    $assigned_by_name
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
                }
            }
            
        } else {
            // Update existing task
            if ($isLimitedEdit) {
                // Limited edit - only update description and status
                $update_sql = "UPDATE tasks SET 
                              description = ?, status = ?, updated_at = NOW() 
                              WHERE id = ?";
                
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("ssi", 
                    $description, $status, $task_id
                );
                $message = 'Task updated successfully (limited edit)';
            } else {
                // Full update
                if ($has_attachments_column) {
                    $update_sql = "UPDATE tasks SET 
                                  title = ?, description = ?, status = ?, priority = ?, 
                                  assigned_to = ?, from_date = ?, in_progress_date = ?, due_date = ?, 
                                  department = ?, attachments = ?, updated_at = NOW() 
                                  WHERE id = ? AND assigned_by = ?";
                    
                    $update_stmt = $conn->prepare($update_sql);
                    $update_stmt->bind_param("ssssssssssii", 
                        $title, $description, $status, $priority, $assigned_to_final, 
                        $from_date, $in_progress_date, $due_date, $department, $attachments, $task_id, $hod_id
                    );
                } else {
                    $update_sql = "UPDATE tasks SET 
                                  title = ?, description = ?, status = ?, priority = ?, 
                                  assigned_to = ?, from_date = ?, in_progress_date = ?, due_date = ?, 
                                  department = ?, updated_at = NOW() 
                                  WHERE id = ? AND assigned_by = ?";
                    
                    $update_stmt = $conn->prepare($update_sql);
                    $update_stmt->bind_param("sssssssssii", 
                        $title, $description, $status, $priority, $assigned_to_final, 
                        $from_date, $in_progress_date, $due_date, $department, $task_id, $hod_id
                    );
                }
                $message = 'Task updated successfully';
            }
            
            if (!$update_stmt->execute()) {
                throw new Exception('Failed to update task: ' . $update_stmt->error);
            }
        }

        // Commit transaction
        $conn->commit();

        // Return success response
        echo json_encode([
            'success' => true,
            'message' => $message,
            'task_id' => $task_id,
            'assigned_by' => $hod_id,
            'department_id' => $department_id,
            'assigned_employees' => $valid_employee_ids
        ]);

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
} finally {
    if (isset($conn) && $conn) $conn->close();
}
?>
