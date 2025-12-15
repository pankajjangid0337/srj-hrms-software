<?php
session_start();
header('Content-Type: application/json');
require 'db.php';

try {
    $rating_id = $_GET['rating_id'] ?? null;
    
    if (!$rating_id) {
        echo json_encode(['success' => false, 'error' => 'Rating ID not provided']);
        exit;
    }
    
    // Get HR/Director task ratings from hod_rating_details table
    $has_director_comment = false;
    $director_comment_check = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'director_comment'");
    if ($director_comment_check && $director_comment_check->num_rows > 0) {
        $has_director_comment = true;
    }
    
    $columns = ['task_name', 'hod_self_percentage', 'director_percentage'];
    if ($has_director_comment) {
        $columns[] = 'director_comment';
    }
    $columnsSql = implode(', ', $columns);
    
    $sql = "SELECT $columnsSql FROM hod_rating_details WHERE rating_id = ? ORDER BY id";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $task_ratings = [];
    while ($row = $result->fetch_assoc()) {
        // Use task_name and director_percentage for HR/Director Rating
        $task_name = $row['task_name'];
        $director_percentage = $row['director_percentage'] ?: 0;
        
        // Only include tasks that have actual task names
        if (!empty($task_name)) {
            $task_entry = [
                'question' => $task_name,
                'percentage' => (int)$director_percentage,
                'task_name' => $task_name
            ];
            
            if ($has_director_comment) {
                $task_entry['director_comment'] = $row['director_comment'] ?? '';
            }
            
            $task_ratings[] = $task_entry;
        }
    }
    $stmt->close();
    
    echo json_encode($task_ratings);
    
} catch (Exception $e) {
    error_log("Get HR Task Ratings Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} finally {
    $conn->close();
}
?>
