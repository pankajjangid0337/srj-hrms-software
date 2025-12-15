# Task Data Retrieval System - Usage Guide

## Overview
This system provides a comprehensive API to retrieve task data from the `tasks` table with various filtering and sorting options.

## API Endpoint
```
get_task_data.php
```

## Available Parameters

### Basic Filters
- `id` - Get specific task by ID
- `employee_id` - Get tasks assigned to specific employee
- `status` - Filter by task status (Pending, In Progress, Completed)
- `priority` - Filter by priority (low, medium, high)

### Date Filters
- `from_date` - Get tasks due from this date (YYYY-MM-DD)
- `to_date` - Get tasks due until this date (YYYY-MM-DD)

### Special Filters
- `overdue_only=true` - Get only overdue tasks
- `with_employee_details=true` - Include employee information in results

### Sorting & Limiting
- `order_by` - Sort by field (created_at, due_date, title, priority, status)
- `order_direction` - Sort direction (ASC, DESC)
- `limit` - Limit number of results

## Usage Examples

### 1. Get All Tasks
```
get_task_data.php
```

### 2. Get Specific Task
```
get_task_data.php?id=5
```

### 3. Get Employee's Tasks
```
get_task_data.php?employee_id=3
```

### 4. Get Pending Tasks
```
get_task_data.php?status=Pending
```

### 5. Get Overdue Tasks
```
get_task_data.php?overdue_only=true
```

### 6. Get Tasks with Employee Details
```
get_task_data.php?with_employee_details=true
```

### 7. Get Recent Tasks (Last 10)
```
get_task_data.php?limit=10&order_by=created_at&order_direction=DESC
```

### 8. Get High Priority Tasks Due This Week
```
get_task_data.php?priority=high&from_date=2024-01-15&to_date=2024-01-21
```

### 9. Get Employee's Overdue Tasks
```
get_task_data.php?employee_id=3&overdue_only=true
```

### 10. Get Tasks Sorted by Due Date
```
get_task_data.php?order_by=due_date&order_direction=ASC
```

## Response Format

### Success Response
```json
{
    "success": true,
    "count": 5,
    "tasks": [
        {
            "id": 1,
            "title": "Complete Project Report",
            "description": "Finish the quarterly project report",
            "status": "In Progress",
            "priority": "high",
            "assigned_to": "3",
            "from_date": "2024-01-15",
            "due_date": "2024-01-20",
            "in_progress_date": "2024-01-16",
            "created_at": "2024-01-15 10:30:00",
            "isOverdue": 0,
            "employee_name": "John Doe",
            "employee_username": "john.doe",
            "employee_designation": "Developer"
        }
    ],
    "query_info": {
        "sql": "SELECT t.*, u.name as employee_name...",
        "filters_applied": {
            "task_id": null,
            "employee_id": "3",
            "status": null,
            "priority": null,
            "overdue_only": false,
            "with_employee_details": true,
            "from_date": null,
            "to_date": null,
            "limit": null,
            "order_by": "created_at",
            "order_direction": "DESC"
        }
    }
}
```

### Error Response
```json
{
    "success": false,
    "error": "Task not found",
    "task_id": 999
}
```

## Demo Page
Open `task_data_demo.html` in your browser to test the API with a user-friendly interface.

## JavaScript Usage

### Basic Fetch
```javascript
fetch('get_task_data.php')
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            console.log('Tasks:', data.tasks);
            console.log('Count:', data.count);
        } else {
            console.error('Error:', data.error);
        }
    });
```

### With Filters
```javascript
const params = new URLSearchParams({
    status: 'Pending',
    priority: 'high',
    with_employee_details: 'true',
    limit: '10'
});

fetch(`get_task_data.php?${params}`)
    .then(response => response.json())
    .then(data => {
        console.log('Filtered tasks:', data.tasks);
    });
```

### Get Employee's Tasks
```javascript
function getEmployeeTasks(employeeId) {
    return fetch(`get_task_data.php?employee_id=${employeeId}&with_employee_details=true`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                return data.tasks;
            } else {
                throw new Error(data.error);
            }
        });
}

// Usage
getEmployeeTasks(3).then(tasks => {
    console.log('Employee tasks:', tasks);
});
```

## Security Features
- ✅ Prepared statements to prevent SQL injection
- ✅ Input validation and sanitization
- ✅ Error handling with proper HTTP status codes
- ✅ Database connection management

## Performance Tips
- Use `limit` parameter to limit results
- Use specific filters to reduce query time
- Use `order_by` and `order_direction` for efficient sorting
- Consider using `overdue_only=true` instead of date filters for overdue tasks

## Database Schema
The system works with the following table structure:

### tasks table
- `id` (Primary Key)
- `title`
- `description`
- `status`
- `priority`
- `assigned_to` (Foreign Key to users.id)
- `from_date`
- `due_date`
- `in_progress_date`
- `created_at`

### users table (for employee details)
- `id` (Primary Key)
- `name`
- `username`
- `designation`
- `role`
