<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Employee Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      font-family: 'Segoe UI', sans-serif;
      background-color: #f4f6f9;
      padding: 30px;
    }
    .container {
      max-width: 1200px;
      margin: auto;
    }
    .form-section {
      background: #fff;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.05);
      margin-bottom: 30px;
    }
    .table-section {
      background: #fff;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    }
    .btn-edit, .btn-delete {
      margin-right: 5px;
    }
  </style>
</head>
<body>

<div class="container">
  <h2 class="mb-4">👥 Employee Management</h2>

  <div class="form-section">
    <h5 id="formTitle">Add New Employee</h5>
    <form id="employeeForm">
      <input type="hidden" id="employeeId" />
      <div class="row g-3">
        <div class="col-md-6"><input type="text" class="form-control" placeholder="First Name" id="first_name" required></div>
        <div class="col-md-6"><input type="text" class="form-control" placeholder="Last Name" id="last_name" required></div>
        <div class="col-md-6"><input type="text" class="form-control" placeholder="Role" id="role" required></div>
        <div class="col-md-6">
          <select class="form-select" id="gender" required>
            <option value="">Select Gender</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
          </select>
        </div>
        <div class="col-md-6"><input type="text" class="form-control" placeholder="Contact Number" id="contact_number" required></div>
        <div class="col-md-6"><input type="date" class="form-control" placeholder="DOB" id="dob" required></div>
        <div class="col-md-6"><input type="date" class="form-control" placeholder="Joining Date" id="doj" required></div>
        <div class="col-md-6"><input type="date" class="form-control" placeholder="Leaving Date" id="dol"></div>
        <div class="col-md-6"><input type="text" class="form-control" placeholder="Username" id="username" required></div>
        <div class="col-md-6"><input type="email" class="form-control" placeholder="Email" id="email" required></div>
      </div>
      <div class="mt-3">
        <button type="submit" class="btn btn-primary">Save</button>
        <button type="reset" class="btn btn-secondary" onclick="resetForm()">Clear</button>
      </div>
    </form>
  </div>

  <div class="table-section">
    <h5>📋 Employee List</h5>
    <div class="table-responsive">
      <table class="table table-bordered table-hover mt-3">
        <thead class="table-light">
          <tr>
            <th>Name</th>
            <th>Role</th>
            <th>Gender</th>
            <th>Contact</th>
            <th>DOB</th>
            <th>DOJ</th>
            <th>DOL</th>
            <th>Username</th>
            <th>Email</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="employeeTable">
          <tr><td colspan="10" class="text-center">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function loadEmployees() {
  fetch("get_employees.php")
    .then(res => res.json())
    .then(data => {
      const table = document.getElementById("employeeTable");
      table.innerHTML = "";
      data.forEach(emp => {
        table.innerHTML += `
          <tr>
            <td>${emp.first_name} ${emp.last_name}</td>
            <td>${emp.role}</td>
            <td>${emp.gender}</td>
            <td>${emp.contact_number}</td>
            <td>${emp.dob}</td>
            <td>${emp.doj}</td>
            <td>${emp.dol || '-'}</td>
            <td>${emp.username}</td>
            <td>${emp.email}</td>
            <td>
              <button class="btn btn-sm btn-info btn-edit" onclick='editEmployee(${JSON.stringify(emp)})'>Edit</button>
              <button class="btn btn-sm btn-danger btn-delete" onclick="deleteEmployee(${emp.id})">Delete</button>
            </td>
          </tr>`;
      });
    })
    .catch(() => {
      document.getElementById("employeeTable").innerHTML = `<tr><td colspan="10" class="text-center text-danger">Failed to load employee data.</td></tr>`;
    });
}

document.getElementById("employeeForm").onsubmit = function(e) {
  e.preventDefault();
  const formData = new FormData(this);
  formData.append("id", document.getElementById("employeeId").value);
  const url = document.getElementById("employeeId").value ? "edit_employee.php" : "add_employee.php";

  fetch(url, {
    method: "POST",
    body: new URLSearchParams([...formData])
  })
  .then(res => res.text())
  .then(response => {
    if (response.trim() === "success") {
      resetForm();
      loadEmployees();
    } else {
      alert("Error: " + response);
    }
  });
};

function editEmployee(emp) {
  document.getElementById("formTitle").innerText = "Edit Employee";
  document.getElementById("employeeId").value = emp.id;
  document.getElementById("first_name").value = emp.first_name;
  document.getElementById("last_name").value = emp.last_name;
  document.getElementById("role").value = emp.role;
  document.getElementById("gender").value = emp.gender;
  document.getElementById("contact_number").value = emp.contact_number;
  document.getElementById("dob").value = emp.dob;
  document.getElementById("doj").value = emp.doj;
  document.getElementById("dol").value = emp.dol;
  document.getElementById("username").value = emp.username;
  document.getElementById("email").value = emp.email;
}

function resetForm() {
  document.getElementById("formTitle").innerText = "Add New Employee";
  document.getElementById("employeeForm").reset();
  document.getElementById("employeeId").value = "";
}

function deleteEmployee(id) {
  if (confirm("Are you sure you want to delete this employee?")) {
    fetch("delete_employee.php", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: new URLSearchParams({ id })
    })
    .then(res => res.text())
    .then(response => {
      if (response.trim() === "success") {
        loadEmployees();
      } else {
        alert("Error deleting employee.");
      }
    });
  }
}

loadEmployees();
</script>
</body>
</html>


