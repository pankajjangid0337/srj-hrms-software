<?php
header('Content-Type: application/json');
require 'db.php';

try {
    // Get query parameters
    $task_id = isset($_GET['id']) ? intval($_GET['id']) : null;
    $employee_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : null;
    $status = isset($_GET['status']) ? $_GET['status'] : null;
    $priority = isset($_GET['priority']) ? $_GET['priority'] : null;
    $overdue_only = isset($_GET['overdue_only']) ? $_GET['overdue_only'] === 'true' : false;
    $with_employee_details = isset($_GET['with_employee_details']) ? $_GET['with_employee_details'] === 'true' : false;
    $from_date = isset($_GET['from_date']) ? $_GET['from_date'] : null;
    $to_date = isset($_GET['to_date']) ? $_GET['to_date'] : null;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : null;
    $order_by = isset($_GET['order_by']) ? $_GET['order_by'] : 'created_at';
    $order_direction = isset($_GET['order_direction']) ? $_GET['order_direction'] : 'DESC';

    // Build dynamic WHERE clause
    $where_conditions = [];
    $params = [];
    $types = "";

    // Filter by task ID
    if ($task_id) {
        $where_conditions[] = "t.id = ?";
        $params[] = $task_id;
        $types .= "i";
    }

    // Filter by employee ID
    if ($employee_id) {
        $where_conditions[] = "t.assigned_to = ?";
        $params[] = $employee_id;
        $types .= "i";
    }

    // Filter by status
    if ($status) {
        $where_conditions[] = "t.status = ?";
        $params[] = $status;
        $types .= "s";
    }

    // Filter by priority
    if ($priority) {
        $where_conditions[] = "t.priority = ?";
        $params[] = $priority;
        $types .= "s";
    }

    // Filter overdue tasks only
    if ($overdue_only) {
        $where_conditions[] = "t.status != 'Completed' AND t.due_date <= CURDATE()";
    }

    // Filter by date range
    if ($from_date) {
        $where_conditions[] = "t.due_date >= ?";
        $params[] = $from_date;
        $types .= "s";
    }

    if ($to_date) {
        $where_conditions[] = "t.due_date <= ?";
        $params[] = $to_date;
        $types .= "s";
    }

    // Build SELECT clause
    if ($with_employee_details) {
        $select_clause = "SELECT t.*, 
                         u.name as employee_name, 
                         u.username as employee_username,
                         u.designation as employee_designation,
                         CASE 
                             WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                             ELSE 0
                         END as isOverdue
                         FROM tasks t
                         LEFT JOIN users u ON t.assigned_to = u.id";
    } else {
        $select_clause = "SELECT t.*, 
                         CASE 
                             WHEN t.status != 'Completed' AND t.due_date <= CURDATE() THEN 1
                             ELSE 0
                         END as isOverdue
                         FROM tasks t";
    }

    // Build WHERE clause
    $where_clause = "";
    if (!empty($where_conditions)) {
        $where_clause = " WHERE " . implode(" AND ", $where_conditions);
    }

    // Build ORDER BY clause
    $order_clause = " ORDER BY t." . $order_by . " " . $order_direction;

    // Build LIMIT clause
    $limit_clause = "";
    if ($limit) {
        $limit_clause = " LIMIT " . $limit;
    }

    // Complete SQL query
    $sql = $select_clause . $where_clause . $order_clause . $limit_clause;

    // Execute query
    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }

    $tasks = [];
    while($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }

    // Prepare response
    $response = [
        'success' => true,
        'count' => count($tasks),
        'tasks' => $tasks,
        'query_info' => [
            'sql' => $sql,
            'filters_applied' => [
                'task_id' => $task_id,
                'employee_id' => $employee_id,
                'status' => $status,
                'priority' => $priority,
                'overdue_only' => $overdue_only,
                'with_employee_details' => $with_employee_details,
                'from_date' => $from_date,
                'to_date' => $to_date,
                'limit' => $limit,
                'order_by' => $order_by,
                'order_direction' => $order_direction
            ]
        ]
    ];

    // If single task requested and not found
    if ($task_id && count($tasks) === 0) {
        http_response_code(404);
        $response = [
            'success' => false,
            'error' => 'Task not found',
            'task_id' => $task_id
        ];
    }

    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
} finally {
    if (isset($stmt)) {
        $stmt->close();
    }
    $conn->close();
}
?>
