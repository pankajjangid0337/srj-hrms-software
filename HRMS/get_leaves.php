<?php
require 'db.php';

$result = $conn->query("SELECT * FROM leaves ORDER BY id DESC");

$leaves = [];
while ($row = $result->fetch_assoc()) {
  $leaves[] = $row;
}

header('Content-Type: application/json');
echo json_encode($leaves);
?>
