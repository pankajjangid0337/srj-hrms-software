<?php
header('Content-Type: application/json');
include 'db.php';

$sender = $_GET['sender'] ?? '';
$receiver = $_GET['receiver'] ?? '';

if (!$sender || !$receiver) {
    echo json_encode(['error' => 'Missing sender or receiver']);
    exit;
}

$sql = "SELECT * FROM messages WHERE 
        (sender = ? AND receiver = ?) 
        OR (sender = ? AND receiver = ?)
        ORDER BY created_at ASC";
$stmt = $conn->prepare($sql);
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
?> 