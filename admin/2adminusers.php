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
        header("Location: 2adminusers.php");
        exit();
    }
    
    if (isset($_POST['mark_as_read'])) {
        $notification_id = $_POST['notification_id'];
        $stmt = $pdo->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notification_id]);
        header("Location: 2adminusers.php");
        exit();
    }
    
    if (isset($_POST['clear_all_notifications'])) {
        $stmt = $pdo->prepare("DELETE FROM admin_notifications");
        $stmt->execute();
        header("Location: 2adminusers.php");
        exit();
    }
    
    // Handle user restriction
    if (isset($_POST['restrict_user'])) {
        $user_id = $_POST['user_id'];
        $user_type = $_POST['user_type'];
        $restriction_reason = $_POST['restriction_reason'];
        $restriction_duration = $_POST['restriction_duration'];
        
        // Calculate restriction end date
        $restriction_start = date('Y-m-d H:i:s');
        $restriction_end = date('Y-m-d H:i:s', strtotime("+$restriction_duration days"));
        
        // Update user table
        $table = ($user_type === 'passenger') ? 'passengers' : 'drivers';
        $id_field = ($user_type === 'passenger') ? 'passenger_id' : 'driver_id';
        
        $stmt = $pdo->prepare("UPDATE $table SET is_restricted = 1, restriction_reason = ?, restriction_start = ?, restriction_end = ?, restricted_by_admin = ? WHERE $id_field = ?");
        $stmt->execute([$restriction_reason, $restriction_start, $restriction_end, $_SESSION['admin_id'], $user_id]);
        
        // Add to restriction history
        $stmt = $pdo->prepare("INSERT INTO user_restrictions (user_id, user_type, restriction_reason, restriction_start, restriction_end, restricted_by_admin) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $user_type, $restriction_reason, $restriction_start, $restriction_end, $_SESSION['admin_id']]);
        
        // Create notification
        $user_name = $_POST['user_name'];
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (title, message, type, created_at) VALUES (?, ?, 'warning', NOW())");
        $stmt->execute(["User Restricted", "User $user_name has been restricted until " . date('M j, Y', strtotime($restriction_end))]);
        
        $success_message = "User restricted successfully until " . date('M j, Y g:i A', strtotime($restriction_end));
    }
    
    // Handle user unrestriction
    if (isset($_POST['unrestrict_user'])) {
        $user_id = $_POST['user_id'];
        $user_type = $_POST['user_type'];
        
        // Update user table
        $table = ($user_type === 'passenger') ? 'passengers' : 'drivers';
        $id_field = ($user_type === 'passenger') ? 'passenger_id' : 'driver_id';
        
        $stmt = $pdo->prepare("UPDATE $table SET is_restricted = 0, restriction_reason = NULL, restriction_start = NULL, restriction_end = NULL, restricted_by_admin = NULL WHERE $id_field = ?");
        $stmt->execute([$user_id]);
        
        // Create notification
        $user_name = $_POST['user_name'];
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (title, message, type, created_at) VALUES (?, ?, 'success', NOW())");
        $stmt->execute(["User Unrestricted", "User $user_name has been unrestricted and can now access their account"]);
        
        $success_message = "User restriction removed successfully";
    }
}

// Handle user actions (delete)
if (isset($_GET['action']) && isset($_GET['id']) && isset($_GET['type'])) {
    $user_id = $_GET['id'];
    $user_type = $_GET['type'];
    $action = $_GET['action'];
    
    if ($action === 'delete') {
        if ($user_type === 'passenger') {
            $stmt = $pdo->prepare("DELETE FROM passengers WHERE passenger_id = ?");
        } elseif ($user_type === 'driver') {
            $stmt = $pdo->prepare("DELETE FROM drivers WHERE driver_id = ?");
        } elseif ($user_type === 'admin') {
            $stmt = $pdo->prepare("DELETE FROM admins WHERE admin_id = ?");
        }
        
        if (isset($stmt)) {
            $stmt->execute([$user_id]);
            $message = "User deleted successfully";
        }
    }
    
    // Redirect back to the same page to prevent form resubmission
    header("Location: 2adminusers.php");
    exit();
}

// Get all users from different tables
try {
    // Get all passengers
    $stmt = $pdo->query("SELECT *, 'passenger' as user_type, passenger_id as id, fname, lname, email, phone, created_at, is_restricted, restriction_reason, restriction_end FROM passengers");
    $passengers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get all drivers
    $stmt = $pdo->query("SELECT *, 'driver' as user_type, driver_id as id, fname, lname, email, phone, created_at, is_restricted, restriction_reason, restriction_end FROM drivers");
    $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get all admins - Fixed query to handle missing restriction fields
    $stmt = $pdo->query("SELECT *, 'admin' as user_type, admin_id as id, fname, lname, email, phone, created_at, 0 as is_restricted, NULL as restriction_reason, NULL as restriction_end FROM admins WHERE is_active = 1");
    $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Combine all users
    $users = array_merge($passengers, $drivers, $admins);
    
    // Sort by creation date
    usort($users, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    // Add display names and format data
    foreach ($users as &$user) {
        $user['display_name'] = $user['fname'] . ' ' . $user['lname'];
        
        // Set status based on user type
        if ($user['user_type'] === 'driver') {
            $user['status'] = $user['online_status'] ? 'active' : 'inactive';
        } elseif ($user['user_type'] === 'admin') {
            $user['status'] = $user['is_active'] ? 'active' : 'inactive';
        } else {
            $user['status'] = 'active'; // Default for passengers
        }
        
        // Add driver-specific info if available
        if ($user['user_type'] === 'driver') {
            $user['license_number'] = $user['license_number'] ?? 'N/A';
            $user['vehicle_type'] = $user['vehicle_type'] ?? 'N/A';
            $user['vehicle_plate'] = $user['vehicle_plate'] ?? 'N/A';
        }
        
        // Check if restriction has expired (only for passengers and drivers)
        if ($user['user_type'] !== 'admin' && $user['is_restricted'] && $user['restriction_end'] && strtotime($user['restriction_end']) < time()) {
            // Auto-remove expired restriction
            $table = ($user['user_type'] === 'passenger') ? 'passengers' : 'drivers';
            $id_field = ($user['user_type'] === 'passenger') ? 'passenger_id' : 'driver_id';
            
            $stmt = $pdo->prepare("UPDATE $table SET is_restricted = 0, restriction_reason = NULL, restriction_start = NULL, restriction_end = NULL, restricted_by_admin = NULL WHERE $id_field = ?");
            $stmt->execute([$user['id']]);
            
            $user['is_restricted'] = 0;
            $user['restriction_reason'] = null;
            $user['restriction_end'] = null;
        }
    }
    unset($user);
    
} catch (PDOException $e) {
    die("Error loading users: " . $e->getMessage());
}

// Get user statistics
try {
    // Total passengers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM passengers");
    $total_passengers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total drivers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers");
    $total_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total active admins
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM admins WHERE is_active = 1");
    $total_admins = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Restricted users
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM passengers WHERE is_restricted = 1");
    $restricted_passengers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers WHERE is_restricted = 1");
    $restricted_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $restricted_users = $restricted_passengers + $restricted_drivers;

    // Total users
    $total_users = $total_passengers + $total_drivers + $total_admins;
    
    // Active users (drivers online + all passengers/admins considered active)
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers WHERE online_status = 1 AND is_restricted = 0");
    $active_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $active_users = $total_passengers + $active_drivers + $total_admins;
    
} catch (PDOException $e) {
    $total_users = $active_users = $total_drivers = $total_passengers = $total_admins = $restricted_users = 0;
    error_log("Error loading statistics: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Manage Users</title>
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

        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            transition: transform 0.3s, box-shadow 0.3s;
            border: 1px solid #e2e8f0;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            font-size: 28px;
        }

        .stat-icon.users { background: rgba(102, 126, 234, 0.15); color: var(--primary); }
        .stat-icon.active-users { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .stat-icon.drivers { background: rgba(245, 158, 11, 0.15); color: var(--warning); }
        .stat-icon.passengers { background: rgba(239, 68, 68, 0.15); color: var(--danger); }
        .stat-icon.admins { background: rgba(139, 92, 246, 0.15); color: #8b5cf6; }
        .stat-icon.restricted { background: rgba(239, 68, 68, 0.15); color: var(--danger); }

        .stat-info h3 {
            font-size: 28px;
            margin-bottom: 5px;
            font-weight: 700;
        }

        .stat-info p {
            color: var(--gray);
            font-size: 15px;
            font-weight: 500;
        }

        /* Table Styles */
        .table-container {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }

        .table-header {
            padding: 25px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-header h3 {
            color: var(--dark);
            font-size: 18px;
            font-weight: 600;
        }

        .search-box {
            position: relative;
            width: 300px;
        }

        .search-box input {
            width: 100%;
            padding: 12px 20px 12px 40px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            background: #f8fafc;
        }

        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 16px 20px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        th {
            background: #f8fafc;
            font-weight: 600;
            color: var(--dark);
            font-size: 14px;
        }

        td {
            font-size: 14px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            margin-right: 10px;
        }

        .user-info {
            display: flex;
            align-items: center;
        }

        .user-details h4 {
            margin-bottom: 2px;
            font-size: 14px;
        }

        .user-details p {
            font-size: 12px;
            color: var(--gray);
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-active {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .status-inactive {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }

        .status-restricted {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border: 1px dashed var(--danger);
        }

        .user-type {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }

        .type-passenger {
            background: rgba(102, 126, 234, 0.1);
            color: var(--primary);
        }

        .type-driver {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .type-admin {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-edit {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info);
        }

        .btn-edit:hover {
            background: var(--info);
            color: white;
        }

        .btn-restrict {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }

        .btn-restrict:hover {
            background: var(--warning);
            color: white;
        }

        .btn-unrestrict {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .btn-unrestrict:hover {
            background: var(--success);
            color: white;
        }

        .btn-delete {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }

        .btn-delete:hover {
            background: var(--danger);
            color: white;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            animation: fadeIn 0.3s;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            animation: slideIn 0.3s;
        }

        @keyframes slideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-header {
            padding: 25px 30px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, var(--warning) 0%, #f59e0b 100%);
            color: white;
            border-radius: 16px 16px 0 0;
        }

        .modal-header h2 {
            font-size: 24px;
            font-weight: 600;
        }

        .close-btn {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 20px;
            transition: all 0.3s;
        }

        .close-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        .modal-body {
            padding: 30px;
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

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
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

        .restriction-info {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.2);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
        }

        .restriction-info h4 {
            color: var(--warning);
            margin-bottom: 8px;
            font-size: 14px;
        }

        .restriction-info p {
            color: var(--gray);
            font-size: 13px;
            margin-bottom: 5px;
        }

        @media (max-width: 1024px) {
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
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
            
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .main-content {
                padding: 20px;
            }
            
            .table-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
            }
            
            .search-box {
                width: 100%;
            }
            
            .action-buttons {
                flex-direction: column;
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
                <a href="2adminusers.php" class="menu-item active">
                    <i class="fas fa-users"></i> Users
                </a>
                <a href="3admindrivers.php" class="menu-item">
                    <i class="fas fa-id-card"></i> Drivers
                </a>
                <a href="5adminFareManagement.php" class="menu-item">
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
                <h1>Manage Users</h1>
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
            
            <!-- Stats Cards -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon users">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_users; ?></h3>
                        <p>Total Users</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon active-users">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $active_users; ?></h3>
                        <p>Active Users</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon drivers">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_drivers; ?></h3>
                        <p>Drivers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon passengers">
                        <i class="fas fa-user-friends"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_passengers; ?></h3>
                        <p>Passengers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon admins">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_admins; ?></h3>
                        <p>Admins</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon restricted">
                        <i class="fas fa-user-slash"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $restricted_users; ?></h3>
                        <p>Restricted Users</p>
                    </div>
                </div>
            </div>
            
            <!-- Users Table -->
            <div class="table-container">
                <div class="table-header">
                    <h3>All Users (<?php echo count($users); ?>)</h3>
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchInput" placeholder="Search users...">
                    </div>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Type</th>
                            <th>Contact</th>
                            <th>Driver Info</th>
                            <th>Status</th>
                            <th>Restriction</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <div class="user-info">
                                    <div class="user-avatar">
                                        <?php echo strtoupper(substr($user['fname'], 0, 1)); ?>
                                    </div>
                                    <div class="user-details">
                                        <h4><?php echo htmlspecialchars($user['display_name']); ?></h4>
                                        <p>ID: <?php echo $user['id']; ?></p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="user-type type-<?php echo $user['user_type']; ?>">
                                    <?php echo ucfirst($user['user_type']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($user['email']); ?><br>
                                <small style="color: var(--gray);"><?php echo htmlspecialchars($user['phone'] ?? 'N/A'); ?></small>
                            </td>
                            <td>
                                <?php if ($user['user_type'] === 'driver'): ?>
                                    <small>
                                        License: <?php echo htmlspecialchars($user['license_number']); ?><br>
                                        Vehicle: <?php echo htmlspecialchars($user['vehicle_type']); ?><br>
                                        Plate: <?php echo htmlspecialchars($user['vehicle_plate']); ?>
                                    </small>
                                <?php else: ?>
                                    <span style="color: var(--gray);">N/A</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $user['status']; ?>">
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($user['is_restricted']): ?>
                                    <span class="status-badge status-restricted" title="<?php echo htmlspecialchars($user['restriction_reason']); ?>">
                                        <i class="fas fa-ban"></i> Until <?php echo date('M j', strtotime($user['restriction_end'])); ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--success);">Active</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <?php if ($user['user_type'] !== 'admin'): ?>
                                        <?php if ($user['is_restricted']): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <input type="hidden" name="user_type" value="<?php echo $user['user_type']; ?>">
                                                <input type="hidden" name="user_name" value="<?php echo htmlspecialchars($user['display_name']); ?>">
                                                <button type="submit" name="unrestrict_user" class="btn btn-unrestrict" title="Remove Restriction">
                                                    <i class="fas fa-check"></i> Unrestrict
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button class="btn btn-restrict" 
                                                    onclick="openRestrictModal(<?php echo $user['id']; ?>, '<?php echo $user['user_type']; ?>', '<?php echo htmlspecialchars($user['display_name']); ?>')"
                                                    title="Restrict User">
                                                <i class="fas fa-ban"></i> Restrict
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-edit" title="Edit User">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    
                                    <?php if ($user['user_type'] !== 'admin' || $user['id'] != $_SESSION['admin_id']): ?>
                                        <button class="btn btn-delete" 
                                                onclick="deleteUser(<?php echo $user['id']; ?>, '<?php echo $user['user_type']; ?>')"
                                                title="Delete User">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Restriction Modal -->
    <div id="restrictModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Restrict User</h2>
                <button class="close-btn" onclick="closeRestrictModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="restriction-info">
                    <h4><i class="fas fa-exclamation-triangle"></i> User Restriction</h4>
                    <p>Restricted users will not be able to:</p>
                    <ul style="margin-left: 20px; color: var(--gray);">
                        <li>Book or accept rides</li>
                        <li>Access their account during restriction period</li>
                        <li>Receive notifications</li>
                        <li>A restriction modal will appear when they try to login</li>
                    </ul>
                </div>
                
                <form method="POST" id="restrictForm">
                    <input type="hidden" name="user_id" id="restrict_user_id">
                    <input type="hidden" name="user_type" id="restrict_user_type">
                    <input type="hidden" name="user_name" id="restrict_user_name">
                    
                    <div class="form-group">
                        <label for="restriction_reason">Restriction Reason *</label>
                        <textarea id="restriction_reason" name="restriction_reason" class="form-control" placeholder="Enter reason for restricting this user..." required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="restriction_duration">Restriction Duration *</label>
                        <select id="restriction_duration" name="restriction_duration" class="form-control" required>
                            <option value="">Select Duration</option>
                            <option value="1">1 Day</option>
                            <option value="3">3 Days</option>
                            <option value="7">7 Days</option>
                            <option value="14">14 Days</option>
                            <option value="30">30 Days</option>
                            <option value="90">90 Days</option>
                            <option value="365">Permanent (1 Year)</option>
                        </select>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px;">
                        <button type="button" class="btn" onclick="closeRestrictModal()" style="background: var(--gray-light); color: var(--gray);">
                            Cancel
                        </button>
                        <button type="submit" name="restrict_user" class="btn btn-warning">
                            <i class="fas fa-ban"></i> Restrict User
                        </button>
                    </div>
                </form>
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

        function deleteUser(userId, userType) {
            if (confirm('Are you sure you want to delete this user? This action cannot be undone.')) {
                window.location.href = `2adminusers.php?action=delete&id=${userId}&type=${userType}`;
            }
        }

        // Restriction Modal Functions
        function openRestrictModal(userId, userType, userName) {
            document.getElementById('restrict_user_id').value = userId;
            document.getElementById('restrict_user_type').value = userType;
            document.getElementById('restrict_user_name').value = userName;
            document.getElementById('restrictModal').style.display = 'block';
            
            // Update modal header to show which user is being restricted
            document.querySelector('#restrictModal .modal-header h2').textContent = `Restrict User: ${userName}`;
        }

        function closeRestrictModal() {
            document.getElementById('restrictModal').style.display = 'none';
            document.getElementById('restrictForm').reset();
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('restrictModal');
            if (event.target === modal) {
                closeRestrictModal();
            }
        }

        // Search functionality
        document.getElementById('searchInput').addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const rows = document.querySelectorAll('tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });

        // Auto-remove expired restrictions on page load
        document.addEventListener('DOMContentLoaded', function() {
            // This would typically be handled server-side, but we can trigger a refresh
            // to ensure any expired restrictions are cleared from the display
            const restrictedUsers = document.querySelectorAll('.status-restricted');
            restrictedUsers.forEach(user => {
                // In a real implementation, you might want to check expiration here
                // For now, we rely on the server-side check
            });
        });
    </script>
</body>
</html>