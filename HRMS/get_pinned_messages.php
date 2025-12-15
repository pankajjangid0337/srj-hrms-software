<?php
header('Content-Type: application/json');

// Database connection
$conn = new mysqli('localhost', 'username', 'password', 'hr_db');
if ($conn->connect_error) {
    die(json_encode([]));
}

$receiver = $_GET['receiver'] ?? '';
$sender = $_GET['sender'] ?? '';

$query = "SELECT id, sender, receiver, message, file_path, file_name, file_size, file_type, pinned, created_at 
          FROM messages 
          WHERE (sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?)
          ORDER BY pinned DESC, created_at ASC";

$stmt = $conn->prepare($query);
$stmt->bind_param("ssss", $sender, $receiver, $receiver, $sender);
$stmt->execute();
$result = $stmt->get_result();

$messages = [];
while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}

echo json_encode($messages);

$stmt->close();
$conn->close();
