<?php
require 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

try {
    // Get form data
    $id = $_POST['id'] ?? null;
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $department = $_POST['department'] ?? '';
    $priority = $_POST['priority'] ?? '';
    $publish_date = $_POST['publish_date'] ?? '';
    $expiry_date = $_POST['expiry_date'] ?? '';
    $status = $_POST['status'] ?? 'Active';
    
    // Validate required fields
    if (empty($title) || empty($description)) {
        echo json_encode(['success' => false, 'error' => 'Title and description are required']);
        exit;
    }
    
    // Convert datetime-local to MySQL date format
    $start_date = null;
    if (!empty($publish_date)) {
        $start_date = date('Y-m-d', strtotime($publish_date));
    }
    
    $expiry_date_formatted = null;
    if (!empty($expiry_date)) {
        $expiry_date_formatted = date('Y-m-d', strtotime($expiry_date));
    }
    
    if ($id) {
        // Update existing notice
        $sql = "UPDATE notice_board SET title=?, description=?, department=?, priority=?, start_date=?, expiry_date=?, status=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssssi", $title, $description, $department, $priority, $start_date, $expiry_date_formatted, $status, $id);
        
        if ($stmt->execute()) {
            echo json_encode([
                'success' => true, 
                'message' => 'Notice updated successfully',
                'notice_id' => $id
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to update notice']);
        }
    } else {
        // Insert new notice
        $sql = "INSERT INTO notice_board (title, description, department, priority, start_date, expiry_date, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssss", $title, $description, $department, $priority, $start_date, $expiry_date_formatted, $status);
        
        if ($stmt->execute()) {
            $notice_id = $conn->insert_id;
            echo json_encode([
                'success' => true, 
                'message' => 'Notice created successfully',
                'notice_id' => $notice_id
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to save notice']);
        }
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}

$conn->close();
?>
