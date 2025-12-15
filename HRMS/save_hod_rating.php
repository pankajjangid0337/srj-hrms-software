<?php
session_start();
require_once 'db.php';

// Enable error display for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

try {
    // Debug: Log that API is called
    error_log("=== save_hod_rating.php called ===");
    
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid input data');
    }

    $employeeId = $input['employee_id'] ?? '';
    $employeeName = $input['employee_name'] ?? '';
    $selfRatingId = $input['self_rating_id'] ?? null; // Get the self_rating_id to link HOD rating to specific self rating
    $totalPercentage = $input['total_percentage'] ?? 0;
    $starRating = $input['star_rating'] ?? 0;
    $ratings = $input['ratings'] ?? [];
    $ratedBy = $_SESSION['user_id'];
    $ratedByName = $_SESSION['username'];

    // Validate required fields
    if (empty($employeeId) || empty($employeeName) || empty($ratings)) {
        throw new Exception('Missing required fields');
    }

    // Check if tables exist, if not create them
    $checkTable = $conn->query("SHOW TABLES LIKE 'hod_ratings'");
    if ($checkTable->num_rows == 0) {
        // Create hod_ratings table
        $createTable = "
            CREATE TABLE hod_ratings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                employee_id VARCHAR(20) NOT NULL,
                employee_name VARCHAR(100) NOT NULL,
                total_percentage DECIMAL(5,2) NOT NULL,
                star_rating DECIMAL(3,1) NOT NULL,
                rating_date DATE NOT NULL,
                rated_by VARCHAR(20) NOT NULL,
                rated_by_name VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ";
        $conn->query($createTable);
        
        // Create hod_rating_details table
        $createDetailsTable = "
            CREATE TABLE hod_rating_details (
                id INT AUTO_INCREMENT PRIMARY KEY,
                rating_id INT NOT NULL,
                question VARCHAR(255) NOT NULL,
                percentage INT NOT NULL,
                comment TEXT,
                FOREIGN KEY (rating_id) REFERENCES hod_ratings(id) ON DELETE CASCADE
            )
        ";
        $conn->query($createDetailsTable);
    }

    // Start transaction
    $conn->begin_transaction();

    try {
        // Use the self_rating_id provided from frontend, or find HEAD's self-rating rating_id using employee_id
        $headRatingId = null;
        
        if ($selfRatingId) {
            // Use the provided self_rating_id
            $headRatingId = $selfRatingId;
            error_log("Using provided self_rating_id: $headRatingId");
        } else {
            // Fallback: Get the username from employee_id
            $getUsernameStmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
            $getUsernameStmt->bind_param("s", $employeeId);
            $getUsernameStmt->execute();
            $usernameResult = $getUsernameStmt->get_result();
            
            $username = null;
            if ($usernameResult->num_rows > 0) {
                $usernameRow = $usernameResult->fetch_assoc();
                $username = $usernameRow['username'];
            }
            
            $findHeadStmt = $conn->prepare("
                SELECT rating_id 
                FROM self_rating_details 
                WHERE rating_id IN (
                    SELECT id FROM self_ratings 
                    WHERE user_name = ?
                )
                ORDER BY rating_id DESC 
                LIMIT 1
            ");
            $findHeadStmt->bind_param("s", $username);
            $findHeadStmt->execute();
            $headResult = $findHeadStmt->get_result();
            
            if ($headResult->num_rows > 0) {
                $headRow = $headResult->fetch_assoc();
                $headRatingId = $headRow['rating_id'];
                error_log("Found HEAD self-rating with rating_id: $headRatingId for employee: $employeeName (username: $username)");
            } else {
                error_log("No HEAD self-rating found for employee: $employeeName (username: $username)");
            }
        }
        
        // Check if hod_ratings entry exists for this specific self_rating_id
        // Delete only the rating for this specific self_rating_id (not all ratings for the employee)
        if ($headRatingId) {
            $deleteOldStmt = $conn->prepare("
                DELETE FROM hod_ratings 
                WHERE self_rating_id = ?
            ");
            $deleteOldStmt->bind_param("i", $headRatingId);
            $deleteOldStmt->execute();
            error_log("Deleted previous HOD rating for self_rating_id: $headRatingId");
        }
        
                // Update self_ratings table with hod_percentage instead of inserting into hod_ratings
        if ($headRatingId) {
            // Check if hod_percentage column exists in self_ratings table
            $checkColumn = $conn->query("SHOW COLUMNS FROM self_ratings LIKE 'hod_percentage'");
            $hasHodPercentage = $checkColumn->num_rows > 0;
            
            if ($hasHodPercentage) {
                // Update self_ratings table with hod_percentage
                $updateStmt = $conn->prepare("
                    UPDATE self_ratings 
                    SET hod_percentage = ?, 
                        hod_rating = ?,
                        hod_rated_by = ?,
                        hod_rated_by_name = ?,
                        hod_rating_date = NOW()
                    WHERE id = ?
                ");
                
                $updateStmt->bind_param("ddssi", 
            $totalPercentage, 
            $starRating, 
            $ratedBy, 
                    $ratedByName,
                    $headRatingId
                );
                
                if (!$updateStmt->execute()) {
                    throw new Exception('Failed to update self_ratings: ' . $updateStmt->error);
                }
                
                error_log("Updated self_ratings table with id: $headRatingId, hod_percentage: $totalPercentage");
            } else {
                throw new Exception('hod_percentage column does not exist in self_ratings table');
            }
        } else {
            throw new Exception('self_rating_id not found - cannot update self_ratings table');
        }
        
        // Use headRatingId for rating_id in task updates
        $hodRatingId = $headRatingId;
        
        // Use HEAD's rating_id for task updates (not hod_rating_id)
        $ratingId = $headRatingId ?? $hodRatingId;
        error_log("Using rating_id: $ratingId for task updates (HEAD rating: " . ($headRatingId ? "YES" : "NO") . ")");
        
        // Update existing rating details by position since tasks_name is empty
        $positionStmt = $conn->prepare("
            SELECT id FROM self_rating_details 
            WHERE rating_id = ? 
            ORDER BY id ASC
        ");
        $positionStmt->bind_param("i", $ratingId);
        $positionStmt->execute();
        $positionResult = $positionStmt->get_result();
        $existingTasks = [];
        $taskIndex = 0;
        
        $numExistingTasks = $positionResult->num_rows;
        error_log("Found $numExistingTasks existing tasks for rating_id: $ratingId");
        error_log("Ratings array count: " . count($ratings));
        
        if ($numExistingTasks > 0) {
            // Update existing tasks
            while ($row = $positionResult->fetch_assoc()) {
                if ($taskIndex < count($ratings)) {
                    $currentRating = $ratings[$taskIndex];
                    $currentPercentage = $currentRating['percentage'] ?? 0;
                    
                    error_log("Processing task index $taskIndex, id={$row['id']}, percentage=$currentPercentage");
                    
                    // Check if hod_comment column exists
                    $checkHodCommentColumn = $conn->query("SHOW COLUMNS FROM self_rating_details LIKE 'hod_comment'");
                    $hasHodCommentColumn = $checkHodCommentColumn->num_rows > 0;
                    
                    // Get HOD comment from rating data
                    $taskHodComment = $currentRating['task_comment'] ?? '';
                    $taskHodComment = trim($taskHodComment);
                    
                    // If comment is empty, preserve existing comment from database
                    if (empty($taskHodComment)) {
                        $getExistingCommentStmt = $conn->prepare("SELECT hod_comment FROM self_rating_details WHERE id = ?");
                        $getExistingCommentStmt->bind_param("i", $row['id']);
                        $getExistingCommentStmt->execute();
                        $existingCommentResult = $getExistingCommentStmt->get_result();
                        if ($existingCommentRow = $existingCommentResult->fetch_assoc()) {
                            $existingComment = $existingCommentRow['hod_comment'] ?? '';
                            if (!empty($existingComment)) {
                                $taskHodComment = $existingComment; // Preserve existing comment
                                error_log("Preserving existing comment for task id={$row['id']}: " . substr($taskHodComment, 0, 50));
                            }
                        }
                        $getExistingCommentStmt->close();
                    }
                    
                    // Update by position using id
                    if ($hasHodCommentColumn) {
                        $updateByPositionStmt = $conn->prepare("
                            UPDATE self_rating_details 
                            SET hod_percentage = ?, hod_comment = ? 
                            WHERE id = ?
                        ");
                        $updateByPositionStmt->bind_param("isi", $currentPercentage, $taskHodComment, $row['id']);
                    } else {
                        $updateByPositionStmt = $conn->prepare("
                            UPDATE self_rating_details 
                            SET hod_percentage = ? 
                            WHERE id = ?
                        ");
                        $updateByPositionStmt->bind_param("ii", $currentPercentage, $row['id']);
                    }
                    
                    if ($updateByPositionStmt->execute()) {
                        $affectedRows = $conn->affected_rows;
                        error_log("✅ Updated task by position: id={$row['id']}, percentage=$currentPercentage, affected_rows=$affectedRows");
                    } else {
                        error_log("❌ Update failed for id={$row['id']}: " . $updateByPositionStmt->error);
                    }
                } else {
                    error_log("⚠️ No rating data for task index $taskIndex (id={$row['id']})");
                }
                $taskIndex++;
            }
        } else {
            // No existing tasks found - create them
            error_log("No existing tasks found for rating_id: $ratingId. Creating new tasks.");
            
            // Check if hod_comment column exists
            $checkHodCommentColumn = $conn->query("SHOW COLUMNS FROM self_rating_details LIKE 'hod_comment'");
            $hasHodCommentColumn = $checkHodCommentColumn->num_rows > 0;
            
            foreach ($ratings as $index => $currentRating) {
                $currentPercentage = $currentRating['percentage'] ?? 0;
                $taskName = $currentRating['question'] ?? "Task " . ($index + 1);
                $taskHodComment = $currentRating['task_comment'] ?? '';
                
                error_log("Creating task $index: name=$taskName, percentage=$currentPercentage, hod_comment=" . substr($taskHodComment, 0, 50));
                
                if ($hasHodCommentColumn) {
                    $insertStmt = $conn->prepare("
                        INSERT INTO self_rating_details (rating_id, tasks_name, hod_percentage, head_self_percentage, hod_comment)
                        VALUES (?, ?, ?, 0, ?)
                    ");
                    $insertStmt->bind_param("isis", $ratingId, $taskName, $currentPercentage, $taskHodComment);
                } else {
                    $insertStmt = $conn->prepare("
                        INSERT INTO self_rating_details (rating_id, tasks_name, hod_percentage, head_self_percentage)
                        VALUES (?, ?, ?, 0)
                    ");
                    $insertStmt->bind_param("isi", $ratingId, $taskName, $currentPercentage);
                }
                
                if ($insertStmt->execute()) {
                    error_log("✅ Created task: rating_id=$ratingId, name=$taskName, percentage=$currentPercentage");
                } else {
                    error_log("❌ Failed to create task: " . $insertStmt->error);
            }
        }
        }
        
        error_log("Total tasks processed: $taskIndex");
        
        // Commit transaction
        $conn->commit();
        
        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Rating saved successfully',
            'rating_id' => $ratingId
        ]);
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    // Return error response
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