<?php
// Test script to debug the performance chart API
session_start();
require_once 'db.php';

echo "<h2>Performance Chart API Debug</h2>";

// Check session
if (!isset($_SESSION['user_id'])) {
    echo "<p style='color:red;'>❌ User not logged in</p>";
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? null;

echo "<p><strong>User ID:</strong> $user_id</p>";
echo "<p><strong>Username:</strong> " . ($username ?: 'Not set') . "</p>";

// Get user's department
$department = null;

// Method 1: Check users table
$userStmt = $conn->prepare("SELECT department_id FROM users WHERE id = ?");
$userStmt->bind_param("i", $user_id);
$userStmt->execute();
$userResult = $userStmt->get_result();

if ($userResult->num_rows > 0) {
    $userRow = $userResult->fetch_assoc();
    $department_id = $userRow['department_id'] ?? null;
    echo "<p><strong>Department ID from users:</strong> " . ($department_id ?: 'NULL') . "</p>";
    
    if ($department_id) {
        // Check if department_id is numeric (ID) or string (code/name)
        if (is_numeric($department_id)) {
            // It's a numeric ID, get department name from departments table
            $deptStmt = $conn->prepare("SELECT name FROM departments WHERE id = ?");
            $deptStmt->bind_param("i", $department_id);
            $deptStmt->execute();
            $deptResult = $deptStmt->get_result();
            if ($deptResult->num_rows > 0) {
                $deptRow = $deptResult->fetch_assoc();
                $department = $deptRow['name'];
                echo "<p><strong>Department Name from departments table:</strong> " . $department . "</p>";
            } else {
                echo "<p style='color:orange;'>⚠️ Department ID $department_id not found in departments table</p>";
            }
            $deptStmt->close();
        } else {
            // It's already a department code/name (like HBM, HSM, etc)
            $department = $department_id;
        }
    }
}
$userStmt->close();

// Method 2: Check employees table
if (!$department && $username) {
    $empStmt = $conn->prepare("SELECT department FROM employees WHERE username = ? OR id = ?");
    $empStmt->bind_param("si", $username, $user_id);
    $empStmt->execute();
    $empResult = $empStmt->get_result();
    if ($empResult->num_rows > 0) {
        $empRow = $empResult->fetch_assoc();
        $department = $empRow['department'] ?? null;
        echo "<p><strong>Department from employees:</strong> " . ($department ?: 'NULL') . "</p>";
    }
    $empStmt->close();
}

echo "<p><strong>Final Department:</strong> " . ($department ?: 'NOT FOUND') . "</p>";

if (!$department) {
    echo "<p style='color:red;'>❌ Department not found!</p>";
    exit;
}

// Get all employees from same department
$sql = "SELECT DISTINCT 
        COALESCE(u.id, e.id) as user_id,
        e.id as employee_id,
        COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name, e.first_name) as full_name,
        COALESCE(e.designation, u.designation, '') as designation,
        e.department as dept,
        e.role as emp_role,
        u.role as user_role,
        u.department_id as user_dept_id,
        d.name as dept_name_from_table
       FROM employees e
       LEFT JOIN users u ON e.username = u.username
       LEFT JOIN departments d ON u.department_id = d.id
       WHERE (e.department = ? OR d.name = ? OR u.department_id = ?)
       ORDER BY full_name";

$stmt = $conn->prepare($sql);
// If department is numeric (ID), convert to string for binding
$deptParam = is_numeric($department) ? (int)$department : $department;
$stmt->bind_param("ssi", $department, $department, $deptParam);
$stmt->execute();
$result = $stmt->get_result();

echo "<h3>Employees Found in Department '$department' (searching by name, dept table name, or ID):</h3>";
echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
echo "<tr><th>User ID</th><th>Employee ID</th><th>Name</th><th>Designation</th><th>Emp Department</th><th>User Dept ID</th><th>Role</th></tr>";

$count = 0;
while ($row = $result->fetch_assoc()) {
    $count++;
    echo "<tr>";
    echo "<td>" . ($row['user_id'] ?: 'NULL') . "</td>";
    echo "<td>" . ($row['employee_id'] ?: 'NULL') . "</td>";
    echo "<td>" . htmlspecialchars($row['full_name'] ?: 'NULL') . "</td>";
    echo "<td>" . htmlspecialchars($row['designation'] ?: 'NULL') . "</td>";
    echo "<td>" . htmlspecialchars($row['dept'] ?: 'NULL') . "</td>";
    echo "<td>" . ($row['user_dept_id'] ?: 'NULL') . "</td>";
    echo "<td>" . htmlspecialchars($row['emp_role'] ?: $row['user_role'] ?: 'NULL') . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<p><strong>Total Employees Found:</strong> $count</p>";

$stmt->close();
$conn->close();
?>

