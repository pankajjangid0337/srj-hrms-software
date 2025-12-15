<?php
header('Content-Type: application/json');
require 'db.php';

try {
    // Get all employees (users with role = 'Employee')
    $sql = "SELECT id, name, designation, username FROM users WHERE role = 'Employee' ORDER BY name";
    $result = $conn->query($sql);

    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }

    $employees = [];
    while($row = $result->fetch_assoc()) {
        $employees[] = [
            'id' => $row['id'],
            'name' => $row['name'],
            'designation' => $row['designation'],
            'username' => $row['username'],
            'display_text' => $row['name'] . ' (' . $row['designation'] . ')'
        ];
    }

    $response = [
        'success' => true,
        'count' => count($employees),
        'employees' => $employees,
        'names_only' => array_column($employees, 'name'),
        'message' => count($employees) > 0 ? 'Employees found' : 'No employees found in database'
    ];

    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
} finally {
    $conn->close();
}
?>
