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
    $isFormData = isset($_POST['hodId']) || isset($_FILES['files']);
    
    if ($isFormData) {
        // FormData submission (with file upload)
        $hodId = intval($_POST['hodId'] ?? 0);
        $ratingMonth = $_POST['ratingMonth'] ?? '';
        $createdAt = $_POST['createdAt'] ?? null;
        $directorRatingsJson = $_POST['directorRatings'] ?? '[]';
        $ratings = json_decode($directorRatingsJson, true) ?? [];
        $totalDirectorRating = floatval($_POST['totalDirectorRating'] ?? 0);
        $starRating = floatval($_POST['starRating'] ?? 0);
        $hodName = trim($_POST['hodName'] ?? '');
    } else {
        // JSON submission (backward compatibility)
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['hod_id']) || !isset($input['rating_month']) || !isset($input['ratings'])) {
            throw new Exception('Missing required parameters');
        }

        $hodId = intval($input['hod_id']);
        $ratingMonth = $input['rating_month'];
        $createdAt = $input['created_at'] ?? null;
        $ratings = $input['ratings'];
        $totalDirectorRating = 0;
        $starRating = 0;
        $hodName = '';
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

    // Check if hod_kra_self_ratings table exists
    $checkTable = $conn->query("SHOW TABLES LIKE 'hod_kra_self_ratings'");
    if ($checkTable->num_rows == 0) {
        throw new Exception('hod_kra_self_ratings table does not exist');
    }

    // Check if fixed_kra_points exist for this HOD
    $checkFixedKra = $conn->prepare("SELECT COUNT(*) as count FROM fixed_kra_points WHERE hod_id = ? AND is_fixed = 1");
    $checkFixedKra->bind_param("i", $hodId);
    $checkFixedKra->execute();
    $fixedKraResult = $checkFixedKra->get_result();
    $fixedKraRow = $fixedKraResult->fetch_assoc();
    $checkFixedKra->close();

    if ($fixedKraRow['count'] == 0) {
        throw new Exception('No fixed KRA points found for this HOD');
    }

    // Check if director_rating column exists, if not add it
    $checkColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'director_rating'");
    if ($checkColumn->num_rows == 0) {
        $alterTable = "ALTER TABLE hod_kra_self_ratings ADD COLUMN director_rating DECIMAL(5,2) NULL COMMENT 'Director rating percentage (0-100)' AFTER self_rating";
        $conn->query($alterTable);
    }
    
    // Check if director_comments column exists
    $checkDirectorCommentsColumn = $conn->query("SHOW COLUMNS FROM hod_kra_self_ratings LIKE 'director_comments'");
    $hasDirectorCommentsColumn = $checkDirectorCommentsColumn->num_rows > 0;
    
    // Prepare statements for checking existence and updating/inserting
    // If created_at is provided, use it to match specific entry; otherwise match by month only
    if ($createdAt) {
        $checkStmt = $conn->prepare("SELECT id, self_rating FROM hod_kra_self_ratings WHERE hod_id = ? AND kra_point_id = ? AND rating_month = ? AND created_at = ?");
    } else {
        $checkStmt = $conn->prepare("SELECT id, self_rating FROM hod_kra_self_ratings WHERE hod_id = ? AND kra_point_id = ? AND rating_month = ? ORDER BY created_at DESC LIMIT 1");
    }
    
    $successCount = 0;
    foreach ($ratings as $rating) {
        $kraPointId = intval($rating['kra_point_id']);
        $directorRating = floatval($rating['director_rating']);
        $directorComment = isset($rating['director_comment']) ? trim($rating['director_comment']) : '';
        
        // Get KRA name, matrix, target, and weightage from rating data (if provided)
        $kraName = isset($rating['kra_name']) ? trim($rating['kra_name']) : null;
        $matrix = isset($rating['matrix']) ? trim($rating['matrix']) : null;
        $target = isset($rating['target']) ? trim($rating['target']) : null;
        $weightage = isset($rating['weightage']) ? floatval($rating['weightage']) : null;
        
        // Update fixed_kra_points table if new values are provided
        if ($kraName !== null || $matrix !== null || $target !== null || $weightage !== null) {
            $updateFields = [];
            $updateParams = [];
            $updateTypes = '';
            
            if ($kraName !== null) {
                $updateFields[] = "kra_name = ?";
                $updateParams[] = $kraName;
                $updateTypes .= 's';
            }
            if ($matrix !== null) {
                $updateFields[] = "matrix = ?";
                $updateParams[] = $matrix;
                $updateTypes .= 's';
            }
            if ($target !== null) {
                $updateFields[] = "target = ?";
                $updateParams[] = $target;
                $updateTypes .= 's';
            }
            if ($weightage !== null) {
                $updateFields[] = "rating_weight = ?";
                $updateParams[] = $weightage;
                $updateTypes .= 'd';
            }
            
            if (!empty($updateFields)) {
                $updateParams[] = $hodId;
                $updateParams[] = $kraPointId;
                $updateTypes .= 'ii';
                
                $updateFixedKraStmt = $conn->prepare("UPDATE fixed_kra_points SET " . implode(", ", $updateFields) . " WHERE hod_id = ? AND kra_point_id = ?");
                $updateFixedKraStmt->bind_param($updateTypes, ...$updateParams);
                $updateFixedKraStmt->execute();
                $updateFixedKraStmt->close();
            }
        }
        
        // Get current weightage for validation (after potential update)
        $weightStmt = $conn->prepare("SELECT rating_weight FROM fixed_kra_points WHERE hod_id = ? AND kra_point_id = ?");
        $weightStmt->bind_param("ii", $hodId, $kraPointId);
        $weightStmt->execute();
        $weightResult = $weightStmt->get_result();
        $weightRow = $weightResult->fetch_assoc();
        $weightStmt->close();
        
        if ($weightRow && $directorRating > floatval($weightRow['rating_weight'])) {
            continue; // Skip if rating exceeds weightage
        }
        
        // Check if record exists for this HOD, KRA point, month, and optionally created_at
        if ($createdAt) {
            $checkStmt->bind_param("iiss", $hodId, $kraPointId, $ratingMonth, $createdAt);
        } else {
            $checkStmt->bind_param("iis", $hodId, $kraPointId, $ratingMonth);
        }
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $existingRecord = $checkResult->fetch_assoc();
        
        if ($existingRecord) {
            // Record exists - UPDATE director_rating and director_comments (preserve self_rating)
            $recordId = $existingRecord['id'];
            
            if ($hasDirectorCommentsColumn) {
                $updateStmt = $conn->prepare("UPDATE hod_kra_self_ratings SET director_rating = ?, director_comments = ? WHERE id = ?");
                $updateStmt->bind_param("dsi", $directorRating, $directorComment, $recordId);
            } else {
                $updateStmt = $conn->prepare("UPDATE hod_kra_self_ratings SET director_rating = ? WHERE id = ?");
                $updateStmt->bind_param("di", $directorRating, $recordId);
            }
            
            if ($updateStmt->execute()) {
                $successCount++;
            } else {
                error_log("Update failed: " . $updateStmt->error);
            }
            $updateStmt->close();
        } else {
            // Record doesn't exist - INSERT new record with director_rating (self_rating = 0)
            if ($directorRating > 0) {
                $insertCreatedAt = $createdAt ? $createdAt : date('Y-m-d H:i:s');
                if ($hasDirectorCommentsColumn) {
                    $insertStmt = $conn->prepare("INSERT INTO hod_kra_self_ratings (hod_id, kra_point_id, director_rating, rating_month, self_rating, director_comments, created_at) VALUES (?, ?, ?, ?, 0, ?, ?)");
                    $insertStmt->bind_param("iidsss", $hodId, $kraPointId, $directorRating, $ratingMonth, $directorComment, $insertCreatedAt);
                } else {
                    $insertStmt = $conn->prepare("INSERT INTO hod_kra_self_ratings (hod_id, kra_point_id, director_rating, rating_month, self_rating, created_at) VALUES (?, ?, ?, ?, 0, ?)");
                    $insertStmt->bind_param("iidss", $hodId, $kraPointId, $directorRating, $ratingMonth, $insertCreatedAt);
                }
                if ($insertStmt->execute()) {
                    $successCount++;
                }
                $insertStmt->close();
            }
        }
    }
    
    $checkStmt->close();
    
    // Save to hod_overall_ratings table if FormData submission
    if ($isFormData && $totalDirectorRating > 0) {
        // Check if hod_overall_ratings table exists
        $checkOverallTable = $conn->query("SHOW TABLES LIKE 'hod_overall_ratings'");
        if ($checkOverallTable->num_rows > 0) {
            // Normalize rating_month format - extract year if it's in YYYY-MM format, or use as-is
            $normalizedRatingMonth = $ratingMonth;
            if (preg_match('/^(\d{4})-\d{2}$/', $ratingMonth, $matches)) {
                // If format is YYYY-MM, extract just year for matching
                $normalizedRatingMonth = $matches[1];
            }
            
            // Check if entry already exists for this month (try both formats)
            $checkOverallStmt = $conn->prepare("SELECT id FROM hod_overall_ratings WHERE user_id = ? AND (rating_month = ? OR rating_month = ? OR rating_month LIKE ?)");
            $ratingMonthLike = $normalizedRatingMonth . '%';
            $checkOverallStmt->bind_param("isss", $hodId, $ratingMonth, $normalizedRatingMonth, $ratingMonthLike);
            $checkOverallStmt->execute();
            $overallResult = $checkOverallStmt->get_result();
            
            $ratingDate = date('Y-m-d');
            
            // Get the actual rating_month from database if found
            $actualRatingMonth = $ratingMonth;
            if ($overallResult->num_rows > 0) {
                $row = $overallResult->fetch_assoc();
                $overallResult->data_seek(0); // Reset pointer
                // Get actual rating_month from database
                $getMonthStmt = $conn->prepare("SELECT rating_month FROM hod_overall_ratings WHERE id = ?");
                $getMonthStmt->bind_param("i", $row['id']);
                $getMonthStmt->execute();
                $monthResult = $getMonthStmt->get_result();
                if ($monthRow = $monthResult->fetch_assoc()) {
                    $actualRatingMonth = $monthRow['rating_month'];
                }
                $getMonthStmt->close();
                $overallResult->data_seek(0); // Reset pointer again for next check
            }
            
            // Check if director_file_upload column exists
            $checkDirectorFileUploadColumn = $conn->query("SHOW COLUMNS FROM hod_overall_ratings LIKE 'director_file_upload'");
            $hasDirectorFileUploadColumn = $checkDirectorFileUploadColumn->num_rows > 0;
            
            if ($overallResult->num_rows > 0) {
                // Update existing entry - same row where HOD saved self-rating
                // Use the actual rating_month from database to ensure exact match
                if ($hasDirectorFileUploadColumn) {
                    $updateOverallStmt = $conn->prepare("UPDATE hod_overall_ratings SET Director_percentage = ?, Director_rating = ?, director_file_upload = ? WHERE user_id = ? AND rating_month = ?");
                    $updateOverallStmt->bind_param("ddsis", $totalDirectorRating, $starRating, $fileUploadJson, $hodId, $actualRatingMonth);
                } else {
                    $updateOverallStmt = $conn->prepare("UPDATE hod_overall_ratings SET Director_percentage = ?, Director_rating = ? WHERE user_id = ? AND rating_month = ?");
                    $updateOverallStmt->bind_param("ddis", $totalDirectorRating, $starRating, $hodId, $actualRatingMonth);
                }
                
                if ($updateOverallStmt->execute()) {
                    error_log("Successfully updated Director rating for HOD ID: $hodId, Month: $ratingMonth");
                } else {
                    error_log("Failed to update overall rating: " . $updateOverallStmt->error);
                }
                $updateOverallStmt->close();
            } else {
                // Insert new entry
                if ($hasDirectorFileUploadColumn) {
                    $insertOverallStmt = $conn->prepare("INSERT INTO hod_overall_ratings (user_id, user_name, Director_percentage, Director_rating, rating_date, rating_month, director_file_upload) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $insertOverallStmt->bind_param("isddsds", $hodId, $hodName, $totalDirectorRating, $starRating, $ratingDate, $ratingMonth, $fileUploadJson);
                } else {
                    $insertOverallStmt = $conn->prepare("INSERT INTO hod_overall_ratings (user_id, user_name, Director_percentage, Director_rating, rating_date, rating_month) VALUES (?, ?, ?, ?, ?, ?)");
                    $insertOverallStmt->bind_param("isddsd", $hodId, $hodName, $totalDirectorRating, $starRating, $ratingDate, $ratingMonth);
                }
                
                if (!$insertOverallStmt->execute()) {
                    error_log("Failed to insert overall rating: " . $insertOverallStmt->error);
                }
                $insertOverallStmt->close();
            }
            $checkOverallStmt->close();
        }
    }

    if ($successCount > 0) {
        echo json_encode([
            'success' => true,
            'message' => "Director ratings saved successfully for {$successCount} KRA points",
            'saved_count' => $successCount
        ]);
    } else {
        throw new Exception('No ratings were saved');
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

