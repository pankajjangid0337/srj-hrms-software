<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('User not logged in');
    }

    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['tasks']) || !is_array($input['tasks'])) {
        throw new Exception('Invalid data format');
    }

    $tasks = $input['tasks'];
    $inserted = 0;
    $errors = [];

    // Get current user ID for assigned_by
    $assigned_by = $_SESSION['user_id'];

    // Ensure tasks.status column supports all required statuses
    $requiredStatuses = [
        'Pending',
        'In Progress',
        'Completed',
        'Cancel',
        'Not Important',
        'Required team for make in House'
    ];

    try {
        $statusCheck = $conn->query("SHOW COLUMNS FROM tasks LIKE 'status'");
        if ($statusCheck && $statusCheck->num_rows > 0) {
            $statusInfo = $statusCheck->fetch_assoc();
            $statusType = $statusInfo['Type'] ?? '';
            if (stripos($statusType, 'enum(') === 0) {
                $matches = [];
                preg_match_all("/'([^']*)'/", $statusType, $matches);
                $currentStatuses = $matches[1] ?? [];
                $missing = array_diff($requiredStatuses, $currentStatuses);
                if (!empty($missing)) {
                    $updatedStatuses = array_values(array_unique(array_merge($currentStatuses, $requiredStatuses)));
                    $sanitized = array_map(function($value) use ($conn) {
                        return $conn->real_escape_string($value);
                    }, $updatedStatuses);
                    $enumSql = "'" . implode("','", $sanitized) . "'";
                    $defaultClause = in_array('Pending', $updatedStatuses, true) ? " DEFAULT 'Pending'" : '';
                    $conn->query("ALTER TABLE tasks MODIFY status ENUM($enumSql) NOT NULL$defaultClause");
                }
            }
        }
    } catch (Exception $e) {
        error_log("Failed to ensure tasks.status enum: " . $e->getMessage());
    }

    // Prepare insert statement
    $stmt = $conn->prepare("
        INSERT INTO tasks (title, description, status, priority, assigned_to, department, from_date, in_progress_date, due_date, attachments, assigned_by, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    // Helper function to find column value by flexible matching (handles variations in column names)
    function getColumnValue($task, $possibleNames) {
        // Normalize task keys - create lookup array with multiple normalized versions
        $normalizedTaskLookup = [];
        foreach ($task as $key => $value) {
            $originalKey = $key;
            $trimmedKey = trim($key);
            $lowerKey = strtolower($trimmedKey);
            $normalizedKey = preg_replace('/\s+/', ' ', $trimmedKey); // Normalize multiple spaces to single space
            
            // Store value against all possible key variations
            if (!isset($normalizedTaskLookup[$originalKey])) {
                $normalizedTaskLookup[$originalKey] = $value;
            }
            if (!isset($normalizedTaskLookup[$trimmedKey])) {
                $normalizedTaskLookup[$trimmedKey] = $value;
            }
            if (!isset($normalizedTaskLookup[$lowerKey])) {
                $normalizedTaskLookup[$lowerKey] = $value;
            }
            if (!isset($normalizedTaskLookup[$normalizedKey])) {
                $normalizedTaskLookup[$normalizedKey] = $value;
            }
            if (!isset($normalizedTaskLookup[strtolower($normalizedKey)])) {
                $normalizedTaskLookup[strtolower($normalizedKey)] = $value;
            }
        }
        
        // Try to find value using all possible name variations
        foreach ($possibleNames as $name) {
            $originalName = $name;
            $trimmedName = trim($name);
            $lowerName = strtolower($trimmedName);
            $normalizedName = preg_replace('/\s+/', ' ', $trimmedName);
            
            // Try exact match first
            $testKeys = [$originalName, $trimmedName, $lowerName, $normalizedName, strtolower($normalizedName)];
            
            foreach ($testKeys as $testKey) {
                if (isset($normalizedTaskLookup[$testKey])) {
                    $value = $normalizedTaskLookup[$testKey];
                    if ($value !== null && $value !== '' && trim($value) !== '') {
                        return trim($value);
                    }
                }
            }
        }
        
        // Try case-insensitive partial matching (for "Task Attachments / File Upload" matching "Task Attachments")
        foreach ($possibleNames as $name) {
            $normalizedName = strtolower(preg_replace('/\s+/', ' ', trim($name)));
            foreach ($task as $key => $value) {
                $normalizedKey = strtolower(preg_replace('/\s+/', ' ', trim($key)));
                // Check if keys match partially (one contains the other)
                if (strpos($normalizedKey, $normalizedName) === 0 || strpos($normalizedName, $normalizedKey) === 0) {
                    if ($normalizedKey === $normalizedName || 
                        (strlen($normalizedName) > 5 && strlen($normalizedKey) > 5)) { // Only if significant match
                        if ($value !== null && $value !== '' && trim($value) !== '') {
                            return trim($value);
                        }
                    }
                }
            }
        }
        
        return '';
    }
    
    // Helper function to find user/employee ID by name (searches both users and employees tables)
    function findUserOrEmployeeId($conn, $name) {
        $name = trim($name);
        if (empty($name)) {
            return null;
        }
        
        // First, try to find in users table (HODs and other users)
        $userStmt = $conn->prepare("SELECT id FROM users WHERE (name LIKE ? OR username LIKE ?) AND (role = 'HOD' OR role = 'Director' OR role = 'Employee' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%') LIMIT 1");
        $searchTerm = "%$name%";
        $userStmt->bind_param("ss", $searchTerm, $searchTerm);
        $userStmt->execute();
        $userResult = $userStmt->get_result();
        if ($row = $userResult->fetch_assoc()) {
            $userStmt->close();
            return $row['id'];
        }
        $userStmt->close();
        
        // If not found in users table, try employees table
        // Search by first_name + last_name or full name
        $nameParts = explode(' ', $name);
        if (count($nameParts) >= 2) {
            $firstName = $nameParts[0];
            $lastName = implode(' ', array_slice($nameParts, 1));
            
            $empStmt = $conn->prepare("SELECT id FROM employees WHERE (CONCAT(first_name, ' ', last_name) LIKE ? OR first_name LIKE ? OR last_name LIKE ?) AND (role = 'Employee' OR role = 'HOD' OR role = 'Head' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%') LIMIT 1");
            $fullNameSearch = "%$name%";
            $firstNameSearch = "%$firstName%";
            $lastNameSearch = "%$lastName%";
            $empStmt->bind_param("sss", $fullNameSearch, $firstNameSearch, $lastNameSearch);
            $empStmt->execute();
            $empResult = $empStmt->get_result();
            if ($row = $empResult->fetch_assoc()) {
                $empStmt->close();
                return $row['id'];
            }
            $empStmt->close();
        } else {
            // Single name - try first_name or last_name
            $empStmt = $conn->prepare("SELECT id FROM employees WHERE (first_name LIKE ? OR last_name LIKE ?) AND (role = 'Employee' OR role = 'HOD' OR role = 'Head' OR role = 'sub-hod/employee' OR role LIKE 'HBM-%' OR role LIKE 'HSM-%' OR role LIKE 'PTM-%' OR role LIKE 'SMS-%') LIMIT 1");
            $nameSearch = "%$name%";
            $empStmt->bind_param("ss", $nameSearch, $nameSearch);
            $empStmt->execute();
            $empResult = $empStmt->get_result();
            if ($row = $empResult->fetch_assoc()) {
                $empStmt->close();
                return $row['id'];
            }
            $empStmt->close();
        }
        
        return null;
    }
    
    // Helper function to parse date (handles DD-MM-YYYY format and other formats)
    function parseDate($dateString) {
        if ($dateString === null || $dateString === '') {
            return null;
        }

        if ($dateString instanceof DateTime) {
            return $dateString->format('Y-m-d');
        }

        if (is_numeric($dateString)) {
            $serial = floatval($dateString);
            if ($serial > 0) {
                $unixTimestamp = ($serial - 25569) * 86400;
                if ($serial > 59) {
                    $unixTimestamp -= 86400;
                }
                if ($unixTimestamp >= 0) {
                    return gmdate('Y-m-d', (int)round($unixTimestamp));
                }
            }
        }

        $dateString = trim((string)$dateString);
        if ($dateString === '') {
            return null;
        }

        $dateString = preg_replace('/\x{00A0}|\t/u', ' ', $dateString);
        $baseVariants = array_unique([
            $dateString,
            preg_replace('/\s+/', ' ', $dateString)
        ]);

        $variants = [];
        foreach ($baseVariants as $variant) {
            $variants[] = $variant;
            $variants[] = str_replace('/', '-', $variant);
            $variants[] = str_replace('.', '-', $variant);
            $variants[] = str_replace(',', '-', $variant);
        }
        $variants = array_values(array_unique(array_filter($variants)));

        $strictFormats = [
            'Y-m-d',
            'Y/m/d',
            'Y.m.d',
            'd/m/Y',
            'm/d/Y',
            'd-m-Y',
            'm-d-Y',
            'd.m.Y',
            'm.d.Y',
            'd M Y',
            'j M Y',
            'M d Y',
            'M j, Y',
            'd-M-Y',
            'd-M-y',
            'd/m/y',
            'm/d/y',
            'Y-m-d H:i:s',
            'Y/m/d H:i:s',
            'd-m-Y H:i:s',
            'd/m/Y H:i:s',
            DateTime::ATOM
        ];

        foreach ($variants as $candidate) {
            if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $candidate, $matches)) {
                $day = (int)$matches[1];
                $month = (int)$matches[2];
                $year = (int)$matches[3];
                if (checkdate($month, $day, $year)) {
                    return sprintf('%04d-%02d-%02d', $year, $month, $day);
                }
            }

            foreach ($strictFormats as $format) {
                $dt = DateTime::createFromFormat($format, $candidate);
                if ($dt !== false) {
                    $errors = DateTime::getLastErrors();
                    if (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0) {
                        $formatted = $dt->format('Y-m-d');
                        if ($formatted !== '1970-01-01') {
                            return $formatted;
                        }
                    }
                }
            }
        }

        foreach ($variants as $candidate) {
            $parsed = strtotime($candidate);
            if ($parsed !== false) {
                $formatted = date('Y-m-d', $parsed);
                if ($formatted !== '1970-01-01') {
                    return $formatted;
                }
            }
        }

        return null;
    }

    foreach ($tasks as $index => $task) {
        try {
            // Debug: Log available column names for first row (only once)
            if ($index === 0) {
                error_log("Excel Column Names: " . implode(', ', array_keys($task)));
            }
            
            // Normalize column names (handle different possible column names with flexible matching)
            $title = getColumnValue($task, ['Task Title', 'Task title', 'task_title', 'Title', 'title']);
            $description = getColumnValue($task, ['Description', 'description']);
            $status = getColumnValue($task, ['Status', 'status']) ?: 'Pending';
            $priority = strtolower(getColumnValue($task, ['Priority', 'priority']) ?: 'medium');
            
            // Try multiple variations for "Assign To" including with/without parentheses
            $assignedTo = getColumnValue($task, [
                'Assign To (HODs & Employees)',
                'Assign To (HODs & Employees) ', // with trailing space
                'Assign To',
                'Assign to',
                'assign_to',
                'Assigned To',
                'Assigned to',
                'assigned_to',
                'Assignee',
                'assignee'
            ]);
            
            // Debug: Log the found value for Assign To
            if ($index === 0) {
                error_log("Found 'Assign To' value: " . ($assignedTo ?: '(empty)'));
            }
            
            $department = getColumnValue($task, ['Department', 'department']);
            $fromDate = getColumnValue($task, ['Assignment Date', 'Assignment date', 'assignment_date', 'From Date', 'From date', 'from_date']);
            $inProgressDate = getColumnValue($task, ['In Progress Date', 'In Progress date', 'in_progress_date', 'In Progress', 'in_progress']);
            $dueDate = getColumnValue($task, ['Due Date', 'Due date', 'due_date', 'Due', 'due']);
            
            // Handle "Task Attachments / File Upload" - try both full name and partial match
            $attachments = getColumnValue($task, [
                'Task Attachments / File Upload',
                'Task Attachments / File Upload ',
                'Task Attachments',
                'Task attachments',
                'task_attachments',
                'Attachments',
                'attachments'
            ]);

            // Validate required fields
            if (empty($title)) {
                $errors[] = "Row " . ($index + 2) . ": Task Title is required";
                continue;
            }

            // Validate status
            if (!in_array($status, ['Pending', 'In Progress', 'Completed', 'Cancel', 'Not Important', 'Required team for make in House'])) {
                $status = 'Pending';
            }

            // Validate priority
            if (!in_array($priority, ['low', 'medium', 'high'])) {
                $priority = 'medium';
            }

            // Handle Group Task - support comma-separated names in "Assign To"
            $assignedToNames = [];
            if (!empty($assignedTo)) {
                $separatorPattern = '/\s*(?:,|&|\/| and |\r\n|\n|\r|\t|;)\s*/i';
                $splitNames = preg_split($separatorPattern, $assignedTo);
                if ($splitNames !== false) {
                    $assignedToNames = array_map(function($name) {
                        return trim(preg_replace('/\s+/', ' ', $name));
                    }, $splitNames);
                    $assignedToNames = array_filter($assignedToNames);
                    $assignedToNames = array_values(array_unique($assignedToNames));
                }
            }
            
            if (empty($assignedToNames)) {
                // Provide more helpful error message
                $availableColumns = implode(', ', array_keys($task));
                $errors[] = "Row " . ($index + 2) . ": Assign To is required. Available columns: " . $availableColumns;
                continue;
            }
            
            // Find IDs for all assigned users/employees
            $assignedToIds = [];
            $notFoundNames = [];
            
            foreach ($assignedToNames as $assignedName) {
                $foundId = findUserOrEmployeeId($conn, $assignedName);
                if ($foundId) {
                    $assignedToIds[] = $foundId;
                } else {
                    $notFoundNames[] = $assignedName;
                }
            }
            
            if (!empty($notFoundNames)) {
                $errors[] = "Row " . ($index + 2) . ": Could not find user/employee: " . implode(', ', $notFoundNames);
            }
            
            if (empty($assignedToIds)) {
                $errors[] = "Row " . ($index + 2) . ": No valid users/employees found for assignment";
                continue;
            }

            // Parse dates
            $fromDateParsed = parseDate($fromDate);
            $inProgressDateParsed = parseDate($inProgressDate);
            $dueDateParsed = parseDate($dueDate);

            // Create a task for each assigned user/employee (Group Task support)
            foreach ($assignedToIds as $assignedToId) {
                $stmt->bind_param("sssssssssss", 
                    $title,
                    $description,
                    $status,
                    $priority,
                    $assignedToId,
                    $department,
                    $fromDateParsed,
                    $inProgressDateParsed,
                    $dueDateParsed,
                    $attachments,
                    $assigned_by
                );

                if ($stmt->execute()) {
                    $inserted++;
                } else {
                    $errors[] = "Row " . ($index + 2) . ": Failed to create task for user ID $assignedToId - " . $stmt->error;
                }
            }

        } catch (Exception $e) {
            $errors[] = "Row " . ($index + 2) . ": " . $e->getMessage();
        }
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'inserted' => $inserted,
        'total' => count($tasks),
        'errors' => $errors
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
