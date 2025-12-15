<?php
header('Content-Type: text/plain');
require 'db.php';
session_start();

// TEMPORARILY DISABLE SESSION CHECK FOR TESTING
// TODO: Re-enable session check after fixing session issues
/*
// Check if user is logged in as Admin or HR
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['Admin', 'HR', 'Director'])) {
    echo "Access denied. Only Admin/HR/Director can create directors.";
    exit;
}
*/

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method";
    exit;
}

// Required fields for director
$required = ['first_name', 'last_name', 'director_id', 'role', 'contact_number', 'email', 'username', 'password', 'confirm_password'];

// Validate required fields
foreach ($required as $field) {
    if (empty($_POST[$field])) {
        echo "Missing required field: $field";
        exit;
    }
}

// Sanitize and get form data
$first_name = trim($_POST['first_name']);
$last_name = trim($_POST['last_name']);
$director_id = trim($_POST['director_id']);
$role = trim($_POST['role']);
$contact_number = trim($_POST['contact_number']);
$email = trim($_POST['email']);
$username = trim($_POST['username']);
$password = $_POST['password'];
$confirm_password = $_POST['confirm_password'];

// Validate password
if (strlen($password) < 6) {
    echo "Password must be at least 6 characters long";
    exit;
}

if ($password !== $confirm_password) {
    echo "Passwords do not match";
    exit;
}

// Check if username already exists
$check_username_stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
if ($check_username_stmt) {
    $check_username_stmt->bind_param("s", $username);
    $check_username_stmt->execute();
    $result = $check_username_stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Username already exists";
        $check_username_stmt->close();
        exit;
    }
    $check_username_stmt->close();
}

// Check if email already exists
$check_email_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
if ($check_email_stmt) {
    $check_email_stmt->bind_param("s", $email);
    $check_email_stmt->execute();
    $result = $check_email_stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Email already exists";
        $check_email_stmt->close();
        exit;
    }
    $check_email_stmt->close();
}

try {
    // Debug logging
    error_log("Save Director Debug: Attempting to save director with role: $role");
    
    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Combine first and last name
    $full_name = $first_name . ' ' . $last_name;
    
    // Insert into users table with Director role (with all required columns)
    $stmt = $conn->prepare("INSERT INTO users (name, designation, role, username, password, department_id, aadhaar_no, email, contact_number, employee_id, doj) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    
    if (!$stmt) {
        throw new Exception("Database error: " . $conn->error);
    }
    
    // Set designation as the role (Director, Managing Director, etc.)
    $designation = $role;
    $department_id = null; // Directors don't belong to specific departments
    $aadhaar_no = $director_id; // Use director_id as aadhaar_no for now
    $employee_id = $director_id; // Use director_id as employee_id
    
    $stmt->bind_param("sssssissss", $full_name, $designation, $role, $username, $hashed_password, $department_id, $aadhaar_no, $email, $contact_number, $employee_id);
    
    if (!$stmt->execute()) {
        throw new Exception("Error saving director: " . $stmt->error);
    }
    
    $director_id_inserted = $conn->insert_id;
    $stmt->close();
    
    // Debug logging
    error_log("Save Director Debug: Director saved successfully with ID: $director_id_inserted");
    
    echo "success";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>
