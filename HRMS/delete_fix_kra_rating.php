<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid input data');
    }

    $hodId = intval($input['hod_id'] ?? 0);
    $ratingMonth = trim($input['rating_month'] ?? '');
    $createdAt = trim($input['created_at'] ?? '');

    // Validate required fields
    if ($hodId <= 0) {
        throw new Exception('Invalid HOD ID');
    }
    
    if (empty($ratingMonth)) {
        throw new Exception('Rating month is required');
    }
    
    if (empty($createdAt)) {
        throw new Exception('Created at timestamp is required');
    }

    // Normalize rating_month to YYYY-MM format (first 7 characters)
    $normalizedRatingMonth = substr($ratingMonth, 0, 7);

    // Start transaction
    $conn->begin_transaction();

    try {
        // First, get the actual rating_month from hod_kra_self_ratings (BEFORE deletion)
        // This ensures we have the correct rating_month that was used when saving
        $actualRatingMonth = $normalizedRatingMonth; // Default to normalized
        $checkSelfRatingTable = $conn->query("SHOW TABLES LIKE 'hod_kra_self_ratings'");
        if ($checkSelfRatingTable->num_rows > 0) {
            $getRatingMonthStmt = $conn->prepare("SELECT DISTINCT rating_month FROM hod_kra_self_ratings WHERE hod_id = ? AND rating_month = ? AND created_at = ? LIMIT 1");
            $getRatingMonthStmt->bind_param("iss", $hodId, $normalizedRatingMonth, $createdAt);
            $getRatingMonthStmt->execute();
            $ratingMonthResult = $getRatingMonthStmt->get_result();
            
            if ($ratingMonthRow = $ratingMonthResult->fetch_assoc()) {
                $actualRatingMonth = substr($ratingMonthRow['rating_month'], 0, 7); // Normalize to YYYY-MM
            }
            $getRatingMonthStmt->close();
        }
        
        // Delete from hod_overall_ratings table FIRST (before deleting hod_kra_self_ratings)
        $checkOverallTable = $conn->query("SHOW TABLES LIKE 'hod_overall_ratings'");
        if ($checkOverallTable->num_rows > 0) {
            // Check if created_at column exists in hod_overall_ratings
            $checkCreatedAtColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'created_at'");
            $hasCreatedAtColumn = $checkCreatedAtColumn->num_rows > 0;
            
            // Check if rating_date column exists
            $checkRatingDateColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'rating_date'");
            $hasRatingDateColumn = $checkRatingDateColumn->num_rows > 0;
            
            $deletedOverallRatings = 0;
            
            // Strategy 0: First, try to find entry using created_at date part (most reliable)
            if ($hasCreatedAtColumn) {
                $createdAtDate = substr($createdAt, 0, 10); // Get YYYY-MM-DD part
                $createdAtDatePattern = $createdAtDate . '%'; // For LIKE match
                
                // Try delete by created_at date part (most reliable match)
                $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND created_at LIKE ? LIMIT 1");
                $deleteOverallStmt->bind_param("is", $hodId, $createdAtDatePattern);
                $deleteOverallStmt->execute();
                $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                $deleteOverallStmt->close();
            }
            
            // Strategy 1: Try exact match with actual rating_month from hod_kra_self_ratings
            if ($deletedOverallRatings == 0) {
                $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ? LIMIT 1");
                $deleteOverallStmt->bind_param("is", $hodId, $actualRatingMonth);
                $deleteOverallStmt->execute();
                $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                $deleteOverallStmt->close();
            }
            
            // Strategy 2: If not found, try with normalized rating_month
            if ($deletedOverallRatings == 0 && $actualRatingMonth !== $normalizedRatingMonth) {
                $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ? LIMIT 1");
                $deleteOverallStmt->bind_param("is", $hodId, $normalizedRatingMonth);
                $deleteOverallStmt->execute();
                $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                $deleteOverallStmt->close();
            }
            
            // Strategy 3: If not found and rating_date column exists, try matching by rating_date
            if ($deletedOverallRatings == 0 && $hasRatingDateColumn) {
                // Extract date part from created_at to use as rating_date
                $ratingDate = substr($createdAt, 0, 10); // Get YYYY-MM-DD part
                
                // Try to match by rating_date
                $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND rating_date = ? LIMIT 1");
                $deleteOverallStmt->bind_param("is", $hodId, $ratingDate);
                $deleteOverallStmt->execute();
                $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                $deleteOverallStmt->close();
            }
            
            // Strategy 4: If still not found, try LIKE match on rating_month
            if ($deletedOverallRatings == 0) {
                $likePattern = $actualRatingMonth . '%';
                $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND rating_month LIKE ? LIMIT 1");
                $deleteOverallStmt->bind_param("is", $hodId, $likePattern);
                $deleteOverallStmt->execute();
                $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                $deleteOverallStmt->close();
            }
            
            // Strategy 5: If still not found, try to find entry by checking all possible rating_month formats
            if ($deletedOverallRatings == 0) {
                // Get all possible rating_month values for this user
                $getAllMonthsStmt = $conn->prepare("SELECT DISTINCT rating_month FROM hod_overall_ratings WHERE user_id = ?");
                $getAllMonthsStmt->bind_param("i", $hodId);
                $getAllMonthsStmt->execute();
                $allMonthsResult = $getAllMonthsStmt->get_result();
                
                while ($monthRow = $allMonthsResult->fetch_assoc()) {
                    $dbRatingMonth = substr($monthRow['rating_month'], 0, 7); // Normalize to YYYY-MM
                    
                    // Check if this month matches our normalized month
                    if ($dbRatingMonth === $normalizedRatingMonth || $dbRatingMonth === $actualRatingMonth) {
                        // Try delete with this exact rating_month
                        $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ? LIMIT 1");
                        $deleteOverallStmt->bind_param("is", $hodId, $monthRow['rating_month']);
                        $deleteOverallStmt->execute();
                        $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                        $deleteOverallStmt->close();
                        
                        if ($deletedOverallRatings > 0) {
                            break; // Found and deleted, exit loop
                        }
                    }
                }
                $getAllMonthsStmt->close();
            }
            
            // Strategy 6: Last resort - delete ALL entries for this user and month (if multiple exist)
            if ($deletedOverallRatings == 0) {
                // Delete all entries matching the month pattern (no LIMIT to delete all matches)
                $deleteOverallStmt = $conn->prepare("DELETE FROM hod_overall_ratings WHERE user_id = ? AND (rating_month = ? OR rating_month LIKE ? OR rating_month = ? OR rating_month LIKE ?)");
                $likePattern1 = $actualRatingMonth . '%';
                $likePattern2 = $normalizedRatingMonth . '%';
                $deleteOverallStmt->bind_param("issss", $hodId, $actualRatingMonth, $likePattern1, $normalizedRatingMonth, $likePattern2);
                $deleteOverallStmt->execute();
                $deletedOverallRatings = $deleteOverallStmt->affected_rows;
                $deleteOverallStmt->close();
            }
        } else {
            $deletedOverallRatings = 0;
        }
        
        // Delete from hod_kra_self_ratings table (AFTER deleting hod_overall_ratings)
        if ($checkSelfRatingTable->num_rows > 0) {
            $deleteSelfRatingStmt = $conn->prepare("DELETE FROM hod_kra_self_ratings WHERE hod_id = ? AND rating_month = ? AND created_at = ?");
            $deleteSelfRatingStmt->bind_param("iss", $hodId, $normalizedRatingMonth, $createdAt);
            
            if (!$deleteSelfRatingStmt->execute()) {
                throw new Exception("Failed to delete self ratings: " . $deleteSelfRatingStmt->error);
            }
            
            $deletedSelfRatings = $deleteSelfRatingStmt->affected_rows;
            $deleteSelfRatingStmt->close();
        } else {
            $deletedSelfRatings = 0;
        }

        // Note: We do NOT delete from fixed_kra_points table as those are fixed and should remain

        // Commit transaction
        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Fix KRA Rating deleted successfully',
            'deleted_self_ratings' => $deletedSelfRatings,
            'deleted_overall_ratings' => $deletedOverallRatings
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>

