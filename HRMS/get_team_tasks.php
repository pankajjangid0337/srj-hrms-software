<?php
// Suppress all errors and warnings for clean JSON output
error_reporting(0);
ini_set('display_errors', 0);

session_start();
require_once 'db.php';
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    $hod_id = $_SESSION['user_id'];
    
    // Verify user is HOD from users table
    $hod_username = $_SESSION['username'];
    
    $check_hod_sql = "SELECT role FROM users WHERE id = ? AND role = 'HOD'";
    $check_stmt = $conn->prepare($check_hod_sql);
    $check_stmt->bind_param("i", $hod_id);
    $check_stmt->execute();
    $hod_result = $check_stmt->get_result();

    if ($hod_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Access denied. Only HODs can view team tasks.']);
        exit;
    }

    $hod_data = $hod_result->fetch_assoc();
    
    // Debug: Log HOD info (commented out to prevent JSON corruption)
    // error_log("Team Tasks Debug: HOD_ID=" . $hod_id . ", Username=" . $hod_username . ", Role=" . $hod_data['role']);

    // Fetch only HOD created tasks (assigned to employees)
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
                hod.name as hod_name,
                hod.designation as hod_designation,
                hod.username as hod_username,
                d.name as department_name
            FROM tasks t
            LEFT JOIN users hod ON t.assigned_by = hod.id
            LEFT JOIN departments d ON t.department_id = d.id
            WHERE t.assigned_by = ?
            ORDER BY t.created_at DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hod_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if (!$result) {
        throw new Exception('Database error: ' . $stmt->error);
    }

    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        // Format dates
        $from_date = $row['from_date'] ? date('Y-m-d', strtotime($row['from_date'])) : '';
        $due_date = $row['due_date'] ? date('Y-m-d', strtotime($row['due_date'])) : '';
        $in_progress_date = $row['in_progress_date'] ? date('Y-m-d', strtotime($row['in_progress_date'])) : '';
        $completed_date = $row['completed_date'] ? date('Y-m-d', strtotime($row['completed_date'])) : '';
        $created_at = $row['created_at'] ? date('Y-m-d H:i:s', strtotime($row['created_at'])) : '';

        // Get employee names from assigned_to field (comma-separated IDs)
        $assigned_to_ids = explode(',', $row['assigned_to']);
        $employee_names = [];
        $employee_designations = [];
        $employee_usernames = [];
        
        foreach ($assigned_to_ids as $emp_id) {
            $emp_id = trim($emp_id);
            if (empty($emp_id)) continue;
            
            // Get employee details from users table
            $emp_sql = "SELECT name, designation, username FROM users WHERE id = ? AND (role = 'Employee' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
            $emp_stmt = $conn->prepare($emp_sql);
            $emp_stmt->bind_param("i", $emp_id);
            $emp_stmt->execute();
            $emp_result = $emp_stmt->get_result();
            
            if ($emp_result->num_rows > 0) {
                $emp_data = $emp_result->fetch_assoc();
                $employee_names[] = $emp_data['name'];
                $employee_designations[] = $emp_data['designation'];
                $employee_usernames[] = $emp_data['username'];
            } else {
                // Fallback: Try employees table
                $emp_fallback_sql = "SELECT CONCAT(first_name, ' ', last_name) as name, designation, username FROM employees WHERE id = ? AND (role = 'Employee' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%')";
                $emp_fallback_stmt = $conn->prepare($emp_fallback_sql);
                $emp_fallback_stmt->bind_param("i", $emp_id);
                $emp_fallback_stmt->execute();
                $emp_fallback_result = $emp_fallback_stmt->get_result();
                
                if ($emp_fallback_result->num_rows > 0) {
                    $emp_fallback_data = $emp_fallback_result->fetch_assoc();
                    $employee_names[] = $emp_fallback_data['name'];
                    $employee_designations[] = $emp_fallback_data['designation'];
                    $employee_usernames[] = $emp_fallback_data['username'];
                } else {
                    $employee_names[] = 'Unknown Employee';
                    $employee_designations[] = '';
                    $employee_usernames[] = '';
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
            'department_id' => $row['department_id'],
            'from_date' => $from_date,
            'in_progress_date' => $in_progress_date,
            'due_date' => $due_date,
            'completed_date' => $completed_date,
            'created_at' => $created_at,
            'department' => $row['department'] ?? '',
            'attachments' => $row['attachments'] ?? '',
            'task_source' => 'HOD Task',
            'assigned_by_name' => $row['hod_name'] ?? 'You',
            'assigned_by_designation' => $row['hod_designation'] ?? '',
            'assigned_by_username' => $row['hod_username'] ?? '',
            'assigned_to_name' => implode(', ', $employee_names),
            'assigned_to_designation' => implode(', ', $employee_designations),
            'assigned_to_username' => implode(', ', $employee_usernames),
            'department_name' => $row['department_name'] ?? 'Unknown Department'
        ];
    }

    echo json_encode([
        'success' => true,
        'tasks' => $tasks,
        'count' => count($tasks),
        'hod_id' => $hod_id,
        'message' => 'Team tasks fetched successfully'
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
