<?php
session_start();
header('Content-Type: application/json');
require 'db.php';

// Function to extract task names from comments
function extractTaskNames($task_names) {
    if (empty($task_names)) {
        return '';
    }
    
    // Split by semicolon to get individual task comments
    $tasks = explode('; ', $task_names);
    $task_names_only = [];
    
    foreach ($tasks as $task) {
        $task = trim($task);
        if (empty($task)) continue;
        
        // Check if it contains "Description:" and extract only the task name part
        if (strpos($task, 'Description:') !== false) {
            // Split by "Description:" and take only the first part (task name)
            $parts = explode('Description:', $task);
            $task_name = trim($parts[0]);
            if (!empty($task_name)) {
                // Remove "Task: " prefix if present
                $task_name = preg_replace('/^Task:\s*/', '', $task_name);
                $task_names_only[] = $task_name;
            }
        } else {
            // If no "Description:" found, use the whole string as task name
            $clean_task = $task;
            // Remove "Task: " prefix if present
            $clean_task = preg_replace('/^Task:\s*/', '', $clean_task);
            $task_names_only[] = $clean_task;
        }
    }
    
    return implode(', ', $task_names_only);
}

// Function to combine task names from HOD and HR sources without duplicates
function combineTaskNames($hod_tasks, $hr_tasks) {
    $all_tasks = [];
    
    // Extract HOD tasks
    if (!empty($hod_tasks)) {
        $hod_task_list = extractTaskNames($hod_tasks);
        if (!empty($hod_task_list)) {
            $all_tasks = array_merge($all_tasks, explode(', ', $hod_task_list));
        }
    }
    
    // Extract HR tasks
    if (!empty($hr_tasks)) {
        $hr_task_list = extractTaskNames($hr_tasks);
        if (!empty($hr_task_list)) {
            $all_tasks = array_merge($all_tasks, explode(', ', $hr_task_list));
        }
    }
    
    // Remove duplicates and empty values
    $all_tasks = array_filter(array_unique($all_tasks), function($task) {
        return !empty(trim($task));
    });
    
    return implode(', ', $all_tasks);
}

function buildAttachments($fileUploadJson, $attachmentNamesString, $attachmentPathsString) {
    $attachments = [];
    $attachmentMap = [];

    if (!empty($fileUploadJson)) {
        $decoded = json_decode($fileUploadJson, true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (empty($item)) {
                    continue;
                }
                $name = $item['file_name'] ?? null;
                $path = $item['file_path'] ?? null;
                if ($path) {
                    $key = $path;
                    $attachmentMap[$key] = [
                        'file_name' => $name ?? basename($path),
                        'file_path' => $path
                    ];
                }
            }
        }
    }

    if (!empty($attachmentPathsString)) {
        $paths = explode('||', $attachmentPathsString);
        $names = !empty($attachmentNamesString) ? explode('||', $attachmentNamesString) : [];
        foreach ($paths as $index => $path) {
            $path = trim($path);
            if ($path === '') {
                continue;
            }
            $name = isset($names[$index]) ? trim($names[$index]) : basename($path);
            $attachmentMap[$path] = [
                'file_name' => $name ?: basename($path),
                'file_path' => $path
            ];
        }
    }

    if (!empty($attachmentMap)) {
        $attachments = array_values($attachmentMap);
    }

    return $attachments;
}

try {
    // Get HOD ID from session or parameter
    $hod_id = $_SESSION['user_id'] ?? $_GET['hod_id'] ?? null;
    
    if (!$hod_id) {
        echo json_encode(['success' => false, 'error' => 'HOD ID not provided']);
        exit;
    }
    
    // Check if new columns exist first
    $check_columns = $conn->query("SHOW COLUMNS FROM ratings LIKE 'hr_percentage'");
    $has_separate_columns = $check_columns->num_rows > 0;
    
    // Check if director_file_upload column exists
    $check_director_file = $conn->query("SHOW COLUMNS FROM ratings LIKE 'director_file_upload'");
    $has_director_file_column = $check_director_file->num_rows > 0;
    
    $director_file_select = $has_director_file_column ? 'r.director_file_upload' : 'NULL as director_file_upload';
    
    if ($has_separate_columns) {
        // Use new columns if they exist
        $sql = "SELECT r.id, r.employee_id, r.employee_name, r.total_percentage, r.star_rating, r.rating_date, r.created_at,
                   r.rated_by, r.rated_by_name, r.file_upload, $director_file_select,
                       COALESCE(r.hr_percentage, 0) as hr_percentage, 
                       COALESCE(r.hr_star_rating, 0) as hr_star_rating,
                       COALESCE(r.self_percentage, 0) as self_percentage, 
                       COALESCE(r.self_star_rating, 0) as self_star_rating,
                   GROUP_CONCAT(DISTINCT hrd.task_name SEPARATOR '; ') as hod_task_names,
                   GROUP_CONCAT(DISTINCT rd.comment SEPARATOR '; ') as hr_task_names,
                   GROUP_CONCAT(DISTINCT hsa.file_name SEPARATOR '||') as attachment_names,
                   GROUP_CONCAT(DISTINCT hsa.file_path SEPARATOR '||') as attachment_paths
                FROM ratings r
                LEFT JOIN hod_rating_details hrd ON r.id = hrd.rating_id
                LEFT JOIN rating_details rd ON r.id = rd.rating_id
            LEFT JOIN hod_self_rating_attachments hsa ON r.id = hsa.rating_id
                WHERE r.employee_id = ?
                GROUP BY r.id
                ORDER BY r.rating_date DESC, r.created_at DESC";
    } else {
        // Fallback to original columns
        $sql = "SELECT r.id, r.employee_id, r.employee_name, r.total_percentage, r.star_rating, r.rating_date, r.created_at,
                   r.rated_by, r.rated_by_name, r.file_upload, $director_file_select,
                   GROUP_CONCAT(DISTINCT hrd.task_name SEPARATOR '; ') as hod_task_names,
                   GROUP_CONCAT(DISTINCT rd.comment SEPARATOR '; ') as hr_task_names,
                   GROUP_CONCAT(DISTINCT hsa.file_name SEPARATOR '||') as attachment_names,
                   GROUP_CONCAT(DISTINCT hsa.file_path SEPARATOR '||') as attachment_paths
                FROM ratings r
                LEFT JOIN hod_rating_details hrd ON r.id = hrd.rating_id
                LEFT JOIN rating_details rd ON r.id = rd.rating_id
            LEFT JOIN hod_self_rating_attachments hsa ON r.id = hsa.rating_id
                WHERE r.employee_id = ?
                GROUP BY r.id
                ORDER BY r.rating_date DESC, r.created_at DESC";
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hod_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    // First, get all ratings and group by date to check for combined ratings
    $all_ratings = [];
    $date_ratings = []; // Group by date to check for combined ratings
    
    while ($row = $result->fetch_assoc()) {
        $all_ratings[] = $row;
        $date = $row['rating_date'];
        
        if (!isset($date_ratings[$date])) {
            $date_ratings[$date] = ['hr_count' => 0, 'self_count' => 0];
        }
        
        // Count HR and Self ratings for each date
        if ($row['rated_by'] == $hod_id || $row['rated_by'] == (string)$hod_id) {
            $date_ratings[$date]['self_count']++;
        } else {
            $date_ratings[$date]['hr_count']++;
        }
    }
    
    // Create individual rating entries
    $monthly_ratings = [];
    foreach ($all_ratings as $row) {
        $rating_id = $row['id'];
        $date = $row['rating_date'];
        
        // Create unique key for each rating
        $key = $rating_id;
        
        // Check if this entry has both HR and Self ratings (new format) or if this date has both types
        if ($has_separate_columns) {
            $has_both_ratings = ($row['hr_percentage'] > 0 && $row['self_percentage'] > 0);
        } else {
            $has_both_ratings = ($date_ratings[$date]['hr_count'] > 0 && $date_ratings[$date]['self_count'] > 0);
        }
        
        $monthly_ratings[$key] = [
            'id' => $rating_id,
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'rating_date' => $date,
            'rating_id' => $rating_id,
            'created_at' => $row['created_at'],
            'hr_percentage' => 0,
            'hr_star_rating' => 0,
            'self_percentage' => 0,
            'self_star_rating' => 0,
            'hr_rated_by' => '',
            'has_hr_rating' => false,
            'has_self_rating' => false,
            'has_both_ratings' => $has_both_ratings,
            'task_names' => $row['hod_task_names'] ?? '',
            'hr_task_names' => $row['hr_task_names'] ?? '',
            'file_upload_json' => $row['file_upload'] ?? '',
            'director_file_upload_json' => $row['director_file_upload'] ?? '',
            'attachment_names' => $row['attachment_names'] ?? '',
            'attachment_paths' => $row['attachment_paths'] ?? ''
        ];
        
        // Use the new separate columns if available, otherwise fall back to old logic
        if ($has_separate_columns && ($row['hr_percentage'] > 0 || $row['self_percentage'] > 0)) {
            // New format with separate columns
            $monthly_ratings[$key]['hr_percentage'] = (int)$row['hr_percentage'];
            $monthly_ratings[$key]['hr_star_rating'] = (float)$row['hr_star_rating'];
            $monthly_ratings[$key]['self_percentage'] = (int)$row['self_percentage'];
            $monthly_ratings[$key]['self_star_rating'] = (float)$row['self_star_rating'];
            
            if ($row['hr_percentage'] > 0) {
                $monthly_ratings[$key]['has_hr_rating'] = true;
                $monthly_ratings[$key]['hr_rated_by'] = $row['rated_by_name'] ?? 'HR';
            }
            if ($row['self_percentage'] > 0) {
                $monthly_ratings[$key]['has_self_rating'] = true;
            }
        } else {
            // Fallback to old logic for backward compatibility
            if ($row['rated_by'] == $hod_id || $row['rated_by'] == (string)$hod_id) {
                // Self rating
                $monthly_ratings[$key]['self_percentage'] = (int)$row['total_percentage'];
                $monthly_ratings[$key]['self_star_rating'] = (float)$row['star_rating'];
                $monthly_ratings[$key]['has_self_rating'] = true;
            } else {
                // HR rating
                $monthly_ratings[$key]['hr_percentage'] = (int)$row['total_percentage'];
                $monthly_ratings[$key]['hr_star_rating'] = (float)$row['star_rating'];
                $monthly_ratings[$key]['hr_rated_by'] = $row['rated_by_name'] ?? 'HR';
                $monthly_ratings[$key]['has_hr_rating'] = true;
            }
        }
    }
    
    // Fetch Fixed KRA Ratings from hod_kra_self_ratings table
    $currentMonth = date('Y-m');
    $fixedKraRatings = [];
    
    // Check if hod_kra_self_ratings table exists
    $checkKraTable = $conn->query("SHOW TABLES LIKE 'hod_kra_self_ratings'");
    if ($checkKraTable->num_rows > 0) {
        // Get all unique submissions (grouped by rating_month and created_at) to show each submission separately
        $kraSql = "SELECT DISTINCT rating_month, created_at
                   FROM hod_kra_self_ratings 
                   WHERE hod_id = ? 
                   ORDER BY rating_month DESC, created_at DESC";
        $kraStmt = $conn->prepare($kraSql);
        $kraStmt->bind_param("i", $hod_id);
        $kraStmt->execute();
        $kraResult = $kraStmt->get_result();
        
        $monthSubmissions = [];
        while ($kraRow = $kraResult->fetch_assoc()) {
            $ratingMonth = $kraRow['rating_month'];
            $createdAt = $kraRow['created_at'];
            $key = $ratingMonth . '_' . $createdAt;
            
            if (!isset($monthSubmissions[$key])) {
                $monthSubmissions[$key] = [
                    'rating_month' => $ratingMonth,
                    'created_at' => $createdAt
                ];
            }
        }
        $kraStmt->close();
        
        // For each unique submission, calculate totals and create entry
        foreach ($monthSubmissions as $key => $submission) {
            $ratingMonth = $submission['rating_month'];
            $createdAt = $submission['created_at'];
            
            // Get totals for this specific submission (by created_at)
            $totalsSql = "SELECT 
                         SUM(COALESCE(self_rating, 0)) as total_self_rating,
                         SUM(COALESCE(director_rating, 0)) as total_director_rating,
                         COUNT(*) as kra_count
                         FROM hod_kra_self_ratings 
                         WHERE hod_id = ? AND rating_month = ? AND created_at = ?";
            $totalsStmt = $conn->prepare($totalsSql);
            $totalsStmt->bind_param("iss", $hod_id, $ratingMonth, $createdAt);
            $totalsStmt->execute();
            $totalsResult = $totalsStmt->get_result();
            $totalsRow = $totalsResult->fetch_assoc();
            $totalsStmt->close();
            
            $totalSelfRating = floatval($totalsRow['total_self_rating']);
            $totalDirectorRating = floatval($totalsRow['total_director_rating']);
            $kraCount = intval($totalsRow['kra_count']);
            
            // Only add if there are ratings for this submission (either self or director)
            if ($kraCount > 0 && ($totalSelfRating > 0 || $totalDirectorRating > 0)) {
                // Get individual KRA point ratings for this specific submission
                $kraDetailsSql = "SELECT fkp.kra_point_id, fkp.kra_name, fkp.rating_weight, 
                                 COALESCE(hksr.self_rating, 0) as self_rating,
                                 COALESCE(hksr.director_rating, 0) as director_rating
                                 FROM fixed_kra_points fkp
                                 LEFT JOIN hod_kra_self_ratings hksr ON fkp.hod_id = hksr.hod_id 
                                 AND fkp.kra_point_id = hksr.kra_point_id 
                                 AND hksr.rating_month = ? AND hksr.created_at = ?
                                 WHERE fkp.hod_id = ? AND fkp.is_fixed = 1
                                 ORDER BY fkp.kra_point_id ASC";
                $kraDetailsStmt = $conn->prepare($kraDetailsSql);
                $kraDetailsStmt->bind_param("ssi", $ratingMonth, $createdAt, $hod_id);
                $kraDetailsStmt->execute();
                $kraDetailsResult = $kraDetailsStmt->get_result();
                
                $kraTaskNames = [];
                while ($kraDetail = $kraDetailsResult->fetch_assoc()) {
                    if ($kraDetail['self_rating'] > 0) {
                        $kraTaskNames[] = $kraDetail['kra_name'] . ' (' . $kraDetail['self_rating'] . '%)';
                    }
                }
                $kraDetailsStmt->close();
                
                // Create unique ID using rating_month and created_at timestamp
                $uniqueId = 'fixed_kra_' . $ratingMonth . '_' . str_replace([' ', ':', '-'], '', $createdAt);
                
                $fixedKraRatings[] = [
                    'id' => $uniqueId,
                    'employee_id' => $hod_id,
                    'employee_name' => 'Fixed KRA Rating',
                    'rating_date' => $ratingMonth,
                    'created_at' => $createdAt,
                    'hr_percentage' => round($totalDirectorRating, 2),
                    'hr_star_rating' => round($totalDirectorRating / 20, 1),
                    'self_percentage' => round($totalSelfRating, 2),
                    'self_star_rating' => round($totalSelfRating / 20, 1),
                    'hr_rated_by' => 'Director',
                    'has_hr_rating' => $totalDirectorRating > 0,
                    'has_self_rating' => $totalSelfRating > 0,
                    'has_both_ratings' => $totalSelfRating > 0 && $totalDirectorRating > 0,
                    'is_fixed_kra' => true,
                    'task_name' => implode(', ', $kraTaskNames),
                    'attachments' => []
                ];
            }
        }
    }
    
    // Convert to array - no coordinator score calculation
    $ratings = [];
    foreach ($monthly_ratings as $key => $data) {
        $hr_percentage = $data['hr_percentage'];
        $self_percentage = $data['self_percentage'];
        
        $rating = [
            'id' => 'rating_' . $data['rating_id'],
            'employee_id' => $data['employee_id'],
            'employee_name' => $data['employee_name'],
            'rating_date' => $data['rating_date'],
            'created_at' => $data['created_at'],
            'hr_percentage' => $hr_percentage,
            'hr_star_rating' => $data['hr_star_rating'],
            'self_percentage' => $self_percentage,
            'self_star_rating' => $data['self_star_rating'],
            'hr_rated_by' => $data['hr_rated_by'],
            'has_hr_rating' => $data['has_hr_rating'],
            'has_self_rating' => $data['has_self_rating'],
            'has_both_ratings' => $data['has_both_ratings'],
            'is_fixed_kra' => false,
            'task_name' => combineTaskNames($data['task_names'] ?? '', $data['hr_task_names'] ?? ''),
            'file_upload' => $data['file_upload_json'] ?? null,
            'director_file_upload' => $data['director_file_upload_json'] ?? null,
            'attachments' => buildAttachments(
                $data['file_upload_json'] ?? '',
                '', // Don't use attachment_names (from hod_self_rating_attachments table)
                ''  // Don't use attachment_paths (from hod_self_rating_attachments table)
            )
        ];
        
        $ratings[] = $rating;
    }
    
    // Add Fixed KRA Ratings to the ratings array
    $ratings = array_merge($ratings, $fixedKraRatings);
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'ratings' => $ratings,
        'count' => count($ratings)
    ]);
    
} catch (Exception $e) {
    error_log("Get HOD Self Ratings Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} finally {
    $conn->close();
}
?>
