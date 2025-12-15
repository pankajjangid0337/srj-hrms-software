<?php
session_start();
require_once 'db.php';

// Enable error logging but disable display
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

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

    $ratingMonth = $input['rating_month'] ?? null;
    $createdAt = $input['created_at'] ?? null;
    $isFixedKra = isset($input['is_fixed_kra']) && $input['is_fixed_kra'] === true;
    $headIdFromRequest = isset($input['head_id']) ? intval($input['head_id']) : null;
    
    // Get Head ID: Use from request if provided (HOD deleting Head's rating), otherwise use session (Head deleting their own rating)
    $headId = $headIdFromRequest ?: $_SESSION['user_id'];
    
    // Check if HOD is deleting (when head_id is different from session user_id)
    $isHodDeleting = ($headIdFromRequest && $headIdFromRequest != $_SESSION['user_id']);
    
    // Validate required fields
    if (empty($ratingMonth)) {
        throw new Exception('Rating month is required');
    }
    
    if (empty($createdAt)) {
        throw new Exception('Created date is required');
    }
    
    // Log for debugging
    error_log("Delete Head KRA rating request - Head ID: $headId, Rating Month: $ratingMonth, Created At: $createdAt, Is Fixed KRA: " . ($isFixedKra ? 'YES' : 'NO') . ", Is HOD Deleting: " . ($isHodDeleting ? 'YES' : 'NO') . ", Session User ID: " . $_SESSION['user_id']);
    
    // Normalize ratingMonth to YYYY-MM format
    $ratingMonth = substr($ratingMonth, 0, 7);
    
    // Normalize createdAt to MySQL datetime format
    $normalizedCreatedAt = $createdAt;
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
        $normalizedCreatedAt = date('Y-m-d H:i:s', strtotime($createdAt));
        if ($normalizedCreatedAt === '1970-01-01 00:00:00' && is_numeric($createdAt)) {
            $normalizedCreatedAt = date('Y-m-d H:i:s', $createdAt);
        }
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        $deletedSelfRatings = 0;
        $deletedOverallRatings = 0;
        
        // Step 1: Delete from head_kra_self_ratings table
        // Check if created_at column exists
        $checkCreatedAtColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'created_at'");
        $hasCreatedAtColumn = $checkCreatedAtColumn->num_rows > 0;
        
        if ($hasCreatedAtColumn) {
            // Use DATE_FORMAT to match created_at without microseconds
            $deleteSelfRatingStmt = $conn->prepare("DELETE FROM head_kra_self_ratings WHERE head_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = ?");
            if (!$deleteSelfRatingStmt) {
                throw new Exception('Failed to prepare delete query for head_kra_self_ratings: ' . $conn->error);
            }
            $deleteSelfRatingStmt->bind_param("iss", $headId, $ratingMonth, $normalizedCreatedAt);
        } else {
            // If created_at column doesn't exist, match by rating_month only (delete all entries for this month)
            $deleteSelfRatingStmt = $conn->prepare("DELETE FROM head_kra_self_ratings WHERE head_id = ? AND rating_month = ?");
            if (!$deleteSelfRatingStmt) {
                throw new Exception('Failed to prepare delete query for head_kra_self_ratings: ' . $conn->error);
            }
            $deleteSelfRatingStmt->bind_param("is", $headId, $ratingMonth);
        }
        
        if (!$deleteSelfRatingStmt->execute()) {
            throw new Exception('Failed to delete from head_kra_self_ratings: ' . $deleteSelfRatingStmt->error);
        }
        
        $deletedSelfRatings = $deleteSelfRatingStmt->affected_rows;
        error_log("Delete Head KRA rating - Deleted $deletedSelfRatings rows from head_kra_self_ratings");
        $deleteSelfRatingStmt->close();
        
        // Step 2: Delete from head_overall_ratings table
        // First, find the entry using similar matching strategies as update logic
        $checkOverallCreatedAtColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'created_at'");
        $hasOverallCreatedAtColumn = $checkOverallCreatedAtColumn->num_rows > 0;
        
        $overallId = null;
        
        // Strategy 1: Try to find by created_at (most specific match)
        if ($hasOverallCreatedAtColumn && $normalizedCreatedAt) {
            $checkOverallStmt = $conn->prepare("SELECT id FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = ? LIMIT 1");
            if ($checkOverallStmt) {
                $checkOverallStmt->bind_param("iss", $headId, $ratingMonth, $normalizedCreatedAt);
                $checkOverallStmt->execute();
                $overallResult = $checkOverallStmt->get_result();
                
                if ($overallResult->num_rows > 0) {
                    $existingRow = $overallResult->fetch_assoc();
                    $overallId = intval($existingRow['id']);
                    $overallResult->free_result();
                    $checkOverallStmt->close();
                    error_log("Delete Head KRA rating - Found overall rating entry by created_at. ID: $overallId");
                } else {
                    $checkOverallStmt->close();
                }
            }
        }
        
        // Strategy 2: Try exact match with rating_month only (order by created_at DESC to get latest)
        if (!$overallId) {
            $orderByClause = $hasOverallCreatedAtColumn ? " ORDER BY created_at DESC" : " ORDER BY id DESC";
            $checkOverallStmt = $conn->prepare("SELECT id FROM head_overall_ratings WHERE user_id = ? AND rating_month = ?" . $orderByClause . " LIMIT 1");
            if ($checkOverallStmt) {
                $checkOverallStmt->bind_param("is", $headId, $ratingMonth);
                $checkOverallStmt->execute();
                $overallResult = $checkOverallStmt->get_result();
                
                if ($overallResult->num_rows > 0) {
                    $existingRow = $overallResult->fetch_assoc();
                    $overallId = intval($existingRow['id']);
                    $overallResult->free_result();
                    $checkOverallStmt->close();
                    error_log("Delete Head KRA rating - Found overall rating entry by rating_month (exact match). ID: $overallId");
                } else {
                    $checkOverallStmt->close();
                }
            }
        }
        
        // Strategy 3: Try LIKE pattern (e.g., "2025-11" matches "2025-11" or "2025-11_2025-12")
        if (!$overallId) {
            $orderByClause = $hasOverallCreatedAtColumn ? " ORDER BY created_at DESC" : " ORDER BY id DESC";
            $ratingMonthPattern = $ratingMonth . '%';
            $checkOverallStmt = $conn->prepare("SELECT id FROM head_overall_ratings WHERE user_id = ? AND (rating_month = ? OR rating_month LIKE ? OR ? LIKE CONCAT(rating_month, '%'))" . $orderByClause . " LIMIT 1");
            if ($checkOverallStmt) {
                $checkOverallStmt->bind_param("isss", $headId, $ratingMonth, $ratingMonthPattern, $ratingMonth);
                $checkOverallStmt->execute();
                $overallResult = $checkOverallStmt->get_result();
                
                if ($overallResult->num_rows > 0) {
                    $existingRow = $overallResult->fetch_assoc();
                    $overallId = intval($existingRow['id']);
                    $overallResult->free_result();
                    $checkOverallStmt->close();
                    error_log("Delete Head KRA rating - Found overall rating entry by rating_month (LIKE match). ID: $overallId");
                } else {
                    $checkOverallStmt->close();
                }
            }
        }
        
        // Strategy 4: Try matching first 7 characters (YYYY-MM format)
        if (!$overallId && strlen($ratingMonth) >= 7) {
            $orderByClause = $hasOverallCreatedAtColumn ? " ORDER BY created_at DESC" : " ORDER BY id DESC";
            $yearMonth = substr($ratingMonth, 0, 7);
            $checkOverallStmt = $conn->prepare("SELECT id FROM head_overall_ratings WHERE user_id = ? AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR LEFT(?, 7) = rating_month)" . $orderByClause . " LIMIT 1");
            if ($checkOverallStmt) {
                $checkOverallStmt->bind_param("isss", $headId, $yearMonth, $yearMonth, $ratingMonth);
                $checkOverallStmt->execute();
                $overallResult = $checkOverallStmt->get_result();
                
                if ($overallResult->num_rows > 0) {
                    $existingRow = $overallResult->fetch_assoc();
                    $overallId = intval($existingRow['id']);
                    $overallResult->free_result();
                    $checkOverallStmt->close();
                    error_log("Delete Head KRA rating - Found overall rating entry by year-month (LEFT match). ID: $overallId");
                } else {
                    $checkOverallStmt->close();
                }
            }
        }
        
        // Delete from head_overall_ratings if entry found
        if ($overallId) {
            $deleteOverallStmt = $conn->prepare("DELETE FROM head_overall_ratings WHERE id = ?");
            if (!$deleteOverallStmt) {
                throw new Exception('Failed to prepare delete query for head_overall_ratings: ' . $conn->error);
            }
            $deleteOverallStmt->bind_param("i", $overallId);
            
            if (!$deleteOverallStmt->execute()) {
                throw new Exception('Failed to delete from head_overall_ratings: ' . $deleteOverallStmt->error);
            }
            
            $deletedOverallRatings = $deleteOverallStmt->affected_rows;
            error_log("Delete Head KRA rating - Deleted $deletedOverallRatings rows from head_overall_ratings (ID: $overallId)");
            $deleteOverallStmt->close();
        } else {
            error_log("Delete Head KRA rating - No overall rating entry found to delete. Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt");
        }
        
        // Note: We do NOT delete from head_fixed_kra_points table - fixed KRA points are permanent
        
        // Check if any rows were actually deleted
        if ($deletedSelfRatings === 0 && $deletedOverallRatings === 0) {
            error_log("Delete Head KRA rating - No rows deleted. Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt");
            throw new Exception('No rating found with the given criteria');
        }
        
        // Commit transaction
        $conn->commit();
        error_log("Delete Head KRA rating - Transaction committed successfully. Head ID: $headId, Rating Month: $ratingMonth, Deleted Self Ratings: $deletedSelfRatings, Deleted Overall Ratings: $deletedOverallRatings");
        
        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Fixed KRA Rating deleted successfully',
            'deleted_self_ratings' => $deletedSelfRatings,
            'deleted_overall_ratings' => $deletedOverallRatings
        ]);
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        error_log("Delete Head KRA rating - Error: " . $e->getMessage());
        throw $e;
    }
    
} catch (Exception $e) {
    // Return error response
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>

