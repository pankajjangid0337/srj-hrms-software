<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Only POST method allowed']);
    exit;
}

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);
$task_id = $input['task_id'] ?? $_POST['task_id'] ?? null;
$reason = $input['reason'] ?? $_POST['reason'] ?? null;
$image_path = null;

// Handle image upload
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $uploadDir = 'uploads/task_reasons/';
    
    // Create directory if it doesn't exist
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $fileExtension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
    $fileName = 'task_' . $task_id . '_' . time() . '_' . uniqid() . '.' . $fileExtension;
    $uploadPath = $uploadDir . $fileName;
    
    // Validate file type
    $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array(strtolower($fileExtension), $allowedTypes)) {
        echo json_encode(['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, GIF, and WebP are allowed.']);
        exit;
    }
    
    // Validate file size (max 5MB)
    if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'File size too large. Maximum 5MB allowed.']);
        exit;
    }
    
    if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
        $image_path = $uploadPath;
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to upload image.']);
        exit;
    }
}

// Validate input
if (empty($task_id) || (empty($reason) && empty($image_path))) {
    echo json_encode(['success' => false, 'message' => 'Task ID and either reason or image are required']);
    exit;
}

try {
    // Check if task exists
    $checkStmt = $pdo->prepare("SELECT id FROM tasks WHERE id = ?");
    $checkStmt->execute([$task_id]);
    
    if (!$checkStmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Task not found']);
        exit;
    }
    
    // Get user information from session or use defaults for testing
    session_start();
    $added_by = $_SESSION['user_id'] ?? null;
    $added_by_name = $_SESSION['username'] ?? $_SESSION['name'] ?? 'Unknown User';
    
    // Always insert new reason (maintain history)
    $insertStmt = $pdo->prepare("INSERT INTO task_reasons (task_id, reason, image_path, added_by, added_by_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())");
    $insertStmt->execute([$task_id, $reason, $image_path, $added_by, $added_by_name]);
    
    // Update Reasons column in tasks table
    // Check if Reasons column exists
    $checkColumnStmt = $pdo->prepare("SHOW COLUMNS FROM tasks LIKE 'Reasons'");
    $checkColumnStmt->execute();
    $columnExists = $checkColumnStmt->rowCount() > 0;
    
    if ($columnExists) {
        // Update Reasons column in tasks table
        $updateTaskStmt = $pdo->prepare("UPDATE tasks SET Reasons = ? WHERE id = ?");
        $updateTaskStmt->execute([$reason, $task_id]);
    }
    
    echo json_encode([
        'success' => true, 
        'message' => 'Reason saved successfully',
        'action' => 'added',
        'reason_id' => $pdo->lastInsertId()
    ]);
    
} catch(PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
