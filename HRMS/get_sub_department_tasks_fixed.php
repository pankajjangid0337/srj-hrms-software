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
    
    // Debug: Log session info
    error_log("🔍 Sub Department Tasks - user_id: " . $user_id);
    error_log("🔍 Sub Department Tasks - username: " . $username);
    if (isset($_SESSION['employee_id'])) {
        error_log("🔍 Sub Department Tasks - employee_id: " . $_SESSION['employee_id']);
    }
    
    // Use employee_id if available (tasks.assigned_to contains employees.id from get_hods_list.php)
    // Fallback to user_id if employee_id not set
    $search_user_id = isset($_SESSION['employee_id']) ? $_SESSION['employee_id'] : $user_id;
    
    // Check if user is an employee - check both users and employees tables
    $check_user_sql = "SELECT id, name, role, designation FROM users WHERE id = ? AND (role = 'Employee' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
    $check_stmt = $conn->prepare($check_user_sql);
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $user_result = $check_stmt->get_result();
    
    $user_data = null;
    $user_role = null;
    
    if ($user_result->num_rows > 0) {
        $user_data = $user_result->fetch_assoc();
        $user_role = $user_data['role'];
    } else {
        // Check employees table
        $check_emp_sql = "SELECT id, first_name, last_name, role, designation FROM employees WHERE id = ? AND (role NOT LIKE '%HOD%' OR designation != 'HOD')";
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
    }
    
    if (!$user_data) {
        echo json_encode(['success' => false, 'message' => 'Access denied. Only employees and department heads can view their assigned tasks.']);
        exit;
    }
    
    // Debug: Log final user_id being used
    error_log("🔍 Sub Department Tasks - Final user_id: " . $search_user_id);
    
    // Get both IDs for matching (employee_id from employees table, user_id from users table)
    $employee_id = isset($_SESSION['employee_id']) ? $_SESSION['employee_id'] : null;
    
    // Fetch tasks assigned to this employee (assigned_to can contain either users.id or employees.id)
    // Use both user_id and employee_id to match tasks
    $sql = "SELECT t.id, t.title, t.description, t.status, t.priority, t.assigned_to, t.assigned_by, 
                   t.department_id, t.due_date, t.completed_date, t.created_at, t.from_date, t.in_progress_date,
                   COALESCE(u.name, CONCAT(emp.first_name, ' ', emp.last_name), 'Unknown Employee') as assigned_by_name, 
                   COALESCE(u.designation, emp.designation, 'Unknown') as assigned_by_designation, 
                   COALESCE(u.role, emp.role, 'Unknown') as assigned_by_role
            FROM tasks t
            LEFT JOIN users u ON t.assigned_by = u.id
            LEFT JOIN employees emp ON t.assigned_by = emp.id
            WHERE (FIND_IN_SET(?, t.assigned_to) > 0" . ($employee_id ? " OR FIND_IN_SET(?, t.assigned_to) > 0" : "") . ")
            ORDER BY t.created_at DESC";
    
    error_log("🔍 SQL Query: " . $sql);
    error_log("🔍 Search user_id: " . $user_id . ", employee_id: " . ($employee_id ?? 'not set'));
    
    $stmt = $conn->prepare($sql);
    if ($employee_id) {
        $stmt->bind_param("ii", $user_id, $employee_id);
    } else {
        $stmt->bind_param("i", $user_id);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    error_log("🔍 Query result rows: " . $result->num_rows);
    
    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        // Get employee names from assigned_to field (comma-separated IDs)
        $assigned_to_ids = explode(',', $row['assigned_to']);
        $employee_names = [];
        
        foreach ($assigned_to_ids as $emp_id) {
            $emp_id = trim($emp_id);
            if (empty($emp_id)) continue;
            
            // Get employee details from users table
            $emp_sql = "SELECT name FROM users WHERE id = ?";
            $emp_stmt = $conn->prepare($emp_sql);
            $emp_stmt->bind_param("i", $emp_id);
            $emp_stmt->execute();
            $emp_result = $emp_stmt->get_result();
            
            if ($emp_result->num_rows > 0) {
                $emp_data = $emp_result->fetch_assoc();
                $employee_names[] = $emp_data['name'];
            } else {
                // Fallback: Try employees table
                $emp_fallback_sql = "SELECT CONCAT(first_name, ' ', last_name) as name FROM employees WHERE id = ?";
                $emp_fallback_stmt = $conn->prepare($emp_fallback_sql);
                $emp_fallback_stmt->bind_param("i", $emp_id);
                $emp_fallback_stmt->execute();
                $emp_fallback_result = $emp_fallback_stmt->get_result();
                
                if ($emp_fallback_result->num_rows > 0) {
                    $emp_fallback_data = $emp_fallback_result->fetch_assoc();
                    $employee_names[] = $emp_fallback_data['name'];
                }
                $emp_fallback_stmt->close();
            }
            $emp_stmt->close();
        }
        
        $tasks[] = [
            'id' => $row['id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'status' => $row['status'],
            'priority' => $row['priority'],
            'assigned_to' => $row['assigned_to'],
            'assigned_by' => $row['assigned_by'],
            'assigned_by_name' => $row['assigned_by_name'],
            'assigned_by_designation' => $row['assigned_by_designation'],
            'assigned_by_role' => $row['assigned_by_role'],
            'assigned_to_name' => implode(', ', $employee_names),
            'department_id' => $row['department_id'],
            'due_date' => $row['due_date'],
            'completed_date' => $row['completed_date'],
            'created_at' => $row['created_at'],
            'from_date' => $row['from_date'],
            'in_progress_date' => $row['in_progress_date']
        ];
    }
    
    // Debug: Check what assigned_by IDs we have in tasks
    $debug_sql = "SELECT DISTINCT assigned_by FROM tasks WHERE FIND_IN_SET(?, assigned_to) > 0";
    $debug_stmt = $conn->prepare($debug_sql);
    $debug_stmt->bind_param("i", $search_user_id);
    $debug_stmt->execute();
    $debug_result = $debug_stmt->get_result();
    
    $assigned_by_ids = [];
    while ($row = $debug_result->fetch_assoc()) {
        $assigned_by_ids[] = $row['assigned_by'];
    }
    
    // Check if these IDs exist in users table
    $assigned_by_users = [];
    if (!empty($assigned_by_ids) && !in_array(null, $assigned_by_ids)) {
        $user_check_sql = "SELECT id, name, role FROM users WHERE id IN (" . implode(',', $assigned_by_ids) . ")";
        $user_check_result = $conn->query($user_check_sql);
        
        while ($row = $user_check_result->fetch_assoc()) {
            $assigned_by_users[] = $row;
        }
    }
    
    echo json_encode([
        'success' => true,
        'tasks' => $tasks,
        'count' => count($tasks),
        'user_role' => $user_role,
        'debug_info' => [
            'user_id' => $search_user_id,
            'employee_name' => $user_data['name'],
            'assigned_by_ids_in_tasks' => $assigned_by_ids,
            'assigned_by_users_in_db' => $assigned_by_users
        ],
        'message' => 'Sub-department tasks fetched successfully'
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
