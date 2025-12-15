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

    // Check if request is FormData or JSON by checking Content-Type
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $isFormData = strpos($contentType, 'multipart/form-data') !== false;
    
    $data = [];
    if ($isFormData || !empty($_POST) || !empty($_FILES)) {
        // FormData submission - extract from POST
        $data = $_POST;
        // Parse JSON fields if they are strings
        if (isset($data['ratings']) && is_string($data['ratings'])) {
            $decoded = json_decode($data['ratings'], true);
            $data['ratings'] = $decoded !== null ? $decoded : [];
        }
        // Also check for other JSON string fields
        if (isset($data['employee_id']) && is_string($data['employee_id'])) {
            // Already a string, keep as is
        }
    } else {
        // JSON submission - parse from input
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
    }

    // Additional check: if data is still empty, try $_POST as fallback
    if (empty($data) && !empty($_POST)) {
        $data = $_POST;
        // Parse JSON fields
        if (isset($data['ratings']) && is_string($data['ratings'])) {
            $decoded = json_decode($data['ratings'], true);
            $data['ratings'] = $decoded !== null ? $decoded : [];
        }
    }

    if (empty($data)) {
        error_log("Save Rating Error: Invalid data received. Content-Type: $contentType, POST: " . print_r($_POST, true) . ", FILES: " . print_r($_FILES, true));
        throw new Exception("Invalid data received");
    }
    
    error_log("DEBUG: Received data: " . json_encode($data));
    
    error_log("Save Rating Debug: Received data: " . print_r($data, true));

    // Extract data
    $employee_id = $data['employee_id'] ?? null;
    $employee_name = $data['employee_name'] ?? null;
    $total_percentage = isset($data['total_percentage']) ? (is_numeric($data['total_percentage']) ? floatval($data['total_percentage']) : 0) : 0;
    $star_rating = isset($data['star_rating']) ? (is_numeric($data['star_rating']) ? floatval($data['star_rating']) : ($total_percentage / 20)) : ($total_percentage / 20);
    $rating_date = $data['rating_date'] ?? date('Y-m-d');
    $comments = is_array($data['ratings'] ?? null) ? $data['ratings'] : ($data['comments'] ?? []);
    
    // Get current user (HR) who is giving the rating
    $rated_by = $data['rated_by'] ?? $_SESSION['user_id'] ?? 'HR';
    $rated_by_name = $data['rated_by_name'] ?? $_SESSION['username'] ?? 'HR';
    
    error_log("DEBUG: Extracted data - employee_id: $employee_id, rating_date: $rating_date, rated_by: $rated_by");
    
    // Ensure rated_by is not the same as employee_id (HR rating, not self-rating)
    if ($rated_by == $employee_id) {
        $rated_by = 'HR';
        $rated_by_name = 'HR';
    }

    // Validate required fields
    if (!$employee_id || !$employee_name) {
        error_log("Save Rating Error: Missing required fields - employee_id: $employee_id, employee_name: $employee_name");
        throw new Exception("Employee ID and name are required");
    }
    
    error_log("Save Rating Debug: Processing rating for employee_id: $employee_id, employee_name: $employee_name, total_percentage: $total_percentage");

    // Calculate star rating (percentage to stars)
    $star_rating = round($total_percentage / 20, 1);

    // Check if ratings table exists, if not create it
    $check_table = $conn->query("SHOW TABLES LIKE 'ratings'");
    if ($check_table->num_rows == 0) {
        // Create ratings table (matching your SQL query)
        $create_ratings = "CREATE TABLE ratings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id VARCHAR(20) NOT NULL,
            employee_name VARCHAR(100) NOT NULL,
            total_percentage DECIMAL(5,2) NOT NULL,
            star_rating DECIMAL(3,1) NOT NULL,
            rating_date DATE NOT NULL,
            rated_by VARCHAR(20) DEFAULT NULL,
            rated_by_name VARCHAR(100) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $conn->query($create_ratings);
    }

    // Check if rating_details table exists, if not create it
    $check_details_table = $conn->query("SHOW TABLES LIKE 'rating_details'");
    if ($check_details_table->num_rows == 0) {
        // Create rating_details table (matching your SQL query)
        $create_details = "CREATE TABLE rating_details (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rating_id INT NOT NULL,
            question VARCHAR(255) NOT NULL,
            percentage INT NOT NULL,
            comment TEXT,
            FOREIGN KEY (rating_id) REFERENCES ratings(id) ON DELETE CASCADE
        )";
        $conn->query($create_details);
    }

    // Begin transaction
    $conn->begin_transaction();

    // Check if we have existing rating ID from "Add HOD Rating" button
    $existing_rating_id = !empty($data['existing_rating_id']) ? $data['existing_rating_id'] : null;
    
    if ($existing_rating_id) {
        // "Add HOD Rating" button case - update existing HOD self-rating with HR rating
        error_log("DEBUG: Looking for existing rating with ID: " . $existing_rating_id);
        error_log("DEBUG: ID type: " . gettype($existing_rating_id));
        
        // Try to find the rating with different approaches
        $existing_rating = null;
        
        // First try with integer binding
        $check_stmt = $conn->prepare("SELECT id, total_percentage, star_rating FROM ratings WHERE id = ?");
        $check_stmt->bind_param("i", $existing_rating_id);
        $check_stmt->execute();
        $existing_rating = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();
        
        // If not found, try with string binding
        if (!$existing_rating) {
            error_log("DEBUG: Not found with integer binding, trying string binding");
            $check_stmt = $conn->prepare("SELECT id, total_percentage, star_rating FROM ratings WHERE id = ?");
            $check_stmt->bind_param("s", $existing_rating_id);
            $check_stmt->execute();
            $existing_rating = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();
        }
        
        error_log("DEBUG: Found existing rating: " . json_encode($existing_rating));
        
        // Debug: List all available rating IDs
        $debug_stmt = $conn->query("SELECT id, employee_name, rating_date, rated_by FROM ratings ORDER BY id");
        $all_ratings = $debug_stmt->fetch_all(MYSQLI_ASSOC);
        error_log("DEBUG: All available ratings: " . json_encode($all_ratings));
        
        // Also try to find by employee_id and date if direct ID lookup fails
        if (!$existing_rating && isset($data['employee_id']) && isset($data['rating_date'])) {
            error_log("DEBUG: Trying to find by employee_id and date");
            $check_stmt = $conn->prepare("SELECT id, total_percentage, star_rating, rating_date FROM ratings WHERE employee_id = ? AND rating_date = ?");
            $check_stmt->bind_param("ss", $data['employee_id'], $data['rating_date']);
            $check_stmt->execute();
            $existing_rating = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();
            error_log("DEBUG: Found by employee_id and date: " . json_encode($existing_rating));
        }
        
        // If still not found, try to find the most recent rating for this employee
        if (!$existing_rating && isset($data['employee_id'])) {
            error_log("DEBUG: Trying to find most recent rating for employee");
            $check_stmt = $conn->prepare("SELECT id, total_percentage, star_rating, rating_date FROM ratings WHERE employee_id = ? ORDER BY created_at DESC LIMIT 1");
            $check_stmt->bind_param("s", $data['employee_id']);
            $check_stmt->execute();
            $existing_rating = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();
            error_log("DEBUG: Found most recent rating: " . json_encode($existing_rating));
            
            // If we found a rating, use its date instead of the submitted date
            if ($existing_rating) {
                $data['rating_date'] = $existing_rating['rating_date'];
                $rating_date = $existing_rating['rating_date']; // Update the variable too
                error_log("DEBUG: Updated rating_date to: " . $data['rating_date']);
            }
        }
        
        if ($existing_rating) {
            // Check if the table has the new columns for separate HR and HOD ratings
            $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
            $has_separate_columns = $check_columns->num_rows > 0;
            
            if ($has_separate_columns) {
                // Table has separate columns - store both HR and HOD ratings
                $hod_percentage = $existing_rating['total_percentage']; // Current data is HOD self-rating
                $hod_star_rating = $existing_rating['star_rating'];
                $hr_percentage = $total_percentage; // New HR rating
                $hr_star_rating = $star_rating;
                
                $stmt = $conn->prepare("UPDATE ratings SET hr_percentage = ?, hr_star_rating = ?, self_percentage = ?, self_star_rating = ? WHERE id = ?");
                if (!$stmt) {
                    throw new Exception('Database error: ' . $conn->error);
                }
                
                $stmt->bind_param("ddddi", $hr_percentage, $hr_star_rating, $hod_percentage, $hod_star_rating, $existing_rating['id']);
                
                if (!$stmt->execute()) {
                    throw new Exception('Error updating rating: ' . $stmt->error);
                }
                
                $rating_id = $existing_rating['id'];
                $stmt->close();
            } else {
                // Fallback: Add new columns and update
                try {
                    $conn->query("ALTER TABLE ratings ADD COLUMN IF NOT EXISTS hr_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS hr_star_rating DECIMAL(3,1) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_star_rating DECIMAL(3,1) DEFAULT 0");
                } catch (Exception $e) {
                    // Columns might already exist, continue
                }
                
                // Now update with both HR and HOD data
                $hod_percentage = $existing_rating['total_percentage'];
                $hod_star_rating = $existing_rating['star_rating'];
                $hr_percentage = $total_percentage;
                $hr_star_rating = $star_rating;
                
                $stmt = $conn->prepare("UPDATE ratings SET hr_percentage = ?, hr_star_rating = ?, self_percentage = ?, self_star_rating = ? WHERE id = ?");
                if (!$stmt) {
                    throw new Exception('Database error: ' . $conn->error);
                }
                
                $stmt->bind_param("ddddi", $hr_percentage, $hr_star_rating, $hod_percentage, $hod_star_rating, $existing_rating['id']);
                
                if (!$stmt->execute()) {
                    throw new Exception('Error updating rating: ' . $stmt->error);
                }
                
                $rating_id = $existing_rating['id'];
                $stmt->close();
            }
        } else {
            // If we still can't find the existing rating, try to create a new entry with both HR and HOD data
            error_log("DEBUG: Could not find existing rating, attempting to create new entry with HR rating");
            
            // Check if we have employee data to create a new entry
            if (isset($data['employee_id']) && isset($data['employee_name'])) {
                // Check if the table has the new columns for separate HR and HOD ratings
                $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
                $has_separate_columns = $check_columns->num_rows > 0;
                
                if ($has_separate_columns) {
                    // Table has separate columns - store HR rating in hr_percentage and hr_star_rating
                    $stmt = $conn->prepare("INSERT INTO ratings (employee_id, employee_name, total_percentage, star_rating, rating_date, rated_by, rated_by_name, hr_percentage, hr_star_rating) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssdssssdd", $employee_id, $employee_name, $total_percentage, $star_rating, $rating_date, $rated_by, $rated_by_name, $total_percentage, $star_rating);
                } else {
                    // Fallback: Add new columns and insert
                    try {
                        $conn->query("ALTER TABLE ratings ADD COLUMN IF NOT EXISTS hr_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS hr_star_rating DECIMAL(3,1) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_star_rating DECIMAL(3,1) DEFAULT 0");
                    } catch (Exception $e) {
                        // Columns might already exist, continue
                    }
                    
                    $stmt = $conn->prepare("INSERT INTO ratings (employee_id, employee_name, total_percentage, star_rating, rating_date, rated_by, rated_by_name, hr_percentage, hr_star_rating) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssdssssdd", $employee_id, $employee_name, $total_percentage, $star_rating, $rating_date, $rated_by, $rated_by_name, $total_percentage, $star_rating);
                }
                
                if ($stmt->execute()) {
                    $rating_id = $conn->insert_id;
                    $stmt->close();
                    error_log("DEBUG: Created new rating entry with ID: " . $rating_id);
                } else {
                    $stmt->close();
                    throw new Exception("Error creating new rating: " . $conn->error);
                }
            } else {
                throw new Exception("Existing rating not found and cannot create new entry - missing employee data");
            }
        }
    } else {
        // "Add form" button case - always create new HR rating row
        // Check if the table has the new columns for separate HR and HOD ratings
        $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
        $has_separate_columns = $check_columns->num_rows > 0;
        
        if ($has_separate_columns) {
            // Table has separate columns - store HR rating in hr_percentage and hr_star_rating
            $stmt = $conn->prepare("INSERT INTO ratings (employee_id, employee_name, total_percentage, star_rating, rating_date, rated_by, rated_by_name, hr_percentage, hr_star_rating) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssdssssdd", $employee_id, $employee_name, $total_percentage, $star_rating, $rating_date, $rated_by, $rated_by_name, $total_percentage, $star_rating);
        } else {
            // Fallback: Add new columns and insert
            try {
                $conn->query("ALTER TABLE ratings ADD COLUMN IF NOT EXISTS hr_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS hr_star_rating DECIMAL(3,1) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_star_rating DECIMAL(3,1) DEFAULT 0");
            } catch (Exception $e) {
                // Columns might already exist, continue
            }
            
            $stmt = $conn->prepare("INSERT INTO ratings (employee_id, employee_name, total_percentage, star_rating, rating_date, rated_by, rated_by_name, hr_percentage, hr_star_rating) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssdssssdd", $employee_id, $employee_name, $total_percentage, $star_rating, $rating_date, $rated_by, $rated_by_name, $total_percentage, $star_rating);
        }
        
        $stmt->execute();
        $rating_id = $conn->insert_id;
        $stmt->close();
    }
    
    // Insert comments into rating_details table
    if (!empty($comments)) {
        $stmt = $conn->prepare("INSERT INTO rating_details (rating_id, question, percentage, comment) VALUES (?, ?, ?, ?)");
        
        foreach ($comments as $comment) {
            $question = $comment['question'] ?? '';
            $percentage = intval($comment['percentage'] ?? 0);
            $comment_text = $comment['comment'] ?? '';
            
            $stmt->bind_param("isis", $rating_id, $question, $percentage, $comment_text);
            $stmt->execute();
        }
        $stmt->close();
    }
    
    $director_comment_result = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'director_comment'");
    $has_director_comment_column = $director_comment_result && $director_comment_result->num_rows > 0;
    if (!$has_director_comment_column) {
        try {
            $conn->query("ALTER TABLE hod_rating_details ADD COLUMN director_comment TEXT NULL AFTER director_percentage");
        } catch (Exception $e) {
            // Column might already exist; ignore
        }
        $director_comment_result = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'director_comment'");
        $has_director_comment_column = $director_comment_result && $director_comment_result->num_rows > 0;
    }
    
    // Insert director ratings into hod_rating_details table
    if (!empty($comments)) {
        // First check if rating already exists in hod_rating_details
        $check_stmt = $conn->prepare("SELECT COUNT(*) FROM hod_rating_details WHERE rating_id = ?");
        $check_stmt->bind_param("i", $rating_id);
        $check_stmt->execute();
        $exists = $check_stmt->get_result()->fetch_array()[0] > 0;
        $check_stmt->close();
        
        if ($exists) {
            // Update existing director ratings
            if ($has_director_comment_column) {
                $stmt = $conn->prepare("UPDATE hod_rating_details SET director_percentage = ?, director_comment = ? WHERE rating_id = ? AND task_name = ?");
            } else {
                $stmt = $conn->prepare("UPDATE hod_rating_details SET director_percentage = ? WHERE rating_id = ? AND task_name = ?");
            }
            
            foreach ($comments as $comment) {
                $percentage = intval($comment['percentage'] ?? 0);
                $task_name = trim($comment['task_name'] ?? '');
                if ($task_name === '') {
                    continue;
                }
                $comment_text = $comment['comment'] ?? '';
                
                if ($has_director_comment_column) {
                    $stmt->bind_param("isis", $percentage, $comment_text, $rating_id, $task_name);
                } else {
                    $stmt->bind_param("iis", $percentage, $rating_id, $task_name);
                }
                $stmt->execute();
            }
            $stmt->close();
        } else {
            // Insert new director ratings
            if ($has_director_comment_column) {
                $stmt = $conn->prepare("INSERT INTO hod_rating_details (rating_id, task_name, director_percentage, director_comment) VALUES (?, ?, ?, ?)");
            } else {
                $stmt = $conn->prepare("INSERT INTO hod_rating_details (rating_id, task_name, director_percentage) VALUES (?, ?, ?)");
            }
            
            foreach ($comments as $comment) {
                $percentage = intval($comment['percentage'] ?? 0);
                $task_name = trim($comment['task_name'] ?? '');
                if ($task_name === '') {
                    continue;
                }
                $comment_text = $comment['comment'] ?? '';
                
                if ($has_director_comment_column) {
                    $stmt->bind_param("isis", $rating_id, $task_name, $percentage, $comment_text);
                } else {
                    $stmt->bind_param("isi", $rating_id, $task_name, $percentage);
                }
                $stmt->execute();
            }
            $stmt->close();
        }
    }
    
    // Ensure director_file_upload column exists (always check, even if no files)
    $check_column = $conn->query("SHOW COLUMNS FROM ratings LIKE 'director_file_upload'");
    if ($check_column->num_rows == 0) {
        try {
            $conn->query("ALTER TABLE ratings ADD COLUMN director_file_upload TEXT NULL");
            error_log("DEBUG: Added director_file_upload column to ratings table");
        } catch (Exception $e) {
            error_log("Could not add director_file_upload column: " . $e->getMessage());
        }
    }
    
    // Handle file uploads for director_file_upload column (BEFORE commit)
    $uploadedFiles = [];
    error_log("DEBUG: Checking for files - \$_FILES keys: " . implode(', ', array_keys($_FILES)));
    
    // Check for files - FormData with array notation 'director_files[]' creates $_FILES['director_files']
    // Check if files exist and have valid structure
    $hasFiles = false;
    $files = null;
    
    if (isset($_FILES['director_files'])) {
        $files = $_FILES['director_files'];
        // Check if it's a valid file upload structure
        if (isset($files['name'])) {
            if (is_array($files['name'])) {
                // Filter out empty names
                $nonEmptyFiles = array_filter($files['name'], function($name) {
                    return !empty($name) && trim($name) !== '';
                });
                if (count($nonEmptyFiles) > 0) {
                    $hasFiles = true;
                }
            } else {
                // Single file
                if (!empty($files['name']) && trim($files['name']) !== '') {
                    $hasFiles = true;
                }
            }
        }
    }
    
    if ($hasFiles && $files) {
        error_log("DEBUG: Files found, processing uploads...");
        error_log("DEBUG: Files structure: " . print_r($files, true));
        
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hr_rating';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0775, true)) {
                throw new Exception('Unable to create upload directory.');
            }
        }
        
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip', 'rar'];
        $maxFileSize = 5 * 1024 * 1024; // 5 MB
        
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
        
        error_log("DEBUG: Processing $fileCount file(s)");
        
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
            
            if (isset($files['tmp_name'][$i]) && !empty($files['tmp_name'][$i])) {
                if (move_uploaded_file($files['tmp_name'][$i], $destination)) {
                    $uploadedFiles[] = [
                        'file_name' => $originalName,
                        'file_path' => $relativePath
                    ];
                    error_log("DEBUG: Successfully uploaded file: $originalName -> $relativePath");
                } else {
                    error_log("ERROR: Failed to move uploaded file: $originalName");
                }
            } else {
                error_log("WARNING: tmp_name not set or empty for file index $i");
            }
        }
        
        error_log("DEBUG: Total files uploaded: " . count($uploadedFiles));
        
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
        
        error_log("DEBUG: Existing files count: " . count($existingFiles));
        error_log("DEBUG: New uploaded files count: " . count($uploadedFiles));
        error_log("DEBUG: Merged files count: " . count($mergedFiles));
        error_log("DEBUG: Files JSON to save: " . $filesJson);
        
        // Update ratings table with file information
        if (!empty($mergedFiles)) {
            $updateFilesStmt = $conn->prepare("UPDATE ratings SET director_file_upload = ? WHERE id = ?");
            if ($updateFilesStmt) {
                $updateFilesStmt->bind_param("si", $filesJson, $rating_id);
                if ($updateFilesStmt->execute()) {
                    error_log("DEBUG: ✅ Successfully updated director_file_upload for rating_id: $rating_id");
                    error_log("DEBUG: Affected rows: " . $updateFilesStmt->affected_rows);
                } else {
                    error_log("ERROR: ❌ Failed to update director_file_upload: " . $updateFilesStmt->error);
                }
                $updateFilesStmt->close();
            } else {
                error_log("ERROR: ❌ Failed to prepare UPDATE statement for director_file_upload: " . $conn->error);
            }
        } else {
            error_log("WARNING: No files to save (empty merged files array)");
        }
    } else {
        error_log("DEBUG: No files to upload or files not received");
    }
    
    // Commit transaction (after file upload)
    $conn->commit();
    
    // Clear any output buffer
    ob_end_clean();
    
    echo json_encode([
        "success" => true, 
        "message" => "Rating saved successfully", 
        "rating_id" => $rating_id,
        "employee_name" => $employee_name,
        "total_percentage" => $total_percentage,
        "files_uploaded" => count($uploadedFiles)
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
        "message" => "Error saving rating: " . $e->getMessage()
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>