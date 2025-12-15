<?php
header('Content-Type: application/json');
session_start();

// Check if user is logged in as HOD
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'HOD') {
    echo json_encode([
        'success' => false,
        'error' => 'Access denied. Only HODs can access this data.'
    ]);
    exit;
}

require_once 'db.php';

try {
    $hod_id = $_SESSION['user_id'];
    $hod_username = $_SESSION['username'];
    
    // Get HOD's department information
    $hod_sql = "SELECT department_id FROM users WHERE id = ? AND role = 'HOD'";
    $hod_stmt = $conn->prepare($hod_sql);
    $hod_stmt->bind_param("i", $hod_id);
    $hod_stmt->execute();
    $hod_result = $hod_stmt->get_result();
    
    if ($hod_result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'error' => 'HOD not found'
        ]);
        exit;
    }
    
    $hod_data = $hod_result->fetch_assoc();
    $department_id = $hod_data['department_id'];
    
    // Get total team members count (from employees table and users table)
    // First, get department name from department_id
    $dept_sql = "SELECT name FROM departments WHERE id = ?";
    $dept_stmt = $conn->prepare($dept_sql);
    $dept_stmt->bind_param("i", $department_id);
    $dept_stmt->execute();
    $dept_result = $dept_stmt->get_result();
    $dept_row = $dept_result->fetch_assoc();
    $department_name = $dept_row['name'] ?? null;
    $dept_stmt->close();
    
    // Count from employees table (has proper department data)
    $employees_count = 0;
    if ($department_name) {
        $employees_sql = "SELECT COUNT(*) as count FROM employees WHERE department = ? AND role NOT IN ('Admin', 'Director', 'HR', 'HOD')";
        $employees_stmt = $conn->prepare($employees_sql);
        $employees_stmt->bind_param("s", $department_name);
        $employees_stmt->execute();
        $employees_result = $employees_stmt->get_result();
        $employees_count = (int)($employees_result->fetch_assoc()['count'] ?? 0);
        $employees_stmt->close();
    }
    
    // Count from users table (HBM heads and other users not in employees table)
    $users_sql = "SELECT COUNT(*) as count FROM users WHERE department_id = ? AND role NOT LIKE '%HOD%' AND role NOT IN ('Admin', 'Director', 'HR') AND username NOT IN (SELECT username FROM employees WHERE username IS NOT NULL AND username != '')";
        $users_stmt = $conn->prepare($users_sql);
        $users_stmt->bind_param("i", $department_id);
        $users_stmt->execute();
        $users_result = $users_stmt->get_result();
        $users_count = (int)($users_result->fetch_assoc()['count'] ?? 0);
        $users_stmt->close();
    
    // Total team members = employees + users (excluding duplicates)
    $team_members_count = $employees_count + $users_count;
    
    // Get tasks completed count (tasks assigned by HOD OR assigned to HOD that are completed)
    $tasks_completed_sql = "SELECT COUNT(*) as tasks_completed_count FROM tasks WHERE (assigned_by = ? OR assigned_to = ?) AND status IN ('Completed', 'Done')";
    $tasks_completed_stmt = $conn->prepare($tasks_completed_sql);
    $tasks_completed_stmt->bind_param("ii", $hod_id, $hod_id);
    $tasks_completed_stmt->execute();
    $tasks_completed_result = $tasks_completed_stmt->get_result();
    $tasks_completed_count = (int)($tasks_completed_result->fetch_assoc()['tasks_completed_count'] ?? 0);
    
    // Get pending tasks count (tasks assigned by HOD OR assigned to HOD that are pending)
    $pending_tasks_sql = "SELECT COUNT(*) as pending_tasks_count FROM tasks WHERE (assigned_by = ? OR assigned_to = ?) AND status IN ('Pending', 'In Progress', 'Open', 'Assigned')";
    $pending_tasks_stmt = $conn->prepare($pending_tasks_sql);
    $pending_tasks_stmt->bind_param("ii", $hod_id, $hod_id);
    $pending_tasks_stmt->execute();
    $pending_tasks_result = $pending_tasks_stmt->get_result();
    $pending_tasks_count = (int)($pending_tasks_result->fetch_assoc()['pending_tasks_count'] ?? 0);
    
    // Get notices count
    $notices_sql = "SELECT COUNT(*) as notices_count FROM notices";
    $notices_stmt = $conn->prepare($notices_sql);
    $notices_stmt->execute();
    $notices_result = $notices_stmt->get_result();
    $notices_count = (int)($notices_result->fetch_assoc()['notices_count'] ?? 0);
    
    // Get active team members count (same as team members for now)
    $active_team_members_count = $team_members_count;
    
    echo json_encode([
        'success' => true,
        'team_members_count' => $team_members_count,
        'tasks_completed_count' => $tasks_completed_count,
        'pending_tasks_count' => $pending_tasks_count,
        'notices_count' => $notices_count,
        'active_team_members_count' => $active_team_members_count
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
