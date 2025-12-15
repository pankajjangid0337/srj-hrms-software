<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = $_POST['name'] ?? '';
    $designation = $_POST['designation'] ?? '';
    $role = 'Employee'; // Automatically set role as Employee
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $aadhaar = $_POST['aadhaar'] ?? '';
    
    // Validate all required fields
    if (!$name || !$designation || !$username || !$password || !$aadhaar) {
        echo "All fields are required.";
        exit;
    }
    
    // Validate Aadhaar number format (12 digits)
    if (!preg_match('/^\d{12}$/', $aadhaar)) {
        echo "Invalid Aadhaar number format. Please enter 12 digits.";
        exit;
    }
    
    // Check if Aadhaar exists in master_employees table (using prepared statement)
    $check_stmt = $conn->prepare("SELECT * FROM master_employees WHERE aadhaar_no = ? AND status = 'Active'");
    if (!$check_stmt) {
        echo "Database error: " . $conn->error;
        exit;
    }
    
    $check_stmt->bind_param("s", $aadhaar);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows == 0) {
        echo "Invalid Aadhaar Number or employee not active. Signup not allowed.";
        $check_stmt->close();
        exit;
    }
    
    // Get employee details from master_employees table
    $employee_data = $result->fetch_assoc();
    $check_stmt->close();



    // Check if username already exists
    $username_check = $conn->prepare("SELECT id FROM users WHERE username = ?");
    if (!$username_check) {
        echo "Database error: " . $conn->error;
        exit;
    }
    
    $username_check->bind_param("s", $username);
    $username_check->execute();
    $username_result = $username_check->get_result();
    
    if ($username_result->num_rows > 0) {
        echo "Username already exists. Please choose a different username.";
        $username_check->close();
        exit;
    }
    $username_check->close();
    
    // Hash password and insert user
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Use employee data from master_employees table for consistency
    $master_name = $employee_data['name'];
    $master_designation = $employee_data['designation'];
    
    // Check if users table has aadhaar column, add it if it doesn't exist
    $aadhaar_check = $conn->query("SHOW COLUMNS FROM users LIKE 'aadhaar'");
    
    if ($aadhaar_check->num_rows == 0) {
        $conn->query("ALTER TABLE users ADD COLUMN aadhaar VARCHAR(12) UNIQUE");
    }
    
    if ($aadhaar_check->num_rows > 0) {
        // Table has aadhaar column
        $stmt = $conn->prepare("INSERT INTO users (name, designation, role, username, password, aadhaar) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            echo "Prepare failed: " . $conn->error;
            exit;
        }
        $stmt->bind_param("ssssss", $master_name, $master_designation, $role, $username, $hashed_password, $aadhaar);
    } else {
        // Table doesn't have aadhaar column
        $stmt = $conn->prepare("INSERT INTO users (name, designation, role, username, password) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            echo "Prepare failed: " . $conn->error;
            exit;
        }
        $stmt->bind_param("sssss", $master_name, $master_designation, $role, $username, $hashed_password);
    }
    
    if ($stmt->execute()) {
        echo "success";
    } else {
        echo "Execute failed: " . $stmt->error;
    }

    $stmt->close();
    $conn->close();
} else {
    echo "Invalid request method.";
}
?>
