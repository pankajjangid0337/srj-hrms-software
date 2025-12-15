<?php
include 'db.php';

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "Invalid request method";
    exit;
}

// Check if ID is provided
if (empty($_POST['id'])) {
    echo "Employee ID is required";
    exit;
}

$id = intval($_POST['id']);

// Required fields (password is optional for edit)
$required = ['first_name', 'last_name', 'employee_id', 'role', 'department', 'designation', 'gender', 'contact_number', 'aadhar_card', 'username', 'email'];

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
$telegram_chat_id = (isset($_POST['telegram_chat_id']) && trim($_POST['telegram_chat_id']) !== '') ? trim($_POST['telegram_chat_id']) : null;

// Handle password update (optional)
$update_password = false;
$hashed_password = '';
if (!empty($_POST['password'])) {
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validate password
    if (strlen($password) < 6) {
        echo "Password must be at least 6 characters long";
        exit;
    }
    
    if ($password !== $confirm_password) {
        echo "Passwords do not match";
        exit;
    }
    
    $update_password = true;
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
}

// Check if employee exists
$check_exists = $conn->prepare("SELECT id FROM employees WHERE id = ?");
$check_exists->bind_param("i", $id);
$check_exists->execute();
$result = $check_exists->get_result();
if ($result->num_rows === 0) {
    echo "Employee not found";
    $check_exists->close();
    exit;
}
$check_exists->close();

// Check if employee_id already exists for other employees
$check_employee_id = $conn->prepare("SELECT id FROM employees WHERE employee_id = ? AND id != ?");
$check_employee_id->bind_param("si", $employee_id, $id);
$check_employee_id->execute();
$result = $check_employee_id->get_result();
if ($result->num_rows > 0) {
    echo "Employee ID already exists";
    $check_employee_id->close();
    exit;
}
$check_employee_id->close();

// Check if username already exists for other employees
$check_username = $conn->prepare("SELECT id FROM employees WHERE username = ? AND id != ?");
$check_username->bind_param("si", $username, $id);
$check_username->execute();
$result = $check_username->get_result();
if ($result->num_rows > 0) {
    echo "Username already exists";
    $check_username->close();
    exit;
}
$check_username->close();

// Check if email already exists for other employees
$check_email = $conn->prepare("SELECT id FROM employees WHERE email = ? AND id != ?");
$check_email->bind_param("si", $email, $id);
$check_email->execute();
$result = $check_email->get_result();
if ($result->num_rows > 0) {
    echo "Email already exists";
    $check_email->close();
    exit;
}
$check_email->close();

// Get old username from employees table for users table update
$get_old_username = $conn->prepare("SELECT username FROM employees WHERE id = ?");
$get_old_username->bind_param("i", $id);
$get_old_username->execute();
$old_username_result = $get_old_username->get_result();
$old_username_row = $old_username_result->fetch_assoc();
$old_username = $old_username_row ? $old_username_row['username'] : $username; // Fallback to new username if not found
$get_old_username->close();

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

// Start transaction
$conn->begin_transaction();

try {
    // Update employee
    if ($has_telegram_col) {
        // With telegram_chat_id column
        if ($update_password) {
            $stmt = $conn->prepare("UPDATE employees SET first_name=?, last_name=?, employee_id=?, role=?, department=?, designation=?, gender=?, contact_number=?, aadhar_card=?, pan_card=?, uan_number=?, esic_number=?, experience_years=?, dob=?, doj=?, dol=?, username=?, email=?, password=?, telegram_chat_id=? WHERE id=?");
            $stmt->bind_param("ssssssssssssisssssssis", 
                $first_name, $last_name, $employee_id, $role, $department, $designation, $gender, 
                $contact_number, $aadhar_card, $pan_card, $uan_number, 
                $esic_number, $experience_years, $dob, $doj, $dol, $username, $email, $hashed_password, $telegram_chat_id, $id
            );
        } else {
            $stmt = $conn->prepare("UPDATE employees SET first_name=?, last_name=?, employee_id=?, role=?, department=?, designation=?, gender=?, contact_number=?, aadhar_card=?, pan_card=?, uan_number=?, esic_number=?, experience_years=?, dob=?, doj=?, dol=?, username=?, email=?, telegram_chat_id=? WHERE id=?");
            $type_string = str_repeat("s", 12) . "i" . str_repeat("s", 6) . "i";
            $stmt->bind_param($type_string, 
                $first_name, $last_name, $employee_id, $role, $department, $designation, $gender, 
                $contact_number, $aadhar_card, $pan_card, $uan_number, 
                $esic_number, $experience_years, $dob, $doj, $dol, $username, $email, $telegram_chat_id, $id
            );
        }
    } else {
        // Without telegram_chat_id column (fallback)
        if ($update_password) {
            $stmt = $conn->prepare("UPDATE employees SET first_name=?, last_name=?, employee_id=?, role=?, department=?, designation=?, gender=?, contact_number=?, aadhar_card=?, pan_card=?, uan_number=?, esic_number=?, experience_years=?, dob=?, doj=?, dol=?, username=?, email=?, password=? WHERE id=?");
            $stmt->bind_param("ssssssssssssisssssssi", 
                $first_name, $last_name, $employee_id, $role, $department, $designation, $gender, 
                $contact_number, $aadhar_card, $pan_card, $uan_number, 
                $esic_number, $experience_years, $dob, $doj, $dol, $username, $email, $hashed_password, $id
            );
        } else {
            $stmt = $conn->prepare("UPDATE employees SET first_name=?, last_name=?, employee_id=?, role=?, department=?, designation=?, gender=?, contact_number=?, aadhar_card=?, pan_card=?, uan_number=?, esic_number=?, experience_years=?, dob=?, doj=?, dol=?, username=?, email=? WHERE id=?");
            $stmt->bind_param("ssssssssssssisssssssi", 
                $first_name, $last_name, $employee_id, $role, $department, $designation, $gender, 
                $contact_number, $aadhar_card, $pan_card, $uan_number, 
                $esic_number, $experience_years, $dob, $doj, $dol, $username, $email, $id
            );
        }
    }

    if (!$stmt) {
        throw new Exception("Database error: " . $conn->error);
    }

    if (!$stmt->execute()) {
        throw new Exception("Error updating employee: " . $stmt->error);
    }
    
    $stmt->close();

    // Update user account
    $full_name = $first_name . ' ' . $last_name;
    // Use the role selected in the form (Employee or HOD)
    // Use old_username in WHERE clause to find the correct user record
    
    if ($update_password) {
        $user_stmt = $conn->prepare("UPDATE users SET name=?, designation=?, role=?, username=?, password=? WHERE username=?");
        $user_stmt->bind_param("ssssss", $full_name, $designation, $role, $username, $hashed_password, $old_username);
    } else {
        $user_stmt = $conn->prepare("UPDATE users SET name=?, designation=?, role=?, username=? WHERE username=?");
        $user_stmt->bind_param("sssss", $full_name, $designation, $role, $username, $old_username);
    }
    
    if (!$user_stmt) {
        throw new Exception("Database error updating user account: " . $conn->error);
    }
    
    if (!$user_stmt->execute()) {
        throw new Exception("Error updating user account: " . $user_stmt->error);
    }
    
    $user_stmt->close();

    // Commit transaction
    $conn->commit();
    
    echo "success";

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    echo "Error: " . $e->getMessage();
}

$conn->close();
?>

