<?php
// Completely suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 0);

// Set JSON header immediately
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Start output buffering to catch any unexpected output
ob_start();

try {
    // Start session for user data
    session_start();
    
    // Include database connection
    require_once 'db.php';

    // Check if request contains files (FormData) or JSON
    $data = [];
    if (!empty($_FILES)) {
        // FormData submission - extract from POST
        $data = $_POST;
        // Parse JSON fields
        if (isset($data['ratings']) && is_string($data['ratings'])) {
            $data['ratings'] = json_decode($data['ratings'], true) ?? [];
        }
    } else {
        // JSON submission - parse from input
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    }

    if (!$data) {
        error_log("Update Rating Error: Invalid data received");
        throw new Exception("Invalid data received");
    }
    
    error_log("Update Rating Debug: Received data: " . print_r($data, true));

    // Extract data
    $rating_id_raw = $data['rating_id'] ?? $data['existing_rating_id'] ?? $data['edit_rating_id'] ?? null;
    
    // Extract numeric part from rating ID (e.g., "rating_335" -> "335")
    $rating_id = null;
    if ($rating_id_raw) {
        if (is_numeric($rating_id_raw)) {
            $rating_id = (int)$rating_id_raw;
        } else if (strpos($rating_id_raw, 'rating_') === 0) {
            $rating_id = (int)substr($rating_id_raw, 7); // Remove "rating_" prefix
        } else {
            $rating_id = (int)$rating_id_raw;
        }
    }
    
    error_log("Update Rating Debug: Original rating_id: $rating_id_raw, Extracted rating_id: $rating_id");
    $employee_id = $data['employee_id'] ?? null;
    $employee_name = $data['employee_name'] ?? null;
    $total_percentage = isset($data['total_percentage']) ? (is_numeric($data['total_percentage']) ? floatval($data['total_percentage']) : 0) : 0;
    $rating_date = $data['rating_date'] ?? date('Y-m-d');
    $rated_by = $data['rated_by'] ?? null;
    $rated_by_name = $data['rated_by_name'] ?? null;
    $hod_rating = isset($data['hod_rating']) ? (is_numeric($data['hod_rating']) ? floatval($data['hod_rating']) : null) : null;
    $is_hr_rating = isset($data['is_hr_rating']) ? ($data['is_hr_rating'] === '1' || $data['is_hr_rating'] === true || $data['is_hr_rating'] === 1) : true;
    $tasks = $data['tasks'] ?? [];

    // Validate required fields
    if (!$rating_id || !$employee_id || !$employee_name) {
        error_log("Update Rating Error: Missing required fields - rating_id: $rating_id, employee_id: $employee_id, employee_name: $employee_name");
        throw new Exception("Rating ID, Employee ID and name are required");
    }
    
    error_log("Update Rating Debug: Processing update for rating_id: $rating_id, employee_id: $employee_id, employee_name: $employee_name, total_percentage: $total_percentage");

    // Calculate star rating (percentage to stars)
    $star_rating = round($total_percentage / 20, 1);

    // Begin transaction
    $conn->begin_transaction();

    // Update the main rating record
    error_log("Update Rating Debug: About to update rating with ID: $rating_id, is_hr_rating: " . ($is_hr_rating ? 'true' : 'false'));
    
    if ($is_hr_rating) {
        // Update HR rating
        error_log("Update Rating Debug: Updating HR rating");
        
        // Check if hr_percentage column exists
        $check_column = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
        $has_hr_percentage = $check_column->num_rows > 0;
        
        if ($has_hr_percentage) {
            // Update with hr_percentage column
            $stmt = $conn->prepare("UPDATE ratings SET 
                employee_id = ?, 
                employee_name = ?, 
                total_percentage = ?, 
                hr_percentage = ?,
                hr_star_rating = ?,
                star_rating = ?, 
                rating_date = ?, 
                rated_by = ?, 
                rated_by_name = ? 
                WHERE id = ?");
            $stmt->bind_param("ssddddsssi", $employee_id, $employee_name, $total_percentage, $total_percentage, $star_rating, $star_rating, $rating_date, $rated_by, $rated_by_name, $rating_id);
        } else {
            // Update without hr_percentage column (fallback)
        $stmt = $conn->prepare("UPDATE ratings SET 
            employee_id = ?, 
            employee_name = ?, 
            total_percentage = ?, 
            star_rating = ?, 
            rating_date = ?, 
            rated_by = ?, 
            rated_by_name = ? 
            WHERE id = ?");
        $stmt->bind_param("ssdssssi", $employee_id, $employee_name, $total_percentage, $star_rating, $rating_date, $rated_by, $rated_by_name, $rating_id);
        }
    } else {
        // Update HOD self-rating
        error_log("Update Rating Debug: Updating HOD self-rating");
        $stmt = $conn->prepare("UPDATE ratings SET 
            employee_id = ?, 
            employee_name = ?, 
            total_percentage = ?, 
            star_rating = ?, 
            rating_date = ? 
            WHERE id = ? AND rated_by = employee_id");
        $stmt->bind_param("ssdssi", $employee_id, $employee_name, $total_percentage, $star_rating, $rating_date, $rating_id);
    }
    
    $result = $stmt->execute();
    error_log("Update Rating Debug: Query executed, result: " . ($result ? 'true' : 'false'));
    
    if (!$result) {
        error_log("Update Rating Debug: Query failed with error: " . $stmt->error);
        throw new Exception("Failed to update rating: " . $stmt->error);
    }
    
    $affected_rows = $stmt->affected_rows;
    error_log("Update Rating Debug: Affected rows: $affected_rows");
    $stmt->close();
    
    if ($affected_rows === 0) {
        error_log("Update Rating Debug: No rows affected - rating ID $rating_id not found or not updated");
        throw new Exception("No rating found with the given ID or rating not updated");
    }

    // If we're updating HOD rating, also check if we need to update hod_ratings table
    if (!$is_hr_rating && $hod_rating !== null) {
        // Check if hod_ratings table exists
        $check_hod_table = $conn->query("SHOW TABLES LIKE 'hod_ratings'");
        if ($check_hod_table->num_rows > 0) {
            // Update or insert in hod_ratings table
            $check_hod_stmt = $conn->prepare("SELECT id FROM hod_ratings WHERE employee_id = ? AND rating_date = ?");
            $check_hod_stmt->bind_param("ss", $employee_id, $rating_date);
            $check_hod_stmt->execute();
            $existing_hod = $check_hod_stmt->get_result()->fetch_assoc();
            $check_hod_stmt->close();
            
            if ($existing_hod) {
                // Update existing HOD rating
                $update_hod_stmt = $conn->prepare("UPDATE hod_ratings SET 
                    self_percentage = ?, 
                    self_star_rating = ? 
                    WHERE id = ?");
                $hod_star_rating = round($hod_rating / 20, 1);
                $update_hod_stmt->bind_param("ddi", $hod_rating, $hod_star_rating, $existing_hod['id']);
                $update_hod_stmt->execute();
                $update_hod_stmt->close();
            } else {
                // Insert new HOD rating
                $insert_hod_stmt = $conn->prepare("INSERT INTO hod_ratings (employee_id, employee_name, self_percentage, self_star_rating, rating_date, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $hod_star_rating = round($hod_rating / 20, 1);
                $insert_hod_stmt->bind_param("ssdds", $employee_id, $employee_name, $hod_rating, $hod_star_rating, $rating_date);
                $insert_hod_stmt->execute();
                $insert_hod_stmt->close();
            }
        }
    }
    
    // Handle director ratings if provided
    $comments = $data['ratings'] ?? $data['comments'] ?? [];
    if (!empty($comments)) {
        error_log("Update Rating Debug: Processing " . count($comments) . " director ratings");
        
        // Update existing director ratings in hod_rating_details table
        foreach ($comments as $comment) {
            if (!empty($comment['task_name'])) {
                $task_name = $comment['task_name'];
                $director_percentage = intval($comment['percentage'] ?? 0);
                
                // Update director_percentage for existing task
                $update_stmt = $conn->prepare("UPDATE hod_rating_details SET director_percentage = ? WHERE rating_id = ? AND task_name = ?");
                $update_stmt->bind_param("iis", $director_percentage, $rating_id, $task_name);
                $update_stmt->execute();
                $update_stmt->close();
                
                error_log("Update Rating Debug: Updated director rating - task: $task_name, percentage: $director_percentage");
            }
        }
    }
    
    // Handle file uploads for file_upload column (HOD self-rating files)
    $uploadedSelfFiles = [];
    error_log("DEBUG: Checking for self_files - \$_FILES keys: " . implode(', ', array_keys($_FILES)));
    error_log("DEBUG: self_files check: " . (isset($_FILES['self_files']) ? 'SET' : 'NOT SET'));
    error_log("DEBUG: rating_id: " . ($rating_id ?? 'NULL'));
    
    // Check for self_files - FormData with array notation 'self_files[]' creates $_FILES['self_files']
    $hasSelfFiles = false;
    $selfFiles = null;
    
    if (isset($_FILES['self_files'])) {
        $selfFiles = $_FILES['self_files'];
        error_log("DEBUG: self_files structure: " . print_r($selfFiles, true));
        // Check if it's a valid file upload structure
        if (isset($selfFiles['name'])) {
            if (is_array($selfFiles['name'])) {
                // Filter out empty names
                $nonEmptyFiles = array_filter($selfFiles['name'], function($name) {
                    return !empty($name) && trim($name) !== '';
                });
                if (count($nonEmptyFiles) > 0) {
                    $hasSelfFiles = true;
                }
            } else {
                // Single file
                if (!empty($selfFiles['name']) && trim($selfFiles['name']) !== '') {
                    $hasSelfFiles = true;
                }
            }
        }
    }
    
    if ($hasSelfFiles && $selfFiles && $rating_id) {
        error_log("DEBUG: Processing self_files uploads...");
        // Ensure file_upload column exists
        $check_column = $conn->query("SHOW COLUMNS FROM ratings LIKE 'file_upload'");
        if ($check_column->num_rows == 0) {
            try {
                $conn->query("ALTER TABLE ratings ADD COLUMN file_upload TEXT NULL");
                error_log("DEBUG: Added file_upload column to ratings table");
            } catch (Exception $e) {
                error_log("Could not add file_upload column: " . $e->getMessage());
            }
        }
        
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hr_rating';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0775, true)) {
                throw new Exception('Unable to create upload directory.');
            }
        }
        
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip', 'rar'];
        $maxFileSize = 5 * 1024 * 1024; // 5 MB
        
        $files = $selfFiles;
        // Determine file count and normalize structure
        if (is_array($files['name'])) {
            $fileCount = count($files['name']);
            // Already in array format
        } else {
            // Single file - convert to array format
            $fileCount = 1;
            $files = [
                'name' => [$files['name']],
                'type' => [$files['type']],
                'tmp_name' => [$files['tmp_name']],
                'error' => [$files['error']],
                'size' => [$files['size']]
            ];
        }
        
        error_log("DEBUG: Processing $fileCount self file(s)");
        
        for ($i = 0; $i < $fileCount; $i++) {
            $originalName = $files['name'][$i] ?? '';
            
            // Skip empty file names
            if (empty($originalName) || trim($originalName) === '') {
                error_log("DEBUG: Skipping empty file name at index $i");
                continue;
            }
            
            if (isset($files['error'][$i]) && $files['error'][$i] !== UPLOAD_ERR_OK) {
                error_log("File upload error for $originalName: " . $files['error'][$i]);
                continue; // Skip files with upload errors
            }
            
            if (isset($files['size'][$i]) && $files['size'][$i] > $maxFileSize) {
                error_log("File exceeds maximum size: $originalName");
                continue;
            }
            
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            
            if (!in_array($extension, $allowedExtensions, true)) {
                error_log("Unsupported file type: " . $originalName);
                continue;
            }
            
            $safeName = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
            $uniqueName = sprintf('rating_%s_%s_%d.%s', $rating_id, $safeName, time() + $i, $extension);
            $destination = $uploadDir . DIRECTORY_SEPARATOR . $uniqueName;
            $relativePath = 'uploads/hr_rating/' . $uniqueName;
            
            if (isset($files['tmp_name'][$i]) && move_uploaded_file($files['tmp_name'][$i], $destination)) {
                $uploadedSelfFiles[] = [
                    'file_name' => $originalName,
                    'file_path' => $relativePath
                ];
                error_log("DEBUG: Successfully uploaded self file: $originalName -> $relativePath");
            }
        }
        
        // Get existing files from database
        $existingFilesJson = '';
        $existingStmt = $conn->prepare("SELECT file_upload FROM ratings WHERE id = ?");
        if ($existingStmt) {
            $existingStmt->bind_param("i", $rating_id);
            if ($existingStmt->execute()) {
                $existingResult = $existingStmt->get_result()->fetch_assoc();
                $existingFilesJson = $existingResult['file_upload'] ?? '';
            }
            $existingStmt->close();
        }
        
        $existingFiles = [];
        if ($existingFilesJson) {
            $decoded = json_decode($existingFilesJson, true);
            if (is_array($decoded)) {
                $existingFiles = $decoded;
            }
        }
        
        // Merge existing files with new uploads
        $mergedFiles = array_merge($existingFiles, $uploadedSelfFiles);
        $filesJson = json_encode($mergedFiles);
        
        error_log("DEBUG: Existing self files count: " . count($existingFiles));
        error_log("DEBUG: New uploaded self files count: " . count($uploadedSelfFiles));
        error_log("DEBUG: Merged self files count: " . count($mergedFiles));
        error_log("DEBUG: Files JSON to save: " . $filesJson);
        
        // Update ratings table with file information in file_upload column
        // Save even if only new files (no existing files)
        if (count($uploadedSelfFiles) > 0 || count($existingFiles) > 0) {
            $updateFilesStmt = $conn->prepare("UPDATE ratings SET file_upload = ? WHERE id = ?");
            if ($updateFilesStmt) {
                $updateFilesStmt->bind_param("si", $filesJson, $rating_id);
                if ($updateFilesStmt->execute()) {
                    error_log("DEBUG: ✅ Successfully updated file_upload for rating_id: $rating_id");
                    error_log("DEBUG: Files JSON saved: " . $filesJson);
                    error_log("DEBUG: Affected rows: " . $updateFilesStmt->affected_rows);
                } else {
                    error_log("ERROR: ❌ Failed to update file_upload: " . $updateFilesStmt->error);
                }
                $updateFilesStmt->close();
            } else {
                error_log("ERROR: ❌ Failed to prepare UPDATE statement for file_upload: " . $conn->error);
            }
        } else {
            error_log("WARNING: No files to save (no existing files and no new uploads)");
        }
    } else {
        error_log("DEBUG: No self_files to upload or files not received");
    }
    
    // Handle file uploads for director_file_upload column
    $uploadedFiles = [];
    if (!empty($_FILES['director_files']) && isset($_FILES['director_files']['name']) && $rating_id) {
        // Ensure director_file_upload column exists
        $check_column = $conn->query("SHOW COLUMNS FROM ratings LIKE 'director_file_upload'");
        if ($check_column->num_rows == 0) {
            try {
                $conn->query("ALTER TABLE ratings ADD COLUMN director_file_upload TEXT NULL");
            } catch (Exception $e) {
                error_log("Could not add director_file_upload column: " . $e->getMessage());
            }
        }
        
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hr_rating';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0775, true)) {
                throw new Exception('Unable to create upload directory.');
            }
        }
        
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip', 'rar'];
        $maxFileSize = 5 * 1024 * 1024; // 5 MB
        
        $files = $_FILES['director_files'];
        $fileCount = is_array($files['name']) ? count($files['name']) : 1;
        
        if ($fileCount > 0 && !is_array($files['name'])) {
            // Single file upload
            $files = [
                'name' => [$files['name']],
                'type' => [$files['type']],
                'tmp_name' => [$files['tmp_name']],
                'error' => [$files['error']],
                'size' => [$files['size']]
            ];
            $fileCount = 1;
        }
        
        for ($i = 0; $i < $fileCount; $i++) {
            if (isset($files['error'][$i]) && $files['error'][$i] !== UPLOAD_ERR_OK) {
                continue; // Skip files with upload errors
            }
            
            if (isset($files['size'][$i]) && $files['size'][$i] > $maxFileSize) {
                error_log("File exceeds maximum size: " . ($files['name'][$i] ?? 'unknown'));
                continue;
            }
            
            $originalName = $files['name'][$i] ?? '';
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            
            if (!in_array($extension, $allowedExtensions, true)) {
                error_log("Unsupported file type: " . $originalName);
                continue;
            }
            
            $safeName = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
            $uniqueName = sprintf('rating_%s_%s_%d.%s', $rating_id, $safeName, time() + $i, $extension);
            $destination = $uploadDir . DIRECTORY_SEPARATOR . $uniqueName;
            $relativePath = 'uploads/hr_rating/' . $uniqueName;
            
            if (isset($files['tmp_name'][$i]) && move_uploaded_file($files['tmp_name'][$i], $destination)) {
                $uploadedFiles[] = [
                    'file_name' => $originalName,
                    'file_path' => $relativePath
                ];
            }
        }
        
        // Get existing files from database
        $existingFilesJson = '';
        $existingStmt = $conn->prepare("SELECT director_file_upload FROM ratings WHERE id = ?");
        if ($existingStmt) {
            $existingStmt->bind_param("i", $rating_id);
            if ($existingStmt->execute()) {
                $existingResult = $existingStmt->get_result()->fetch_assoc();
                $existingFilesJson = $existingResult['director_file_upload'] ?? '';
            }
            $existingStmt->close();
        }
        
        $existingFiles = [];
        if ($existingFilesJson) {
            $decoded = json_decode($existingFilesJson, true);
            if (is_array($decoded)) {
                $existingFiles = $decoded;
            }
        }
        
        // Merge existing files with new uploads
        $mergedFiles = array_merge($existingFiles, $uploadedFiles);
        $filesJson = json_encode($mergedFiles);
        
        // Update ratings table with file information
        $updateFilesStmt = $conn->prepare("UPDATE ratings SET director_file_upload = ? WHERE id = ?");
        if ($updateFilesStmt) {
            $updateFilesStmt->bind_param("si", $filesJson, $rating_id);
            $updateFilesStmt->execute();
            $updateFilesStmt->close();
        }
    }
    
    // Commit transaction
    $conn->commit();
    
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode([
        "success" => true, 
        "message" => "Rating updated successfully", 
        "rating_id" => $rating_id,
        "employee_name" => $employee_name,
        "total_percentage" => $total_percentage,
        "affected_rows" => $affected_rows,
        "files_uploaded" => count($uploadedFiles),
        "self_files_uploaded" => count($uploadedSelfFiles)
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    if (isset($conn)) {
        $conn->rollback();
    }
    
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode([
        "success" => false, 
        "message" => "Error updating rating: " . $e->getMessage()
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>
