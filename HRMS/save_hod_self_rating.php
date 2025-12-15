<?php
session_start();
header('Content-Type: application/json');
require 'db.php';

// Check if HOD is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'HOD') {
    echo json_encode(['success' => false, 'error' => 'Access denied. Only HODs can submit self ratings.']);
    exit;
}

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
        exit;
    }
    
    $hod_id = $_SESSION['user_id'];
    $hod_name = $_SESSION['username'] ?? 'HOD';
    $ratings = $input['ratings'] ?? [];
    $total_percentage = $input['total_percentage'] ?? 0;
    $star_rating = $input['star_rating'] ?? 0;
    $is_add_self_rating = $input['is_add_self_rating'] ?? false;
    $existing_entry_id = $input['existing_entry_id'] ?? null;
    
    if (empty($ratings)) {
        echo json_encode(['success' => false, 'error' => 'No ratings provided']);
        exit;
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        if ($is_add_self_rating && $existing_entry_id) {
            // Add Self Rating case - update existing HR rating with self rating data
            // First get the existing HR rating data
            $get_stmt = $conn->prepare("SELECT total_percentage, star_rating FROM ratings WHERE id = ?");
            $get_stmt->bind_param("i", $existing_entry_id);
            $get_stmt->execute();
            $existing_data = $get_stmt->get_result()->fetch_assoc();
            $get_stmt->close();
            
            if ($existing_data) {
                // Check if the table has the new columns for separate HR and HOD ratings
                $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
                $has_separate_columns = $check_columns->num_rows > 0;
                
                if ($has_separate_columns) {
                    // Table has separate columns for HR and HOD ratings
                    $hr_percentage = $existing_data['hr_percentage'] ?? $existing_data['total_percentage'];
                    $hr_star_rating = $existing_data['hr_star_rating'] ?? $existing_data['star_rating'];
                    
                    $stmt = $conn->prepare("UPDATE ratings SET hr_percentage = ?, hr_star_rating = ?, self_percentage = ?, self_star_rating = ? WHERE id = ?");
                    if (!$stmt) {
                        throw new Exception('Database error: ' . $conn->error);
                    }
                    
                    $stmt->bind_param("ddddi", $hr_percentage, $hr_star_rating, $total_percentage, $star_rating, $existing_entry_id);
                } else {
                    // Fallback: Add new columns to store both ratings
                    try {
                        $conn->query("ALTER TABLE ratings ADD COLUMN hr_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN hr_star_rating DECIMAL(3,1) DEFAULT 0, ADD COLUMN self_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN self_star_rating DECIMAL(3,1) DEFAULT 0");
                    } catch (Exception $e) {
                        // Columns might already exist, continue
                    }
                    
                    // Now update with both HR and HOD data
                    $hr_percentage = $existing_data['total_percentage'];
                    $hr_star_rating = $existing_data['star_rating'];
                    
                    $stmt = $conn->prepare("UPDATE ratings SET hr_percentage = ?, hr_star_rating = ?, self_percentage = ?, self_star_rating = ? WHERE id = ?");
                    if (!$stmt) {
                        throw new Exception('Database error: ' . $conn->error);
                    }
                    
                    $stmt->bind_param("ddddi", $hr_percentage, $hr_star_rating, $total_percentage, $star_rating, $existing_entry_id);
                }
                
                if (!$stmt->execute()) {
                    throw new Exception('Error updating rating: ' . $stmt->error);
                }
                
                $rating_id = $existing_entry_id;
                $stmt->close();
            } else {
                throw new Exception('Existing rating not found');
            }
        } else {
            // New self rating case - insert new rating
            // Check if the table has the new columns for separate HR and HOD ratings
            $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
            $has_separate_columns = $check_columns->num_rows > 0;
            
            if ($has_separate_columns) {
                // Table has separate columns - store self rating in self_percentage and self_star_rating
                $stmt = $conn->prepare("INSERT INTO ratings (employee_id, employee_name, rated_by, rated_by_name, total_percentage, star_rating, rating_date, created_at, self_percentage, self_star_rating) VALUES (?, ?, ?, ?, ?, ?, CURDATE(), NOW(), ?, ?)");
                $stmt->bind_param("issidsdd", $hod_id, $hod_name, $hod_id, $hod_name, $total_percentage, $star_rating, $total_percentage, $star_rating);
            } else {
                // Fallback: Add new columns and insert
                try {
                    $conn->query("ALTER TABLE ratings ADD COLUMN IF NOT EXISTS hr_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS hr_star_rating DECIMAL(3,1) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_percentage DECIMAL(5,2) DEFAULT 0, ADD COLUMN IF NOT EXISTS self_star_rating DECIMAL(3,1) DEFAULT 0");
                } catch (Exception $e) {
                    // Columns might already exist, continue
                }
                
                $stmt = $conn->prepare("INSERT INTO ratings (employee_id, employee_name, rated_by, rated_by_name, total_percentage, star_rating, rating_date, created_at, self_percentage, self_star_rating) VALUES (?, ?, ?, ?, ?, ?, CURDATE(), NOW(), ?, ?)");
                $stmt->bind_param("issidsdd", $hod_id, $hod_name, $hod_id, $hod_name, $total_percentage, $star_rating, $total_percentage, $star_rating);
            }
            
            if (!$stmt->execute()) {
                throw new Exception('Error inserting rating: ' . $stmt->error);
            }
            
            $rating_id = $stmt->insert_id;
            $stmt->close();
        }
        
        // Handle rating details
        $check_hod_columns = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'hod_self_percentage'");
        $has_hod_columns = $check_hod_columns->num_rows > 0;
        $has_hod_comment = false;

        if ($has_hod_columns) {
            $check_hod_comment = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'comment'");
            if ($check_hod_comment->num_rows === 0) {
                try {
                    $conn->query("ALTER TABLE hod_rating_details ADD COLUMN comment TEXT NULL AFTER hod_self_percentage");
                } catch (Exception $e) {
                    // Column might already exist or ALTER may fail; ignore errors
                }
                $check_hod_comment = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'comment'");
            }
            $has_hod_comment = $check_hod_comment->num_rows > 0;
        }
        if ($is_add_self_rating && $existing_entry_id) {
            // Add Self Rating case - store both HR and Self rating details
            // First delete existing rating details
            $stmt2 = $conn->prepare("DELETE FROM rating_details WHERE rating_id = ?");
            if (!$stmt2) {
                throw new Exception('Database error: ' . $conn->error);
            }
            $stmt2->bind_param("i", $rating_id);
            $stmt2->execute();
            $stmt2->close();
            
            // Insert rating details (no rating_type column)
            $stmt2 = $conn->prepare("INSERT INTO rating_details (rating_id, question, percentage, comment) VALUES (?, ?, ?, ?)");
            if (!$stmt2) {
                throw new Exception('Database error: ' . $conn->error);
            }
            
            foreach ($ratings as $rating) {
                $question = $rating['question'] ?? '';
                $percentage = $rating['percentage'] ?? 0;
                $comment = $rating['comment'] ?? '';
                
                $stmt2->bind_param("isis", $rating_id, $question, $percentage, $comment);
                if (!$stmt2->execute()) {
                    throw new Exception('Error inserting rating details: ' . $stmt2->error);
                }
            }
            $stmt2->close();
            
            // Update task data in hod_rating_details table for Add Self Rating case (Edit Mode)
            // First check if new structure columns exist
            $check_hod_columns = $conn->query("SHOW COLUMNS FROM hod_rating_details LIKE 'hod_self_percentage'");
            $has_hod_columns = $check_hod_columns->num_rows > 0;
            
            if ($has_hod_columns) {
                // Use new structure with task_name and hod_self_percentage
                foreach ($ratings as $rating) {
                    $task_name = $rating['task_name'] ?? '';
                    $percentage = $rating['percentage'] ?? 0;
                    $comment_value = trim($rating['comment'] ?? '');
                    $comment_value = $comment_value === '' ? null : $comment_value;
                    
                    if ($has_hod_comment) {
                        $stmt3 = $conn->prepare("UPDATE hod_rating_details SET hod_self_percentage = ?, comment = ? WHERE rating_id = ? AND task_name = ?");
                        if (!$stmt3) {
                            throw new Exception('Database error: ' . $conn->error);
                        }
                        $stmt3->bind_param("isis", $percentage, $comment_value, $rating_id, $task_name);
                    } else {
                        $stmt3 = $conn->prepare("UPDATE hod_rating_details SET hod_self_percentage = ? WHERE rating_id = ? AND task_name = ?");
                        if (!$stmt3) {
                            throw new Exception('Database error: ' . $conn->error);
                        }
                        $stmt3->bind_param("iis", $percentage, $rating_id, $task_name);
                    }
                    
                    if (!$stmt3->execute()) {
                        throw new Exception('Error updating hod rating details: ' . $stmt3->error);
                    }
                    $stmt3->close();
                }
            } else {
                // Fallback to old structure
                $stmt3 = $conn->prepare("INSERT INTO hod_rating_details (rating_id, question, percentage, comment) VALUES (?, ?, ?, ?)");
                if (!$stmt3) {
                    throw new Exception('Database error: ' . $conn->error);
                }
                
                foreach ($ratings as $rating) {
                    $question = $rating['question'] ?? '';
                    $percentage = $rating['percentage'] ?? 0;
                    $comment = $rating['comment'] ?? '';
                    $task_name = $rating['task_name'] ?? '';
                    
                    // Combine task name and description for comment field
                    $full_comment = '';
                    if (!empty($task_name)) {
                        $full_comment .= "Task: " . $task_name;
                    }
                    if (!empty($comment)) {
                        if (!empty($full_comment)) {
                            $full_comment .= "\nDescription: " . $comment;
                        } else {
                            $full_comment = $comment;
                        }
                    }
                    
                    $stmt3->bind_param("isis", $rating_id, $question, $percentage, $full_comment);
                    if (!$stmt3->execute()) {
                        throw new Exception('Error inserting hod rating details: ' . $stmt3->error);
                    }
                }
                $stmt3->close();
            }
        } else {
            // Insert rating details for new ratings
            $stmt2 = $conn->prepare("INSERT INTO rating_details (rating_id, question, percentage, comment) VALUES (?, ?, ?, ?)");
            if (!$stmt2) {
                throw new Exception('Database error: ' . $conn->error);
            }
            
            foreach ($ratings as $rating) {
                $question = $rating['question'] ?? '';
                $percentage = $rating['percentage'] ?? 0;
                $comment = $rating['comment'] ?? '';
                
                $stmt2->bind_param("isis", $rating_id, $question, $percentage, $comment);
                if (!$stmt2->execute()) {
                    throw new Exception('Error inserting rating details: ' . $stmt2->error);
                }
            }
            $stmt2->close();
            
            // Insert task data into hod_rating_details table with new structure (only for new ratings)
            if ($has_hod_columns && $has_hod_comment) {
                $stmt3 = $conn->prepare("INSERT INTO hod_rating_details (rating_id, task_name, hod_self_percentage, comment) VALUES (?, ?, ?, ?)");
                if (!$stmt3) {
                    throw new Exception('Database error: ' . $conn->error);
                }
                
                foreach ($ratings as $rating) {
                    $task_name = $rating['task_name'] ?? '';
                    $percentage = $rating['percentage'] ?? 0;
                    $comment_value = trim($rating['comment'] ?? '');
                    $comment_value = $comment_value === '' ? null : $comment_value;
                    
                    $stmt3->bind_param("isis", $rating_id, $task_name, $percentage, $comment_value);
                    if (!$stmt3->execute()) {
                        throw new Exception('Error inserting hod rating details: ' . $stmt3->error);
                    }
                }
                $stmt3->close();
            } elseif ($has_hod_columns) {
                $stmt3 = $conn->prepare("INSERT INTO hod_rating_details (rating_id, task_name, hod_self_percentage) VALUES (?, ?, ?)");
                if (!$stmt3) {
                    throw new Exception('Database error: ' . $conn->error);
                }
                
                foreach ($ratings as $rating) {
                    $task_name = $rating['task_name'] ?? '';
                    $percentage = $rating['percentage'] ?? 0;
                    
                    $stmt3->bind_param("isi", $rating_id, $task_name, $percentage);
                    if (!$stmt3->execute()) {
                        throw new Exception('Error inserting hod rating details: ' . $stmt3->error);
                    }
                }
                $stmt3->close();
            }
        }
        
        // Commit transaction
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'HOD self rating submitted successfully!',
            'rating_id' => $rating_id
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    error_log("HOD Self Rating Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} finally {
    $conn->close();
}
?>
