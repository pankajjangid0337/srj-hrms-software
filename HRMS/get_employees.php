<?php
// Suppress all errors and warnings for clean JSON output
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');
require 'db.php';

// Configure session settings
ini_set('session.cookie_lifetime', 86400); // 24 hours
ini_set('session.gc_maxlifetime', 86400); // 24 hours
session_start();

// Debug logging
error_log("Get Employees Debug - Session user_id: " . ($_SESSION['user_id'] ?? 'Not set'));
error_log("Get Employees Debug - Session role: " . ($_SESSION['role'] ?? 'Not set'));

// Check if user is logged in as HOD, Admin, HR, or Director
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['HOD', 'Admin', 'HR', 'Director'])) {
    error_log("Get Employees Debug - Access denied for role: " . ($_SESSION['role'] ?? 'Not set'));
    echo json_encode(["error" => "Access denied. Only HOD/Admin/HR/Director can access this data."]);
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$username = $_SESSION['username'] ?? '';

// For Admin/HR/Director, skip department filtering
$is_admin = in_array($user_role, ['Admin', 'HR', 'Director']);

$hod_department_id = null;
$hod_department_name = null;
$hod_role = null;

if (!$is_admin) {
    // Get HOD's department and role information with department name
    $hod_sql = "SELECT u.department_id, u.role, d.name as department_name 
                FROM users u 
                LEFT JOIN departments d ON u.department_id = d.id 
                WHERE u.id = ? AND u.role = 'HOD'";
    $hod_stmt = $conn->prepare($hod_sql);
    $hod_stmt->bind_param("i", $user_id);
    $hod_stmt->execute();
    $hod_result = $hod_stmt->get_result();

    if ($hod_result->num_rows === 0) {
        echo json_encode(["error" => "HOD not found"]);
        exit;
    }

    $hod_data = $hod_result->fetch_assoc();
    $hod_department_id = $hod_data['department_id'];
    $hod_department_name = $hod_data['department_name'];
    $hod_role = $hod_data['role'];

    // If department name not found from departments table, try to get from employees table
    if (!$hod_department_name) {
        $emp_dept_sql = "SELECT department FROM employees WHERE username = ? AND role = 'HOD' LIMIT 1";
        $emp_dept_stmt = $conn->prepare($emp_dept_sql);
        $emp_dept_stmt->bind_param("s", $username);
        $emp_dept_stmt->execute();
        $emp_dept_result = $emp_dept_stmt->get_result();
        if ($emp_dept_result->num_rows > 0) {
            $emp_dept_data = $emp_dept_result->fetch_assoc();
            $hod_department_name = $emp_dept_data['department'];
        }
        $emp_dept_stmt->close();
    }

    // Debug logging
    error_log("HOD Employee List Debug: HOD_ID=$user_id, Department_ID=$hod_department_id, Department_Name=$hod_department_name, Role=$hod_role");
    $hod_stmt->close();
}

// If specific employee ID is requested
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // First try to find in employees table
    // SELECT * will include telegram_chat_id if column exists
    $sql = "SELECT * FROM employees WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();
    $stmt->close();
    
    // If not found in employees table, try users table
    if (!$employee) {
        // Check if telegram_chat_id column exists in users table
        $check_user_col = $conn->query("SHOW COLUMNS FROM users LIKE 'telegram_chat_id'");
        $has_user_telegram_col = $check_user_col && $check_user_col->num_rows > 0;
        
        $telegram_field = $has_user_telegram_col ? "COALESCE(telegram_chat_id, '') as telegram_chat_id" : "'' as telegram_chat_id";
        
        $sql = "SELECT id, name as first_name, '' as last_name, username as employee_id, role, '' as department, designation, 
                '' as gender, COALESCE(contact_number, '') as contact_number, '' as aadhar_card, '' as pan_card, '' as uan_number, 
                '' as location_address, '' as esic_number, '' as father_name, 0 as experience_years, 
                COALESCE(dob, NULL) as dob, COALESCE(doj, NULL) as doj, COALESCE(dol, NULL) as dol, username, COALESCE(email, '') as email,
                $telegram_field
                FROM users WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $employee = $result->fetch_assoc();
        $stmt->close();
    }
    
    if ($employee) {
        echo json_encode($employee);
    } else {
        echo json_encode(["error" => "Employee not found"]);
    }
    
    $conn->close();
    exit;
}

// Get employees based on role
if ($is_admin) {
    // Admin/HR/Director can see ALL employees
    // Get employees from employees table FIRST (has proper data)
    // Check if telegram_chat_id column exists
    $check_col = $conn->query("SHOW COLUMNS FROM employees LIKE 'telegram_chat_id'");
    $has_telegram_col = $check_col && $check_col->num_rows > 0;
    $telegram_field = $has_telegram_col ? ", telegram_chat_id" : ", NULL as telegram_chat_id";
    
    $employees_sql = "SELECT id, first_name, last_name, employee_id, role, department, designation, gender, 
            contact_number, aadhar_card, pan_card, uan_number, location_address, 
            esic_number, father_name, experience_years, dob, doj, dol, username, email $telegram_field
            FROM employees WHERE role NOT IN ('Admin', 'Director', 'HR')";

    // Get employees from users table (only those NOT in employees table)
    $check_user_col = $conn->query("SHOW COLUMNS FROM users LIKE 'telegram_chat_id'");
    $has_user_telegram_col = $check_user_col && $check_user_col->num_rows > 0;
    $user_telegram_field = $has_user_telegram_col ? ", COALESCE(telegram_chat_id, '') as telegram_chat_id" : ", '' as telegram_chat_id";
    
    $users_sql = "SELECT id, name as first_name, '' as last_name, username as employee_id, role, '' as department, designation, 
            '' as gender, COALESCE(contact_number, '') as contact_number, '' as aadhar_card, '' as pan_card, '' as uan_number, 
            '' as location_address, '' as esic_number, '' as father_name, 0 as experience_years, 
            COALESCE(dob, NULL) as dob, COALESCE(doj, NULL) as doj, COALESCE(dol, NULL) as dol, username, COALESCE(email, '') as email $user_telegram_field
            FROM users WHERE (role = 'HOD' OR role LIKE 'HBM-%') 
            AND username NOT IN (SELECT username FROM employees WHERE username IS NOT NULL AND username != '')";

    $sql = "($employees_sql) UNION ($users_sql) ORDER BY first_name";
    
    error_log("Admin Employee List Debug: Fetching ALL employees for role=$user_role");
} else {
    // HOD can see only their department employees
    if (!$hod_department_name) {
        // If department name not found, return empty result
        echo json_encode([
            'success' => true,
            'employees' => [],
            'count' => 0,
            'message' => 'HOD department not found'
        ]);
        $conn->close();
        exit;
    }
    
    // Filter employees by department name (dynamic - works for all departments)
    // Check if telegram_chat_id column exists
    $check_col = $conn->query("SHOW COLUMNS FROM employees LIKE 'telegram_chat_id'");
    $has_telegram_col = $check_col && $check_col->num_rows > 0;
    $telegram_field = $has_telegram_col ? ", telegram_chat_id" : ", NULL as telegram_chat_id";
    
    $employees_sql = "SELECT id, first_name, last_name, employee_id, role, department, designation, gender, 
            contact_number, aadhar_card, pan_card, uan_number, location_address, 
            esic_number, father_name, experience_years, dob, doj, dol, username, email $telegram_field
            FROM employees 
            WHERE role NOT IN ('Admin', 'Director', 'HR') 
            AND department = ? 
            ORDER BY first_name";

    $stmt = $conn->prepare($employees_sql);
    if (!$stmt) {
        echo json_encode(["error" => "Database query preparation failed: " . $conn->error]);
        $conn->close();
        exit;
    }
    
    $stmt->bind_param("s", $hod_department_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    error_log("HOD Employee List Debug: Filtering by Department_Name=$hod_department_name");
    
    $employees = [];
    while($row = $result->fetch_assoc()) {
        $employees[] = $row;
    }
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'employees' => $employees,
        'count' => count($employees)
    ]);
    $conn->close();
    exit;
}

$result = $conn->query($sql);

if ($result === false) {
    echo json_encode(["error" => "Database query failed: " . $conn->error]);
    $conn->close();
    exit;
}

$employees = [];
while($row = $result->fetch_assoc()) {
    $employees[] = $row;
}

// Debug logging
error_log("Get Employees Debug: Found " . count($employees) . " employees");
error_log("Get Employees Debug: Latest employee: " . json_encode(end($employees)));

echo json_encode([
    'success' => true,
    'employees' => $employees,
    'count' => count($employees)
]);
$conn->close();
?>




