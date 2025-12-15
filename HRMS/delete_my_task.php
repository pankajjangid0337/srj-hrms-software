<?php
include 'db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    echo 'Not logged in';
    exit();
}

$user_id = $_SESSION['user_id'];
$id = $_POST['id'] ?? '';

if ($id) {
    $stmt = $conn->prepare("DELETE FROM tasks WHERE id=? AND assigned_to=?");
    $stmt->bind_param("ii", $id, $user_id);
    if ($stmt->execute()) {
        echo 'success';
    } else {
        echo 'Database error: ' . $stmt->error;
    }
} else {
    echo 'Missing task ID';
}
?> 