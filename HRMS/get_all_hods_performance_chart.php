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

    // Get all HODs from all departments
    $hodsSql = "SELECT DISTINCT 
                u.id as user_id,
                COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name, e.first_name) as full_name,
                COALESCE(e.designation, u.designation, '') as designation,
                d.name as department_name,
                u.department_id,
                e.department as emp_department
                FROM users u
                LEFT JOIN employees e ON u.username = e.username
                LEFT JOIN departments d ON u.department_id = d.id
                WHERE u.role = 'HOD'
                ORDER BY full_name";

    $hodsResult = $conn->query($hodsSql);
    
    if (!$hodsResult) {
        throw new Exception("Error fetching HODs: " . $conn->error);
    }

    $performanceData = [];
    
    while ($hodRow = $hodsResult->fetch_assoc()) {
        $hodUserId = intval($hodRow['user_id']);
        $hodName = trim($hodRow['full_name']);
        $departmentName = $hodRow['department_name'] ?? $hodRow['emp_department'] ?? 'Unknown';
        
        if (empty($hodName)) continue;
        
        // Get latest rating from ratings table for this HOD (using employee_id = user_id)
        $ratingSql = "SELECT total_percentage, rating_date, created_at 
                      FROM ratings 
                      WHERE employee_id = ? 
                      ORDER BY created_at DESC, rating_date DESC 
                      LIMIT 1";
        
        $ratingStmt = $conn->prepare($ratingSql);
        $ratingStmt->bind_param("i", $hodUserId);
        $ratingStmt->execute();
        $ratingResult = $ratingStmt->get_result();
        
        $percentage = 0;
        if ($ratingResult->num_rows > 0) {
            $ratingRow = $ratingResult->fetch_assoc();
            $percentage = floatval($ratingRow['total_percentage'] ?? 0);
        }
        $ratingStmt->close();
        
        // Only include HODs with ratings > 0
        if ($percentage > 0) {
            $performanceData[] = [
                'user_id' => $hodUserId,
                'name' => $hodName,
                'designation' => $hodRow['designation'] ?? '',
                'department' => $departmentName,
                'percentage' => $percentage
            ];
        }
    }
    
    echo json_encode([
        'success' => true,
        'data' => $performanceData
    ]);
    
} catch (Exception $e) {
    error_log("Error in get_all_hods_performance_chart.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>

