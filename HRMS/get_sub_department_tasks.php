<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Database connection
include_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    $sub_department_id = isset($_GET['sub_department_id']) ? $_GET['sub_department_id'] : null;
    
    if ($sub_department_id) {
        // Query to get tasks by sub-department
        $query = "SELECT t.task_id, t.task_name, t.description, t.priority, t.status, 
                         t.due_date, t.assigned_to, e.first_name, e.last_name
                  FROM tasks t
                  LEFT JOIN employees e ON t.assigned_to = e.employee_id
                  WHERE t.sub_department_id = :sub_department_id
                  ORDER BY t.priority, t.due_date";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':sub_department_id', $sub_department_id);
        $stmt->execute();
        
        $tasks = array();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tasks[] = $row;
        }
        
        http_response_code(200);
        echo json_encode(array(
            "status" => "success",
            "data" => $tasks
        ));
    } else {
        http_response_code(400);
        echo json_encode(array(
            "status" => "error",
            "message" => "Sub-department ID is required"
        ));
    }
} else {
    http_response_code(405);
    echo json_encode(array("message" => "Method not allowed."));
}
?>