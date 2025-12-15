<?php
header('Content-Type: application/json');

// Start session
session_start();

// Database configuration
$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'hrms';

// Create connection
$db = new mysqli($dbHost, $dbUser, $dbPass, $dbName);

// Check connection
if ($db->connect_error) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed']));
}

// Get employee ID from session or query parameter
$employeeId = $_SESSION['employee_id'] ?? $_GET['employee_id'] ?? null;

if (!$employeeId) {
    http_response_code(400);
    die(json_encode(['error' => 'Employee ID not provided']));
}

// Fetch employee profile data
$stmt = $db->prepare("SELECT 
    e.id,
    e.name,
    e.email,
    e.employee_id,
    e.department,
    e.position,
    e.joining_date,
    e.phone,
    e.emergency_contact_name,
    e.emergency_contact_relation,
    e.emergency_contact_phone,
    e.emergency_contact_address
    FROM master_employees e 
    WHERE e.id = ?");

if (!$stmt) {
    http_response_code(500);
    die(json_encode(['error' => 'Database prepare failed']));
}

$stmt->bind_param("i", $employeeId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    die(json_encode(['error' => 'Employee not found']));
}

$employee = $result->fetch_assoc();

// Return employee data
echo json_encode($employee);

$stmt->close();
$db->close();
?> 