<?php
/**
 * Telegram Bot Webhook Handler
 * This file receives updates from Telegram when users interact with the bot
 * 
 * To set webhook, use: https://api.telegram.org/bot<BOT_TOKEN>/setWebhook?url=<YOUR_DOMAIN>/telegram_webhook.php
 */

require 'db.php';

// Bot token
$botToken = '8527376114:AAFfyCLzHKFZJseDOG6NhHRfFn610DDZao0';

// Get the update from Telegram
$update = json_decode(file_get_contents('php://input'), true);

// Log the update for debugging
error_log("Telegram Update: " . json_encode($update));

if (!$update) {
    http_response_code(200);
    exit;
}

// Handle different types of updates
if (isset($update['message'])) {
    $message = $update['message'];
    $chatId = $message['chat']['id'];
    $userId = $message['from']['id'];
    $username = $message['from']['username'] ?? '';
    $firstName = $message['from']['first_name'] ?? '';
    $text = $message['text'] ?? '';
    
    // Check if table has telegram_chat_id column
    $check_column = $conn->query("SHOW COLUMNS FROM employees LIKE 'telegram_chat_id'");
    $has_telegram_column = $check_column->num_rows > 0;
    
    if (!$has_telegram_column) {
        // Create column if it doesn't exist
        $conn->query("ALTER TABLE employees ADD COLUMN telegram_chat_id VARCHAR(50) NULL");
        $conn->query("ALTER TABLE users ADD COLUMN telegram_chat_id VARCHAR(50) NULL");
    }
    
    // Handle /start command
    if ($text === '/start') {
        // Try to find user by username or phone number
        $find_user = $conn->prepare("
            SELECT id, username, first_name, last_name 
            FROM employees 
            WHERE username = ? OR contact_number = ?
            LIMIT 1
        ");
        $find_user->bind_param("ss", $username, $text);
        $find_user->execute();
        $user_result = $find_user->get_result();
        
        if ($user_result->num_rows > 0) {
            $user_data = $user_result->fetch_assoc();
            $employee_id = $user_data['id'];
            
            // Update telegram_chat_id
            $update_stmt = $conn->prepare("UPDATE employees SET telegram_chat_id = ? WHERE id = ?");
            $update_stmt->bind_param("si", $chatId, $employee_id);
            $update_stmt->execute();
            
            // Also update users table if exists
            $update_user_stmt = $conn->prepare("UPDATE users SET telegram_chat_id = ? WHERE username = ?");
            $update_user_stmt->bind_param("ss", $chatId, $user_data['username']);
            $update_user_stmt->execute();
            
            $response_text = "✅ Welcome! Your Telegram is now connected.\n\n";
            $response_text .= "You will receive notifications when tasks are assigned to you.";
        } else {
            $response_text = "❌ User not found. Please contact your administrator.\n\n";
            $response_text .= "Your Telegram Username: @{$username}\n";
            $response_text .= "Your Chat ID: {$chatId}";
        }
        
        // Send response
        sendTelegramResponse($botToken, $chatId, $response_text);
    } else {
        // Default response
        $response_text = "👋 Hello! Send /start to connect your Telegram account.";
        sendTelegramResponse($botToken, $chatId, $response_text);
    }
}

// Function to send response to Telegram
function sendTelegramResponse($botToken, $chatId, $text) {
    $url = "https://api.telegram.org/bot{$botToken}/sendMessage";
    $data = [
        'chat_id' => $chatId,
        'text' => $text
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_exec($ch);
    curl_close($ch);
}

// Always return 200 OK to Telegram
http_response_code(200);
?>

