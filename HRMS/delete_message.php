<?php
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

// Database connection
$conn = new mysqli('localhost', 'root', '', 'hrms');
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'error' => 'Database connection failed']));
}

$messageId = $_POST['id'] ?? 0;

if (empty($messageId)) {
    echo json_encode(['success' => false, 'error' => 'Invalid message ID']);
    exit;
}

// Delete message from database
$stmt = $conn->prepare("DELETE FROM messages WHERE id = ?");
$stmt->bind_param("i", $messageId);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $conn->error]);
}

$stmt->close();
$conn->close();
