<?php
header('Content-Type: application/json');
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'error' => 'User not logged in'
    ]);
    exit;
}

require_once 'db.php';

try {
    $user_id = $_SESSION['user_id'];
    $username = $_SESSION['username'];
    $employee_id = isset($_SESSION['employee_id']) ? $_SESSION['employee_id'] : null;
    
    // Get user's role and department - check both users and employees tables
    $check_user_sql = "SELECT id, name, role, designation, department_id FROM users WHERE id = ? AND (role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role = 'Employee' OR role = 'sub-hod/employee' OR role = 'Head')";
    $check_stmt = $conn->prepare($check_user_sql);
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $user_result = $check_stmt->get_result();
    
    $user_data = null;
    $user_role = null;
    $department_id = null;
    $department_name = null;
    
    if ($user_result->num_rows > 0) {
        $user_data = $user_result->fetch_assoc();
        $user_role = $user_data['role'];
        $department_id = $user_data['department_id'];
        
        // Get department name from departments table
        if ($department_id) {
            $dept_sql = "SELECT name FROM departments WHERE id = ?";
            $dept_stmt = $conn->prepare($dept_sql);
            $dept_stmt->bind_param("i", $department_id);
            $dept_stmt->execute();
            $dept_result = $dept_stmt->get_result();
            if ($dept_result->num_rows > 0) {
                $dept_row = $dept_result->fetch_assoc();
                $department_name = $dept_row['name'];
            }
            $dept_stmt->close();
        }
    } else {
        // Check employees table
        $check_emp_sql = "SELECT id, first_name, last_name, role, designation, department FROM employees WHERE id = ? AND (role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%' OR role = 'Employee' OR role = 'sub-hod/employee' OR role = 'Head')";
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
            $department_name = $emp_data['department'];
        }
        $check_emp_stmt->close();
    }
    
    if (!$user_data) {
        echo json_encode([
            'success' => false,
            'error' => 'Access denied. Only Head/Sub-department users can access this data.'
        ]);
        exit;
    }
    
    // Determine department from role if not found
    if (!$department_name && $user_role) {
        if (strpos($user_role, 'HBM-') === 0) {
            $department_name = 'HBM';
        } elseif (strpos($user_role, 'HSM-') === 0) {
            $department_name = 'HSM';
        } elseif (strpos($user_role, 'PTM-') === 0) {
            $department_name = 'PTM';
        } elseif (strpos($user_role, 'SMS-') === 0) {
            $department_name = 'SMS';
        }
    }
    
    // Get team members count (employees from same department, excluding the current user)
    $team_members_count = 0;
    if ($department_name) {
        // Count from employees table (exclude current user by id and username)
        if ($username) {
            $employees_sql = "SELECT COUNT(*) as count FROM employees WHERE department = ? AND role NOT IN ('Admin', 'Director', 'HR', 'HOD') AND id != ? AND (username IS NULL OR username != ?)";
            $employees_stmt = $conn->prepare($employees_sql);
            $employees_stmt->bind_param("sis", $department_name, $user_id, $username);
        } else {
            $employees_sql = "SELECT COUNT(*) as count FROM employees WHERE department = ? AND role NOT IN ('Admin', 'Director', 'HR', 'HOD') AND id != ?";
            $employees_stmt = $conn->prepare($employees_sql);
            $employees_stmt->bind_param("si", $department_name, $user_id);
        }
        $employees_stmt->execute();
        $employees_result = $employees_stmt->get_result();
        $employees_count = (int)($employees_result->fetch_assoc()['count'] ?? 0);
        $employees_stmt->close();
        
        // Count from users table (excluding duplicates and current user)
        if ($department_id) {
            if ($username) {
                $users_sql = "SELECT COUNT(*) as count FROM users WHERE department_id = ? AND role NOT LIKE '%HOD%' AND role NOT IN ('Admin', 'Director', 'HR') AND id != ? AND username != ? AND username NOT IN (SELECT username FROM employees WHERE username IS NOT NULL AND username != '')";
                $users_stmt = $conn->prepare($users_sql);
                $users_stmt->bind_param("iis", $department_id, $user_id, $username);
            } else {
                $users_sql = "SELECT COUNT(*) as count FROM users WHERE department_id = ? AND role NOT LIKE '%HOD%' AND role NOT IN ('Admin', 'Director', 'HR') AND id != ? AND username NOT IN (SELECT username FROM employees WHERE username IS NOT NULL AND username != '')";
                $users_stmt = $conn->prepare($users_sql);
                $users_stmt->bind_param("ii", $department_id, $user_id);
            }
            $users_stmt->execute();
            $users_result = $users_stmt->get_result();
            $users_count = (int)($users_result->fetch_assoc()['count'] ?? 0);
            $users_stmt->close();
        } else {
            $users_count = 0;
        }
        
        $team_members_count = $employees_count + $users_count;
    }
    
    // Get tasks assigned to this user (using FIND_IN_SET to match user_id or employee_id in assigned_to)
    // Pending tasks count
    $pending_tasks_count = 0;
    if ($employee_id) {
        $pending_sql = "SELECT COUNT(*) as count FROM tasks WHERE (FIND_IN_SET(?, assigned_to) > 0 OR FIND_IN_SET(?, assigned_to) > 0) AND status IN ('Pending', 'Open', 'Assigned')";
        $pending_stmt = $conn->prepare($pending_sql);
        $pending_stmt->bind_param("ii", $user_id, $employee_id);
        $pending_stmt->execute();
        $pending_result = $pending_stmt->get_result();
        $pending_tasks_count = (int)($pending_result->fetch_assoc()['count'] ?? 0);
        $pending_stmt->close();
    } else {
        $pending_sql = "SELECT COUNT(*) as count FROM tasks WHERE FIND_IN_SET(?, assigned_to) > 0 AND status IN ('Pending', 'Open', 'Assigned')";
        $pending_stmt = $conn->prepare($pending_sql);
        $pending_stmt->bind_param("i", $user_id);
        $pending_stmt->execute();
        $pending_result = $pending_stmt->get_result();
        $pending_tasks_count = (int)($pending_result->fetch_assoc()['count'] ?? 0);
        $pending_stmt->close();
    }
    
    // Completed tasks count
    $completed_tasks_count = 0;
    if ($employee_id) {
        $completed_sql = "SELECT COUNT(*) as count FROM tasks WHERE (FIND_IN_SET(?, assigned_to) > 0 OR FIND_IN_SET(?, assigned_to) > 0) AND status IN ('Completed', 'Done')";
        $completed_stmt = $conn->prepare($completed_sql);
        $completed_stmt->bind_param("ii", $user_id, $employee_id);
        $completed_stmt->execute();
        $completed_result = $completed_stmt->get_result();
        $completed_tasks_count = (int)($completed_result->fetch_assoc()['count'] ?? 0);
        $completed_stmt->close();
    } else {
        $completed_sql = "SELECT COUNT(*) as count FROM tasks WHERE FIND_IN_SET(?, assigned_to) > 0 AND status IN ('Completed', 'Done')";
        $completed_stmt = $conn->prepare($completed_sql);
        $completed_stmt->bind_param("i", $user_id);
        $completed_stmt->execute();
        $completed_result = $completed_stmt->get_result();
        $completed_tasks_count = (int)($completed_result->fetch_assoc()['count'] ?? 0);
        $completed_stmt->close();
    }
    
    // In Progress tasks count
    $in_progress_tasks_count = 0;
    if ($employee_id) {
        $in_progress_sql = "SELECT COUNT(*) as count FROM tasks WHERE (FIND_IN_SET(?, assigned_to) > 0 OR FIND_IN_SET(?, assigned_to) > 0) AND status = 'In Progress'";
        $in_progress_stmt = $conn->prepare($in_progress_sql);
        $in_progress_stmt->bind_param("ii", $user_id, $employee_id);
        $in_progress_stmt->execute();
        $in_progress_result = $in_progress_stmt->get_result();
        $in_progress_tasks_count = (int)($in_progress_result->fetch_assoc()['count'] ?? 0);
        $in_progress_stmt->close();
    } else {
        $in_progress_sql = "SELECT COUNT(*) as count FROM tasks WHERE FIND_IN_SET(?, assigned_to) > 0 AND status = 'In Progress'";
        $in_progress_stmt = $conn->prepare($in_progress_sql);
        $in_progress_stmt->bind_param("i", $user_id);
        $in_progress_stmt->execute();
        $in_progress_result = $in_progress_stmt->get_result();
        $in_progress_tasks_count = (int)($in_progress_result->fetch_assoc()['count'] ?? 0);
        $in_progress_stmt->close();
    }
    
    $check_stmt->close();
    
    echo json_encode([
        'success' => true,
        'team_members_count' => $team_members_count,
        'pending_tasks_count' => $pending_tasks_count,
        'completed_tasks_count' => $completed_tasks_count,
        'in_progress_tasks_count' => $in_progress_tasks_count
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} finally {
    $conn->close();
}
?>

