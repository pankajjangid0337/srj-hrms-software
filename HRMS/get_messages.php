<?php
$host = "localhost";
$username = "root";
$password = "";
$database = "hrms";

$conn = new mysqli($host, $username, $password, $database);
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

$sender = $_GET['sender'] ?? '';
$receiver = $_GET['receiver'] ?? '';

if (empty($sender) || empty($receiver)) {
  echo json_encode([]);
  exit;
}

// Check if file columns exist in the table
$check_columns = $conn->query("SHOW COLUMNS FROM chat_messages LIKE 'file_path'");
$has_file_columns = $check_columns->num_rows > 0;

if ($has_file_columns) {
  $stmt = $conn->prepare("
    SELECT sender, message, file_path, file_name, file_type, file_size, timestamp
    FROM chat_messages
    WHERE ((sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?))
      AND (is_deleted IS NULL OR is_deleted=0)
    ORDER BY timestamp ASC
  ");
} else {
  $stmt = $conn->prepare("
    SELECT sender, message, timestamp
    FROM chat_messages
    WHERE ((sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?))
      AND (is_deleted IS NULL OR is_deleted=0)
    ORDER BY timestamp ASC
  ");
}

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
