<?php
header('Content-Type: application/json');
require_once 'config.php';

try {
    // Query to get HODs only
    $sql = "
        SELECT 
            id,
            name,
            designation,
            CONCAT(name, ' (', designation, ')') as display_text
        FROM employees 
        WHERE designation LIKE '%HOD%' OR designation LIKE '%Head%'
        ORDER BY name
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'employees' => $employees
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching HODs list: ' . $e->getMessage()
    ]);
}
?>