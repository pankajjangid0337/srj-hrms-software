<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

    // Get parameters
    $hodId = $_GET['hod_id'] ?? $_SESSION['user_id'];
    $ratingMonth = $_GET['rating_month'] ?? '';
    $createdAt = $_GET['created_at'] ?? '';
    
    // Debug logging
    error_log("=== get_fix_kra_rating_details.php DEBUG ===");
    error_log("HOD ID: " . $hodId);
    error_log("Rating Month: " . $ratingMonth);
    error_log("Created At: " . $createdAt);
    
    if (!$ratingMonth || !$createdAt) {
        throw new Exception('Missing required parameters: rating_month and created_at');
    }
    
    // Normalize rating_month format (handle both '2025-11' and '2025-11-15' formats)
    if (strlen($ratingMonth) > 7) {
        $ratingMonth = substr($ratingMonth, 0, 7); // Take only YYYY-MM part
    }
    
    $result = [
        'success' => true,
        'fixed_kra_points' => [],
        'hod_self_ratings' => [],
        'overall_rating' => null
    ];
    
    // 1. Fetch fixed_kra_points table data
    $fixedKraStmt = $conn->prepare("SELECT kra_point_id, kra_name, rating_weight, matrix, target FROM fixed_kra_points WHERE hod_id = ? AND is_fixed = 1 ORDER BY kra_point_id ASC");
    $fixedKraStmt->bind_param("i", $hodId);
    $fixedKraStmt->execute();
    $fixedKraResult = $fixedKraStmt->get_result();
    
    while ($row = $fixedKraResult->fetch_assoc()) {
        $result['fixed_kra_points'][] = [
            'kra_point_id' => intval($row['kra_point_id']),
            'kra_name' => $row['kra_name'],
            'rating_weight' => floatval($row['rating_weight']),
            'matrix' => $row['matrix'] ?? '',
            'target' => $row['target'] ?? ''
        ];
    }
    $fixedKraStmt->close();
    
    // 2. Fetch hod_kra_self_ratings table data for this specific entry
    $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'comments'");
    $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
    
    $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'achieved'");
    $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
    
    $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'timeline'");
    $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
    
    $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'file_upload'");
    $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
    
    $checkDirectorCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'director_comments'");
    $hasDirectorCommentsColumn = $checkDirectorCommentsColumn->num_rows > 0;
    
    // Build SELECT query
    $selectFields = ["kra_point_id", "self_rating", "director_rating"];
    if ($hasCommentsColumn) {
        $selectFields[] = "comments";
    }
    if ($hasAchievedColumn) {
        $selectFields[] = "achieved";
    }
    if ($hasTimelineColumn) {
        $selectFields[] = "timeline";
    }
    if ($hasFileUploadColumn) {
        $selectFields[] = "file_upload";
    }
    if ($hasDirectorCommentsColumn) {
        $selectFields[] = "director_comments";
    }
    
    $selfRatingStmt = $conn->prepare("SELECT " . implode(", ", $selectFields) . " FROM hod_kra_self_ratings WHERE hod_id = ? AND rating_month = ? AND created_at = ? ORDER BY kra_point_id ASC");
    $selfRatingStmt->bind_param("iss", $hodId, $ratingMonth, $createdAt);
    $selfRatingStmt->execute();
    $selfRatingResult = $selfRatingStmt->get_result();
    
    while ($row = $selfRatingResult->fetch_assoc()) {
        $kraData = [
            'kra_point_id' => intval($row['kra_point_id']),
            'self_rating' => floatval($row['self_rating']),
            'director_rating' => isset($row['director_rating']) ? floatval($row['director_rating']) : null
        ];
        
        if ($hasCommentsColumn) {
            $kraData['comments'] = $row['comments'] ?? '';
        }
        if ($hasAchievedColumn) {
            $kraData['achieved'] = isset($row['achieved']) && $row['achieved'] !== null ? floatval($row['achieved']) : null;
        }
        if ($hasTimelineColumn) {
            $kraData['timeline'] = $row['timeline'] ?? '';
        }
        if ($hasFileUploadColumn) {
            $kraData['file_upload'] = $row['file_upload'] ?? '';
        }
        if ($hasDirectorCommentsColumn) {
            $kraData['director_comments'] = $row['director_comments'] ?? '';
        }
        
        $result['hod_self_ratings'][] = $kraData;
    }
    $selfRatingStmt->close();
    
    // 3. Fetch hod_overall_ratings table data
    $checkOverallTable = $conn->query("SHOW TABLES LIKE 'hod_overall_ratings'");
    if ($checkOverallTable->num_rows > 0) {
        $checkFileUploadColumnOverall = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'file_upload'");
        $hasFileUploadColumnOverall = $checkFileUploadColumnOverall->num_rows > 0;
        
        $checkDirectorFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'director_file_upload'");
        $hasDirectorFileUploadColumn = $checkDirectorFileUploadColumn->num_rows > 0;
        
        $overallFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month", "Director_percentage", "Director_rating"];
        if ($hasFileUploadColumnOverall) {
            $overallFields[] = "file_upload";
        }
        if ($hasDirectorFileUploadColumn) {
            $overallFields[] = "director_file_upload";
        }
        
        // Try multiple query strategies to find the matching row
        $overallRow = null;
        
        // Strategy 1: Try exact created_at match first
        if ($createdAt) {
            error_log("Strategy 1: Trying exact created_at match");
            $exactStmt = $conn->prepare("SELECT " . implode(", ", $overallFields) . " FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ? AND created_at = ? LIMIT 1");
            $exactStmt->bind_param("iss", $hodId, $ratingMonth, $createdAt);
            $exactStmt->execute();
            $exactResult = $exactStmt->get_result();
            if ($exactRow = $exactResult->fetch_assoc()) {
                error_log("Strategy 1: Found row with exact match");
                $overallRow = $exactRow;
            } else {
                error_log("Strategy 1: No exact match found");
            }
            $exactStmt->close();
        }
        
        // Strategy 2: Try date matching if exact match failed
        if (!$overallRow && $createdAt) {
            error_log("Strategy 2: Trying date matching");
            $datePart = substr($createdAt, 0, 10);
            error_log("Date part: " . $datePart);
            $dateStmt = $conn->prepare("SELECT " . implode(", ", $overallFields) . " FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ? AND DATE(created_at) = ? ORDER BY created_at DESC LIMIT 1");
            $dateStmt->bind_param("iss", $hodId, $ratingMonth, $datePart);
            $dateStmt->execute();
            $dateResult = $dateStmt->get_result();
            if ($dateRow = $dateResult->fetch_assoc()) {
                error_log("Strategy 2: Found row with date match");
                $overallRow = $dateRow;
            } else {
                error_log("Strategy 2: No date match found");
            }
            $dateStmt->close();
        }
        
        // Strategy 3: Fallback to latest entry for this rating_month (try with LIKE for rating_month)
        if (!$overallRow) {
            error_log("Strategy 3: Trying fallback - latest entry");
            // Try exact match first
            $fallbackStmt = $conn->prepare("SELECT " . implode(", ", $overallFields) . " FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ? ORDER BY created_at DESC LIMIT 1");
            $fallbackStmt->bind_param("is", $hodId, $ratingMonth);
            $fallbackStmt->execute();
            $fallbackResult = $fallbackStmt->get_result();
            if ($fallbackRow = $fallbackResult->fetch_assoc()) {
                error_log("Strategy 3: Found row with rating_month match");
                $overallRow = $fallbackRow;
            } else {
                error_log("Strategy 3: No rating_month match, trying LIKE");
                // Try LIKE match for rating_month (in case format differs)
                $likeStmt = $conn->prepare("SELECT " . implode(", ", $overallFields) . " FROM hod_overall_ratings WHERE user_id = ? AND rating_month LIKE ? ORDER BY created_at DESC LIMIT 1");
                $likePattern = $ratingMonth . '%';
                $likeStmt->bind_param("is", $hodId, $likePattern);
                $likeStmt->execute();
                $likeResult = $likeStmt->get_result();
                if ($likeRow = $likeResult->fetch_assoc()) {
                    error_log("Strategy 3: Found row with LIKE match");
                    $overallRow = $likeRow;
                } else {
                    error_log("Strategy 3: No LIKE match found either");
                    // Final fallback: Just get latest entry for this user_id (ignore rating_month)
                    error_log("Strategy 4: Trying final fallback - latest entry for user_id only");
                    $finalStmt = $conn->prepare("SELECT " . implode(", ", $overallFields) . " FROM hod_overall_ratings WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
                    $finalStmt->bind_param("i", $hodId);
                    $finalStmt->execute();
                    $finalResult = $finalStmt->get_result();
                    if ($finalRow = $finalResult->fetch_assoc()) {
                        error_log("Strategy 4: Found row (latest for user_id)");
                        $overallRow = $finalRow;
                    } else {
                        error_log("Strategy 4: No row found even with user_id only");
                    }
                    $finalStmt->close();
                }
                $likeStmt->close();
            }
            $fallbackStmt->close();
        }
        
        if ($overallRow) {
            error_log("Found overall_rating row: " . json_encode($overallRow));
            
            // Handle self_percentage - allow 0 values, only exclude null/empty
            $selfPercentage = null;
            if (isset($overallRow['self_percentage']) && $overallRow['self_percentage'] !== '' && $overallRow['self_percentage'] !== null) {
                $selfPercentage = floatval($overallRow['self_percentage']);
                error_log("self_percentage value: " . $selfPercentage);
            } else {
                error_log("self_percentage is null/empty");
            }
            
            // Handle Director_percentage - allow 0 values, only exclude null/empty
            $directorPercentage = null;
            if (isset($overallRow['Director_percentage']) && $overallRow['Director_percentage'] !== '' && $overallRow['Director_percentage'] !== null) {
                $directorPercentage = floatval($overallRow['Director_percentage']);
            }
            
            // Handle star_rating - allow 0 values
            $starRating = null;
            if (isset($overallRow['star_rating']) && $overallRow['star_rating'] !== '' && $overallRow['star_rating'] !== null) {
                $starRating = floatval($overallRow['star_rating']);
            }
            
            // Handle Director_rating - allow 0 values
            $directorRating = null;
            if (isset($overallRow['Director_rating']) && $overallRow['Director_rating'] !== '' && $overallRow['Director_rating'] !== null) {
                $directorRating = floatval($overallRow['Director_rating']);
            }
            
            $result['overall_rating'] = [
                'user_id' => intval($overallRow['user_id']),
                'user_name' => $overallRow['user_name'],
                'self_percentage' => $selfPercentage,
                'star_rating' => $starRating,
                'rating_date' => $overallRow['rating_date'] ?? null,
                'rating_month' => $overallRow['rating_month'] ?? null,
                'Director_percentage' => $directorPercentage,
                'Director_rating' => $directorRating
            ];
            
            if ($hasFileUploadColumnOverall) {
                $result['overall_rating']['file_upload'] = $overallRow['file_upload'] ?? '';
            }
            if ($hasDirectorFileUploadColumn) {
                $result['overall_rating']['director_file_upload'] = $overallRow['director_file_upload'] ?? '';
            }
        } else {
            // Return empty object if no data found, so frontend can still show the section
            $result['overall_rating'] = [];
        }
    } else {
        // Table doesn't exist, return empty object
        $result['overall_rating'] = [];
    }
    
    echo json_encode($result);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>

