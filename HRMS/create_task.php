<?php
header('Content-Type: application/json');
require_once 'db_config.php';

$response = ['success' => false];

try {
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate input
    if (empty($data['title']) || empty($data['description'])) {
        throw new Exception('Missing required fields');
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO tasks (
            title, 
            description, 
            status, 
            priority, 
            assigned_to, 
            from_date, 
            due_date, 
            in_progress_date,
            created_at,
            updated_at
        ) VALUES (
            :title,
            :description,
            :status,
            :priority,
            :assigned_to,
            :from_date,
            :due_date,
            :in_progress_date,
            NOW(),
            NOW()
        )
    ");
    
    $success = $stmt->execute([
        ':title' => $data['title'],
        ':description' => $data['description'],
        ':status' => $data['status'],
        ':priority' => $data['priority'],
        ':assigned_to' => $data['assigned_to'],
        ':from_date' => $data['from_date'],
        ':due_date' => $data['due_date'],
        ':in_progress_date' => $data['in_progress_date']
    ]);
    
    if ($success) {
        $response['success'] = true;
        $response['id'] = $pdo->lastInsertId();
    } else {
        throw new Exception('Failed to create task');
    }
} catch (Exception $e) {
    $response['error'] = $e->getMessage();
}

echo json_encode($response);
?>