<?php
/**
 * Get Telegram Chat ID
 * This file helps you get your Telegram chat ID
 * 
 * Steps:
 * 1. Open Telegram
 * 2. Search for @userinfobot
 * 3. Start the bot
 * 4. It will show your chat ID
 * 5. Copy that chat ID and use it below
 */

require 'db.php';

// If form is submitted, update database
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = $_POST['employee_id'] ?? '';
    $chat_id = $_POST['chat_id'] ?? '';
    
    if (!empty($employee_id) && !empty($chat_id)) {
        // Check if column exists
        $check_column = $conn->query("SHOW COLUMNS FROM employees LIKE 'telegram_chat_id'");
        $has_telegram_column = $check_column->num_rows > 0;
        
        if (!$has_telegram_column) {
            $conn->query("ALTER TABLE employees ADD COLUMN telegram_chat_id VARCHAR(50) NULL");
            $conn->query("ALTER TABLE users ADD COLUMN telegram_chat_id VARCHAR(50) NULL");
        }
        
        // Update telegram_chat_id
        $update_stmt = $conn->prepare("UPDATE employees SET telegram_chat_id = ? WHERE id = ?");
        $update_stmt->bind_param("si", $chat_id, $employee_id);
        
        if ($update_stmt->execute()) {
            // Also update users table
            $emp_query = $conn->prepare("SELECT username FROM employees WHERE id = ?");
            $emp_query->bind_param("i", $employee_id);
            $emp_query->execute();
            $emp_result = $emp_query->get_result();
            
            if ($emp_result->num_rows > 0) {
                $emp_data = $emp_result->fetch_assoc();
                $username = $emp_data['username'];
                
                $update_user_stmt = $conn->prepare("UPDATE users SET telegram_chat_id = ? WHERE username = ?");
                $update_user_stmt->bind_param("ss", $chat_id, $username);
                $update_user_stmt->execute();
            }
            
            $success_message = "✅ Chat ID updated successfully!";
        } else {
            $error_message = "❌ Failed to update: " . $update_stmt->error;
        }
    } else {
        $error_message = "❌ Please fill all fields";
    }
}

// Get all employees
$employees_query = $conn->query("SELECT id, first_name, last_name, username, telegram_chat_id FROM employees ORDER BY first_name");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Add Telegram Chat ID</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
        }
        .instructions {
            background: #e3f2fd;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .instructions ol {
            margin: 10px 0;
            padding-left: 20px;
        }
        form {
            margin: 20px 0;
        }
        label {
            display: block;
            margin: 10px 0 5px;
            font-weight: bold;
        }
        select, input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        button {
            background: #4CAF50;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            margin-top: 10px;
        }
        button:hover {
            background: #45a049;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #4CAF50;
            color: white;
        }
        tr:hover {
            background: #f5f5f5;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📱 Add Telegram Chat ID</h1>
        
        <?php if (isset($success_message)): ?>
            <div class="success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="error"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <div class="instructions">
            <h3>How to get your Telegram Chat ID:</h3>
            <ol>
                <li>Open Telegram app</li>
                <li>Search for <strong>@userinfobot</strong></li>
                <li>Start the bot</li>
                <li>Bot will show your Chat ID (like: 123456789)</li>
                <li>Copy that Chat ID and paste it below</li>
            </ol>
        </div>
        
        <form method="POST">
            <label for="employee_id">Select Employee:</label>
            <select name="employee_id" id="employee_id" required>
                <option value="">-- Select Employee --</option>
                <?php while ($emp = $employees_query->fetch_assoc()): ?>
                    <option value="<?php echo $emp['id']; ?>">
                        <?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name'] . ' (' . $emp['username'] . ')'); ?>
                        <?php if ($emp['telegram_chat_id']): ?>
                            - Already has Chat ID: <?php echo htmlspecialchars($emp['telegram_chat_id']); ?>
                        <?php endif; ?>
                    </option>
                <?php endwhile; ?>
            </select>
            
            <label for="chat_id">Telegram Chat ID:</label>
            <input type="text" name="chat_id" id="chat_id" placeholder="Enter Chat ID (e.g., 123456789)" required>
            
            <button type="submit">Save Chat ID</button>
        </form>
        
        <h3>Current Employees with Telegram Chat IDs:</h3>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Chat ID</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $employees_query->data_seek(0); // Reset pointer
                while ($emp = $employees_query->fetch_assoc()):
                ?>
                    <tr>
                        <td><?php echo $emp['id']; ?></td>
                        <td><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($emp['username']); ?></td>
                        <td><?php echo $emp['telegram_chat_id'] ? htmlspecialchars($emp['telegram_chat_id']) : '<span style="color: red;">Not set</span>'; ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</body>
</html>

