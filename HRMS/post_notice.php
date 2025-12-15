<?php
require 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notice_title = trim($_POST['notice_title'] ?? '');
    
    if (empty($notice_title)) {
        echo json_encode(['success' => false, 'error' => 'Notice title is required']);
        exit;
    }
    
    try {
        $stmt = $conn->prepare("INSERT INTO notices (notice_title) VALUES (?)");
        $stmt->bind_param("s", $notice_title);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Notice posted successfully']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to post notice']);
        }
        
        $stmt->close();
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}

$conn->close();
?>
