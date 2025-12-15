<?php
header('Content-Type: application/json');
require 'db.php';

$response = ['success' => false, 'message' => ''];

try {
    // Get POST data
    $id = isset($_POST['id']) ? intval($_POST['id']) : null;

    if (!$id) {
        throw new Exception('ID is required');
    }

    // Delete record
    $stmt = $conn->prepare("DELETE FROM performance_targets WHERE id = ?");
    if (!$stmt) {
        throw new Exception("Failed to prepare delete statement: " . $conn->error);
    }
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = 'Target deleted successfully';
    } else {
        throw new Exception("Failed to delete: " . $stmt->error);
    }
    $stmt->close();

} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    http_response_code(400);
}

echo json_encode($response);
$conn->close();
?>

