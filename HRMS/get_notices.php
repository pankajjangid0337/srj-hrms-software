<?php
require 'db.php';

header('Content-Type: application/json');

try {
    // Get notices from database
    $sql = "SELECT * FROM notice_board ORDER BY start_date DESC";
    
    $result = $conn->query($sql);
    
    $notices = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $notices[] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'description' => $row['description'],
                'department' => $row['department'],
                'priority' => $row['priority'],
                'start_date' => $row['start_date'],
                'expiry_date' => $row['expiry_date'],
                'status' => $row['status'],
                'created_at' => $row['start_date'] // Using start_date as created_at for display
            ];
        }
    }
    
    // Get statistics
    $stats = [];
    
    // Total notices
    $total_result = $conn->query("SELECT COUNT(*) as total FROM notice_board");
    $stats['total'] = $total_result->fetch_assoc()['total'];
    
    // Active notices
    $active_result = $conn->query("SELECT COUNT(*) as active FROM notice_board WHERE status = 'Active'");
    $stats['active'] = $active_result->fetch_assoc()['active'];
    
    // Urgent notices
    $urgent_result = $conn->query("SELECT COUNT(*) as urgent FROM notice_board WHERE priority = 'urgent' AND status = 'Active'");
    $stats['urgent'] = $urgent_result->fetch_assoc()['urgent'];
    
    // Draft notices
    $draft_result = $conn->query("SELECT COUNT(*) as draft FROM notice_board WHERE status = 'Draft'");
    $stats['draft'] = $draft_result->fetch_assoc()['draft'];
    
    echo json_encode([
        'success' => true,
        'notices' => $notices,
        'stats' => $stats,
        'count' => count($notices)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage(),
        'notices' => [],
        'stats' => [],
        'count' => 0
    ]);
}

$conn->close();
?>
