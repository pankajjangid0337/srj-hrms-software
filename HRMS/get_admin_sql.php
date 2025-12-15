<?php
// Simple script to output SQL query directly
// Run: php get_admin_sql.php (or open in browser)

require_once 'db.php';

$username = 'Pankaj';
$password = 'pankaj@2411';
$name = 'Pankaj';
$role = 'Admin';
$designation = 'Administrator';

$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Check columns
$columns_result = $conn->query("SHOW COLUMNS FROM users");
$columns = [];
while ($col = $columns_result->fetch_assoc()) {
    $columns[] = $col['Field'];
}

$sql_parts = [];
$value_parts = [];

$sql_parts[] = "name";
$value_parts[] = "'" . $conn->real_escape_string($name) . "'";

$sql_parts[] = "username";
$value_parts[] = "'" . $conn->real_escape_string($username) . "'";

$sql_parts[] = "password";
$value_parts[] = "'" . $conn->real_escape_string($hashed_password) . "'";

$sql_parts[] = "role";
$value_parts[] = "'" . $conn->real_escape_string($role) . "'";

if (in_array('designation', $columns)) {
    $sql_parts[] = "designation";
    $value_parts[] = "'" . $conn->real_escape_string($designation) . "'";
}

if (in_array('email', $columns)) {
    $sql_parts[] = "email";
    $value_parts[] = "NULL";
}

if (in_array('department_id', $columns)) {
    $sql_parts[] = "department_id";
    $value_parts[] = "NULL";
}

$columns_str = implode(', ', $sql_parts);
$values_str = implode(', ', $value_parts);

$sql = "INSERT INTO users ($columns_str) VALUES ($values_str);";

// Output plain text
header('Content-Type: text/plain; charset=utf-8');
echo $sql . "\n";
$conn->close();
?>

