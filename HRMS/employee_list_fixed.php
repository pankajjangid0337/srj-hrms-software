<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Employee Management System</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css"/>
  <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css"/>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
  <style>
    :root {
      --primary-color: #4f46e5;
      --primary-hover: #4338ca;
      --secondary-color: #6c757d;
      --success-color: #28a745;
      --danger-color: #dc3545;
      --warning-color: #ffc107;
      --light-bg: #f8f9fa;
      --dark-text: #212529;
      --border-radius: 8px;
      --box-shadow: 0 4px 12px rgba(0,0,0,0.08);
      --transition: all 0.3s ease;
    }
    body {
      background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
      min-height: 100vh;
      padding: 2rem;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      color: var(--dark-text);
    }
    .table-container {
      background: white;
      border-radius: var(--border-radius);
      padding: 2rem;
      box-shadow: var(--box-shadow);
      transition: var(--transition);
    }
    .table-container:hover {
      box-shadow: 0 8px 24px rgba(0,0,0,0.12);
    }
    .header-title {
      font-size: 1.8rem;
      font-weight: 700;
      color: var(--primary-color);
      margin-bottom: 1.5rem;
      position: relative;
      display: inline-block;
    }
    .header-title::after {
      content: '';
      position: absolute;
      bottom: -8px;
      left: 0;
      width: 60px;
      height: 4px;
      background: var(--primary-color);
      border-radius: 2px;
    }
    .btn-primary {
      background: var(--primary-color);
      border: none;
      padding: 0.5rem 1.25rem;
      font-weight: 500;
      letter-spacing: 0.5px;
      transition: var(--transition);
    }
    .btn-primary:hover {
      background: var(--primary-hover);
      transform: translateY(-2px);
    }
    .btn-primary:active {
      transform: translateY(0);
    }
    .btn-outline-primary {
      color: var(--primary-color);
      border-color: var(--primary-color);
    }
    .btn-outline-primary:hover {
      background: var(--primary-color);
      color: #fff;
    }
    .modal-header {
      background-color: var(--primary-color);
      color: white;
      border-radius: var(--border-radius) var(--border-radius) 0 0 !important;
    }
    .action-btn {
      margin-right: 0.5rem;
      transition: var(--transition);
    }
    .action-btn:hover {
      transform: scale(1.05);
    }
    .badge {
      padding: 0.5em 0.75em;
      font-weight: 500;
      border-radius: 50px;
    }
    
    /* Screen reader only class for accessibility */
    .sr-only {
      position: absolute;
      width: 1px;
      height: 1px;
      padding: 0;
      margin: -1px;
      overflow: hidden;
      clip: rect(0, 0, 0, 0);
      white-space: nowrap;
      border: 0;
    }
    .badge-primary {
      background-color: rgba(79, 70, 229, 0.1);
      color: var(--primary-color);
    }
    .badge-success {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }
    .badge-warning {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }
    .badge-danger {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }
    .form-control, .form-select {
      border-radius: var(--border-radius);
      padding: 0.5rem 0.75rem;
      border: 1px solid #dee2e6;
      transition: var(--transition);
    }
    .form-control:focus, .form-select:focus {
      border-color: var(--primary-color);
      box-shadow: 0 0 0 0.25rem rgba(79, 70, 229, 0.25);
    }
    .avatar {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background-color: var(--primary-color);
      color: white;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: 600;
      font-size: 1rem;
    }
    .status-indicator {
      display: inline-block;
      width: 10px;
      height: 10px;
      border-radius: 50%;
      margin-right: 6px;
    }
    .status-active {
      background-color: var(--success-color);
    }
    .status-inactive {
      background-color: var(--secondary-color);
    }
    .search-box {
      position: relative;
      margin-bottom: 1.5rem;
    }
    .search-box i {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--secondary-color);
    }
    .search-box input {
      padding-left: 40px;
      border-radius: 50px !important;
    }
    .dataTables_wrapper .dataTables_filter {
      display: none;
    }
    .toast-container {
      position: fixed;
      top: 20px;
      right: 20px;
      z-index: 1100;
    }
    .custom-tooltip {
      --bs-tooltip-bg: var(--primary-color);
    }
    @media (max-width: 768px) {
      body {
        padding: 1rem;
      }
      .table-container {
        padding: 1rem;
      }
    }
  </style>
</head>
<body>
  <div class="container table-container animate__animated animate__fadeIn">
    <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">
      <div>
        <h2 class="header-title">Employee Management</h2>
        <p class="text-muted mb-0">Manage your organization's workforce efficiently</p>
      </div>
      <button class="btn btn-primary mt-2 mt-md-0" data-bs-toggle="modal" data-bs-target="#employeeModal" id="addEmployeeBtn">
        <i class="bi bi-plus-lg me-1"></i> Add Employee
      </button>
    </div>
    <div class="search-box">
      <i class="bi bi-search"></i>
      <input type="search" class="form-control" id="searchInput" placeholder="Search employees...">
    </div>
    <table id="employeeTable" class="display nowrap" style="width:100%">
      <thead>
        <tr>
          <th></th>
          <th>Name</th>
          <th>Employee ID</th>
          <th>Role</th>
          <th>Designation</th>
          <th>Status</th>
          <th>Contact</th>
          <th>Joined</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="employeeData">
        <!-- Dynamic -->
      </tbody>
    </table>
  </div>
  <!-- Employee Modal -->
  <div class="modal fade" id="employeeModal" tabindex="-1" aria-labelledby="formTitle" aria-describedby="modalDescription">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <form id="employeeForm" class="needs-validation" novalidate>
          <div class="modal-header">
            <h5 class="modal-title" id="formTitle"><i class="bi bi-person-plus me-2"></i>Add New Employee</h5>
            <div id="modalDescription" class="sr-only">Employee management form for adding or editing employee details</div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body row g-3 p-4">
            <input type="hidden" name="id" id="emp_id">
            <div class="col-md-6">
              <label class="form-label">First Name</label>
              <input type="text" name="first_name" class="form-control" required>
              <div class="invalid-feedback">Please provide a first name.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Last Name</label>
              <input type="text" name="last_name" class="form-control" required>
              <div class="invalid-feedback">Please provide a last name.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Employee ID</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                <input type="text" name="employee_id" class="form-control" required>
              </div>
              <div class="invalid-feedback">Please provide an employee ID.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Role</label>
              <select name="role" class="form-select" required>
                <option value="">Select Role</option>
                <option value="HOD">HOD</option>
              </select>
              <div class="invalid-feedback">Please select a role.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Department</label>
              <select name="department" class="form-select" required>
                <option value="">Select Department</option>
                <option value="PTM">PTM</option>
                <option value="HSM">HSM</option>
                <option value="SMS">SMS</option>
                <option value="HBM">HBM</option>
              </select>
              <div class="invalid-feedback">Please select a department.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Designation</label>
              <input type="text" name="designation" class="form-control" required>
              <div class="invalid-feedback">Please provide a designation.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Gender</label>
              <select name="gender" class="form-select" required>
                <option value="">Select Gender</option>
                <option>Male</option>
                <option>Female</option>
                <option>Other</option>
                <option>Prefer not to say</option>
              </select>
              <div class="invalid-feedback">Please select a gender.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Contact Number</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                <input type="tel" name="contact_number" class="form-control" required>
              </div>
              <div class="invalid-feedback">Please provide a valid contact number.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Aadhar Card Number</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-credit-card"></i></span>
                <input type="text" name="aadhar_card" class="form-control" maxlength="12" pattern="[0-9]{12}" required>
              </div>
              <div class="invalid-feedback">Please provide a valid 12-digit Aadhar number.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">PAN Card Number</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-credit-card-2-front"></i></span>
                <input type="text" name="pan_card" class="form-control" maxlength="10" pattern="[A-Z]{5}[0-9]{4}[A-Z]{1}" required>
              </div>
              <div class="invalid-feedback">Please provide a valid PAN number (e.g., ABCDE1234F).</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">UAN Number</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-123"></i></span>
                <input type="text" name="uan_number" class="form-control" maxlength="12" pattern="[0-9]{12}" required>
              </div>
              <div class="invalid-feedback">Please provide a valid 12-digit UAN number.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">ESIC Number</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-shield-check"></i></span>
                <input type="text" name="esic_number" class="form-control" maxlength="17" required>
              </div>
              <div class="invalid-feedback">Please provide a valid ESIC number.</div>
            </div>
            <div class="col-12">
              <label class="form-label">Location/Address</label>
              <textarea name="location_address" class="form-control" rows="3" required></textarea>
              <div class="invalid-feedback">Please provide the complete address.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Father's Full Name</label>
              <input type="text" name="father_name" class="form-control" required>
              <div class="invalid-feedback">Please provide father's full name.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Experience (Years)</label>
              <input type="number" name="experience_years" class="form-control" min="0" max="50" required>
              <div class="invalid-feedback">Please provide experience in years.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Date of Birth</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-calendar"></i></span>
                <input type="date" name="dob" class="form-control" required>
              </div>
              <div class="invalid-feedback">Please provide a date of birth.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Date of Joining</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-briefcase"></i></span>
                <input type="date" name="doj" class="form-control" required>
              </div>
              <div class="invalid-feedback">Please provide a joining date.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Date of Leaving</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-box-arrow-right"></i></span>
                <input type="date" name="dol" class="form-control">
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Username</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                <input type="text" name="username" class="form-control" required>
              </div>
              <div class="invalid-feedback">Please provide a username.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input type="email" name="email" class="form-control" required>
              </div>
              <div class="invalid-feedback">Please provide a valid email.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Password</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" name="password" id="password" class="form-control" required minlength="6">
                <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                  <i class="bi bi-eye"></i>
                </button>
              </div>
              <div class="invalid-feedback">Please provide a password (minimum 6 characters).</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Confirm Password</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                <input type="password" name="confirm_password" id="confirmPassword" class="form-control" required>
                <button class="btn btn-outline-secondary" type="button" id="toggleConfirmPassword">
                  <i class="bi bi-eye"></i>
                </button>
              </div>
              <div class="invalid-feedback">Please confirm your password.</div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">
              <span id="submitBtnText">Save</span>
              <span class="spinner-border spinner-border-sm d-none" id="submitSpinner" role="status" aria-hidden="true"></span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <!-- Toast Notification -->
  <div class="toast-container">
    <div class="toast align-items-center text-white bg-success" id="successToast" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body">
          <i class="bi bi-check-circle-fill me-2"></i>
          <span id="toastMessage">Operation completed successfully!</span>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  </div>
  <!-- JS -->
  <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
  <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
  <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/pdfmake.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/vfs_fonts.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    $(document).ready(function () {
      // Toast initialization
      const toast = new bootstrap.Toast(document.getElementById('successToast'));
      // DataTable initialization
      const table = $('#employeeTable').DataTable({
        dom: "<'row'<'col-sm-12 col-md-6'B><'col-sm-12 col-md-6'f>>" +
             "<'row'<'col-sm-12'tr>>" +
             "<'row'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>",
        buttons: [
          {
            extend: 'copy',
            text: '<i class="bi bi-files"></i> Copy',
            className: 'btn btn-outline-secondary'
          },
          {
            extend: 'csv',
            text: '<i class="bi bi-filetype-csv"></i> CSV',
            className: 'btn btn-outline-primary'
          },
          {
            extend: 'excel',
            text: '<i class="bi bi-filetype-xlsx"></i> Excel',
            className: 'btn btn-outline-success'
          },
          {
            extend: 'pdf',
            text: '<i class="bi bi-filetype-pdf"></i> PDF',
            className: 'btn btn-outline-danger'
          },
          {
            extend: 'print',
            text: '<i class="bi bi-printer"></i> Print',
            className: 'btn btn-outline-info'
          }
        ],
        responsive: true,
        columnDefs: [
          {
            targets: 0,
            visible: false,
            searchable: false
          },
          {
            targets: -1,
            orderable: false,
            searchable: false
          }
        ],
        language: {
          search: "_INPUT_",
          searchPlaceholder: "Search...",
          lengthMenu: "Show _MENU_ entries",
          info: "Showing _START_ to _END_ of _TOTAL_ entries",
          infoEmpty: "Showing 0 to 0 of 0 entries",
          infoFiltered: "(filtered from _MAX_ total entries)",
          paginate: {
            first: '<i class="bi bi-chevron-double-left"></i>',
            last: '<i class="bi bi-chevron-double-right"></i>',
            next: '<i class="bi bi-chevron-right"></i>',
            previous: '<i class="bi bi-chevron-left"></i>'
          }
        }
      });
      // Custom search input
      $('#searchInput').on('keyup', function(){
        table.search($(this).val()).draw();
      });
      // Form validation
      (function () {
        'use strict'
        const forms = document.querySelectorAll('.needs-validation')
        Array.from(forms).forEach(function (form) {
          form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
              event.preventDefault()
              event.stopPropagation()
            } else {
              event.preventDefault();
              submitEmployeeForm();
            }
            form.classList.add('was-validated')
          }, false)
        })
      })();

      // Custom validation for Aadhar Card (12 digits)
      $('[name="aadhar_card"]').on('input', function() {
        const value = $(this).val().replace(/\D/g, '');
        if (value.length > 12) {
          $(this).val(value.substring(0, 12));
        }
      });

      // Custom validation for PAN Card (ABCDE1234F format)
      $('[name="pan_card"]').on('input', function() {
        const value = $(this).val().toUpperCase();
        $(this).val(value);
      });

      // Custom validation for UAN Number (12 digits)
      $('[name="uan_number"]').on('input', function() {
        const value = $(this).val().replace(/\D/g, '');
        if (value.length > 12) {
          $(this).val(value.substring(0, 12));
        }
      });

      // Custom validation for Contact Number (10 digits)
      $('[name="contact_number"]').on('input', function() {
        const value = $(this).val().replace(/\D/g, '');
        if (value.length > 10) {
          $(this).val(value.substring(0, 10));
        }
      });

      // Password toggle functionality
      $('#togglePassword').click(function() {
        const passwordField = $('#password');
        const icon = $(this).find('i');
        
        if (passwordField.attr('type') === 'password') {
          passwordField.attr('type', 'text');
          icon.removeClass('bi-eye').addClass('bi-eye-slash');
        } else {
          passwordField.attr('type', 'password');
          icon.removeClass('bi-eye-slash').addClass('bi-eye');
        }
      });

      $('#toggleConfirmPassword').click(function() {
        const confirmPasswordField = $('#confirmPassword');
        const icon = $(this).find('i');
        
        if (confirmPasswordField.attr('type') === 'password') {
          confirmPasswordField.attr('type', 'text');
          icon.removeClass('bi-eye').addClass('bi-eye-slash');
        } else {
          confirmPasswordField.attr('type', 'password');
          icon.removeClass('bi-eye-slash').addClass('bi-eye');
        }
      });

      // Password confirmation validation
      $('#confirmPassword').on('input', function() {
        const password = $('#password').val();
        const confirmPassword = $(this).val();
        
        if (password !== confirmPassword) {
          $(this)[0].setCustomValidity('Passwords do not match');
        } else {
          $(this)[0].setCustomValidity('');
        }
      });

      $('#password').on('input', function() {
        const password = $(this).val();
        const confirmPassword = $('#confirmPassword').val();
        
        if (confirmPassword && password !== confirmPassword) {
          $('#confirmPassword')[0].setCustomValidity('Passwords do not match');
        } else {
          $('#confirmPassword')[0].setCustomValidity('');
        }
      });
      function showToast(message) {
        $('#toastMessage').text(message);
        toast.show();
      }
      function formatDate(dateString) {
        if (!dateString || dateString === 'null' || dateString === 'undefined') return 'N/A';
        try {
          const date = new Date(dateString);
          if (isNaN(date.getTime())) return 'N/A';
          const options = { year: 'numeric', month: 'short', day: 'numeric' };
          return date.toLocaleDateString(undefined, options);
        } catch (error) {
          console.warn('Error formatting date:', dateString, error);
          return 'N/A';
        }
      }
      function getStatus(dol) {
        return dol ? 'Inactive' : 'Active';
      }
      function getStatusBadge(dol) {
        return dol ? 
          '<span class="badge badge-danger"><span class="status-indicator status-inactive"></span>Inactive</span>' : 
          '<span class="badge badge-success"><span class="status-indicator status-active"></span>Active</span>';
      }
      function getRoleBadge(role) {
        const colors = {
          'Employee': 'primary',
          'HOD': 'success'
        };
        const color = colors[role] || 'secondary';
        return `<span class="badge badge-${color}">${role}</span>`;
      }
      function getInitials(firstName, lastName) {
        // Check if firstName and lastName are defined and not null
        const first = firstName && firstName.trim() ? firstName.trim() : '';
        const last = lastName && lastName.trim() ? lastName.trim() : '';
        
        // Get first character of each name, or empty string if name is empty
        const firstInitial = first.length > 0 ? first.charAt(0) : '';
        const lastInitial = last.length > 0 ? last.charAt(0) : '';
        
        return (firstInitial + lastInitial).toUpperCase();
      }
      function loadEmployees() {
        $('#employeeTable').addClass('animate__animated animate__fadeIn');
        setTimeout(() => {
          $('#employeeTable').removeClass('animate__animated animate__fadeIn');
        }, 1000);
        $.get("get_employees.php", function(data) {
          table.clear();
          if (Array.isArray(data)) {
            data.forEach(emp => {
              // Validate employee data before processing
              if (!emp || typeof emp !== 'object') {
                console.warn('Invalid employee data:', emp);
                return; // Skip this employee
              }
              
              // Ensure all required fields exist
              const firstName = emp.first_name || '';
              const lastName = emp.last_name || '';
              const email = emp.email || '';
              const employeeId = emp.employee_id || '';
              const role = emp.role || '';
              const designation = emp.designation || '';
              const contactNumber = emp.contact_number || '';
              const doj = emp.doj || '';
              const dol = emp.dol || '';
              const id = emp.id || '';
              
              table.row.add([
                id,
                `<div class="d-flex align-items-center">
                  <div class="avatar me-3">${getInitials(firstName, lastName)}</div>
                  <div>
                    <div class="fw-semibold">${firstName} ${lastName}</div>
                    <div class="text-muted small">${email}</div>
                  </div>
                </div>`,
                `<div class="text-nowrap"><i class="bi bi-person-badge me-1"></i>${employeeId || 'N/A'}</div>`,
                getRoleBadge(role),
                `<div class="text-nowrap"><i class="bi bi-award me-1"></i>${designation || 'N/A'}</div>`,
                getStatusBadge(dol),
                `<div class="text-nowrap"><i class="bi bi-telephone me-1"></i>${contactNumber || 'N/A'}</div>`,
                `<div class="text-nowrap"><i class="bi bi-calendar me-1"></i>${formatDate(doj)}</div>`,
                `<div class="d-flex">
                  <button class="btn btn-sm btn-outline-primary action-btn editBtn" data-id="${id}" data-bs-toggle="tooltip" data-bs-title="Edit">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <button class="btn btn-sm btn-outline-danger action-btn deleteBtn" data-id="${id}" data-bs-toggle="tooltip" data-bs-title="Delete">
                    <i class="bi bi-trash"></i>
                  </button>
                  <button class="btn btn-sm btn-outline-secondary action-btn viewBtn" data-id="${id}" data-bs-toggle="tooltip" data-bs-title="View">
                    <i class="bi bi-eye"></i>
                  </button>
                </div>`
              ]);
            });
            table.draw(false);
          }
          // Initialize tooltips
          const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
          tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl, {
              trigger: 'hover'
            });
          });
        }).fail(function() {
          showToast('Failed to load employee data. Please try again.');
        });
      }
      function submitEmployeeForm() {
        const isEdit = $("#emp_id").val().trim() !== "";
        const url = isEdit ? "edit_employee.php" : "add_employee.php";
        const formData = $("#employeeForm").serialize();
        $('#submitBtnText').text(isEdit ? 'Updating...' : 'Saving...');
        $('#submitSpinner').removeClass('d-none');
        $.post(url, formData, function(response) {
          if (response.trim() === "success") {
            $('#employeeModal').modal('hide');
            $("#employeeForm")[0].reset();
            $("#employeeForm").removeClass('was-validated');
            showToast(isEdit ? 'Employee updated successfully!' : 'Employee added successfully!');
            loadEmployees();
          } else {
            Swal.fire({
              icon: 'error',
              title: 'Error',
              text: response
            });
          }
        }).always(function() {
          $('#submitBtnText').text(isEdit ? 'Update' : 'Save');
          $('#submitSpinner').addClass('d-none');
        });
      }
      // Initial load
      loadEmployees();
      // Add Employee button click
      $("#addEmployeeBtn").click(() => {
        $("#employeeForm")[0].reset();
        $("#emp_id").val('');
        $("#formTitle").html('<i class="bi bi-person-plus me-2"></i>Add New Employee');
        $("#employeeForm").removeClass('was-validated');
        
        // Make password fields required for new employee
        $('[name="password"]').prop('required', true);
        $('[name="confirm_password"]').prop('required', true);
        $('[name="password"]').attr('placeholder', 'Enter password (min 6 characters)');
        $('[name="confirm_password"]').attr('placeholder', 'Confirm password');
      });
      // Edit button click
      $(document).on("click", ".editBtn", function() {
        const id = $(this).data("id");
        $.get("get_employees.php?id=" + id, function(emp) {
          if (emp && typeof emp === "object") {
            for (let key in emp) {
              if (key !== 'password') { // Don't populate password field
                $(`[name="${key}"]`).val(emp[key]);
              }
            }
            
            // Clear password fields for edit
            $('[name="password"]').val('');
            $('[name="confirm_password"]').val('');
            
            // Make password fields optional for edit
            $('[name="password"]').prop('required', false);
            $('[name="confirm_password"]').prop('required', false);
            $('[name="password"]').attr('placeholder', 'Leave blank to keep current password');
            $('[name="confirm_password"]').attr('placeholder', 'Leave blank to keep current password');
            
            $("#formTitle").html('<i class="bi bi-person-check me-2"></i>Edit Employee');
            $("#employeeModal").modal("show");
          } else {
            showToast('Invalid employee data received.');
          }
        }).fail(function() {
          showToast('Failed to load employee details. Please try again.');
        });
      });
      // Delete button click
      $(document).on("click", ".deleteBtn", function() {
        const id = $(this).data("id");
        Swal.fire({
          title: 'Are you sure?',
          text: "You won't be able to revert this!",
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          cancelButtonColor: '#6c757d',
          confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
          if (result.isConfirmed) {
            $.post("delete_employee.php", { id }, function(response) {
              if (response.trim() === "success") {
                showToast('Employee deleted successfully!');
                loadEmployees();
              } else {
                Swal.fire({
                  icon: 'error',
                  title: 'Error',
                  text: 'Delete failed: ' + response
                });
              }
            });
          }
        });
      });
      // View button click
      $(document).on("click", ".viewBtn", function() {
        const id = $(this).data("id");
        $.get("get_employees.php?id=" + id, function(emp) {
          if (emp && typeof emp === "object") {
            Swal.fire({
              title: `${emp.first_name} ${emp.last_name}`,
              html: `
                <div class="text-start">
                  <div class="mb-3">
                    <h6 class="fw-bold">Employee Details</h6>
                    <hr class="my-2">
                    <p><i class="bi bi-person-badge me-2"></i><span class="fw-semibold">Employee ID:</span> ${emp.employee_id || 'N/A'}</p>
                    <p><i class="bi bi-briefcase me-2"></i><span class="fw-semibold">Role:</span> ${emp.role}</p>
                    <p><i class="bi bi-building me-2"></i><span class="fw-semibold">Department:</span> ${emp.department || 'N/A'}</p>
                    <p><i class="bi bi-award me-2"></i><span class="fw-semibold">Designation:</span> ${emp.designation || 'N/A'}</p>
                    <p><i class="bi bi-gender-ambiguous me-2"></i><span class="fw-semibold">Gender:</span> ${emp.gender}</p>
                    <p><i class="bi bi-calendar-event me-2"></i><span class="fw-semibold">DOB:</span> ${formatDate(emp.dob)}</p>
                    <p><i class="bi bi-person me-2"></i><span class="fw-semibold">Father's Name:</span> ${emp.father_name || 'N/A'}</p>
                    <p><i class="bi bi-clock-history me-2"></i><span class="fw-semibold">Experience:</span> ${emp.experience_years || 0} years</p>
                  </div>
                  <div class="mb-3">
                    <h6 class="fw-bold">Contact Information</h6>
                    <hr class="my-2">
                    <p><i class="bi bi-telephone me-2"></i><span class="fw-semibold">Phone:</span> ${emp.contact_number}</p>
                    <p><i class="bi bi-envelope me-2"></i><span class="fw-semibold">Email:</span> ${emp.email}</p>
                    <p><i class="bi bi-geo-alt me-2"></i><span class="fw-semibold">Address:</span> ${emp.location_address || 'N/A'}</p>
                  </div>
                  <div class="mb-3">
                    <h6 class="fw-bold">Government IDs</h6>
                    <hr class="my-2">
                    <p><i class="bi bi-credit-card me-2"></i><span class="fw-semibold">Aadhar:</span> ${emp.aadhar_card || 'N/A'}</p>
                    <p><i class="bi bi-credit-card-2-front me-2"></i><span class="fw-semibold">PAN:</span> ${emp.pan_card || 'N/A'}</p>
                    <p><i class="bi bi-123 me-2"></i><span class="fw-semibold">UAN:</span> ${emp.uan_number || 'N/A'}</p>
                    <p><i class="bi bi-shield-check me-2"></i><span class="fw-semibold">ESIC:</span> ${emp.esic_number || 'N/A'}</p>
                  </div>
                  <div>
                    <h6 class="fw-bold">Employment Details</h6>
                    <hr class="my-2">
                    <p><i class="bi bi-briefcase me-2"></i><span class="fw-semibold">Joined:</span> ${formatDate(emp.doj)}</p>
                    ${emp.dol ? `<p><i class="bi bi-box-arrow-right me-2"></i><span class="fw-semibold">Left:</span> ${formatDate(emp.dol)}</p>` : ''}
                    <p><i class="bi bi-person-check me-2"></i><span class="fw-semibold">Status:</span> ${getStatus(emp.dol)}</p>
                  </div>
                </div>
              `,
              confirmButtonText: 'Close',
              confirmButtonColor: '#4f46e5',
              width: '700px'
            });
          } else {
            showToast('Invalid employee data received.');
          }
        }).fail(function() {
          showToast('Failed to load employee details. Please try again.');
        });
      });
      // Modal shown event
      $('#employeeModal').on('shown.bs.modal', function () {
        $('[name="first_name"]').focus();
      });
      
      // Modal hidden event for accessibility
      $('#employeeModal').on('hidden.bs.modal', function () {
        // Return focus to the button that opened the modal
        $('#addEmployeeBtn').focus();
      });
      
      // Prevent focus trap issues
      $('#employeeModal').on('keydown', function(e) {
        if (e.key === 'Escape') {
          $(this).modal('hide');
        }
      });
    });
  </script>
</body>
</html>
