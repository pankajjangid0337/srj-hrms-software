<?php
$conn = new mysqli("localhost", "root", "", "hrms"); // Change if needed

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$sender = $_POST['sender'] ?? '';
$receiver = $_POST['receiver'] ?? '';
$message = $_POST['message'] ?? '';

if ($sender && $receiver && $message) {
    $stmt = $conn->prepare("INSERT INTO messages (sender, receiver, message) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $sender, $receiver, $message);
    if ($stmt->execute()) {
        echo "success";
    } else {
        echo "error";
    }
} else {
    echo "missing_fields";
}
?>
