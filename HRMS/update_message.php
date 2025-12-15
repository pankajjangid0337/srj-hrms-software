<?php
ob_clean(); // Clear any buffered output
ini_set('display_errors', 0); // Suppress PHP errors in response
error_reporting(0); // Hide notices/warnings

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

// Database connection
$conn = new mysqli('localhost', 'root', '', 'hrms');
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'error' => 'Database connection failed']));
}

$messageId = $_POST['id'] ?? 0;
$newMessage = $_POST['message'] ?? '';

if (empty($messageId) || empty($newMessage)) {
    // For debugging: log the POST data to a file (remove in production)
    // file_put_contents('update_message_debug.log', print_r($_POST, true));
    echo json_encode(['success' => false, 'error' => 'Invalid input']);
    exit;
}

// Update message in database
$stmt = $conn->prepare("UPDATE messages SET message = ?, updated_at = NOW() WHERE id = ?");
$stmt->bind_param("si", $newMessage, $messageId);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $conn->error]);
}

$stmt->close();
$conn->close();
