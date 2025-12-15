<?php
header('Content-Type: application/json');
include 'db.php';

$sender = $_POST['sender'] ?? '';
$receiver = $_POST['receiver'] ?? '';
$message = $_POST['message'] ?? '';

if (!$sender || !$receiver || !$message) {
    echo json_encode(['error' => 'Missing fields']);
    exit;
}

$sql = "INSERT INTO messages (sender, receiver, message, created_at) VALUES (?, ?, ?, NOW())";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['error' => 'SQL prepare failed: ' . $conn->error]);
    $conn->close();
    exit;
}
$stmt->bind_param("sss", $sender, $receiver, $message);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['error' => 'Database error']);
}

$stmt->close();
$conn->close();
?> 