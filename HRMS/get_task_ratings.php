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
    
    // Check if comment column exists for hod_rating_details
    $has_comment_column = false;
    $comment_check = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'comment'");
    if ($comment_check && $comment_check->num_rows > 0) {
        $has_comment_column = true;
    }
    
    $has_director_comment_column = false;
    $director_comment_check = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'director_comment'");
    if ($director_comment_check && $director_comment_check->num_rows > 0) {
        $has_director_comment_column = true;
    }
    
    $selectColumns = ['task_name', 'hod_self_percentage', 'director_percentage'];
    if ($has_comment_column) {
        $selectColumns[] = 'comment';
    }
    if ($has_director_comment_column) {
        $selectColumns[] = 'director_comment';
    }
    $columnsSql = implode(', ', $selectColumns);
    
    // Get individual task ratings for the specific rating ID
    $sql = "SELECT $columnsSql FROM hod_rating_details WHERE rating_id = ? ORDER BY id";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $task_ratings = [];
    while ($row = $result->fetch_assoc()) {
        // Use new structure with task_name and hod_self_percentage for HOD Self-Rating
        $task_name = $row['task_name'];
        $hod_self_percentage = $row['hod_self_percentage'] ?: 0;
        
        // Only include tasks that have actual task names
        if (!empty($task_name)) {
        $task_entry = [
            'question' => $task_name,
            'percentage' => (int)$hod_self_percentage,
            'task_name' => $task_name
        ];
        
        if ($has_comment_column) {
            $task_entry['comment'] = $row['comment'] ?? '';
        }
        if ($has_director_comment_column) {
            $task_entry['director_comment'] = $row['director_comment'] ?? '';
        }
        
        $task_ratings[] = $task_entry;
        }
    }
    
    $stmt->close();
    
    echo json_encode($task_ratings);
    
} catch (Exception $e) {
    error_log("Get Task Ratings Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} finally {
    $conn->close();
}
?>
