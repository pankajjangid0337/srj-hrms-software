<?php
// Completely suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 0);

// Set JSON header immediately
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Start output buffering to catch any unexpected output
ob_start();

try {
    // Include database connection
    require_once 'db.php';
    
    // Get employee name from request or session
    $employee_name = null;
    
    // First try to get from GET parameter
    if (isset($_GET['employee_name'])) {
        $employee_name = trim($_GET['employee_name']);
    }
    // If not in GET, try to get from session
    elseif (isset($_SESSION['user_id'])) {
        // Get employee name from users table
        $user_id = $_SESSION['user_id'];
        
        $stmt = $conn->prepare("SELECT name FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $row = $result->fetch_assoc();
            $employee_name = $row['name'];
                }
                $stmt->close();
            }
            
    // If still no employee_name, use default
    if (!$employee_name) {
        $employee_name = 'Unknown Employee';
    }
    
    // Get tasks for this employee by name
    $stmt = $conn->prepare("SELECT * FROM tasks WHERE assigned_to = ?");
    $stmt->bind_param("s", $employee_name);
                $stmt->execute();
                $result = $stmt->get_result();
                
    $tasks = [];
    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }
    $stmt->close();
    
    // Calculate performance rating based on tasks
    $total_tasks = count($tasks);
    $completed_tasks = 0;
    $in_progress_tasks = 0;
    $pending_tasks = 0;
    $overdue_tasks = 0;
    
    $current_date = date('Y-m-d');
    
    foreach ($tasks as $task) {
        switch ($task['status']) {
            case 'Completed':
            $completed_tasks++;
                break;
            case 'In Progress':
                $in_progress_tasks++;
                break;
            case 'Pending':
                $pending_tasks++;
                // Check if overdue
                if ($task['due_date'] && $task['due_date'] < $current_date) {
                    $overdue_tasks++;
                }
                break;
        }
    }
    
    // Calculate score
    $score = 0;
    if ($total_tasks > 0) {
        // Base score from completion rate
        $completion_rate = ($completed_tasks / $total_tasks) * 100;
        $score += $completion_rate * 0.6; // 60% weight for completion
        
        // Bonus for in-progress tasks
        $progress_bonus = ($in_progress_tasks / $total_tasks) * 20;
        $score += $progress_bonus * 0.2; // 20% weight for progress
        
        // Penalty for overdue tasks
        $overdue_penalty = ($overdue_tasks / $total_tasks) * 30;
        $score -= $overdue_penalty * 0.2; // 20% penalty for overdue
    }
    
    // Ensure score is between 0 and 100
    $score = max(0, min(100, $score));
    
    // Determine grade
        $grade = 'F';
    if ($score >= 90) $grade = 'A+';
    elseif ($score >= 80) $grade = 'A';
    elseif ($score >= 70) $grade = 'B+';
    elseif ($score >= 60) $grade = 'B';
    elseif ($score >= 50) $grade = 'C+';
    elseif ($score >= 40) $grade = 'C';
    elseif ($score >= 30) $grade = 'D+';
    elseif ($score >= 20) $grade = 'D';
    elseif ($score >= 10) $grade = 'E';
    
    // Get employee details
    $employee_details = null;
    
    // Try to get from employees table first
    $stmt = $conn->prepare("SELECT * FROM employees WHERE CONCAT(first_name, ' ', last_name) = ? OR first_name = ? OR last_name = ?");
    $stmt->bind_param("sss", $employee_name, $employee_name, $employee_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $employee_details = $result->fetch_assoc();
    }
    $stmt->close();
    
    // If not found in employees table, try users table
    if (!$employee_details) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE name = ? AND role = 'Employee'");
        $stmt->bind_param("s", $employee_name);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $employee_details = $result->fetch_assoc();
        }
        $stmt->close();
    }
    
    // Calculate additional metrics
    $on_time_tasks = $completed_tasks - $overdue_tasks;
    $late_tasks = $overdue_tasks;
    $missed_tasks = $overdue_tasks;
    
    // Calculate rates
    $completion_rate = $total_tasks > 0 ? round(($completed_tasks / $total_tasks) * 100, 2) : 0;
    $on_time_rate = $completed_tasks > 0 ? round(($on_time_tasks / $completed_tasks) * 100, 2) : 0;
    
    // Prepare response with detailed metrics
    $response = [
        'success' => true,
        'employee_name' => $employee_name,
        'total_tasks' => $total_tasks,
        'completed_tasks' => $completed_tasks,
        'in_progress_tasks' => $in_progress_tasks,
        'pending_tasks' => $pending_tasks,
        'overdue_tasks' => $overdue_tasks,
        'score' => round($score, 2),
        'grade' => $grade,
        'employee_details' => $employee_details,
        'calculation_date' => date('Y-m-d H:i:s'),
        'metrics' => [
            'completion_rate' => $completion_rate,
            'on_time_rate' => $on_time_rate
        ],
        'summary' => [
            'total_tasks' => $total_tasks,
            'completed_tasks' => $completed_tasks,
            'on_time_tasks' => $on_time_tasks,
            'late_tasks' => $late_tasks,
            'missed_tasks' => $missed_tasks
        ]
    ];
    
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode($response);
    
} catch (Exception $e) {
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode([
        'success' => false,
        'error' => 'Error calculating performance rating: ' . $e->getMessage(),
        'employee_name' => $employee_name ?? 'Unknown'
    ]);
}
?>
