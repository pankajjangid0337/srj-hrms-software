<?php
session_start();
require_once 'db.php';
header('Content-Type: application/json');

try {
    // Check if user is logged in (try session first, then username from POST)
    $hod_id = null;
    $hod_username = null;
    
    if (isset($_SESSION['user_id'])) {
        $hod_id = $_SESSION['user_id'];
    } elseif (isset($_POST['username'])) {
        $hod_username = $_POST['username'];
    } elseif (isset($_GET['username'])) {
        $hod_username = $_GET['username'];
    } else {
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    // Get HOD information from employees table using username
    if ($hod_id) {
        // First get username from users table using user_id
        $user_sql = "SELECT username FROM users WHERE id = ?";
        $user_stmt = $conn->prepare($user_sql);
        $user_stmt->bind_param("i", $hod_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        if ($user_result->num_rows > 0) {
            $user_data = $user_result->fetch_assoc();
            $hod_username = $user_data['username'];
        }
        $user_stmt->close();
    }
    
    if ($hod_username) {
        $check_hod_sql = "SELECT id, role, department, username FROM employees WHERE username = ? AND role = 'HOD'";
        $check_stmt = $conn->prepare($check_hod_sql);
        $check_stmt->bind_param("s", $hod_username);
    } else {
        echo json_encode(['success' => false, 'message' => 'HOD username not found']);
        exit;
    }
    
    $check_stmt->execute();
    $hod_result = $check_stmt->get_result();
    
    if ($hod_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'HOD not found']);
        exit;
    }
    
    $hod_data = $hod_result->fetch_assoc();
    
    $department_name = $hod_data['department'];
    $hod_id = $hod_data['id'];
    
    if (!$department_name) {
        echo json_encode(['success' => false, 'message' => 'HOD is not assigned to any department']);
        exit;
    }
    
    echo json_encode([
        'success' => true,
        'department' => [
            'id' => $hod_id,
            'name' => $department_name
        ],
        'message' => 'Department fetched successfully'
    ]);
    
    $check_stmt->close();
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>
