<?php
$host = "localhost";
$username = "root";
$password = "";
$dbname = "hrms";

// Connect
$conn = new mysqli($host, $username, $password, $dbname);
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Check required fields
if (
  isset($_POST['employee_name']) &&
  isset($_POST['leave_type']) &&
  isset($_POST['from_date']) &&
  isset($_POST['to_date']) &&
  isset($_POST['reason'])
) {
  $employee = $_POST['employee_name'];
  $type = $_POST['leave_type'];
  $from = $_POST['from_date'];
  $to = $_POST['to_date'];
  $reason = $_POST['reason'];

  // Prepare insert query
  $stmt = $conn->prepare("INSERT INTO leaves (employee_name, leave_type, from_date, to_date, reason) VALUES (?, ?, ?, ?, ?)");
  
  // Check if statement is valid
  if ($stmt === false) {
    echo "Statement prepare failed: " . $conn->error;
    exit;
  }

  $stmt->bind_param("sssss", $employee, $type, $from, $to, $reason);

  if ($stmt->execute()) {
    echo "success";
  } else {
    echo "Insert failed: " . $stmt->error;
  }

  $stmt->close();
} else {
  echo "Missing required fields";
}

$conn->close();
?>
