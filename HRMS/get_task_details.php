<?php
// Get task details for a specific rating
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Suppress errors
error_reporting(0);
ini_set('display_errors', 0);

try {
    require_once 'db.php';
    
    $rating_id = $_GET['rating_id'] ?? null;
    
    if (!$rating_id) {
        throw new Exception('Rating ID is required');
    }
    
    // Get task details from hod_rating_details table
    $sql = "SELECT question, percentage, comment FROM hod_rating_details WHERE rating_id = ? ORDER BY id";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        $task_name = '';
        
        // Parse the comment to extract task name only
        if (!empty($row['comment'])) {
            if (strpos($row['comment'], 'Task: ') === 0) {
                $task_name = trim(substr($row['comment'], 6));
                
                // Remove description part if it exists
                if (strpos($task_name, ' Description:') !== false) {
                    $task_name = trim(substr($task_name, 0, strpos($task_name, ' Description:')));
                }
            }
        }
        
        $tasks[] = [
            'question' => $row['question'],
            'percentage' => $row['percentage'],
            'task_name' => $task_name
        ];
    }
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'tasks' => $tasks,
        'count' => count($tasks)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'tasks' => []
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>