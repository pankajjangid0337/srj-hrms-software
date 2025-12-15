<?php
// Start output buffering to prevent any unwanted output
ob_start();

session_start();
require_once 'db.php';

// Disable error display for production
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

try {
    if (!isset($_GET['rating_id']) || empty($_GET['rating_id'])) {
        echo json_encode(['success' => false, 'message' => 'Rating ID is required']);
        exit;
    }

    $ratingId = $_GET['rating_id'];

    // Check if self_rating_details table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'self_rating_details'");
    if ($tableCheck->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'self_rating_details table does not exist']);
        exit;
    }

    // Fetch tasks from self_rating_details table with comments (both Head and HOD)
    // Check if hod_comment column exists
    $checkHodComment = $conn->query("SHOW COLUMNS FROM self_rating_details LIKE 'hod_comment'");
    $hasHodComment = $checkHodComment && $checkHodComment->num_rows > 0;
    
    if ($hasHodComment) {
        $sql = "SELECT 
                    id,
                    rating_id,
                    tasks_name,
                    head_self_percentage,
                    hod_percentage,
                    comment,
                    hod_comment
                FROM self_rating_details 
                WHERE rating_id = ? 
                ORDER BY id";
    } else {
        $sql = "SELECT 
                    id,
                    rating_id,
                    tasks_name,
                    head_self_percentage,
                    hod_percentage,
                    comment,
                    NULL as hod_comment
                FROM self_rating_details 
                WHERE rating_id = ? 
                ORDER BY id";
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Failed to prepare statement: ' . $conn->error);
    }

    $stmt->bind_param("i", $ratingId);
    $stmt->execute();
    $result = $stmt->get_result();

    $tasks = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $tasks[] = [
                'id' => $row['id'],
                'rating_id' => $row['rating_id'],
                'tasks_name' => $row['tasks_name'],
                'head_self_percentage' => $row['head_self_percentage'] ? (int)$row['head_self_percentage'] : 0,
                'hod_percentage' => $row['hod_percentage'] ? (int)$row['hod_percentage'] : 0,
                'comment' => $row['comment'] ?? null,
                'hod_comment' => $row['hod_comment'] ?? null
            ];
        }
    }
    $stmt->close();
    
    // Fetch overall rating data from self_ratings table (total_percentage, star_rating, file_upload, hod_percentage, hod_rating, hod_file_upload)
    $overallSql = "SELECT 
                        total_percentage,
                        star_rating,
                        file_upload,
                        hod_percentage,
                        hod_rating,
                        hod_file_upload
                    FROM self_ratings 
                    WHERE id = ?";
    
    $overallStmt = $conn->prepare($overallSql);
    if (!$overallStmt) {
        throw new Exception('Failed to prepare overall statement: ' . $conn->error);
    }
    
    $overallStmt->bind_param("i", $ratingId);
    $overallStmt->execute();
    $overallResult = $overallStmt->get_result();
    
    $overallData = null;
    if ($overallResult->num_rows > 0) {
        $overallRow = $overallResult->fetch_assoc();
        
        // Parse file_upload JSON if it exists
        $fileUpload = null;
        if (!empty($overallRow['file_upload'])) {
            // If file_upload is already JSON string, decode it first, then re-encode properly
            $fileUploadDecoded = json_decode($overallRow['file_upload'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $fileUpload = $fileUploadDecoded;
            } else {
                // If not valid JSON, treat as string
                $fileUpload = $overallRow['file_upload'];
            }
        }
        
        $overallData = [
            'total_percentage' => $overallRow['total_percentage'] ?? null,
            'star_rating' => $overallRow['star_rating'] ?? null,
            'file_upload' => $fileUpload,
            'hod_percentage' => $overallRow['hod_percentage'] ?? null,
            'hod_rating' => $overallRow['hod_rating'] ?? null,
            'hod_file_upload' => null
        ];
        
        // Parse hod_file_upload JSON if it exists
        if (!empty($overallRow['hod_file_upload'])) {
            $hodFileUploadDecoded = json_decode($overallRow['hod_file_upload'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $overallData['hod_file_upload'] = $hodFileUploadDecoded;
            } else {
                $overallData['hod_file_upload'] = $overallRow['hod_file_upload'];
            }
        }
    }
    $overallStmt->close();
    
    // Clear any output buffer before sending JSON
    ob_clean();
    
    if (count($tasks) > 0) {
        echo json_encode([
            'success' => true,
            'tasks' => $tasks,
            'count' => count($tasks),
            'overall' => $overallData
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'No individual task ratings found',
            'tasks' => [],
            'overall' => $overallData
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

} catch (Exception $e) {
    error_log('Error in get_self_rating_details.php: ' . $e->getMessage());
    ob_clean();
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
