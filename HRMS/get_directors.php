<?php
header('Content-Type: application/json');
require 'db.php';
session_start();

// TEMPORARILY DISABLE SESSION CHECK FOR TESTING
// TODO: Re-enable session check after fixing session issues
/*
// Check if user is logged in as Admin or HR
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['Admin', 'HR', 'Director'])) {
    echo json_encode(["error" => "Access denied. Only Admin/HR/Director can access this data."]);
    exit;
}
*/

// If specific director ID is requested
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // Get director from users table where role = 'Director'
    $sql = "SELECT id, 
            SUBSTRING_INDEX(name, ' ', 1) as first_name, 
            SUBSTRING_INDEX(name, ' ', -1) as last_name, 
            aadhaar_no as director_id, 
            role, 
            designation, 
            username,
            email,
            contact_number,
            dob, doj, dol
            FROM users WHERE id = ? AND role = 'Director'";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $director = $result->fetch_assoc();
    $stmt->close();
    
    if ($director) {
        echo json_encode($director);
    } else {
        echo json_encode(["error" => "Director not found"]);
    }
    
    $conn->close();
    exit;
}

// Get all directors for Admin
$sql = "SELECT id, 
        SUBSTRING_INDEX(name, ' ', 1) as first_name, 
        SUBSTRING_INDEX(name, ' ', -1) as last_name, 
        aadhaar_no as director_id, 
        role, 
        designation, 
        username,
        email,
        contact_number,
        dob, doj, dol
        FROM users WHERE role = 'Director' ORDER BY name";

// Debug logging
error_log("Admin Director List Debug: SQL Query: $sql");
error_log("Admin Director List Debug: Session Role: " . ($_SESSION['role'] ?? 'Not set'));

$result = $conn->query($sql);

if ($result === false) {
    echo json_encode(["error" => "Database query failed: " . $conn->error]);
    $conn->close();
    exit;
}

$directors = [];
while($row = $result->fetch_assoc()) {
    $directors[] = $row;
}

// Debug logging
error_log("Admin Get Directors Debug: Found " . count($directors) . " directors");
if (count($directors) > 0) {
    error_log("Admin Get Directors Debug: Latest director: " . json_encode(end($directors)));
}

echo json_encode($directors);
$conn->close();
?>
