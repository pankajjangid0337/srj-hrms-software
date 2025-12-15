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
    
    // Debug logging
    error_log("My Tasks Debug: User_ID=" . $user_id . ", Username=" . ($_SESSION['username'] ?? 'Not set'));

    if (isset($_GET['id'])) {
        // Get single task (HOD assigned only)
        $id = intval($_GET['id']);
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
                    assigned_by_user.name as assigned_by_name,
                    assigned_by_user.designation as assigned_by_designation,
                    assigned_by_user.username as assigned_by_username,
                    d.name as department_name
                FROM tasks t
                LEFT JOIN users assigned_by_user ON t.assigned_by = assigned_by_user.id
                LEFT JOIN departments d ON t.department_id = d.id
                WHERE t.id = ? AND t.assigned_to = ? 
                AND (t.assigned_by IS NULL OR assigned_by_user.role = 'HOD')";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo json_encode(['success' => true, 'task' => $result->fetch_assoc()]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Task not found']);
        }
        $stmt->close();
    } else {
        // Get all tasks assigned to current user by HODs only (exclude HR tasks)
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
                    assigned_by_user.name as assigned_by_name,
                    assigned_by_user.designation as assigned_by_designation,
                    assigned_by_user.username as assigned_by_username,
                    d.name as department_name
                FROM tasks t
                LEFT JOIN users assigned_by_user ON t.assigned_by = assigned_by_user.id
                LEFT JOIN departments d ON t.department_id = d.id
                WHERE t.assigned_to = ? 
                AND (t.assigned_by IS NULL OR assigned_by_user.role = 'HOD')
                ORDER BY t.created_at DESC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $tasks = [];
        while ($row = $result->fetch_assoc()) {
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
                'assigned_by_name' => $row['assigned_by_name'] ?? 'Unknown',
                'assigned_by_designation' => $row['assigned_by_designation'] ?? '',
                'assigned_by_username' => $row['assigned_by_username'] ?? '',
                'department_name' => $row['department_name'] ?? 'Unknown Department'
            ];
        }
        
        // Debug: Log task count and details
        error_log("My Tasks Debug: Found " . count($tasks) . " tasks for User_ID=" . $user_id);
        foreach ($tasks as $task) {
            error_log("Task " . $task['id'] . ": " . $task['title'] . " (assigned_by: " . $task['assigned_by'] . ", assigned_by_name: " . $task['assigned_by_name'] . ")");
        }
        
        echo json_encode([
            'success' => true,
            'tasks' => $tasks,
            'count' => count($tasks)
        ]);
        $stmt->close();
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
} finally {
    if (isset($conn)) $conn->close();
}
?> 