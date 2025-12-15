<?php
include 'db.php';
$id = $_POST['id'] ?? 0;
$message = $_POST['message'] ?? '';
if (!$id || $message === '') {
  echo json_encode(['success'=>false,'error'=>'Missing id or message']);
  exit;
}
$stmt = $conn->prepare("UPDATE chat_messages SET message=?, is_edited=1 WHERE id=? AND is_deleted=0");
$stmt->bind_param("si", $message, $id);
if ($stmt->execute()) {
  echo json_encode(['success'=>true]);
} else {
  echo json_encode(['success'=>false,'error'=>$stmt->error]);
}
$stmt->close();
$conn->close();
?> 