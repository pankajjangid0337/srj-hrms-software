# Task Reminder System Setup Guide

## Overview
Automated reminder system that sends Telegram notifications to employees/HODs based on task duration:
- **3-5 days duration**: 1 reminder 1 day before deadline
- **15-20 days duration**: 2 reminders (8 days before and 3 days before deadline)

## Installation Steps

### Step 1: Add Database Columns
Run the SQL script to add reminder tracking columns:
```sql
-- Execute: add_task_reminder_columns.sql
```

### Step 2: Test the Script Manually
Test the reminder script to ensure it works:
```bash
php send_task_reminders.php
```

Check the output and error logs to verify reminders are being sent correctly.

### Step 3: Setup Cron Job (Windows)

#### Option A: Using Task Scheduler (GUI)
1. Open **Task Scheduler** (search in Windows)
2. Click **Create Basic Task**
3. Name: "HRMS Task Reminders"
4. Trigger: **Daily** at your preferred time (e.g., 9:00 AM)
5. Action: **Start a program**
   - Program: `php` (or full path to php.exe, e.g., `C:\wamp64\bin\php\php8.x.x\php.exe`)
   - Arguments: `send_task_reminders.php`
   - Start in: `C:\wamp64\www\HRMS (2)\HRMS`
6. Click **Finish**

#### Option B: Using Task Scheduler (Command Line)
Open Command Prompt as Administrator and run:
```cmd
schtasks /create /tn "HRMS Task Reminders" /tr "php C:\wamp64\www\HRMS (2)\HRMS\send_task_reminders.php" /sc daily /st 09:00 /ru SYSTEM
```

### Step 4: Setup Cron Job (Linux/Mac)
Add to crontab (run daily at 9 AM):
```bash
crontab -e
```

Add this line:
```
0 9 * * * php /path/to/HRMS/send_task_reminders.php >> /path/to/HRMS/reminder_logs.txt 2>&1
```

### Step 5: Verify Cron Job
- Windows: Check Task Scheduler → Task Scheduler Library
- Linux/Mac: Check cron logs or run `crontab -l`

## How It Works

1. **Daily Execution**: Script runs once per day (via cron)
2. **Task Filtering**: 
   - Only processes tasks with status != 'Completed'
   - Only tasks with both `from_date` and `due_date` set
   - Only tasks assigned to users with Telegram chat IDs
3. **Reminder Logic**:
   - Calculates task duration (due_date - from_date)
   - Calculates days remaining until deadline
   - Sends reminders based on rules and updates tracking columns
4. **Prevents Duplicates**: Uses tracking columns to ensure each reminder is sent only once

## Troubleshooting

### Reminders Not Sending
1. Check if cron job is running: Verify in Task Scheduler (Windows) or cron logs (Linux)
2. Check PHP error logs: Look for errors in `send_task_reminders.php`
3. Verify Telegram chat IDs: Ensure employees have valid `telegram_chat_id` in database
4. Test manually: Run `php send_task_reminders.php` and check output

### Database Connection Issues
- Verify `db.php` has correct database credentials
- Check MySQL service is running

### Telegram Not Sending
- Verify bot token in `send_telegram_message.php`
- Check Telegram API is accessible
- Verify employee has valid `telegram_chat_id`

## Manual Testing
To test reminders manually:
```bash
php send_task_reminders.php
```

Check output for:
- Number of tasks processed
- Number of reminders sent
- Any error messages

## Notes
- Script runs daily, so reminders will be sent exactly on the specified day (8 days before, 3 days before, or 1 day before)
- If a task's deadline is extended, manually reset the reminder columns in database if needed
- Reminders are sent only once per task (tracked by database columns)

