<?php
session_start();

// Database configuration
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'goride');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Function to get admin data
function getAdminData($pdo, $admin_id) {
    $stmt = $pdo->prepare("SELECT * FROM admins WHERE admin_id = ?");
    $stmt->execute([$admin_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_name'])) {
    header("Location: LNS.php");
    exit();
}

$admin = getAdminData($pdo, $_SESSION['admin_id']);

// Notification System
// Get unread notifications count
$stmt = $pdo->query("SELECT COUNT(*) as count FROM admin_notifications WHERE is_read = 0");
$unread_notifications_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get recent notifications
$stmt = $pdo->query("
    SELECT * FROM admin_notifications 
    ORDER BY created_at DESC 
    LIMIT 10
");
$recent_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle notification actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_all_read'])) {
        $stmt = $pdo->prepare("UPDATE admin_notifications SET is_read = 1 WHERE is_read = 0");
        $stmt->execute();
        header("Location: 5adminFareManagement.php");
        exit();
    }
    
    if (isset($_POST['mark_as_read'])) {
        $notification_id = $_POST['notification_id'];
        $stmt = $pdo->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notification_id]);
        header("Location: 5adminFareManagement.php");
        exit();
    }
    
    if (isset($_POST['clear_all_notifications'])) {
        $stmt = $pdo->prepare("DELETE FROM admin_notifications");
        $stmt->execute();
        header("Location: 5adminFareManagement.php");
        exit();
    }
}

// Handle fare management actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_fares'])) {
        // Update fare
        $fare_id = $_POST['fare_id'];
        $fare_amount = $_POST['fare_amount'];
        
        $stmt = $pdo->prepare("UPDATE fares SET fare_amount = ? WHERE fare_id = ?");
        if ($stmt->execute([$fare_amount, $fare_id])) {
            $success_message = "Fare updated successfully!";
        } else {
            $error_message = "Failed to update fare.";
        }
    }
    
    if (isset($_POST['add_fare'])) {
        // Add new fare
        $from_location = $_POST['new_from_location'];
        $to_location = $_POST['new_to_location'];
        $fare_amount = $_POST['new_fare_amount'];
        
        // Check if fare already exists
        $check_stmt = $pdo->prepare("SELECT * FROM fares WHERE from_location = ? AND to_location = ?");
        $check_stmt->execute([$from_location, $to_location]);
        
        if ($check_stmt->rowCount() > 0) {
            $error_message = "Fare for this route already exists!";
        } else {
            $stmt = $pdo->prepare("INSERT INTO fares (from_location, to_location, fare_amount) VALUES (?, ?, ?)");
            if ($stmt->execute([$from_location, $to_location, $fare_amount])) {
                $success_message = "New fare added successfully!";
            } else {
                $error_message = "Failed to add new fare.";
            }
        }
    }
    
    if (isset($_POST['delete_fare'])) {
        // Delete fare
        $fare_id = $_POST['fare_id'];
        
        $stmt = $pdo->prepare("DELETE FROM fares WHERE fare_id = ?");
        if ($stmt->execute([$fare_id])) {
            $success_message = "Fare deleted successfully!";
        } else {
            $error_message = "Failed to delete fare.";
        }
    }
}

// Get all locations for fare management
$locations_stmt = $pdo->query("SELECT DISTINCT location_name FROM locations ORDER BY location_name");
$locations = $locations_stmt->fetchAll(PDO::FETCH_ASSOC);

// Pagination settings
$items_per_page = 10;
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($current_page - 1) * $items_per_page;

// Get total number of fares
$total_fares_stmt = $pdo->query("SELECT COUNT(*) as total FROM fares");
$total_fares = $total_fares_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_fares / $items_per_page);

// Get fares for current page
$fares_stmt = $pdo->prepare("SELECT f.*, l1.location_name as from_loc_name, l2.location_name as to_loc_name 
                          FROM fares f 
                          LEFT JOIN locations l1 ON f.from_location = l1.location_name 
                          LEFT JOIN locations l2 ON f.to_location = l2.location_name 
                          ORDER BY f.from_location, f.to_location
                          LIMIT ? OFFSET ?");
$fares_stmt->bindValue(1, $items_per_page, PDO::PARAM_INT);
$fares_stmt->bindValue(2, $offset, PDO::PARAM_INT);
$fares_stmt->execute();
$fares = $fares_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Fare Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary: #667eea;
            --primary-dark: #5a6fd8;
            --secondary: #764ba2;
            --success: #10b981;
            --info: #3b82f6;
            --warning: #f59e0b;
            --danger: #ef4444;
            --light: #f8fafc;
            --dark: #1e293b;
            --gray: #64748b;
            --gray-light: #f1f5f9;
        }

        body {
            background-color: #f8fafc;
            color: #334155;
            line-height: 1.6;
            overflow: hidden;
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
            height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            height: 100vh;
            left: 0;
            top: 0;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar-header h2 {
            font-size: 24px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .sidebar-header p {
            font-size: 14px;
            opacity: 0.8;
        }

        .sidebar-menu {
            padding: 20px 0;
            flex-grow: 1;
        }

        .menu-item {
            padding: 14px 25px;
            display: flex;
            align-items: center;
            color: white;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 4px solid transparent;
        }

        .menu-item:hover {
            background: rgba(255, 255, 255, 0.1);
            border-left-color: rgba(255, 255, 255, 0.5);
        }

        .menu-item.active {
            background: rgba(255, 255, 255, 0.15);
            border-left-color: white;
        }

        .menu-item i {
            margin-right: 12px;
            width: 20px;
            text-align: center;
            font-size: 18px;
        }

        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: auto;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }

        .admin-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 20px;
        }

        .admin-details h4 {
            margin-bottom: 3px;
            font-size: 16px;
        }

        .admin-details p {
            font-size: 12px;
            opacity: 0.8;
        }

        .logout-btn {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 10px 15px;
            border-radius: 8px;
            width: 100%;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.3s;
            font-weight: 500;
        }

        .logout-btn:hover {
            background: rgba(239, 68, 68, 0.2);
            border-color: rgba(239, 68, 68, 0.3);
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 30px;
            margin-left: 280px;
            width: calc(100% - 280px);
            height: 100vh;
            overflow-y: auto;
            background-color: #f8fafc;
        }

        .main-content::-webkit-scrollbar {
            width: 8px;
        }

        .main-content::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 10px;
        }

        .main-content::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .main-content::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: var(--dark);
            font-size: 28px;
            font-weight: 700;
        }

        .header-actions {
            display: flex;
            gap: 15px;
            position: relative;
        }

        .notification-btn {
            width: 45px;
            height: 45px;
            border-radius: 10px;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            color: var(--gray);
            position: relative;
            cursor: pointer;
            transition: all 0.3s;
        }

        .notification-btn:hover {
            background: var(--gray-light);
            transform: translateY(-2px);
            box-shadow: 0 6px 8px rgba(0, 0, 0, 0.1);
        }

        .notification-btn::after {
            content: '<?php echo $unread_notifications_count; ?>';
            position: absolute;
            top: 8px;
            right: 8px;
            width: 18px;
            height: 18px;
            background: var(--danger);
            border-radius: 50%;
            color: white;
            font-size: 10px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: <?php echo $unread_notifications_count > 0 ? '1' : '0'; ?>;
            transition: opacity 0.3s;
        }

        /* Notification Panel Styles */
        .notification-panel {
            position: absolute;
            top: 60px;
            right: 0;
            width: 400px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            z-index: 1000;
            display: none;
            flex-direction: column;
            max-height: 500px;
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }

        .notification-panel.active {
            display: flex;
        }

        .notification-header {
            padding: 20px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .notification-header h3 {
            color: var(--dark);
            font-size: 18px;
            font-weight: 600;
        }

        .notification-actions {
            display: flex;
            gap: 10px;
        }

        .notification-action-btn {
            background: none;
            border: none;
            color: var(--gray);
            cursor: pointer;
            padding: 5px;
            border-radius: 5px;
            transition: all 0.3s;
        }

        .notification-action-btn:hover {
            background: var(--gray-light);
            color: var(--dark);
        }

        .notification-list {
            flex: 1;
            overflow-y: auto;
            max-height: 350px;
        }

        .notification-item {
            padding: 15px 20px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            gap: 12px;
            transition: background 0.3s;
            cursor: pointer;
        }

        .notification-item:hover {
            background: #f8fafc;
        }

        .notification-item.unread {
            background: rgba(59, 130, 246, 0.05);
        }

        .notification-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .notification-icon.info { background: rgba(59, 130, 246, 0.15); color: var(--info); }
        .notification-icon.success { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .notification-icon.warning { background: rgba(245, 158, 11, 0.15); color: var(--warning); }
        .notification-icon.danger { background: rgba(239, 68, 68, 0.15); color: var(--danger); }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 4px;
            font-size: 14px;
        }

        .notification-message {
            color: var(--gray);
            font-size: 13px;
            line-height: 1.4;
        }

        .notification-time {
            font-size: 11px;
            color: var(--gray);
            margin-top: 4px;
        }

        .notification-footer {
            padding: 15px 20px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
        }

        .view-all-btn {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            font-size: 14px;
            transition: color 0.3s;
        }

        .view-all-btn:hover {
            color: var(--primary-dark);
        }

        .no-notifications {
            padding: 40px 20px;
            text-align: center;
            color: var(--gray);
        }

        .no-notifications i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        /* Settings Container */
        .settings-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
            max-width: 1200px;
        }

        .settings-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            padding: 30px;
            border: 1px solid #e2e8f0;
        }

        .settings-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e2e8f0;
        }

        .settings-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: rgba(102, 126, 234, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--primary);
            font-size: 20px;
        }

        .settings-title h3 {
            color: var(--dark);
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .settings-title p {
            color: var(--gray);
            font-size: 14px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s;
            background: #f8fafc;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0da271;
            transform: translateY(-2px);
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 12px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
            font-weight: 500;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        /* Fare Management Table */
        .fare-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .fare-table th,
        .fare-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        .fare-table th {
            background: #f8fafc;
            font-weight: 600;
            color: var(--dark);
            font-size: 14px;
        }

        .fare-table tr:hover {
            background: #f8fafc;
        }

        .fare-amount-input {
            width: 100px;
            padding: 8px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 14px;
        }

        .location-select {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            background: #f8fafc;
        }

        .add-fare-form {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #e2e8f0;
        }

        .add-fare-form .form-row {
            grid-template-columns: 1fr 1fr 1fr auto;
            align-items: end;
        }

        /* Pagination Styles */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-top: 20px;
            gap: 10px;
            padding: 15px 0;
        }

        .pagination-info {
            font-size: 14px;
            color: var(--gray);
            margin: 0 15px;
        }

        .page-btn {
            padding: 8px 16px;
            border: 1px solid #e2e8f0;
            background: white;
            color: var(--dark);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 14px;
            font-weight: 500;
        }

        .page-btn:hover:not(.disabled) {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .page-btn.disabled {
            background: #f1f5f9;
            color: #94a3b8;
            cursor: not-allowed;
            border-color: #e2e8f0;
        }

        .page-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .page-numbers {
            display: flex;
            gap: 5px;
            margin: 0 10px;
        }

        @media (max-width: 1024px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .add-fare-form .form-row {
                grid-template-columns: 1fr;
            }
            
            .fare-table {
                font-size: 12px;
            }
            
            .pagination {
                flex-wrap: wrap;
            }
            
            .notification-panel {
                width: 350px;
                right: -50px;
            }
        }

        @media (max-width: 768px) {
            .dashboard-container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
                height: auto;
                overflow-y: visible;
            }
            
            .main-content {
                padding: 20px;
            }
            
            .settings-card {
                padding: 20px;
            }
            
            .fare-table {
                display: block;
                overflow-x: auto;
            }
            
            .pagination {
                flex-direction: column;
                gap: 10px;
            }
            
            .page-numbers {
                order: -1;
            }
            
            .notification-panel {
                width: 300px;
                right: -80px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <img src="../IMG/goride (2).png" alt="GoRide Logo" style="height: 70px; width: auto;">
                <p>Admin Panel</p>
            </div>
            
            <div class="sidebar-menu">
                <a href="1admindashboard.php" class="menu-item">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="2adminusers.php" class="menu-item">
                    <i class="fas fa-users"></i> Users
                </a>
                <a href="3admindrivers.php" class="menu-item">
                    <i class="fas fa-id-card"></i> Drivers
                </a>
                <a href="5adminFareManagement.php" class="menu-item active">
                    <i class="fas fa-money-bill-wave"></i> Fare Management
                </a>
                <a href="admin_reports.php" class="menu-item">
    <i class="fas fa-flag"></i> Reports
</a>
                <a href="4adminsettings.php" class="menu-item">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </div>
            
            <div class="sidebar-footer">
                <div class="admin-profile">
                    <div class="admin-avatar">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <div class="admin-details">
                        <h4><?php echo htmlspecialchars($_SESSION['admin_name']); ?></h4>
                        <p>Administrator</p>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h1>Fare Management</h1>
                <div class="header-actions">
                    <div class="notification-btn" id="notificationBtn">
                        <i class="fas fa-bell"></i>
                    </div>
                    
                    <!-- Notification Panel -->
                    <div class="notification-panel" id="notificationPanel">
                        <div class="notification-header">
                            <h3>Notifications</h3>
                            <div class="notification-actions">
                                <form method="POST" style="display: inline;">
                                    <button type="submit" name="mark_all_read" class="notification-action-btn" title="Mark all as read">
                                        <i class="fas fa-check-double"></i>
                                    </button>
                                </form>
                                <form method="POST" style="display: inline;">
                                    <button type="submit" name="clear_all_notifications" class="notification-action-btn" title="Clear all" onclick="return confirm('Are you sure you want to clear all notifications?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        
                        <div class="notification-list">
                            <?php if (count($recent_notifications) > 0): ?>
                                <?php foreach ($recent_notifications as $notification): ?>
                                    <div class="notification-item <?php echo $notification['is_read'] == 0 ? 'unread' : ''; ?>">
                                        <div class="notification-icon <?php echo $notification['type']; ?>">
                                            <?php 
                                            switch($notification['type']) {
                                                case 'success':
                                                    echo '<i class="fas fa-check-circle"></i>';
                                                    break;
                                                case 'warning':
                                                    echo '<i class="fas fa-exclamation-triangle"></i>';
                                                    break;
                                                case 'danger':
                                                    echo '<i class="fas fa-exclamation-circle"></i>';
                                                    break;
                                                default:
                                                    echo '<i class="fas fa-info-circle"></i>';
                                            }
                                            ?>
                                        </div>
                                        <div class="notification-content">
                                            <div class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                                            <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                                            <div class="notification-time">
                                                <?php 
                                                $time_ago = '';
                                                $created = strtotime($notification['created_at']);
                                                $now = time();
                                                $diff = $now - $created;
                                                
                                                if ($diff < 60) {
                                                    $time_ago = 'Just now';
                                                } elseif ($diff < 3600) {
                                                    $time_ago = floor($diff / 60) . ' min ago';
                                                } elseif ($diff < 86400) {
                                                    $time_ago = floor($diff / 3600) . ' hour ago';
                                                } else {
                                                    $time_ago = floor($diff / 86400) . ' day ago';
                                                }
                                                echo $time_ago;
                                                ?>
                                            </div>
                                        </div>
                                        <?php if ($notification['is_read'] == 0): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                                <button type="submit" name="mark_as_read" class="notification-action-btn" title="Mark as read">
                                                    <i class="fas fa-circle" style="font-size: 8px; color: var(--primary);"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="no-notifications">
                                    <i class="fas fa-bell-slash"></i>
                                    <h3>No Notifications</h3>
                                    <p>You're all caught up!</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="notification-footer">
                            <a href="#" class="view-all-btn">View All Notifications</a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Messages -->
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_message)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="settings-container">
                <!-- Fare Management -->
                <div class="settings-card">
                    <div class="settings-header">
                        <div class="settings-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <div class="settings-title">
                            <h3>Fare Management</h3>
                            <p>Manage ride fares between locations</p>
                        </div>
                    </div>
                    
                    <!-- Add New Fare Form -->
                    <div class="add-fare-form">
                        <h4 style="margin-bottom: 15px; color: var(--dark);">Add New Fare</h4>
                        <form method="POST">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="new_from_location">From Location</label>
                                    <select id="new_from_location" name="new_from_location" class="form-control" required>
                                        <option value="">Select From Location</option>
                                        <?php foreach ($locations as $location): ?>
                                            <option value="<?php echo htmlspecialchars($location['location_name']); ?>">
                                                <?php echo htmlspecialchars($location['location_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="new_to_location">To Location</label>
                                    <select id="new_to_location" name="new_to_location" class="form-control" required>
                                        <option value="">Select To Location</option>
                                        <?php foreach ($locations as $location): ?>
                                            <option value="<?php echo htmlspecialchars($location['location_name']); ?>">
                                                <?php echo htmlspecialchars($location['location_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="new_fare_amount">Fare Amount (₱)</label>
                                    <input type="number" id="new_fare_amount" name="new_fare_amount" class="form-control" 
                                           step="0.01" min="0" required>
                                </div>
                                <div class="form-group">
                                    <button type="submit" name="add_fare" class="btn btn-success">
                                        <i class="fas fa-plus"></i> Add Fare
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                    
                    <div class="form-group">
                        <label for="location_filter">Filter by Location</label>
                        <select id="location_filter" class="location-select">
                            <option value="">All Locations</option>
                            <?php foreach ($locations as $location): ?>
                                <option value="<?php echo htmlspecialchars($location['location_name']); ?>">
                                    <?php echo htmlspecialchars($location['location_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <table class="fare-table">
                        <thead>
                            <tr>
                                <th>From Location</th>
                                <th>To Location</th>
                                <th>Fare Amount (₱)</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fares as $fare): ?>
                            <tr data-location="<?php echo htmlspecialchars($fare['from_location']); ?>">
                                <td><?php echo htmlspecialchars($fare['from_location']); ?></td>
                                <td><?php echo htmlspecialchars($fare['to_location']); ?></td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="fare_id" value="<?php echo $fare['fare_id']; ?>">
                                        <input type="number" name="fare_amount" class="fare-amount-input" 
                                               value="<?php echo $fare['fare_amount']; ?>" step="0.01" min="0" required>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 5px;">
                                        <button type="submit" name="update_fares" class="btn btn-primary btn-sm">
                                            <i class="fas fa-save"></i> Update
                                        </button>
                                        <button type="submit" name="delete_fare" class="btn btn-danger btn-sm" 
                                                onclick="return confirm('Are you sure you want to delete this fare?')">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </div>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <!-- Pagination -->
                    <div class="pagination">
                        <?php if ($total_pages > 1): ?>
                            <!-- Previous Button -->
                            <button class="page-btn <?php echo $current_page == 1 ? 'disabled' : ''; ?>" 
                                    onclick="window.location.href='?page=<?php echo $current_page - 1; ?>'" 
                                    <?php echo $current_page == 1 ? 'disabled' : ''; ?>>
                                <i class="fas fa-chevron-left"></i> Previous
                            </button>
                            
                            <!-- Page Numbers -->
                            <div class="page-numbers">
                                <?php 
                                // Show first page
                                if ($current_page > 3): ?>
                                    <button class="page-btn" onclick="window.location.href='?page=1'">1</button>
                                    <?php if ($current_page > 4): ?>
                                        <span class="page-btn disabled">...</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php 
                                // Show pages around current page
                                for ($i = max(1, $current_page - 2); $i <= min($total_pages, $current_page + 2); $i++): ?>
                                    <button class="page-btn <?php echo $i == $current_page ? 'active' : ''; ?>" 
                                            onclick="window.location.href='?page=<?php echo $i; ?>'">
                                        <?php echo $i; ?>
                                    </button>
                                <?php endfor; ?>
                                
                                <?php 
                                // Show last page
                                if ($current_page < $total_pages - 2): ?>
                                    <?php if ($current_page < $total_pages - 3): ?>
                                        <span class="page-btn disabled">...</span>
                                    <?php endif; ?>
                                    <button class="page-btn" onclick="window.location.href='?page=<?php echo $total_pages; ?>'">
                                        <?php echo $total_pages; ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Next Button -->
                            <button class="page-btn <?php echo $current_page == $total_pages ? 'disabled' : ''; ?>" 
                                    onclick="window.location.href='?page=<?php echo $current_page + 1; ?>'" 
                                    <?php echo $current_page == $total_pages ? 'disabled' : ''; ?>>
                                Next <i class="fas fa-chevron-right"></i>
                            </button>
                            
                            <!-- Page Info -->
                            <div class="pagination-info">
                                Page <?php echo $current_page; ?> of <?php echo $total_pages; ?> 
                                (Total: <?php echo $total_fares; ?> fares)
                            </div>
                        <?php else: ?>
                            <div class="pagination-info">
                                Showing all <?php echo $total_fares; ?> fares
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Notification Panel Toggle
        const notificationBtn = document.getElementById('notificationBtn');
        const notificationPanel = document.getElementById('notificationPanel');

        notificationBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            notificationPanel.classList.toggle('active');
        });

        // Close notification panel when clicking outside
        document.addEventListener('click', function(e) {
            if (!notificationPanel.contains(e.target) && !notificationBtn.contains(e.target)) {
                notificationPanel.classList.remove('active');
            }
        });

        // Prevent panel from closing when clicking inside it
        notificationPanel.addEventListener('click', function(e) {
            e.stopPropagation();
        });

        // Location filter functionality
        document.addEventListener('DOMContentLoaded', function() {
            const locationFilter = document.getElementById('location_filter');
            if (locationFilter) {
                locationFilter.addEventListener('change', function() {
                    const selectedLocation = this.value;
                    const rows = document.querySelectorAll('.fare-table tbody tr');
                    
                    rows.forEach(row => {
                        if (selectedLocation === '' || row.getAttribute('data-location') === selectedLocation) {
                            row.style.display = '';
                        } else {
                            row.style.display = 'none';
                        }
                    });
                });
            }

            // Prevent same from and to location in new fare
            const fromLocation = document.getElementById('new_from_location');
            const toLocation = document.getElementById('new_to_location');
            
            if (fromLocation && toLocation) {
                fromLocation.addEventListener('change', validateLocations);
                toLocation.addEventListener('change', validateLocations);
            }

            function validateLocations() {
                if (fromLocation.value && toLocation.value && fromLocation.value === toLocation.value) {
                    alert('From and To locations cannot be the same!');
                    toLocation.value = '';
                }
            }
        });
    </script>
</body>
</html>