<?php
session_start();
require_once 'db.php';

// Enable error display for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        // For testing, use a default user ID
        $_SESSION['user_id'] = 1;
        $_SESSION['username'] = 'Test User';
    }

    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }

    // Validate required fields
    if (!isset($input['total_percentage']) || !isset($input['star_rating']) || !isset($input['ratings'])) {
        throw new Exception('Missing required fields');
    }

    $total_percentage = $input['total_percentage'];
    $star_rating = $input['star_rating'];
    $ratings = $input['ratings'];
    $rating_date = isset($input['rating_date']) ? $input['rating_date'] : date('Y-m-d');
    $user_id = $_SESSION['user_id'];
    $user_name = $_SESSION['username'] ?? 'Test User';
    $rating_id = isset($input['rating_id']) ? intval($input['rating_id']) : null;
    $is_edit_mode = $rating_id !== null && $rating_id > 0;
    
    // Debug logging
    error_log('User ID: ' . $user_id);
    error_log('User Name: ' . $user_name);
    error_log('Total Percentage: ' . $total_percentage);
    error_log('Star Rating: ' . $star_rating);
    error_log('Ratings Count: ' . count($ratings));
    error_log('Edit Mode: ' . ($is_edit_mode ? 'Yes' : 'No') . ', Rating ID: ' . ($rating_id ?? 'N/A'));

    // Create self_ratings table if it doesn't exist
    $createTable = "
        CREATE TABLE IF NOT EXISTS self_ratings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            user_name VARCHAR(255) NOT NULL,
            total_percentage DECIMAL(5,2) NOT NULL,
            star_rating DECIMAL(3,2) NOT NULL,
            rating_date DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ";
    
    if (!$conn->query($createTable)) {
        throw new Exception('Failed to create self_ratings table: ' . $conn->error);
    }
    
    // Check and add file_upload column if it doesn't exist
    $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM self_ratings LIKE 'file_upload'");
    if ($checkFileUploadColumn->num_rows === 0) {
        try {
            $conn->query("ALTER TABLE self_ratings ADD COLUMN file_upload TEXT NULL");
        } catch (Exception $e) {
            // Column might already exist, ignore
        }
    }

    // Create self_rating_details table if it doesn't exist
    $createDetailsTable = "
        CREATE TABLE IF NOT EXISTS self_rating_details (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rating_id INT NOT NULL,
            question VARCHAR(255) NOT NULL,
            percentage INT NOT NULL,
            comment TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (rating_id) REFERENCES self_ratings(id) ON DELETE CASCADE
        )
    ";
    
    if (!$conn->query($createDetailsTable)) {
        throw new Exception('Failed to create self_rating_details table: ' . $conn->error);
    }
    
    // Check and add comment column if it doesn't exist
    $checkCommentColumn = $conn->query("SHOW COLUMNS FROM self_rating_details LIKE 'comment'");
    if ($checkCommentColumn->num_rows === 0) {
        try {
            $conn->query("ALTER TABLE self_rating_details ADD COLUMN comment TEXT NULL AFTER percentage");
        } catch (Exception $e) {
            // Column might already exist, ignore
        }
    }
    
    // Check if table has tasks_name column (for compatibility)
    $checkTasksNameColumn = $conn->query("SHOW COLUMNS FROM self_rating_details LIKE 'tasks_name'");
    $hasTasksName = $checkTasksNameColumn->num_rows > 0;

    // Start transaction
    $conn->begin_transaction();

    try {
        if ($is_edit_mode) {
            // UPDATE mode: Update existing rating
            error_log('Updating existing rating with ID: ' . $rating_id);
            
            // Update main rating record
            $stmt = $conn->prepare("
                UPDATE self_ratings 
                SET total_percentage = ?, 
                    star_rating = ?, 
                    rating_date = ?,
                    updated_at = NOW()
                WHERE id = ? AND user_id = ?
            ");
            
            if (!$stmt) {
                throw new Exception('Failed to prepare update statement: ' . $conn->error);
            }
            
            $stmt->bind_param("dssii", $total_percentage, $star_rating, $rating_date, $rating_id, $user_id);
            
            if (!$stmt->execute()) {
                throw new Exception('Failed to update rating: ' . $stmt->error);
            }
            
            if ($stmt->affected_rows === 0) {
                throw new Exception('No rating found with the given ID or user ID mismatch');
            }
            
            $stmt->close();
            error_log('Main rating updated successfully');
            
            // Fetch existing rating details ordered by id
            $fetchStmt = $conn->prepare("SELECT id FROM self_rating_details WHERE rating_id = ? ORDER BY id ASC");
            if (!$fetchStmt) {
                throw new Exception('Failed to prepare fetch statement: ' . $conn->error);
            }
            $fetchStmt->bind_param("i", $rating_id);
            $fetchStmt->execute();
            $existingResult = $fetchStmt->get_result();
            $existingIds = [];
            while ($row = $existingResult->fetch_assoc()) {
                $existingIds[] = $row['id'];
            }
            $fetchStmt->close();
            
            error_log('Existing rating details IDs: ' . implode(', ', $existingIds));
            
            // Prepare UPDATE and INSERT statements (check which columns exist)
            if ($hasTasksName) {
                $updateStmt = $conn->prepare("
                    UPDATE self_rating_details 
                    SET tasks_name = ?, head_self_percentage = ?, comment = ? 
                    WHERE id = ?
                ");
                $insertStmt = $conn->prepare("
                    INSERT INTO self_rating_details (rating_id, tasks_name, head_self_percentage, comment) 
                    VALUES (?, ?, ?, ?)
                ");
            } else {
                $updateStmt = $conn->prepare("
                    UPDATE self_rating_details 
                    SET question = ?, percentage = ?, comment = ? 
                    WHERE id = ?
                ");
                $insertStmt = $conn->prepare("
                    INSERT INTO self_rating_details (rating_id, question, percentage, comment) 
                    VALUES (?, ?, ?, ?)
                ");
            }
            
            if (!$updateStmt || !$insertStmt) {
                throw new Exception('Failed to prepare statements: ' . $conn->error);
            }
            
            // Update or insert rating details
            foreach ($ratings as $index => $rating) {
                $tasks_name = $rating['comment'] ?? '';
                $head_self_percentage = $rating['percentage'] ?? 0;
                $task_comment = $rating['task_comment'] ?? '';
                
                if (isset($existingIds[$index])) {
                    // Update existing record
                    $existingId = $existingIds[$index];
                    $updateStmt->bind_param("sisi", $tasks_name, $head_self_percentage, $task_comment, $existingId);
                    if (!$updateStmt->execute()) {
                        throw new Exception('Failed to update rating detail: ' . $updateStmt->error);
                    }
                    error_log('Updated detail ID ' . $existingId . ': ' . $tasks_name . ' - ' . $head_self_percentage . '% - Comment: ' . substr($task_comment, 0, 50));
                } else {
                    // Insert new record (if more ratings than existing)
                    $insertStmt->bind_param("isis", $rating_id, $tasks_name, $head_self_percentage, $task_comment);
                    if (!$insertStmt->execute()) {
                        throw new Exception('Failed to insert rating detail: ' . $insertStmt->error);
                    }
                    error_log('Inserted new detail: ' . $tasks_name . ' - ' . $head_self_percentage . '% - Comment: ' . substr($task_comment, 0, 50));
                }
            }
            
            $updateStmt->close();
            $insertStmt->close();
            
            // Delete extra existing records if new array has fewer items
            if (count($existingIds) > count($ratings)) {
                $idsToDelete = array_slice($existingIds, count($ratings));
                foreach ($idsToDelete as $idToDelete) {
                    $deleteStmt = $conn->prepare("DELETE FROM self_rating_details WHERE id = ?");
                    if (!$deleteStmt) {
                        throw new Exception('Failed to prepare delete statement: ' . $conn->error);
                    }
                    $deleteStmt->bind_param("i", $idToDelete);
                    if (!$deleteStmt->execute()) {
                        throw new Exception('Failed to delete extra rating details: ' . $deleteStmt->error);
                    }
                    $deleteStmt->close();
                }
                error_log('Deleted ' . count($idsToDelete) . ' extra rating details');
            }
            
        } else {
            // INSERT mode: Create new rating
            error_log('Creating new rating');
            
            // Insert main rating record
            $stmt = $conn->prepare("
                INSERT INTO self_ratings (user_id, user_name, total_percentage, star_rating, rating_date) 
                VALUES (?, ?, ?, ?, ?)
            ");
            
            if (!$stmt) {
                throw new Exception('Failed to prepare statement: ' . $conn->error);
            }
            
            $stmt->bind_param("isdss", $user_id, $user_name, $total_percentage, $star_rating, $rating_date);
            
            if (!$stmt->execute()) {
                throw new Exception('Failed to insert rating: ' . $stmt->error);
            }
            
            $rating_id = $conn->insert_id;
            $stmt->close();
            
            error_log('Main rating inserted with ID: ' . $rating_id);
        }

        // Insert rating details (only for INSERT mode)
        if (!$is_edit_mode) {
            if ($hasTasksName) {
                $stmt = $conn->prepare("
                    INSERT INTO self_rating_details (rating_id, tasks_name, head_self_percentage, comment) 
                    VALUES (?, ?, ?, ?)
                ");
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO self_rating_details (rating_id, question, percentage, comment) 
                    VALUES (?, ?, ?, ?)
                ");
            }
            
            if (!$stmt) {
                throw new Exception('Failed to prepare details statement: ' . $conn->error);
            }
            
            foreach ($ratings as $rating) {
                $tasks_name = $rating['comment'] ?? ''; // Task name from comment field
                $head_self_percentage = $rating['percentage'] ?? 0;
                $task_comment = $rating['task_comment'] ?? '';
                
                error_log('Inserting detail: ' . $tasks_name . ' - ' . $head_self_percentage . '% - Comment: ' . substr($task_comment, 0, 50));
                
                $stmt->bind_param("isis", $rating_id, $tasks_name, $head_self_percentage, $task_comment);
                
                if (!$stmt->execute()) {
                    throw new Exception('Failed to insert rating detail: ' . $stmt->error);
                }
            }
            
            $stmt->close();
        }

        // Commit transaction
        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => $is_edit_mode ? 'Self rating updated successfully' : 'Self rating saved successfully',
            'rating_id' => $rating_id
        ]);

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        throw $e;
    }

} catch (Exception $e) {
    error_log('Error in save_self_rating.php: ' . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>
