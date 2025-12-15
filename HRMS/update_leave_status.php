<?php
include 'db.php';

$id = $_POST['id'] ?? null;
$status = $_POST['status'] ?? null;

if (!$id || !$status) {
  echo "Missing parameters";
  exit;
}

$stmt = $conn->prepare("UPDATE leaves SET status=? WHERE id=?");
if ($stmt) {
  $stmt->bind_param("si", $status, $id);
  if ($stmt->execute()) {
    echo "success";
  } else {
    echo "DB error";
  }
} else {
  echo "Prepare failed";
}
?>
