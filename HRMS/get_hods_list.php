<?php
header('Content-Type: application/json');
require 'db.php';

try {
    // Get both HODs and Employees from employees table with users.id mapping
    $employees = [];

    // Fetch HODs and Employees
    $sql = "SELECT e.id, e.first_name, e.last_name, e.username, e.role, e.designation, e.department, u.id as user_id
            FROM employees e 
            LEFT JOIN users u ON e.username = u.username
            WHERE e.role LIKE '%HOD%' 
               OR e.role = 'Employee' 
               OR e.role = 'Head' 
               OR e.role = 'sub-hod/employee' 
               OR e.designation = 'HOD' 
               OR (e.role NOT LIKE '%HOD%' AND e.designation != 'HOD' AND e.role IS NOT NULL)
            ORDER BY e.role, e.first_name, e.last_name";
    $result = $conn->query($sql);
    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }
    while ($row = $result->fetch_assoc()) {
        $full_name = trim($row['first_name'] . ' ' . $row['last_name']);
        if ($full_name === '') {
            $full_name = $row['username'] ?: 'Unnamed Employee';
        }
        $employees[] = [
            'id' => $row['user_id'] ?: $row['id'],
            'user_id' => $row['user_id'] ?? null,
            'name' => $full_name,
            'designation' => $row['designation'] ?: $row['role'],
            'username' => $row['username'],
            'department' => $row['department'] ?: 'UNKNOWN',
            'role' => $row['role'],
            'display_text' => $full_name . ' (' . ($row['designation'] ?: $row['role'] ?: 'Employee') . ')'
        ];
    }

    // Fetch Directors from users table
    $director_sql = "SELECT u.id, u.name, u.username, u.role, u.department_id, d.name AS department_name
                     FROM users u
                     LEFT JOIN departments d ON u.department_id = d.id
                     WHERE u.role = 'Director'";
    $director_result = $conn->query($director_sql);
    if ($director_result === false) {
        throw new Exception("Director query failed: " . $conn->error);
    }
    while ($row = $director_result->fetch_assoc()) {
        $full_name = $row['name'] ?: ($row['username'] ?: 'Director');
        $departmentName = $row['department_name'] ?: 'Director';
        $employees[] = [
            'id' => $row['id'],
            'user_id' => $row['id'],
            'name' => $full_name,
            'designation' => 'Director',
            'username' => $row['username'],
            'department' => $departmentName,
            'role' => $row['role'],
            'display_text' => $full_name . ' (Director)'
        ];
    }
    
    // Debug: Log the result
    error_log("Employees found: " . count($employees));

    $response = [
        'success' => true,
        'count' => count($employees),
        'hods' => $employees,
        'employees' => $employees,
        'names_only' => array_column($employees, 'name'),
        'message' => count($employees) > 0 ? 'HODs and Employees found' : 'No HODs or Employees found in database'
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