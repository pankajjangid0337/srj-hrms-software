// Login Function
function handleLogin(event) {
  event.preventDefault();

  const data = {
    username: document.getElementById("username").value.trim(),
    password: document.getElementById("password").value.trim(),
  };

  if (!data.username || !data.password) {
    alert("Please fill in all fields.");
    return;
  }

  fetch("login.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: new URLSearchParams(data).toString(),
  })
    .then((res) => res.json())
    .then((response) => {
      if (response.status === "success") {
        // Store user info based on role
        localStorage.setItem('userLoggedIn', 'true');
        localStorage.setItem('userRole', response.role);
        localStorage.setItem('userName', response.employeeName);
        localStorage.setItem('userUsername', response.username);
        
        // Role-based redirect
        if (response.role === "Employee" || response.role === "sub-hod/employee" || response.role.startsWith("PTM-") || response.role.startsWith("SMS-") || response.role.startsWith("HBM-") || response.role.startsWith("HSM-")) {
          localStorage.setItem('employeeId', response.employeeId);
          localStorage.setItem('employeeName', response.employeeName);
          localStorage.setItem('employeeDesignation', response.designation || 'Designation');
          // Redirect employee to sub-department dashboard
          window.location.href = "sub_department.html";
        } else if (response.role.startsWith("HBM-") || response.role.startsWith("HSM-")) {
          localStorage.setItem('employeeId', response.employeeId);
          localStorage.setItem('employeeName', response.employeeName);
          localStorage.setItem('employeeDesignation', response.designation || 'Designation');
          localStorage.setItem('subDepartmentRole', response.role);
          // Redirect HBM/HSM sub-department head to sub-department dashboard
          window.location.href = "sub_department.html";
        } else if (response.role === "HOD") {
          localStorage.setItem('hodLoggedIn', 'true');
          localStorage.setItem('hodId', response.employeeName);
          localStorage.setItem('hodName', response.employeeName);
          localStorage.setItem('hodUsername', response.username);
          localStorage.setItem('hodDepartment', response.department || 'Department Head');
          // Redirect HOD to HOD dashboard
          window.location.href = "hod_dashboard.html";
        } else if (response.role === "Director" || response.role === "Admin" || response.role === "HR") {
          localStorage.setItem('directorLoggedIn', 'true');
          localStorage.setItem('directorId', response.employeeId); // Store User ID
          localStorage.setItem('directorName', response.employeeName);
          localStorage.setItem('directorUsername', response.username);
          localStorage.setItem('directorDesignation', response.designation || 'Director');
          localStorage.setItem('userId', response.employeeId); // Also store as userId for compatibility
          localStorage.setItem('userRole', response.role);
          localStorage.setItem('userName', response.employeeName);
          localStorage.setItem('userUsername', response.username);
          // Special case: If username is 'Pankaj' and role is 'Admin', redirect to admin_dashboard.html
          // Otherwise use redirect from server or default to dashboard.html
          let redirectUrl = "dashboard.html";
          if (response.role === "Admin") {
            // Check if username is Pankaj (case insensitive)
            const username = response.username ? response.username.trim() : '';
            if (username.toLowerCase() === 'pankaj') {
              redirectUrl = "admin_dashboard.html";
            } else if (response.redirect) {
              // Use server's redirect URL for other Admin users
              redirectUrl = response.redirect;
            }
          } else if (response.redirect) {
            // For Director/HR, use server's redirect URL
            redirectUrl = response.redirect;
          }
          window.location.href = redirectUrl;
        } else {
          alert("Access denied. Invalid user role.");
        }
      } else {
        alert("Login failed: " + (response.error || 'Invalid credentials'));
      }
    })
    .catch((error) => {
      alert("Request error: " + error);
    });
}

// Signup Function
function handleSignup(event) {
  event.preventDefault();

  const data = {
    name: document.getElementById("name").value.trim(),
    designation: document.getElementById("designation").value.trim(),
    role: document.getElementById("signup-role").value,
    username: document.getElementById("username-signup").value.trim(),
    password: document.getElementById("password-signup").value.trim(),
    aadhaar: document.getElementById("aadhaar").value.trim() 
  };

  if (
    !data.name ||
    !data.designation ||
    !data.role ||
    !data.username ||
    !data.password
  ) {
    alert("Please fill in all fields.");
    return;
  }

  fetch("signup.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: new URLSearchParams(data).toString(),
  })
    .then((res) => res.text())
    .then((response) => {
      if (response.trim() === "success") {
        alert("Signup successful! Please login.");
        window.location.href = "login.html";
      } else {
        alert("Signup failed: " + response);
      }
    })
    .catch((error) => {
      alert("Request error: " + error);
    });
}
