<?php
$host = "localhost";
$username = "root";
$password = "";
$database = "hrms";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

$sender = $_POST['sender'] ?? '';
$receiver = $_POST['receiver'] ?? '';
$message = $_POST['message'] ?? '';
$timestamp = date('Y-m-d H:i:s');

if (empty($sender) || empty($receiver)) {
  echo "Error: Missing sender or receiver";
  exit;
}

// Handle file upload
$file_path = null;
$file_name = null;
$file_type = null;
$file_size = null;

if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
  $upload_dir = 'uploads/';
  
  // Create uploads directory if it doesn't exist
  if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
  }
  
  $file = $_FILES['file'];
  $file_name = $file['name'];
  $file_type = $file['type'];
  $file_size = $file['size'];
  
  // Generate unique filename to prevent conflicts
  $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);
  $unique_filename = uniqid() . '_' . time() . '.' . $file_extension;
  $file_path = $upload_dir . $unique_filename;
  
  // Move uploaded file
  if (!move_uploaded_file($file['tmp_name'], $file_path)) {
    echo "Error: Failed to upload file";
    exit;
  }
}

// Check if file columns exist in the table
$check_columns = $conn->query("SHOW COLUMNS FROM chat_messages LIKE 'file_path'");
$has_file_columns = $check_columns->num_rows > 0;

if ($has_file_columns) {
  // Insert message with file info
  $stmt = $conn->prepare("INSERT INTO chat_messages (sender, receiver, message, file_path, file_name, file_type, file_size, timestamp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
  if ($stmt === false) {
    echo "Error: Failed to prepare statement: " . $conn->error;
    exit;
  }
  $stmt->bind_param("ssssssss", $sender, $receiver, $message, $file_path, $file_name, $file_type, $file_size, $timestamp);
} else {
  // Insert message without file info (fallback for old table structure)
  $stmt = $conn->prepare("INSERT INTO chat_messages (sender, receiver, message, timestamp) VALUES (?, ?, ?, ?)");
  if ($stmt === false) {
    echo "Error: Failed to prepare statement: " . $conn->error;
    exit;
  }
  $stmt->bind_param("ssss", $sender, $receiver, $message, $timestamp);
}

if ($stmt->execute()) {
  echo "success";
} else {
  echo "Error: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>
