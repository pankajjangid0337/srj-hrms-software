<?php
header('Content-Type: application/json');

// Database configuration
$dbHost = 'localhost';
$dbUser = 'root'; // Change to your username
$dbPass = '';     // Change to your password
$dbName = 'hrms';

// Create connection
$db = new mysqli($dbHost, $dbUser, $dbPass, $dbName);

// Check connection
if ($db->connect_error) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed']));
}

// Get filter parameters
$status = $_GET['status'] ?? null;
$type = $_GET['type'] ?? null;
$fromDate = $_GET['from_date'] ?? null;

// Build base query
$query = "SELECT la.id, e.name as employee_name, lt.name as leave_type, 
          la.from_date, la.to_date, la.days, la.reason, la.status 
          FROM leave_applications la
          JOIN employees e ON la.employee_id = e.id
          JOIN leave_types lt ON la.leave_type_id = lt.id";

// Add where conditions based on filters
$conditions = [];
$params = [];
$types = '';

if ($status && $status !== 'all') {
    $conditions[] = "la.status = ?";
    $params[] = $status;
    $types .= 's';
}

if ($type && $type !== 'all') {
    $conditions[] = "lt.name = ?";
    $params[] = $type;
    $types .= 's';
}

if ($fromDate) {
    $conditions[] = "la.from_date >= ?";
    $params[] = $fromDate;
    $types .= 's';
}

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY la.applied_at DESC";

// Prepare and execute
$stmt = $db->prepare($query);
if (!$stmt) {
    http_response_code(500);
    die(json_encode(['error' => 'Database prepare failed']));
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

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