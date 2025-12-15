<?php
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
require 'db.php';

try {
    // Get HOD ID from session or parameter
    $hod_id = $_SESSION['user_id'] ?? $_GET['hod_id'] ?? null;
    
    if (!$hod_id) {
        echo json_encode(['success' => false, 'error' => 'HOD ID not provided']);
        exit;
    }
    
    // First try to get tasks from tasks table (hod_tasks.html)
    $sql_tasks = "SELECT DISTINCT t.title as question, 10 as percentage, t.title as task_name
                  FROM tasks t
                  WHERE t.assigned_to = ? 
                  AND t.status != 'deleted'
                  ORDER BY t.id";
    
    $stmt = $conn->prepare($sql_tasks);
    $stmt->bind_param("i", $hod_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        $tasks[] = [
            'question' => $row['question'],
            'percentage' => $row['percentage'],
            'task_name' => $row['task_name']
        ];
    }
    $stmt->close();
    
    // If no tasks from tasks table, fallback to rating_details table
    if (empty($tasks)) {
        $sql_rating = "SELECT DISTINCT rd.question, rd.percentage, rd.comment 
                       FROM rating_details rd
                       JOIN ratings r ON rd.rating_id = r.id
                       WHERE r.employee_id = ? 
                       AND rd.comment IS NOT NULL 
                       AND rd.comment != ''
                       ORDER BY rd.id";
        
        $stmt = $conn->prepare($sql_rating);
        $stmt->bind_param("i", $hod_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            // Extract task name from comment (remove "Task: " prefix if present)
            $task_name = $row['comment'];
            if (strpos($task_name, 'Task: ') === 0) {
                $task_name = substr($task_name, 6); // Remove "Task: " prefix
            }
            
            $tasks[] = [
                'question' => $row['question'],
                'percentage' => $row['percentage'],
                'task_name' => $task_name
            ];
        }
        $stmt->close();
    }
    
    $conn->close();
    
    echo json_encode([
        'success' => true,
        'tasks' => $tasks,
        'count' => count($tasks)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
