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

    // Use session user_id directly (should be the HOD's user_id from users table)
    $hod_id = $_SESSION['user_id'];
    
    // Debug logging
    error_log("HOD Tasks Debug: HOD_ID=" . $hod_id . ", Username=" . ($_SESSION['username'] ?? 'Not set') . ", Session user_id=" . ($_SESSION['user_id'] ?? 'Not set') . ", Session employee_id=" . ($_SESSION['employee_id'] ?? 'Not set'));
    
    // Verify user is HOD - check both users and employees tables
    $check_hod_sql = "SELECT role, department_id, id FROM users WHERE id = ?";
    $check_stmt = $conn->prepare($check_hod_sql);
    $check_stmt->bind_param("i", $hod_id);
    $check_stmt->execute();
    $hod_result = $check_stmt->get_result();

    $is_hod = false;
    $department_id = null;
    $actual_hod_id = $hod_id;

    if ($hod_result->num_rows > 0) {
        $hod_data = $hod_result->fetch_assoc();
        if ($hod_data['role'] === 'HOD' || strpos($hod_data['role'], 'HBM-') === 0 || strpos($hod_data['role'], 'HSM-') === 0 || strpos($hod_data['role'], 'PTM-') === 0 || strpos($hod_data['role'], 'SMS-') === 0) {
            $is_hod = true;
            $department_id = $hod_data['department_id'];
            $actual_hod_id = $hod_data['id']; // Use the actual ID from users table
        }
    } else {
        // Check employees table
        $check_emp_sql = "SELECT role, department, id FROM employees WHERE id = ? AND (role LIKE '%HOD%' OR designation = 'HOD' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
        $check_emp_stmt = $conn->prepare($check_emp_sql);
        $check_emp_stmt->bind_param("i", $hod_id);
        $check_emp_stmt->execute();
        $emp_result = $check_emp_stmt->get_result();
        
        if ($emp_result->num_rows > 0) {
            $emp_data = $emp_result->fetch_assoc();
            $is_hod = true;
            $department_id = $emp_data['department'];
            $actual_hod_id = $emp_data['id']; // Use the actual ID from employees table
        }
        $check_emp_stmt->close();
    }

    if (!$is_hod) {
        echo json_encode(['success' => false, 'message' => 'Access denied. Only HODs can view tasks.']);
        exit;
    }

    if (!$department_id) {
        // Instead of failing, allow HOD to see tasks assigned to them directly
        // This handles cases where HODs don't have departments assigned yet
        $department_id = null;
    }

    // Fetch tasks assigned TO the HOD (Director/HR assigned tasks)
    // Use actual_hod_id for query to match tasks properly
    $sql = "SELECT 
                t.id,
                t.title,
                t.description,
                t.status,
                t.priority,
                t.assigned_to,
                t.assigned_by,
                t.department_id,
                t.from_date,
                t.in_progress_date,
                t.due_date,
                t.completed_date,
                t.created_at,
                t.department,
                t.attachments,
                COALESCE(hr.name, CONCAT(hr_emp.first_name, ' ', hr_emp.last_name)) as hr_name,
                COALESCE(hr.designation, hr_emp.designation) as hr_designation,
                COALESCE(hr.username, hr_emp.username) as hr_username,
                COALESCE(hod.name, CONCAT(hod_emp.first_name, ' ', hod_emp.last_name)) as hod_name,
                COALESCE(hod.designation, hod_emp.designation) as hod_designation,
                COALESCE(hod.username, hod_emp.username) as hod_username,
                COALESCE(emp.name, CONCAT(emp_emp.first_name, ' ', emp_emp.last_name)) as employee_name,
                COALESCE(emp.designation, emp_emp.designation) as employee_designation,
                COALESCE(emp.username, emp_emp.username) as employee_username,
                d.name as department_name
            FROM tasks t
            LEFT JOIN users hr ON t.assigned_by = hr.id
            LEFT JOIN employees hr_emp ON t.assigned_by = hr_emp.id
            LEFT JOIN users hod ON t.assigned_to = hod.id
            LEFT JOIN employees hod_emp ON t.assigned_to = hod_emp.id
            LEFT JOIN users emp ON t.assigned_to = emp.id
            LEFT JOIN employees emp_emp ON t.assigned_to = emp_emp.id
            LEFT JOIN departments d ON t.department_id = d.id
            WHERE (FIND_IN_SET(?, t.assigned_to) > 0 OR CAST(t.assigned_to AS CHAR) = CAST(? AS CHAR) OR CAST(t.assigned_to AS CHAR) = ?)
            AND (hr.role IN ('Director', 'HR') OR hr.role LIKE 'Admin%' OR hr_emp.role IN ('Director', 'HR') OR hr_emp.role LIKE 'Admin%' OR hr.role IS NULL OR hr_emp.role IS NULL)
            ORDER BY t.created_at DESC";

    $stmt = $conn->prepare($sql);
    $hod_id_str = (string)$actual_hod_id; // Convert to string for CAST comparison
    $stmt->bind_param("iis", $actual_hod_id, $actual_hod_id, $hod_id_str);
    $stmt->execute();
    $result = $stmt->get_result();

    if (!$result) {
        throw new Exception('Database error: ' . $stmt->error);
    }
    
    // Debug: Log task count
    error_log("HOD Tasks Debug: Found " . $result->num_rows . " tasks for HOD_ID=" . $actual_hod_id . " (original_hod_id=" . $hod_id . ")");

    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        // Determine task source and type
        $task_source = '';
        $assigned_by_name = '';
        $assigned_to_name = '';
        
        if ($row['assigned_by'] == $hod_id) {
            // HOD created this task
            $task_source = 'HOD Task';
            $assigned_by_name = $row['hod_name'] ?? 'You';
            $assigned_to_name = $row['employee_name'] ?? 'Unknown Employee';
        } else {
            // HR assigned this task to HOD
            $task_source = 'HR Task';
            $assigned_by_name = $row['hr_name'] ?? 'Unknown HR';
            $assigned_to_name = $row['hod_name'] ?? 'You';
        }

        // Format dates
        $from_date = $row['from_date'] ? date('Y-m-d', strtotime($row['from_date'])) : '';
        $due_date = $row['due_date'] ? date('Y-m-d', strtotime($row['due_date'])) : '';
        $in_progress_date = $row['in_progress_date'] ? date('Y-m-d', strtotime($row['in_progress_date'])) : '';
        $completed_date = $row['completed_date'] ? date('Y-m-d', strtotime($row['completed_date'])) : '';
        $created_at = $row['created_at'] ? date('Y-m-d H:i:s', strtotime($row['created_at'])) : '';

        $tasks[] = [
            'id' => $row['id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'status' => $row['status'],
            'priority' => $row['priority'],
            'assigned_to' => $row['assigned_to'],
            'assigned_by' => $row['assigned_by'],
            'department_id' => $row['department_id'],
            'from_date' => $from_date,
            'in_progress_date' => $in_progress_date,
            'due_date' => $due_date,
            'completed_date' => $completed_date,
            'created_at' => $created_at,
            'department' => $row['department'] ?? '',
            'attachments' => $row['attachments'] ?? '',
            'task_source' => $task_source,
            'assigned_by_name' => $assigned_by_name,
            'assigned_by_designation' => $row['hr_designation'] ?? $row['hod_designation'] ?? '',
            'assigned_by_username' => $row['hr_username'] ?? $row['hod_username'] ?? '',
            'assigned_to_name' => $assigned_to_name,
            'assigned_to_designation' => $row['employee_designation'] ?? $row['hod_designation'] ?? '',
            'assigned_to_username' => $row['employee_username'] ?? $row['hod_username'] ?? '',
            'department_name' => $row['department_name'] ?? 'Unknown Department'
        ];
    }

    echo json_encode([
        'success' => true,
        'tasks' => $tasks,
        'count' => count($tasks),
        'hod_id' => $hod_id,
        'department_id' => $department_id,
        'message' => 'Tasks fetched successfully for HOD',
        'timestamp' => time(),
        'debug' => 'Fresh data fetched at ' . date('Y-m-d H:i:s'),
        'debug_info' => [
            'session_user_id' => $_SESSION['user_id'] ?? null,
            'session_employee_id' => $_SESSION['employee_id'] ?? null,
            'original_hod_id' => $hod_id,
            'actual_hod_id_used' => $actual_hod_id,
            'query_executed' => true,
            'tasks_found' => count($tasks),
            'department_id' => $department_id
        ]
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
} finally {
    if (isset($check_stmt)) $check_stmt->close();
    if (isset($stmt)) $stmt->close();
    $conn->close();
}
?>
