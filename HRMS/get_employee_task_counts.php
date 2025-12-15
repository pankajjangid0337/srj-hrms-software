<?php
// Suppress warnings and errors to prevent them from corrupting JSON output
error_reporting(0);
ini_set('display_errors', 0);

// Set JSON header
header('Content-Type: application/json');
include 'db.php';
session_start();

// Session check disabled for testing
// if (!isset($_SESSION['user_id'])) {
//     echo json_encode(['error' => 'Not logged in']);
//     exit();
// }

// Get employee ID from session - dynamic mapping from master_employees table
$user_id = null;

if (isset($_SESSION['user_id'])) {
    // Get employee ID from master_employees table dynamically
    $user_id_session = $_SESSION['user_id'];
    $username = $_SESSION['username'];
    $email = isset($_SESSION['email']) ? $_SESSION['email'] : $username . '@example.com';
    
    // Function to get employee ID using mapping table
    function getEmployeeIdFromMapping($conn, $user_id) {
        // First check if employee_mapping table exists
        $result = $conn->query("SHOW TABLES LIKE 'employee_mapping'");
        if ($result->num_rows > 0) {
            // Use mapping table to get master_employee_id
            $sql = "SELECT master_employee_id FROM employee_mapping WHERE user_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $stmt->close();
                return $row['master_employee_id'];
            }
            $stmt->close();
        }
        
        // Fallback: Try to get employee ID from master_employees table
        $result = $conn->query("SHOW TABLES LIKE 'master_employees'");
        if ($result->num_rows > 0) {
            $table_name = 'master_employees';
        } else {
            $table_name = 'employees';
        }
        
        // Check if username column exists in the table
        $columns_result = $conn->query("SHOW COLUMNS FROM $table_name LIKE 'username'");
        $has_username = $columns_result->num_rows > 0;
        
        // Try to find employee by username first (if column exists)
        if ($has_username) {
            $sql = "SELECT id FROM $table_name WHERE LOWER(username) = LOWER(?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $stmt->close();
                return $row['id'];
            }
            $stmt->close();
        }
        
        // If not found, get the first available employee ID
        $sql = "SELECT id FROM $table_name ORDER BY id LIMIT 1";
        $result = $conn->query($sql);
        
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return $row['id'];
        }
        
        // If no employees found, return null
        return null;
    }
    
    $user_id = getEmployeeIdFromMapping($conn, $user_id_session);
}

// If no mapping found, use default
if (!$user_id) {
    // Get first available employee ID as fallback
    $result = $conn->query("SHOW TABLES LIKE 'master_employees'");
    if ($result->num_rows > 0) {
        $table_name = 'master_employees';
    } else {
        $table_name = 'employees';
    }
    
    $sql = "SELECT id FROM $table_name ORDER BY id LIMIT 1";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $user_id = $row['id'];
    } else {
        $user_id = 1; // Ultimate fallback
    }
}

try {
    // Get employee name from session
    $employee_name = null;
    
    if (isset($_SESSION['user_id'])) {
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
    
    if (!$employee_name) {
        $employee_name = 'Unknown Employee';
    }
    
    // Get task counts for this employee
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_tasks,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_tasks,
        SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) as in_progress_tasks,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed_tasks,
        SUM(CASE WHEN status = 'Pending' AND due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_tasks
        FROM tasks WHERE assigned_to = ?");
    
    $stmt->bind_param("s", $employee_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $counts = $result->fetch_assoc();
        
        echo json_encode([
            'success' => true,
            'employee_name' => $employee_name,
            'total_tasks' => intval($counts['total_tasks']),
            'pending_tasks' => intval($counts['pending_tasks']),
            'in_progress_tasks' => intval($counts['in_progress_tasks']),
            'completed_tasks' => intval($counts['completed_tasks']),
            'overdue_tasks' => intval($counts['overdue_tasks'])
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'employee_name' => $employee_name,
            'total_tasks' => 0,
            'pending_tasks' => 0,
            'in_progress_tasks' => 0,
            'completed_tasks' => 0,
            'overdue_tasks' => 0
        ]);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error getting task counts: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
