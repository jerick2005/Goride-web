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

// Function to require admin login
function requireAdminLogin() {
    if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_name'])) {
        header("Location: LNS.php");
        exit();
    }
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_name'])) {
    header("Location: LNS.php");
    exit();
}

$admin = getAdminData($pdo, $_SESSION['admin_id']);

// Get dashboard statistics
$stats = [];

// Total passengers
$stmt = $pdo->query("SELECT COUNT(*) as total FROM passengers");
$stats['total_passengers'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total drivers
$stmt = $pdo->query("SELECT COUNT(*) as total FROM drivers");
$stats['total_drivers'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total admins
$stmt = $pdo->query("SELECT COUNT(*) as total FROM admins WHERE is_active = 1");
$stats['total_admins'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total users (passengers + drivers)
$stats['total_users'] = $stats['total_passengers'] + $stats['total_drivers'];

// Total rides
$stmt = $pdo->query("SELECT COUNT(*) as total FROM ride_bookings");
$stats['total_rides'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Completed rides
$stmt = $pdo->query("SELECT COUNT(*) as total FROM ride_bookings WHERE booking_status = 'completed'");
$stats['completed_rides'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total revenue
$stmt = $pdo->query("SELECT SUM(fare_amount) as total FROM ride_bookings WHERE booking_status = 'completed'");
$stats['total_revenue'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

// Get user type distribution for pie chart
$user_types = [
    'passenger' => $stats['total_passengers'],
    'driver' => $stats['total_drivers'],
    'admin' => $stats['total_admins']
];

// Get monthly revenue data for line chart
$monthly_revenue = [];
$stmt = $pdo->query("
    SELECT 
        MONTH(booking_time) as month,
        SUM(CASE WHEN booking_status = 'completed' THEN fare_amount ELSE 0 END) as revenue
    FROM ride_bookings 
    WHERE YEAR(booking_time) = YEAR(CURDATE())
    GROUP BY MONTH(booking_time)
    ORDER BY month
");
$revenue_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Initialize all months with zero revenue
for ($i = 1; $i <= 12; $i++) {
    $monthly_revenue[$i] = 0;
}

// Fill in actual revenue data
foreach ($revenue_data as $row) {
    $monthly_revenue[$row['month']] = floatval($row['revenue']);
}

// Get ride status distribution for bar chart
$ride_status = [];
$stmt = $pdo->query("SELECT booking_status, COUNT(*) as count FROM ride_bookings GROUP BY booking_status");
$status_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($status_data as $row) {
    $ride_status[$row['booking_status']] = $row['count'];
}

// Get scheduled rides for the table
$scheduled_rides = [];
$stmt = $pdo->query("
    SELECT 
        rb.booking_id,
        CONCAT(p.fname, ' ', p.lname) as passenger_name,
        CONCAT(d.fname, ' ', d.lname) as driver_name,
        rb.pickup_location,
        rb.dropoff_location,
        rb.fare_amount,
        rb.booking_status,
        rb.scheduled_time,
        rb.scheduled_expiry,
        rb.created_at
    FROM ride_bookings rb
    LEFT JOIN passengers p ON rb.passenger_id = p.passenger_id
    LEFT JOIN drivers d ON rb.driver_id = d.driver_id
    WHERE rb.is_scheduled = 1
    ORDER BY rb.scheduled_time DESC
");
$scheduled_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle ride status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_ride_status'])) {
    $booking_id = $_POST['booking_id'];
    $new_status = $_POST['status'];
    
    $stmt = $pdo->prepare("UPDATE ride_bookings SET booking_status = ? WHERE booking_id = ?");
    $stmt->execute([$new_status, $booking_id]);
    
    // Redirect to avoid form resubmission
    header("Location: 1admindashboard.php");
    exit();
}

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
        header("Location: 1admindashboard.php");
        exit();
    }
    
    if (isset($_POST['mark_as_read'])) {
        $notification_id = $_POST['notification_id'];
        $stmt = $pdo->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notification_id]);
        header("Location: 1admindashboard.php");
        exit();
    }
    
    if (isset($_POST['clear_all_notifications'])) {
        $stmt = $pdo->prepare("DELETE FROM admin_notifications");
        $stmt->execute();
        header("Location: 1admindashboard.php");
        exit();
    }
}

// Create sample notifications if table is empty (for demonstration)
$stmt = $pdo->query("SELECT COUNT(*) as count FROM admin_notifications");
$notification_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

if ($notification_count == 0) {
    $sample_notifications = [
        [
            'title' => 'New User Registration',
            'message' => '5 new passengers registered today',
            'type' => 'info'
        ],
        [
            'title' => 'Ride Completed',
            'message' => '15 rides were completed in the last hour',
            'type' => 'success'
        ],
        [
            'title' => 'Driver Approval Needed',
            'message' => '3 new drivers are waiting for approval',
            'type' => 'warning'
        ],
        [
            'title' => 'System Update',
            'message' => 'Scheduled maintenance tonight at 2:00 AM',
            'type' => 'info'
        ],
        [
            'title' => 'Payment Issue',
            'message' => '1 payment failed and needs review',
            'type' => 'danger'
        ]
    ];
    
    foreach ($sample_notifications as $notification) {
        $stmt = $pdo->prepare("
            INSERT INTO admin_notifications (title, message, type, is_read, created_at) 
            VALUES (?, ?, ?, 0, NOW())
        ");
        $stmt->execute([
            $notification['title'],
            $notification['message'],
            $notification['type']
        ]);
    }
    
    // Refresh notifications after creating samples
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM admin_notifications WHERE is_read = 0");
    $unread_notifications_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $stmt = $pdo->query("
        SELECT * FROM admin_notifications 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $recent_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Admin Dashboard</title>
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

        /* Custom Scrollbar Styles */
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
        .stat-icon.drivers { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .stat-icon.rides { background: rgba(245, 158, 11, 0.15); color: var(--warning); }
        .stat-icon.revenue { background: rgba(239, 68, 68, 0.15); color: var(--danger); }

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
            height: 300px;
        }

        /* Scheduled Rides Table */
        .scheduled-rides-section {
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid #e2e8f0;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-header h3 {
            color: var(--dark);
            font-size: 18px;
            font-weight: 600;
        }

        .section-actions {
            display: flex;
            gap: 10px;
        }

        .refresh-btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 500;
            transition: background 0.3s;
        }

        .refresh-btn:hover {
            background: var(--primary-dark);
        }

        .table-container {
            overflow-x: auto;
        }

        .rides-table {
            width: 100%;
            border-collapse: collapse;
        }

        .rides-table th {
            background: var(--gray-light);
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 2px solid #e2e8f0;
        }

        .rides-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #e2e8f0;
        }

        .rides-table tr:hover {
            background: #f8fafc;
        }

        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .status-pending { background: rgba(245, 158, 11, 0.15); color: var(--warning); }
        .status-accepted { background: rgba(59, 130, 246, 0.15); color: var(--info); }
        .status-in-progress { background: rgba(102, 126, 234, 0.15); color: var(--primary); }
        .status-completed { background: rgba(16, 185, 129, 0.15); color: var(--success); }
        .status-cancelled { background: rgba(239, 68, 68, 0.15); color: var(--danger); }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .edit-btn {
            background: rgba(59, 130, 246, 0.15);
            color: var(--info);
        }

        .edit-btn:hover {
            background: var(--info);
            color: white;
        }

        .delete-btn {
            background: rgba(239, 68, 68, 0.15);
            color: var(--danger);
        }

        .delete-btn:hover {
            background: var(--danger);
            color: white;
        }

        .no-data {
            text-align: center;
            padding: 40px;
            color: var(--gray);
        }

        .no-data i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        @media (max-width: 1024px) {
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .charts-container {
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
            
            .charts-container {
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
                <a href="1admindashboard.php" class="menu-item active">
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
                <h1>Dashboard Overview</h1>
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
            
            <!-- Stats Cards -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon users">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_users']; ?></h3>
                        <p>Total Users</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon drivers">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_drivers']; ?></h3>
                        <p>Total Drivers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon rides">
                        <i class="fas fa-road"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_rides']; ?></h3>
                        <p>Total Rides</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon revenue">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-info">
                        <h3>₱<?php echo number_format($stats['total_revenue'], 2); ?></h3>
                        <p>Total Revenue</p>
                    </div>
                </div>
            </div>
            
            <!-- Scheduled Rides Section -->
            <div class="scheduled-rides-section">
                <div class="section-header">
                    <h3>Scheduled Rides</h3>
                    <div class="section-actions">
                        <button class="refresh-btn" onclick="location.reload()">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                </div>
                
                <div class="table-container">
                    <?php if (count($scheduled_rides) > 0): ?>
                        <table class="rides-table">
                            <thead>
                                <tr>
                                    <th>Booking ID</th>
                                    <th>Passenger</th>
                                    <th>Driver</th>
                                    <th>Route</th>
                                    <th>Fare</th>
                                    <th>Scheduled Time</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($scheduled_rides as $ride): ?>
                                    <tr>
                                        <td>#<?php echo htmlspecialchars($ride['booking_id']); ?></td>
                                        <td><?php echo htmlspecialchars($ride['passenger_name']); ?></td>
                                        <td><?php echo htmlspecialchars($ride['driver_name'] ?? 'Not Assigned'); ?></td>
                                        <td><?php echo htmlspecialchars($ride['pickup_location']); ?> → <?php echo htmlspecialchars($ride['dropoff_location']); ?></td>
                                        <td>₱<?php echo number_format($ride['fare_amount'], 2); ?></td>
                                        <td><?php echo date('M j, Y g:i A', strtotime($ride['scheduled_time'])); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo htmlspecialchars($ride['booking_status']); ?>">
                                                <?php echo htmlspecialchars($ride['booking_status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                                <select name="status" onchange="this.form.submit()">
                                                    <option value="pending" <?php echo $ride['booking_status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="accepted" <?php echo $ride['booking_status'] == 'accepted' ? 'selected' : ''; ?>>Accepted</option>
                                                    <option value="in_progress" <?php echo $ride['booking_status'] == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                                    <option value="completed" <?php echo $ride['booking_status'] == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                    <option value="cancelled" <?php echo $ride['booking_status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                                </select>
                                                <input type="hidden" name="update_ride_status" value="1">
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-calendar-times"></i>
                            <h3>No Scheduled Rides</h3>
                            <p>There are currently no scheduled rides in the system.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Charts Section -->
            <div class="charts-container">
                <!-- User Distribution Chart -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>User Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="userDistributionChart"></canvas>
                    </div>
                </div>
                
                <!-- Monthly Revenue Chart -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Monthly Revenue (<?php echo date('Y'); ?>)</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
                
                <!-- Ride Status Distribution -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Ride Status Distribution</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="rideStatusChart"></canvas>
                    </div>
                </div>
                
                <!-- Platform Statistics -->
                <div class="chart-card">
                    <div class="chart-header">
                        <h3>Platform Statistics</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="platformStatsChart"></canvas>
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

        // Chart animation configuration
        const chartAnimationConfig = {
            duration: 1500,
            easing: 'easeOutQuart',
            delay: 300
        };

        // User Distribution Pie Chart
        const userCtx = document.getElementById('userDistributionChart').getContext('2d');
        new Chart(userCtx, {
            type: 'pie',
            data: {
                labels: ['Passengers', 'Drivers', 'Admins'],
                datasets: [{
                    data: [
                        <?php echo $user_types['passenger']; ?>,
                        <?php echo $user_types['driver']; ?>,
                        <?php echo $user_types['admin']; ?>
                    ],
                    backgroundColor: [
                        '#667eea',
                        '#10b981',
                        '#f59e0b'
                    ],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    animateScale: true,
                    animateRotate: true,
                    duration: chartAnimationConfig.duration,
                    easing: chartAnimationConfig.easing,
                    delay: chartAnimationConfig.delay
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.raw || 0;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = Math.round((value / total) * 100);
                                return `${label}: ${value} (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });

        // Monthly Revenue Line Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Revenue (₱)',
                    data: [
                        <?php echo $monthly_revenue[1]; ?>,
                        <?php echo $monthly_revenue[2]; ?>,
                        <?php echo $monthly_revenue[3]; ?>,
                        <?php echo $monthly_revenue[4]; ?>,
                        <?php echo $monthly_revenue[5]; ?>,
                        <?php echo $monthly_revenue[6]; ?>,
                        <?php echo $monthly_revenue[7]; ?>,
                        <?php echo $monthly_revenue[8]; ?>,
                        <?php echo $monthly_revenue[9]; ?>,
                        <?php echo $monthly_revenue[10]; ?>,
                        <?php echo $monthly_revenue[11]; ?>,
                        <?php echo $monthly_revenue[12]; ?>
                    ],
                    borderColor: '#ef4444',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: chartAnimationConfig.duration,
                    easing: chartAnimationConfig.easing,
                    delay: chartAnimationConfig.delay
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '₱' + value;
                            }
                        }
                    }
                }
            }
        });

        // Ride Status Bar Chart
        const rideStatusCtx = document.getElementById('rideStatusChart').getContext('2d');
        new Chart(rideStatusCtx, {
            type: 'bar',
            data: {
                labels: ['Completed', 'Pending', 'In Progress', 'Cancelled', 'Accepted'],
                datasets: [{
                    label: 'Number of Rides',
                    data: [
                        <?php echo $ride_status['completed'] ?? 0; ?>,
                        <?php echo $ride_status['pending'] ?? 0; ?>,
                        <?php echo $ride_status['in_progress'] ?? 0; ?>,
                        <?php echo $ride_status['cancelled'] ?? 0; ?>,
                        <?php echo $ride_status['accepted'] ?? 0; ?>
                    ],
                    backgroundColor: [
                        '#10b981',
                        '#f59e0b',
                        '#3b82f6',
                        '#ef4444',
                        '#8b5cf6'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: chartAnimationConfig.duration,
                    easing: chartAnimationConfig.easing,
                    delay: chartAnimationConfig.delay
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });

        // Platform Statistics Bar Chart
        const platformCtx = document.getElementById('platformStatsChart').getContext('2d');
        new Chart(platformCtx, {
            type: 'bar',
            data: {
                labels: ['Passengers', 'Drivers', 'Total Rides', 'Completed Rides'],
                datasets: [{
                    label: 'Count',
                    data: [
                        <?php echo $stats['total_passengers']; ?>,
                        <?php echo $stats['total_drivers']; ?>,
                        <?php echo $stats['total_rides']; ?>,
                        <?php echo $stats['completed_rides']; ?>
                    ],
                    backgroundColor: [
                        '#667eea',
                        '#10b981',
                        '#f59e0b',
                        '#8b5cf6'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: chartAnimationConfig.duration,
                    easing: chartAnimationConfig.easing,
                    delay: chartAnimationConfig.delay
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    </script>
</body>
</html>