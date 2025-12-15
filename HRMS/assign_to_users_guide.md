# Assign To (Multiple Employees) - Users Table Integration Guide

## Overview
The "Assign To (Multiple Employees)" field in the task management system is already configured to dynamically fetch users from the `users` table where `role = 'Employee'`.

## How It Works

### 1. Database Structure
The system uses the `users` table with the following structure:
```sql
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255),
    designation VARCHAR(255),
    role VARCHAR(50),
    username VARCHAR(255),
    password VARCHAR(255)
);
```

### 2. API Endpoint
The system uses `get_employees.php` to fetch employees:
```php
<?php
// Fetches users where role = 'Employee'
$sql = "SELECT id, name, designation, role, username FROM users WHERE role = 'Employee'";
?>
```

### 3. Frontend Integration
The Select2 dropdown is configured in `tasks.html`:

```javascript
$('#assigned_to').select2({
    placeholder: "Select employees",
    width: '100%',
    dropdownParent: $('#taskModal'),
    allowClear: true,
    multiple: true,
    minimumInputLength: 0,
    ajax: {
        transport: function(params, success, failure) {
            // Use cached employees if available, else fetch
            if (employeesCache) {
                success({ results: employeesCache });
            } else {
                fetchEmployees().done(function(data) {
                    success({ results: data });
                }).fail(failure);
            }
        },
        processResults: function(data, params) {
            let results = [];
            data.forEach(function(emp) {
                let name = emp.name || 'Unknown Employee';
                results.push({
                    id: emp.id,
                    text: name,
                    name: name,
                    email: emp.username || ''
                });
            });
            return { results: results };
        }
    }
});
```

### 4. Data Flow
1. **User opens task modal** → Select2 dropdown is initialized
2. **User clicks on dropdown** → AJAX request to `get_employees.php`
3. **Backend processes request** → Queries `users` table for `role = 'Employee'`
4. **Data returned** → JSON array of employees
5. **Frontend processes data** → Populates dropdown with employee names
6. **User selects employees** → Employee IDs are stored in the form

## Current Implementation Status

✅ **Already Working:**
- Database connection established
- `get_employees.php` API endpoint created
- Select2 dropdown configured
- AJAX integration implemented
- Employee caching for performance
- Search functionality enabled
- Multiple selection support

## Testing the System

### 1. Check if Users Exist
Open `test_users.html` in your browser to test the API:
```
http://localhost/HRMS/HRMS/test_users.html
```

### 2. Test the Task Creation
1. Open `tasks.html`
2. Click "Create New Task"
3. Click on "Assign To (Multiple Employees)" dropdown
4. You should see a list of employees from the `users` table

### 3. API Direct Test
Test the API directly:
```
http://localhost/HRMS/HRMS/get_employees.php
```

## Sample Data Structure

### Users Table Example:
```json
[
    {
        "id": 1,
        "name": "John Doe",
        "designation": "Developer",
        "role": "Employee",
        "username": "john.doe"
    },
    {
        "id": 2,
        "name": "Jane Smith",
        "designation": "Designer",
        "role": "Employee",
        "username": "jane.smith"
    }
]
```

### Dropdown Display:
- **Text shown**: "John Doe"
- **Value stored**: 1
- **Additional info**: Username and designation available

## Features Included

### 1. **Dynamic Loading**
- Employees loaded on-demand
- No page refresh required

### 2. **Search Functionality**
- Type to search employee names
- Real-time filtering

### 3. **Multiple Selection**
- Select multiple employees
- Clear all selections option

### 4. **Performance Optimization**
- Employee data cached
- Reduces database queries

### 5. **Error Handling**
- Graceful fallback for missing data
- User-friendly error messages

## Troubleshooting

### If dropdown is empty:

1. **Check if users exist:**
   ```sql
   SELECT * FROM users WHERE role = 'Employee';
   ```

2. **Test API directly:**
   ```
   http://localhost/HRMS/HRMS/get_employees.php
   ```

3. **Check browser console:**
   - Open Developer Tools (F12)
   - Look for JavaScript errors
   - Check Network tab for failed requests

4. **Verify database connection:**
   - Check `db.php` configuration
   - Ensure database server is running

### If you need to add test users:

1. **Use the signup form:**
   - Go to `signup.html`
   - Create new employee accounts

2. **Or insert directly:**
   ```sql
   INSERT INTO users (name, designation, role, username, password) 
   VALUES ('Test Employee', 'Developer', 'Employee', 'test.employee', 'hashed_password');
   ```

## Customization Options

### 1. **Change Display Format**
Modify the `processResults` function in `tasks.html`:
```javascript
results.push({
    id: emp.id,
    text: emp.name + ' (' + emp.designation + ')', // Show designation
    name: emp.name,
    email: emp.username
});
```

### 2. **Add More Fields**
Update `get_employees.php` to include additional fields:
```php
$sql = "SELECT id, name, designation, role, username, email, phone FROM users WHERE role = 'Employee'";
```

### 3. **Filter by Department**
Add department filtering:
```php
$sql = "SELECT id, name, designation, role, username FROM users WHERE role = 'Employee' AND department = ?";
```

## Conclusion

The "Assign To (Multiple Employees)" field is **already fully functional** and integrated with the `users` table. The system:

- ✅ Fetches users from `users` table
- ✅ Filters by `role = 'Employee'`
- ✅ Displays employee names in dropdown
- ✅ Supports multiple selection
- ✅ Includes search functionality
- ✅ Caches data for performance

If you're not seeing employees in the dropdown, it's likely because:
1. No users exist in the database with `role = 'Employee'`
2. Database connection issues
3. JavaScript errors preventing the dropdown from loading

Use the test files provided to diagnose any issues.
