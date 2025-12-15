<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

    // Get HOD ID from parameter (for Director) or session (for HOD)
    $hodId = $_GET['hod_id'] ?? $_SESSION['user_id'];
    
    // Check if this is an edit request (has rating_month and created_at)
    $isEditMode = isset($_GET['rating_month']) && isset($_GET['created_at']);
    $ratingMonth = $_GET['rating_month'] ?? null;
    $createdAt = $_GET['created_at'] ?? null;

    // Check if table exists
    $checkTable = $conn->query("SHOW TABLES LIKE 'fixed_kra_points'");
    if ($checkTable->num_rows == 0) {
        // Table doesn't exist, return empty array
        echo json_encode([
            'success' => true,
            'tasks' => []
        ]);
        exit;
    }

    // Get fixed KRA points for this HOD (including matrix and target)
    $stmt = $conn->prepare("SELECT kra_point_id, kra_name, rating_weight, matrix, target FROM fixed_kra_points WHERE hod_id = ? AND is_fixed = 1 ORDER BY kra_point_id ASC");
    $stmt->bind_param("i", $hodId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $tasks = [];
    
    // Fetch existing self-ratings, comments, achieved, timeline, director_rating, and director_comments
    // If edit mode, fetch for specific entry; otherwise fetch latest for each KRA point
    $selfRatingsMap = [];
    $commentsMap = [];
    $achievedMap = [];
    $timelineMap = [];
    $directorRatingsMap = [];
    $directorCommentsMap = [];
    
    // Check if hod_kra_self_ratings table exists
    $checkSelfRatingTable = $conn->query("SHOW TABLES LIKE 'hod_kra_self_ratings'");
    if ($checkSelfRatingTable->num_rows > 0) {
        // Check if columns exist
        $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'comments'");
        $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
        
        $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'achieved'");
        $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
        
        $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'timeline'");
        $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
        
        // Check if director_rating column exists
        $checkDirectorRatingColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'director_rating'");
        $hasDirectorRatingColumn = $checkDirectorRatingColumn->num_rows > 0;
        
        // Check if director_comments column exists
        $checkDirectorCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'director_comments'");
        $hasDirectorCommentsColumn = $checkDirectorCommentsColumn->num_rows > 0;
        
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
        if ($hasDirectorRatingColumn) {
            $selectFields[] = "director_rating";
        }
        if ($hasDirectorCommentsColumn) {
            $selectFields[] = "director_comments";
        }
        
        if ($isEditMode && $ratingMonth && $createdAt) {
            // Edit mode: Fetch for specific entry
            $selectQuery = "SELECT " . implode(", ", $selectFields) . " FROM hod_kra_self_ratings WHERE hod_id = ? AND rating_month = ? AND created_at = ?";
            $selfRatingStmt = $conn->prepare($selectQuery);
            $selfRatingStmt->bind_param("iss", $hodId, $ratingMonth, $createdAt);
        } else {
            // Director view mode: Fetch latest entry for each KRA point
            $selectQuery = "SELECT " . implode(", ", $selectFields) . " FROM hod_kra_self_ratings WHERE hod_id = ? AND kra_point_id = ? ORDER BY created_at DESC LIMIT 1";
            $selfRatingStmt = $conn->prepare($selectQuery);
        }
        
        if ($isEditMode && $ratingMonth && $createdAt) {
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
                if ($hasDirectorRatingColumn && isset($selfRow['director_rating']) && $selfRow['director_rating'] !== null) {
                    $directorRatingsMap[$kraPointId] = floatval($selfRow['director_rating']);
                }
                if ($hasDirectorCommentsColumn && isset($selfRow['director_comments']) && $selfRow['director_comments'] !== '') {
                    $directorCommentsMap[$kraPointId] = $selfRow['director_comments'];
                }
            }
            
            $selfRatingStmt->close();
        } else {
            // Fetch latest for each KRA point (for Director view)
            for ($kraPointId = 1; $kraPointId <= 10; $kraPointId++) {
                $selfRatingStmt->bind_param("ii", $hodId, $kraPointId);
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
                    if ($hasDirectorRatingColumn && isset($selfRow['director_rating']) && $selfRow['director_rating'] !== null) {
                        $directorRatingsMap[$kraPointId] = floatval($selfRow['director_rating']);
                    }
                    if ($hasDirectorCommentsColumn && isset($selfRow['director_comments']) && $selfRow['director_comments'] !== '') {
                        $directorCommentsMap[$kraPointId] = $selfRow['director_comments'];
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
        
        // Use existing comment (for edit mode only)
        $comment = '';
        if ($isEditMode && isset($commentsMap[$kraPointId])) {
            $comment = $commentsMap[$kraPointId];
        }
        
        // Use existing achieved (for edit mode or Director view)
        $achieved = '';
        if (isset($achievedMap[$kraPointId])) {
            $achieved = $achievedMap[$kraPointId];
        }
        
        // Use existing timeline (for edit mode or Director view)
        $timeline = '';
        if (isset($timelineMap[$kraPointId])) {
            $timeline = $timelineMap[$kraPointId];
        }
        
        // Use existing director rating (for edit mode)
        $directorRating = '';
        if (isset($directorRatingsMap[$kraPointId])) {
            $directorRating = $directorRatingsMap[$kraPointId];
        }
        
        // Use existing director comment (for edit mode)
        $directorComment = '';
        if (isset($directorCommentsMap[$kraPointId])) {
            $directorComment = $directorCommentsMap[$kraPointId];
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
            'directorRating' => $directorRating,
            'directorComment' => $directorComment
        ];
    }
    
    $stmt->close();
    
    // Fetch overall rating data from hod_overall_ratings table (for edit mode)
    $overallRatingData = null;
    if ($isEditMode && $ratingMonth) {
        $checkOverallTable = $conn->query("SHOW TABLES LIKE 'hod_overall_ratings'");
        if ($checkOverallTable->num_rows > 0) {
            // Get HOD ID from session
            $hodIdForOverall = $_SESSION['user_id'];
            
            // Normalize rating_month to YYYY-MM format (first 7 characters)
            $normalizedRatingMonth = substr($ratingMonth, 0, 7);
            
            // Check if created_at column exists for ORDER BY
            $checkCreatedAtColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'created_at'");
            $hasCreatedAtColumn = $checkCreatedAtColumn->num_rows > 0;
            $orderByClause = $hasCreatedAtColumn ? "ORDER BY created_at DESC" : "";
            
            // Try multiple query strategies to find the record
            // Strategy 1: Exact match with normalized month
            $query1 = "SELECT self_percentage, star_rating, file_upload FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ?";
            if ($hasCreatedAtColumn) {
                $query1 .= " ORDER BY created_at DESC";
            }
            $query1 .= " LIMIT 1";
            
            $overallStmt = $conn->prepare($query1);
            $overallStmt->bind_param("is", $hodIdForOverall, $normalizedRatingMonth);
            $overallStmt->execute();
            $overallResult = $overallStmt->get_result();
            
            if ($overallRow = $overallResult->fetch_assoc()) {
                $overallRatingData = [
                    'self_percentage' => $overallRow['self_percentage'] ?? null,
                    'star_rating' => $overallRow['star_rating'] ?? null,
                    'file_upload' => $overallRow['file_upload'] ?? null
                ];
            } else {
                // Strategy 2: LIKE match (in case format is different, e.g., "2025-11-15")
                $overallStmt->close();
                $likePattern = $normalizedRatingMonth . '%';
                $query2 = "SELECT self_percentage, star_rating, file_upload FROM hod_overall_ratings WHERE user_id = ? AND rating_month LIKE ?";
                if ($hasCreatedAtColumn) {
                    $query2 .= " ORDER BY created_at DESC";
                }
                $query2 .= " LIMIT 1";
                
                $overallStmt = $conn->prepare($query2);
                $overallStmt->bind_param("is", $hodIdForOverall, $likePattern);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRatingData = [
                        'self_percentage' => $overallRow['self_percentage'] ?? null,
                        'star_rating' => $overallRow['star_rating'] ?? null,
                        'file_upload' => $overallRow['file_upload'] ?? null
                    ];
                } else {
                    // Strategy 3: Get latest entry for this user (fallback)
                    $overallStmt->close();
                    $query3 = "SELECT self_percentage, star_rating, file_upload FROM hod_overall_ratings WHERE user_id = ?";
                    if ($hasCreatedAtColumn) {
                        $query3 .= " ORDER BY created_at DESC";
                    }
                    $query3 .= " LIMIT 1";
                    
                    $overallStmt = $conn->prepare($query3);
                    $overallStmt->bind_param("i", $hodIdForOverall);
                    $overallStmt->execute();
                    $overallResult = $overallStmt->get_result();
                    
                    if ($overallRow = $overallResult->fetch_assoc()) {
                        $overallRatingData = [
                            'self_percentage' => $overallRow['self_percentage'] ?? null,
                            'star_rating' => $overallRow['star_rating'] ?? null,
                            'file_upload' => $overallRow['file_upload'] ?? null
                        ];
                    }
                }
            }
            
            $overallStmt->close();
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

