<?php
header('Content-Type: text/plain');
require 'db.php';
session_start();

// TEMPORARILY DISABLE SESSION CHECK FOR TESTING
// TODO: Re-enable session check after fixing session issues
/*
// Check if user is logged in as Admin or HR
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['Admin', 'HR', 'Director'])) {
    echo "Access denied. Only Admin/HR/Director can edit directors.";
    exit;
}
*/

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method";
    exit;
}

// Check if ID is provided
if (empty($_POST['id'])) {
    echo "Director ID is required";
    exit;
}

$id = intval($_POST['id']);

// Required fields for director (excluding password if not provided)
$required = ['first_name', 'last_name', 'director_id', 'role', 'contact_number', 'email', 'username'];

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

// Check if password is being updated
$update_password = false;
if (!empty($_POST['password']) && !empty($_POST['confirm_password'])) {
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
    
    $update_password = true;
}

// Check if username already exists (excluding current user)
$check_username_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
if ($check_username_stmt) {
    $check_username_stmt->bind_param("si", $username, $id);
    $check_username_stmt->execute();
    $result = $check_username_stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Username already exists";
        $check_username_stmt->close();
        exit;
    }
    $check_username_stmt->close();
}

// Check if email already exists (excluding current user)
$check_email_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
if ($check_email_stmt) {
    $check_email_stmt->bind_param("si", $email, $id);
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
    error_log("Edit Director Debug: Attempting to update director ID: $id with role: $role");
    
    // Combine first and last name
    $full_name = $first_name . ' ' . $last_name;
    
    // Set designation as the role
    $designation = $role;
    
    // Update users table
    if ($update_password) {
        // Hash new password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $conn->prepare("UPDATE users SET name = ?, designation = ?, role = ?, username = ?, password = ?, aadhaar_no = ?, email = ?, contact_number = ? WHERE id = ?");
        
        if (!$stmt) {
            throw new Exception("Database error: " . $conn->error);
        }
        
        $stmt->bind_param("ssssssssi", $full_name, $designation, $role, $username, $hashed_password, $director_id, $email, $contact_number, $id);
    } else {
        // Update without changing password
        $stmt = $conn->prepare("UPDATE users SET name = ?, designation = ?, role = ?, username = ?, aadhaar_no = ?, email = ?, contact_number = ? WHERE id = ?");
        
        if (!$stmt) {
            throw new Exception("Database error: " . $conn->error);
        }
        
        $stmt->bind_param("sssssssi", $full_name, $designation, $role, $username, $director_id, $email, $contact_number, $id);
    }
    
    if (!$stmt->execute()) {
        throw new Exception("Error updating director: " . $stmt->error);
    }
    
    $stmt->close();
    
    // Debug logging
    error_log("Edit Director Debug: Director updated successfully with ID: $id");
    
    echo "success";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>

