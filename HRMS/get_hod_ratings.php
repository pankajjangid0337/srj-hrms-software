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

    $hod_id = $_SESSION['user_id'];
    
    // Get HOD's department information
    $hod_sql = "SELECT department_id FROM users WHERE id = ? AND role = 'HOD'";
    $hod_stmt = $conn->prepare($hod_sql);
    $hod_stmt->bind_param("i", $hod_id);
    $hod_stmt->execute();
    $hod_result = $hod_stmt->get_result();
    
    if ($hod_result->num_rows === 0) {
        // HOD not found or not a HOD, return empty
        echo json_encode([
            'success' => true,
            'ratings' => []
        ]);
        exit;
    }
    
    $hod_data = $hod_result->fetch_assoc();
    $department_id = $hod_data['department_id'];
    $hod_stmt->close();
    
    // Get department name from department_id
    $dept_sql = "SELECT name FROM departments WHERE id = ?";
    $dept_stmt = $conn->prepare($dept_sql);
    $dept_stmt->bind_param("i", $department_id);
    $dept_stmt->execute();
    $dept_result = $dept_stmt->get_result();
    $dept_row = $dept_result->fetch_assoc();
    $department_name = $dept_row['name'] ?? null;
    $dept_stmt->close();
    
    // If department name not found, return empty ratings
    if (!$department_name) {
        echo json_encode([
            'success' => true,
            'ratings' => []
        ]);
        exit;
    }

    // Check if tables exist
    $checkTable = $conn->query("SHOW TABLES LIKE 'hod_ratings'");
    if ($checkTable->num_rows == 0) {
        // Return empty ratings if table doesn't exist
        echo json_encode([
            'success' => true,
            'ratings' => []
        ]);
        exit;
    }

    // Fetch combined ratings with proper employee matching and department filtering
    // Only show ratings for employees in HOD's department
    $query = "
        SELECT
            sr.id as self_rating_id,
            sr.user_id as employee_id,
            sr.user_name as employee_name,
            sr.rating_date,
            sr.total_percentage as self_percentage,
            sr.star_rating as self_rating,
            sr.created_at as self_created_at,
            sr.hod_percentage,
            sr.hod_rating,
            sr.hod_rated_by_name,
            sr.hod_rating_date,
            COALESCE(
                CASE 
                    WHEN e.first_name IS NOT NULL AND e.last_name IS NOT NULL 
                    THEN CONCAT(e.first_name, ' ', e.last_name)
                    WHEN e.first_name IS NOT NULL 
                    THEN e.first_name
                    WHEN u.name IS NOT NULL AND u.name != '' 
                    THEN u.name
                    ELSE sr.user_name
                END,
                sr.user_name
            ) as full_name,
            COALESCE(
                GROUP_CONCAT(DISTINCT srd.tasks_name SEPARATOR ', ')
            ) as task_names
        FROM self_ratings sr
        LEFT JOIN self_rating_details srd ON sr.id = srd.rating_id
        LEFT JOIN users u ON sr.user_id = u.id
        LEFT JOIN employees e ON sr.user_id = e.id
        WHERE (
            (e.id IS NOT NULL AND e.department = ?) OR
            (e.id IS NULL AND u.id IS NOT NULL AND u.department_id = ?)
        )
        GROUP BY sr.id
        ORDER BY sr.created_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Prepare failed: ' . $conn->error);
    }
    
    // Bind department name and department_id
    $stmt->bind_param("si", $department_name, $department_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if (!$result) {
        throw new Exception('Database query failed: ' . $stmt->error);
    }
    
    // Debug: Log the query and result count
    error_log("HOD Ratings Query: " . $query);
    error_log("HOD Ratings Result count: " . $result->num_rows);
    
    $ratings = [];
    $selfRatings = [];
    
    // First, collect all self ratings
    while ($row = $result->fetch_assoc()) {
        $selfRatings[] = $row;
    }
    
    // Now fetch HOD ratings for these self ratings
    foreach ($selfRatings as $selfRow) {
        // HOD rating is now in self_ratings table itself
        // Check if HOD rating exists directly in self_ratings row
        
        // Format date for month display
        $ratingDate = new DateTime($selfRow['rating_date']);
        $month = $ratingDate->format('Y-m') . '_' . $ratingDate->add(new DateInterval('P1M'))->format('Y-m');

        $hasSelfRating = !empty($selfRow['self_rating']) && !empty($selfRow['self_percentage']);
        $hasHodRating = false;
        $hodRating = null;
        $hodPercentage = null;
        $ratedByName = null;

        // Check if HOD rating exists in self_ratings table
        if (!empty($selfRow['hod_percentage']) && !empty($selfRow['hod_rating'])) {
            $hodRatingFloat = floatval($selfRow['hod_rating']);
            $hodPercentageFloat = floatval($selfRow['hod_percentage']);

            if ($hodRatingFloat > 0 && $hodPercentageFloat > 0) {
                $hasHodRating = true;
                $hodRating = (float)$selfRow['hod_rating'];
                $hodPercentage = (float)$selfRow['hod_percentage'];
                $ratedByName = $selfRow['hod_rated_by_name'] ?? null;
            }
        }

        // Get full name (from query result)
        $fullName = $selfRow['full_name'] ?? $selfRow['employee_name'];
        
        $ratings[] = [
            'id' => (int)$selfRow['self_rating_id'],
            'employee_id' => (int)$selfRow['employee_id'],
            'month' => $month,
            'employee' => $fullName,
            'employee_name' => $fullName,
            'task_names' => $selfRow['task_names'] ?? 'N/A',
            'selfRating' => $hasSelfRating ? (float)$selfRow['self_rating'] : 0,
            'selfPercentage' => $hasSelfRating ? $selfRow['self_percentage'] . '%' : '0%',
            'hodRating' => $hasHodRating ? $hodRating : null,
            'hodPercentage' => $hasHodRating ? $hodPercentage . '%' : null,     
            'rating_date' => $selfRow['rating_date'],
            'rated_by' => $ratedByName,
            'details' => [],
            'hasSelfRating' => $hasSelfRating,
            'hasHodRating' => $hasHodRating
        ];
    }
    
    // Fetch Head users' Fix KRA Ratings from head_kra_self_ratings and head_overall_ratings tables
    $headRatings = [];
    
    // Check if head_kra_self_ratings table exists
    $checkHeadKraTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
    if ($checkHeadKraTable->num_rows > 0) {
        // Get all Head users who have ratings, then filter by department
        // head_id in head_kra_self_ratings is users.id
        // Filter Head users by exact department match only
        $headUsersWithRatingsSql = "SELECT DISTINCT hksr.head_id, 
                                    COALESCE(e.first_name, u.name, '') as first_name,
                                    COALESCE(e.last_name, '') as last_name,
                                    COALESCE(e.department, '') as head_department,
                                    COALESCE(u.department_id, 0) as head_department_id,
                                    COALESCE(e.id, 0) as employee_id
                                   FROM head_kra_self_ratings hksr
                                   INNER JOIN users u ON hksr.head_id = u.id
                                   LEFT JOIN employees e ON u.username = e.username AND e.role = 'Head'
                                   WHERE hksr.head_id IS NOT NULL
                                   AND (
                                       (e.id IS NOT NULL AND e.department = ?) OR
                                       (e.id IS NULL AND u.id IS NOT NULL AND u.department_id = ?)
                                   )";
        $headUsersWithRatingsStmt = $conn->prepare($headUsersWithRatingsSql);
        $headUsersWithRatingsStmt->bind_param("si", $department_name, $department_id);
        $headUsersWithRatingsStmt->execute();
        $headUsersWithRatingsResult = $headUsersWithRatingsStmt->get_result();
        
        $headUserIds = [];
        $headUserMap = [];
        while ($headUserRow = $headUsersWithRatingsResult->fetch_assoc()) {
            $headUserId = $headUserRow['head_id'];
            
            if ($headUserId) {
                $headUserIds[] = $headUserId;
                $headUserMap[$headUserId] = [
                    'employee_id' => $headUserRow['employee_id'] ?: $headUserId,
                    'name' => trim(($headUserRow['first_name'] ?? '') . ' ' . ($headUserRow['last_name'] ?? ''))
                ];
            }
        }
        $headUsersWithRatingsStmt->close();
        
        // Debug: Log Head users found
        error_log("HOD Department: " . $department_name . " (ID: " . $department_id . ")");
        error_log("Head Users Found: " . count($headUserIds));
        if (!empty($headUserIds)) {
            error_log("Head User IDs: " . implode(', ', $headUserIds));
        }
        
        if (!empty($headUserIds)) {
            // Get all unique submissions for these Head users
            $placeholders = str_repeat('?,', count($headUserIds) - 1) . '?';
            $headKraSql = "SELECT DISTINCT head_id, rating_month, created_at
                          FROM head_kra_self_ratings 
                          WHERE head_id IN ($placeholders)
                          ORDER BY rating_month DESC, created_at DESC";
            $headKraStmt = $conn->prepare($headKraSql);
            $headKraStmt->bind_param(str_repeat('i', count($headUserIds)), ...$headUserIds);
            $headKraStmt->execute();
            $headKraResult = $headKraStmt->get_result();
            
            // Debug: Log Head KRA ratings found
            error_log("Head KRA ratings found: " . $headKraResult->num_rows);
            
            $headMonthSubmissions = [];
            while ($headKraRow = $headKraResult->fetch_assoc()) {
                $headId = $headKraRow['head_id'];
                $ratingMonth = $headKraRow['rating_month'];
                $createdAt = $headKraRow['created_at'];
                $key = $headId . '_' . $ratingMonth . '_' . $createdAt;
                
                if (!isset($headMonthSubmissions[$key])) {
                    $headMonthSubmissions[$key] = [
                        'head_id' => $headId,
                        'rating_month' => $ratingMonth,
                        'created_at' => $createdAt
                    ];
                }
            }
            $headKraStmt->close();
            
            // For each unique submission, get totals and create entry
            foreach ($headMonthSubmissions as $key => $submission) {
                $headId = $submission['head_id'];
                $ratingMonth = $submission['rating_month'];
                $createdAt = $submission['created_at'];
                
                // Get totals for this specific submission
                $headTotalsSql = "SELECT 
                                 SUM(COALESCE(self_rating, 0)) as total_self_rating,
                                 SUM(COALESCE(hod_rating, 0)) as total_hod_rating,
                                 COUNT(*) as kra_count
                                 FROM head_kra_self_ratings 
                                 WHERE head_id = ? AND rating_month = ? AND created_at = ?";
                $headTotalsStmt = $conn->prepare($headTotalsSql);
                $headTotalsStmt->bind_param("iss", $headId, $ratingMonth, $createdAt);
                $headTotalsStmt->execute();
                $headTotalsResult = $headTotalsStmt->get_result();
                $headTotalsRow = $headTotalsResult->fetch_assoc();
                $headTotalsStmt->close();
                
                $totalSelfRating = floatval($headTotalsRow['total_self_rating']);
                $totalHodRating = floatval($headTotalsRow['total_hod_rating']);
                $kraCount = intval($headTotalsRow['kra_count']);
                
                // Only add if there are ratings for this submission
                if ($kraCount > 0 && ($totalSelfRating > 0 || $totalHodRating > 0)) {
                    // Get overall rating data from head_overall_ratings
                    $headOverallSql = "SELECT self_percentage, star_rating, HOD_percentage, HOD_rating 
                                      FROM head_overall_ratings 
                                      WHERE user_id = ? AND rating_month = ? 
                                      ORDER BY created_at DESC LIMIT 1";
                    $headOverallStmt = $conn->prepare($headOverallSql);
                    $normalizedMonth = substr($ratingMonth, 0, 7);
                    $headOverallStmt->bind_param("is", $headId, $normalizedMonth);
                    $headOverallStmt->execute();
                    $headOverallResult = $headOverallStmt->get_result();
                    $headOverallRow = $headOverallResult->fetch_assoc();
                    $headOverallStmt->close();
                    
                    $overallSelfPercentage = $headOverallRow ? floatval($headOverallRow['self_percentage']) : $totalSelfRating;
                    $overallStarRating = $headOverallRow ? floatval($headOverallRow['star_rating']) : ($totalSelfRating / 20);
                    $overallHodPercentage = $headOverallRow ? (floatval($headOverallRow['HOD_percentage']) ?: 0) : $totalHodRating;
                    $overallHodRating = $headOverallRow ? (floatval($headOverallRow['HOD_rating']) ?: 0) : ($totalHodRating / 20);
                    
                    // Get KRA task names
                    $headKraDetailsSql = "SELECT fkp.kra_name 
                                          FROM head_fixed_kra_points fkp
                                          LEFT JOIN head_kra_self_ratings hksr ON fkp.head_id = hksr.head_id 
                                          AND fkp.kra_point_id = hksr.kra_point_id 
                                          AND hksr.rating_month = ? AND hksr.created_at = ?
                                          WHERE fkp.head_id = ? AND fkp.is_fixed = 1 AND hksr.self_rating > 0
                                          ORDER BY fkp.kra_point_id ASC";
                    $headKraDetailsStmt = $conn->prepare($headKraDetailsSql);
                    $headKraDetailsStmt->bind_param("ssi", $ratingMonth, $createdAt, $headId);
                    $headKraDetailsStmt->execute();
                    $headKraDetailsResult = $headKraDetailsStmt->get_result();
                    
                    $kraTaskNames = [];
                    while ($kraDetail = $headKraDetailsResult->fetch_assoc()) {
                        $kraTaskNames[] = $kraDetail['kra_name'];
                    }
                    $headKraDetailsStmt->close();
                    
                    // Format date for month display
                    $normalizedMonth = substr($ratingMonth, 0, 7);
                    $ratingDate = new DateTime($normalizedMonth . '-01');
                    $month = $ratingDate->format('Y-m') . '_' . $ratingDate->add(new DateInterval('P1M'))->format('Y-m');
                    
                    // Get Head user info
                    $headUserInfo = $headUserMap[$headId] ?? null;
                    $headName = $headUserInfo ? $headUserInfo['name'] : 'Head User';
                    $headEmployeeId = $headUserInfo ? $headUserInfo['employee_id'] : $headId;
                    
                    // Create unique ID
                    $uniqueId = 'head_fixed_kra_' . $headId . '_' . $ratingMonth . '_' . str_replace([' ', ':', '-'], '', $createdAt);
                    
                    $headRatings[] = [
                        'id' => $uniqueId,
                        'employee_id' => $headEmployeeId,
                        'head_id' => $headId, // users.id for head_kra_self_ratings table
                        'month' => $month,
                        'employee' => $headName . ' (Head)',
                        'employee_name' => $headName . ' (Head)',
                        'task_names' => !empty($kraTaskNames) ? implode(', ', $kraTaskNames) : 'Fix KRA Rating',
                        'selfRating' => round($overallSelfPercentage, 2),
                        'selfPercentage' => round($overallSelfPercentage, 2) . '%',
                        'hodRating' => $overallHodPercentage > 0 ? round($overallHodRating, 2) : null,
                        'hodPercentage' => $overallHodPercentage > 0 ? round($overallHodPercentage, 2) . '%' : null,
                        'rating_date' => $normalizedMonth . '-01',
                        'rated_by' => $overallHodPercentage > 0 ? 'HOD' : null,
                        'details' => [],
                        'hasSelfRating' => $overallSelfPercentage > 0,
                        'hasHodRating' => $overallHodPercentage > 0,
                        'isHeadRating' => true, // Flag to identify Head ratings
                        'is_fixed_kra' => true, // Flag to identify Fix KRA Rating for Rating Source column
                        'created_at' => $createdAt // Store created_at for reference
                    ];
                }
            }
        }
    }
    
    // Merge Head ratings with regular employee ratings
    $ratings = array_merge($ratings, $headRatings);
    
    // Sort by rating_date descending (newest first)
    usort($ratings, function($a, $b) {
        $dateA = $a['rating_date'] ?? '';
        $dateB = $b['rating_date'] ?? '';
        return strcmp($dateB, $dateA);
    });
    
    echo json_encode([
        'success' => true,
        'ratings' => $ratings
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} finally {
    if (isset($stmt)) {
        $stmt->close();
    }
    if (isset($conn)) {
        $conn->close();
    }
}
?>