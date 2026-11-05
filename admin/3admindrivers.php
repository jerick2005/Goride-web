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

// Function to get driver details with ride history
function getDriverDetails($pdo, $driver_id) {
    // Get driver basic info
    $stmt = $pdo->prepare("SELECT * FROM drivers WHERE driver_id = ?");
    $stmt->execute([$driver_id]);
    $driver = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$driver) {
        return null;
    }
    
    // Get ride history
    $stmt = $pdo->prepare("
        SELECT 
            rb.*,
            p.fname as passenger_fname,
            p.lname as passenger_lname,
            p.email as passenger_email
        FROM ride_bookings rb
        LEFT JOIN passengers p ON rb.passenger_id = p.passenger_id
        WHERE rb.driver_id = ?
        ORDER BY rb.created_at DESC
        LIMIT 50
    ");
    $stmt->execute([$driver_id]);
    $ride_history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get driver statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_rides,
            SUM(CASE WHEN booking_status = 'completed' THEN 1 ELSE 0 END) as completed_rides,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_rides,
            COALESCE(SUM(CASE WHEN booking_status = 'completed' THEN fare_amount ELSE 0 END), 0) as total_earnings,
            AVG(CASE WHEN booking_status = 'completed' THEN fare_amount ELSE NULL END) as avg_earnings_per_ride
        FROM ride_bookings 
        WHERE driver_id = ?
    ");
    $stmt->execute([$driver_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return [
        'driver' => $driver,
        'ride_history' => $ride_history,
        'stats' => $stats
    ];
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
        header("Location: 3admindrivers.php");
        exit();
    }
    
    if (isset($_POST['mark_as_read'])) {
        $notification_id = $_POST['notification_id'];
        $stmt = $pdo->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notification_id]);
        header("Location: 3admindrivers.php");
        exit();
    }
    
    if (isset($_POST['clear_all_notifications'])) {
        $stmt = $pdo->prepare("DELETE FROM admin_notifications");
        $stmt->execute();
        header("Location: 3admindrivers.php");
        exit();
    }
    
    // Handle driver restriction
    if (isset($_POST['restrict_driver'])) {
        $driver_id = $_POST['driver_id'];
        $restriction_reason = $_POST['restriction_reason'];
        $restriction_duration = $_POST['restriction_duration'];
        
        // Calculate restriction end date
        $restriction_start = date('Y-m-d H:i:s');
        $restriction_end = date('Y-m-d H:i:s', strtotime("+$restriction_duration days"));
        
        // Update driver table
        $stmt = $pdo->prepare("UPDATE drivers SET is_restricted = 1, restriction_reason = ?, restriction_start = ?, restriction_end = ?, restricted_by_admin = ? WHERE driver_id = ?");
        $stmt->execute([$restriction_reason, $restriction_start, $restriction_end, $_SESSION['admin_id'], $driver_id]);
        
        // Add to restriction history
        $stmt = $pdo->prepare("INSERT INTO user_restrictions (user_id, user_type, restriction_reason, restriction_start, restriction_end, restricted_by_admin) VALUES (?, 'driver', ?, ?, ?, ?)");
        $stmt->execute([$driver_id, $restriction_reason, $restriction_start, $restriction_end, $_SESSION['admin_id']]);
        
        // Create notification
        $driver_name = $_POST['driver_name'];
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (title, message, type, created_at) VALUES (?, ?, 'warning', NOW())");
        $stmt->execute(["Driver Restricted", "Driver $driver_name has been restricted until " . date('M j, Y', strtotime($restriction_end))]);
        
        $success_message = "Driver restricted successfully until " . date('M j, Y g:i A', strtotime($restriction_end));
    }
    
    // Handle driver unrestriction
    if (isset($_POST['unrestrict_driver'])) {
        $driver_id = $_POST['driver_id'];
        
        // Update driver table
        $stmt = $pdo->prepare("UPDATE drivers SET is_restricted = 0, restriction_reason = NULL, restriction_start = NULL, restriction_end = NULL, restricted_by_admin = NULL WHERE driver_id = ?");
        $stmt->execute([$driver_id]);
        
        // Create notification
        $driver_name = $_POST['driver_name'];
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (title, message, type, created_at) VALUES (?, ?, 'success', NOW())");
        $stmt->execute(["Driver Unrestricted", "Driver $driver_name has been unrestricted and can now access their account"]);
        
        $success_message = "Driver restriction removed successfully";
    }
}

// Handle driver actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $driver_id = $_GET['id'];
    $action = $_GET['action'];
    
    if ($action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM drivers WHERE driver_id = ?");
        $stmt->execute([$driver_id]);
        $message = "Driver deleted successfully";
    } elseif ($action === 'toggle_approval') {
        $stmt = $pdo->prepare("UPDATE drivers SET online_status = IF(online_status = 1, 0, 1) WHERE driver_id = ?");
        $stmt->execute([$driver_id]);
        $message = "Driver online status updated successfully";
    } elseif ($action === 'toggle_availability') {
        $stmt = $pdo->prepare("UPDATE drivers SET is_available = IF(is_available = 1, 0, 1) WHERE driver_id = ?");
        $stmt->execute([$driver_id]);
        $message = "Driver availability status updated successfully";
    }
    
    // Redirect back to the same page to prevent form resubmission
    header("Location: 3admindrivers.php");
    exit();
}

// Handle AJAX request for driver details
if (isset($_POST['get_driver_details']) && isset($_POST['driver_id'])) {
    $driver_details = getDriverDetails($pdo, $_POST['driver_id']);
    if ($driver_details) {
        echo json_encode($driver_details);
    } else {
        echo json_encode(['error' => 'Driver not found']);
    }
    exit();
}

// Get all drivers
try {
    $stmt = $pdo->query("
        SELECT 
            d.*,
            COALESCE(SUM(CASE WHEN rb.booking_status = 'completed' THEN rb.fare_amount ELSE 0 END), 0) as total_revenue,
            COUNT(CASE WHEN rb.booking_status = 'completed' THEN 1 END) as total_rides
        FROM drivers d
        LEFT JOIN ride_bookings rb ON d.driver_id = rb.driver_id
        GROUP BY d.driver_id
        ORDER BY d.created_at DESC
    ");
    $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Check if restriction has expired for each driver
    foreach ($drivers as &$driver) {
        if ($driver['is_restricted'] && $driver['restriction_end'] && strtotime($driver['restriction_end']) < time()) {
            // Auto-remove expired restriction
            $stmt = $pdo->prepare("UPDATE drivers SET is_restricted = 0, restriction_reason = NULL, restriction_start = NULL, restriction_end = NULL, restricted_by_admin = NULL WHERE driver_id = ?");
            $stmt->execute([$driver['driver_id']]);
            
            $driver['is_restricted'] = 0;
            $driver['restriction_reason'] = null;
            $driver['restriction_end'] = null;
        }
    }
    unset($driver);
    
} catch (PDOException $e) {
    die("Error loading drivers: " . $e->getMessage());
}

// Get driver statistics
try {
    // Total drivers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers");
    $total_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Online drivers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers WHERE online_status = 1 AND is_restricted = 0");
    $online_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Available drivers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers WHERE is_available = 1 AND is_restricted = 0");
    $available_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Restricted drivers
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers WHERE is_restricted = 1");
    $restricted_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Calculate total revenue from all drivers
    $stmt = $pdo->query("
        SELECT COALESCE(SUM(fare_amount), 0) as total_revenue 
        FROM ride_bookings 
        WHERE booking_status = 'completed' AND driver_id IS NOT NULL
    ");
    $total_revenue_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $total_revenue = $total_revenue_result['total_revenue'];
    
} catch (PDOException $e) {
    $total_drivers = $online_drivers = $available_drivers = $restricted_drivers = $total_revenue = 0;
    error_log("Error loading statistics: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Manage Drivers</title>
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

        .stat-icon.total-drivers { background: rgba(102, 126, 234, 0.15); color: var(--primary); }
        .stat-icon.online-drivers { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .stat-icon.available-drivers { background: rgba(245, 158, 11, 0.15); color: var(--warning); }
        .stat-icon.revenue { background: rgba(239, 68, 68, 0.15); color: var(--danger); }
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

        .revenue-amount {
            color: var(--success);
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

        .driver-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--success);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            margin-right: 10px;
        }

        .driver-info {
            display: flex;
            align-items: center;
        }

        .driver-details h4 {
            margin-bottom: 2px;
            font-size: 14px;
        }

        .driver-details p {
            font-size: 12px;
            color: var(--gray);
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-online {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .status-offline {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }

        .status-available {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .status-unavailable {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }

        .status-restricted {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border: 1px dashed var(--danger);
        }

        .rating {
            display: flex;
            align-items: center;
            gap: 5px;
            color: var(--warning);
            font-weight: 600;
        }

        .revenue {
            font-weight: 700;
            color: var(--success);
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

        .btn-online {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .btn-online:hover {
            background: var(--success);
            color: white;
        }

        .btn-availability {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info);
        }

        .btn-availability:hover {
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

        .btn-view {
            background: rgba(139, 92, 246, 0.1);
            color: #8b5cf6;
        }

        .btn-view:hover {
            background: #8b5cf6;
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
            margin: 2% auto;
            border-radius: 16px;
            width: 90%;
            max-width: 1000px;
            max-height: 90vh;
            overflow-y: auto;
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
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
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

        .driver-profile {
            display: flex;
            gap: 30px;
            margin-bottom: 40px;
            padding-bottom: 30px;
            border-bottom: 1px solid #e2e8f0;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 40px;
            font-weight: 700;
        }

        .profile-details {
            flex: 1;
        }

        .profile-details h3 {
            font-size: 28px;
            margin-bottom: 10px;
            color: var(--dark);
        }

        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .profile-stat {
            background: var(--gray-light);
            padding: 20px;
            border-radius: 12px;
            text-align: center;
        }

        .profile-stat h4 {
            font-size: 24px;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .profile-stat p {
            color: var(--gray);
            font-size: 14px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .info-card {
            background: var(--gray-light);
            padding: 20px;
            border-radius: 12px;
        }

        .info-card h4 {
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 16px;
        }

        .info-card p {
            color: var(--gray);
            font-size: 14px;
        }

        .section-title {
            font-size: 20px;
            color: var(--dark);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--primary);
        }

        .ride-history {
            max-height: 400px;
            overflow-y: auto;
        }

        .ride-item {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }

        .ride-item:hover {
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transform: translateY(-2px);
        }

        .ride-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .ride-passenger {
            font-weight: 600;
            color: var(--dark);
        }

        .ride-fare {
            font-weight: 700;
            color: var(--success);
        }

        .ride-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            font-size: 14px;
            color: var(--gray);
        }

        .ride-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-completed { background: rgba(16, 185, 129, 0.1); color: var(--success); }
        .status-cancelled { background: rgba(239, 68, 68, 0.1); color: var(--danger); }
        .status-pending { background: rgba(245, 158, 11, 0.1); color: var(--warning); }
        .status-in-progress { background: rgba(59, 130, 246, 0.1); color: var(--info); }

        .no-rides {
            text-align: center;
            padding: 40px;
            color: var(--gray);
            font-style: italic;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: var(--gray);
        }

        /* Restriction Modal Styles */
        .restrict-modal .modal-header {
            background: linear-gradient(135deg, var(--warning) 0%, #f59e0b 100%);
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

        @media (max-width: 1024px) {
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .driver-profile {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-stats {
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
            
            .modal-content {
                width: 95%;
                margin: 5% auto;
            }
            
            .profile-stats {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .ride-details {
                grid-template-columns: 1fr;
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
                <a href="3admindrivers.php" class="menu-item active">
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
                <h1>Manage Drivers</h1>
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
                    <div class="stat-icon total-drivers">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_drivers; ?></h3>
                        <p>Total Drivers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon online-drivers">
                        <i class="fas fa-signal"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $online_drivers; ?></h3>
                        <p>Online Drivers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon available-drivers">
                        <i class="fas fa-car"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $available_drivers; ?></h3>
                        <p>Available Drivers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon revenue">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-info">
                        <h3 class="revenue-amount">₱<?php echo number_format($total_revenue, 2); ?></h3>
                        <p>Total Revenue</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon restricted">
                        <i class="fas fa-user-slash"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $restricted_drivers; ?></h3>
                        <p>Restricted Drivers</p>
                    </div>
                </div>
            </div>
            
            <!-- Drivers Table -->
            <div class="table-container">
                <div class="table-header">
                    <h3>All Drivers (<?php echo count($drivers); ?>)</h3>
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchInput" placeholder="Search drivers...">
                    </div>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>Driver</th>
                            <th>License & Vehicle</th>
                            <th>Contact</th>
                            <th>Rating</th>
                            <th>Online Status</th>
                            <th>Availability</th>
                            <th>Restriction</th>
                            <th>Total Rides</th>
                            <th>Total Revenue</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($drivers as $driver): ?>
                        <tr>
                            <td>
                                <div class="driver-info">
                                    <div class="driver-avatar">
                                        <?php echo strtoupper(substr($driver['fname'], 0, 1)); ?>
                                    </div>
                                    <div class="driver-details">
                                        <h4><?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?></h4>
                                        <p>ID: <?php echo $driver['driver_id']; ?></p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <small>
                                    <strong>License:</strong> <?php echo htmlspecialchars($driver['license_number']); ?><br>
                                    <strong>Vehicle:</strong> <?php echo htmlspecialchars($driver['vehicle_type']); ?><br>
                                    <strong>Plate:</strong> <?php echo htmlspecialchars($driver['vehicle_plate']); ?>
                                </small>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($driver['email']); ?><br>
                                <small style="color: var(--gray);"><?php echo htmlspecialchars($driver['phone'] ?? 'N/A'); ?></small>
                            </td>
                            <td>
                                <div class="rating">
                                    <i class="fas fa-star"></i>
                                    <span><?php echo number_format($driver['rating'] ?? 0, 1); ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $driver['online_status'] ? 'online' : 'offline'; ?>">
                                    <?php echo $driver['online_status'] ? 'Online' : 'Offline'; ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $driver['is_available'] ? 'available' : 'unavailable'; ?>">
                                    <?php echo $driver['is_available'] ? 'Available' : 'Unavailable'; ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($driver['is_restricted']): ?>
                                    <span class="status-badge status-restricted" title="<?php echo htmlspecialchars($driver['restriction_reason']); ?>">
                                        <i class="fas fa-ban"></i> Until <?php echo date('M j', strtotime($driver['restriction_end'])); ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--success);">Active</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $driver['total_rides'] ?? 0; ?></td>
                            <td class="revenue">₱<?php echo number_format($driver['total_revenue'] ?? 0, 2); ?></td>
                            <td><?php echo date('M j, Y', strtotime($driver['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <?php if ($driver['is_restricted']): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="driver_id" value="<?php echo $driver['driver_id']; ?>">
                                            <input type="hidden" name="driver_name" value="<?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?>">
                                            <button type="submit" name="unrestrict_driver" class="btn btn-unrestrict" title="Remove Restriction">
                                                <i class="fas fa-check"></i> Unrestrict
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn btn-restrict" 
                                                onclick="openRestrictModal(<?php echo $driver['driver_id']; ?>, '<?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?>')"
                                                title="Restrict Driver">
                                            <i class="fas fa-ban"></i> Restrict
                                        </button>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-online" 
                                            onclick="toggleOnlineStatus(<?php echo $driver['driver_id']; ?>)"
                                            title="Toggle Online Status">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                    <button class="btn btn-availability" 
                                            onclick="toggleAvailability(<?php echo $driver['driver_id']; ?>)"
                                            title="Toggle Availability">
                                        <i class="fas fa-car"></i>
                                    </button>
                                    <button class="btn btn-view" 
                                            onclick="viewDriverDetails(<?php echo $driver['driver_id']; ?>)"
                                            title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <button class="btn btn-delete" 
                                            onclick="deleteDriver(<?php echo $driver['driver_id']; ?>)"
                                            title="Delete Driver">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Driver Details Modal -->
    <div id="driverModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Driver Details</h2>
                <button class="close-btn" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="modalBody">
                <div class="loading">
                    <i class="fas fa-spinner fa-spin"></i> Loading driver details...
                </div>
            </div>
        </div>
    </div>

    <!-- Restriction Modal -->
    <div id="restrictModal" class="modal restrict-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Restrict Driver</h2>
                <button class="close-btn" onclick="closeRestrictModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="restriction-info">
                    <h4><i class="fas fa-exclamation-triangle"></i> Driver Restriction</h4>
                    <p>Restricted drivers will not be able to:</p>
                    <ul style="margin-left: 20px; color: var(--gray);">
                        <li>Accept ride requests</li>
                        <li>Go online or change availability</li>
                        <li>Access their driver account</li>
                        <li>Receive ride notifications</li>
                        <li>A restriction modal will appear when they try to login</li>
                    </ul>
                </div>
                
                <form method="POST" id="restrictForm">
                    <input type="hidden" name="driver_id" id="restrict_driver_id">
                    <input type="hidden" name="driver_name" id="restrict_driver_name">
                    
                    <div class="form-group">
                        <label for="restriction_reason">Restriction Reason *</label>
                        <textarea id="restriction_reason" name="restriction_reason" class="form-control" placeholder="Enter reason for restricting this driver..." required></textarea>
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
                        <button type="submit" name="restrict_driver" class="btn btn-warning">
                            <i class="fas fa-ban"></i> Restrict Driver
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

        function toggleOnlineStatus(driverId) {
            if (confirm('Are you sure you want to toggle this driver\'s online status?')) {
                window.location.href = `3admindrivers.php?action=toggle_approval&id=${driverId}`;
            }
        }

        function toggleAvailability(driverId) {
            if (confirm('Are you sure you want to toggle this driver\'s availability?')) {
                window.location.href = `3admindrivers.php?action=toggle_availability&id=${driverId}`;
            }
        }

        function deleteDriver(driverId) {
            if (confirm('Are you sure you want to delete this driver? This action cannot be undone.')) {
                window.location.href = `3admindrivers.php?action=delete&id=${driverId}`;
            }
        }

        function viewDriverDetails(driverId) {
            const modal = document.getElementById('driverModal');
            const modalBody = document.getElementById('modalBody');
            
            // Show loading state
            modalBody.innerHTML = '<div class="loading"><i class="fas fa-spinner fa-spin"></i> Loading driver details...</div>';
            modal.style.display = 'block';
            
            // Fetch driver details via AJAX
            fetch('3admindrivers.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `get_driver_details=true&driver_id=${driverId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    modalBody.innerHTML = `<div class="error">Error: ${data.error}</div>`;
                    return;
                }
                
                displayDriverDetails(data);
            })
            .catch(error => {
                console.error('Error:', error);
                modalBody.innerHTML = '<div class="error">Error loading driver details</div>';
            });
        }

        function displayDriverDetails(data) {
            const driver = data.driver;
            const stats = data.stats;
            const rideHistory = data.ride_history;
            
            const modalBody = document.getElementById('modalBody');
            
            // Format dates
            const formatDate = (dateString) => {
                if (!dateString) return 'N/A';
                const date = new Date(dateString);
                return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
            };
            
            // Get status badge class
            const getStatusClass = (status) => {
                switch(status) {
                    case 'completed': return 'status-completed';
                    case 'cancelled': return 'status-cancelled';
                    case 'pending': return 'status-pending';
                    case 'in_progress': return 'status-in-progress';
                    default: return 'status-pending';
                }
            };
            
            modalBody.innerHTML = `
                <div class="driver-profile">
                    <div class="profile-avatar">
                        ${driver.fname.charAt(0).toUpperCase()}${driver.lname.charAt(0).toUpperCase()}
                    </div>
                    <div class="profile-details">
                        <h3>${driver.fname} ${driver.lname}</h3>
                        <p><strong>Driver ID:</strong> ${driver.driver_id}</p>
                        <p><strong>Email:</strong> ${driver.email}</p>
                        <p><strong>Phone:</strong> ${driver.phone || 'N/A'}</p>
                        <p><strong>Rating:</strong> <span class="rating"><i class="fas fa-star"></i> ${parseFloat(driver.rating).toFixed(1)}</span></p>
                        
                        <div class="profile-stats">
                            <div class="profile-stat">
                                <h4>${stats.total_rides || 0}</h4>
                                <p>Total Rides</p>
                            </div>
                            <div class="profile-stat">
                                <h4>${stats.completed_rides || 0}</h4>
                                <p>Completed</p>
                            </div>
                            <div class="profile-stat">
                                <h4>${stats.cancelled_rides || 0}</h4>
                                <p>Cancelled</p>
                            </div>
                            <div class="profile-stat">
                                <h4>₱${parseFloat(stats.total_earnings || 0).toFixed(2)}</h4>
                                <p>Total Earnings</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="info-grid">
                    <div class="info-card">
                        <h4>License Information</h4>
                        <p><strong>License Number:</strong> ${driver.license_number}</p>
                    </div>
                    <div class="info-card">
                        <h4>Vehicle Information</h4>
                        <p><strong>Vehicle Type:</strong> ${driver.vehicle_type || 'N/A'}</p>
                        <p><strong>Plate Number:</strong> ${driver.vehicle_plate || 'N/A'}</p>
                    </div>
                    <div class="info-card">
                        <h4>Status Information</h4>
                        <p><strong>Online Status:</strong> <span class="status-badge ${driver.online_status ? 'status-online' : 'status-offline'}">${driver.online_status ? 'Online' : 'Offline'}</span></p>
                        <p><strong>Availability:</strong> <span class="status-badge ${driver.is_available ? 'status-available' : 'status-unavailable'}">${driver.is_available ? 'Available' : 'Unavailable'}</span></p>
                        <p><strong>Restriction:</strong> ${driver.is_restricted ? `<span class="status-badge status-restricted">Restricted until ${formatDate(driver.restriction_end)}</span>` : '<span style="color: var(--success);">Active</span>'}</p>
                    </div>
                    <div class="info-card">
                        <h4>Account Information</h4>
                        <p><strong>Member Since:</strong> ${formatDate(driver.created_at)}</p>
                        <p><strong>Last Updated:</strong> ${formatDate(driver.updated_at)}</p>
                    </div>
                </div>
                
                <h3 class="section-title">Ride History</h3>
                <div class="ride-history">
                    ${rideHistory.length > 0 ? 
                        rideHistory.map(ride => `
                            <div class="ride-item">
                                <div class="ride-header">
                                    <div class="ride-passenger">
                                        ${ride.passenger_fname} ${ride.passenger_lname}
                                    </div>
                                    <div class="ride-fare">₱${parseFloat(ride.fare_amount).toFixed(2)}</div>
                                </div>
                                <div class="ride-details">
                                    <div><strong>From:</strong> ${ride.pickup_location}</div>
                                    <div><strong>To:</strong> ${ride.dropoff_location}</div>
                                    <div><strong>Booked:</strong> ${formatDate(ride.booking_time)}</div>
                                    <div><strong>Completed:</strong> ${formatDate(ride.completed_at)}</div>
                                </div>
                                <div style="margin-top: 10px;">
                                    <span class="ride-status ${getStatusClass(ride.booking_status)}">
                                        ${ride.booking_status.replace('_', ' ').toUpperCase()}
                                    </span>
                                    ${ride.payment_method ? `<span style="margin-left: 10px; color: var(--gray);">Payment: ${ride.payment_method}</span>` : ''}
                                </div>
                            </div>
                        `).join('') 
                        : 
                        '<div class="no-rides">No ride history found for this driver.</div>'
                    }
                </div>
            `;
        }

        function closeModal() {
            document.getElementById('driverModal').style.display = 'none';
        }

        // Restriction Modal Functions
        function openRestrictModal(driverId, driverName) {
            document.getElementById('restrict_driver_id').value = driverId;
            document.getElementById('restrict_driver_name').value = driverName;
            document.getElementById('restrictModal').style.display = 'block';
            
            // Update modal header to show which driver is being restricted
            document.querySelector('#restrictModal .modal-header h2').textContent = `Restrict Driver: ${driverName}`;
        }

        function closeRestrictModal() {
            document.getElementById('restrictModal').style.display = 'none';
            document.getElementById('restrictForm').reset();
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const driverModal = document.getElementById('driverModal');
            const restrictModal = document.getElementById('restrictModal');
            
            if (event.target === driverModal) {
                closeModal();
            }
            if (event.target === restrictModal) {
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
    </script>
</body>
</html>