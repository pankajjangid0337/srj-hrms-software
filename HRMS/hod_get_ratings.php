<?php
// Suppress any warnings/notices that might corrupt JSON output
error_reporting(0);
ini_set('display_errors', 0);

// Start output buffering to catch any unexpected output
ob_start();

session_start();
header('Content-Type: application/json');
require_once 'db.php';

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([
            'success' => false,
            'message' => 'User not logged in'
        ]);
        exit;
    }
    
    // Get current user ID (HOD viewing their ratings)
    $current_user_id = $_SESSION['user_id'];
    
    // Query to get ratings for the current HOD (HR ratings given to this HOD)
    $sql = "
        SELECT 
            r.id,
            r.rating_date,
            r.total_percentage,
            r.created_at,
            r.employee_name,
            r.employee_id,
            r.rated_by,
            r.rated_by_name,
            'Performance Review' as process_type,
            '1/1' as mold_status,
            'HR Rating' as rating_type
        FROM ratings r
        WHERE r.employee_id = ?
        ORDER BY r.rating_date DESC
    ";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $stmt->bind_param("i", $current_user_id);
    $stmt->execute();
    
    $result = $stmt->get_result();
    $ratings = [];
    while($row = $result->fetch_assoc()) {
        $ratings[] = $row;
    }
    
    // Format the data for frontend
    $formattedRatings = [];
    foreach ($ratings as $rating) {
        // Format the rating date for better display
        $ratingDate = new DateTime($rating['rating_date']);
        $formattedMonth = $ratingDate->format('Y-m');
        
        $formattedRatings[] = [
            'id' => $rating['id'],
            'month' => $formattedMonth,
            'employee_name' => $rating['employee_name'],
            'display_name' => $rating['employee_name'],
            'process_type' => $rating['process_type'],
            'mold_status' => $rating['mold_status'],
            'total_percentage' => $rating['total_percentage'],
            'rating_type' => $rating['rating_type'], // 'HR Rating'
            'rated_by' => $rating['rated_by'],
            'rated_by_name' => $rating['rated_by_name'] ?? 'HR'
        ];
    }
    
    // Clean any unexpected output before sending JSON
    $unexpected_output = ob_get_clean();
    if (!empty($unexpected_output)) {
        error_log("Unexpected output in hod_get_ratings.php: " . $unexpected_output);
    }
    
    echo json_encode([
        'success' => true,
        'ratings' => $formattedRatings
    ]);
    
} catch (Exception $e) {
    // Log the error for debugging
    error_log("HOD Ratings API Error: " . $e->getMessage());
    
    // Clean any unexpected output before sending error JSON
    $unexpected_output = ob_get_clean();
    if (!empty($unexpected_output)) {
        error_log("Unexpected output in hod_get_ratings.php (error): " . $unexpected_output);
    }
    
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching ratings: ' . $e->getMessage()
    ]);
} finally {
    if (isset($stmt)) {
        $stmt->close();
    }
    if (isset($conn)) {
        $conn->close();
    }
}
?>