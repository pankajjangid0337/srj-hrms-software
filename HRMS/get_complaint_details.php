<?php
require 'db.php';

header('Content-Type: application/json');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode([
        'success' => false,
        'error' => 'Invalid complaint ID'
    ]);
    exit;
}

$complaint_id = intval($_GET['id']);

try {
    // Get complaint details with employee information
    $sql = "SELECT c.*, u.name as employee_name, u.username 
            FROM complaints c 
            LEFT JOIN users u ON c.emp_id = u.id 
            WHERE c.id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $complaint_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $complaint = $result->fetch_assoc();
        
        // Format the data
        $formatted_complaint = [
            'id' => $complaint['id'],
            'emp_id' => $complaint['emp_id'],
            'employee_name' => $complaint['employee_name'] ?? 'Unknown Employee',
            'username' => $complaint['username'] ?? 'Unknown',
            'category' => $complaint['category'],
            'subject' => $complaint['subject'],
            'details' => $complaint['details'],
            'urgency' => $complaint['urgency'],
            'attachment' => $complaint['attachment'],
            'status' => $complaint['status'],
            'created_at' => date('M d, Y h:i A', strtotime($complaint['created_at'])),
            'reference_id' => 'CPT-' . date('Y', strtotime($complaint['created_at'])) . '-' . str_pad($complaint['id'], 5, '0', STR_PAD_LEFT)
        ];
        
        echo json_encode([
            'success' => true,
            'complaint' => $formatted_complaint
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Complaint not found'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
