<?php
session_start();
header('Content-Type: application/json');
require_once 'db.php';

try {
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'HOD') {
        echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
        exit;
    }

    $ratingId = $_POST['rating_id'] ?? null;

    if (!$ratingId) {
        echo json_encode(['success' => false, 'error' => 'Rating ID is required.']);
        exit;
    }

    if (!isset($_FILES['attachments'])) {
        echo json_encode(['success' => false, 'error' => 'No files uploaded.']);
        exit;
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hod_self_kra';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0775, true)) {
            throw new Exception('Unable to create upload directory.');
        }
    }

    $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip', 'rar'];
    $maxFileSize = 5 * 1024 * 1024; // 5 MB
    $uploadedFiles = [];

    // Ensure attachment table exists
    $createTableSql = "
        CREATE TABLE IF NOT EXISTS hod_self_rating_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rating_id INT NOT NULL,
            file_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rating_id (rating_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    if (!$conn->query($createTableSql)) {
        throw new Exception('Unable to ensure attachments table exists: ' . $conn->error);
    }

    $files = $_FILES['attachments'];
    $fileCount = is_array($files['name']) ? count($files['name']) : 0;

    if ($fileCount === 0) {
        echo json_encode(['success' => false, 'error' => 'No files selected.']);
        exit;
    }

    $conn->begin_transaction();

    for ($i = 0; $i < $fileCount; $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            throw new Exception('File upload error encountered.');
        }

        if ($files['size'][$i] > $maxFileSize) {
            throw new Exception('File exceeds maximum allowed size of 5MB: ' . $files['name'][$i]);
        }

        $originalName = $files['name'][$i];
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowedExtensions, true)) {
            throw new Exception('Unsupported file type: ' . $originalName);
        }

        $safeName = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
        $uniqueName = sprintf('rating_%s_%s_%d.%s', $ratingId, $safeName, time() + $i, $extension);
        $destination = $uploadDir . DIRECTORY_SEPARATOR . $uniqueName;
        $relativePath = 'uploads/hod_self_kra/' . $uniqueName;

        if (!move_uploaded_file($files['tmp_name'][$i], $destination)) {
            throw new Exception('Failed to move uploaded file: ' . $originalName);
        }

        $uploadedFiles[] = [
            'file_name' => $originalName,
            'file_path' => $relativePath
        ];
    }

    if (!empty($uploadedFiles)) {
        $stmt = $conn->prepare("INSERT INTO hod_self_rating_attachments (rating_id, file_name, file_path) VALUES (?, ?, ?)");
        if (!$stmt) {
            throw new Exception('Database error: ' . $conn->error);
        }

        foreach ($uploadedFiles as $fileMeta) {
            $stmt->bind_param("iss", $ratingId, $fileMeta['file_name'], $fileMeta['file_path']);
            if (!$stmt->execute()) {
                throw new Exception('Failed to store attachment metadata: ' . $stmt->error);
            }
        }
        $stmt->close();
    }

    $conn->commit();

    // Update ratings table with uploaded file metadata (JSON)
    $existingFilesJson = '';
    $existingStmt = $conn->prepare("SELECT file_upload FROM ratings WHERE id = ?");
    if ($existingStmt) {
        $existingStmt->bind_param("i", $ratingId);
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

    $mergedFiles = array_merge($existingFiles, $uploadedFiles);
    $updateStmt = $conn->prepare("UPDATE ratings SET file_upload = ? WHERE id = ?");
    if ($updateStmt) {
        $filesJson = json_encode($mergedFiles);
        $updateStmt->bind_param("si", $filesJson, $ratingId);
        if (!$updateStmt->execute()) {
            throw new Exception('Failed to update rating with file info: ' . $updateStmt->error);
        }
        $updateStmt->close();
    }

    echo json_encode([
        'success' => true,
        'message' => 'Attachments uploaded successfully.',
        'files' => $uploadedFiles
    ]);
} catch (Exception $e) {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->rollback();
    }
    error_log('HOD Attachment Upload Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} finally {
    if (isset($conn) && $conn->connect_errno === 0) {
        $conn->close();
    }
}

