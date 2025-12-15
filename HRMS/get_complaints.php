<?php
require 'db.php';

header('Content-Type: application/json');

try {
    // Get complaints with employee information
    $sql = "SELECT c.*, u.name as employee_name, u.username 
            FROM complaints c 
            LEFT JOIN users u ON c.emp_id = u.id 
            ORDER BY c.created_at DESC";
    
    $result = $conn->query($sql);
    
    $complaints = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $complaints[] = [
                'id' => $row['id'],
                'emp_id' => $row['emp_id'],
                'employee_name' => $row['employee_name'] ?? 'Unknown Employee',
                'username' => $row['username'] ?? 'Unknown',
                'category' => $row['category'],
                'subject' => $row['subject'],
                'details' => $row['details'],
                'urgency' => $row['urgency'],
                'attachment' => $row['attachment'],
                'status' => $row['status'],
                'created_at' => date('M d, Y h:i A', strtotime($row['created_at'])),
                'reference_id' => 'CPT-' . date('Y', strtotime($row['created_at'])) . '-' . str_pad($row['id'], 5, '0', STR_PAD_LEFT)
            ];
        }
    }
    
    // Get statistics
    $stats = [];
    
    // Total complaints
    $total_result = $conn->query("SELECT COUNT(*) as total FROM complaints");
    $stats['total'] = $total_result->fetch_assoc()['total'];
    
    // Pending complaints
    $pending_result = $conn->query("SELECT COUNT(*) as pending FROM complaints WHERE status = 'Pending'");
    $stats['pending'] = $pending_result->fetch_assoc()['pending'];
    
    // In Progress complaints
    $progress_result = $conn->query("SELECT COUNT(*) as in_progress FROM complaints WHERE status = 'In Progress'");
    $stats['in_progress'] = $progress_result->fetch_assoc()['in_progress'];
    
    // Resolved complaints
    $resolved_result = $conn->query("SELECT COUNT(*) as resolved FROM complaints WHERE status = 'Resolved'");
    $stats['resolved'] = $resolved_result->fetch_assoc()['resolved'];
    
            // High urgency complaints
        $high_urgency_result = $conn->query("SELECT COUNT(*) as high_urgency FROM complaints WHERE urgency = 'high' AND status != 'Resolved'");
        $stats['high_urgency'] = $high_urgency_result->fetch_assoc()['high_urgency'];
        
        // Get category statistics
        $categories = [];
        $category_result = $conn->query("SELECT category, COUNT(*) as count FROM complaints GROUP BY category ORDER BY count DESC");
        if ($category_result && $category_result->num_rows > 0) {
            while ($row = $category_result->fetch_assoc()) {
                $percentage = $stats['total'] > 0 ? round(($row['count'] / $stats['total']) * 100, 1) : 0;
                $categories[] = [
                    'name' => $row['category'],
                    'count' => $row['count'],
                    'percentage' => $percentage
                ];
            }
        }
        
        echo json_encode([
            'success' => true,
            'complaints' => $complaints,
            'stats' => $stats,
            'categories' => $categories,
            'count' => count($complaints)
        ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage(),
        'complaints' => [],
        'stats' => [],
        'count' => 0
    ]);
}

$conn->close();
?>
