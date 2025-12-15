<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$employee = isset($_POST['employee']) ? trim($_POST['employee']) : '';
$admin = 'HR Admin';

if (empty($employee)) {
    echo json_encode(['success' => false, 'error' => 'Missing employee name']);
    exit;
}

// Prepare the SQL statement
$query = "UPDATE chat_messages SET is_deleted=1 WHERE (sender=? AND receiver=?) OR (sender=? AND receiver=?)";
$stmt = $conn->prepare($query);

if (!$stmt) {
    echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $conn->error]);
    $conn->close();
    exit;
}

$stmt->bind_param("ssss", $admin, $employee, $employee, $admin);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $stmt->error]);
}

$stmt->close();
$conn->close();
?>