<?php
// Helper script to generate SQL query for creating admin user
// Open this file in browser: http://localhost/HRMS/create_admin_user.php
// It will show you the SQL query with hashed password

require_once 'db.php';

// Admin user details
$username = 'Pankaj';
$password = 'pankaj@2411';
$name = 'Pankaj';
$role = 'Admin';
$designation = 'Administrator';

// Hash the password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Check if users table has required columns
$columns_result = $conn->query("SHOW COLUMNS FROM users");
$columns = [];
while ($col = $columns_result->fetch_assoc()) {
    $columns[] = $col['Field'];
}

// Build INSERT query based on available columns
$has_email = in_array('email', $columns);
$has_designation = in_array('designation', $columns);
$has_department_id = in_array('department_id', $columns);

$sql_parts = [];
$value_parts = [];

// Required fields
$sql_parts[] = "name";
$value_parts[] = "'" . $conn->real_escape_string($name) . "'";

$sql_parts[] = "username";
$value_parts[] = "'" . $conn->real_escape_string($username) . "'";

$sql_parts[] = "password";
$value_parts[] = "'" . $conn->real_escape_string($hashed_password) . "'";

$sql_parts[] = "role";
$value_parts[] = "'" . $conn->real_escape_string($role) . "'";

// Optional fields
if ($has_designation) {
    $sql_parts[] = "designation";
    $value_parts[] = "'" . $conn->real_escape_string($designation) . "'";
}

if ($has_email) {
    $sql_parts[] = "email";
    $value_parts[] = "NULL";
}

if ($has_department_id) {
    $sql_parts[] = "department_id";
    $value_parts[] = "NULL";
}

$columns_str = implode(', ', $sql_parts);
$values_str = implode(', ', $value_parts);

$sql = "INSERT INTO users ($columns_str) VALUES ($values_str);";

// Output as HTML for browser
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Create Admin User - SQL Query</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #333; }
        .sql-box { background: #f8f8f8; border: 1px solid #ddd; padding: 15px; border-radius: 5px; font-family: 'Courier New', monospace; white-space: pre-wrap; word-wrap: break-word; margin: 20px 0; }
        .info { background: #e7f3ff; border-left: 4px solid #2196F3; padding: 10px; margin: 10px 0; }
        .warning { background: #fff3cd; border-left: 4px solid #ffc107; padding: 10px; margin: 10px 0; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Create Admin User - SQL Query</h1>
        
        <div class="info">
            <strong>Username:</strong> <?php echo htmlspecialchars($username); ?><br>
            <strong>Password (plain text):</strong> <?php echo htmlspecialchars($password); ?><br>
            <strong>Role:</strong> <?php echo htmlspecialchars($role); ?><br>
            <strong>Name:</strong> <?php echo htmlspecialchars($name); ?>
        </div>
        
        <div class="warning">
            <strong>Important:</strong> Copy the SQL query below and run it in your database (phpMyAdmin or MySQL client).
        </div>
        
        <h2>SQL Query:</h2>
        <div class="sql-box"><?php echo htmlspecialchars($sql); ?></div>
        
        <h2>Password Hash (for reference):</h2>
        <div class="sql-box"><?php echo htmlspecialchars($hashed_password); ?></div>
        
        <p><strong>Steps:</strong></p>
        <ol>
            <li>Copy the SQL query from above</li>
            <li>Open phpMyAdmin or your MySQL client</li>
            <li>Select your database</li>
            <li>Go to SQL tab</li>
            <li>Paste the query and execute</li>
            <li>After running, you can login with username: <strong>Pankaj</strong> and password: <strong>pankaj@2411</strong></li>
            <li>Login ke baad <strong>admin_dashboard.html</strong> open hoga</li>
        </ol>
    </div>
</body>
</html>
<?php
$conn->close();
?>
