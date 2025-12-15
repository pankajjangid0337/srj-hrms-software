<?php
/**
 * Send Telegram notification to employee/HOD
 * 
 * @param string $chatId Telegram chat ID of the recipient
 * @param string $message Message to send
 * @return array Response with success status and message
 */
function sendTelegramMessage($chatId, $message) {
    // Bot token from BotFather
    $botToken = '8527376114:AAFfyCLzHKFZJseDOG6NhHRfFn610DDZao0';
    
    // Telegram API URL
    $url = "https://api.telegram.org/bot{$botToken}/sendMessage";
    
    // Prepare data
    $data = [
        'chat_id' => $chatId,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];
    
    // Initialize cURL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    // Execute request
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Parse response
    $result = json_decode($response, true);
    
    if ($httpCode == 200 && isset($result['ok']) && $result['ok']) {
        return [
            'success' => true,
            'message' => 'Message sent successfully',
            'response' => $result
        ];
    } else {
        return [
            'success' => false,
            'message' => isset($result['description']) ? $result['description'] : 'Failed to send message',
            'response' => $result
        ];
    }
}

/**
 * Format task notification message
 */
function formatTaskNotification($taskTitle, $taskDescription, $dueDate, $priority, $assignedByName) {
    $priorityEmoji = [
        'low' => '🟢',
        'medium' => '🟡',
        'high' => '🔴'
    ];
    
    $emoji = $priorityEmoji[strtolower($priority)] ?? '📋';
    
    $message = "📋 <b>New Task Assigned!</b>\n\n";
    $message .= "📌 <b>Title:</b> {$taskTitle}\n\n";
    
    if (!empty($taskDescription)) {
        $message .= "📝 <b>Description:</b> {$taskDescription}\n\n";
    }
    
    if (!empty($dueDate)) {
        $message .= "📅 <b>Due Date:</b> {$dueDate}\n\n";
    }
    
    $message .= "{$emoji} <b>Priority:</b> " . ucfirst($priority) . "\n\n";
    $message .= "👤 <b>Assigned By:</b> {$assignedByName}\n\n";
    $message .= "✅ Please check your tasks dashboard for more details.";
    
    return $message;
}
?>

