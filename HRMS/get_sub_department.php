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
        // Query to get employees by sub-department
        $query = "SELECT employee_id, first_name, last_name, email, position 
                  FROM employees 
                  WHERE sub_department_id = :sub_department_id 
                  AND status = 'active' 
                  ORDER BY first_name, last_name";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':sub_department_id', $sub_department_id);
        $stmt->execute();
        
        $employees = array();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $employees[] = $row;
        }
        
        http_response_code(200);
        echo json_encode(array(
            "status" => "success",
            "data" => $employees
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