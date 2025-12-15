<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

    // Get POST data - check if it's FormData (file upload) or JSON
    $isFormData = isset($_POST['taskWeights']) || isset($_FILES['files']);
    
    if ($isFormData) {
        // FormData submission (with file upload)
        $taskWeightsJson = $_POST['taskWeights'] ?? '[]';
        $editDataJson = $_POST['editData'] ?? '{}';
        $taskWeights = json_decode($taskWeightsJson, true) ?? [];
        $editData = json_decode($editDataJson, true) ?? [];
        $isEditMode = isset($editData['isEdit']) && $editData['isEdit'] === true;
        $ratingMonth = $editData['ratingMonth'] ?? null;
        $createdAt = $editData['createdAt'] ?? null;
    } else {
        // JSON submission (backward compatibility)
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            throw new Exception('Invalid input data');
        }

        $taskWeights = $input['taskWeights'] ?? [];
        $isEditMode = isset($input['isEdit']) && $input['isEdit'] === true;
        $ratingMonth = $input['ratingMonth'] ?? null;
        $createdAt = $input['createdAt'] ?? null;
    }

    $hodId = $_SESSION['user_id'];

    // Validate required fields
    if (empty($taskWeights) || !is_array($taskWeights)) {
        throw new Exception('Task weights are required');
    }

    // Validate total weight is 100
    $totalWeight = 0;
    foreach ($taskWeights as $task) {
        $totalWeight += floatval($task['weight'] ?? 0);
    }
    
    if (abs($totalWeight - 100) > 0.01) {
        throw new Exception('Total weight must be exactly 100%');
    }

    // Check if fixed_kra_points table exists, if not create it
    $checkTable = $conn->query("SHOW TABLES LIKE 'fixed_kra_points'");
    if ($checkTable->num_rows == 0) {
        $createTable = "CREATE TABLE IF NOT EXISTS fixed_kra_points (
            id INT AUTO_INCREMENT PRIMARY KEY,
            hod_id INT NOT NULL,
            kra_point_id INT NOT NULL COMMENT 'KRA Point number (1-10)',
            kra_name VARCHAR(255) NOT NULL COMMENT 'Name of the KRA Point',
            rating_weight DECIMAL(5,2) NOT NULL COMMENT 'Rating weight percentage (0-100)',
            matrix VARCHAR(255) NULL COMMENT 'Matrix (fixed value)',
            target VARCHAR(255) NULL COMMENT 'Target (fixed value)',
            is_fixed TINYINT(1) DEFAULT 1 COMMENT '1 if fixed, 0 if not fixed',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_hod_kra_point (hod_id, kra_point_id),
            INDEX idx_hod_id (hod_id),
            INDEX idx_is_fixed (is_fixed)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores fixed KRA points and their rating weights for HODs'";
        
        if (!$conn->query($createTable)) {
            throw new Exception("Failed to create table: " . $conn->error);
        }
    } else {
        // Check if matrix column exists, if not add it
        $checkMatrixColumn = $conn->query("SHOW COLUMNS FROM fixed_kra_points LIKE 'matrix'");
        if ($checkMatrixColumn->num_rows == 0) {
            $conn->query("ALTER TABLE fixed_kra_points ADD COLUMN matrix VARCHAR(255) NULL COMMENT 'Matrix (fixed value)' AFTER rating_weight");
        }
        
        // Check if target column exists, if not add it
        $checkTargetColumn = $conn->query("SHOW COLUMNS FROM fixed_kra_points LIKE 'target'");
        if ($checkTargetColumn->num_rows == 0) {
            $conn->query("ALTER TABLE fixed_kra_points ADD COLUMN target VARCHAR(255) NULL COMMENT 'Target (fixed value)' AFTER matrix");
        }
    }

    // Check if hod_kra_self_ratings table exists, if not create it (for monthly self ratings)
    $checkSelfRatingTable = $conn->query("SHOW TABLES LIKE 'hod_kra_self_ratings'");
    if ($checkSelfRatingTable->num_rows == 0) {
        $createSelfRatingTable = "CREATE TABLE IF NOT EXISTS hod_kra_self_ratings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            hod_id INT NOT NULL,
            kra_point_id INT NOT NULL COMMENT 'KRA Point number (1-10)',
            self_rating DECIMAL(5,2) NOT NULL COMMENT 'Self-rating percentage (0-100)',
            rating_month VARCHAR(7) NOT NULL COMMENT 'Rating month in YYYY-MM format',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_hod_month (hod_id, rating_month),
            INDEX idx_hod_kra_month (hod_id, kra_point_id, rating_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores monthly self-ratings for KRA points'";
        
        if (!$conn->query($createSelfRatingTable)) {
            throw new Exception("Failed to create self-rating table: " . $conn->error);
        }
    } else {
        // Check and add columns if they don't exist
        $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'file_upload'");
        if ($checkFileUploadColumn->num_rows == 0) {
            $conn->query("ALTER TABLE hod_kra_self_ratings ADD COLUMN file_upload TEXT NULL COMMENT 'JSON array of uploaded files' AFTER director_rating");
        }
        
        $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'comments'");
        if ($checkCommentsColumn->num_rows == 0) {
            $conn->query("ALTER TABLE hod_kra_self_ratings ADD COLUMN comments TEXT NULL COMMENT 'HOD comments for the KRA point' AFTER file_upload");
        }
        
        $checkDirectorCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'director_comments'");
        if ($checkDirectorCommentsColumn->num_rows == 0) {
            $conn->query("ALTER TABLE hod_kra_self_ratings ADD COLUMN director_comments TEXT NULL COMMENT 'Director comments for the KRA point' AFTER comments");
        }
    }
    
    // Handle file uploads
    $uploadedFiles = [];
    $uploadDir = 'uploads/kra_ratings/';
    
    // Create upload directory if it doesn't exist
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    // Process uploaded files
    if (isset($_FILES['files']) && is_array($_FILES['files']['name'])) {
        $fileCount = count($_FILES['files']['name']);
        
        for ($i = 0; $i < $fileCount; $i++) {
            if (isset($_FILES['files']['error'][$i]) && $_FILES['files']['error'][$i] === UPLOAD_ERR_OK) {
                $fileName = $_FILES['files']['name'][$i];
                $fileTmp = $_FILES['files']['tmp_name'][$i];
                $fileSize = $_FILES['files']['size'][$i];
                
                // Validate file size (max 5MB)
                if ($fileSize > 5 * 1024 * 1024) {
                    continue; // Skip files larger than 5MB
                }
                
                // Generate unique filename
                $fileExt = pathinfo($fileName, PATHINFO_EXTENSION);
                $uniqueName = uniqid() . '_' . time() . '_' . $i . '.' . $fileExt;
                $filePath = $uploadDir . $uniqueName;
                
                // Move uploaded file
                if (move_uploaded_file($fileTmp, $filePath)) {
                    $uploadedFiles[] = [
                        'file_name' => $fileName,
                        'file_path' => $filePath
                    ];
                }
            }
        }
    }
    
    // Convert uploaded files to JSON
    $fileUploadJson = !empty($uploadedFiles) ? json_encode($uploadedFiles) : null;

    // Get current month in YYYY-MM format
    $currentMonth = date('Y-m');

    // Start transaction
    $conn->begin_transaction();

    try {
        // Check if fixed KRA points already exist for this HOD
        $checkExisting = $conn->prepare("SELECT COUNT(*) as count FROM fixed_kra_points WHERE hod_id = ?");
        $checkExisting->bind_param("i", $hodId);
        $checkExisting->execute();
        $existingResult = $checkExisting->get_result();
        $existingRow = $existingResult->fetch_assoc();
        $hasExisting = $existingRow['count'] > 0;
        $checkExisting->close();

        if (!$hasExisting) {
            // First time: Insert fixed KRA points (including matrix and target)
            $insertStmt = $conn->prepare("INSERT INTO fixed_kra_points (hod_id, kra_point_id, kra_name, rating_weight, matrix, target, is_fixed) VALUES (?, ?, ?, ?, ?, ?, 1)");
            
            foreach ($taskWeights as $task) {
                $kraPointId = intval($task['taskId'] ?? 0);
                $kraName = trim($task['taskTitle'] ?? '');
                $ratingWeight = floatval($task['weight'] ?? 0);
                $matrix = trim($task['matrix'] ?? '');
                $target = trim($task['target'] ?? '');
                
                if ($kraPointId > 0 && !empty($kraName)) {
                    $insertStmt->bind_param("iissss", $hodId, $kraPointId, $kraName, $ratingWeight, $matrix, $target);
                    if (!$insertStmt->execute()) {
                        throw new Exception("Failed to insert KRA point: " . $insertStmt->error);
                    }
                }
            }
            
            $insertStmt->close();
        }
        // If fixed KRA points already exist, don't update them (they are fixed)

        // Handle self-ratings: update existing or insert new
        if ($isEditMode && $ratingMonth && $createdAt) {
            // Update mode: Update existing self-ratings for this specific entry
            // Check if columns exist
            $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'comments'");
            $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
            
            $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'achieved'");
            $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
            
            $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'timeline'");
            $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
            
            // Build UPDATE query based on available columns
            $updateFields = ["self_rating = ?"];
            $updateParams = [];
            $paramTypes = "d";
            
            if ($hasCommentsColumn) {
                $updateFields[] = "comments = ?";
                $paramTypes .= "s";
            }
            if ($hasAchievedColumn) {
                $updateFields[] = "achieved = ?";
                $paramTypes .= "d";
            }
            if ($hasTimelineColumn) {
                $updateFields[] = "timeline = ?";
                $paramTypes .= "s";
            }
            
            $updateQuery = "UPDATE hod_kra_self_ratings SET " . implode(", ", $updateFields) . " WHERE hod_id = ? AND kra_point_id = ? AND rating_month = ? AND created_at = ?";
            $paramTypes .= "iiss";
            
            $updateSelfRatingStmt = $conn->prepare($updateQuery);
            
            foreach ($taskWeights as $task) {
                $kraPointId = intval($task['taskId'] ?? 0);
                $selfRating = floatval($task['selfRating'] ?? 0);
                $comment = trim($task['comment'] ?? '');
                $achieved = isset($task['achieved']) && $task['achieved'] !== null ? floatval($task['achieved']) : null;
                $timeline = trim($task['timeline'] ?? '');
                
                if ($kraPointId > 0) {
                    $bindParams = [$selfRating];
                    if ($hasCommentsColumn) {
                        $bindParams[] = $comment;
                    }
                    if ($hasAchievedColumn) {
                        $bindParams[] = $achieved;
                    }
                    if ($hasTimelineColumn) {
                        $bindParams[] = $timeline;
                    }
                    $bindParams[] = $hodId;
                    $bindParams[] = $kraPointId;
                    $bindParams[] = $ratingMonth;
                    $bindParams[] = $createdAt;
                    
                    $updateSelfRatingStmt->bind_param($paramTypes, ...$bindParams);
                    if (!$updateSelfRatingStmt->execute()) {
                        throw new Exception("Failed to update self-rating: " . $updateSelfRatingStmt->error);
                    }
                }
            }
            
            $updateSelfRatingStmt->close();
        } else {
            // Insert mode: Save self-ratings as new monthly records (without deleting existing ones)
            // Check if columns exist
            $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'comments'");
            $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
            
            $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'file_upload'");
            $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
            
            $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'achieved'");
            $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
            
            $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'timeline'");
            $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
            
            // Build INSERT query based on available columns
            $insertFields = ["hod_id", "kra_point_id", "self_rating", "rating_month"];
            $insertValues = ["?", "?", "?", "?"];
            $paramTypes = "iids";
            
            if ($hasCommentsColumn) {
                $insertFields[] = "comments";
                $insertValues[] = "?";
                $paramTypes .= "s";
            }
            if ($hasFileUploadColumn) {
                $insertFields[] = "file_upload";
                $insertValues[] = "?";
                $paramTypes .= "s";
            }
            if ($hasAchievedColumn) {
                $insertFields[] = "achieved";
                $insertValues[] = "?";
                $paramTypes .= "d";
            }
            if ($hasTimelineColumn) {
                $insertFields[] = "timeline";
                $insertValues[] = "?";
                $paramTypes .= "s";
            }
            
            $insertQuery = "INSERT INTO hod_kra_self_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
            $insertSelfRatingStmt = $conn->prepare($insertQuery);
            
            foreach ($taskWeights as $task) {
                $kraPointId = intval($task['taskId'] ?? 0);
                $selfRating = floatval($task['selfRating'] ?? 0);
                $comment = trim($task['comment'] ?? '');
                $achieved = isset($task['achieved']) && $task['achieved'] !== null ? floatval($task['achieved']) : null;
                $timeline = trim($task['timeline'] ?? '');
                
                if ($kraPointId > 0 && $selfRating > 0) {
                    $bindParams = [$hodId, $kraPointId, $selfRating, $currentMonth];
                    if ($hasCommentsColumn) {
                        $bindParams[] = $comment;
                    }
                    if ($hasFileUploadColumn) {
                        $bindParams[] = $fileUploadJson;
                    }
                    if ($hasAchievedColumn) {
                        $bindParams[] = $achieved;
                    }
                    if ($hasTimelineColumn) {
                        $bindParams[] = $timeline;
                    }
                    
                    $insertSelfRatingStmt->bind_param($paramTypes, ...$bindParams);
                    if (!$insertSelfRatingStmt->execute()) {
                        throw new Exception("Failed to insert self-rating: " . $insertSelfRatingStmt->error);
                    }
                }
            }
            
            $insertSelfRatingStmt->close();
        }
        
        // Save to hod_overall_ratings table
        // Get overall rating data from FormData or JSON
        $totalSelfRating = 0;
        $starRating = 0;
        $hodName = '';
        
        if ($isFormData) {
            $totalSelfRating = floatval($_POST['totalSelfRating'] ?? 0);
            $starRating = floatval($_POST['starRating'] ?? 0);
            $hodName = trim($_POST['hodName'] ?? $_SESSION['username'] ?? '');
        }
        
        // Calculate star rating if not provided (percentage / 20)
        if ($starRating == 0 && $totalSelfRating > 0) {
            $starRating = $totalSelfRating / 20;
        }
        
        // Get current date and month
        $ratingDate = date('Y-m-d');
        
        // Use ratingMonth from edit data if in edit mode, otherwise use current month
        if ($isEditMode && !empty($ratingMonth)) {
            // Normalize ratingMonth to YYYY-MM format (first 7 characters)
            $ratingMonth = substr($ratingMonth, 0, 7);
        } else {
            $ratingMonth = date('Y-m');
        }
        
        // Check if hod_overall_ratings table exists
        $checkOverallTable = $conn->query("SHOW TABLES LIKE 'hod_overall_ratings'");
        if ($checkOverallTable->num_rows > 0) {
            // Check if entry already exists for this month (for edit mode, update; otherwise insert new)
            if ($isEditMode && $ratingMonth) {
                // Update existing entry for this month
                $checkOverallStmt = $conn->prepare("SELECT id FROM hod_overall_ratings WHERE user_id = ? AND rating_month = ?");
                $checkOverallStmt->bind_param("is", $hodId, $ratingMonth);
                $checkOverallStmt->execute();
                $overallResult = $checkOverallStmt->get_result();
                
                if ($overallResult->num_rows > 0) {
                    // Update existing entry - explicitly set Director rating to NULL (only Director can set it)
                    $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'file_upload'");
                    $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
                    
                    $checkDirectorPercentageColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'Director_percentage'");
                    $hasDirectorPercentageColumn = $checkDirectorPercentageColumn->num_rows > 0;
                    
                    $checkDirectorRatingColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'Director_rating'");
                    $hasDirectorRatingColumn = $checkDirectorRatingColumn->num_rows > 0;
                    
                    $updateFields = ["self_percentage = ?", "star_rating = ?", "user_name = ?"];
                    $updateParams = [$totalSelfRating, $starRating, $hodName];
                    $paramTypes = "dds";
                    
                    if ($hasFileUploadColumn) {
                        $updateFields[] = "file_upload = ?";
                        $updateParams[] = $fileUploadJson;
                        $paramTypes .= "s";
                    }
                    
                    // Explicitly set Director rating columns to NULL (only Director can set these)
                    if ($hasDirectorPercentageColumn) {
                        $updateFields[] = "Director_percentage = NULL";
                    }
                    if ($hasDirectorRatingColumn) {
                        $updateFields[] = "Director_rating = NULL";
                    }
                    
                    $updateFields[] = "WHERE user_id = ? AND rating_month = ?";
                    $updateParams[] = $hodId;
                    $updateParams[] = $ratingMonth;
                    $paramTypes .= "is";
                    
                    $updateQuery = "UPDATE hod_overall_ratings SET " . implode(", ", $updateFields);
                    $updateOverallStmt = $conn->prepare($updateQuery);
                    $updateOverallStmt->bind_param($paramTypes, ...$updateParams);
                    
                    if (!$updateOverallStmt->execute()) {
                        throw new Exception("Failed to update overall rating: " . $updateOverallStmt->error);
                    }
                    $updateOverallStmt->close();
                } else {
                    // Insert new entry - Director rating columns are NOT included (will default to NULL)
                    // Only Director can set these values later
                    $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'file_upload'");
                    $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
                    
                    $insertFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month"];
                    $insertValues = ["?", "?", "?", "?", "?", "?"];
                    $insertParams = [$hodId, $hodName, $totalSelfRating, $starRating, $ratingDate, $ratingMonth];
                    $paramTypes = "isddsd";
                    
                    if ($hasFileUploadColumn) {
                        $insertFields[] = "file_upload";
                        $insertValues[] = "?";
                        $insertParams[] = $fileUploadJson;
                        $paramTypes .= "s";
                    }
                    
                    $insertQuery = "INSERT INTO hod_overall_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
                    $insertOverallStmt = $conn->prepare($insertQuery);
                    $insertOverallStmt->bind_param($paramTypes, ...$insertParams);
                    
                    if (!$insertOverallStmt->execute()) {
                        throw new Exception("Failed to insert overall rating: " . $insertOverallStmt->error);
                    }
                    $insertOverallStmt->close();
                }
                $checkOverallStmt->close();
            } else {
                // Insert new entry (not edit mode) - Director rating columns are NOT included (will default to NULL)
                // Only Director can set these values later
                $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'file_upload'");
                $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
                
                $insertFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month"];
                $insertValues = ["?", "?", "?", "?", "?", "?"];
                $insertParams = [$hodId, $hodName, $totalSelfRating, $starRating, $ratingDate, $ratingMonth];
                $paramTypes = "isddsd";
                
                if ($hasFileUploadColumn) {
                    $insertFields[] = "file_upload";
                    $insertValues[] = "?";
                    $insertParams[] = $fileUploadJson;
                    $paramTypes .= "s";
                }
                
                // Note: Director rating columns are NOT included - they will default to NULL
                // Only Director can set these values later
                
                $insertQuery = "INSERT INTO hod_overall_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
                $insertOverallStmt = $conn->prepare($insertQuery);
                $insertOverallStmt->bind_param($paramTypes, ...$insertParams);
                
                if (!$insertOverallStmt->execute()) {
                    throw new Exception("Failed to insert overall rating: " . $insertOverallStmt->error);
                }
                $insertOverallStmt->close();
            }
        }
        
        // Commit transaction
        $conn->commit();
        
        $successMessage = $isEditMode 
            ? 'KRA Rating updated successfully!'
            : 'KRA Rating weights have been fixed successfully!';
        
        echo json_encode([
            'success' => true,
            'message' => $successMessage,
            'totalWeight' => $totalWeight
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

