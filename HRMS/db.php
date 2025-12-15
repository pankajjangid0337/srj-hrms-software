<?php
$host = getenv('DB_HOST') ?: "localhost";
$user = getenv('DB_USER') ?: "root";
$pass = getenv('DB_PASS') ?: "";
$dbname = getenv('DB_NAME') ?: "hrms";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    // Only output JSON if this is an API context, otherwise just die silently
    if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
        header('Content-Type: application/json');
        header('X-Content-Type-Options: nosniff');
        die(json_encode(["success" => false, "error" => "Database connection failed: " . $conn->connect_error]));
    } else {
        die();
    }
}
