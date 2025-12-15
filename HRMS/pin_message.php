<?php
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

// Database connection
$conn = new mysqli('localhost', 'root', '', 'hrms');
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'error' => 'Database connection failed']));
}

$messageId = $_POST['id'] ?? 0;
$pinned = $_POST['pinned'] ?? 0;

if (empty($messageId)) {
    echo json_encode(['success' => false, 'error' => 'Invalid message ID']);
    exit;
}

// Update pinned status in database
$stmt = $conn->prepare("UPDATE messages SET pinned = ? WHERE id = ?");
$stmt->bind_param("ii", $pinned, $messageId);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $conn->error]);
}

$stmt->close();
$conn->close();