<?php
session_start();
header('Content-Type: application/json');
require_once 'db.php';

try {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
        exit;
    }

    $ratingId = $_POST['rating_id'] ?? null;
    if (!$ratingId) {
        echo json_encode(['success' => false, 'error' => 'Rating ID is required.']);
        exit;
    }

    if (!isset($_FILES['files'])) {
        echo json_encode(['success' => false, 'error' => 'No files uploaded.']);
        exit;
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hod_rating';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0775, true)) {
            throw new Exception('Unable to create upload directory.');
        }
    }

    $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip', 'rar'];
    $maxFileSize = 5 * 1024 * 1024; // 5 MB
    $uploadedFiles = [];

    $files = $_FILES['files'];
    $fileCount = is_array($files['name']) ? count($files['name']) : 1;

    if ($fileCount === 0 || ($fileCount === 1 && empty($files['name'][0]))) {
        echo json_encode(['success' => false, 'error' => 'No files selected.']);
        exit;
    }

    $conn->begin_transaction();

    for ($i = 0; $i < $fileCount; $i++) {
        $fileName = is_array($files['name']) ? $files['name'][$i] : $files['name'];
        $fileTmp = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
        $fileError = is_array($files['error']) ? $files['error'][$i] : $files['error'];
        $fileSize = is_array($files['size']) ? $files['size'][$i] : $files['size'];

        if ($fileError !== UPLOAD_ERR_OK) {
            continue; // Skip files with errors
        }

        if ($fileSize > $maxFileSize) {
            throw new Exception('File exceeds maximum allowed size of 5MB: ' . $fileName);
        }

        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowedExtensions, true)) {
            throw new Exception('Unsupported file type: ' . $fileName);
        }

        $safeName = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', pathinfo($fileName, PATHINFO_FILENAME));
        $uniqueName = sprintf('hod_rating_%s_%s_%d.%s', $ratingId, $safeName, time() + $i, $extension);
        $destination = $uploadDir . DIRECTORY_SEPARATOR . $uniqueName;
        $relativePath = 'uploads/hod_rating/' . $uniqueName;

        if (!move_uploaded_file($fileTmp, $destination)) {
            throw new Exception('Failed to move uploaded file: ' . $fileName);
        }

        $uploadedFiles[] = [
            'file_name' => $fileName,
            'file_path' => $relativePath
        ];
    }

    if (!empty($uploadedFiles)) {
        // Check and add hod_file_upload column if it doesn't exist in self_ratings table
        $checkFileUploadColumn = $conn->query("SHOW COLUMNS FROM self_ratings LIKE 'hod_file_upload'");
        if ($checkFileUploadColumn->num_rows === 0) {
            try {
                $conn->query("ALTER TABLE self_ratings ADD COLUMN hod_file_upload TEXT NULL AFTER file_upload");
            } catch (Exception $e) {
                // Column might already exist, ignore
            }
        }
        
        // Verify rating exists in self_ratings table
        $checkRatingStmt = $conn->prepare("SELECT id FROM self_ratings WHERE id = ?");
        if (!$checkRatingStmt) {
            throw new Exception('Failed to verify rating: ' . $conn->error);
        }
        $checkRatingStmt->bind_param("i", $ratingId);
        $checkRatingStmt->execute();
        $ratingExists = $checkRatingStmt->get_result()->num_rows > 0;
        $checkRatingStmt->close();
        
        if (!$ratingExists) {
            throw new Exception('Rating ID not found in self_ratings table.');
        }
        
        // Get existing files from self_ratings table
        $existingFilesJson = '';
        $existingStmt = $conn->prepare("SELECT hod_file_upload FROM self_ratings WHERE id = ?");
        if ($existingStmt) {
            $existingStmt->bind_param("i", $ratingId);
            if ($existingStmt->execute()) {
                $existingResult = $existingStmt->get_result()->fetch_assoc();
                $existingFilesJson = $existingResult['hod_file_upload'] ?? '';
            }
            $existingStmt->close();
        }

        $existingFiles = [];
        if ($existingFilesJson && !empty(trim($existingFilesJson))) {
            $decoded = json_decode($existingFilesJson, true);
            if (is_array($decoded)) {
                $existingFiles = $decoded;
            }
        }

        // Merge existing files with new files
        $mergedFiles = array_merge($existingFiles, $uploadedFiles);

        // Update self_ratings table with hod_file_upload JSON
        $updateStmt = $conn->prepare("UPDATE self_ratings SET hod_file_upload = ? WHERE id = ?");
        if (!$updateStmt) {
            throw new Exception('Failed to prepare update statement: ' . $conn->error);
        }
        
        $filesJson = json_encode($mergedFiles);
        $updateStmt->bind_param("si", $filesJson, $ratingId);
        
        if (!$updateStmt->execute()) {
            throw new Exception('Failed to update self_ratings with file info: ' . $updateStmt->error);
        }
        
        $affectedRows = $updateStmt->affected_rows;
        $updateStmt->close();
        
        if ($affectedRows === 0) {
            throw new Exception('No rows updated. Rating ID might not exist in self_ratings table.');
        }
        
        error_log('Files uploaded and saved to self_ratings table. Rating ID: ' . $ratingId . ', Files count: ' . count($mergedFiles));
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Files uploaded successfully.',
        'files' => $uploadedFiles
    ]);
} catch (Exception $e) {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->rollback();
    }
    error_log('HOD Rating File Upload Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} finally {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->close();
    }
}

