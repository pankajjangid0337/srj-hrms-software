<?php
$servername = "localhost";
$username = "root"; 
$password = "";     
$dbname = "hrms";  

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action == "fetch") {
    $sql = "SELECT * FROM notices ORDER BY notice_date DESC";
    $result = $conn->query($sql);
    $notices = [];
    while($row = $result->fetch_assoc()) {
        $notices[] = $row;
    }
    echo json_encode($notices);
}

if ($action == "add") {
    $title = $conn->real_escape_string($_POST['title']);
    $sql = "INSERT INTO notices (notice_title) VALUES ('$title')";
    echo ($conn->query($sql) === TRUE) ? "success" : "error";
}

if ($action == "delete") {
    $id = intval($_POST['id']);
    $sql = "DELETE FROM notices WHERE id=$id";
    echo ($conn->query($sql) === TRUE) ? "success" : "error";
}

$conn->close();
?>
