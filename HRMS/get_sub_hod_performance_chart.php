<?php
session_start();
require_once 'db.php';
header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'User not logged in']);
        exit;
    }

    $user_id = $_SESSION['user_id'];
    $username = $_SESSION['username'] ?? null;
    
    // Get user's department - check both users and employees tables
    $department = null;
    
    // Method 1: Check users table (has department_id)
    $userStmt = $conn->prepare("SELECT department_id FROM users WHERE id = ?");
    $userStmt->bind_param("i", $user_id);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    
    if ($userResult->num_rows > 0) {
        $userRow = $userResult->fetch_assoc();
        $department_id = $userRow['department_id'] ?? null;
        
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
                }
                $deptStmt->close();
            } else {
                // It's already a department code/name (like HBM, HSM, etc)
                $department = $department_id;
            }
        }
    }
    $userStmt->close();
    
    // Method 2: If not found, check employees table (has department column directly)
    if (!$department && $username) {
        $empStmt = $conn->prepare("SELECT department FROM employees WHERE username = ? OR id = ?");
        $empStmt->bind_param("si", $username, $user_id);
        $empStmt->execute();
        $empResult = $empStmt->get_result();
        if ($empResult->num_rows > 0) {
            $empRow = $empResult->fetch_assoc();
            $department = $empRow['department'] ?? null;
        }
        $empStmt->close();
    }
    
    // Method 3: Try to get from role if it contains department code
    if (!$department && $username) {
        $roleStmt = $conn->prepare("SELECT role FROM users WHERE id = ? UNION SELECT role FROM employees WHERE username = ? OR id = ?");
        $roleStmt->bind_param("isi", $user_id, $username, $user_id);
        $roleStmt->execute();
        $roleResult = $roleStmt->get_result();
        if ($roleResult->num_rows > 0) {
            $roleRow = $roleResult->fetch_assoc();
            $role = $roleRow['role'] ?? '';
            // Extract department from role (e.g., HBM-Mechanical -> HBM)
            if (preg_match('/^(HBM|HSM|PTM|SMS)-/', $role, $matches)) {
                $department = $matches[1];
            }
        }
        $roleStmt->close();
    }
    
    if (!$department) {
        error_log("Sub-HOD Performance Chart - Department not found for user_id: $user_id, username: $username");
        echo json_encode(['success' => false, 'message' => 'Department not found']);
        exit;
    }
    
    error_log("Sub-HOD Performance Chart - User ID: $user_id, Department: $department");
    
    // Get all employees/sub-HODs/heads from the same department
    $performanceData = [];
    
    // Simple query: Get all employees from same department (like get_sub_department_employees.php)
    // Exclude HOD role - only show employees/heads/sub-hods
    $subHodsSql1 = "SELECT DISTINCT 
                    COALESCE(u.id, e.id) as user_id,
                    e.id as employee_id,
                    COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name, e.first_name) as full_name,
                    COALESCE(e.designation, u.designation, '') as designation,
                    e.department as dept,
                    e.role as emp_role,
                    u.role as user_role,
                    u.department_id as user_dept_id
                   FROM employees e
                   LEFT JOIN users u ON e.username = u.username
                   LEFT JOIN departments d ON u.department_id = d.id
                   WHERE (e.department = ? OR d.name = ? OR u.department_id = ?)
                   AND (e.role != 'HOD' AND (u.role IS NULL OR u.role != 'HOD'))
                   AND (e.designation != 'HOD' OR e.designation IS NULL)
                   ORDER BY full_name";
    
    $stmt1 = $conn->prepare($subHodsSql1);
    // If department is numeric (ID), convert to string for binding
    $deptParam = is_numeric($department) ? (int)$department : $department;
    $stmt1->bind_param("ssi", $department, $department, $deptParam);
    $stmt1->execute();
    $result1 = $stmt1->get_result();
    
    error_log("Sub-HOD Performance Chart - Query executed for department: $department (type: " . gettype($department) . "), Found rows: " . $result1->num_rows);
    
    $foundIds = [];
    
    while ($row = $result1->fetch_assoc()) {
        $headId = $row['user_id'] ?? null;
        $employeeId = $row['employee_id'] ?? null;
        
        if (!$headId && !$employeeId) {
            continue;
        }
        
        $employeeName = trim($row['full_name']);
        if (empty($employeeName)) {
            continue;
        }
        
        $uniqueKey = ($headId ? $headId : $employeeId) . '_' . $employeeName;
        if (in_array($uniqueKey, $foundIds)) {
            continue;
        }
        $foundIds[] = $uniqueKey;
        
        $percentage = 0;
        $selfRating = 0;
        $directorRating = 0;
        $headOverallRating = 0;
        $selfRatingsRating = 0;
        
        $idsToTry = array_filter([$headId, $employeeId]);
        if (!empty($idsToTry)) {
            $placeholders = str_repeat('?,', count($idsToTry));
            $placeholders = rtrim($placeholders, ',');
            $types = str_repeat('i', count($idsToTry));
            
            // Method 1: Get HOD rating from head_overall_ratings table (only where HOD rating exists)
            $overallRatingSql = "SELECT HOD_percentage, HOD_rating 
                                FROM head_overall_ratings 
                                WHERE user_id IN ($placeholders)
                                AND (HOD_percentage > 0 OR HOD_rating > 0)
                                ORDER BY created_at DESC
                                LIMIT 1";
            $overallStmt = $conn->prepare($overallRatingSql);
            $overallStmt->bind_param($types, ...$idsToTry);
            $overallStmt->execute();
            $overallResult = $overallStmt->get_result();
            
            if ($overallResult->num_rows > 0) {
                $overallRow = $overallResult->fetch_assoc();
                // Use only HOD_percentage (HOD rating), ignore self_percentage
                $headOverallRating = floatval($overallRow['HOD_percentage'] ?? 0);
                $directorRating = floatval($overallRow['HOD_percentage'] ?? 0);
            }
            $overallStmt->close();
            
            // Method 2: Get HOD rating from self_ratings table (only where HOD rating exists)
            $selfRatingSql = "SELECT hod_percentage, hod_rating 
                             FROM self_ratings 
                             WHERE user_id IN ($placeholders)
                             AND (hod_percentage > 0 OR hod_rating > 0)
                             ORDER BY created_at DESC
                             LIMIT 1";
            $selfRatingStmt = $conn->prepare($selfRatingSql);
            $selfRatingStmt->bind_param($types, ...$idsToTry);
            $selfRatingStmt->execute();
            $selfRatingResult = $selfRatingStmt->get_result();
            
            if ($selfRatingResult->num_rows > 0) {
                $selfRatingRow = $selfRatingResult->fetch_assoc();
                // Use only hod_percentage (HOD rating), ignore total_percentage (self rating)
                $selfRatingsRating = floatval($selfRatingRow['hod_percentage'] ?? 0);
            }
            $selfRatingStmt->close();
            
            // Calculate final percentage: Average if both HOD ratings exist, otherwise use whichever is available
            if ($headOverallRating > 0 && $selfRatingsRating > 0) {
                // Both HOD ratings exist: Calculate average
                $percentage = ($headOverallRating + $selfRatingsRating) / 2;
            } else if ($headOverallRating > 0) {
                // Only head_overall_ratings HOD rating exists
                $percentage = $headOverallRating;
            } else if ($selfRatingsRating > 0) {
                // Only self_ratings HOD rating exists
                $percentage = $selfRatingsRating;
            } else {
                // No HOD ratings found
                $percentage = 0;
            }
        }
        
        // Include ALL employees from department (even with 0% ratings)
        $performanceData[] = [
            'id' => $headId ?: $employeeId,
            'name' => $employeeName,
            'designation' => $row['designation'] ?? '',
            'percentage' => round($percentage, 2),
            'director_rating' => round($directorRating ?? 0, 2)
        ];
    }
    $stmt1->close();
    
    // Sort by percentage descending (0% ratings will be at the bottom)
    usort($performanceData, function($a, $b) {
        return $b['percentage'] - $a['percentage'];
    });
    
    error_log("Sub-HOD Performance Chart - Department: $department, Found " . count($performanceData) . " employees/sub-HODs");
    
    // Always return data, even if empty or all 0%
    if (count($performanceData) == 0) {
        error_log("Sub-HOD Performance Chart WARNING: No employees found in department '$department'");
    }
    
    echo json_encode([
        'success' => true,
        'data' => $performanceData,
        'department' => $department,
        'count' => count($performanceData),
        'debug' => [
            'user_id' => $user_id,
            'username' => $username,
            'department' => $department,
            'rows_found' => $result1->num_rows ?? 0
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    error_log("Sub-HOD Performance Chart Error: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>

