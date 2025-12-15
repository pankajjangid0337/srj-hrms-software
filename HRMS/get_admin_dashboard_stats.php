<?php
header('Content-Type: application/json');
include 'db.php';

try {
    // Get total pending tasks count (map common pending-like statuses)
    $pending_tasks_sql = "SELECT COUNT(*) as pending_tasks_count FROM tasks WHERE status IN ('Pending', 'In Progress', 'Open', 'Assigned')";
    $pending_tasks_result = $conn->query($pending_tasks_sql);
    $pending_tasks_count = (int)($pending_tasks_result->fetch_assoc()['pending_tasks_count'] ?? 0);

    // Get total completed tasks count (map common completed-like statuses)
    $completed_tasks_sql = "SELECT COUNT(*) as completed_tasks_count FROM tasks WHERE status IN ('Completed', 'Done')";
    $completed_tasks_result = $conn->query($completed_tasks_sql);
    $completed_tasks_count = (int)($completed_tasks_result->fetch_assoc()['completed_tasks_count'] ?? 0);

    // Get total complaints count
    $total_complaints_sql = "SELECT COUNT(*) as total_complaints_count FROM complaints";
    $total_complaints_result = $conn->query($total_complaints_sql);
    $total_complaints_count = $total_complaints_result->fetch_assoc()['total_complaints_count'];

    // Get total employees count (exclude admin/management-only roles)
    // Adjust this list as needed for your installation
    $total_employees_sql = "SELECT COUNT(*) as total_employees_count FROM users 
                            WHERE role IS NOT NULL AND role <> '' 
                            AND role NOT IN ('Admin', 'Director', 'HR', 'Super Admin')";
    $total_employees_result = $conn->query($total_employees_sql);
    $total_employees_count = (int)($total_employees_result->fetch_assoc()['total_employees_count'] ?? 0);

    // Get employees on leave today
    $on_leave_sql = "SELECT COUNT(*) as on_leave_count FROM leave_applications 
                     WHERE status = 'Approved' 
                     AND CURDATE() BETWEEN from_date AND to_date";
    $on_leave_result = $conn->query($on_leave_sql);
    $on_leave_count = $on_leave_result->fetch_assoc()['on_leave_count'];

    echo json_encode([
        'success' => true,
        'pending_tasks_count' => (int)$pending_tasks_count,
        'completed_tasks_count' => (int)$completed_tasks_count,
        'total_complaints_count' => (int)$total_complaints_count,
        'total_employees_count' => (int)$total_employees_count,
        'on_leave_count' => (int)$on_leave_count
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
