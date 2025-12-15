<?php
session_start();
require_once 'db.php';
header('Content-Type: application/json');

try {
    if (!isset($_GET['id']) || empty($_GET['id'])) {
        echo json_encode(['success' => false, 'message' => 'Rating ID is required.']);
        exit;
    }

    $rating_id = intval($_GET['id']);
    
    // Get rating details with individual tasks
    $sql = "SELECT 
                r.id,
                r.employee_id,
                r.employee_name,
                r.total_percentage,
                r.self_percentage,
                r.hr_percentage,
                r.rating_date,
                r.created_at,
                r.task_name
            FROM ratings r
            WHERE r.id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        
        // Parse tasks from task_name field
        $tasks = [];
        if (!empty($row['task_name'])) {
            // Split task names by comma and create tasks
            $task_names = explode(',', $row['task_name']);
            $total_percentage = $row['self_percentage'] ?: $row['hr_percentage'] ?: 0;
            $task_count = count($task_names);
            $avg_percentage = $task_count > 0 ? round($total_percentage / $task_count) : 0;
            
            foreach ($task_names as $index => $task_name) {
                $tasks[] = [
                    'id' => $index + 1,
                    'task_name' => trim($task_name),
                    'percentage' => $avg_percentage,
                    'comment' => ''
                ];
            }
        }
        
        echo json_encode([
            'success' => true,
            'rating' => [
                'id' => $row['id'],
                'employee_id' => $row['employee_id'],
                'employee_name' => $row['employee_name'],
                'total_percentage' => $row['total_percentage'],
                'self_percentage' => $row['self_percentage'],
                'hr_percentage' => $row['hr_percentage'],
                'rating_date' => $row['rating_date'],
                'created_at' => $row['created_at']
            ],
            'tasks' => $tasks
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Rating not found.']);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
} finally {
    $conn->close();
}
?>
