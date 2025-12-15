<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Database connection
include_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

// Get posted data
$data = json_decode(file_get_contents("php://input"));

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate required fields
    if (
        !empty($data->sub_department_id) &&
        !empty($data->task_name) &&
        !empty($data->priority) &&
        !empty($data->due_date)
    ) {
        // Check if it's an update or insert
        if (!empty($data->task_id)) {
            // Update existing task
            $query = "UPDATE tasks 
                      SET task_name = :task_name, 
                          description = :description, 
                          priority = :priority, 
                          status = :status, 
                          due_date = :due_date, 
                          assigned_to = :assigned_to,
                          updated_at = NOW()
                      WHERE task_id = :task_id";
            
            $stmt = $db->prepare($query);
            
            $stmt->bindParam(':task_id', $data->task_id);
            $stmt->bindParam(':task_name', $data->task_name);
            $stmt->bindParam(':description', $data->description);
            $stmt->bindParam(':priority', $data->priority);
            $stmt->bindParam(':status', $data->status);
            $stmt->bindParam(':due_date', $data->due_date);
            $stmt->bindParam(':assigned_to', $data->assigned_to);
            
            if ($stmt->execute()) {
                http_response_code(200);
                echo json_encode(array(
                    "status" => "success",
                    "message" => "Task updated successfully."
                ));
            } else {
                http_response_code(503);
                echo json_encode(array(
                    "status" => "error",
                    "message" => "Unable to update task."
                ));
            }
        } else {
            // Insert new task
            $query = "INSERT INTO tasks 
                      (sub_department_id, task_name, description, priority, status, due_date, assigned_to, created_at) 
                      VALUES 
                      (:sub_department_id, :task_name, :description, :priority, :status, :due_date, :assigned_to, NOW())";
            
            $stmt = $db->prepare($query);
            
            $default_status = "pending";
            $stmt->bindParam(':sub_department_id', $data->sub_department_id);
            $stmt->bindParam(':task_name', $data->task_name);
            $stmt->bindParam(':description', $data->description);
            $stmt->bindParam(':priority', $data->priority);
            $stmt->bindParam(':status', $default_status);
            $stmt->bindParam(':due_date', $data->due_date);
            $stmt->bindParam(':assigned_to', $data->assigned_to);
            
            if ($stmt->execute()) {
                http_response_code(201);
                echo json_encode(array(
                    "status" => "success",
                    "message" => "Task created successfully.",
                    "task_id" => $db->lastInsertId()
                ));
            } else {
                http_response_code(503);
                echo json_encode(array(
                    "status" => "error",
                    "message" => "Unable to create task."
                ));
            }
        }
    } else {
        http_response_code(400);
        echo json_encode(array(
            "status" => "error",
            "message" => "Unable to create task. Required data is incomplete."
        ));
    }
} else {
    http_response_code(405);
    echo json_encode(array("message" => "Method not allowed."));
}
?>