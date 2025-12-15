<?php
session_start();
require_once 'db.php';

// Disable error display for production
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('User not logged in');
    }

    // Get employee ID from request
    $employee_id = $_GET['employee_id'] ?? null;
    
    if (!$employee_id) {
        throw new Exception('Employee ID is required');
    }

    // Check if tables exist
    $checkTable = $conn->query("SHOW TABLES LIKE 'self_ratings'");
    if ($checkTable->num_rows == 0) {
        // Return empty if table doesn't exist
        echo json_encode([
            'success' => true,
            'tasks' => []
        ]);
        exit;
    }

    // Fetch latest self rating for the employee
    $query = "
        SELECT 
            sr.id,
            sr.user_id,
            sr.user_name,
            sr.total_percentage,
            sr.star_rating,
            sr.rating_date,
            sr.created_at,
            GROUP_CONCAT(
                CONCAT(srd.tasks_name, ':', srd.head_self_percentage, ':', srd.hod_percentage) 
                SEPARATOR '||'
            ) as rating_details
        FROM self_ratings sr
        LEFT JOIN self_rating_details srd ON sr.id = srd.rating_id
        WHERE sr.user_id = ?
        GROUP BY sr.id
        ORDER BY sr.created_at DESC
        LIMIT 1
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Failed to prepare statement: ' . $conn->error);
    }
    
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    $tasks = [];
    
    // Check if this is a Head user by checking employees table
    $checkHeadSql = "SELECT e.id, e.role, u.id as user_id 
                     FROM employees e 
                     LEFT JOIN users u ON e.username = u.username 
                     WHERE (e.id = ? OR u.id = ?) AND e.role = 'Head' 
                     LIMIT 1";
    $checkHeadStmt = $conn->prepare($checkHeadSql);
    $checkHeadStmt->bind_param("ii", $employee_id, $employee_id);
    $checkHeadStmt->execute();
    $checkHeadResult = $checkHeadStmt->get_result();
    $isHeadUser = $checkHeadResult->num_rows > 0;
    $headUserId = null;
    if ($isHeadUser) {
        $headUserRow = $checkHeadResult->fetch_assoc();
        $headUserId = $headUserRow['user_id'] ?: $headUserRow['id'];
    }
    $checkHeadStmt->close();
    
    // If Head user, fetch from head_kra_self_ratings
    if ($isHeadUser && $headUserId) {
        // Check if head_kra_self_ratings table exists
        $checkHeadKraTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
        if ($checkHeadKraTable->num_rows > 0) {
            // Get latest rating month for this Head user
            $headKraMonthSql = "SELECT DISTINCT rating_month, created_at 
                               FROM head_kra_self_ratings 
                               WHERE head_id = ? 
                               ORDER BY rating_month DESC, created_at DESC 
                               LIMIT 1";
            $headKraMonthStmt = $conn->prepare($headKraMonthSql);
            $headKraMonthStmt->bind_param("i", $headUserId);
            $headKraMonthStmt->execute();
            $headKraMonthResult = $headKraMonthStmt->get_result();
            
            if ($headKraMonthRow = $headKraMonthResult->fetch_assoc()) {
                $ratingMonth = $headKraMonthRow['rating_month'];
                $createdAt = $headKraMonthRow['created_at'];
                
                // Fetch KRA point ratings for this Head user
                $headKraSql = "SELECT fkp.kra_point_id, fkp.kra_name, fkp.rating_weight,
                              COALESCE(hksr.self_rating, 0) as self_rating,
                              COALESCE(hksr.hod_rating, 0) as hod_rating
                              FROM head_fixed_kra_points fkp
                              LEFT JOIN head_kra_self_ratings hksr ON fkp.head_id = hksr.head_id 
                              AND fkp.kra_point_id = hksr.kra_point_id 
                              AND hksr.rating_month = ? AND hksr.created_at = ?
                              WHERE fkp.head_id = ? AND fkp.is_fixed = 1
                              ORDER BY fkp.kra_point_id ASC";
                $headKraStmt = $conn->prepare($headKraSql);
                $headKraStmt->bind_param("ssi", $ratingMonth, $createdAt, $headUserId);
                $headKraStmt->execute();
                $headKraResult = $headKraStmt->get_result();
                
                while ($headKraRow = $headKraResult->fetch_assoc()) {
                    $tasks[] = [
                        'task_name' => $headKraRow['kra_name'] ?: 'KRA Point ' . $headKraRow['kra_point_id'],
                        'head_percentage' => (int)$headKraRow['self_rating'],
                        'hod_percentage' => (int)$headKraRow['hod_rating']
                    ];
                }
                $headKraStmt->close();
            }
            $headKraMonthStmt->close();
        }
    } else {
        // Regular employee - fetch from self_ratings
        if ($row = $result->fetch_assoc()) {
            // Always fetch tasks directly from self_rating_details for accurate data
            $detailQuery = "SELECT tasks_name, head_self_percentage, hod_percentage FROM self_rating_details WHERE rating_id = ? ORDER BY id ASC";
            $detailStmt = $conn->prepare($detailQuery);
            $detailStmt->bind_param("i", $row['id']);
            $detailStmt->execute();
            $detailResult = $detailStmt->get_result();
            
            while ($detailRow = $detailResult->fetch_assoc()) {
                $tasks[] = [
                    'task_name' => $detailRow['tasks_name'] ?: 'Task',
                    'head_percentage' => isset($detailRow['head_self_percentage']) ? (int)$detailRow['head_self_percentage'] : 0,
                    'hod_percentage' => isset($detailRow['hod_percentage']) ? (int)$detailRow['hod_percentage'] : 0
                ];
            }
            $detailStmt->close();
        }
    }

    echo json_encode([
        'success' => true,
        'tasks' => $tasks,
        'employee_id' => $employee_id
    ]);

} catch (Exception $e) {
    error_log('Error in get_employee_self_rating.php: ' . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>
