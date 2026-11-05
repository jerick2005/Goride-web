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

// Function to get report details with user information
function getReportDetails($pdo, $report_id) {
    $stmt = $pdo->prepare("
        SELECT 
            ur.*,
            CASE 
                WHEN ur.reporter_type = 'passenger' THEN CONCAT(p.fname, ' ', p.lname)
                WHEN ur.reporter_type = 'driver' THEN CONCAT(d.fname, ' ', d.lname)
            END as reporter_name,
            CASE 
                WHEN ur.reported_user_type = 'passenger' THEN CONCAT(p2.fname, ' ', p2.lname)
                WHEN ur.reported_user_type = 'driver' THEN CONCAT(d2.fname, ' ', d2.lname)
            END as reported_user_name,
            rb.pickup_location,
            rb.dropoff_location,
            rb.booking_time,
            rb.booking_status,
            a.fname as admin_fname,
            a.lname as admin_lname
        FROM user_reports ur
        LEFT JOIN passengers p ON ur.reporter_type = 'passenger' AND ur.reporter_id = p.passenger_id
        LEFT JOIN drivers d ON ur.reporter_type = 'driver' AND ur.reporter_id = d.driver_id
        LEFT JOIN passengers p2 ON ur.reported_user_type = 'passenger' AND ur.reported_user_id = p2.passenger_id
        LEFT JOIN drivers d2 ON ur.reported_user_type = 'driver' AND ur.reported_user_id = d2.driver_id
        LEFT JOIN ride_bookings rb ON ur.ride_id = rb.booking_id
        LEFT JOIN admins a ON ur.resolved_by = a.admin_id
        WHERE ur.report_id = ?
    ");
    $stmt->execute([$report_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Function to get report actions
function getReportActions($pdo, $report_id) {
    $stmt = $pdo->prepare("
        SELECT ra.*, a.fname, a.lname 
        FROM report_actions ra
        LEFT JOIN admins a ON ra.admin_id = a.admin_id
        WHERE ra.report_id = ?
        ORDER BY ra.created_at DESC
    ");
    $stmt->execute([$report_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to create passenger notification safely
function createPassengerNotification($pdo, $passenger_id, $title, $message, $type = 'info', $related_report_id = null) {
    // Check if passenger_notifications table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'passenger_notifications'");
    if ($stmt->rowCount() === 0) {
        return false; // Table doesn't exist
    }
    
    // Get table columns
    $stmt = $pdo->prepare("SHOW COLUMNS FROM passenger_notifications");
    $stmt->execute();
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (in_array('related_report_id', $columns) && $related_report_id !== null) {
        // Insert with related_report_id
        $stmt = $pdo->prepare("
            INSERT INTO passenger_notifications (passenger_id, title, message, type, related_report_id, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        return $stmt->execute([$passenger_id, $title, $message, $type, $related_report_id]);
    } else {
        // Insert without related_report_id
        $stmt = $pdo->prepare("
            INSERT INTO passenger_notifications (passenger_id, title, message, type, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        return $stmt->execute([$passenger_id, $title, $message, $type]);
    }
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_name'])) {
    header("Location: LNS.php");
    exit();
}

$admin = getAdminData($pdo, $_SESSION['admin_id']);

// Notification System
$stmt = $pdo->query("SELECT COUNT(*) as count FROM admin_notifications WHERE is_read = 0");
$unread_notifications_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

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
        header("Location: admin_reports.php");
        exit();
    }
    
    if (isset($_POST['mark_as_read'])) {
        $notification_id = $_POST['notification_id'];
        $stmt = $pdo->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notification_id]);
        header("Location: admin_reports.php");
        exit();
    }
    
    if (isset($_POST['clear_all_notifications'])) {
        $stmt = $pdo->prepare("DELETE FROM admin_notifications");
        $stmt->execute();
        header("Location: admin_reports.php");
        exit();
    }
    
    // Handle report actions
    if (isset($_POST['update_report_status'])) {
        $report_id = $_POST['report_id'];
        $new_status = $_POST['report_status'];
        $admin_response = $_POST['admin_response'] ?? null;
        
        $stmt = $pdo->prepare("
            UPDATE user_reports 
            SET report_status = ?, admin_response = ?, 
                resolved_at = ?, resolved_by = ?
            WHERE report_id = ?
        ");
        
        $resolved_at = $new_status === 'resolved' ? date('Y-m-d H:i:s') : null;
        $resolved_by = $new_status === 'resolved' ? $_SESSION['admin_id'] : null;
        
        $stmt->execute([$new_status, $admin_response, $resolved_at, $resolved_by, $report_id]);
        
        // Add action to history
        $stmt = $pdo->prepare("
            INSERT INTO report_actions (report_id, admin_id, action_type, action_details, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $action_type = $new_status === 'resolved' ? 'resolved' : ($new_status === 'dismissed' ? 'dismissed' : 'reviewed');
        $action_details = "Status changed to: " . ucfirst($new_status) . ($admin_response ? " - " . $admin_response : "");
        $stmt->execute([$report_id, $_SESSION['admin_id'], $action_type, $action_details]);
        
        // Create notification for admin
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (title, message, type, created_at) VALUES (?, ?, ?, NOW())");
        $type = $new_status === 'resolved' ? 'success' : ($new_status === 'dismissed' ? 'warning' : 'info');
        $stmt->execute(["Report Updated", "Report #$report_id status changed to " . ucfirst($new_status), $type]);
        
        // Create notification for passenger
        $stmt = $pdo->prepare("
            SELECT reporter_id, reporter_type 
            FROM user_reports 
            WHERE report_id = ?
        ");
        $stmt->execute([$report_id]);
        $report_owner = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($report_owner && $report_owner['reporter_type'] === 'passenger') {
            $notification_title = "Report Status Updated";
            $notification_message = "Your report #$report_id has been " . ucfirst($new_status);
            if ($admin_response) {
                $notification_message .= ". Admin response: " . substr($admin_response, 0, 100) . (strlen($admin_response) > 100 ? '...' : '');
            }
            
            createPassengerNotification($pdo, $report_owner['reporter_id'], $notification_title, $notification_message, $type, $report_id);
        }
        
        $success_message = "Report status updated successfully!";
    }
    
    // Handle user restriction from report
    if (isset($_POST['restrict_user'])) {
        $report_id = $_POST['report_id'];
        $user_id = $_POST['user_id'];
        $user_type = $_POST['user_type'];
        $restriction_reason = $_POST['restriction_reason'];
        $restriction_duration = $_POST['restriction_duration'];
        
        // Calculate restriction dates
        $restriction_start = date('Y-m-d H:i:s');
        $restriction_end = date('Y-m-d H:i:s', strtotime("+$restriction_duration days"));
        
        // Update user table
        $table = ($user_type === 'passenger') ? 'passengers' : 'drivers';
        $id_field = ($user_type === 'passenger') ? 'passenger_id' : 'driver_id';
        
        $stmt = $pdo->prepare("
            UPDATE $table 
            SET is_restricted = 1, restriction_reason = ?, 
                restriction_start = ?, restriction_end = ?, restricted_by_admin = ? 
            WHERE $id_field = ?
        ");
        $stmt->execute([$restriction_reason, $restriction_start, $restriction_end, $_SESSION['admin_id'], $user_id]);
        
        // Add to restriction history
        $stmt = $pdo->prepare("
            INSERT INTO user_restrictions (user_id, user_type, restriction_reason, restriction_start, restriction_end, restricted_by_admin)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $user_type, $restriction_reason, $restriction_start, $restriction_end, $_SESSION['admin_id']]);
        
        // Add action to report
        $stmt = $pdo->prepare("
            INSERT INTO report_actions (report_id, admin_id, action_type, action_details, created_at)
            VALUES (?, ?, 'restriction_added', ?, NOW())
        ");
        $action_details = "User restricted until " . date('M j, Y', strtotime($restriction_end)) . " - Reason: " . $restriction_reason;
        $stmt->execute([$report_id, $_SESSION['admin_id'], $action_details]);
        
        // Update report status
        $stmt = $pdo->prepare("UPDATE user_reports SET report_status = 'resolved' WHERE report_id = ?");
        $stmt->execute([$report_id]);
        
        // Create notification for passenger
        $stmt = $pdo->prepare("
            SELECT reporter_id, reporter_type 
            FROM user_reports 
            WHERE report_id = ?
        ");
        $stmt->execute([$report_id]);
        $report_owner = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($report_owner && $report_owner['reporter_type'] === 'passenger') {
            createPassengerNotification($pdo, $report_owner['reporter_id'], 'User Restricted', 'The driver you reported has been restricted based on your report.', 'success', $report_id);
        }
        
        // Create admin notification
        $stmt = $pdo->prepare("INSERT INTO admin_notifications (title, message, type, created_at) VALUES (?, ?, 'warning', NOW())");
        $stmt->execute(["User Restricted", "User has been restricted based on report #$report_id"]);
        
        $success_message = "User restricted successfully and report marked as resolved!";
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$type_filter = $_GET['type'] ?? 'all';
$search_query = $_GET['search'] ?? '';

// Build query for reports
$query = "
    SELECT 
        ur.*,
        CASE 
            WHEN ur.reporter_type = 'passenger' THEN CONCAT(p.fname, ' ', p.lname)
            WHEN ur.reporter_type = 'driver' THEN CONCAT(d.fname, ' ', d.lname)
        END as reporter_name,
        CASE 
            WHEN ur.reported_user_type = 'passenger' THEN CONCAT(p2.fname, ' ', p2.lname)
            WHEN ur.reported_user_type = 'driver' THEN CONCAT(d2.fname, ' ', d2.lname)
        END as reported_user_name
    FROM user_reports ur
    LEFT JOIN passengers p ON ur.reporter_type = 'passenger' AND ur.reporter_id = p.passenger_id
    LEFT JOIN drivers d ON ur.reporter_type = 'driver' AND ur.reporter_id = d.driver_id
    LEFT JOIN passengers p2 ON ur.reported_user_type = 'passenger' AND ur.reported_user_id = p2.passenger_id
    LEFT JOIN drivers d2 ON ur.reported_user_type = 'driver' AND ur.reported_user_id = d2.driver_id
    WHERE 1=1
";

$params = [];

// Apply filters
if ($status_filter !== 'all') {
    $query .= " AND ur.report_status = ?";
    $params[] = $status_filter;
}

if ($type_filter !== 'all') {
    $query .= " AND ur.report_type = ?";
    $params[] = $type_filter;
}

if (!empty($search_query)) {
    $query .= " AND (
        ur.report_title LIKE ? OR 
        ur.report_description LIKE ? OR
        CONCAT(p.fname, ' ', p.lname) LIKE ? OR
        CONCAT(d.fname, ' ', d.lname) LIKE ? OR
        CONCAT(p2.fname, ' ', p2.lname) LIKE ? OR
        CONCAT(d2.fname, ' ', d2.lname) LIKE ?
    )";
    $search_param = "%$search_query%";
    $params = array_merge($params, array_fill(0, 6, $search_param));
}

$query .= " ORDER BY ur.created_at DESC";

// Get reports
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stmt = $pdo->query("SELECT COUNT(*) as total FROM user_reports");
$total_reports = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM user_reports WHERE report_status = 'pending'");
$pending_reports = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM user_reports WHERE report_status = 'under_review'");
$review_reports = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM user_reports WHERE report_status = 'resolved'");
$resolved_reports = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$stmt = $pdo->query("SELECT COUNT(DISTINCT reported_user_id) as total FROM user_reports WHERE reported_user_type = 'driver'");
$reported_drivers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$stmt = $pdo->query("SELECT COUNT(DISTINCT reported_user_id) as total FROM user_reports WHERE reported_user_type = 'passenger'");
$reported_passengers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Get report type distribution
$stmt = $pdo->query("SELECT report_type, COUNT(*) as count FROM user_reports GROUP BY report_type");
$report_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get status distribution
$stmt = $pdo->query("SELECT report_status, COUNT(*) as count FROM user_reports GROUP BY report_status");
$report_statuses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent reports (last 7 days)
$stmt = $pdo->query("
    SELECT DATE(created_at) as date, COUNT(*) as count 
    FROM user_reports 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date
");
$recent_report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Function to get report type label
function getReportTypeLabel($type) {
    $labels = [
        'inappropriate_behavior' => 'Inappropriate Behavior',
        'safety_concern' => 'Safety Concern',
        'fraud' => 'Fraud',
        'poor_service' => 'Poor Service',
        'vehicle_issue' => 'Vehicle Issue',
        'other' => 'Other'
    ];
    return $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
}

// Function to get status badge class
function getStatusBadgeClass($status) {
    $classes = [
        'pending' => 'warning',
        'under_review' => 'info',
        'resolved' => 'success',
        'dismissed' => 'danger'
    ];
    return $classes[$status] ?? 'secondary';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Admin Reports</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        .stat-icon.total-reports { background: rgba(102, 126, 234, 0.15); color: var(--primary); }
        .stat-icon.pending { background: rgba(245, 158, 11, 0.15); color: var(--warning); }
        .stat-icon.review { background: rgba(59, 130, 246, 0.15); color: var(--info); }
        .stat-icon.resolved { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .stat-icon.reported-drivers { background: rgba(239, 68, 68, 0.15); color: var(--danger); }
        .stat-icon.reported-passengers { background: rgba(139, 92, 246, 0.15); color: #8b5cf6; }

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

        /* Filters Section */
        .filters-container {
            background: white;
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
        }

        .filters-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .filters-header h3 {
            color: var(--dark);
            font-size: 18px;
            font-weight: 600;
        }

        .filters-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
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
            box-shadow: 0 4px 8px rgba(102, 126, 234, 0.3);
        }

        .btn-secondary {
            background: var(--gray-light);
            color: var(--gray);
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            transform: translateY(-2px);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0da271;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(16, 185, 129, 0.3);
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(239, 68, 68, 0.3);
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 12px;
        }

        /* Reports Table */
        .reports-table-container {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            border: 1px solid #e2e8f0;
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

        .table-count {
            color: var(--gray);
            font-size: 14px;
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

        .report-id {
            font-weight: 600;
            color: var(--primary);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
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
            flex-shrink: 0;
        }

        .user-details h4 {
            margin-bottom: 2px;
            font-size: 14px;
            font-weight: 600;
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
            display: inline-block;
        }

        .status-pending { background: rgba(245, 158, 11, 0.1); color: var(--warning); }
        .status-under_review { background: rgba(59, 130, 246, 0.1); color: var(--info); }
        .status-resolved { background: rgba(16, 185, 129, 0.1); color: var(--success); }
        .status-dismissed { background: rgba(239, 68, 68, 0.1); color: var(--danger); }

        .report-type-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            background: rgba(139, 92, 246, 0.1);
            color: #8b5cf6;
        }

        .report-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-view {
            background: rgba(59, 130, 246, 0.1);
            color: var(--info);
        }

        .btn-view:hover {
            background: var(--info);
            color: white;
        }

        .btn-edit {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .btn-edit:hover {
            background: var(--success);
            color: white;
        }

        .btn-warning {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }

        .btn-warning:hover {
            background: var(--warning);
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
            max-width: 900px;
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

        .report-details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .detail-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
        }

        .detail-card h4 {
            color: var(--dark);
            margin-bottom: 15px;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .detail-card h4 i {
            color: var(--primary);
        }

        .detail-item {
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
        }

        .detail-label {
            font-weight: 600;
            color: var(--gray);
            font-size: 14px;
        }

        .detail-value {
            font-weight: 500;
            color: var(--dark);
            font-size: 14px;
            text-align: right;
            max-width: 200px;
        }

        .evidence-image {
            max-width: 100%;
            max-height: 300px;
            border-radius: 8px;
            margin-top: 10px;
            border: 1px solid #e2e8f0;
        }

        .report-description {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
        }

        .report-description h4 {
            color: var(--dark);
            margin-bottom: 15px;
            font-size: 16px;
        }

        .report-description p {
            color: var(--gray);
            line-height: 1.6;
            white-space: pre-line;
        }

        .actions-history {
            margin-top: 30px;
        }

        .actions-history h3 {
            color: var(--dark);
            margin-bottom: 20px;
            font-size: 18px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--primary);
        }

        .action-item {
            padding: 15px;
            border-left: 4px solid var(--primary);
            background: #f8fafc;
            margin-bottom: 15px;
            border-radius: 8px;
        }

        .action-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }

        .action-title {
            font-weight: 600;
            color: var(--dark);
        }

        .action-time {
            font-size: 12px;
            color: var(--gray);
        }

        .action-details {
            color: var(--gray);
            font-size: 14px;
        }

        .action-admin {
            font-size: 12px;
            color: var(--primary);
            margin-top: 5px;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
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

        .no-data {
            text-align: center;
            padding: 60px 20px;
            color: var(--gray);
        }

        .no-data i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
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

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        /* Charts Section */
        .charts-container {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
            margin-bottom: 30px;
        }

        .chart-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            padding: 25px;
            border: 1px solid #e2e8f0;
        }

        .chart-header {
            margin-bottom: 20px;
        }

        .chart-header h3 {
            color: var(--dark);
            font-size: 18px;
            font-weight: 600;
        }

        .chart-container {
            position: relative;
            height: 250px;
        }

        @media (max-width: 1024px) {
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .charts-container {
                grid-template-columns: 1fr;
            }
            
            .report-details-grid {
                grid-template-columns: 1fr;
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
            
            .report-actions {
                flex-direction: column;
            }
            
            .filters-form {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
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
                <a href="2adminusers.php" class="menu-item">
                    <i class="fas fa-users"></i> Users
                </a>
                <a href="3admindrivers.php" class="menu-item">
                    <i class="fas fa-id-card"></i> Drivers
                </a>
                <a href="5adminFareManagement.php" class="menu-item">
                    <i class="fas fa-money-bill-wave"></i> Fare Management
                </a>
                <a href="admin_reports.php" class="menu-item active">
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
                <h1>Manage Reports</h1>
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
            
            <!-- Stats Cards -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon total-reports">
                        <i class="fas fa-flag"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_reports; ?></h3>
                        <p>Total Reports</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon pending">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $pending_reports; ?></h3>
                        <p>Pending Reports</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon review">
                        <i class="fas fa-search"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $review_reports; ?></h3>
                        <p>Under Review</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon resolved">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $resolved_reports; ?></h3>
                        <p>Resolved Reports</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon reported-drivers">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $reported_drivers; ?></h3>
                        <p>Reported Drivers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon reported-passengers">
                        <i class="fas fa-user-friends"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $reported_passengers; ?></h3>
                        <p>Reported Passengers</p>
                    </div>
                </div>
            </div>
            
            <!-- Charts Section -->
            <div class="charts-container">
                <!-- Report Type Distribution -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Report Type Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="reportTypeChart"></canvas>
                    </div>
                </div>
                
                <!-- Report Status Distribution -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Report Status Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="reportStatusChart"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="filters-container">
                <div class="filters-header">
                    <h3>Filter Reports</h3>
                </div>
                <form method="GET" class="filters-form">
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="under_review" <?php echo $status_filter === 'under_review' ? 'selected' : ''; ?>>Under Review</option>
                            <option value="resolved" <?php echo $status_filter === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                            <option value="dismissed" <?php echo $status_filter === 'dismissed' ? 'selected' : ''; ?>>Dismissed</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="type">Report Type</label>
                        <select id="type" name="type" class="form-control">
                            <option value="all" <?php echo $type_filter === 'all' ? 'selected' : ''; ?>>All Types</option>
                            <option value="inappropriate_behavior" <?php echo $type_filter === 'inappropriate_behavior' ? 'selected' : ''; ?>>Inappropriate Behavior</option>
                            <option value="safety_concern" <?php echo $type_filter === 'safety_concern' ? 'selected' : ''; ?>>Safety Concern</option>
                            <option value="fraud" <?php echo $type_filter === 'fraud' ? 'selected' : ''; ?>>Fraud</option>
                            <option value="poor_service" <?php echo $type_filter === 'poor_service' ? 'selected' : ''; ?>>Poor Service</option>
                            <option value="vehicle_issue" <?php echo $type_filter === 'vehicle_issue' ? 'selected' : ''; ?>>Vehicle Issue</option>
                            <option value="other" <?php echo $type_filter === 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="search">Search</label>
                        <input type="text" id="search" name="search" class="form-control" 
                               placeholder="Search by title, description, or user name..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="admin_reports.php" class="btn btn-secondary">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Reports Table -->
            <div class="reports-table-container">
                <div class="table-header">
                    <h3>All Reports</h3>
                    <div class="table-count">
                        Showing <?php echo count($reports); ?> report<?php echo count($reports) !== 1 ? 's' : ''; ?>
                    </div>
                </div>
                
                <?php if (count($reports) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Report ID</th>
                                <th>Reporter</th>
                                <th>Reported User</th>
                                <th>Type</th>
                                <th>Title</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reports as $report): ?>
                            <tr>
                                <td>
                                    <span class="report-id">#<?php echo $report['report_id']; ?></span>
                                </td>
                                <td>
                                    <div class="user-info">
                                        <div class="user-avatar">
                                            <?php 
                                            $reporter_initials = substr($report['reporter_name'] ?? 'U', 0, 2);
                                            echo strtoupper($reporter_initials);
                                            ?>
                                        </div>
                                        <div class="user-details">
                                            <h4><?php echo htmlspecialchars($report['reporter_name'] ?? 'Unknown User'); ?></h4>
                                            <p><?php echo ucfirst($report['reporter_type']); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="user-info">
                                        <div class="user-avatar" style="background: <?php echo $report['reported_user_type'] === 'driver' ? 'var(--success)' : 'var(--primary)'; ?>">
                                            <?php 
                                            $reported_initials = substr($report['reported_user_name'] ?? 'U', 0, 2);
                                            echo strtoupper($reported_initials);
                                            ?>
                                        </div>
                                        <div class="user-details">
                                            <h4><?php echo htmlspecialchars($report['reported_user_name'] ?? 'Unknown User'); ?></h4>
                                            <p><?php echo ucfirst($report['reported_user_type']); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="report-type-badge">
                                        <?php echo getReportTypeLabel($report['report_type']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="max-width: 200px;">
                                        <strong><?php echo htmlspecialchars($report['report_title']); ?></strong>
                                        <p style="font-size: 12px; color: var(--gray); margin-top: 5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <?php echo htmlspecialchars(substr($report['report_description'], 0, 50)) . (strlen($report['report_description']) > 50 ? '...' : ''); ?>
                                        </p>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $report['report_status']; ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $report['report_status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo date('M j, Y', strtotime($report['created_at'])); ?><br>
                                    <small style="color: var(--gray);"><?php echo date('g:i A', strtotime($report['created_at'])); ?></small>
                                </td>
                                <td>
                                    <div class="report-actions">
                                        <button class="btn btn-view btn-sm" onclick="viewReportDetails(<?php echo $report['report_id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <?php if ($report['report_status'] === 'pending'): ?>
                                            <button class="btn btn-edit btn-sm" onclick="openReviewModal(<?php echo $report['report_id']; ?>)">
                                                <i class="fas fa-search"></i> Review
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-flag"></i>
                        <h3>No Reports Found</h3>
                        <p>No reports match your current filters.</p>
                        <a href="admin_reports.php" class="btn btn-primary mt-3">
                            <i class="fas fa-redo"></i> Clear Filters
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Report Details Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Report Details</h2>
                <button class="close-btn" onclick="closeReportModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="modalBody">
                <div class="loading">
                    <i class="fas fa-spinner fa-spin"></i> Loading report details...
                </div>
            </div>
        </div>
    </div>

    <!-- Review/Update Modal -->
    <div id="reviewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Review Report</h2>
                <button class="close-btn" onclick="closeReviewModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="reviewModalBody">
                <div class="loading">
                    <i class="fas fa-spinner fa-spin"></i> Loading report for review...
                </div>
            </div>
        </div>
    </div>

    <!-- Restriction Modal -->
    <div id="restrictModal" class="modal restrict-modal">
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
                    <p>Restricted users will not be able to access their account during the restriction period.</p>
                </div>
                
                <form method="POST" id="restrictForm">
                    <input type="hidden" name="report_id" id="restrict_report_id">
                    <input type="hidden" name="user_id" id="restrict_user_id">
                    <input type="hidden" name="user_type" id="restrict_user_type">
                    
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
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeRestrictModal()">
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

        // View Report Details
        function viewReportDetails(reportId) {
            const modal = document.getElementById('reportModal');
            const modalBody = document.getElementById('modalBody');
            
            modalBody.innerHTML = '<div class="loading"><i class="fas fa-spinner fa-spin"></i> Loading report details...</div>';
            modal.style.display = 'block';
            
            fetch('admin_reports_ajax.php?action=get_report_details&report_id=' + reportId)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        modalBody.innerHTML = `<div class="alert alert-error">Error: ${data.error}</div>`;
                        return;
                    }
                    
                    displayReportDetails(data);
                })
                .catch(error => {
                    console.error('Error:', error);
                    modalBody.innerHTML = '<div class="alert alert-error">Error loading report details</div>';
                });
        }

        function displayReportDetails(data) {
            const modalBody = document.getElementById('modalBody');
            
            const formatDate = (dateString) => {
                if (!dateString) return 'N/A';
                const date = new Date(dateString);
                return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
            };
            
            modalBody.innerHTML = `
                <div class="report-details-grid">
                    <div class="detail-card">
                        <h4><i class="fas fa-user"></i> Reporter Information</h4>
                        <div class="detail-item">
                            <span class="detail-label">Name:</span>
                            <span class="detail-value">${data.reporter_name || 'Unknown'}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Type:</span>
                            <span class="detail-value">${data.reporter_type ? data.reporter_type.charAt(0).toUpperCase() + data.reporter_type.slice(1) : 'N/A'}</span>
                        </div>
                    </div>
                    
                    <div class="detail-card">
                        <h4><i class="fas fa-user-slash"></i> Reported User</h4>
                        <div class="detail-item">
                            <span class="detail-label">Name:</span>
                            <span class="detail-value">${data.reported_user_name || 'Unknown'}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Type:</span>
                            <span class="detail-value">${data.reported_user_type ? data.reported_user_type.charAt(0).toUpperCase() + data.reported_user_type.slice(1) : 'N/A'}</span>
                        </div>
                    </div>
                    
                    <div class="detail-card">
                        <h4><i class="fas fa-info-circle"></i> Report Details</h4>
                        <div class="detail-item">
                            <span class="detail-label">Type:</span>
                            <span class="detail-value">${getReportTypeLabel(data.report_type)}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Status:</span>
                            <span class="detail-value"><span class="status-badge status-${data.report_status}">${data.report_status ? data.report_status.charAt(0).toUpperCase() + data.report_status.slice(1).replace('_', ' ') : 'N/A'}</span></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Created:</span>
                            <span class="detail-value">${formatDate(data.created_at)}</span>
                        </div>
                    </div>
                    
                    ${data.ride_id ? `
                    <div class="detail-card">
                        <h4><i class="fas fa-car"></i> Ride Information</h4>
                        <div class="detail-item">
                            <span class="detail-label">Ride ID:</span>
                            <span class="detail-value">#${data.ride_id}</span>
                        </div>
                        ${data.pickup_location ? `
                        <div class="detail-item">
                            <span class="detail-label">Pickup:</span>
                            <span class="detail-value">${data.pickup_location}</span>
                        </div>
                        ` : ''}
                        ${data.dropoff_location ? `
                        <div class="detail-item">
                            <span class="detail-label">Dropoff:</span>
                            <span class="detail-value">${data.dropoff_location}</span>
                        </div>
                        ` : ''}
                        ${data.booking_time ? `
                        <div class="detail-item">
                            <span class="detail-label">Booking Time:</span>
                            <span class="detail-value">${formatDate(data.booking_time)}</span>
                        </div>
                        ` : ''}
                    </div>
                    ` : ''}
                </div>
                
                <div class="report-description">
                    <h4>Report Description</h4>
                    <p>${data.report_description || 'No description provided.'}</p>
                </div>
                
                ${data.evidence_image ? `
                <div class="detail-card">
                    <h4><i class="fas fa-file-image"></i> Evidence</h4>
                    <img src="${data.evidence_image}" alt="Evidence" class="evidence-image" onclick="window.open('${data.evidence_image}', '_blank')" style="cursor: pointer;">
                </div>
                ` : ''}
                
                ${data.admin_response ? `
                <div class="report-description">
                    <h4>Admin Response</h4>
                    <p>${data.admin_response}</p>
                    ${data.resolved_at ? `<p><small><strong>Resolved on:</strong> ${formatDate(data.resolved_at)} ${data.admin_fname ? `by ${data.admin_fname} ${data.admin_lname}` : ''}</small></p>` : ''}
                </div>
                ` : ''}
                
                <div class="actions-history">
                    <h3>Actions History</h3>
                    ${data.actions && data.actions.length > 0 ? 
                        data.actions.map(action => `
                            <div class="action-item">
                                <div class="action-header">
                                    <div class="action-title">${action.action_type ? action.action_type.charAt(0).toUpperCase() + action.action_type.slice(1).replace('_', ' ') : 'Action'}</div>
                                    <div class="action-time">${formatDate(action.created_at)}</div>
                                </div>
                                ${action.action_details ? `<div class="action-details">${action.action_details}</div>` : ''}
                                ${action.fname ? `<div class="action-admin">By: ${action.fname} ${action.lname}</div>` : ''}
                            </div>
                        `).join('') 
                        : '<p>No actions recorded yet.</p>'
                    }
                </div>
            `;
        }

        function closeReportModal() {
            document.getElementById('reportModal').style.display = 'none';
        }

        // Review Report
        function openReviewModal(reportId) {
            const modal = document.getElementById('reviewModal');
            const modalBody = document.getElementById('reviewModalBody');
            
            modalBody.innerHTML = '<div class="loading"><i class="fas fa-spinner fa-spin"></i> Loading report for review...</div>';
            modal.style.display = 'block';
            
            fetch('admin_reports_ajax.php?action=get_report_details&report_id=' + reportId)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        modalBody.innerHTML = `<div class="alert alert-error">Error: ${data.error}</div>`;
                        return;
                    }
                    
                    displayReviewForm(data);
                })
                .catch(error => {
                    console.error('Error:', error);
                    modalBody.innerHTML = '<div class="alert alert-error">Error loading report details</div>';
                });
        }

        function displayReviewForm(data) {
            const modalBody = document.getElementById('reviewModalBody');
            
            modalBody.innerHTML = `
                <form method="POST" id="updateReportForm">
                    <input type="hidden" name="report_id" value="${data.report_id}">
                    
                    <div class="detail-card">
                        <h4><i class="fas fa-info-circle"></i> Report Summary</h4>
                        <div class="detail-item">
                            <span class="detail-label">Report ID:</span>
                            <span class="detail-value">#${data.report_id}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Type:</span>
                            <span class="detail-value">${getReportTypeLabel(data.report_type)}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Reported User:</span>
                            <span class="detail-value">${data.reported_user_name || 'Unknown'}</span>
                        </div>
                    </div>
                    
                    <div class="report-description">
                        <h4>Report Description</h4>
                        <p>${data.report_description || 'No description provided.'}</p>
                    </div>
                    
                    <div class="form-group">
                        <label for="report_status">Update Status</label>
                        <select id="report_status" name="report_status" class="form-control" required>
                            <option value="under_review" ${data.report_status === 'under_review' ? 'selected' : ''}>Under Review</option>
                            <option value="resolved" ${data.report_status === 'resolved' ? 'selected' : ''}>Resolved</option>
                            <option value="dismissed" ${data.report_status === 'dismissed' ? 'selected' : ''}>Dismissed</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="admin_response">Admin Response</label>
                        <textarea id="admin_response" name="admin_response" class="form-control" placeholder="Enter your response or action taken..." rows="4">${data.admin_response || ''}</textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeReviewModal()">
                            Cancel
                        </button>
                        <button type="submit" name="update_report_status" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Report
                        </button>
                        ${data.reported_user_type && data.reported_user_id ? `
                        <button type="button" class="btn btn-warning" onclick="openRestrictModalFromReport(${data.report_id}, ${data.reported_user_id}, '${data.reported_user_type}')">
                            <i class="fas fa-ban"></i> Restrict User
                        </button>
                        ` : ''}
                    </div>
                </form>
            `;
            
            // Add form submission handler
            const form = document.getElementById('updateReportForm');
            form.addEventListener('submit', function(e) {
                if (!confirm('Are you sure you want to update this report status?')) {
                    e.preventDefault();
                }
            });
        }

        function closeReviewModal() {
            document.getElementById('reviewModal').style.display = 'none';
        }

        // Restriction Modal Functions
        function openRestrictModalFromReport(reportId, userId, userType) {
            document.getElementById('restrict_report_id').value = reportId;
            document.getElementById('restrict_user_id').value = userId;
            document.getElementById('restrict_user_type').value = userType;
            document.getElementById('restrictModal').style.display = 'block';
            closeReviewModal();
        }

        function closeRestrictModal() {
            document.getElementById('restrictModal').style.display = 'none';
            document.getElementById('restrictForm').reset();
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['reportModal', 'reviewModal', 'restrictModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target === modal) {
                    if (modalId === 'reportModal') closeReportModal();
                    if (modalId === 'reviewModal') closeReviewModal();
                    if (modalId === 'restrictModal') closeRestrictModal();
                }
            });
        }

        // Helper function for report type labels
        function getReportTypeLabel(type) {
            const labels = {
                'inappropriate_behavior': 'Inappropriate Behavior',
                'safety_concern': 'Safety Concern',
                'fraud': 'Fraud',
                'poor_service': 'Poor Service',
                'vehicle_issue': 'Vehicle Issue',
                'other': 'Other'
            };
            return labels[type] || type.charAt(0).toUpperCase() + type.slice(1).replace('_', ' ');
        }

        // Charts
        document.addEventListener('DOMContentLoaded', function() {
            // Report Type Distribution Chart
            const reportTypeData = <?php echo json_encode($report_types); ?>;
            const typeLabels = reportTypeData.map(item => getReportTypeLabel(item.report_type));
            const typeCounts = reportTypeData.map(item => item.count);
            
            const typeCtx = document.getElementById('reportTypeChart').getContext('2d');
            new Chart(typeCtx, {
                type: 'doughnut',
                data: {
                    labels: typeLabels,
                    datasets: [{
                        data: typeCounts,
                        backgroundColor: [
                            '#667eea',
                            '#10b981',
                            '#f59e0b',
                            '#ef4444',
                            '#8b5cf6',
                            '#64748b'
                        ],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
            
            // Report Status Distribution Chart
            const reportStatusData = <?php echo json_encode($report_statuses); ?>;
            const statusLabels = reportStatusData.map(item => item.report_status ? item.report_status.charAt(0).toUpperCase() + item.report_status.slice(1).replace('_', ' ') : 'Unknown');
            const statusCounts = reportStatusData.map(item => item.count);
            
            const statusCtx = document.getElementById('reportStatusChart').getContext('2d');
            new Chart(statusCtx, {
                type: 'bar',
                data: {
                    labels: statusLabels,
                    datasets: [{
                        label: 'Number of Reports',
                        data: statusCounts,
                        backgroundColor: [
                            'rgba(245, 158, 11, 0.7)',
                            'rgba(59, 130, 246, 0.7)',
                            'rgba(16, 185, 129, 0.7)',
                            'rgba(239, 68, 68, 0.7)'
                        ],
                        borderColor: [
                            'rgb(245, 158, 11)',
                            'rgb(59, 130, 246)',
                            'rgb(16, 185, 129)',
                            'rgb(239, 68, 68)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>