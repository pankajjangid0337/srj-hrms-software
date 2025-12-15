<?php
require 'db.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set JSON content type
header('Content-Type: application/json');

// Function to update task statuses automatically
function updateTaskStatuses($conn) {
    $today = date('Y-m-d');
    $updatedCount = 0;
    $errors = [];
    
    try {
        // Only auto-update tasks that are truly meant to start today
        // Don't update tasks that HR has manually set with specific statuses
        // Only update tasks that were created recently and are meant to auto-start
        $stmt = $conn->prepare("
            UPDATE tasks 
            SET status = 'In Progress' 
            WHERE from_date = ? 
            AND status = 'Pending' 
            AND (in_progress_date IS NULL OR in_progress_date = '')
            AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
        ");
        $stmt->bind_param("s", $today);
        
        if ($stmt->execute()) {
            $updatedCount = $stmt->affected_rows;
        } else {
            $errors[] = "Error updating pending tasks: " . $stmt->error;
        }
        
        $stmt->close();
        
        return [
            'success' => true,
            'updated_count' => $updatedCount,
            'errors' => $errors
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Exception: ' . $e->getMessage(),
            'updated_count' => 0,
            'errors' => $errors
        ];
    }
}

// Function to get overdue tasks
function getOverdueTasks($conn) {
    $today = date('Y-m-d');
    $overdueTasks = [];
    
    try {
        $stmt = $conn->prepare("SELECT id, title, due_date, status FROM tasks WHERE due_date < ? AND status != 'Completed'");
        $stmt->bind_param("s", $today);
        
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $overdueTasks[] = $row;
            }
        } else {
            $errors[] = "Error fetching overdue tasks: " . $stmt->error;
        }
        
        $stmt->close();
        
        return $overdueTasks;
        
    } catch (Exception $e) {
        return [];
    }
}

// Handle different request types
$action = $_GET['action'] ?? 'update';

if ($action === 'update') {
    // Update task statuses
    $result = updateTaskStatuses($conn);
    echo json_encode($result);
    
} elseif ($action === 'overdue') {
    // Get overdue tasks
    $overdueTasks = getOverdueTasks($conn);
    echo json_encode([
        'success' => true,
        'overdue_tasks' => $overdueTasks,
        'count' => count($overdueTasks)
    ]);
    
} elseif ($action === 'both') {
    // Both update statuses and get overdue tasks
    $updateResult = updateTaskStatuses($conn);
    $overdueTasks = getOverdueTasks($conn);
    
    echo json_encode([
        'success' => $updateResult['success'],
        'updated_count' => $updateResult['updated_count'],
        'overdue_tasks' => $overdueTasks,
        'overdue_count' => count($overdueTasks),
        'errors' => $updateResult['errors'] ?? []
    ]);
    
} else {
    echo json_encode([
        'success' => false,
        'error' => 'Invalid action specified'
    ]);
}

$conn->close();
?> 