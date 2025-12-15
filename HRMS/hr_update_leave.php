<?php
header('Content-Type: text/plain');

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
    die("Database connection failed");
}

// Get POST data
$leaveId = $_POST['leave_id'] ?? null;
$status = $_POST['status'] ?? null;

// Validate input
if (!$leaveId || !in_array($status, ['Approved', 'Rejected'])) {
    http_response_code(400);
    die("Invalid request data");
}

// Update leave status
$stmt = $db->prepare("UPDATE leave_applications SET status = ? WHERE id = ?");
$stmt->bind_param("si", $status, $leaveId);

if ($stmt->execute()) {
    // If approved, deduct from leave balance
    if ($status === 'Approved') {
        $updateBalance = $db->prepare("
            UPDATE leave_balances lb
            JOIN leave_applications la ON lb.employee_id = la.employee_id AND lb.leave_type_id = la.leave_type_id
            SET lb.balance = lb.balance - la.days
            WHERE la.id = ?
        ");
        $updateBalance->bind_param("i", $leaveId);
        $updateBalance->execute();
        $updateBalance->close();
    }
    echo "success";
} else {
    http_response_code(500);
    echo "Error updating leave status";
}

$stmt->close();
$db->close();
?>