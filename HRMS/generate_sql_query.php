<?php
// Simple script - just outputs SQL query as plain text
// Open in browser or run via command line: php generate_sql_query.php

require_once 'db.php';

$username = 'Pankaj';
$password = 'pankaj@2411';
$name = 'Pankaj';
$role = 'Admin';
$designation = 'Administrator';

// Hash password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Get table columns
$columns_result = $conn->query("SHOW COLUMNS FROM users");
$columns = [];
while ($col = $columns_result->fetch_assoc()) {
    $columns[] = $col['Field'];
}

// Build query parts
$sql_fields = ["name", "username", "password", "role"];
$sql_values = [
    "'" . $conn->real_escape_string($name) . "'",
    "'" . $conn->real_escape_string($username) . "'",
    "'" . $conn->real_escape_string($hashed_password) . "'",
    "'" . $conn->real_escape_string($role) . "'"
];

// Add optional fields if they exist
if (in_array('designation', $columns)) {
    $sql_fields[] = "designation";
    $sql_values[] = "'" . $conn->real_escape_string($designation) . "'";
}

if (in_array('email', $columns)) {
    $sql_fields[] = "email";
    $sql_values[] = "NULL";
}

if (in_array('department_id', $columns)) {
    $sql_fields[] = "department_id";
    $sql_values[] = "NULL";
}

// Build final SQL
$fields_str = implode(', ', $sql_fields);
$values_str = implode(', ', $sql_values);
$sql = "INSERT INTO users ($fields_str) VALUES ($values_str);";

// Output as plain text (for browser or command line)
if (php_sapi_name() === 'cli') {
    // Command line
    echo "\n";
    echo "========================================\n";
    echo "SQL Query for Admin User (Pankaj)\n";
    echo "========================================\n\n";
    echo $sql;
    echo "\n\n";
    echo "Username: Pankaj\n";
    echo "Password: pankaj@2411\n";
    echo "========================================\n";
} else {
    // Browser - output as plain text
    header('Content-Type: text/plain; charset=utf-8');
    echo "========================================\n";
    echo "SQL Query for Admin User (Pankaj)\n";
    echo "========================================\n\n";
    echo $sql;
    echo "\n\n";
    echo "Username: Pankaj\n";
    echo "Password: pankaj@2411\n";
    echo "\n";
    echo "Copy the SQL query above and run it in phpMyAdmin\n";
    echo "========================================\n";
}

$conn->close();
?>

