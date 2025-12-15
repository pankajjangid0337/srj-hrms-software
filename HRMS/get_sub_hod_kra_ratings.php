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

    // Director view - fetch all ratings without department filter
    $ratings = [];
    
    // Fetch self-ratings from self_ratings and self_rating_details tables (all employees, no department filter)
    $checkSelfRatingsTable = $conn->query("SHOW TABLES LIKE 'self_ratings'");
    if ($checkSelfRatingsTable->num_rows > 0) {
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
                ) as task_names,
                COALESCE(e.designation, u.role, '') as designation,
                COALESCE(e.department, '') as department
            FROM self_ratings sr
            LEFT JOIN self_rating_details srd ON sr.id = srd.rating_id
            LEFT JOIN users u ON sr.user_id = u.id
            LEFT JOIN employees e ON sr.user_id = e.id
            GROUP BY sr.id
            ORDER BY sr.created_at DESC
        ";
        
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            
            $selfRatings = [];
            
            // First, collect all self ratings
            while ($row = $result->fetch_assoc()) {
                $selfRatings[] = $row;
            }
            
            // Now process each self rating
            foreach ($selfRatings as $selfRow) {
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
                    'hod_name' => $ratedByName,
                    'details' => [],
                    'hasSelfRating' => $hasSelfRating,
                    'hasHodRating' => $hasHodRating,
                    'isSelfRating' => true,
                    'is_fixed_kra' => false,
                    'designation' => $selfRow['designation'] ?? '',
                    'department' => $selfRow['department'] ?? ''
                ];
            }
            
            $stmt->close();
        }
    }
    
    // Check if head_kra_self_ratings table exists
    $checkHeadKraTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
    if ($checkHeadKraTable->num_rows > 0) {
        // Get all Head users who have ratings (no department filter for director)
        $headUsersWithRatingsSql = "SELECT DISTINCT hksr.head_id, 
                                    COALESCE(e.first_name, u.name, '') as first_name,
                                    COALESCE(e.last_name, '') as last_name,
                                    COALESCE(e.department, '') as department,
                                    COALESCE(e.designation, u.role, '') as designation,
                                    COALESCE(e.id, 0) as employee_id
                                   FROM head_kra_self_ratings hksr
                                   INNER JOIN users u ON hksr.head_id = u.id
                                   LEFT JOIN employees e ON u.username = e.username
                                   WHERE hksr.head_id IS NOT NULL";
        $headUsersWithRatingsResult = $conn->query($headUsersWithRatingsSql);
        
        $headUserIds = [];
        $headUserMap = [];
        while ($headUserRow = $headUsersWithRatingsResult->fetch_assoc()) {
            $headUserId = $headUserRow['head_id'];
            if ($headUserId) {
                $headUserIds[] = $headUserId;
                $headUserMap[$headUserId] = [
                    'employee_id' => $headUserRow['employee_id'] ?: $headUserId,
                    'name' => trim(($headUserRow['first_name'] ?? '') . ' ' . ($headUserRow['last_name'] ?? '')),
                    'designation' => $headUserRow['designation'] ?? 'Head',
                    'department' => $headUserRow['department'] ?? ''
                ];
            }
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
                    // Get overall rating data from head_overall_ratings with HOD info
                    $normalizedMonth = substr($ratingMonth, 0, 7);
                    
                    // Normalize createdAt to match with head_overall_ratings.created_at
                    $normalizedCreatedAt = $createdAt;
                    // Check if already in MySQL datetime format
                    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
                        // Try to convert to MySQL datetime format
                        $parsedDate = strtotime($createdAt);
                        if ($parsedDate !== false) {
                            $normalizedCreatedAt = date('Y-m-d H:i:s', $parsedDate);
                            if ($normalizedCreatedAt === '1970-01-01 00:00:00' || $normalizedCreatedAt === false) {
                                $normalizedCreatedAt = $createdAt; // Fallback to original
                            }
                        } else {
                            $normalizedCreatedAt = $createdAt; // Fallback to original if parsing fails
                        }
                    }
                    
                    $headOverallRow = null;
                    $hodName = null;
                    
                    // CRITICAL: First try to match by EXACT created_at (to get the correct specific entry)
                    // Strategy 1: Exact datetime match - THIS IS MOST IMPORTANT to differentiate entries
                    if ($normalizedCreatedAt) {
                        $headOverallSql = "SELECT 
                                          hor.self_percentage, 
                                          hor.star_rating, 
                                          hor.HOD_percentage, 
                                          hor.HOD_rating,
                                          hor.rated_by as hod_user_id,
                                          hor.rated_by_name as hod_username,
                                          hor.created_at as hor_created_at,
                                          hor.rating_month
                                          FROM head_overall_ratings hor
                                          WHERE hor.user_id = ? 
                                          AND (hor.rating_month = ? 
                                              OR LEFT(hor.rating_month, 7) = ?
                                              OR hor.rating_month LIKE ?)
                                          AND DATE_FORMAT(hor.created_at, '%Y-%m-%d %H:%i:%s') = DATE_FORMAT(?, '%Y-%m-%d %H:%i:%s')
                                          ORDER BY hor.created_at DESC LIMIT 1";
                        $monthPattern = $normalizedMonth . '%';
                        $headOverallStmt = $conn->prepare($headOverallSql);
                        if ($headOverallStmt) {
                            $headOverallStmt->bind_param("issss", $headId, $normalizedMonth, $normalizedMonth, $monthPattern, $normalizedCreatedAt);
                            $headOverallStmt->execute();
                            $headOverallResult = $headOverallStmt->get_result();
                            $headOverallRow = $headOverallResult->fetch_assoc();
                            $headOverallStmt->close();
                        }
                    }
                    
                    // Strategy 2: Closest created_at match (within same date, find closest time)
                    if (!$headOverallRow && $normalizedCreatedAt) {
                        $headOverallSql = "SELECT 
                                          hor.self_percentage, 
                                          hor.star_rating, 
                                          hor.HOD_percentage, 
                                          hor.HOD_rating,
                                          hor.rated_by as hod_user_id,
                                          hor.rated_by_name as hod_username,
                                          hor.created_at as hor_created_at,
                                          hor.rating_month
                                          FROM head_overall_ratings hor
                                          WHERE hor.user_id = ? 
                                          AND (hor.rating_month = ? 
                                              OR LEFT(hor.rating_month, 7) = ?
                                              OR hor.rating_month LIKE ?)
                                          AND DATE(hor.created_at) = DATE(?)
                                          ORDER BY ABS(TIMESTAMPDIFF(SECOND, hor.created_at, ?)) ASC
                                          LIMIT 1";
                        $monthPattern = $normalizedMonth . '%';
                        $headOverallStmt = $conn->prepare($headOverallSql);
                        if ($headOverallStmt) {
                            $headOverallStmt->bind_param("isssss", $headId, $normalizedMonth, $normalizedMonth, $monthPattern, $normalizedCreatedAt, $normalizedCreatedAt);
                            $headOverallStmt->execute();
                            $headOverallResult = $headOverallStmt->get_result();
                            $headOverallRow = $headOverallResult->fetch_assoc();
                            $headOverallStmt->close();
                        }
                    }
                    
                    // Strategy 3: Get entry with rated_by_name for this month (but ONLY if no created_at match found)
                    if (!$headOverallRow) {
                        $headOverallSql = "SELECT 
                                          hor.self_percentage, 
                                          hor.star_rating, 
                                          hor.HOD_percentage, 
                                          hor.HOD_rating,
                                          hor.rated_by as hod_user_id,
                                          hor.rated_by_name as hod_username,
                                          hor.created_at as hor_created_at,
                                          hor.rating_month
                                          FROM head_overall_ratings hor
                                          WHERE hor.user_id = ? 
                                          AND (hor.rating_month = ? 
                                              OR hor.rating_month LIKE ?
                                              OR LEFT(hor.rating_month, 7) = ?)
                                          AND hor.rated_by_name IS NOT NULL 
                                          AND hor.rated_by_name != ''
                                          ORDER BY hor.created_at DESC LIMIT 1";
                        $monthPattern = $normalizedMonth . '%';
                        $headOverallStmt = $conn->prepare($headOverallSql);
                        if ($headOverallStmt) {
                            $headOverallStmt->bind_param("isss", $headId, $normalizedMonth, $monthPattern, $normalizedMonth);
                            $headOverallStmt->execute();
                            $headOverallResult = $headOverallStmt->get_result();
                            $headOverallRow = $headOverallResult->fetch_assoc();
                            $headOverallStmt->close();
                        }
                    }
                    
                    // Strategy 4: Try with HOD_percentage > 0 (has HOD rating)
                    if (!$headOverallRow) {
                        $headOverallSql = "SELECT 
                                          hor.self_percentage, 
                                          hor.star_rating, 
                                          hor.HOD_percentage, 
                                          hor.HOD_rating,
                                          hor.rated_by as hod_user_id,
                                          hor.rated_by_name as hod_username,
                                          hor.created_at as hor_created_at,
                                          hor.rating_month
                                          FROM head_overall_ratings hor
                                          WHERE hor.user_id = ? 
                                          AND (hor.rating_month = ? 
                                              OR hor.rating_month LIKE ?
                                              OR LEFT(hor.rating_month, 7) = ?)
                                          AND hor.HOD_percentage > 0
                                          ORDER BY hor.created_at DESC LIMIT 1";
                        $monthPattern = $normalizedMonth . '%';
                        $headOverallStmt = $conn->prepare($headOverallSql);
                        if ($headOverallStmt) {
                            $headOverallStmt->bind_param("isss", $headId, $normalizedMonth, $monthPattern, $normalizedMonth);
                            $headOverallStmt->execute();
                            $headOverallResult = $headOverallStmt->get_result();
                            $headOverallRow = $headOverallResult->fetch_assoc();
                            $headOverallStmt->close();
                        }
                    }
                    
                    // Get HOD name from the matched row
                    if ($headOverallRow && !empty($headOverallRow['hod_username'])) {
                        $hodName = trim($headOverallRow['hod_username']);
                    }
                    
                    // Fallback: If still no HOD name, try direct query
                    if (empty($hodName) && $normalizedCreatedAt) {
                        $directHodNameSql = "SELECT hor.rated_by_name, hor.rating_month, hor.created_at
                                             FROM head_overall_ratings hor
                                             WHERE hor.user_id = ? 
                                             AND DATE_FORMAT(hor.created_at, '%Y-%m-%d %H:%i:%s') = DATE_FORMAT(?, '%Y-%m-%d %H:%i:%s')
                                             AND hor.rated_by_name IS NOT NULL 
                                             AND hor.rated_by_name != ''
                                             LIMIT 1";
                        $directHodNameStmt = $conn->prepare($directHodNameSql);
                        if ($directHodNameStmt) {
                            $directHodNameStmt->bind_param("is", $headId, $normalizedCreatedAt);
                            $directHodNameStmt->execute();
                            $directHodNameResult = $directHodNameStmt->get_result();
                            if ($hodRow = $directHodNameResult->fetch_assoc()) {
                                if (!empty($hodRow['rated_by_name'])) {
                                    $hodName = trim($hodRow['rated_by_name']);
                                }
                            }
                            $directHodNameStmt->close();
                        }
                    }
                    
                    // If still no HOD name found and we have headOverallRow, try from rated_by (user_id)
                    if (empty($hodName) && $headOverallRow && !empty($headOverallRow['hod_user_id'])) {
                        $hodUserId = intval($headOverallRow['hod_user_id']);
                        $hodNameSql = "SELECT 
                                      COALESCE(e.first_name, u.name, '') as first_name,
                                      COALESCE(e.last_name, '') as last_name,
                                      u.name as username
                                      FROM users u
                                      LEFT JOIN employees e ON u.username = e.username
                                      WHERE u.id = ?";
                        $hodNameStmt = $conn->prepare($hodNameSql);
                        if ($hodNameStmt) {
                            $hodNameStmt->bind_param("i", $hodUserId);
                            $hodNameStmt->execute();
                            $hodNameResult = $hodNameStmt->get_result();
                            if ($hodNameRow = $hodNameResult->fetch_assoc()) {
                                if (!empty($hodNameRow['first_name']) || !empty($hodNameRow['last_name'])) {
                                    $hodName = trim(($hodNameRow['first_name'] ?? '') . ' ' . ($hodNameRow['last_name'] ?? ''));
                                } else if (!empty($hodNameRow['username'])) {
                                    $hodName = trim($hodNameRow['username']);
                                }
                            }
                            $hodNameStmt->close();
                        }
                    }
                    
                    $overallSelfPercentage = $headOverallRow ? floatval($headOverallRow['self_percentage']) : $totalSelfRating;
                    $overallStarRating = $headOverallRow ? floatval($headOverallRow['star_rating']) : ($totalSelfRating / 20);
                    $overallHodPercentage = $headOverallRow ? (floatval($headOverallRow['HOD_percentage']) ?: 0) : $totalHodRating;
                    $overallHodRating = $headOverallRow ? (floatval($headOverallRow['HOD_rating']) ?: 0) : ($totalHodRating / 20);
                    
                    // Get KRA task names from head_fixed_kra_points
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
                    $ratingDate = new DateTime($normalizedMonth . '-01');
                    $month = $ratingDate->format('Y-m') . '_' . $ratingDate->add(new DateInterval('P1M'))->format('Y-m');
                    
                    // Get Head user info
                    $headUserInfo = $headUserMap[$headId] ?? null;
                    $headName = $headUserInfo ? $headUserInfo['name'] : 'Head User';
                    $headEmployeeId = $headUserInfo ? $headUserInfo['employee_id'] : $headId;
                    $designation = $headUserInfo ? $headUserInfo['designation'] : 'Head';
                    $department = $headUserInfo ? $headUserInfo['department'] : '';
                    
                    // Create display name with designation
                    $displayName = $headName;
                    if ($designation) {
                        $displayName .= ' (' . $designation . ')';
                    }
                    
                    // Create unique ID
                    $uniqueId = 'head_fixed_kra_' . $headId . '_' . $ratingMonth . '_' . str_replace([' ', ':', '-'], '', $createdAt);
                    
                    $ratings[] = [
                        'id' => $uniqueId,
                        'employee_id' => $headEmployeeId,
                        'head_id' => $headId,
                        'month' => $month,
                        'employee' => $displayName,
                        'employee_name' => $displayName,
                        'task_names' => !empty($kraTaskNames) ? implode(', ', $kraTaskNames) : 'Fix KRA Rating',
                        'selfRating' => round($overallStarRating, 2),
                        'selfPercentage' => round($overallSelfPercentage, 2) . '%',
                        'hodRating' => $overallHodPercentage > 0 ? round($overallHodRating, 2) : null,
                        'hodPercentage' => $overallHodPercentage > 0 ? round($overallHodPercentage, 2) . '%' : null,
                        'rating_date' => $normalizedMonth . '-01',
                        'rated_by' => $hodName,
                        'hod_name' => $hodName, // HOD name who gave the rating
                        'details' => [],
                        'hasSelfRating' => $overallSelfPercentage > 0,
                        'hasHodRating' => $overallHodPercentage > 0,
                        'isHeadRating' => true,
                        'is_fixed_kra' => true,
                        'created_at' => $createdAt,
                        'designation' => $designation,
                        'department' => $department
                    ];
                }
            }
        }
    }
    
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
    if (isset($conn)) {
        $conn->close();
    }
}
?>

