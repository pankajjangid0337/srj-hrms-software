<?php
header('Content-Type: application/json');
require_once 'config.php';

// Get the raw POST data
$input = json_decode(file_get_contents('php://input'), true);

try {
    // Validate input
    if (!isset($input['employee_id']) || empty($input['employee_id'])) {
        throw new Exception('Employee ID is required');
    }
    
    if (!isset($input['total_percentage']) || $input['total_percentage'] < 0 || $input['total_percentage'] > 100) {
        throw new Exception('Invalid percentage value');
    }
    
    // Begin transaction
    $pdo->beginTransaction();
    
    // Insert main rating record
    $sql = "
        INSERT INTO ratings (
            employee_id, 
            rated_employee_id, 
            total_percentage, 
            star_rating, 
            rating_date, 
            rating_type,
            created_at
        ) VALUES (
            :employee_id,
            :rated_employee_id,
            :total_percentage,
            :star_rating,
            :rating_date,
            :rating_type,
            NOW()
        )
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':employee_id', $input['employee_id'], PDO::PARAM_INT);
    $stmt->bindParam(':rated_employee_id', $input['employee_id'], PDO::PARAM_INT); // Self-rating
    $stmt->bindParam(':total_percentage', $input['total_percentage'], PDO::PARAM_INT);
    $stmt->bindParam(':star_rating', $input['star_rating'], PDO::PARAM_STR);
    $stmt->bindParam(':rating_date', $input['rating_date'], PDO::PARAM_STR);
    $stmt->bindValue(':rating_type', 'self', PDO::PARAM_STR); // 'self' for self-rating
    
    $stmt->execute();
    $rating_id = $pdo->lastInsertId();
    
    // Insert individual question ratings
    if (isset($input['ratings']) && is_array($input['ratings'])) {
        $questionSql = "
            INSERT INTO rating_details (
                rating_id,
                question,
                percentage,
                comments,
                created_at
            ) VALUES (
                :rating_id,
                :question,
                :percentage,
                :comments,
                NOW()
            )
        ";
        
        $questionStmt = $pdo->prepare($questionSql);
        
        foreach ($input['ratings'] as $questionRating) {
            $questionStmt->bindParam(':rating_id', $rating_id, PDO::PARAM_INT);
            $questionStmt->bindParam(':question', $questionRating['question'], PDO::PARAM_STR);
            $questionStmt->bindParam(':percentage', $questionRating['percentage'], PDO::PARAM_INT);
            $questionStmt->bindParam(':comments', $questionRating['comment'], PDO::PARAM_STR);
            $questionStmt->execute();
        }
    }
    
    // Commit transaction
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Rating saved successfully',
        'rating_id' => $rating_id
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    $pdo->rollBack();
    
    echo json_encode([
        'success' => false,
        'message' => 'Error saving rating: ' . $e->getMessage()
    ]);
}
?>