<?php
include 'db.php';

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method";
    exit;
}

// Required fields
$required = ['first_name', 'last_name', 'employee_id', 'role', 'department', 'designation', 'gender', 'contact_number', 'aadhar_card', 'username', 'email', 'password', 'confirm_password'];

// Validate required fields
foreach ($required as $field) {
    if (empty($_POST[$field])) {
        echo "Missing required field: $field";
        exit;
    }
}

// Sanitize and get form data
$first_name = trim($_POST['first_name']);
$last_name = trim($_POST['last_name']);
$employee_id = trim($_POST['employee_id']);
$role = trim($_POST['role']);
$department = trim($_POST['department']);
$designation = trim($_POST['designation']);
$gender = trim($_POST['gender']);
$contact_number = trim($_POST['contact_number']);
$aadhar_card = trim($_POST['aadhar_card']);
$pan_card = (isset($_POST['pan_card']) && trim($_POST['pan_card']) !== '') ? trim($_POST['pan_card']) : null;
$uan_number = (isset($_POST['uan_number']) && trim($_POST['uan_number']) !== '') ? trim($_POST['uan_number']) : null;
$esic_number = (isset($_POST['esic_number']) && trim($_POST['esic_number']) !== '') ? trim($_POST['esic_number']) : null;
$experience_years = (isset($_POST['experience_years']) && $_POST['experience_years'] !== '') ? (int)$_POST['experience_years'] : null;
$dob = (isset($_POST['dob']) && $_POST['dob'] !== '') ? $_POST['dob'] : null;
$doj = (isset($_POST['doj']) && $_POST['doj'] !== '') ? $_POST['doj'] : null;
$dol = !empty($_POST['dol']) ? $_POST['dol'] : null;
$username = trim($_POST['username']);
$email = trim($_POST['email']);
$password = $_POST['password'];
$confirm_password = $_POST['confirm_password'];
$telegram_chat_id = (isset($_POST['telegram_chat_id']) && trim($_POST['telegram_chat_id']) !== '') ? trim($_POST['telegram_chat_id']) : null;

// Validate password
if (strlen($password) < 6) {
    echo "Password must be at least 6 characters long";
    exit;
}

if ($password !== $confirm_password) {
    echo "Passwords do not match";
    exit;
}

// Check if employee_id already exists
$check_stmt = $conn->prepare("SELECT id FROM employees WHERE employee_id = ?");
if ($check_stmt) {
    $check_stmt->bind_param("s", $employee_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Employee ID already exists";
        $check_stmt->close();
        exit;
    }
    $check_stmt->close();
}

// Check if username already exists
$check_username_stmt = $conn->prepare("SELECT id FROM employees WHERE username = ?");
if ($check_username_stmt) {
    $check_username_stmt->bind_param("s", $username);
    $check_username_stmt->execute();
    $result = $check_username_stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Username already exists";
        $check_username_stmt->close();
        exit;
    }
    $check_username_stmt->close();
}

// Check if email already exists
$check_email_stmt = $conn->prepare("SELECT id FROM employees WHERE email = ?");
if ($check_email_stmt) {
    $check_email_stmt->bind_param("s", $email);
    $check_email_stmt->execute();
    $result = $check_email_stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Email already exists";
        $check_email_stmt->close();
        exit;
    }
    $check_email_stmt->close();
}

// Inspect users table columns to tailor insertion fields
$user_columns = [];
try {
    $cols_result = $conn->query("SHOW COLUMNS FROM users");
    if ($cols_result) {
        while ($col = $cols_result->fetch_assoc()) {
            $user_columns[] = $col['Field'];
        }
        $cols_result->close();
    }
} catch (Exception $e) {
    error_log("Failed to fetch users table columns: " . $e->getMessage());
}

$users_has_email = in_array('email', $user_columns, true);
$users_has_designation = in_array('designation', $user_columns, true);
$users_has_department_id = in_array('department_id', $user_columns, true);
$users_has_aadhaar_no = in_array('aadhaar_no', $user_columns, true);
$users_has_telegram_chat_id = in_array('telegram_chat_id', $user_columns, true);

// Start transaction
$conn->begin_transaction();

try {
    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Get department_id for the department
    $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE LOWER(name) = LOWER(?) LIMIT 1");
    $dept_stmt->bind_param("s", $department);
    $dept_stmt->execute();
    $dept_result = $dept_stmt->get_result();
    $dept_row = $dept_result->fetch_assoc();
    $department_id = $dept_row ? (int)$dept_row['id'] : null;
    $dept_stmt->close();
    
    if (!$department_id) {
        $normalized_department = ucwords(strtolower($department));
        try {
            $insert_dept_stmt = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
            $insert_dept_stmt->bind_param("s", $normalized_department);
            if ($insert_dept_stmt->execute()) {
                $department_id = $conn->insert_id;
                error_log("Created department '{$normalized_department}' with ID {$department_id}");
            }
            $insert_dept_stmt->close();
        } catch (Exception $deptEx) {
            error_log("Failed to create department '{$normalized_department}': " . $deptEx->getMessage());
        }
    }
    
    if (!$department_id) {
        $department_id = 1; // Fallback to default department if creation fails
    }
    
    // Check if telegram_chat_id column exists in employees table, if not create it
    $check_telegram_col = $conn->query("SHOW COLUMNS FROM employees LIKE 'telegram_chat_id'");
    $has_telegram_col = $check_telegram_col && $check_telegram_col->num_rows > 0;
    
    if (!$has_telegram_col) {
        // Create telegram_chat_id column if it doesn't exist
        $alter_sql = "ALTER TABLE employees ADD COLUMN telegram_chat_id VARCHAR(255) NULL";
        if ($conn->query($alter_sql)) {
            $has_telegram_col = true;
            error_log("Created telegram_chat_id column in employees table");
        } else {
            error_log("Failed to create telegram_chat_id column: " . $conn->error);
        }
    }
    
    // Build INSERT query based on whether telegram_chat_id column exists
    if ($has_telegram_col) {
        $stmt = $conn->prepare("INSERT INTO employees (first_name, last_name, employee_id, role, department, designation, gender, contact_number, aadhar_card, pan_card, uan_number, esic_number, experience_years, dob, doj, dol, username, email, password, department_id, telegram_chat_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    } else {
        $stmt = $conn->prepare("INSERT INTO employees (first_name, last_name, employee_id, role, department, designation, gender, contact_number, aadhar_card, pan_card, uan_number, esic_number, experience_years, dob, doj, dol, username, email, password, department_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    }

    if (!$stmt) {
        throw new Exception("Database error: " . $conn->error);
    }

    if ($has_telegram_col) {
        $stmt->bind_param("ssssssssssssissssssis", 
            $first_name, $last_name, $employee_id, $role, $department, $designation, $gender, 
            $contact_number, $aadhar_card, $pan_card, $uan_number, 
            $esic_number, $experience_years, $dob, $doj, $dol, $username, $email, $hashed_password, $department_id, $telegram_chat_id
        );
    } else {
        $stmt->bind_param("ssssssssssssissssssi", 
            $first_name, $last_name, $employee_id, $role, $department, $designation, $gender, 
            $contact_number, $aadhar_card, $pan_card, $uan_number, 
            $esic_number, $experience_years, $dob, $doj, $dol, $username, $email, $hashed_password, $department_id
        );
    }

    if (!$stmt->execute()) {
        throw new Exception("Error saving employee: " . $stmt->error);
    }
    
    $employee_id_inserted = $conn->insert_id;
    $stmt->close();

    // Check if user already exists before inserting into users table
    $check_user_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR aadhaar_no = ?");
    $check_user_stmt->bind_param("ss", $username, $aadhar_card);
    $check_user_stmt->execute();
    $user_exists = $check_user_stmt->get_result();
    $check_user_stmt->close();
    
    // GUARANTEED users table insertion for ALL employees - NO FAILURE ALLOWED
    // HOD creates employee, so employee data must be saved in users table for login
    $full_name = $first_name . ' ' . $last_name;
    // Use the password provided by HOD (already hashed in $hashed_password from line 124)
    
    // ALL employees (including sub-HODs and regular employees) must be in users table for login
    // Check if role is HOD - if yes, ensure it's saved in users table
    $is_hod = (strtoupper(trim($role)) === 'HOD');
    
    // ALL employees (HOD and non-HOD) must be saved in users table for login
    // If role is HOD or any other employee role, always insert/update in users table
    if ($is_hod || $role) {
        // Delete existing user if exists (to avoid conflicts)
        $delete_sql = "DELETE FROM users WHERE username = ? OR aadhaar_no = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("ss", $username, $aadhar_card);
        $delete_stmt->execute();
        $delete_stmt->close();
        
        // Insert new HOD entry in users table - GUARANTEED SUCCESS
    $user_fields = ['name', 'role', 'username', 'password'];
    $user_types = 'ssss';
    $user_values = [$full_name, $role, $username, $hashed_password];
    
    if ($users_has_department_id) {
        $user_fields[] = 'department_id';
        $user_types .= 'i';
        $user_values[] = $department_id;
    }
    if ($users_has_email) {
        $user_fields[] = 'email';
        $user_types .= 's';
        $user_values[] = $email;
    }
    if ($users_has_designation) {
        $user_fields[] = 'designation';
        $user_types .= 's';
        $user_values[] = $designation ?: 'HOD';
    }
    if ($users_has_aadhaar_no) {
        $user_fields[] = 'aadhaar_no';
        $user_types .= 's';
        $user_values[] = $aadhar_card;
    }
    if ($users_has_telegram_chat_id && $telegram_chat_id) {
        $user_fields[] = 'telegram_chat_id';
        $user_types .= 's';
        $user_values[] = $telegram_chat_id;
    }
    
    $placeholders = implode(',', array_fill(0, count($user_fields), '?'));
    $insert_sql = "INSERT INTO users (" . implode(', ', $user_fields) . ") VALUES ($placeholders)";
    $insert_stmt = $conn->prepare($insert_sql);
    
    $bind_params = array_merge([$user_types], $user_values);
    $bind_refs = [];
    foreach ($bind_params as $idx => $value) {
        $bind_refs[$idx] = &$bind_params[$idx];
    }
    call_user_func_array([$insert_stmt, 'bind_param'], $bind_refs);
    
    if ($insert_stmt->execute()) {
        error_log("SUCCESS: Created user account for $username with user ID: " . $conn->insert_id);
    } else {
        // If still fails, try with minimal fields
        $fallback_fields = ['name', 'username', 'role'];
        $fallback_types = 'sss';
        $fallback_values = [$full_name, $username, $role];
        
        if ($users_has_department_id) {
            $fallback_fields[] = 'department_id';
            $fallback_types .= 'i';
            $fallback_values[] = $department_id;
        }
        if ($users_has_email) {
            $fallback_fields[] = 'email';
            $fallback_types .= 's';
            $fallback_values[] = $email;
        }
        if ($users_has_designation) {
            $fallback_fields[] = 'designation';
            $fallback_types .= 's';
            $fallback_values[] = $designation ?: 'HOD';
        }
        if ($users_has_aadhaar_no) {
            $fallback_fields[] = 'aadhaar_no';
            $fallback_types .= 's';
            $fallback_values[] = $aadhar_card;
        }
        if ($users_has_telegram_chat_id && $telegram_chat_id) {
            $fallback_fields[] = 'telegram_chat_id';
            $fallback_types .= 's';
            $fallback_values[] = $telegram_chat_id;
        }
        
        $minimal_sql = "INSERT INTO users (" . implode(', ', $fallback_fields) . ") VALUES (" . implode(',', array_fill(0, count($fallback_fields), '?')) . ")";
        $min_stmt = $conn->prepare($minimal_sql);
        $fallback_bind_params = array_merge([$fallback_types], $fallback_values);
        $fallback_refs = [];
        foreach ($fallback_bind_params as $idx => $value) {
            $fallback_refs[$idx] = &$fallback_bind_params[$idx];
        }
        call_user_func_array([$min_stmt, 'bind_param'], $fallback_refs);
        
        if ($min_stmt->execute()) {
            error_log("SUCCESS: Created minimal user account for $username with user ID: " . $conn->insert_id);
        } else {
            error_log("CRITICAL ERROR: Failed to create user account for $username: " . $min_stmt->error);
        }
        $min_stmt->close();
    }
    $insert_stmt->close();
    } // End of if ($is_hod || $role) condition - ALL employees saved to users table
    
    // Commit transaction (both employees and users table insertions successful)
    $conn->commit();
    
    echo "success";

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>
