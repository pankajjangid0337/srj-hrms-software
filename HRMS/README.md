# HRMS - Employee Management System

## Overview
This is a Human Resource Management System (HRMS) that allows employees to sign up using their Aadhaar numbers and access various HR services.

## Features
- **Employee Signup**: Pre-approved employees can sign up using their Aadhaar numbers
- **Employee Dashboard**: Modern dashboard with quick actions and statistics
- **Complaint Management**: Employees can raise and track complaints
- **Notice Board**: HR can publish notices that employees can view
- **Secure Authentication**: Password hashing and session management

## Setup Instructions

### 1. Database Setup
1. Create a MySQL database named `hrms`
2. Run the SQL commands from `setup_master_employees.sql` to create the required tables
3. This will create:
   - `master_employees` table with 10 sample employees
   - Add `aadhaar` and `department` columns to the `users` table

### 2. Configuration
1. Update `db.php` with your database credentials:
   ```php
   $host = 'localhost';
   $username = 'your_db_username';
   $password = 'your_db_password';
   $database = 'hrms';
   ```

### 3. File Structure
```
HRMS/
├── db.php                          # Database connection
├── login.html                      # Login page
├── signup.html                     # Employee signup page
├── emp_dashboard.html              # Employee dashboard
├── emp_complaint.html              # Complaint form
├── emp_notice_board.html           # Notice board for employees
├── notice_board.html               # HR notice management
├── complaint.html                  # HR complaint management
├── login.php                       # Login backend
├── signup.php                      # Signup backend
├── get_complaints.php              # Get complaints list
├── get_complaint_details.php       # Get single complaint details
├── save_notice.php                 # Save new notice
├── get_notices.php                 # Get notices list
├── setup_master_employees.sql      # Database setup
└── script.js                       # Frontend JavaScript
```

## How to Use

### For Employees:
1. **Signup**: Go to `signup.html` and enter your details including Aadhaar number
   - Only employees with Aadhaar numbers in the `master_employees` table can sign up
   - Sample Aadhaar numbers: `123456789012`, `234567890123`, etc.

2. **Login**: Go to `login.html` and login with your username and password

3. **Dashboard**: After login, you'll see the employee dashboard with:
   - Quick statistics (attendance, leave balance, complaints, notices)
   - Quick actions (mark attendance, apply leave, raise complaint, view notices)
   - Recent activities and notices

### For HR:
1. **Manage Complaints**: Go to `complaint.html` to view and manage employee complaints
2. **Publish Notices**: Go to `notice_board.html` to create and publish notices
3. **View Employee Data**: Access employee information through the system

## Sample Data
The system comes with 10 sample employees with various roles:
- Software Engineers, HR Managers, Marketing Executives
- Accountants, Sales Managers, UI/UX Designers
- And many more roles across different departments

## Security Features
- Password hashing using PHP's `password_hash()`
- Prepared statements to prevent SQL injection
- Session management
- Aadhaar number validation (12 digits)
- Username uniqueness check
- Employee verification through master employees table

## Testing
1. Use any of the sample Aadhaar numbers from the `master_employees` table
2. Create a new account with a unique username
3. Login and explore the dashboard features

## Sample Aadhaar Numbers for Testing:
- `123456789012` - Rahul Kumar (Software Engineer)
- `234567890123` - Priya Sharma (HR Manager)
- `345678901234` - Amit Patel (Marketing Executive)
- `456789012345` - Neha Singh (Accountant)
- `567890123456` - Vikram Verma (Sales Manager)

## Troubleshooting
- If you get "Table doesn't exist" error, run the SQL from `setup_master_employees.sql`
- If signup fails, check that the Aadhaar number exists in `master_employees` table
- If login fails, ensure the user exists in the `users` table

## Future Enhancements
- Attendance management system
- Leave application and approval
- Payroll management
- Performance reviews
- Document management
- Mobile app support
