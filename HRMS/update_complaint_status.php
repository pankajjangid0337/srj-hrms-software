<?php
require 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $complaint_id = $_POST['complaint_id'] ?? '';
    $status = $_POST['status'] ?? '';
    
    if (empty($complaint_id) || empty($status)) {
        echo json_encode(['success' => false, 'error' => 'Complaint ID and status are required']);
        exit;
    }
    
    // Validate status
    $valid_statuses = ['Pending', 'In Progress', 'Resolved', 'Closed'];
    if (!in_array($status, $valid_statuses)) {
        echo json_encode(['success' => false, 'error' => 'Invalid status']);
        exit;
    }
    
    try {
        $stmt = $conn->prepare("UPDATE complaints SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $complaint_id);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'Complaint status updated successfully']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Complaint not found']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to update complaint status']);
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
