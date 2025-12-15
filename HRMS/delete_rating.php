<?php
session_start();
require_once 'db.php';

// Disable error display for production
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        throw new Exception('User not logged in');
    }

        // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid input data');
    }

    $id = $input['id'] ?? '';

    // Validate required fields
    if (empty($id)) {
        throw new Exception('Rating ID is required');
    }
    
    // Log for debugging
    error_log("Delete rating request - ID: " . $id);
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // First delete from self_rating_details table (child records)
        $stmt2 = $conn->prepare("DELETE FROM self_rating_details WHERE rating_id = ?");
        $stmt2->bind_param("i", $id);

        if (!$stmt2->execute()) {
            throw new Exception('Failed to delete rating details: ' . $stmt2->error);
        }

        // Then delete from self_ratings table (parent record)
        $stmt = $conn->prepare("DELETE FROM self_ratings WHERE id = ?");        
        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            throw new Exception('Failed to delete rating: ' . $stmt->error);    
        }

        // Check if any row was actually deleted
        $affectedRows = $stmt->affected_rows;
        error_log("Delete rating - Affected rows: " . $affectedRows);
        
        if ($affectedRows === 0) {
            throw new Exception('No rating found with the given ID');
        }

            // Commit transaction
            $conn->commit();
        error_log("Delete rating - Transaction committed successfully for ID: " . $id);

        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Rating deleted successfully'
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
}
?>