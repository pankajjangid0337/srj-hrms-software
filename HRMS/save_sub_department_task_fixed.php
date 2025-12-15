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
    
    // Check if user is a sub-department user (HBM/HSM/PTM/SMS heads or employees, or HR/Marketing/Admin/Quality Lab)
    $check_user_sql = "SELECT id, name, role, designation, department_id FROM users WHERE id = ? AND (role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role = 'Employee' OR role = 'sub-hod/employee')";
    $check_stmt = $conn->prepare($check_user_sql);
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $user_result = $check_stmt->get_result();
    
    if ($user_result->num_rows === 0) {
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
        }
        $check_emp_stmt->close();
    } else {
        $user_data = $user_result->fetch_assoc();
        $user_role = $user_data['role'];
    }
    
    if (!isset($user_data)) {
        echo json_encode(['success' => false, 'message' => 'Access denied. Only sub-department users can manage tasks.']);
        exit;
    }
    
    // Get form data
    $task_id = $_POST['id'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? '';
    $priority = $_POST['priority'] ?? '';
    $assigned_to = $_POST['assigned_to'] ?? '';
    $due_date = $_POST['due_date'] ?? '';
    $from_date = $_POST['from_date'] ?? null;
    $in_progress_date = $_POST['in_progress_date'] ?? null;
    
    // Check if this is a limited edit (only id, description, status provided)
    $isLimitedEdit = !empty($task_id) && !empty($description) && !empty($status) && empty($title) && empty($assigned_to) && empty($due_date);
    
    // Validate required fields (skip for limited edit)
    if (!$isLimitedEdit && (empty($title) || empty($priority) || empty($assigned_to) || empty($due_date))) {
        echo json_encode(['success' => false, 'message' => 'All required fields must be filled']);
        exit;
    }
    
    // Validate assigned employee exists and is in HBM department (skip for limited edit)
    if (!$isLimitedEdit) {
        $check_emp_sql = "SELECT id FROM employees WHERE id = ? AND department = 'HBM' AND role = 'Employee'";
        $check_emp_stmt = $conn->prepare($check_emp_sql);
        $check_emp_stmt->bind_param("i", $assigned_to);
        $check_emp_stmt->execute();
        $emp_result = $check_emp_stmt->get_result();
        
        if ($emp_result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid employee selected']);
            exit;
        }
        $check_emp_stmt->close();
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        if ($isLimitedEdit) {
            // Limited edit - only update description and status
            $update_sql = "UPDATE tasks SET description = ?, status = ?, updated_at = NOW() WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ssi", $description, $status, $task_id);
            
            if ($update_stmt->execute()) {
                $conn->commit();
                echo json_encode([
                    'success' => true,
                    'message' => 'Task updated successfully (limited edit)',
                    'task_id' => $task_id
                ]);
            } else {
                throw new Exception('Failed to update task: ' . $update_stmt->error);
            }
            $update_stmt->close();
        } else {
            // New task creation
            $dept_sql = "SELECT id FROM departments WHERE name = 'HBM'";
            $dept_result = $conn->query($dept_sql);
            $dept_row = $dept_result->fetch_assoc();
            $department_id = $dept_row ? $dept_row['id'] : null;
            
            $sql = "INSERT INTO tasks (title, description, status, priority, assigned_to, assigned_by, department_id, due_date, from_date, in_progress_date) VALUES (?, ?, 'Pending', ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssiiisss", $title, $description, $priority, $assigned_to, $user_id, $department_id, $due_date, $from_date, $in_progress_date);
            
            if ($stmt->execute()) {
                $conn->commit();
                echo json_encode([
                    'success' => true,
                    'message' => 'Task created successfully',
                    'task_id' => $conn->insert_id
                ]);
            } else {
                throw new Exception('Failed to create task: ' . $stmt->error);
            }
            $stmt->close();
        }
        
        $check_stmt->close();
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

$conn->close();
?>
