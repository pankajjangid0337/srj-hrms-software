<?php
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Rating ID required']);
    exit;
}

$ratingId = $_GET['id'];

// Check if hod_rating_details table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'hod_rating_details'");
if ($tableCheck->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'hod_rating_details table does not exist', 'available_tables' => []]);
    exit;
}

// Check table structure
$structureResult = $conn->query("DESCRIBE hod_rating_details");
$columns = [];
while ($col = $structureResult->fetch_assoc()) {
    $columns[] = $col['Field'];
}

// Use correct column names from the updated database
$hasCommentColumn = in_array('comment', $columns, true);
$hasDirectorCommentColumn = in_array('director_comment', $columns, true);
$selectColumns = "id, rating_id, task_name, director_percentage, hod_self_percentage";
if ($hasCommentColumn) {
    $selectColumns .= ", comment";
}
if ($hasDirectorCommentColumn) {
    $selectColumns .= ", director_comment";
}
$sql = "SELECT {$selectColumns} FROM hod_rating_details WHERE rating_id = ? ORDER BY id";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $ratingId);
$stmt->execute();
$result = $stmt->get_result();

$tasks = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $task = [
            'id' => count($tasks) + 1,
            'task_name' => $row['task_name'], // Use task_name field directly
            'director_percentage' => $row['director_percentage'], // Director rating
            'hod_self_percentage' => $row['hod_self_percentage'], // HOD self rating
            'comment' => $hasCommentColumn ? ($row['comment'] ?? '') : '',
            'director_comment' => $hasDirectorCommentColumn ? ($row['director_comment'] ?? '') : ''
        ];
        
        $tasks[] = $task;
    }
    
    echo json_encode([
        'success' => true, 
        'tasks' => $tasks,
        'source' => 'hod_rating_details_table'
    ]);
} else {
    // No individual ratings found, return fallback data
    echo json_encode([
        'success' => false, 
        'message' => 'No individual task ratings found in hod_rating_details table',
        'fallback_needed' => true,
        'rating_id' => $ratingId
    ]);
}

$conn->close();
?>
