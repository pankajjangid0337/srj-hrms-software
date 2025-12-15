<?php
header('Content-Type: application/json');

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
    die(json_encode(['error' => 'Database connection failed']));
}

// For testing, use employee ID 1
$employeeId = 1;
$type = $_GET['type'] ?? 'pending';

// Validate type
if (!in_array($type, ['pending', 'history'])) {
    http_response_code(400);
    die(json_encode(['error' => 'Invalid type parameter']));
}

// Build query
if ($type === 'pending') {
    $query = "SELECT lt.name as leave_type, la.from_date, la.to_date, la.days, la.reason, la.status 
              FROM leave_applications la
              JOIN leave_types lt ON la.leave_type_id = lt.id
              WHERE la.employee_id = ? AND la.status = 'Pending'
              ORDER BY la.applied_at DESC";
} else {
    $query = "SELECT lt.name as leave_type, la.from_date, la.to_date, la.days, la.reason, la.status 
              FROM leave_applications la
              JOIN leave_types lt ON la.leave_type_id = lt.id
              WHERE la.employee_id = ? AND la.status != 'Pending'
              ORDER BY la.applied_at DESC";
}

$stmt = $db->prepare($query);
if (!$stmt) {
    http_response_code(500);
    die(json_encode(['error' => 'Database prepare failed']));
}

$stmt->bind_param("i", $employeeId);
if (!$stmt->execute()) {
    http_response_code(500);
    die(json_encode(['error' => 'Database query failed']));
}

$result = $stmt->get_result();
$leaves = [];

while ($row = $result->fetch_assoc()) {
    $leaves[] = $row;
}

echo json_encode($leaves);

$stmt->close();
$db->close();
?>