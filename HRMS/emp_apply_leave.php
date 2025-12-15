<?php
header('Content-Type: text/plain');

// Start session to get employee ID
session_start();
if (!isset($_SESSION['employee_id'])) {
    http_response_code(401);
    die("Not logged in");
}
$employeeId = $_SESSION['employee_id'];

// Database configuration
$dbHost = 'localhost';
$dbUser = 'root'; // Change to your database username
$dbPass = '';     // Change to your database password
$dbName = 'hrms';

// Create connection
$db = new mysqli($dbHost, $dbUser, $dbPass, $dbName);

// Check connection
if ($db->connect_error) {
    http_response_code(500);
    die("Connection failed: " . $db->connect_error);
}

// Get POST data
$leaveType = $_POST['leave_type'] ?? '';
$fromDate = $_POST['from_date'] ?? '';
$toDate = $_POST['to_date'] ?? '';
$reason = $_POST['reason'] ?? '';
$days = $_POST['days'] ?? 0;

// Validate input
if (empty($leaveType) || empty($fromDate) || empty($toDate) || empty($reason) || $days <= 0) {
    http_response_code(400);
    die("All fields are required");
}

// Get leave type ID
$stmt = $db->prepare("SELECT id FROM leave_types WHERE name = ?");
if (!$stmt) {
    http_response_code(500);
    die("Prepare failed: " . $db->error);
}
$stmt->bind_param("s", $leaveType);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(400);
    die("Invalid leave type");
}

$leaveTypeId = $result->fetch_assoc()['id'];
$stmt->close();

// Insert leave application with status 'Pending'
$stmt = $db->prepare("INSERT INTO leave_applications 
    (employee_id, leave_type_id, from_date, to_date, days, reason, status) 
    VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
if (!$stmt) {
    http_response_code(500);
    die("Prepare failed: " . $db->error);
}
$stmt->bind_param("iissis", $employeeId, $leaveTypeId, $fromDate, $toDate, $days, $reason);

if ($stmt->execute()) {
    echo "success";
} else {
    http_response_code(500);
    echo "Error: " . $stmt->error;
}

$stmt->close();
$db->close();
?>