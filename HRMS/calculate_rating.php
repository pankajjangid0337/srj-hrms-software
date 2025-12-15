<?php
// Suppress warnings and errors to prevent them from corrupting JSON output
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');
include 'db.php';
session_start();

// Check if user is logged in (disabled for testing)
// if (!isset($_SESSION['user_id'])) {
//     echo json_encode(['success' => false, 'error' => 'Not logged in']);
//     exit();
// }

// Get employee_id from request
$employee_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : null;

if (!$employee_id) {
    echo json_encode(['error' => 'Employee ID is required']);
    exit();
}

try {
    // Check database connection
    if (!$conn) {
        throw new Exception("Database connection failed");
    }
    
    // Get all tasks for the employee
    $sql = "SELECT * FROM tasks WHERE assigned_to LIKE '%$employee_id%'";
    $result = $conn->query($sql);
    
    if (!$result) {
        throw new Exception("Database query failed: " . $conn->error);
    }
    
    $tasks = [];
    $total_tasks = 0;
    $completed_tasks = 0;
    $on_time_tasks = 0;
    $overdue_tasks = 0;
    $high_priority_tasks = 0;
    $medium_priority_tasks = 0;
    $low_priority_tasks = 0;
    $total_days_worked = 0;
    $total_days_overdue = 0;
    
    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
        $total_tasks++;
        
        // Count by status
        if ($row['status'] === 'Completed') {
            $completed_tasks++;
        }
        
        // Count by priority
        switch ($row['priority']) {
            case 'high':
                $high_priority_tasks++;
                break;
            case 'medium':
                $medium_priority_tasks++;
                break;
            case 'low':
                $low_priority_tasks++;
                break;
        }
        
        // Calculate overdue and on-time tasks
        if ($row['due_date'] && $row['status'] !== 'Completed') {
            $due_date = new DateTime($row['due_date']);
            $today = new DateTime();
            
            if ($due_date < $today) {
                $overdue_tasks++;
                $days_overdue = $today->diff($due_date)->days;
                $total_days_overdue += $days_overdue;
            }
        }
        
        // Calculate on-time completed tasks
        if ($row['status'] === 'Completed' && $row['due_date']) {
            $due_date = new DateTime($row['due_date']);
            // Use completed_date if available, otherwise use updated_at
            $completion_date = $row['completed_date'] ? $row['completed_date'] : $row['updated_at'];
            $completed_date = new DateTime($completion_date);
            
            if ($completed_date <= $due_date) {
                $on_time_tasks++;
            }
        }
        
        // Calculate total days worked (from assignment to completion or current date)
        if ($row['from_date']) {
            $start_date = new DateTime($row['from_date']);
            $end_date = $row['status'] === 'Completed' ? 
                new DateTime($row['completed_date'] ? $row['completed_date'] : $row['updated_at']) : 
                new DateTime();
            $days_worked = $end_date->diff($start_date)->days;
            $total_days_worked += $days_worked;
        }
    }
    
    // Calculate task counts by timing
    $on_time_tasks = 0;
    $late_tasks = 0;
    $missed_tasks = 0;
    
    foreach ($tasks as $task) {
        if ($task['status'] === 'Completed' && $task['due_date']) {
            $due_date = new DateTime($task['due_date']);
            $completion_date = $task['completed_date'] ? $task['completed_date'] : $task['updated_at'];
            $completed_date = new DateTime($completion_date);
            
            if ($completed_date <= $due_date) {
                $on_time_tasks++;
            } else {
                $late_tasks++;
            }
        } elseif ($task['status'] !== 'Completed' && $task['due_date']) {
            $due_date = new DateTime($task['due_date']);
            $today = new DateTime();
            
            if ($due_date < $today) {
                $missed_tasks++;
            }
        }
    }
    
    // Calculate performance metrics
    $completion_rate = $total_tasks > 0 ? ($completed_tasks / $total_tasks) * 100 : 0;
    $on_time_rate = $completed_tasks > 0 ? ($on_time_tasks / $completed_tasks) * 100 : 0;
    $late_rate = $completed_tasks > 0 ? ($late_tasks / $completed_tasks) * 100 : 0;
    $missed_rate = $total_tasks > 0 ? ($missed_tasks / $total_tasks) * 100 : 0;
    $overdue_rate = $total_tasks > 0 ? ($overdue_tasks / $total_tasks) * 100 : 0;
    $average_days_per_task = $total_tasks > 0 ? $total_days_worked / $total_tasks : 0;
    $average_overdue_days = $overdue_tasks > 0 ? $total_days_overdue / $overdue_tasks : 0;
    
    // Calculate priority distribution
    $priority_distribution = [
        'high' => $total_tasks > 0 ? ($high_priority_tasks / $total_tasks) * 100 : 0,
        'medium' => $total_tasks > 0 ? ($medium_priority_tasks / $total_tasks) * 100 : 0,
        'low' => $total_tasks > 0 ? ($low_priority_tasks / $total_tasks) * 100 : 0
    ];
    
    // Calculate overall rating (0-100 scale)
    $overall_rating = 0;
    
    // Base score from completion rate: 40%
    $overall_rating += $completion_rate * 0.4;
    
    // On-time delivery bonus: 30%
    $overall_rating += $on_time_rate * 0.3;
    
    // Penalties for late and missed tasks
    $late_penalty = $late_rate * 0.2; // 20% penalty for late tasks
    $missed_penalty = $missed_rate * 0.3; // 30% penalty for missed tasks
    $overall_rating -= ($late_penalty + $missed_penalty);
    
    // Efficiency bonus: Based on average days per task (lower is better)
    $efficiency_bonus = 0;
    if ($average_days_per_task > 0) {
        // If average days per task is less than 7, give bonus
        if ($average_days_per_task < 7) {
            $efficiency_bonus = (7 - $average_days_per_task) * 2; // 2 points per day under 7
        }
    }
    $overall_rating += min($efficiency_bonus, 15); // Cap efficiency bonus at 15 points
    
    // Priority handling bonus: Extra points for handling high priority tasks well
    $high_priority_bonus = 0;
    if ($high_priority_tasks > 0) {
        $high_priority_completion_rate = 0;
        $high_priority_on_time_rate = 0;
        
        foreach ($tasks as $task) {
            if ($task['priority'] === 'high') {
                if ($task['status'] === 'Completed') {
                    $high_priority_completion_rate++;
                    
                    // Check if completed on time
                    if ($task['due_date']) {
                        $due_date = new DateTime($task['due_date']);
                        $completion_date = $task['completed_date'] ? $task['completed_date'] : $task['updated_at'];
                        $completed_date = new DateTime($completion_date);
                        if ($completed_date <= $due_date) {
                            $high_priority_on_time_rate++;
                        }
                    }
                }
            }
        }
        
        if ($high_priority_tasks > 0) {
            $high_priority_completion_rate = ($high_priority_completion_rate / $high_priority_tasks) * 100;
            $high_priority_on_time_rate = ($high_priority_on_time_rate / $high_priority_tasks) * 100;
            $high_priority_bonus = ($high_priority_completion_rate + $high_priority_on_time_rate) * 0.1; // 10% bonus
        }
    }
    $overall_rating += min($high_priority_bonus, 10); // Cap priority bonus at 10 points
    
    // Ensure rating is between 0 and 100
    $overall_rating = max(0, min(100, $overall_rating));
    
    // Determine rating grade
    $grade = '';
    $grade_color = '';
    if ($overall_rating >= 90) {
        $grade = 'A+';
        $grade_color = '#28a745'; // Green
    } elseif ($overall_rating >= 80) {
        $grade = 'A';
        $grade_color = '#28a745'; // Green
    } elseif ($overall_rating >= 70) {
        $grade = 'B+';
        $grade_color = '#17a2b8'; // Blue
    } elseif ($overall_rating >= 60) {
        $grade = 'B';
        $grade_color = '#17a2b8'; // Blue
    } elseif ($overall_rating >= 50) {
        $grade = 'C+';
        $grade_color = '#ffc107'; // Yellow
    } elseif ($overall_rating >= 40) {
        $grade = 'C';
        $grade_color = '#ffc107'; // Yellow
    } elseif ($overall_rating >= 30) {
        $grade = 'D';
        $grade_color = '#fd7e14'; // Orange
    } else {
        $grade = 'F';
        $grade_color = '#dc3545'; // Red
    }
    
    // Get employee details
    $emp_sql = "SELECT id, CONCAT(name, ' ', last_name) as name, email, designation, employee_id FROM master_employees WHERE id = ?";
    $stmt = $conn->prepare($emp_sql);
    if (!$stmt) {
        throw new Exception("Failed to prepare employee query: " . $conn->error);
    }
    $stmt->bind_param("i", $employee_id);
    if (!$stmt->execute()) {
        throw new Exception("Failed to execute employee query: " . $stmt->error);
    }
    $emp_result = $stmt->get_result();
    $employee = $emp_result->fetch_assoc();
    
    // Prepare response data
    $rating_data = [
        'success' => true,
        'employee' => $employee,
                'summary' => [
        'total_tasks' => $total_tasks,
            'completed_tasks' => $completed_tasks,
            'overdue_tasks' => $overdue_tasks,
            'on_time_tasks' => $on_time_tasks,
            'late_tasks' => $late_tasks,
            'missed_tasks' => $missed_tasks
        ],
        'metrics' => [
            'completion_rate' => round($completion_rate, 2),
            'on_time_rate' => round($on_time_rate, 2),
            'late_rate' => round($late_rate, 2),
            'missed_rate' => round($missed_rate, 2),
            'overdue_rate' => round($overdue_rate, 2),
            'average_days_per_task' => round($average_days_per_task, 1),
            'average_overdue_days' => round($average_overdue_days, 1)
        ],
        'priority_distribution' => [
            'high' => round($priority_distribution['high'], 2),
            'medium' => round($priority_distribution['medium'], 2),
            'low' => round($priority_distribution['low'], 2)
        ],
        'rating' => [
            'overall_score' => round($overall_rating, 2),
            'grade' => $grade,
            'grade_color' => $grade_color,
            'efficiency_bonus' => round($efficiency_bonus, 2),
            'high_priority_bonus' => round($high_priority_bonus, 2),
            'late_penalty' => round($late_penalty, 2),
            'missed_penalty' => round($missed_penalty, 2)
        ],
        'tasks' => $tasks,
        'calculated_at' => date('Y-m-d H:i:s')
    ];
    
    $json_response = json_encode($rating_data);
    if ($json_response === false) {
        throw new Exception("Failed to encode JSON response: " . json_last_error_msg());
    }
    echo $json_response;
    
} catch (Exception $e) {
    $error_response = json_encode([
        'success' => false,
        'error' => 'Failed to calculate rating: ' . $e->getMessage()
    ]);
    if ($error_response === false) {
        echo '{"success":false,"error":"Failed to encode error response"}';
    } else {
        echo $error_response;
    }
}

} finally {
    // Ensure database connection is closed
    if (isset($conn) && $conn) {
    $conn->close();
    }
}
?>