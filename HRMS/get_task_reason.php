<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database configuration
$host = 'localhost';
$dbname = 'hrms';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}

// Get task ID from request
$task_id = $_GET['task_id'] ?? $_POST['task_id'] ?? null;

if (empty($task_id)) {
    echo json_encode(['success' => false, 'message' => 'Task ID is required']);
    exit;
}

try {
    // Fetch all task reasons (history)
    $stmt = $pdo->prepare("SELECT id, reason, image_path, added_by, added_by_name, created_at, updated_at FROM task_reasons WHERE task_id = ? ORDER BY created_at DESC");
    $stmt->execute([$task_id]);
    $reasons = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if ($reasons && count($reasons) > 0) {
        echo json_encode([
            'success' => true,
            'reasons' => $reasons,
            'count' => count($reasons)
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'reasons' => [],
            'count' => 0,
            'message' => 'No reasons provided for this task'
        ]);
    }
    
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
