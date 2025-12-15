<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

    // Get Head ID from parameter (for Director) or session (for Head)
    $headId = $_GET['head_id'] ?? $_SESSION['user_id'];
    
    // Check if this is an edit request (has rating_month and created_at)
    $isEditMode = isset($_GET['rating_month']) && isset($_GET['created_at']);
    $ratingMonth = $_GET['rating_month'] ?? null;
    $createdAt = $_GET['created_at'] ?? null;

    // Check if table exists
    $checkTable = $conn->query("SHOW TABLES LIKE 'head_fixed_kra_points'");
    if ($checkTable->num_rows == 0) {
        // Table doesn't exist, return empty array
        echo json_encode([
            'success' => true,
            'tasks' => []
        ]);
        exit;
    }

    // Get fixed KRA points for this Head (including matrix and target)
    $stmt = $conn->prepare("SELECT kra_point_id, kra_name, rating_weight, matrix, target FROM head_fixed_kra_points WHERE head_id = ? AND is_fixed = 1 ORDER BY kra_point_id ASC");
    $stmt->bind_param("i", $headId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $tasks = [];
    
    // Fetch existing self-ratings, comments, achieved, timeline, hod_rating, and hod_comments
    // If edit mode, fetch for specific entry; otherwise fetch latest for each KRA point
    $selfRatingsMap = [];
    $commentsMap = [];
    $achievedMap = [];
    $timelineMap = [];
    $hodRatingsMap = [];
    $hodCommentsMap = [];
    
    // Check if head_kra_self_ratings table exists
    $checkSelfRatingTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
    if ($checkSelfRatingTable->num_rows > 0) {
        // Check if columns exist
        $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'comments'");
        $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
        
        $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'achieved'");
        $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
        
        $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'timeline'");
        $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
        
        // Check if hod_rating column exists
        $checkHodRatingColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_rating'");
        $hasHodRatingColumn = $checkHodRatingColumn->num_rows > 0;
        
        // Check if hod_comments column exists
        $checkHodCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_comments'");
        $hasHodCommentsColumn = $checkHodCommentsColumn->num_rows > 0;
        
        // Build SELECT query based on available columns
        $selectFields = ["kra_point_id", "self_rating"];
        if ($hasCommentsColumn) {
            $selectFields[] = "comments";
        }
        if ($hasAchievedColumn) {
            $selectFields[] = "achieved";
        }
        if ($hasTimelineColumn) {
            $selectFields[] = "timeline";
        }
        if ($hasHodRatingColumn) {
            $selectFields[] = "hod_rating";
        }
        if ($hasHodCommentsColumn) {
            $selectFields[] = "hod_comments";
        }
        
        // If ratingMonth and createdAt are provided (for edit mode or HOD submission), fetch specific entry
        if ($ratingMonth && $createdAt) {
            // Edit mode or HOD submission: Fetch for specific entry
            $selectQuery = "SELECT " . implode(", ", $selectFields) . " FROM head_kra_self_ratings WHERE head_id = ? AND rating_month = ? AND created_at = ?";
            $selfRatingStmt = $conn->prepare($selectQuery);
            $selfRatingStmt->bind_param("iss", $headId, $ratingMonth, $createdAt);
        } else {
            // Latest entry mode: Fetch latest entry for each KRA point
            $selectQuery = "SELECT " . implode(", ", $selectFields) . " FROM head_kra_self_ratings WHERE head_id = ? AND kra_point_id = ? ORDER BY created_at DESC LIMIT 1";
            $selfRatingStmt = $conn->prepare($selectQuery);
        }
        
        if ($ratingMonth && $createdAt) {
            $selfRatingStmt->execute();
            $selfRatingResult = $selfRatingStmt->get_result();
            
            while ($selfRow = $selfRatingResult->fetch_assoc()) {
                $kraPointId = intval($selfRow['kra_point_id']);
                $selfRatingsMap[$kraPointId] = floatval($selfRow['self_rating']);
                if ($hasCommentsColumn && isset($selfRow['comments'])) {
                    $commentsMap[$kraPointId] = $selfRow['comments'];
                }
                if ($hasAchievedColumn && isset($selfRow['achieved']) && $selfRow['achieved'] !== null) {
                    $achievedMap[$kraPointId] = floatval($selfRow['achieved']);
                }
                if ($hasTimelineColumn && isset($selfRow['timeline']) && $selfRow['timeline'] !== '') {
                    $timelineMap[$kraPointId] = $selfRow['timeline'];
                }
                if ($hasHodRatingColumn && isset($selfRow['hod_rating']) && $selfRow['hod_rating'] !== null) {
                    $hodRatingsMap[$kraPointId] = floatval($selfRow['hod_rating']);
                }
                if ($hasHodCommentsColumn && isset($selfRow['hod_comments']) && $selfRow['hod_comments'] !== '') {
                    $hodCommentsMap[$kraPointId] = $selfRow['hod_comments'];
                }
            }
            
            $selfRatingStmt->close();
        } else {
            // Fetch latest for each KRA point (for HOD view)
            for ($kraPointId = 1; $kraPointId <= 10; $kraPointId++) {
                $selfRatingStmt->bind_param("ii", $headId, $kraPointId);
                $selfRatingStmt->execute();
                $selfRatingResult = $selfRatingStmt->get_result();
                
                if ($selfRow = $selfRatingResult->fetch_assoc()) {
                    $selfRatingsMap[$kraPointId] = floatval($selfRow['self_rating']);
                    if ($hasCommentsColumn && isset($selfRow['comments'])) {
                        $commentsMap[$kraPointId] = $selfRow['comments'];
                    }
                    if ($hasAchievedColumn && isset($selfRow['achieved']) && $selfRow['achieved'] !== null) {
                        $achievedMap[$kraPointId] = floatval($selfRow['achieved']);
                    }
                    if ($hasTimelineColumn && isset($selfRow['timeline']) && $selfRow['timeline'] !== '') {
                        $timelineMap[$kraPointId] = $selfRow['timeline'];
                    }
                    if ($hasHodRatingColumn && isset($selfRow['hod_rating']) && $selfRow['hod_rating'] !== null) {
                        $hodRatingsMap[$kraPointId] = floatval($selfRow['hod_rating']);
                    }
                    if ($hasHodCommentsColumn && isset($selfRow['hod_comments']) && $selfRow['hod_comments'] !== '') {
                        $hodCommentsMap[$kraPointId] = $selfRow['hod_comments'];
                    }
                }
            }
            
            $selfRatingStmt->close();
        }
    }
    
    while ($row = $result->fetch_assoc()) {
        $kraPointId = intval($row['kra_point_id']);
        
        // Use existing self-rating (for edit mode or Director view)
        $selfRating = '';
        if (isset($selfRatingsMap[$kraPointId])) {
            $selfRating = $selfRatingsMap[$kraPointId];
        }
        
        // Use existing comment (for edit mode - Head's comment)
        $comment = '';
        if ($isEditMode && isset($commentsMap[$kraPointId])) {
            $comment = $commentsMap[$kraPointId];
        }
        
        // Use existing achieved (for edit mode - should always be returned if exists)
        $achieved = '';
        if (isset($achievedMap[$kraPointId])) {
            $achieved = $achievedMap[$kraPointId];
        }
        
        // Use existing timeline (for edit mode - should always be returned if exists)
        $timeline = '';
        if (isset($timelineMap[$kraPointId])) {
            $timeline = $timelineMap[$kraPointId];
        }
        
        // Use existing HOD rating (for edit mode - to show HOD's rating if exists)
        $hodRating = '';
        if (isset($hodRatingsMap[$kraPointId])) {
            $hodRating = $hodRatingsMap[$kraPointId];
        }
        
        // Use existing HOD comment (for edit mode - to show HOD's comment if exists)
        $hodComment = '';
        if (isset($hodCommentsMap[$kraPointId])) {
            $hodComment = $hodCommentsMap[$kraPointId];
        }
        
        $tasks[] = [
            'taskId' => $kraPointId,
            'taskTitle' => $row['kra_name'],
            'weight' => floatval($row['rating_weight']),
            'matrix' => $row['matrix'] ?? '',
            'target' => $row['target'] ?? '',
            'selfRating' => $selfRating,
            'comment' => $comment,
            'achieved' => $achieved,
            'timeline' => $timeline,
            'hodRating' => $hodRating,
            'hodComment' => $hodComment
        ];
    }
    
    $stmt->close();
    
    // Fetch overall rating data from head_overall_ratings table (for edit mode)
    $overallRatingData = null;
    if ($isEditMode && $ratingMonth) {
        $checkOverallTable = $conn->query("SHOW TABLES LIKE 'head_overall_ratings'");
        if ($checkOverallTable->num_rows > 0) {
            // Use the headId parameter (passed from frontend) for fetching overall rating
            $headIdForOverall = $headId;
            
            // Normalize rating_month - try both YYYY-MM and YYYY formats
            $normalizedRatingMonth = substr($ratingMonth, 0, 7); // YYYY-MM format
            $normalizedRatingYear = substr($ratingMonth, 0, 4); // YYYY format only
            
            // Check if created_at column exists
            $checkCreatedAtColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'created_at'");
            $hasCreatedAtColumn = $checkCreatedAtColumn->num_rows > 0;
            
            // First, try to get the exact created_at from head_kra_self_ratings to match with head_overall_ratings
            $exactCreatedAt = null;
            if ($createdAt && $hasCreatedAtColumn) {
                // Get the exact created_at from head_kra_self_ratings for this entry
                $getCreatedAtStmt = $conn->prepare("SELECT created_at FROM head_kra_self_ratings WHERE head_id = ? AND rating_month = ? AND created_at = ? LIMIT 1");
                $getCreatedAtStmt->bind_param("iss", $headId, $ratingMonth, $createdAt);
                $getCreatedAtStmt->execute();
                $getCreatedAtResult = $getCreatedAtStmt->get_result();
                if ($createdAtRow = $getCreatedAtResult->fetch_assoc()) {
                    $exactCreatedAt = $createdAtRow['created_at'];
                }
                $getCreatedAtStmt->close();
            }
            
            // Try multiple query strategies to find the EXACT record
            // Strategy 1: Exact datetime match with created_at (most precise)
            if ($hasCreatedAtColumn && ($exactCreatedAt || $createdAt)) {
                $createdAtToMatch = $exactCreatedAt ? $exactCreatedAt : $createdAt;
                
                // Try exact datetime match first
                $query1 = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload FROM head_overall_ratings WHERE user_id = ? AND created_at = ? LIMIT 1";
                $overallStmt = $conn->prepare($query1);
                $overallStmt->bind_param("is", $headIdForOverall, $createdAtToMatch);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRatingData = [
                        'self_percentage' => $overallRow['self_percentage'] ?? null,
                        'star_rating' => $overallRow['star_rating'] ?? null,
                        'file_upload' => $overallRow['file_upload'] ?? null,
                        'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                        'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                        'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                    ];
                    $overallStmt->close();
                } else {
                    // Try to find closest created_at match (by time difference)
                    $overallStmt->close();
                    $query1b = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload, created_at FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC LIMIT 1";
                    $overallStmt = $conn->prepare($query1b);
                    $overallStmt->bind_param("iss", $headIdForOverall, $normalizedRatingMonth, $createdAtToMatch);
                    $overallStmt->execute();
                    $overallResult = $overallStmt->get_result();
                    
                    if ($overallRow = $overallResult->fetch_assoc()) {
                        $overallRatingData = [
                            'self_percentage' => $overallRow['self_percentage'] ?? null,
                            'star_rating' => $overallRow['star_rating'] ?? null,
                            'file_upload' => $overallRow['file_upload'] ?? null,
                            'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                            'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                            'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                        ];
                        $overallStmt->close();
                    } else {
                        // Try with YYYY format
                        $overallStmt->close();
                        $query1c = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload, created_at FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC LIMIT 1";
                        $overallStmt = $conn->prepare($query1c);
                        $overallStmt->bind_param("iss", $headIdForOverall, $normalizedRatingYear, $createdAtToMatch);
                        $overallStmt->execute();
                        $overallResult = $overallStmt->get_result();
                        
                        if ($overallRow = $overallResult->fetch_assoc()) {
                            $overallRatingData = [
                                'self_percentage' => $overallRow['self_percentage'] ?? null,
                                'star_rating' => $overallRow['star_rating'] ?? null,
                                'file_upload' => $overallRow['file_upload'] ?? null,
                                'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                                'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                                'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                            ];
                        }
                        $overallStmt->close();
                    }
                }
            }
            
            // Strategy 2: If Strategy 1 didn't work, try to find closest created_at match
            if (!$overallRatingData && $hasCreatedAtColumn && ($exactCreatedAt || $createdAt)) {
                $createdAtToMatch = $exactCreatedAt ? $exactCreatedAt : $createdAt;
                
                // Find the closest created_at match (within 5 minutes) for same rating_month
                // Try with YYYY-MM format first
                $query2 = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload, created_at FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? AND created_at BETWEEN DATE_SUB(?, INTERVAL 5 MINUTE) AND DATE_ADD(?, INTERVAL 5 MINUTE) ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC LIMIT 1";
                $overallStmt = $conn->prepare($query2);
                $overallStmt->bind_param("issss", $headIdForOverall, $normalizedRatingMonth, $createdAtToMatch, $createdAtToMatch, $createdAtToMatch);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRatingData = [
                        'self_percentage' => $overallRow['self_percentage'] ?? null,
                        'star_rating' => $overallRow['star_rating'] ?? null,
                        'file_upload' => $overallRow['file_upload'] ?? null,
                        'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                        'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                        'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                    ];
                    $overallStmt->close();
                } else {
                    // Try with YYYY format only
                    $overallStmt->close();
                    $query2b = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload, created_at FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? AND created_at BETWEEN DATE_SUB(?, INTERVAL 5 MINUTE) AND DATE_ADD(?, INTERVAL 5 MINUTE) ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC LIMIT 1";
                    $overallStmt = $conn->prepare($query2b);
                    $overallStmt->bind_param("issss", $headIdForOverall, $normalizedRatingYear, $createdAtToMatch, $createdAtToMatch, $createdAtToMatch);
                    $overallStmt->execute();
                    $overallResult = $overallStmt->get_result();
                    
                    if ($overallRow = $overallResult->fetch_assoc()) {
                        $overallRatingData = [
                            'self_percentage' => $overallRow['self_percentage'] ?? null,
                            'star_rating' => $overallRow['star_rating'] ?? null,
                            'file_upload' => $overallRow['file_upload'] ?? null,
                            'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                            'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                            'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                        ];
                    }
                    $overallStmt->close();
                }
            }
            
            // Strategy 3: Fallback - match by rating_month only with closest created_at date
            if (!$overallRatingData && $hasCreatedAtColumn && ($exactCreatedAt || $createdAt)) {
                $createdAtToMatch = $exactCreatedAt ? $exactCreatedAt : $createdAt;
                $targetDate = date('Y-m-d', strtotime($createdAtToMatch));
                
                // Try with YYYY-MM format - find closest match by time
                $query3 = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload, created_at FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? AND DATE(created_at) = ? ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC LIMIT 1";
                $overallStmt = $conn->prepare($query3);
                $overallStmt->bind_param("isss", $headIdForOverall, $normalizedRatingMonth, $targetDate, $createdAtToMatch);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRatingData = [
                        'self_percentage' => $overallRow['self_percentage'] ?? null,
                        'star_rating' => $overallRow['star_rating'] ?? null,
                        'file_upload' => $overallRow['file_upload'] ?? null,
                        'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                        'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                        'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                    ];
                    $overallStmt->close();
                } else {
                    // Try with YYYY format only - find closest match by time
                    $overallStmt->close();
                    $query3b = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload, created_at FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? AND DATE(created_at) = ? ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC LIMIT 1";
                    $overallStmt = $conn->prepare($query3b);
                    $overallStmt->bind_param("isss", $headIdForOverall, $normalizedRatingYear, $targetDate, $createdAtToMatch);
                    $overallStmt->execute();
                    $overallResult = $overallStmt->get_result();
                    
                    if ($overallRow = $overallResult->fetch_assoc()) {
                        $overallRatingData = [
                            'self_percentage' => $overallRow['self_percentage'] ?? null,
                            'star_rating' => $overallRow['star_rating'] ?? null,
                            'file_upload' => $overallRow['file_upload'] ?? null,
                            'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                            'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                            'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                        ];
                    }
                    $overallStmt->close();
                }
            }
            
            // Strategy 4: Final fallback - LIKE match (only if all above strategies failed)
            if (!$overallRatingData) {
                $likePattern = $normalizedRatingMonth . '%';
                $query4 = "SELECT self_percentage, star_rating, file_upload, HOD_percentage, HOD_rating, hod_file_upload FROM head_overall_ratings WHERE user_id = ? AND rating_month LIKE ?";
                if ($hasCreatedAtColumn) {
                    $query4 .= " ORDER BY created_at DESC";
                }
                $query4 .= " LIMIT 1";
                
                $overallStmt = $conn->prepare($query4);
                $overallStmt->bind_param("is", $headIdForOverall, $likePattern);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRatingData = [
                        'self_percentage' => $overallRow['self_percentage'] ?? null,
                        'star_rating' => $overallRow['star_rating'] ?? null,
                        'file_upload' => $overallRow['file_upload'] ?? null,
                        'HOD_percentage' => $overallRow['HOD_percentage'] ?? null,
                        'HOD_rating' => $overallRow['HOD_rating'] ?? null,
                        'hod_file_upload' => $overallRow['hod_file_upload'] ?? null
                    ];
                }
                $overallStmt->close();
            }
        }
    }
    
    $response = [
        'success' => true,
        'tasks' => $tasks
    ];
    
    // Include overall rating data (even if null for debugging)
    $response['overall_rating'] = $overallRatingData;
    
    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'tasks' => []
    ]);
}

$conn->close();
?>


