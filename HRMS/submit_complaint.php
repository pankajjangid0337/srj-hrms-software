<?php
require 'db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form data
    $emp_id = $_POST['emp_id'] ?? '';
    $category = trim($_POST['category'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $details = trim($_POST['details'] ?? '');
    $urgency = $_POST['urgency'] ?? 'low';
    $attachment = $_POST['attachment'] ?? '';
    
    // Validation
    if (empty($emp_id) || empty($category) || empty($subject) || empty($details)) {
        echo json_encode(['success' => false, 'error' => 'All required fields must be filled']);
        exit;
    }
    
    if (strlen($subject) > 255) {
        echo json_encode(['success' => false, 'error' => 'Subject is too long']);
        exit;
    }
    
    if (strlen($details) > 2000) {
        echo json_encode(['success' => false, 'error' => 'Details exceed 2000 character limit']);
        exit;
    }
    
    try {
        $stmt = $conn->prepare("INSERT INTO complaints (emp_id, category, subject, details, urgency, attachment, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
        $stmt->bind_param("isssss", $emp_id, $category, $subject, $details, $urgency, $attachment);
        
        if ($stmt->execute()) {
            $complaint_id = $conn->insert_id;
            echo json_encode([
                'success' => true, 
                'message' => 'Complaint submitted successfully',
                'complaint_id' => $complaint_id,
                'reference_id' => 'CPT-' . date('Y') . '-' . str_pad($complaint_id, 5, '0', STR_PAD_LEFT)
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to submit complaint']);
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
