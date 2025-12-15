<?php
include 'db.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    echo 'Not logged in';
    exit();
}

$user_id = $_SESSION['user_id'];

$id = $_POST['id'] ?? '';
$title = $_POST['title'] ?? '';
$description = $_POST['description'] ?? '';
$status = $_POST['status'] ?? '';
$priority = $_POST['priority'] ?? '';
$due_date = $_POST['due_date'] ?? '';

if (empty($title) || empty($status) || empty($priority) || empty($due_date)) {
    echo 'Missing required fields';
    exit();
}

try {
    if (!empty($id)) {
        // Update existing task (only if it belongs to this user)
        $stmt = $conn->prepare("UPDATE tasks SET title=?, description=?, status=?, priority=?, due_date=? WHERE id=? AND assigned_to=?");
        $stmt->bind_param("sssssis", $title, $description, $status, $priority, $due_date, $id, $user_id);
    } else {
        // Insert new task
        $stmt = $conn->prepare("INSERT INTO tasks (title, description, status, priority, assigned_to, due_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $title, $description, $status, $priority, $user_id, $due_date);
    }

    if ($stmt->execute()) {
        echo 'success';
    } else {
        echo 'Database error: ' . $stmt->error;
    }
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage();
}
?> 

