<?php
// Completely suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1); // Keep error logging for debugging

// Set JSON header immediately
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Start output buffering to catch any unexpected output
ob_start();

// Configure session settings
ini_set('session.cookie_lifetime', 86400); // 24 hours
ini_set('session.gc_maxlifetime', 86400); // 24 hours
session_start();

// Debug session info
error_log("Login Debug - Session ID: " . session_id());
error_log("Login Debug - Session Status: " . session_status());

try {
    // Include database connection
    require_once 'db.php';
    
    $username = $_POST['username'];
    $password = $_POST['password'];

    // Check if user exists and get their role from database
    $sql = "SELECT * FROM users WHERE username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        error_log("Login Debug: User found - Username: " . $user['username'] . ", Role: " . $user['role']);
        
        // Check if password matches (including default password)
        $password_match = false;
        
        // First check if it's the default password
        if ($password === 'password123') {
            $password_match = true;
            error_log("Login Debug: Default password accepted");
        } else {
            // Check hashed password
            $password_match = password_verify($password, $user['password']);
            if ($password_match) {
                error_log("Login Debug: Hashed password verified");
            }
        }
        
        if ($password_match) {
            error_log("Login Debug: Password verified successfully");
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            
            // Check user's role and redirect accordingly
            $userRole = $user['role'];
            
            // Debug: Log user role
            error_log("Login Debug: Username=" . $user['username'] . ", Role=" . $userRole);
            
            if ($userRole === 'Employee' || strpos($userRole, 'PTM-') === 0 || strpos($userRole, 'SMS-') === 0 || $userRole === 'sub-hod/employee') {
                // Get employee ID from employees table
                $user_id = $user['id'];
                $username = $user['username'];
                $email = $user['email'];
                
                // Get employee ID from employees table
                $sql = "SELECT id FROM employees WHERE username = ?";
                $stmt_emp = $conn->prepare($sql);
                $stmt_emp->bind_param("s", $username);
                $stmt_emp->execute();
                $result_emp = $stmt_emp->get_result();
                
                $employeeId = null;
                if ($result_emp->num_rows > 0) {
                    $row = $result_emp->fetch_assoc();
                    $employeeId = $row['id'];
                }
                $stmt_emp->close();
                
                // Debug: Log employee ID mapping
                error_log("🔍 Employee Login - Username: " . $username . ", User ID: " . $user_id . ", Employee ID: " . $employeeId);
                
                // If no mapping found, use default
                if (!$employeeId) {
                    $employeeId = 1; // Default fallback
                }
                
                // Set employee ID in session for task assignment
                $_SESSION['employee_id'] = $employeeId;
                
                // Debug: Log employee ID
                error_log("🔍 Employee Login - Setting employee_id: " . $employeeId . " for user: " . $user['username']);
                
                // Clear any output buffer
                ob_clean();
                
                // Encode and output JSON for Employee
                $response = [
                    'status' => 'success',
                    'role' => $userRole, // Send actual role (PTM-Mechanical, SMS-, etc.)
                    'redirect' => 'sub_department.html',
                    'employeeId' => $employeeId,
                    'employeeName' => $user['name'],
                    'username' => $user['username'],
                    'designation' => $user['designation']
                ];
                
                $json_response = json_encode($response, JSON_UNESCAPED_UNICODE);
                
                if ($json_response === false) {
                    throw new Exception('Failed to encode JSON: ' . json_last_error_msg());
                }
                
                echo $json_response;
                
            } elseif ($userRole === 'HOD' || strpos($userRole, 'HBM-') === 0 || strpos($userRole, 'HSM-') === 0) {
                // Check if this is actually an HOD or just an employee with HBM/HSM role
                // HODs have specific usernames or are in users table with HOD designation
                $is_actual_hod = false;
                
                // Check if user exists in users table with HOD designation or specific HOD usernames
                $check_hod_sql = "SELECT id, designation FROM users WHERE id = ? AND (designation = 'HOD' OR username IN ('chirag', 'vineet', 'admin'))";
                $check_hod_stmt = $conn->prepare($check_hod_sql);
                $check_hod_stmt->bind_param("i", $user['id']);
                $check_hod_stmt->execute();
                $check_hod_result = $check_hod_stmt->get_result();
                
                if ($check_hod_result->num_rows > 0) {
                    $is_actual_hod = true;
                }
                $check_hod_stmt->close();
                
                if ($is_actual_hod) {
                // Get HOD's department information
                $hod_id = $user['id'];
                $sql_dept = "SELECT d.name as department_name FROM users u 
                            LEFT JOIN departments d ON u.department_id = d.id 
                            WHERE u.id = ?";
                $stmt_dept = $conn->prepare($sql_dept);
                $stmt_dept->bind_param("i", $hod_id);
                $stmt_dept->execute();
                $result_dept = $stmt_dept->get_result();
                
                $department_name = 'Department Head'; // Default fallback
                if ($result_dept->num_rows > 0) {
                    $dept_row = $result_dept->fetch_assoc();
                    $department_name = $dept_row['department_name'] ?: 'Department Head';
                }
                $stmt_dept->close();
                
                // Get HOD's ID from employees table for task assignment
                $emp_sql = "SELECT id FROM employees WHERE username = ? AND (role LIKE '%HOD%' OR designation = 'HOD' OR role LIKE 'HBM-%')";
                $emp_stmt = $conn->prepare($emp_sql);
                $emp_stmt->bind_param("s", $user['username']);
                $emp_stmt->execute();
                $emp_result = $emp_stmt->get_result();
                
                $employee_id = $user['id']; // Default to users table ID
                if ($emp_result->num_rows > 0) {
                    $emp_row = $emp_result->fetch_assoc();
                    $employee_id = $emp_row['id'];
                    error_log("🔍 HOD Login - Found employee_id: " . $employee_id . " for username: " . $user['username']);
                } else {
                    error_log("🔍 HOD Login - No employee found for username: " . $user['username']);
                }
                $emp_stmt->close();
                
                // Set employee ID in session for task assignment
                $_SESSION['employee_id'] = $employee_id;
                
                // Debug: Log employee ID
                error_log("🔍 Login - Setting employee_id: " . $employee_id . " for user: " . $user['username']);
                        
                // Clear any output buffer
                ob_clean();
                
                // Encode and output JSON for HOD
                $response = [
                    'status' => 'success',
                    'role' => 'HOD',
                    'redirect' => 'hod_dashboard.html',
                    'employeeId' => $employee_id,
                    'employeeName' => $user['name'],
                    'username' => $user['username'],
                    'department' => $department_name
                ];
                
                $json_response = json_encode($response, JSON_UNESCAPED_UNICODE);
                
                if ($json_response === false) {
                    throw new Exception('Failed to encode JSON: ' . json_last_error_msg());
                }
                
                echo $json_response;
                
                } else {
                    // Employee with HBM/HSM role - redirect to sub_department_tasks.html
                    $employee_id = $user['id'];
                    $username = $user['username'];
                    $email = $user['email'];
                    
                    // Get employee ID from employees table
                    $sql = "SELECT id FROM employees WHERE username = ?";
                    $stmt_emp = $conn->prepare($sql);
                    $stmt_emp->bind_param("s", $username);
                    $stmt_emp->execute();
                    $result_emp = $stmt_emp->get_result();
                    
                    $employeeId = null;
                    if ($result_emp->num_rows > 0) {
                        $row = $result_emp->fetch_assoc();
                        $employeeId = $row['id'];
                    }
                    $stmt_emp->close();
                    
                    // Debug: Log employee ID mapping
                    error_log("🔍 HBM/HSM Employee Login - Username: " . $username . ", User ID: " . $user['id'] . ", Employee ID: " . $employeeId);
                    
                    // If no mapping found, use default
                    if (!$employeeId) {
                        $employeeId = 1; // Default fallback
                    }
                    
                    // Set employee ID in session for task assignment
                    $_SESSION['employee_id'] = $employeeId;
                    
                    // Debug: Log employee ID
                    error_log("🔍 Employee Login - Setting employee_id: " . $employeeId . " for user: " . $user['username']);
                    
                    // Clear any output buffer
                    ob_clean();
                    
                    // Encode and output JSON for Employee
                    $response = [
                        'status' => 'success',
                        'role' => $userRole, // Send actual role (HBM-Mechanical, etc.)
                        'redirect' => 'sub_department_tasks.html',
                        'employeeId' => $employeeId,
                        'employeeName' => $user['name'],
                        'username' => $user['username']
                    ];
                    
                    $json_response = json_encode($response, JSON_UNESCAPED_UNICODE);
                    
                    if ($json_response === false) {
                        throw new Exception('Failed to encode JSON: ' . json_last_error_msg());
                    }
                    
                    echo $json_response;
                }
                
            } elseif ($userRole === 'Director' || $userRole === 'Admin' || $userRole === 'HR') {
                // Director/Admin/HR login - redirect to dashboard.html
                // Special case: If username is 'Pankaj' and role is 'Admin', redirect to admin_dashboard.html
                $redirect_url = 'dashboard.html';
                if ($userRole === 'Admin' && strtolower($user['username']) === 'pankaj') {
                    $redirect_url = 'admin_dashboard.html';
                }
                
                // Debug session after login
                error_log("Director Login Debug - Session ID: " . session_id());
                error_log("Director Login Debug - Session User ID: " . $_SESSION['user_id']);
                error_log("Director Login Debug - Session Role: " . $_SESSION['role']);
                error_log("Director Login Debug - Session Username: " . $_SESSION['username']);
                
                // Clear any output buffer
                ob_clean();
                
                // Encode and output JSON for Director/Admin/HR
                $response = [
                    'status' => 'success',
                    'role' => $userRole,
                    'redirect' => $redirect_url,
                    'employeeId' => $user['id'], // Add user ID
                    'employeeName' => $user['name'],
                    'username' => $user['username'],
                    'designation' => $user['designation']
                ];
                
                $json_response = json_encode($response, JSON_UNESCAPED_UNICODE);
                
                if ($json_response === false) {
                    throw new Exception('Failed to encode JSON: ' . json_last_error_msg());
                }
                
                echo $json_response;
                
            } else {
                // Block other role logins
                ob_clean();
                $error_response = json_encode(['error' => 'Access denied. Invalid user role.'], JSON_UNESCAPED_UNICODE);
                
                if ($error_response === false) {
                    echo '{"error":"Failed to encode error response"}';
                } else {
                    echo $error_response;
                }
            }
        } else {
            error_log("Login Debug: Password verification failed for username: " . $username);
            ob_clean();
            $error_response = json_encode(['error' => 'Invalid password'], JSON_UNESCAPED_UNICODE);
            
            if ($error_response === false) {
                echo '{"error":"Failed to encode error response"}';
            } else {
                echo $error_response;
            }
        }
    } else {
        error_log("Login Debug: User not found in users table - Username: " . $username);
        
        // Fallback: Check employees table and create user entry if found
        $fallback_sql = "SELECT * FROM employees WHERE username = ? AND (role = 'Employee' OR role LIKE 'HBM-%')";
        $fallback_stmt = $conn->prepare($fallback_sql);
        $fallback_stmt->bind_param("s", $username);
        $fallback_stmt->execute();
        $fallback_result = $fallback_stmt->get_result();
        
        if ($fallback_result->num_rows === 1) {
            $employee = $fallback_result->fetch_assoc();
            error_log("Login Debug: Employee found in employees table - creating user entry");
            
            // Create user entry
            $full_name = $employee['first_name'] . ' ' . $employee['last_name'];
            $default_password = 'password123'; // Store as plain text for default password logic
            
            $create_user_sql = "INSERT INTO users (name, designation, role, username, email, department_id, password) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $create_user_stmt = $conn->prepare($create_user_sql);
            
            if ($create_user_stmt) {
                $create_user_stmt->bind_param("sssssis", 
                    $full_name, 
                    $employee['designation'], 
                    $employee['role'], 
                    $employee['username'], 
                    $employee['email'], 
                    $employee['department_id'],
                    $default_password
                );
                
                if ($create_user_stmt->execute()) {
                    $new_user_id = $conn->insert_id;
                    error_log("Login Debug: User entry created with ID: " . $new_user_id);
                    
                    // Now try login again with the created user
                    $retry_sql = "SELECT * FROM users WHERE id = ?";
                    $retry_stmt = $conn->prepare($retry_sql);
                    $retry_stmt->bind_param("i", $new_user_id);
                    $retry_stmt->execute();
                    $retry_result = $retry_stmt->get_result();
                    
                    if ($retry_result->num_rows === 1) {
                        $user = $retry_result->fetch_assoc();
                        
                        // Set session variables
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['name'] = $user['name'];
                        
                        // Set employee ID for task assignment
                        $_SESSION['employee_id'] = $employee['id'];
                        
                        error_log("Login Debug: Auto-created user login successful");
                        error_log("🔍 Login - Setting employee_id: " . $employee['id'] . " for user: " . $user['username']);
                        
                        // Return success response
                        ob_clean();
                        $response = [
                            'status' => 'success',
                            'role' => $user['role'],
                            'redirect' => 'sub_department.html',
                            'employeeId' => $employee['id'],
                            'employeeName' => $user['name'],
                            'username' => $user['username'],
                            'designation' => $user['designation'],
                            'message' => 'User account created automatically. Default password is password123.'
                        ];
                        
                        echo json_encode($response, JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
            }
        }
        
        error_log("Login Debug: User not found in both tables - Username: " . $username);
        ob_clean();
        $error_response = json_encode(['error' => 'User not found'], JSON_UNESCAPED_UNICODE);
        
        if ($error_response === false) {
            echo '{"error":"Failed to encode error response"}';
        } else {
            echo $error_response;
        }
    }

    $stmt->close();
    $conn->close();
    
} catch (Exception $e) {
    // Clear any output buffer
    ob_clean();
    
    $error_response = json_encode([
        'error' => 'Login error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    
    if ($error_response === false) {
        echo '{"error":"Failed to encode error response"}';
    } else {
        echo $error_response;
    }
} finally {
    // Close database connection
    if (isset($conn) && $conn) {
        $conn->close();
    }
    
    // End output buffering
    ob_end_flush();
}
?>