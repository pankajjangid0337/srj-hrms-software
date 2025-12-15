<?php
/**
 * Automated Task Reminder System (FLEXIBLE - Works for ANY task duration)
 * 
 * This script should be run via cron job daily (recommended: once per day at a specific time)
 * 
 * Flexible Reminder Rules (Based on Task Duration):
 * - Small tasks (1-5 days): 1 reminder 1 day before deadline
 * - Medium tasks (6-14 days): 2 reminders (50% time remaining + 1 day before)
 * - Long tasks (15+ days): 3 reminders (50% time remaining + 25% time remaining + 1 day before)
 * 
 * Cron job example (run daily at 9 AM):
 * 0 9 * * * php /path/to/send_task_reminders.php
 */

require_once 'db.php';
require_once 'send_telegram_message.php';

// Set timezone
date_default_timezone_set('Asia/Kolkata');

// Function to format reminder message
function formatReminderMessage($taskTitle, $taskDescription, $dueDate, $priority, $daysRemaining) {
    $priorityEmoji = [
        'low' => '🟢',
        'medium' => '🟡',
        'high' => '🔴'
    ];
    
    $emoji = $priorityEmoji[strtolower($priority)] ?? '📋';
    
    $message = "⏰ <b>Task Reminder!</b>\n\n";
    $message .= "📌 <b>Title:</b> {$taskTitle}\n\n";
    
    if (!empty($taskDescription)) {
        $message .= "📝 <b>Description:</b> {$taskDescription}\n\n";
    }
    
    $dueDateDisplay = date('d-m-Y', strtotime($dueDate));
    $message .= "📅 <b>Due Date:</b> {$dueDateDisplay}\n\n";
    
    if ($daysRemaining == 1) {
        $message .= "⚠️ <b>Deadline is tomorrow!</b>\n\n";
    } elseif ($daysRemaining <= 3) {
        $message .= "⚠️ <b>Only {$daysRemaining} days remaining!</b>\n\n";
    } elseif ($daysRemaining <= 7) {
        $message .= "⏳ <b>Days Remaining:</b> {$daysRemaining} days\n\n";
    } else {
        $message .= "📅 <b>Days Remaining:</b> {$daysRemaining} days\n\n";
    }
    
    $message .= "{$emoji} <b>Priority:</b> " . ucfirst($priority) . "\n\n";
    $message .= "✅ Please complete the task before the deadline.";
    
    return $message;
}

// Function to calculate task duration in days
function calculateTaskDuration($fromDate, $dueDate) {
    if (empty($fromDate) || empty($dueDate)) {
        return 0;
    }
    
    $from = new DateTime($fromDate);
    $due = new DateTime($dueDate);
    $interval = $from->diff($due);
    
    return $interval->days;
}

// Function to calculate days remaining until deadline
function calculateDaysRemaining($dueDate) {
    if (empty($dueDate)) {
        return -1; // No deadline set
    }
    
    // Normalize dates to just date (without time) for accurate calculation
    $today = new DateTime();
    $today->setTime(0, 0, 0);
    
    $due = new DateTime($dueDate);
    $due->setTime(0, 0, 0);
    
    $interval = $today->diff($due);
    $daysRemaining = (int)$interval->days;
    
    // Check if deadline has passed
    if ($today > $due) {
        return -$daysRemaining; // Negative for overdue
    }
    
    // If today is the same as due date, return 0 (deadline is today)
    if ($today == $due) {
        return 0;
    }
    
    return $daysRemaining;
}

try {
    // Fetch all active tasks (not completed) with assigned employees
    $query = "
        SELECT 
            t.id,
            t.title,
            t.description,
            t.status,
            t.priority,
            t.assigned_to,
            t.from_date,
            t.due_date,
            t.reminder_sent_8days,
            t.reminder_sent_3days,
            t.reminder_sent_1day,
            COALESCE(t.reminder_sent_50percent, 0) as reminder_sent_50percent,
            COALESCE(t.reminder_sent_25percent, 0) as reminder_sent_25percent,
            COALESCE(e.telegram_chat_id, u.telegram_chat_id) as telegram_chat_id,
            COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.name, 'Employee') as employee_name
        FROM tasks t
        LEFT JOIN users u ON t.assigned_to = u.id
        LEFT JOIN employees e ON (t.assigned_to = e.id OR u.username = e.username)
        WHERE t.status != 'Completed'
          AND t.due_date IS NOT NULL
          AND t.from_date IS NOT NULL
          AND (e.telegram_chat_id IS NOT NULL OR u.telegram_chat_id IS NOT NULL)
        ORDER BY t.due_date ASC
    ";
    
    $result = $conn->query($query);
    
    if (!$result) {
        error_log("Error fetching tasks: " . $conn->error);
        exit(1);
    }
    
    $remindersSent = 0;
    $tasksProcessed = 0;
    
    while ($task = $result->fetch_assoc()) {
        $tasksProcessed++;
        
        // Calculate task duration and days remaining
        $taskDuration = calculateTaskDuration($task['from_date'], $task['due_date']);
        $daysRemaining = calculateDaysRemaining($task['due_date']);
        
        // Skip if deadline has passed or no days remaining info
        if ($daysRemaining < 0) {
            continue;
        }
        
        // Skip if no Telegram chat ID
        if (empty($task['telegram_chat_id'])) {
            continue;
        }
        
        $shouldSendReminder = false;
        $reminderType = '';
        $updateColumn = '';
        
        // FLEXIBLE REMINDER LOGIC - Works for ANY task duration
        // Calculate reminder days based on percentage of time remaining
        
        // Calculate when reminders should be sent
        $daysFor50Percent = (int)ceil($taskDuration / 2); // 50% time remaining
        $daysFor25Percent = (int)ceil($taskDuration / 4); // 25% time remaining
        
        // Check reminders in priority order (most urgent first)
        
        // 1. Always send 1-day reminder (for all tasks with duration >= 1)
        if ($daysRemaining == 1 && $task['reminder_sent_1day'] == 0) {
            $shouldSendReminder = true;
            $reminderType = '1day';
            $updateColumn = 'reminder_sent_1day';
        }
        // 2. For tasks 15+ days: Send 25% reminder (if not already sent)
        elseif ($taskDuration >= 15 && $daysRemaining == $daysFor25Percent && $task['reminder_sent_25percent'] == 0) {
            $shouldSendReminder = true;
            $reminderType = '25percent';
            $updateColumn = 'reminder_sent_25percent';
        }
        // 3. For tasks 6+ days: Send 50% reminder (if not already sent)
        elseif ($taskDuration >= 6 && $daysRemaining == $daysFor50Percent && $task['reminder_sent_50percent'] == 0) {
            $shouldSendReminder = true;
            $reminderType = '50percent';
            $updateColumn = 'reminder_sent_50percent';
        }
        
        // Send reminder if needed
        if ($shouldSendReminder && !empty($updateColumn)) {
            // Format reminder message
            $reminderMessage = formatReminderMessage(
                $task['title'],
                $task['description'],
                $task['due_date'],
                $task['priority'],
                $daysRemaining
            );
            
            // Send Telegram message
            $telegramResponse = sendTelegramMessage($task['telegram_chat_id'], $reminderMessage);
            
            if ($telegramResponse['success']) {
                // Update reminder tracking in database
                $updateQuery = "UPDATE tasks SET {$updateColumn} = 1 WHERE id = ?";
                $updateStmt = $conn->prepare($updateQuery);
                
                if ($updateStmt) {
                    $updateStmt->bind_param("i", $task['id']);
                    
                    if ($updateStmt->execute()) {
                        $remindersSent++;
                        error_log("Reminder sent successfully for task ID: {$task['id']}, Type: {$reminderType}, Employee: {$task['employee_name']}");
                    } else {
                        error_log("Failed to update reminder status for task ID: {$task['id']}: " . $updateStmt->error);
                    }
                    
                    $updateStmt->close();
                } else {
                    error_log("Failed to prepare update statement for task ID: {$task['id']}: " . $conn->error);
                }
            } else {
                error_log("Failed to send Telegram reminder for task ID: {$task['id']}, Employee: {$task['employee_name']}, Error: " . $telegramResponse['message']);
            }
        }
    }
    
    // Log summary
    error_log("Task Reminder Script Summary: Processed {$tasksProcessed} tasks, Sent {$remindersSent} reminders");
    
    // Close connection
    $result->close();
    $conn->close();
    
    // Return success (for cron job logging)
    echo "Task reminders processed: {$tasksProcessed} tasks checked, {$remindersSent} reminders sent\n";
    exit(0);
    
} catch (Exception $e) {
    error_log("Error in send_task_reminders.php: " . $e->getMessage());
    exit(1);
}
?>

