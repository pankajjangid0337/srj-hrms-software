<?php
// Suppress all errors and warnings for clean JSON output
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');
require 'db.php';

// Configure session settings
ini_set('session.cookie_lifetime', 86400); // 24 hours
ini_set('session.gc_maxlifetime', 86400); // 24 hours
session_start();

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized access. Please login.']);
        exit;
    }
    
    // Get current user info from session
    $current_user_id = $_SESSION['user_id'];
    $current_user_role = $_SESSION['role'];
    
    // Debug logging
    error_log("Get Tasks Debug - User ID: $current_user_id, Role: $current_user_role");
    
    // Check if requesting single task
    if (isset($_GET['id'])) {
        $id = intval($_GET['id']);
        
        // Build query based on user role
        if ($current_user_role === 'Admin' || $current_user_role === 'HR') {
            // Admin/HR can see all tasks
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE t.id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $id);
        } elseif ($current_user_role === 'Director') {
            // Directors can see tasks they assigned and tasks assigned to them
            $current_user_id = $_SESSION['user_id'] ?? '';
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE t.id = ? AND (t.assigned_by = ? OR FIND_IN_SET(?, t.assigned_to) > 0 OR CAST(t.assigned_to AS CHAR) = CAST(? AS CHAR))";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isii", $id, $current_user_id, $current_user_id, $current_user_id);
        } elseif ($current_user_role === 'HOD') {
            // HODs can see tasks assigned to them by Director/HR only (handle comma-separated IDs)
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users hr ON t.assigned_by = hr.id
                    LEFT JOIN employees hr_emp ON t.assigned_by = hr_emp.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE t.id = ? 
                    AND (FIND_IN_SET(?, t.assigned_to) > 0 OR CAST(t.assigned_to AS CHAR) = CAST(? AS CHAR))
                    AND (hr.role IN ('Director', 'HR') OR hr.role LIKE 'Admin%' OR hr_emp.role IN ('Director', 'HR') OR hr_emp.role LIKE 'Admin%')";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iii", $id, $current_user_id, $current_user_id);
        } else {
            // Other users (Employees) can only see their assigned tasks
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE t.id = ? AND t.assigned_to = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $id, $current_user_id);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo json_encode($result->fetch_assoc());
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Task not found']);
        }
        $stmt->close();
    } else {
        // Get tasks based on user role
        if ($current_user_role === 'Admin' || $current_user_role === 'HR') {
            // Admin/HR can see all tasks
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    ORDER BY t.created_at DESC";
            $result = $conn->query($sql);
        } elseif ($current_user_role === 'Director') {
            // Directors see tasks they assigned and tasks assigned to them
            $current_user_id = $_SESSION['user_id'] ?? '';
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE t.assigned_by = ? 
                       OR FIND_IN_SET(?, t.assigned_to) > 0 
                       OR CAST(t.assigned_to AS CHAR) = CAST(? AS CHAR)
                    ORDER BY t.created_at DESC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iii", $current_user_id, $current_user_id, $current_user_id);
            $stmt->execute();
            $result = $stmt->get_result();
        } elseif ($current_user_role === 'HOD') {
            // HODs can see tasks assigned to them (handle comma-separated IDs)
            $sql = "SELECT t.*, 
                    COALESCE(u.name, CONCAT(e.first_name, ' ', e.last_name)) as assigned_to_name, 
                    COALESCE(u.username, e.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE (FIND_IN_SET(?, t.assigned_to) > 0 OR CAST(t.assigned_to AS CHAR) = CAST(? AS CHAR))
                    ORDER BY t.created_at DESC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $current_user_id, $current_user_id);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            // Other users (Employees) can only see their assigned tasks
            $sql = "SELECT t.*, 
                    COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name) as assigned_to_name, 
                    COALESCE(e.username, u.username) as assigned_to_username,
                    COALESCE(d.name, e.department) as assigned_to_department,
                    COALESCE(assigner.name, CONCAT(assigner_emp.first_name, ' ', assigner_emp.last_name)) as assigned_by_name,
                    COALESCE(assigner.username, assigner_emp.username) as assigned_by_username,
                    CASE 
                        WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                        ELSE 0
                    END as isOverdue
                    FROM tasks t 
                    LEFT JOIN employees e ON t.assigned_to = e.id
                    LEFT JOIN users u ON t.assigned_to = u.id
                    LEFT JOIN departments d ON COALESCE(u.department_id, e.department_id, 0) = d.id
                    LEFT JOIN users assigner ON t.assigned_by = assigner.id
                    LEFT JOIN employees assigner_emp ON t.assigned_by = assigner_emp.id
                    WHERE t.assigned_to = ? ORDER BY t.created_at DESC";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $current_user_id);
            $stmt->execute();
            $result = $stmt->get_result();
        }
        
        if ($result === false) {
            throw new Exception("Database query failed: " . $conn->error);
        }
        
        $tasks = [];
        while($row = $result->fetch_assoc()) {
            $tasks[] = $row;
        }
        
        // Debug logging
        error_log("Get Tasks Debug - Found " . count($tasks) . " tasks for role: $current_user_role");
        
        echo json_encode($tasks);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>