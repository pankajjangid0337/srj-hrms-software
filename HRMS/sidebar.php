<?php
include 'auth.php';
?>

<div class="sidebar">
    <div class="logo">
        <i class="fas fa-briefcase" style="font-size: 2rem;"></i>
        <h2>HRMS Portal</h2>
        <p>Employee Management</p>
    </div>
    
    <div class="nav-menu">
        <a href="dashboard.html" class="nav-item<?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.html') ? ' active' : ''; ?>">
            <i class="fas fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
        <a href="tasks.html" class="nav-item<?php echo (basename($_SERVER['PHP_SELF']) == 'tasks.html') ? ' active' : ''; ?>">
            <i class="fas fa-tasks"></i>
            <span>Tasks</span>
        </a>
        <a href="employees.php" class="nav-item<?php echo (basename($_SERVER['PHP_SELF']) == 'employees.php') ? ' active' : ''; ?>">
            <i class="fas fa-users"></i>
            <span>Employees</span>
        </a>
        <!-- Add other menu items similarly -->
    </div>
    
    <div class="user-profile">
        <img src="https://via.placeholder.com/40" alt="User">
        <div class="user-info">
            <h4><?php echo isset($_SESSION['name']) ? htmlspecialchars($_SESSION['name']) : 'User'; ?></h4>
            <p><?php echo isset($_SESSION['role']) ? strtoupper(htmlspecialchars($_SESSION['role'])) : ''; ?></p>
        </div>
        <a href="logout.php" class="sign-out">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</div>