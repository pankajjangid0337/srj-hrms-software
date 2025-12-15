<?php
require_once 'db.php';

echo "<h2>Finding Admin User Credentials:</h2>";

// Method 1: Check for users with Admin role
$sql = "SELECT id, username, name, role, password FROM users WHERE role = 'Admin' LIMIT 10";
$result = $conn->query($sql);

echo "<h3>Users with 'Admin' role:</h3>";
if ($result && $result->num_rows > 0) {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Password (type)</th><th>Try Password</th></tr>";
    
    while ($row = $result->fetch_assoc()) {
        $password_type = '';
        $try_password = '';
        
        if ($row['password'] === 'password123') {
            $password_type = 'Default password';
            $try_password = 'password123';
        } else if (strlen($row['password']) > 50) {
            $password_type = 'Hashed password';
            $try_password = 'Check database or reset';
        } else {
            $password_type = 'Plain text';
            $try_password = htmlspecialchars(substr($row['password'], 0, 20));
        }
        
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['id']) . "</td>";
        echo "<td><strong style='color: blue; font-size: 18px;'>" . htmlspecialchars($row['username']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($row['name']) . "</td>";
        echo "<td>" . $password_type . "</td>";
        echo "<td><strong style='color: green;'>" . $try_password . "</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No user found with 'Admin' role in database.</p>";
    echo "<p>You may need to create an admin user. Common usernames to check: 'admin', 'administrator'</p>";
}

// Method 2: Check common admin usernames
echo "<br><br><h3>Checking common admin usernames:</h3>";
$common_usernames = ['admin', 'administrator', 'Admin', 'ADMIN'];
$found_any = false;

foreach ($common_usernames as $username) {
    $check_sql = "SELECT id, username, name, role, password FROM users WHERE username = ?";
    $stmt = $conn->prepare($check_sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $check_result = $stmt->get_result();
    
    if ($check_result && $check_result->num_rows > 0) {
        $found_any = true;
        $user_row = $check_result->fetch_assoc();
        echo "<p><strong>✅ Found:</strong> Username = '<strong style='color: blue;'>" . htmlspecialchars($user_row['username']) . "</strong>' | Role = '" . htmlspecialchars($user_row['role']) . "' | Name = '" . htmlspecialchars($user_row['name']) . "'</p>";
        
        if ($user_row['password'] === 'password123') {
            echo "<p style='color: green; font-weight: bold;'>🔑 Password: <strong>password123</strong></p>";
        } else {
            echo "<p style='color: orange;'>⚠️ Password is hashed. Try: <strong>password123</strong> (default) or contact database admin.</p>";
        }
    }
    $stmt->close();
}

if (!$found_any) {
    echo "<p style='color: red;'>❌ No common admin usernames found.</p>";
}

// Method 3: Show all Director/Admin/HR users
echo "<br><br><h3>All users with Admin/Director/HR roles:</h3>";
$all_sql = "SELECT id, username, name, role FROM users WHERE role IN ('Admin', 'Director', 'HR') ORDER BY role, username";
$all_result = $conn->query($all_sql);

if ($all_result && $all_result->num_rows > 0) {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr><th>ID</th><th>Username</th><th>Name</th><th>Role</th></tr>";
    
    while ($row = $all_result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['id']) . "</td>";
        echo "<td><strong>" . htmlspecialchars($row['username']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($row['name']) . "</td>";
        echo "<td>" . htmlspecialchars($row['role']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<p><strong>💡 Tip:</strong> Try these usernames with password: <strong>password123</strong></p>";
} else {
    echo "<p style='color: red;'>❌ No Admin/Director/HR users found.</p>";
}

$conn->close();
?>

