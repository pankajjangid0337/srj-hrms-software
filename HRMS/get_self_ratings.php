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

    // Check if tables exist
    $checkTable = $conn->query("SHOW TABLES LIKE 'self_ratings'");
    if ($checkTable->num_rows == 0) {
        // Return empty ratings if table doesn't exist
        echo json_encode([
            'success' => true,
            'ratings' => []
        ]);
        exit;
    }

        // Fetch self ratings with HOD ratings
    $query = "
        SELECT
            sr.id,
            sr.user_id,
            sr.user_name,
            sr.total_percentage,
            sr.star_rating,
            sr.rating_date,
            sr.created_at,
            sr.hod_percentage,
            sr.hod_rating,
            sr.hod_rated_by_name,
            GROUP_CONCAT(
                CONCAT(srd.tasks_name, ':', srd.head_self_percentage)
                SEPARATOR '||'
            ) as rating_details
        FROM self_ratings sr
        LEFT JOIN self_rating_details srd ON sr.id = srd.rating_id
        WHERE sr.user_id = ?
        GROUP BY sr.id
        ORDER BY sr.created_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Failed to prepare statement: ' . $conn->error);
    }
    
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    $ratings = [];

    while ($row = $result->fetch_assoc()) {
        // Parse rating details
        $details = [];
        if ($row['rating_details']) {
            $detailParts = explode('||', $row['rating_details']);
            foreach ($detailParts as $part) {
                $parts = explode(':', $part, 3);
                if (count($parts) >= 3) {
                    $details[] = [
                        'question' => $parts[0],
                        'percentage' => (int)$parts[1],
                        'comment' => $parts[2]
                    ];
                }
            }
        }

        // Format month to YYYY-MM format
        $ratingDate = $row['rating_date'];
        $month = date('Y-m', strtotime($ratingDate));

        // Extract task names from comments
        $taskNames = array_map(function($detail) {
            return $detail['comment'];
        }, $details);
        
        // Check if HOD rating exists
        $hasHodRating = !empty($row['hod_rating']) && !empty($row['hod_percentage']);
        
        $ratings[] = [
            'id' => (int)$row['id'],
            'month' => $month,
            'ratingSource' => 'Self Rating',
            'ratedBy' => 0,
            'processType' => 'Self Assessment',
            'moldStatus' => '1/1',
            'tasks' => $taskNames,
            'selfScore' => (float)$row['star_rating'],
            'selfPercentage' => $row['total_percentage'] . '%',
            'hodScore' => $hasHodRating ? (float)$row['hod_rating'] : 0,
            'hodPercentage' => $hasHodRating ? $row['hod_percentage'] . '%' : '0%',
            'hrScore' => 0,
            'hrPercentage' => '0%',
            'rating_date' => $row['rating_date'],
            'details' => $details,
            'hasHodRating' => $hasHodRating
        ];
    }
    
    // Fetch Fixed KRA Ratings from head_kra_self_ratings table
    $headId = $_SESSION['user_id'];
    $fixedKraRatings = [];
    
    // Check if head_kra_self_ratings table exists
    $checkKraTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
    if ($checkKraTable->num_rows > 0) {
        // Get all unique submissions (grouped by rating_month and created_at) to show each submission separately
        $kraSql = "SELECT DISTINCT rating_month, created_at
                   FROM head_kra_self_ratings 
                   WHERE head_id = ? 
                   ORDER BY rating_month DESC, created_at DESC";
        $kraStmt = $conn->prepare($kraSql);
        $kraStmt->bind_param("i", $headId);
        $kraStmt->execute();
        $kraResult = $kraStmt->get_result();
        
        $monthSubmissions = [];
        while ($kraRow = $kraResult->fetch_assoc()) {
            $ratingMonth = $kraRow['rating_month'];
            $createdAt = $kraRow['created_at'];
            $key = $ratingMonth . '_' . $createdAt;
            
            if (!isset($monthSubmissions[$key])) {
                $monthSubmissions[$key] = [
                    'rating_month' => $ratingMonth,
                    'created_at' => $createdAt
                ];
            }
        }
        $kraStmt->close();
        
        // For each unique submission, calculate totals and create entry
        foreach ($monthSubmissions as $key => $submission) {
            $ratingMonth = $submission['rating_month'];
            $createdAt = $submission['created_at'];
            
            // Get totals for this specific submission (by created_at)
            $totalsSql = "SELECT 
                         SUM(COALESCE(self_rating, 0)) as total_self_rating,
                         SUM(COALESCE(hod_rating, 0)) as total_hod_rating,
                         COUNT(*) as kra_count
                         FROM head_kra_self_ratings 
                         WHERE head_id = ? AND rating_month = ? AND created_at = ?";
            $totalsStmt = $conn->prepare($totalsSql);
            $totalsStmt->bind_param("iss", $headId, $ratingMonth, $createdAt);
            $totalsStmt->execute();
            $totalsResult = $totalsStmt->get_result();
            $totalsRow = $totalsResult->fetch_assoc();
            $totalsStmt->close();
            
            $totalSelfRating = floatval($totalsRow['total_self_rating']);
            $totalHodRating = floatval($totalsRow['total_hod_rating']);
            $kraCount = intval($totalsRow['kra_count']);
            
            // Only add if there are ratings for this submission (either self or HOD)
            if ($kraCount > 0 && ($totalSelfRating > 0 || $totalHodRating > 0)) {
                // Get individual KRA point ratings for this specific submission
                $kraDetailsSql = "SELECT fkp.kra_point_id, fkp.kra_name, fkp.rating_weight, 
                                 COALESCE(hksr.self_rating, 0) as self_rating,
                                 COALESCE(hksr.hod_rating, 0) as hod_rating
                                 FROM head_fixed_kra_points fkp
                                 LEFT JOIN head_kra_self_ratings hksr ON fkp.head_id = hksr.head_id 
                                 AND fkp.kra_point_id = hksr.kra_point_id 
                                 AND hksr.rating_month = ? AND hksr.created_at = ?
                                 WHERE fkp.head_id = ? AND fkp.is_fixed = 1
                                 ORDER BY fkp.kra_point_id ASC";
                $kraDetailsStmt = $conn->prepare($kraDetailsSql);
                $kraDetailsStmt->bind_param("ssi", $ratingMonth, $createdAt, $headId);
                $kraDetailsStmt->execute();
                $kraDetailsResult = $kraDetailsStmt->get_result();
                
                $kraTaskNames = [];
                while ($kraDetail = $kraDetailsResult->fetch_assoc()) {
                    if ($kraDetail['self_rating'] > 0) {
                        $kraTaskNames[] = $kraDetail['kra_name'] . ' (' . $kraDetail['self_rating'] . '%)';
                    }
                }
                $kraDetailsStmt->close();
                
                // Get overall rating data from head_overall_ratings
                $overallRatingSql = "SELECT self_percentage, star_rating, HOD_percentage, HOD_rating 
                                    FROM head_overall_ratings 
                                    WHERE user_id = ? AND rating_month = ? 
                                    ORDER BY created_at DESC LIMIT 1";
                $overallStmt = $conn->prepare($overallRatingSql);
                $normalizedMonth = substr($ratingMonth, 0, 7);
                $overallStmt->bind_param("is", $headId, $normalizedMonth);
                $overallStmt->execute();
                $overallResult = $overallStmt->get_result();
                $overallRow = $overallResult->fetch_assoc();
                $overallStmt->close();
                
                $overallSelfPercentage = $overallRow ? floatval($overallRow['self_percentage']) : $totalSelfRating;
                $overallStarRating = $overallRow ? floatval($overallRow['star_rating']) : ($totalSelfRating / 20);
                $overallHodPercentage = $overallRow ? (floatval($overallRow['HOD_percentage']) ?: 0) : $totalHodRating;
                $overallHodRating = $overallRow ? (floatval($overallRow['HOD_rating']) ?: 0) : ($totalHodRating / 20);
                
                // Create unique ID using rating_month and created_at timestamp
                $uniqueId = 'fixed_kra_' . $ratingMonth . '_' . str_replace([' ', ':', '-'], '', $createdAt);
                
                // Format month for display
                $monthDisplay = $ratingMonth;
                if (strlen($ratingMonth) > 7) {
                    $monthDisplay = substr($ratingMonth, 0, 7);
                }
                
                $fixedKraRatings[] = [
                    'id' => $uniqueId,
                    'month' => $monthDisplay,
                    'ratingSource' => 'Fix KRA Rating',
                    'ratedBy' => 0,
                    'processType' => 'Fixed KRA Rating',
                    'moldStatus' => '1/1',
                    'tasks' => $kraTaskNames,
                    'task_name' => implode(', ', $kraTaskNames),
                    'selfScore' => round($overallSelfPercentage, 2),
                    'selfPercentage' => round($overallSelfPercentage, 2) . '%',
                    'hodScore' => round($overallHodRating, 2),
                    'hodPercentage' => round($overallHodPercentage, 2) . '%',
                    'hrScore' => round($overallHodRating, 2),
                    'hrPercentage' => round($overallHodPercentage, 2) . '%',
                    'rating_date' => $monthDisplay,
                    'created_at' => $createdAt,
                    'details' => [],
                    'hasHodRating' => $overallHodPercentage > 0,
                    'is_fixed_kra' => true
                ];
            }
        }
    }
    
    // Merge fixed KRA ratings with regular ratings
    $ratings = array_merge($ratings, $fixedKraRatings);
    
    // Sort by rating_date descending (newest first)
    usort($ratings, function($a, $b) {
        $dateA = $a['rating_date'] ?? $a['month'] ?? '';
        $dateB = $b['rating_date'] ?? $b['month'] ?? '';
        return strcmp($dateB, $dateA);
    });

    echo json_encode([
        'success' => true,
        'ratings' => $ratings
    ]);

} catch (Exception $e) {
    error_log('Error in get_self_ratings.php: ' . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>
