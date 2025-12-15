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

$query = "SELECT lt.name, lb.balance 
          FROM leave_balances lb
          JOIN leave_types lt ON lb.leave_type_id = lt.id
          WHERE lb.employee_id = ?";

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
$balances = [
    'sick' => 0,
    'casual' => 0,
    'annual' => 0
];

while ($row = $result->fetch_assoc()) {
    switch (strtolower($row['name'])) {
        case 'sick leave':
            $balances['sick'] = (int)$row['balance'];
            break;
        case 'casual leave':
            $balances['casual'] = (int)$row['balance'];
            break;
        case 'annual leave':
            $balances['annual'] = (int)$row['balance'];
            break;
    }
}

echo json_encode($balances);

$stmt->close();
$db->close();
?>