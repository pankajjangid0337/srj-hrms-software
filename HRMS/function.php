<?php
include 'db.php';

function getAllEmployees() {
    global $conn;
    $sql = "SELECT * FROM users WHERE role = 'Employee'";
    $result = $conn->query($sql);
    if ($result === false) {
        return [];
    }
    return $result->fetch_all(MYSQLI_ASSOC);
}

function addEmployee($name, $designation, $username, $password) {
    global $conn;
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $sql = "INSERT INTO users (name, designation, role, username, password) VALUES (?, ?, 'Employee', ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("ssss", $name, $designation, $username, $hashed_password);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

function updateEmployee($id, $name, $designation) {
    global $conn;
    $sql = "UPDATE users SET name = ?, designation = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("ssi", $name, $designation, $id);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

function deleteEmployee($id) {
    global $conn;
    $sql = "DELETE FROM users WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("i", $id);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}
?>