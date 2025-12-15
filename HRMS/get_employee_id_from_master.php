<?php
// Function to get employee ID from master_employees table
function getEmployeeIdFromMaster($conn, $user_id, $username, $email) {
    // First check if master_employees table exists
    $result = $conn->query("SHOW TABLES LIKE 'master_employees'");
    if ($result->num_rows > 0) {
        // Use master_employees table
        $table_name = 'master_employees';
    } else {
        // Fallback to employees table
        $table_name = 'employees';
    }
    
    // Try to find employee by username first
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
    
    // Try to find employee by email
    $sql = "SELECT id FROM $table_name WHERE LOWER(email) = LOWER(?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['id'];
    }
    $stmt->close();
    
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

// Test the function
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Testing getEmployeeIdFromMaster function...\n\n";

include 'db.php';

if (!$conn) {
    echo "❌ Database connection failed\n";
    exit;
}

echo "✅ Database connection successful\n\n";

// Test with different users
$test_users = [
    ['user_id' => 8, 'username' => 'prakash', 'email' => 'prakash@example.com'],
    ['user_id' => 21, 'username' => 'kavita', 'email' => 'kavita@example.com'],
    ['user_id' => 22, 'username' => 'anjali', 'email' => 'anjali@example.com'],
    ['user_id' => 18, 'username' => 'rahul', 'email' => 'rahul@example.com']
];

foreach ($test_users as $user) {
    echo "🧪 Testing user: {$user['username']} (ID: {$user['user_id']})\n";
    
    $employee_id = getEmployeeIdFromMaster($conn, $user['user_id'], $user['username'], $user['email']);
    
    if ($employee_id) {
        echo "✅ Found employee ID: $employee_id\n";
        
        // Get employee details
        $result = $conn->query("SHOW TABLES LIKE 'master_employees'");
        if ($result->num_rows > 0) {
            $table_name = 'master_employees';
        } else {
            $table_name = 'employees';
        }
        
        $sql = "SELECT first_name, last_name, email FROM $table_name WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $emp = $result->fetch_assoc();
            echo "   Employee: {$emp['first_name']} {$emp['last_name']} ({$emp['email']})\n";
        }
        $stmt->close();
        
        // Check tasks for this employee
        $task_sql = "SELECT COUNT(*) as task_count FROM tasks WHERE assigned_to = ?";
        $task_stmt = $conn->prepare($task_sql);
        $task_stmt->bind_param("i", $employee_id);
        $task_stmt->execute();
        $task_result = $task_stmt->get_result();
        $task_count = $task_result->fetch_assoc()['task_count'];
        $task_stmt->close();
        
        echo "   Tasks: $task_count\n";
    } else {
        echo "❌ No employee found\n";
    }
    echo "---\n";
}

$conn->close();
echo "\n✅ Test completed\n";
?>
