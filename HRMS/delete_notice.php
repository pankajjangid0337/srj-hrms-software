<?php
require 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

try {
    // Get notice ID
    $id = $_POST['id'] ?? null;
    
    if (!$id) {
        echo json_encode(['success' => false, 'error' => 'Notice ID is required']);
        exit;
    }
    
    // Delete notice from database
    $sql = "DELETE FROM notice_board WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo json_encode([
                'success' => true, 
                'message' => 'Notice deleted successfully'
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Notice not found']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to delete notice']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}

$conn->close();
?>
