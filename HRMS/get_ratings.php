<?php
// Completely suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 0);

// Function to extract only task names from comment
function extractTaskNames($comment) {
    if (empty($comment)) return '';
    
    $taskNames = [];
    $lines = explode('; ', $comment);
    
    foreach ($lines as $line) {
        if (strpos($line, 'Task: ') === 0) {
            $taskName = trim(substr($line, 6));
            // Remove description part if it exists
            if (strpos($taskName, ' Description:') !== false) {
                $taskName = trim(substr($taskName, 0, strpos($taskName, ' Description:')));
            }
            // Also remove any remaining description text
            if (strpos($taskName, 'Description:') !== false) {
                $taskName = trim(substr($taskName, 0, strpos($taskName, 'Description:')));
            }
            if (!empty($taskName)) {
                $taskNames[] = $taskName;
            }
        }
    }
    
    return implode(', ', $taskNames);
}

function buildAttachments($fileUploadJson, $attachmentNamesString, $attachmentPathsString, $sourceLabel) {
    $attachments = [];
    $attachmentMap = [];

    if (!empty($fileUploadJson)) {
        $decoded = json_decode($fileUploadJson, true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (empty($item)) continue;
                $name = $item['file_name'] ?? null;
                $path = $item['file_path'] ?? null;
                if ($path) {
                    $key = $path;
                    $attachmentMap[$key] = [
                        'file_name' => $name ?? basename($path),
                        'file_path' => $path,
                        'source' => $item['source'] ?? $sourceLabel
                    ];
                }
            }
        }
    }

    if (!empty($attachmentPathsString)) {
        $paths = explode('||', $attachmentPathsString);
        $names = !empty($attachmentNamesString) ? explode('||', $attachmentNamesString) : [];
        foreach ($paths as $index => $path) {
            $path = trim($path);
            if ($path === '') continue;
            $name = isset($names[$index]) ? trim($names[$index]) : basename($path);
            $attachmentMap[$path] = [
                'file_name' => $name ?: basename($path),
                'file_path' => $path,
                'source' => $sourceLabel
            ];
        }
    }

    if (!empty($attachmentMap)) {
        $attachments = array_values($attachmentMap);
    }

    return $attachments;
}

// Set JSON header immediately
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Start output buffering to catch any unexpected output
ob_start();

try {
    // Include database connection
    require_once 'db.php';
    
    // Check if new columns exist first
    $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
    $has_separate_columns = $check_columns->num_rows > 0;
    
    if ($has_separate_columns) {
        // Use new columns if they exist
        $sql = "SELECT 
                    r.id,
                    r.employee_id,
                    r.employee_name,
                    r.total_percentage,
                    r.star_rating,
                    r.rating_date,
                    r.created_at,
                    r.rated_by,
                    r.rated_by_name,
                    r.file_upload,
                    r.director_file_upload,
                    COALESCE(r.hr_percentage, 0) as hr_percentage,
                    COALESCE(r.hr_star_rating, 0) as hr_star_rating,
                    COALESCE(r.self_percentage, 0) as self_percentage,
                    COALESCE(r.self_star_rating, 0) as self_star_rating,
                    COALESCE(
                        CASE 
                            WHEN e.first_name IS NOT NULL AND e.last_name IS NOT NULL 
                            THEN CONCAT(e.first_name, ' ', e.last_name)
                            WHEN e.first_name IS NOT NULL 
                            THEN e.first_name
                            WHEN u.name IS NOT NULL AND u.name != '' 
                            THEN u.name
                            ELSE r.employee_name
                        END,
                        r.employee_name
                    ) as full_name,
                    COALESCE(u.designation, e.designation, '') as designation,
                    GROUP_CONCAT(DISTINCT hrd.task_name SEPARATOR '; ') as task_names,
                    GROUP_CONCAT(DISTINCT hsa.file_name SEPARATOR '||') as attachment_names,
                    GROUP_CONCAT(DISTINCT hsa.file_path SEPARATOR '||') as attachment_paths
                FROM ratings r
                LEFT JOIN users u ON r.employee_id = u.id
                LEFT JOIN employees e ON r.employee_id = e.id
                LEFT JOIN hod_rating_details hrd ON r.id = hrd.rating_id
                LEFT JOIN hod_self_rating_attachments hsa ON r.id = hsa.rating_id
                GROUP BY r.id
                ORDER BY r.created_at DESC";
    } else {
        // Fallback to original columns
        $sql = "SELECT 
                    r.id,
                    r.employee_id,
                    r.employee_name,
                    r.total_percentage,
                    r.star_rating,
                    r.rating_date,
                    r.created_at,
                    r.rated_by,
                    r.rated_by_name,
                    r.file_upload,
                    r.director_file_upload,
                    COALESCE(
                        CASE 
                            WHEN e.first_name IS NOT NULL AND e.last_name IS NOT NULL 
                            THEN CONCAT(e.first_name, ' ', e.last_name)
                            WHEN e.first_name IS NOT NULL 
                            THEN e.first_name
                            WHEN u.name IS NOT NULL AND u.name != '' 
                            THEN u.name
                            ELSE r.employee_name
                        END,
                        r.employee_name
                    ) as full_name,
                    COALESCE(u.designation, e.designation, '') as designation,
                    GROUP_CONCAT(DISTINCT hrd.task_name SEPARATOR '; ') as task_names,
                    GROUP_CONCAT(DISTINCT hsa.file_name SEPARATOR '||') as attachment_names,
                    GROUP_CONCAT(DISTINCT hsa.file_path SEPARATOR '||') as attachment_paths
                FROM ratings r
                LEFT JOIN users u ON r.employee_id = u.id
                LEFT JOIN employees e ON r.employee_id = e.id
                LEFT JOIN hod_rating_details hrd ON r.id = hrd.rating_id
                LEFT JOIN hod_self_rating_attachments hsa ON r.id = hsa.rating_id
                GROUP BY r.id
                ORDER BY r.created_at DESC";
    }
    
    $result = $conn->query($sql);
    
    if ($result === false) {
        throw new Exception("Database query failed: " . $conn->error);
    }
    
    $ratings = [];
    while ($row = $result->fetch_assoc()) {
        // Universal HOD name fetching - use same logic as Fixed KRA ratings
        $employeeId = intval($row['employee_id']);
        $hodInfo = null;
        $fullName = $row['employee_name'] ?? 'Unknown HOD';
        $designation = '';
        
        // Method 1: Try users table with employees join on username (most common case)
        $hodInfoSql = "SELECT 
                       COALESCE(
                           CASE 
                               WHEN e.first_name IS NOT NULL AND e.last_name IS NOT NULL 
                               THEN CONCAT(e.first_name, ' ', e.last_name)
                               WHEN e.first_name IS NOT NULL 
                               THEN e.first_name
                               WHEN u.name IS NOT NULL AND u.name != '' 
                               THEN u.name
                               ELSE NULL
                           END
                       ) as full_name,
                       COALESCE(u.designation, e.designation, '') as designation,
                       u.username
                       FROM users u
                       LEFT JOIN employees e ON u.username = e.username
                       WHERE u.id = ?";
        $hodInfoStmt = $conn->prepare($hodInfoSql);
        $hodInfoStmt->bind_param("i", $employeeId);
        $hodInfoStmt->execute();
        $hodInfoResult = $hodInfoStmt->get_result();
        $hodInfo = $hodInfoResult->fetch_assoc();
        $hodInfoStmt->close();
        
        // Method 2: If name not found or empty, try employees table directly using username
        if (empty($hodInfo) || empty($hodInfo['full_name'])) {
            // First get username from users table
            $usernameSql = "SELECT username FROM users WHERE id = ?";
            $usernameStmt = $conn->prepare($usernameSql);
            $usernameStmt->bind_param("i", $employeeId);
            $usernameStmt->execute();
            $usernameResult = $usernameStmt->get_result();
            $usernameRow = $usernameResult->fetch_assoc();
            $usernameStmt->close();
            
            if ($usernameRow && !empty($usernameRow['username'])) {
                $username = $usernameRow['username'];
                $altHodInfoSql = "SELECT 
                                  CONCAT(first_name, ' ', last_name) as full_name,
                                  designation
                                  FROM employees 
                                  WHERE username = ? OR id = ?
                                  LIMIT 1";
                $altHodInfoStmt = $conn->prepare($altHodInfoSql);
                $altHodInfoStmt->bind_param("si", $username, $employeeId);
                $altHodInfoStmt->execute();
                $altHodInfoResult = $altHodInfoStmt->get_result();
                $altHodInfo = $altHodInfoResult->fetch_assoc();
                $altHodInfoStmt->close();
                
                if ($altHodInfo && !empty($altHodInfo['full_name'])) {
                    $hodInfo = $altHodInfo;
                }
            }
        }
        
        // Method 3: If still not found, try employees table directly by id
        if (empty($hodInfo) || empty($hodInfo['full_name'])) {
            $empDirectSql = "SELECT 
                             CONCAT(first_name, ' ', last_name) as full_name,
                             designation
                             FROM employees 
                             WHERE id = ?
                             LIMIT 1";
            $empDirectStmt = $conn->prepare($empDirectSql);
            $empDirectStmt->bind_param("i", $employeeId);
            $empDirectStmt->execute();
            $empDirectResult = $empDirectStmt->get_result();
            $empDirectInfo = $empDirectResult->fetch_assoc();
            $empDirectStmt->close();
            
            if ($empDirectInfo && !empty($empDirectInfo['full_name'])) {
                $hodInfo = $empDirectInfo;
            }
        }
        
        // Method 4: If still not found, try users table directly
        if (empty($hodInfo) || empty($hodInfo['full_name'])) {
            $usersOnlySql = "SELECT name as full_name, designation FROM users WHERE id = ?";
            $usersOnlyStmt = $conn->prepare($usersOnlySql);
            $usersOnlyStmt->bind_param("i", $employeeId);
            $usersOnlyStmt->execute();
            $usersOnlyResult = $usersOnlyStmt->get_result();
            $usersOnlyInfo = $usersOnlyResult->fetch_assoc();
            $usersOnlyStmt->close();
            
            if ($usersOnlyInfo && !empty($usersOnlyInfo['full_name'])) {
                $hodInfo = $usersOnlyInfo;
            }
        }
        
        // Extract final values
        if ($hodInfo && !empty($hodInfo['full_name'])) {
            $fullName = trim($hodInfo['full_name']);
            $designation = trim($hodInfo['designation'] ?? '');
        } else {
            // Fallback to query result
            $fullName = $row['full_name'] ?? $row['employee_name'] ?? 'Unknown HOD';
            $designation = trim($row['designation'] ?? '');
        }
        
        // Format display name: only show designation if it's not empty
        $displayName = $fullName;
        if (!empty($designation) && $designation !== 'N/A') {
            $displayName = $fullName . ' (' . $designation . ')';
        }
        
        // Format the data to match the expected structure
        $rating = [
            'id' => $row['id'],
            'employee_id' => $row['employee_id'],
            'employee_name' => $fullName,
            'designation' => $designation ?: 'N/A',
            'total_percentage' => floatval($row['total_percentage']),
            'star_rating' => floatval($row['star_rating']),
            'rating_date' => $row['rating_date'],
            'created_at' => $row['created_at'],
            'rated_by' => $row['rated_by'],
            'rated_by_name' => $row['rated_by_name'],
            'display_name' => $displayName,
            'task_name' => extractTaskNames($row['task_names'] ?? ''),
            'file_upload' => $row['file_upload'] ?? null,
            'director_file_upload' => $row['director_file_upload'] ?? null
        ];
        
        // Add new separate columns if they exist
        if ($has_separate_columns) {
            $rating['hr_percentage'] = floatval($row['hr_percentage'] ?? 0);
            $rating['hr_star_rating'] = floatval($row['hr_star_rating'] ?? 0);
            $rating['self_percentage'] = floatval($row['self_percentage'] ?? 0);
            $rating['self_star_rating'] = floatval($row['self_star_rating'] ?? 0);
            
            // Add flags for frontend
            $rating['has_hr_rating'] = $rating['hr_percentage'] > 0;
            $rating['has_self_rating'] = $rating['self_percentage'] > 0;
            
            // Determine the primary percentage to display
            // Priority: Latest HOD self-rating > HR rating > Old HOD self-rating
            if ($rating['self_percentage'] > 0 && $rating['hr_percentage'] > 0) {
                // Both ratings exist - use HOD self-rating as primary for display (latest self-rating takes priority)
                $rating['total_percentage'] = $rating['self_percentage'];
                $rating['star_rating'] = $rating['self_star_rating'];
                $rating['source'] = 'self';
            } else if ($rating['self_percentage'] > 0) {
                // Only self rating exists
                $rating['total_percentage'] = $rating['self_percentage'];
                $rating['star_rating'] = $rating['self_star_rating'];
                $rating['source'] = 'self';
            } else if ($rating['hr_percentage'] > 0) {
                // Only HR rating exists
                $rating['total_percentage'] = $rating['hr_percentage'];
                $rating['star_rating'] = $rating['hr_star_rating'];
                $rating['source'] = 'hr';
            }
        }
        
        $selfAttachments = buildAttachments(
            $row['file_upload'] ?? '',
            $row['attachment_names'] ?? '',
            $row['attachment_paths'] ?? '',
            'self'
        );
        $directorAttachments = buildAttachments(
            $row['director_file_upload'] ?? '',
            $row['attachment_names'] ?? '',
            $row['attachment_paths'] ?? '',
            'director'
        );
        $rating['attachments'] = array_values(array_reduce(
            array_merge($selfAttachments, $directorAttachments),
            function ($carry, $item) {
                $key = $item['file_path'];
                $carry[$key] = $item;
                return $carry;
            },
            []
        ));
        
        $ratings[] = $rating;
    }
    
    // Fetch Fixed KRA Ratings from hod_kra_self_ratings table
    $fixedKraRatings = [];
    
    // Check if hod_kra_self_ratings table exists
    $checkKraTable = $conn->query("SHOW TABLES LIKE 'hod_kra_self_ratings'");
    if ($checkKraTable->num_rows > 0) {
        // Get all unique submissions (grouped by hod_id, rating_month and created_at) to show each submission separately
        $kraSql = "SELECT DISTINCT hksr.hod_id, hksr.rating_month, hksr.created_at
                   FROM hod_kra_self_ratings hksr
                   ORDER BY hksr.rating_month DESC, hksr.created_at DESC, hksr.hod_id ASC";
        $kraResult = $conn->query($kraSql);
        
        if ($kraResult && $kraResult->num_rows > 0) {
            $submissions = [];
            while ($kraRow = $kraResult->fetch_assoc()) {
                $hodId = intval($kraRow['hod_id']);
                $ratingMonth = $kraRow['rating_month'];
                $createdAt = $kraRow['created_at'];
                $key = $hodId . '_' . $ratingMonth . '_' . $createdAt;
                
                if (!isset($submissions[$key])) {
                    $submissions[$key] = [
                        'hod_id' => $hodId,
                        'rating_month' => $ratingMonth,
                        'created_at' => $createdAt
                    ];
                }
            }
            
            // For each unique submission, calculate totals and create entry
            foreach ($submissions as $key => $submission) {
                $hodId = $submission['hod_id'];
                $ratingMonth = $submission['rating_month'];
                $createdAt = $submission['created_at'];
                
                // Get totals for this specific submission (by created_at)
                $totalsSql = "SELECT 
                             SUM(COALESCE(self_rating, 0)) as total_self_rating,
                             SUM(COALESCE(director_rating, 0)) as total_director_rating,
                             COUNT(*) as kra_count
                             FROM hod_kra_self_ratings 
                             WHERE hod_id = ? AND rating_month = ? AND created_at = ?";
                $totalsStmt = $conn->prepare($totalsSql);
                $totalsStmt->bind_param("iss", $hodId, $ratingMonth, $createdAt);
                $totalsStmt->execute();
                $totalsResult = $totalsStmt->get_result();
                $totalsRow = $totalsResult->fetch_assoc();
                $totalsStmt->close();
                
                $totalSelfRating = floatval($totalsRow['total_self_rating']);
                $totalDirectorRating = floatval($totalsRow['total_director_rating']);
                $kraCount = intval($totalsRow['kra_count']);
                
                // Only add if there are ratings for this submission (either self or director)
                if ($kraCount > 0 && ($totalSelfRating > 0 || $totalDirectorRating > 0)) {
                    // Universal HOD name fetching - try multiple methods
                    $hodInfo = null;
                    $fullName = 'Unknown HOD';
                    $designation = '';
                    
                    // Method 1: Try users table with employees join on username (most common case)
                    $hodInfoSql = "SELECT 
                                   COALESCE(
                                       CASE 
                                           WHEN e.first_name IS NOT NULL AND e.last_name IS NOT NULL 
                                           THEN CONCAT(e.first_name, ' ', e.last_name)
                                           WHEN e.first_name IS NOT NULL 
                                           THEN e.first_name
                                           WHEN u.name IS NOT NULL AND u.name != '' 
                                           THEN u.name
                                           ELSE NULL
                                       END
                                   ) as full_name,
                                   COALESCE(u.designation, e.designation, '') as designation,
                                   u.username
                                   FROM users u
                                   LEFT JOIN employees e ON u.username = e.username
                                   WHERE u.id = ?";
                    $hodInfoStmt = $conn->prepare($hodInfoSql);
                    $hodInfoStmt->bind_param("i", $hodId);
                    $hodInfoStmt->execute();
                    $hodInfoResult = $hodInfoStmt->get_result();
                    $hodInfo = $hodInfoResult->fetch_assoc();
                    $hodInfoStmt->close();
                    
                    // Method 2: If name not found or empty, try employees table directly using username
                    if (empty($hodInfo) || empty($hodInfo['full_name'])) {
                        // First get username from users table
                        $usernameSql = "SELECT username FROM users WHERE id = ?";
                        $usernameStmt = $conn->prepare($usernameSql);
                        $usernameStmt->bind_param("i", $hodId);
                        $usernameStmt->execute();
                        $usernameResult = $usernameStmt->get_result();
                        $usernameRow = $usernameResult->fetch_assoc();
                        $usernameStmt->close();
                        
                        if ($usernameRow && !empty($usernameRow['username'])) {
                            $username = $usernameRow['username'];
                            $altHodInfoSql = "SELECT 
                                              CONCAT(first_name, ' ', last_name) as full_name,
                                              designation
                                              FROM employees 
                                              WHERE username = ? OR id = ?
                                              LIMIT 1";
                            $altHodInfoStmt = $conn->prepare($altHodInfoSql);
                            $altHodInfoStmt->bind_param("si", $username, $hodId);
                            $altHodInfoStmt->execute();
                            $altHodInfoResult = $altHodInfoStmt->get_result();
                            $altHodInfo = $altHodInfoResult->fetch_assoc();
                            $altHodInfoStmt->close();
                            
                            if ($altHodInfo && !empty($altHodInfo['full_name'])) {
                                $hodInfo = $altHodInfo;
                            }
                        }
                    }
                    
                    // Method 3: If still not found, try employees table directly by id
                    if (empty($hodInfo) || empty($hodInfo['full_name'])) {
                        $empDirectSql = "SELECT 
                                         CONCAT(first_name, ' ', last_name) as full_name,
                                         designation
                                         FROM employees 
                                         WHERE id = ?
                                         LIMIT 1";
                        $empDirectStmt = $conn->prepare($empDirectSql);
                        $empDirectStmt->bind_param("i", $hodId);
                        $empDirectStmt->execute();
                        $empDirectResult = $empDirectStmt->get_result();
                        $empDirectInfo = $empDirectResult->fetch_assoc();
                        $empDirectStmt->close();
                        
                        if ($empDirectInfo && !empty($empDirectInfo['full_name'])) {
                            $hodInfo = $empDirectInfo;
                        }
                    }
                    
                    // Method 4: If still not found, try users table directly
                    if (empty($hodInfo) || empty($hodInfo['full_name'])) {
                        $usersOnlySql = "SELECT name as full_name, designation FROM users WHERE id = ?";
                        $usersOnlyStmt = $conn->prepare($usersOnlySql);
                        $usersOnlyStmt->bind_param("i", $hodId);
                        $usersOnlyStmt->execute();
                        $usersOnlyResult = $usersOnlyStmt->get_result();
                        $usersOnlyInfo = $usersOnlyResult->fetch_assoc();
                        $usersOnlyStmt->close();
                        
                        if ($usersOnlyInfo && !empty($usersOnlyInfo['full_name'])) {
                            $hodInfo = $usersOnlyInfo;
                        }
                    }
                    
                    // Extract final values
                    if ($hodInfo && !empty($hodInfo['full_name'])) {
                        $fullName = trim($hodInfo['full_name']);
                        $designation = trim($hodInfo['designation'] ?? '');
                    }
                    
                    // Format display name
                    $displayName = $fullName;
                    if (!empty($designation) && $designation !== 'N/A') {
                        $displayName = $fullName . ' (' . $designation . ')';
                    }
                    
                    // Get individual KRA point ratings for this specific submission
                    $kraDetailsSql = "SELECT fkp.kra_point_id, fkp.kra_name, fkp.rating_weight, 
                                     COALESCE(hksr.self_rating, 0) as self_rating,
                                     COALESCE(hksr.director_rating, 0) as director_rating
                                     FROM fixed_kra_points fkp
                                     LEFT JOIN hod_kra_self_ratings hksr ON fkp.hod_id = hksr.hod_id 
                                     AND fkp.kra_point_id = hksr.kra_point_id 
                                     AND hksr.rating_month = ? AND hksr.created_at = ?
                                     WHERE fkp.hod_id = ? AND fkp.is_fixed = 1
                                     ORDER BY fkp.kra_point_id ASC";
                    $kraDetailsStmt = $conn->prepare($kraDetailsSql);
                    $kraDetailsStmt->bind_param("ssi", $ratingMonth, $createdAt, $hodId);
                    $kraDetailsStmt->execute();
                    $kraDetailsResult = $kraDetailsStmt->get_result();
                    
                    $kraTaskNames = [];
                    while ($kraDetail = $kraDetailsResult->fetch_assoc()) {
                        if ($kraDetail['self_rating'] > 0) {
                            $kraTaskNames[] = 'Task: ' . $kraDetail['kra_name'];
                        }
                    }
                    $kraDetailsStmt->close();
                    
                    // Create unique ID using hod_id, rating_month and created_at timestamp
                    $uniqueId = 'fixed_kra_' . $hodId . '_' . $ratingMonth . '_' . str_replace([' ', ':', '-'], '', $createdAt);
                    
                    // Create rating entry for Fixed KRA Rating
                    $fixedKraRating = [
                        'id' => $uniqueId,
                        'employee_id' => $hodId,
                        'employee_name' => $fullName,
                        'designation' => $designation ?: 'N/A',
                        'total_percentage' => round($totalSelfRating, 2),
                        'star_rating' => round($totalSelfRating / 20, 1), // Convert to 5-star scale
                        'rating_date' => $ratingMonth,
                        'created_at' => $createdAt,
                        'rated_by' => $hodId,
                        'rated_by_name' => $fullName,
                        'display_name' => $displayName,
                        'task_name' => implode('; ', $kraTaskNames),
                        'hr_percentage' => round($totalDirectorRating, 2),
                        'hr_star_rating' => round($totalDirectorRating / 20, 1),
                        'self_percentage' => round($totalSelfRating, 2),
                        'self_star_rating' => round($totalSelfRating / 20, 1),
                        'has_hr_rating' => $totalDirectorRating > 0,
                        'has_self_rating' => $totalSelfRating > 0,
                        'source' => 'fixed_kra',
                        'is_fixed_kra' => true,
                        'attachments' => []
                    ];
                    
                    $fixedKraRatings[] = $fixedKraRating;
                }
            }
        }
    }
    
    // Merge Fixed KRA Ratings with regular ratings
    $ratings = array_merge($ratings, $fixedKraRatings);
    
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode([
        'success' => true,
        'count' => count($ratings),
        'ratings' => $ratings,
        'message' => count($ratings) > 0 ? 'Ratings found' : 'No ratings found'
    ]);
    
} catch (Exception $e) {
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode([
        'success' => false,
        'error' => 'Error loading ratings: ' . $e->getMessage(),
        'ratings' => []
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>