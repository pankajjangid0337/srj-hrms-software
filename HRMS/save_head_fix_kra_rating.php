<?php
// Suppress errors to prevent HTML output
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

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
        // Get ratingMonth and createdAt from editData or directly from POST (for HOD submissions)
        $ratingMonth = $editData['ratingMonth'] ?? $_POST['ratingMonth'] ?? null;
        $createdAt = $editData['createdAt'] ?? $_POST['createdAt'] ?? null;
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

    // Get Head ID from POST parameter (for HOD submitting on behalf of Head) or session (for Head submitting themselves)
    $headId = null;
    if ($isFormData) {
        $headId = isset($_POST['headId']) ? intval($_POST['headId']) : $_SESSION['user_id'];
    } else {
        $headId = isset($input['headId']) ? intval($input['headId']) : $_SESSION['user_id'];
    }
    
    if (!$headId) {
        throw new Exception('Head ID is required');
    }
    
    // Check if HOD is submitting (when headId is different from session user_id)
    $isHodSubmitting = ($headId != $_SESSION['user_id']);
    
    // If HOD is submitting, ensure rating_month and created_at are provided
    if ($isHodSubmitting) {
        if (!$ratingMonth || !$createdAt) {
            // Try to get the latest rating_month and created_at for this head
            $latestRatingStmt = $conn->prepare("SELECT rating_month, created_at FROM head_kra_self_ratings WHERE head_id = ? ORDER BY created_at DESC LIMIT 1");
            $latestRatingStmt->bind_param("i", $headId);
            $latestRatingStmt->execute();
            $latestRatingResult = $latestRatingStmt->get_result();
            if ($latestRatingRow = $latestRatingResult->fetch_assoc()) {
                $ratingMonth = $ratingMonth ?: $latestRatingRow['rating_month'];
                $createdAt = $createdAt ?: $latestRatingRow['created_at'];
            }
            $latestRatingStmt->close();
        }
        
        // Normalize ratingMonth format (handle "2025-11_2025-12" format - take first part)
        if ($ratingMonth) {
            if (strpos($ratingMonth, '_') !== false) {
                $ratingMonth = substr(explode('_', $ratingMonth)[0], 0, 7);
            } else {
                $ratingMonth = substr($ratingMonth, 0, 7);
            }
        }
        
        // Normalize createdAt format (ensure it's in MySQL datetime format)
        if ($createdAt) {
            // Convert to MySQL datetime format (YYYY-MM-DD HH:MM:SS)
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
                // Already in correct format
                error_log("HOD Submission - createdAt already in correct format: " . $createdAt);
            } else {
                // Try to convert to MySQL datetime format
                $createdAtFormatted = date('Y-m-d H:i:s', strtotime($createdAt));
                if ($createdAtFormatted && $createdAtFormatted !== '1970-01-01 00:00:00') {
                    $createdAt = $createdAtFormatted;
                    error_log("HOD Submission - createdAt converted to: " . $createdAt);
                } else {
                    error_log("HOD Submission - Failed to convert createdAt: " . $createdAt);
                    // Try to extract from timestamp format if it's a number
                    if (is_numeric($createdAt)) {
                        $createdAt = date('Y-m-d H:i:s', $createdAt);
                        error_log("HOD Submission - createdAt converted from timestamp: " . $createdAt);
                    }
                }
            }
        }
        
        error_log("HOD Submission check - headId: $headId, session_user_id: " . $_SESSION['user_id'] . ", isHodSubmitting: " . ($isHodSubmitting ? 'YES' : 'NO') . ", ratingMonth: " . ($ratingMonth ?? 'NULL') . ", createdAt: " . ($createdAt ?? 'NULL'));
        
        if (!$ratingMonth || !$createdAt) {
            throw new Exception('Rating month and created_at are required for HOD rating submission. Rating Month: ' . ($ratingMonth ?? 'NULL') . ', Created At: ' . ($createdAt ?? 'NULL') . ', Head ID: ' . $headId . ', Session User ID: ' . $_SESSION['user_id']);
        }
    }

    // Validate required fields
    if (empty($taskWeights) || !is_array($taskWeights)) {
        throw new Exception('Task weights are required');
    }

    // Validate total weight is 100 (only for Head submissions, not for HOD submissions)
    if (!$isHodSubmitting) {
        $totalWeight = 0;
        foreach ($taskWeights as $task) {
            $totalWeight += floatval($task['weight'] ?? 0);
        }
        
        if (abs($totalWeight - 100) > 0.01) {
            throw new Exception('Total weight must be exactly 100%');
        }
    } else {
        // For HOD submissions, weights are already fixed, so we don't need to validate total weight
        $totalWeight = 100; // Set to 100 for HOD submissions since weights are fixed
    }

    // Check if head_fixed_kra_points table exists, if not create it
    $checkTable = $conn->query("SHOW TABLES LIKE 'head_fixed_kra_points'");
    if ($checkTable->num_rows == 0) {
        $createTable = "CREATE TABLE IF NOT EXISTS head_fixed_kra_points (
            id INT AUTO_INCREMENT PRIMARY KEY,
            head_id INT NOT NULL,
            kra_point_id INT NOT NULL COMMENT 'KRA Point number (1-10)',
            kra_name VARCHAR(255) NOT NULL COMMENT 'Name of the KRA Point',
            rating_weight DECIMAL(5,2) NOT NULL COMMENT 'Rating weight percentage (0-100)',
            matrix VARCHAR(255) NULL COMMENT 'Matrix (fixed value)',
            target VARCHAR(255) NULL COMMENT 'Target (fixed value)',
            is_fixed TINYINT(1) DEFAULT 1 COMMENT '1 if fixed, 0 if not fixed',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_head_kra_point (head_id, kra_point_id),
            INDEX idx_head_id (head_id),
            INDEX idx_is_fixed (is_fixed)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores fixed KRA points and their rating weights for Heads'";
        
        if (!$conn->query($createTable)) {
            throw new Exception("Failed to create table: " . $conn->error);
        }
    } else {
        // Check if matrix column exists, if not add it
        $checkMatrixColumn = $conn->query("SHOW COLUMNS FROM head_fixed_kra_points LIKE 'matrix'");
        if ($checkMatrixColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_fixed_kra_points ADD COLUMN matrix VARCHAR(255) NULL COMMENT 'Matrix (fixed value)' AFTER rating_weight");
        }
        
        // Check if target column exists, if not add it
        $checkTargetColumn = $conn->query("SHOW COLUMNS FROM head_fixed_kra_points LIKE 'target'");
        if ($checkTargetColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_fixed_kra_points ADD COLUMN target VARCHAR(255) NULL COMMENT 'Target (fixed value)' AFTER matrix");
        }
    }

    // Check if head_kra_self_ratings table exists, if not create it (for monthly self ratings)
    $checkSelfRatingTable = $conn->query("SHOW TABLES LIKE 'head_kra_self_ratings'");
    if ($checkSelfRatingTable->num_rows == 0) {
        $createSelfRatingTable = "CREATE TABLE IF NOT EXISTS head_kra_self_ratings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            head_id INT NOT NULL,
            kra_point_id INT NOT NULL COMMENT 'KRA Point number (1-10)',
            self_rating DECIMAL(5,2) NOT NULL COMMENT 'Self-rating percentage (0-100)',
            hod_rating DECIMAL(5,2) NULL COMMENT 'HOD rating percentage (0-100)',
            rating_month VARCHAR(7) NOT NULL COMMENT 'Rating month in YYYY-MM format',
            achieved DECIMAL(5,2) NULL COMMENT 'Achieved value/percentage',
            timeline DATE NULL COMMENT 'Timeline/target date',
            file_upload TEXT NULL COMMENT 'JSON array of uploaded files',
            comments TEXT NULL COMMENT 'Head comments for the KRA point',
            hod_comments TEXT NULL COMMENT 'HOD comments for the KRA point',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_head_month (head_id, rating_month),
            INDEX idx_head_kra_month (head_id, kra_point_id, rating_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores monthly self-ratings for KRA points for Heads'";
        
        if (!$conn->query($createSelfRatingTable)) {
            throw new Exception("Failed to create self-rating table: " . $conn->error);
        }
    } else {
        // Check and add columns if they don't exist
        $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'file_upload'");
        if ($checkFileUploadColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_kra_self_ratings ADD COLUMN file_upload TEXT NULL COMMENT 'JSON array of uploaded files' AFTER hod_rating");
        }
        
        $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'comments'");
        if ($checkCommentsColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_kra_self_ratings ADD COLUMN comments TEXT NULL COMMENT 'Head comments for the KRA point' AFTER file_upload");
        }
        
        $checkHODCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_comments'");
        if ($checkHODCommentsColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_kra_self_ratings ADD COLUMN hod_comments TEXT NULL COMMENT 'HOD comments for the KRA point' AFTER comments");
        }
        
        $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'achieved'");
        if ($checkAchievedColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_kra_self_ratings ADD COLUMN achieved DECIMAL(5,2) NULL COMMENT 'Achieved value/percentage' AFTER self_rating");
        }
        
        $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'timeline'");
        if ($checkTimelineColumn->num_rows == 0) {
            $conn->query("ALTER TABLE head_kra_self_ratings ADD COLUMN timeline DATE NULL COMMENT 'Timeline/target date' AFTER achieved");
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
        // Check if fixed KRA points already exist for this Head
        $checkExisting = $conn->prepare("SELECT COUNT(*) as count FROM head_fixed_kra_points WHERE head_id = ?");
        $checkExisting->bind_param("i", $headId);
        $checkExisting->execute();
        $existingResult = $checkExisting->get_result();
        $existingRow = $existingResult->fetch_assoc();
        $hasExisting = $existingRow['count'] > 0;
        $checkExisting->close();

        if (!$hasExisting) {
            // First time: Insert fixed KRA points (including matrix and target)
            $insertStmt = $conn->prepare("INSERT INTO head_fixed_kra_points (head_id, kra_point_id, kra_name, rating_weight, matrix, target, is_fixed) VALUES (?, ?, ?, ?, ?, ?, 1)");
            
            foreach ($taskWeights as $task) {
                $kraPointId = intval($task['taskId'] ?? 0);
                $kraName = trim($task['taskTitle'] ?? '');
                $ratingWeight = floatval($task['weight'] ?? 0);
                $matrix = trim($task['matrix'] ?? '');
                $target = trim($task['target'] ?? '');
                
                if ($kraPointId > 0 && !empty($kraName)) {
                    $insertStmt->bind_param("iissss", $headId, $kraPointId, $kraName, $ratingWeight, $matrix, $target);
                    if (!$insertStmt->execute()) {
                        error_log("Failed to insert KRA point - Head ID: $headId, KRA Point ID: $kraPointId, Error: " . $insertStmt->error);
                        throw new Exception("Failed to insert KRA point: " . $insertStmt->error);
                    }
                }
            }
            
            $insertStmt->close();
        }
        // If fixed KRA points already exist, don't update them (they are fixed)

        // Handle ratings: update existing or insert new
        // If HOD is submitting, update HOD rating fields; otherwise, update self-rating fields
        if ($isHodSubmitting && $ratingMonth && $createdAt) {
            // HOD is submitting: Update HOD rating fields in existing rows
            // Check if columns exist
            $checkHodRatingColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_rating'");
            $hasHodRatingColumn = $checkHodRatingColumn->num_rows > 0;
            
            $checkHodCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'hod_comments'");
            $hasHodCommentsColumn = $checkHodCommentsColumn->num_rows > 0;
            
            if (!$hasHodRatingColumn || !$hasHodCommentsColumn) {
                throw new Exception('HOD rating columns not found in head_kra_self_ratings table');
            }
            
            // Normalize ratingMonth to YYYY-MM format
            $ratingMonth = substr($ratingMonth, 0, 7);
            
            // Build UPDATE query for HOD ratings
            $updateFields = [];
            $updateParams = [];
            $paramTypes = "";
            
            $updateFields[] = "hod_rating = ?";
            $paramTypes .= "d";
            
            if ($hasHodCommentsColumn) {
                $updateFields[] = "hod_comments = ?";
                $paramTypes .= "s";
            }
            
            // Use DATE_FORMAT to match created_at without microseconds
            // Compare only date and time (ignore microseconds) by using DATE_FORMAT
            $updateQuery = "UPDATE head_kra_self_ratings SET " . implode(", ", $updateFields) . " WHERE head_id = ? AND kra_point_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = ?";
            $paramTypes .= "iiss";
            
            $updateHodRatingStmt = $conn->prepare($updateQuery);
            
            if (!$updateHodRatingStmt) {
                error_log("Failed to prepare UPDATE query - Error: " . $conn->error);
                throw new Exception("Failed to prepare UPDATE query: " . $conn->error);
            }
            
            error_log("HOD Submission - Starting to update head_kra_self_ratings. Head ID: $headId, Rating Month: $ratingMonth, Created At: $createdAt");
            
            foreach ($taskWeights as $task) {
                $kraPointId = intval($task['taskId'] ?? 0);
                $hodRating = floatval($task['selfRating'] ?? 0); // Frontend sends as selfRating, but for HOD it's HOD rating
                $hodComment = trim($task['comment'] ?? '');
                
                if ($kraPointId > 0) {
                    $bindParams = [$hodRating];
                    if ($hasHodCommentsColumn) {
                        $bindParams[] = $hodComment;
                    }
                    $bindParams[] = $headId;
                    $bindParams[] = $kraPointId;
                    $bindParams[] = $ratingMonth;
                    $bindParams[] = $createdAt;
                    
                    error_log("HOD Submission - Updating KRA Point ID: $kraPointId, HOD Rating: $hodRating, HOD Comment: $hodComment");
                    
                    $updateHodRatingStmt->bind_param($paramTypes, ...$bindParams);
                    if (!$updateHodRatingStmt->execute()) {
                        error_log("Failed to update HOD rating - Head ID: $headId, KRA Point ID: $kraPointId, Rating Month: $ratingMonth, Created At: $createdAt, Error: " . $updateHodRatingStmt->error);
                        error_log("SQL Query: " . $updateQuery);
                        error_log("Bind Params: " . print_r($bindParams, true));
                        throw new Exception("Failed to update HOD rating for KRA Point ID $kraPointId: " . $updateHodRatingStmt->error);
                    } else {
                        $affectedRows = $updateHodRatingStmt->affected_rows;
                        error_log("HOD Submission - Updated KRA Point ID: $kraPointId, Affected Rows: $affectedRows");
                        if ($affectedRows == 0) {
                            error_log("Warning: No rows updated for KRA Point ID: $kraPointId. This might mean no matching row exists in database.");
                        }
                    }
                }
            }
            
            $updateHodRatingStmt->close();
        } else if ($isEditMode && $ratingMonth && $createdAt) {
            // Update mode: Update existing self-ratings for this specific entry (Head submitting)
            // Check if columns exist
            $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'comments'");
            $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
            
            $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'achieved'");
            $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
            
            $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'timeline'");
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
            
            // Normalize createdAt for matching
            $normalizedCreatedAtForUpdate = $createdAt;
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
                $normalizedCreatedAtForUpdate = date('Y-m-d H:i:s', strtotime($createdAt));
                if ($normalizedCreatedAtForUpdate === '1970-01-01 00:00:00') {
                    $normalizedCreatedAtForUpdate = $createdAt; // Fallback
                }
            }
            
            // Use DATE_FORMAT for more flexible matching
            $updateQuery = "UPDATE head_kra_self_ratings SET " . implode(", ", $updateFields) . " WHERE head_id = ? AND kra_point_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = DATE_FORMAT(?, '%Y-%m-%d %H:%i:%s')";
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
                    $bindParams[] = $headId;
                    $bindParams[] = $kraPointId;
                    $bindParams[] = $ratingMonth;
                    $bindParams[] = $normalizedCreatedAtForUpdate;
                    
                    $updateSelfRatingStmt->bind_param($paramTypes, ...$bindParams);
                    if (!$updateSelfRatingStmt->execute()) {
                        error_log("Failed to update self-rating - Head ID: $headId, KRA Point ID: $kraPointId, Error: " . $updateSelfRatingStmt->error);
                        throw new Exception("Failed to update self-rating: " . $updateSelfRatingStmt->error);
                    }
                }
            }
            
            $updateSelfRatingStmt->close();
        } else {
            // Insert mode: Save self-ratings as new monthly records (without deleting existing ones)
            // Check if columns exist
            $checkCommentsColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'comments'");
            $hasCommentsColumn = $checkCommentsColumn->num_rows > 0;
            
            $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'file_upload'");
            $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
            
            $checkAchievedColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'achieved'");
            $hasAchievedColumn = $checkAchievedColumn->num_rows > 0;
            
            $checkTimelineColumn = $conn->query("SHOW COLUMNS FROM head_kra_self_ratings LIKE 'timeline'");
            $hasTimelineColumn = $checkTimelineColumn->num_rows > 0;
            
            // Build INSERT query based on available columns
            $insertFields = ["head_id", "kra_point_id", "self_rating", "rating_month"];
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
            
            $insertQuery = "INSERT INTO head_kra_self_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
            $insertSelfRatingStmt = $conn->prepare($insertQuery);
            
            foreach ($taskWeights as $task) {
                $kraPointId = intval($task['taskId'] ?? 0);
                $selfRating = floatval($task['selfRating'] ?? 0);
                $comment = trim($task['comment'] ?? '');
                $achieved = isset($task['achieved']) && $task['achieved'] !== null ? floatval($task['achieved']) : null;
                $timeline = trim($task['timeline'] ?? '');
                
                if ($kraPointId > 0 && $selfRating > 0) {
                    $bindParams = [$headId, $kraPointId, $selfRating, $currentMonth];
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
                        error_log("Failed to insert self-rating - Head ID: $headId, KRA Point ID: $kraPointId, Error: " . $insertSelfRatingStmt->error);
                        throw new Exception("Failed to insert self-rating: " . $insertSelfRatingStmt->error);
                    }
                }
            }
            
            $insertSelfRatingStmt->close();
        }
        
        // Save to head_overall_ratings table
        // Get overall rating data from FormData or JSON
        $totalSelfRating = 0;
        $totalHodRating = 0;
        $starRating = 0;
        $hodStarRating = 0;
        $headName = '';
        
        if ($isFormData) {
            $totalSelfRating = floatval($_POST['totalSelfRating'] ?? 0);
            $starRating = floatval($_POST['starRating'] ?? 0);
            $headName = trim($_POST['headName'] ?? $_SESSION['username'] ?? '');
        }
        
        // If HOD is submitting, calculate HOD rating totals from taskWeights
        if ($isHodSubmitting) {
            foreach ($taskWeights as $task) {
                $totalHodRating += floatval($task['selfRating'] ?? 0); // Frontend sends as selfRating, but for HOD it's HOD rating
            }
            // Calculate HOD star rating (percentage / 20)
            if ($totalHodRating > 0) {
                $hodStarRating = $totalHodRating / 20;
            }
        } else {
            // Calculate star rating if not provided (percentage / 20)
            if ($starRating == 0 && $totalSelfRating > 0) {
                $starRating = $totalSelfRating / 20;
            }
        }
        
        // Get current date and month
        $ratingDate = date('Y-m-d');
        
        // Use ratingMonth from edit data if in edit mode or HOD submitting, otherwise use current month
        if (($isEditMode || $isHodSubmitting) && !empty($ratingMonth)) {
            // Normalize ratingMonth to YYYY-MM format (first 7 characters)
            $ratingMonth = substr($ratingMonth, 0, 7);
        } else {
            $ratingMonth = date('Y-m');
        }
        
        // Check if head_overall_ratings table exists
        $checkOverallTable = $conn->query("SHOW TABLES LIKE 'head_overall_ratings'");
        if ($checkOverallTable->num_rows > 0) {
            // Handle HOD submission separately
            if ($isHodSubmitting && $ratingMonth) {
                // HOD is submitting: Update HOD rating fields in existing row
                $checkHodPercentageColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'HOD_percentage'");
                $hasHodPercentageColumn = $checkHodPercentageColumn->num_rows > 0;
                
                $checkHodRatingColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'HOD_rating'");
                $hasHodRatingColumn = $checkHodRatingColumn->num_rows > 0;
                
                $checkHodFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'hod_file_upload'");
                $hasHodFileUploadColumn = $checkHodFileUploadColumn->num_rows > 0;
                
                if (!$hasHodPercentageColumn || !$hasHodRatingColumn) {
                    throw new Exception('HOD rating columns not found in head_overall_ratings table');
                }
                
                // Check if entry exists for this month (use created_at if available to uniquely identify row)
                // First check if created_at column exists in head_overall_ratings
                $checkCreatedAtColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'created_at'");
                $hasCreatedAtColumn = $checkCreatedAtColumn->num_rows > 0;
                
                $overallId = null;
                $existingRatingMonth = null;
                
                // If created_at is provided and column exists, try to match by created_at first (most specific)
                if ($createdAt && $hasCreatedAtColumn) {
                    // Normalize createdAt to MySQL datetime format
                    $normalizedCreatedAt = $createdAt;
                    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
                        $normalizedCreatedAt = date('Y-m-d H:i:s', strtotime($createdAt));
                        if ($normalizedCreatedAt === '1970-01-01 00:00:00' && is_numeric($createdAt)) {
                            $normalizedCreatedAt = date('Y-m-d H:i:s', $createdAt);
                        }
                    }
                    
                    // Try exact match with created_at (most specific)
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = ? LIMIT 1");
                    $checkOverallStmt->bind_param("iss", $headId, $ratingMonth, $normalizedCreatedAt);
                    $checkOverallStmt->execute();
                    $overallResult = $checkOverallStmt->get_result();
                    
                    if ($overallResult->num_rows > 0) {
                        $existingRow = $overallResult->fetch_assoc();
                        $overallId = intval($existingRow['id']);
                        $existingRatingMonth = $existingRow['rating_month'];
                        $overallResult->free_result();
                        $checkOverallStmt->close();
                        error_log("HOD Submission - Found overall rating entry by created_at. ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt");
                    } else {
                        $checkOverallStmt->close();
                    }
                }
                
                // If no match yet, try exact match with rating_month only
                if (!$overallId) {
                    $orderByClause = $hasCreatedAtColumn ? " ORDER BY created_at DESC" : "";
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND rating_month = ?" . $orderByClause . " LIMIT 1");
                    $checkOverallStmt->bind_param("is", $headId, $ratingMonth);
                    $checkOverallStmt->execute();
                    $overallResult = $checkOverallStmt->get_result();
                    
                    if ($overallResult->num_rows > 0) {
                        $existingRow = $overallResult->fetch_assoc();
                        $overallId = intval($existingRow['id']);
                        $existingRatingMonth = $existingRow['rating_month'];
                        $overallResult->free_result();
                        $checkOverallStmt->close();
                        error_log("HOD Submission - Found overall rating entry by rating_month (exact match). ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth");
                    } else {
                        $checkOverallStmt->close();
                    }
                }
                
                // If no exact match, try LIKE pattern (e.g., "2025-11" matches "2025-11" or "2025-11_2025-12")
                if (!$overallId) {
                    $orderByClause = $hasCreatedAtColumn ? " ORDER BY created_at DESC" : "";
                    $ratingMonthPattern = $ratingMonth . '%';
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND (rating_month = ? OR rating_month LIKE ? OR ? LIKE CONCAT(rating_month, '%'))" . $orderByClause . " LIMIT 1");
                    if (!$checkOverallStmt) {
                        error_log("Failed to prepare LIKE query - Error: " . $conn->error);
                    } else {
                        $checkOverallStmt->bind_param("isss", $headId, $ratingMonth, $ratingMonthPattern, $ratingMonth);
                        $checkOverallStmt->execute();
                        $overallResult = $checkOverallStmt->get_result();
                        
                        if ($overallResult->num_rows > 0) {
                            $existingRow = $overallResult->fetch_assoc();
                            $overallId = intval($existingRow['id']);
                            $existingRatingMonth = $existingRow['rating_month'];
                            $overallResult->free_result();
                            $checkOverallStmt->close();
                            error_log("HOD Submission - Found overall rating entry by rating_month (LIKE match). ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth");
                        } else {
                            $checkOverallStmt->close();
                        }
                    }
                }
                
                // If still no match, try matching first 7 characters (YYYY-MM format)
                if (!$overallId && strlen($ratingMonth) >= 7) {
                    $orderByClause = $hasCreatedAtColumn ? " ORDER BY created_at DESC" : "";
                    $yearMonth = substr($ratingMonth, 0, 7); // Get YYYY-MM part
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR LEFT(?, 7) = rating_month)" . $orderByClause . " LIMIT 1");
                    $checkOverallStmt->bind_param("isss", $headId, $yearMonth, $yearMonth, $ratingMonth);
                    $checkOverallStmt->execute();
                    $overallResult = $checkOverallStmt->get_result();
                    
                    if ($overallResult->num_rows > 0) {
                        $existingRow = $overallResult->fetch_assoc();
                        $overallId = intval($existingRow['id']);
                        $existingRatingMonth = $existingRow['rating_month'];
                        $overallResult->free_result();
                        $checkOverallStmt->close();
                        error_log("HOD Submission - Found overall rating entry by year-month (LEFT match). ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth");
                    } else {
                        $checkOverallStmt->close();
                    }
                }
                
                error_log("HOD Submission - Checking overall rating entry. Head ID: $headId, Rating Month: $ratingMonth, Created At: " . ($createdAt ?? 'NULL') . ", Overall ID: " . ($overallId ?? 'NULL') . ", Total HOD Rating: $totalHodRating, HOD Star Rating: $hodStarRating");
                
                if ($overallId) {
                    // Update existing entry with HOD rating fields
                    $updateFields = [];
                    $updateParams = [];
                    $paramTypes = "";
                    
                    if ($hasHodPercentageColumn) {
                        $updateFields[] = "HOD_percentage = ?";
                        $updateParams[] = $totalHodRating;
                        $paramTypes .= "d";
                    }
                    if ($hasHodRatingColumn) {
                        $updateFields[] = "HOD_rating = ?";
                        $updateParams[] = $hodStarRating;
                        $paramTypes .= "d";
                    }
                    if ($hasHodFileUploadColumn && !empty($fileUploadJson)) {
                        $updateFields[] = "hod_file_upload = ?";
                        $updateParams[] = $fileUploadJson;
                        $paramTypes .= "s";
                    }
                    // Also update rated_by and rated_by_name
                    $updateFields[] = "rated_by = ?";
                    $updateParams[] = $_SESSION['user_id'];
                    $paramTypes .= "i";
                    
                    // Check if Director is editing - add "Edited:" prefix
                    $currentUserRole = $_SESSION['role'] ?? '';
                    $ratedByName = $_SESSION['username'] ?? 'HOD';
                    // If Director is editing (edit mode), add "Edited:" prefix
                    if ($currentUserRole === 'Director' && $isEditMode) {
                        $ratedByName = 'Edited: ' . $ratedByName;
                    }
                    
                    $updateFields[] = "rated_by_name = ?";
                    $updateParams[] = $ratedByName;
                    $paramTypes .= "s";
                    
                    // Build WHERE clause - use specific id to update only the matched row
                    $whereClause = "WHERE id = ?";
                    $updateParams[] = $overallId; // Use the specific id to target only this row
                    $paramTypes .= "i";
                    
                    $updateQuery = "UPDATE head_overall_ratings SET " . implode(", ", $updateFields) . " " . $whereClause;
                    
                    error_log("HOD Submission - Updating overall rating. Query: " . $updateQuery);
                    error_log("HOD Submission - Update Params: " . print_r($updateParams, true));
                    error_log("HOD Submission - Param Types: " . $paramTypes);
                    
                    $updateOverallStmt = $conn->prepare($updateQuery);
                    
                    if (!$updateOverallStmt) {
                        error_log("Failed to prepare UPDATE query for overall rating - Error: " . $conn->error);
                        throw new Exception("Failed to prepare UPDATE query for overall rating: " . $conn->error);
                    }
                    
                    $updateOverallStmt->bind_param($paramTypes, ...$updateParams);
                    
                    if (!$updateOverallStmt->execute()) {
                        error_log("Failed to update HOD overall rating - Head ID: $headId, Rating Month: $ratingMonth, Total HOD Rating: $totalHodRating, Error: " . $updateOverallStmt->error);
                        throw new Exception("Failed to update HOD overall rating: " . $updateOverallStmt->error);
                    } else {
                        $affectedRows = $updateOverallStmt->affected_rows;
                        error_log("HOD Submission - Updated overall rating. Affected Rows: $affectedRows");
                    }
                    $updateOverallStmt->close();
                } else {
                    // Entry doesn't exist - create it first with Head's self-rating data
                    error_log("HOD Submission - No overall rating entry found. Creating new entry with Head's self-rating data. Head ID: $headId, Rating Month: $ratingMonth");
                    
                    // Fetch Head's self-rating data from head_kra_self_ratings
                    $headSelfRatingSql = "SELECT 
                                         SUM(COALESCE(self_rating, 0)) as total_self_rating,
                                         COUNT(*) as kra_count
                                         FROM head_kra_self_ratings 
                                         WHERE head_id = ? AND rating_month = ? AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = ?";
                    $headSelfRatingStmt = $conn->prepare($headSelfRatingSql);
                    $headSelfRatingStmt->bind_param("iss", $headId, $ratingMonth, $createdAt);
                    $headSelfRatingStmt->execute();
                    $headSelfRatingResult = $headSelfRatingStmt->get_result();
                    $headSelfRatingRow = $headSelfRatingResult->fetch_assoc();
                    $headSelfRatingStmt->close();
                    
                    $headTotalSelfRating = $headSelfRatingRow ? floatval($headSelfRatingRow['total_self_rating']) : 0;
                    $headStarRating = $headTotalSelfRating > 0 ? ($headTotalSelfRating / 20) : 0;
                    
                    // Get Head name
                    $headNameSql = "SELECT name FROM users WHERE id = ?";
                    $headNameStmt = $conn->prepare($headNameSql);
                    $headNameStmt->bind_param("i", $headId);
                    $headNameStmt->execute();
                    $headNameResult = $headNameStmt->get_result();
                    $headNameRow = $headNameResult->fetch_assoc();
                    $headName = $headNameRow ? $headNameRow['name'] : 'Head User';
                    $headNameStmt->close();
                    
                    // Create new entry with Head's self-rating data and HOD rating data
                    $ratingDate = date('Y-m-d');
                    $insertFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month"];
                    $insertValues = ["?", "?", "?", "?", "?", "?"];
                    $insertParams = [$headId, $headName, $headTotalSelfRating, $headStarRating, $ratingDate, $ratingMonth];
                    $paramTypes = "isddsd";
                    
                    if ($hasHodPercentageColumn) {
                        $insertFields[] = "HOD_percentage";
                        $insertValues[] = "?";
                        $insertParams[] = $totalHodRating;
                        $paramTypes .= "d";
                    }
                    if ($hasHodRatingColumn) {
                        $insertFields[] = "HOD_rating";
                        $insertValues[] = "?";
                        $insertParams[] = $hodStarRating;
                        $paramTypes .= "d";
                    }
                    if ($hasHodFileUploadColumn && !empty($fileUploadJson)) {
                        $insertFields[] = "hod_file_upload";
                        $insertValues[] = "?";
                        $insertParams[] = $fileUploadJson;
                        $paramTypes .= "s";
                    }
                    $insertFields[] = "rated_by";
                    $insertValues[] = "?";
                    $insertParams[] = $_SESSION['user_id'];
                    $paramTypes .= "i";
                    
                    // Check if Director is editing - add "Edited:" prefix
                    $currentUserRole = $_SESSION['role'] ?? '';
                    $ratedByName = $_SESSION['username'] ?? 'HOD';
                    // If Director is editing (edit mode), add "Edited:" prefix
                    if ($currentUserRole === 'Director' && $isEditMode) {
                        $ratedByName = 'Edited: ' . $ratedByName;
                    }
                    
                    $insertFields[] = "rated_by_name";
                    $insertValues[] = "?";
                    $insertParams[] = $ratedByName;
                    $paramTypes .= "s";
                    
                    $insertQuery = "INSERT INTO head_overall_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
                    
                    error_log("HOD Submission - Inserting overall rating. Query: " . $insertQuery);
                    error_log("HOD Submission - Insert Params: " . print_r($insertParams, true));
                    
                    $insertOverallStmt = $conn->prepare($insertQuery);
                    
                    if (!$insertOverallStmt) {
                        error_log("Failed to prepare INSERT query for overall rating - Error: " . $conn->error);
                        throw new Exception("Failed to prepare INSERT query for overall rating: " . $conn->error);
                    }
                    
                    $insertOverallStmt->bind_param($paramTypes, ...$insertParams);
                    
                    if (!$insertOverallStmt->execute()) {
                        error_log("Failed to insert HOD overall rating - Head ID: $headId, Rating Month: $ratingMonth, Error: " . $insertOverallStmt->error);
                        throw new Exception("Failed to insert HOD overall rating: " . $insertOverallStmt->error);
                    } else {
                        $insertId = $insertOverallStmt->insert_id;
                        error_log("HOD Submission - Inserted overall rating. Insert ID: $insertId");
                    }
                    $insertOverallStmt->close();
                }
                // Note: $checkOverallStmt is already closed in individual if blocks above
            } else if ($isEditMode && $ratingMonth && $createdAt) {
                // Update existing entry for this specific entry (using created_at to identify unique row)
                // Check if created_at column exists in head_overall_ratings table
                $checkCreatedAtColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'created_at'");
                $hasCreatedAtColumn = $checkCreatedAtColumn->num_rows > 0;
                
                // Normalize createdAt to MySQL datetime format
                $normalizedCreatedAt = $createdAt;
                if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $createdAt)) {
                    $normalizedCreatedAt = date('Y-m-d H:i:s', strtotime($createdAt));
                    if ($normalizedCreatedAt === '1970-01-01 00:00:00') {
                        // If conversion failed, try to extract from timestamp format
                        if (is_numeric($createdAt)) {
                            $normalizedCreatedAt = date('Y-m-d H:i:s', $createdAt);
                        }
                    }
                }
                
                // Normalize ratingMonth to YYYY-MM format
                $ratingMonth = substr($ratingMonth, 0, 7);
                
                // Try to find the specific entry using multiple matching strategies (similar to HOD submission)
                $overallId = null;
                $existingRatingMonth = null;
                
                error_log("Head Edit Mode - Looking for overall rating. Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt");
                
                // Strategy 1: Try to find by exact created_at with flexible month matching (MOST IMPORTANT)
                if ($hasCreatedAtColumn && $normalizedCreatedAt) {
                    $likePattern = $ratingMonth . '%';
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings 
                                                        WHERE user_id = ? 
                                                        AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR rating_month LIKE ?)
                                                        AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') = DATE_FORMAT(?, '%Y-%m-%d %H:%i:%s')
                                                        LIMIT 1");
                    if ($checkOverallStmt) {
                        $checkOverallStmt->bind_param("issss", $headId, $ratingMonth, $ratingMonth, $likePattern, $normalizedCreatedAt);
                        $checkOverallStmt->execute();
                        $overallResult = $checkOverallStmt->get_result();
                        
                        if ($overallResult->num_rows > 0) {
                            $existingRow = $overallResult->fetch_assoc();
                            $overallId = intval($existingRow['id']);
                            $existingRatingMonth = $existingRow['rating_month'];
                            $overallResult->free_result();
                            $checkOverallStmt->close();
                            error_log("Head Edit Mode - Found overall rating entry by exact created_at. ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt");
                        } else {
                            $checkOverallStmt->close();
                        }
                    }
                }
                
                // Strategy 2: Try closest created_at match (same date, find closest time) with flexible month matching
                if (!$overallId && $hasCreatedAtColumn && $normalizedCreatedAt) {
                    $likePattern = $ratingMonth . '%';
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings 
                                                        WHERE user_id = ? 
                                                        AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR rating_month LIKE ?)
                                                        AND DATE(created_at) = DATE(?)
                                                        ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC
                                                        LIMIT 1");
                    if ($checkOverallStmt) {
                        $checkOverallStmt->bind_param("isssss", $headId, $ratingMonth, $ratingMonth, $likePattern, $normalizedCreatedAt, $normalizedCreatedAt);
                        $checkOverallStmt->execute();
                        $overallResult = $checkOverallStmt->get_result();
                        
                        if ($overallResult->num_rows > 0) {
                            $existingRow = $overallResult->fetch_assoc();
                            $overallId = intval($existingRow['id']);
                            $existingRatingMonth = $existingRow['rating_month'];
                            $overallResult->free_result();
                            $checkOverallStmt->close();
                            error_log("Head Edit Mode - Found overall rating entry by closest created_at. ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt");
                        } else {
                            $checkOverallStmt->close();
                        }
                    }
                }
                
                // Strategy 3: Try exact match with rating_month only (order by created_at DESC to get latest) - fallback only
                if (!$overallId) {
                    $orderByClause = $hasCreatedAtColumn ? " ORDER BY created_at DESC" : " ORDER BY id DESC";
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND rating_month = ?" . $orderByClause . " LIMIT 1");
                    if ($checkOverallStmt) {
                        $checkOverallStmt->bind_param("is", $headId, $ratingMonth);
                        $checkOverallStmt->execute();
                        $overallResult = $checkOverallStmt->get_result();
                        
                        if ($overallResult->num_rows > 0) {
                            $existingRow = $overallResult->fetch_assoc();
                            $overallId = intval($existingRow['id']);
                            $existingRatingMonth = $existingRow['rating_month'];
                            $overallResult->free_result();
                            $checkOverallStmt->close();
                            error_log("Head Edit Mode - Found overall rating entry by rating_month (exact match). ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth");
                        } else {
                            $checkOverallStmt->close();
                        }
                    }
                }
                
                // Strategy 3: Try LIKE pattern (e.g., "2025-11" matches "2025-11" or "2025-11_2025-12")
                if (!$overallId) {
                    $orderByClause = $hasCreatedAtColumn ? " ORDER BY created_at DESC" : " ORDER BY id DESC";
                    $ratingMonthPattern = $ratingMonth . '%';
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND (rating_month = ? OR rating_month LIKE ? OR ? LIKE CONCAT(rating_month, '%'))" . $orderByClause . " LIMIT 1");
                    if ($checkOverallStmt) {
                        $checkOverallStmt->bind_param("isss", $headId, $ratingMonth, $ratingMonthPattern, $ratingMonth);
                        $checkOverallStmt->execute();
                        $overallResult = $checkOverallStmt->get_result();
                        
                        if ($overallResult->num_rows > 0) {
                            $existingRow = $overallResult->fetch_assoc();
                            $overallId = intval($existingRow['id']);
                            $existingRatingMonth = $existingRow['rating_month'];
                            $overallResult->free_result();
                            $checkOverallStmt->close();
                            error_log("Head Edit Mode - Found overall rating entry by rating_month (LIKE match). ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth");
                        } else {
                            $checkOverallStmt->close();
                        }
                    }
                }
                
                // Strategy 4: Try matching first 7 characters (YYYY-MM format)
                if (!$overallId && strlen($ratingMonth) >= 7) {
                    $orderByClause = $hasCreatedAtColumn ? " ORDER BY created_at DESC" : " ORDER BY id DESC";
                    $yearMonth = substr($ratingMonth, 0, 7);
                    $checkOverallStmt = $conn->prepare("SELECT id, rating_month FROM head_overall_ratings WHERE user_id = ? AND (rating_month = ? OR LEFT(rating_month, 7) = ? OR LEFT(?, 7) = rating_month)" . $orderByClause . " LIMIT 1");
                    if ($checkOverallStmt) {
                        $checkOverallStmt->bind_param("isss", $headId, $yearMonth, $yearMonth, $ratingMonth);
                        $checkOverallStmt->execute();
                        $overallResult = $checkOverallStmt->get_result();
                        
                        if ($overallResult->num_rows > 0) {
                            $existingRow = $overallResult->fetch_assoc();
                            $overallId = intval($existingRow['id']);
                            $existingRatingMonth = $existingRow['rating_month'];
                            $overallResult->free_result();
                            $checkOverallStmt->close();
                            error_log("Head Edit Mode - Found overall rating entry by year-month (LEFT match). ID: $overallId, Head ID: $headId, Rating Month: $ratingMonth");
                        } else {
                            $checkOverallStmt->close();
                        }
                    }
                }
                
                error_log("Head Edit Mode - Checking overall rating entry. Head ID: $headId, Rating Month: $ratingMonth, Created At: $normalizedCreatedAt, Overall ID: " . ($overallId ?? 'NULL'));
                
                if ($overallId) {
                    
                    // Update existing entry - only update self-rating fields, preserve HOD rating columns
                    $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'file_upload'");
                    $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
                    
                    $updateFields = ["self_percentage = ?", "star_rating = ?", "user_name = ?"];
                    $updateParams = [$totalSelfRating, $starRating, $headName];
                    $paramTypes = "dds";
                    
                    if ($hasFileUploadColumn) {
                        $updateFields[] = "file_upload = ?";
                        $updateParams[] = $fileUploadJson;
                        $paramTypes .= "s";
                    }
                    
                    // Note: We do NOT update HOD rating columns (hod_rating, hod_percentage) 
                    // These are set by HOD and should remain unchanged when Head edits their self-rating
                    
                    // Build WHERE clause using id to ensure only specific row is updated
                    $whereClause = "WHERE id = ?";
                    $updateParams[] = $overallId;
                    $paramTypes .= "i";
                    
                    $updateQuery = "UPDATE head_overall_ratings SET " . implode(", ", $updateFields) . " " . $whereClause;
                    
                    error_log("Head Edit Mode - Updating overall rating. Query: " . $updateQuery);
                    error_log("Head Edit Mode - Update Params: " . print_r($updateParams, true));
                    
                    $updateOverallStmt = $conn->prepare($updateQuery);
                    
                    if (!$updateOverallStmt) {
                        error_log("Failed to prepare UPDATE query for overall rating (Head edit mode) - Error: " . $conn->error);
                        throw new Exception("Failed to prepare UPDATE query for overall rating: " . $conn->error);
                    }
                    
                    $updateOverallStmt->bind_param($paramTypes, ...$updateParams);
                    
                    if (!$updateOverallStmt->execute()) {
                        error_log("Failed to update overall rating - Head ID: $headId, Rating Month: $ratingMonth, Overall ID: $overallId, Error: " . $updateOverallStmt->error);
                        throw new Exception("Failed to update overall rating: " . $updateOverallStmt->error);
                    } else {
                        $affectedRows = $updateOverallStmt->affected_rows;
                        error_log("Head Edit Mode - Updated overall rating. Affected Rows: $affectedRows");
                    }
                    $updateOverallStmt->close();
                } else {
                    // Entry not found - this should not happen in edit mode, but if it does, create it
                    error_log("Head Edit Mode - No overall rating entry found. Creating new entry. Head ID: $headId, Rating Month: $ratingMonth");
                    
                    $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'file_upload'");
                    $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
                    
                    $insertFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month"];
                    $insertValues = ["?", "?", "?", "?", "?", "?"];
                    $insertParams = [$headId, $headName, $totalSelfRating, $starRating, $ratingDate, $ratingMonth];
                    $paramTypes = "isddsd";
                    
                    if ($hasFileUploadColumn) {
                        $insertFields[] = "file_upload";
                        $insertValues[] = "?";
                        $insertParams[] = $fileUploadJson;
                        $paramTypes .= "s";
                    }
                    
                    $insertQuery = "INSERT INTO head_overall_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
                    
                    error_log("Head Edit Mode - Inserting overall rating. Query: " . $insertQuery);
                    
                    $insertOverallStmt = $conn->prepare($insertQuery);
                    
                    if (!$insertOverallStmt) {
                        error_log("Failed to prepare INSERT query for overall rating (Head edit mode) - Error: " . $conn->error);
                        throw new Exception("Failed to prepare INSERT query for overall rating: " . $conn->error);
                    }
                    
                    $insertOverallStmt->bind_param($paramTypes, ...$insertParams);
                    
                    if (!$insertOverallStmt->execute()) {
                        error_log("Failed to insert overall rating (Head edit mode) - Head ID: $headId, Rating Month: $ratingMonth, Error: " . $insertOverallStmt->error);
                        throw new Exception("Failed to insert overall rating: " . $insertOverallStmt->error);
                    } else {
                        $insertId = $insertOverallStmt->insert_id;
                        error_log("Head Edit Mode - Inserted overall rating. Insert ID: $insertId");
                    }
                    $insertOverallStmt->close();
                }
            } else {
                // Insert new entry (not edit mode) - HOD rating columns are NOT included (will default to NULL)
                // Only HOD can set these values later
                $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM head_overall_ratings LIKE 'file_upload'");
                $hasFileUploadColumn = $checkFileUploadColumn->num_rows > 0;
                
                $insertFields = ["user_id", "user_name", "self_percentage", "star_rating", "rating_date", "rating_month"];
                $insertValues = ["?", "?", "?", "?", "?", "?"];
                $insertParams = [$headId, $headName, $totalSelfRating, $starRating, $ratingDate, $ratingMonth];
                $paramTypes = "isddsd";
                
                if ($hasFileUploadColumn) {
                    $insertFields[] = "file_upload";
                    $insertValues[] = "?";
                    $insertParams[] = $fileUploadJson;
                    $paramTypes .= "s";
                }
                
                // Note: HOD rating columns are NOT included - they will default to NULL
                // Only HOD can set these values later
                
                $insertQuery = "INSERT INTO head_overall_ratings (" . implode(", ", $insertFields) . ") VALUES (" . implode(", ", $insertValues) . ")";
                $insertOverallStmt = $conn->prepare($insertQuery);
                $insertOverallStmt->bind_param($paramTypes, ...$insertParams);
                
                if (!$insertOverallStmt->execute()) {
                    error_log("Failed to insert overall rating (new entry) - Head ID: $headId, Rating Month: $ratingMonth, Error: " . $insertOverallStmt->error);
                    throw new Exception("Failed to insert overall rating: " . $insertOverallStmt->error);
                }
                $insertOverallStmt->close();
            }
        }
        
        // Commit transaction
        $conn->commit();
        
        // Set success message based on who is submitting
        if ($isHodSubmitting) {
            $successMessage = 'HOD Rating saved successfully!';
        } else {
            $successMessage = $isEditMode 
                ? 'KRA Rating updated successfully!'
                : 'KRA Rating weights have been fixed successfully!';
        }
        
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
    // Log error for debugging
    error_log("save_head_fix_kra_rating.php Error: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    error_log("POST data: " . print_r($_POST, true));
    error_log("Is HOD submitting: " . (isset($isHodSubmitting) ? ($isHodSubmitting ? 'YES' : 'NO') : 'NOT SET'));
    error_log("Head ID: " . (isset($headId) ? $headId : 'NOT SET'));
    error_log("Session User ID: " . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'NOT SET'));
    error_log("Rating Month: " . (isset($ratingMonth) ? $ratingMonth : 'NOT SET'));
    error_log("Created At: " . (isset($createdAt) ? $createdAt : 'NOT SET'));
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error_details' => $e->getMessage()
    ]);
}

if (isset($conn)) {
    $conn->close();
}
?>

