# Telegram Notification Setup Instructions

## Step 1: Database Setup

Run these SQL queries in your database:

```sql
-- Add telegram_chat_id column to employees table
ALTER TABLE employees ADD COLUMN telegram_chat_id VARCHAR(50) NULL;

-- Add telegram_chat_id column to users table
ALTER TABLE users ADD COLUMN telegram_chat_id VARCHAR(50) NULL;
```

## Step 2: Set Telegram Webhook

You need to set the webhook URL so Telegram can send updates to your server.

Replace `<YOUR_DOMAIN>` with your actual domain (e.g., `http://localhost/HRMS%20(2)/HRMS` or your live domain):

```
https://api.telegram.org/bot8527376114:AAFfyCLzHKFZJseDOG6NhHRfFn610DDZao0/setWebhook?url=<YOUR_DOMAIN>/telegram_webhook.php
```

**Example for localhost:**
```
https://api.telegram.org/bot8527376114:AAFfyCLzHKFZJseDOG6NhHRfFn610DDZao0/setWebhook?url=http://localhost/HRMS%20(2)/HRMS/telegram_webhook.php
```

**For live server:**
```
https://api.telegram.org/bot8527376114:AAFfyCLzHKFZJseDOG6NhHRfFn610DDZao0/setWebhook?url=https://yourdomain.com/telegram_webhook.php
```

Open this URL in your browser. You should see: `{"ok":true,"result":true,"description":"Webhook was set"}`

## Step 3: Connect Employee Telegram Accounts

1. Each employee/HOD needs to:
   - Open Telegram app
   - Search for your bot: `@pankajtest1_bot`
   - Start conversation with bot
   - Send `/start` command

2. The bot will automatically:
   - Find employee by username or phone number
   - Save their Telegram chat ID to database
   - Send confirmation message

## Step 4: Manual Chat ID Entry (Optional)

If automatic matching doesn't work, you can manually add chat IDs:

```sql
-- Update employee's telegram_chat_id manually
UPDATE employees SET telegram_chat_id = '123456789' WHERE username = 'employee_username';

-- Or update by employee ID
UPDATE employees SET telegram_chat_id = '123456789' WHERE id = 123;
```

## Step 5: Test Notification

1. Assign a task to an employee who has connected their Telegram
2. They should receive a notification on Telegram with task details

## Troubleshooting

### Webhook not working?
- Make sure your server is accessible from internet (for live server)
- Check if `telegram_webhook.php` is accessible
- Check server error logs

### Notifications not sending?
- Check if employee has `telegram_chat_id` in database
- Check PHP error logs for Telegram API errors
- Verify bot token is correct

### Employee not found when sending /start?
- Make sure employee's username or phone number matches in database
- Check `employees` table for correct username/contact_number

## Files Created

1. `send_telegram_message.php` - Function to send Telegram messages
2. `telegram_webhook.php` - Webhook handler for bot interactions
3. `save_task.php` - Updated to send notifications when tasks are assigned

## Notes

- Bot Token: `8527376114:AAFfyCLzHKFZJseDOG6NhHRfFn610DDZao0`
- Bot Username: `@pankajtest1_bot`
- Keep bot token secure and don't share it publicly

