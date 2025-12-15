<?php
// Include database connection
require_once 'db.php';

// Set JSON header
header('Content-Type: application/json');

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate required fields
        if (!isset($_POST['employeeId']) || !isset($_POST['month']) || !isset($_POST['questions'])) {
            throw new Exception('Missing required fields');
        }
        
        $employeeId = trim($_POST['employeeId']);
        $month = trim($_POST['month']);
        $questions = json_decode($_POST['questions'], true);
        
        // Validate data
        if (empty($employeeId) || empty($month) || !is_array($questions)) {
            throw new Exception('Invalid data provided');
        }
        
        // Calculate average rating
        $totalPercentage = 0;
        foreach ($questions as $question) {
            if (!isset($question['percentage']) || !is_numeric($question['percentage'])) {
                throw new Exception('Invalid question data');
            }
            $totalPercentage += $question['percentage'];
        }
        $averagePercentage = $totalPercentage / count($questions);
        $averageRating = ($averagePercentage / 100) * 5;
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Insert into kra_ratings table
            $stmt = $conn->prepare("INSERT INTO kra_ratings (employee_id, month, self_rating, self_percentage, final_rating, final_percentage, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
            if (!$stmt) {
                throw new Exception('Database error: ' . $conn->error);
            }
            
            $stmt->bind_param("ssdddd", $employeeId, $month, $averageRating, $averagePercentage, $averageRating, $averagePercentage);
            
            if (!$stmt->execute()) {
                throw new Exception('Error inserting rating: ' . $stmt->error);
            }
            
            $ratingId = $stmt->insert_id;
            $stmt->close();
            
            // Insert question details
            $stmt2 = $conn->prepare("INSERT INTO rating_details (rating_id, question_id, percentage, comments) VALUES (?, ?, ?, ?)");
            if (!$stmt2) {
                throw new Exception('Database error: ' . $conn->error);
            }
            
            foreach ($questions as $question) {
                $questionId = $question['id'] ?? 0;
                $percentage = $question['percentage'] ?? 0;
                $comment = $question['comment'] ?? '';
                
                $stmt2->bind_param("iids", $ratingId, $questionId, $percentage, $comment);
                if (!$stmt2->execute()) {
                    throw new Exception('Error inserting question details: ' . $stmt2->error);
                }
            }
            
            $stmt2->close();
            
            // Commit transaction
            $conn->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Rating submitted successfully!',
                'ratingId' => $ratingId
            ]);
            
        } catch (Exception $e) {
            // Rollback transaction on error
            $conn->rollback();
            throw $e;
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

// Handle GET request to fetch ratings
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $month = $_GET['month'] ?? 'all';
        $search = $_GET['search'] ?? '';
        
        // Build safe query with prepared statements
        $sql = "SELECT r.*, e.name as employee_name, e.designation 
                FROM kra_ratings r 
                JOIN employees e ON r.employee_id = e.id 
                WHERE 1=1";
        
        $params = [];
        $types = '';
        
        if ($month !== 'all') {
            $sql .= " AND r.month = ?";
            $params[] = $month;
            $types .= 's';
        }
        
        if (!empty($search)) {
            $sql .= " AND (e.name LIKE ? OR e.designation LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $types .= 'ss';
        }
        
        $sql .= " ORDER BY r.created_at DESC";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Database error: ' . $conn->error);
        }
        
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        
        if (!$stmt->execute()) {
            throw new Exception('Error fetching ratings: ' . $stmt->error);
        }
        
        $result = $stmt->get_result();
        $ratings = [];
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $ratings[] = $row;
            }
        }
        
        $stmt->close();
        
        echo json_encode([
            'success' => true,
            'data' => $ratings
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }
}

$conn->close();
?>