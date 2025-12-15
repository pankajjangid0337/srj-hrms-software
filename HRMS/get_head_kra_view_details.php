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
    $headId = $_GET['head_id'] ?? $_SESSION['user_id'];
    $ratingMonth = $_GET['rating_month'] ?? null;
    $createdAt = $_GET['created_at'] ?? null;

    if (!$ratingMonth || !$createdAt) {
        throw new Exception('Rating month and created_at are required');
    }

    // Normalize ratingMonth to YYYY-MM format
    $ratingMonth = substr($ratingMonth, 0, 7);

    // Normalize createdAt to MySQL datetime format
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
        $createdAt = date('Y-m-d H:i:s', strtotime($createdAt));
        if ($createdAt === '1970-01-01 00:00:00') {
            // Try to extract from timestamp format if it's a number
            if (is_numeric($createdAt)) {
                $createdAt = date('Y-m-d H:i:s', $createdAt);
            }
        }
    }

    $response = [
        'success' => true,
        'head_id' => $headId,
        'rating_month' => $ratingMonth,
        'created_at' => $createdAt
    ];

    // 1. Fetch fixed KRA points from head_fixed_kra_points
    $fixedKraPoints = [];
    $checkFixedTable = $conn->query("SHOW TABLES LIKE 'head_fixed_kra_points'");
    if ($checkFixedTable->num_rows > 0) {
        $fixedStmt = $conn->prepare("SELECT kra_point_id, kra_name, rating_weight, matrix, target FROM head_fixed_kra_points WHERE head_id = ? AND is_fixed = 1 ORDER BY kra_point_id ASC");
        $fixedStmt->bind_param("i", $headId);
        $fixedStmt->execute();
        $fixedResult = $fixedStmt->get_result();
        
        while ($row = $fixedResult->fetch_assoc()) {
            $fixedKraPoints[intval($row['kra_point_id'])] = [
                'kra_point_id' => intval($row['kra_point_id']),
                'kra_name' => $row['kra_name'],
                'rating_weight' => floatval($row['rating_weight']),
                'matrix' => $row['matrix'] ?? '',
                'target' => $row['target'] ?? ''
            ];
        }
        $fixedStmt->close();
    }
    $response['fixed_kra_points'] = $fixedKraPoints;

    // 2. Fetch individual KRA ratings from head_kra_self_ratings
    $kraRatings = [];
    $checkSelfRatingTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
    if ($checkSelfRatingTable->num_rows > 0) {
        // Check which columns exist
        $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'comments'");
        $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
        
        $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'achieved'");
        $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
        
        $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'timeline'");
        $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
        
        $checkHodRatingColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_rating'");
        $hasHodRatingColumn = $checkHodRatingColumn->num_rows > 0;
        
        $checkHodCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_comments'");
        $hasHodCommentsColumn = $checkHodCommentsColumn->num_rows > 0;
        
        // Build SELECT query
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
        
        // Fetch for specific entry (rating_month and created_at)
        $selectQuery = "SELECT " . implode(", ", $selectFields) . " FROM head_kra_self_ratings WHERE head_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = ? ORDER BY kra_point_id ASC";
        $ratingStmt = $conn->prepare($selectQuery);
        $ratingStmt->bind_param("iss", $headId, $ratingMonth, $createdAt);
        $ratingStmt->execute();
        $ratingResult = $ratingStmt->get_result();
        
        while ($row = $ratingResult->fetch_assoc()) {
            $kraPointId = intval($row['kra_point_id']);
            $kraRatings[$kraPointId] = [
                'kra_point_id' => $kraPointId,
                'self_rating' => floatval($row['self_rating']),
                'comments' => ($hasCommentsColumn && isset($row['comments'])) ? $row['comments'] : null,
                'achieved' => ($hasAchievedColumn && isset($row['achieved']) && $row['achieved'] !== null) ? floatval($row['achieved']) : null,
                'timeline' => ($hasTimelineColumn && isset($row['timeline']) && $row['timeline'] !== '') ? $row['timeline'] : null,
                'hod_rating' => ($hasHodRatingColumn && isset($row['hod_rating']) && $row['hod_rating'] !== null) ? floatval($row['hod_rating']) : null,
                'hod_comments' => ($hasHodCommentsColumn && isset($row['hod_comments']) && $row['hod_comments'] !== '') ? $row['hod_comments'] : null
            ];
        }
        $ratingStmt->close();
    }
    $response['kra_ratings'] = $kraRatings;

    // 3. Fetch overall rating from head_overall_ratings
    $overallRating = null;
    $checkOverallTable = $conn->query("SHOW TABLES LIKE 'head_overall_ratings'");
    if ($checkOverallTable->num_rows > 0) {
        // Check which columns exist
        $checkHodPercentageColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'HOD_percentage'");
        $hasHodPercentageColumn = $checkHodPercentageColumn->num_rows > 0;
        
        $checkHodRatingColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'HOD_rating'");
        $hasHodRatingColumn = $checkHodRatingColumn->num_rows > 0;
        
        $checkHodFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'hod_file_upload'");
        $hasHodFileUploadColumn = $checkHodFileUploadColumn->num_rows > 0;
        
        $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'file_upload'");
        $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
        
        $checkRatedByColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'rated_by'");
        $hasRatedByColumn = $checkRatedByColumn->num_rows > 0;
        
        $checkRatedByNameColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'rated_by_name'");
        $hasRatedByNameColumn = $checkRatedByNameColumn->num_rows > 0;
        
        // Build SELECT query
        $selectFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month"];
        if ($hasHodPercentageColumn) {
            $selectFields[] = "HOD_percentage";
        }
        if ($hasHodRatingColumn) {
            $selectFields[] = "HOD_rating";
        }
        if ($hasHodFileUploadColumn) {
            $selectFields[] = "hod_file_upload";
        }
        if ($hasFileUploadColumn) {
            $selectFields[] = "file_upload";
        }
        if ($hasRatedByColumn) {
            $selectFields[] = "rated_by";
        }
        if ($hasRatedByNameColumn) {
            $selectFields[] = "rated_by_name";
        }
        
        // Helper function to build overall rating array
        $buildOverallRatingArray = function($row) use ($hasHodPercentageColumn, $hasHodRatingColumn, $hasHodFileUploadColumn, $hasFileUploadColumn, $hasRatedByColumn, $hasRatedByNameColumn) {
            return [
                'user_id' => $row['user_id'],
                'user_name' => $row['user_name'],
                'self_percentage' => ($row['self_percentage'] !== null && $row['self_percentage'] !== '') ? floatval($row['self_percentage']) : null,
                'star_rating' => ($row['star_rating'] !== null && $row['star_rating'] !== '') ? floatval($row['star_rating']) : null,
                'rating_date' => $row['rating_date'],
                'rating_month' => $row['rating_month'],
                'HOD_percentage' => ($hasHodPercentageColumn && isset($row['HOD_percentage']) && $row['HOD_percentage'] !== null && $row['HOD_percentage'] !== '') ? floatval($row['HOD_percentage']) : null,
                'HOD_rating' => ($hasHodRatingColumn && isset($row['HOD_rating']) && $row['HOD_rating'] !== null && $row['HOD_rating'] !== '') ? floatval($row['HOD_rating']) : null,
                'hod_file_upload' => ($hasHodFileUploadColumn && isset($row['hod_file_upload']) && $row['hod_file_upload'] !== null && $row['hod_file_upload'] !== '') ? $row['hod_file_upload'] : null,
                'file_upload' => ($hasFileUploadColumn && isset($row['file_upload']) && $row['file_upload'] !== null && $row['file_upload'] !== '') ? $row['file_upload'] : null,
                'rated_by' => ($hasRatedByColumn && isset($row['rated_by'])) ? $row['rated_by'] : null,
                'rated_by_name' => ($hasRatedByNameColumn && isset($row['rated_by_name'])) ? $row['rated_by_name'] : null
            ];
        };
        
        // Try multiple query strategies to find the record - CRITICAL: Match by created_at first
        $overallStmt = null;
        
        // Strategy 1: Exact match with created_at (MOST IMPORTANT - to get the correct specific entry)
        $query1 = "SELECT " . implode(", ", $selectFields) . " FROM head_overall_ratings 
                   WHERE user_id = ? 
                   AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR rating_month LIKE ?)
                   AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = DATE_FORMAT(?, '%Y-%m-%d %H:%i:%s')
                   LIMIT 1";
        
        $likePattern = $ratingMonth . '%';
        $overallStmt = $conn->prepare($query1);
        if ($overallStmt) {
            $overallStmt->bind_param("issss", $headId, $ratingMonth, $ratingMonth, $likePattern, $createdAt);
            $overallStmt->execute();
            $overallResult = $overallStmt->get_result();
            
            if ($overallRow = $overallResult->fetch_assoc()) {
                $overallRating = $buildOverallRatingArray($overallRow);
            }
            $overallStmt->close();
        }
        
        // Strategy 2: Closest created_at match (same date, find closest time)
        if (!$overallRating && $createdAt) {
            $query2 = "SELECT " . implode(", ", $selectFields) . " FROM head_overall_ratings 
                       WHERE user_id = ? 
                       AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR rating_month LIKE ?)
                       AND DATE(created_at) = DATE(?)
                       ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC
                       LIMIT 1";
            
            $overallStmt = $conn->prepare($query2);
            if ($overallStmt) {
                $overallStmt->bind_param("isssss", $headId, $ratingMonth, $ratingMonth, $likePattern, $createdAt, $createdAt);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRating = $buildOverallRatingArray($overallRow);
                }
                $overallStmt->close();
            }
        }
        
        // Strategy 3: LIKE match by rating_month (in case format is different) - fallback only
        if (!$overallRating) {
            $query3 = "SELECT " . implode(", ", $selectFields) . " FROM head_overall_ratings 
                       WHERE user_id = ? AND (rating_month LIKE ? OR ? LIKE CONCAT(rating_month, '%'))
                       ORDER BY created_at DESC LIMIT 1";
            
            $overallStmt = $conn->prepare($query3);
            if ($overallStmt) {
                $overallStmt->bind_param("iss", $headId, $likePattern, $ratingMonth);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRating = $buildOverallRatingArray($overallRow);
                }
                $overallStmt->close();
            }
        }
        
        // Strategy 4: Final fallback - match by rating_month only (get latest)
        if (!$overallRating) {
            $query4 = "SELECT " . implode(", ", $selectFields) . " FROM head_overall_ratings 
                       WHERE user_id = ? AND rating_month = ?
                       ORDER BY created_at DESC LIMIT 1";
            
            $overallStmt = $conn->prepare($query4);
            if ($overallStmt) {
                $overallStmt->bind_param("is", $headId, $ratingMonth);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                
                if ($overallRow = $overallResult->fetch_assoc()) {
                    $overallRating = $buildOverallRatingArray($overallRow);
                }
                $overallStmt->close();
            }
        }
    }
    $response['overall_rating'] = $overallRating;

    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error' => $e->getMessage()
    ]);
}

if (isset($conn)) {
    $conn->close();
}
?>

