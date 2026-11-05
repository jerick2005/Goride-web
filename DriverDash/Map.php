<?php
session_start();

// Check if user is logged in and is a driver
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'driver') {
    header("Location: LNS.php");
    exit();
}

// Database configuration
$db_host = 'localhost';
$db_name = 'goride';
$db_user = 'root';
$db_pass = '';

// Initialize variables
$error = '';
$success = '';
$driver = [];
$total_rides = 0;
$total_earnings = 0;
$active_ride = [];
$unread_notifications_count = 0;
$recent_notifications = [];
$online_status = 0; // Added online status variable

try {
    $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get driver information
    $stmt = $conn->prepare("SELECT * FROM drivers WHERE driver_id = :driver_id");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $driver = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$driver) {
        throw new Exception("Driver information not found.");
    }
    
    // Get the current online status
    $online_status = $driver['online_status'] ?? 0;
    
    // Create notifications table if it doesn't exist
    $conn->exec("
        CREATE TABLE IF NOT EXISTS driver_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            driver_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'info',
            related_report_id INT DEFAULT NULL,
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_driver_id (driver_id),
            INDEX idx_is_read (is_read),
            FOREIGN KEY (driver_id) REFERENCES drivers(driver_id) ON DELETE CASCADE
        )
    ");
    
    // Get unread notifications count
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM driver_notifications 
        WHERE driver_id = :driver_id 
        AND is_read = 0
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $unread_notifications_count = $result ? $result['count'] : 0;
    
    // Get recent notifications
    $stmt = $conn->prepare("
        SELECT * 
        FROM driver_notifications 
        WHERE driver_id = :driver_id 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $recent_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Handle notification actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['mark_all_read'])) {
            $stmt = $conn->prepare("UPDATE driver_notifications SET is_read = 1 WHERE driver_id = :driver_id AND is_read = 0");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Map.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE driver_notifications SET is_read = 1 WHERE id = :id AND driver_id = :driver_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Map.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM driver_notifications WHERE driver_id = :driver_id");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Map.php");
            exit();
        }
    }
    
    // Get driver stats
    $total_rides_stmt = $conn->prepare("
        SELECT COUNT(*) as total_rides 
        FROM ride_bookings 
        WHERE driver_id = :driver_id AND booking_status = 'completed'
    ");
    $total_rides_stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $total_rides_stmt->execute();
    $total_rides = $total_rides_stmt->fetch(PDO::FETCH_ASSOC)['total_rides'];
    
    $total_earnings_stmt = $conn->prepare("
        SELECT SUM(fare_amount) as total_earnings 
        FROM ride_bookings 
        WHERE driver_id = :driver_id AND booking_status = 'completed'
    ");
    $total_earnings_stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $total_earnings_stmt->execute();
    $total_earnings = $total_earnings_stmt->fetch(PDO::FETCH_ASSOC)['total_earnings'] ?? 0;
    
    // Get current active ride if any
    $active_ride_stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        WHERE rb.driver_id = :driver_id 
        AND rb.booking_status IN ('accepted', 'in_progress')
        LIMIT 1
    ");
    $active_ride_stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $active_ride_stmt->execute();
    $active_ride = $active_ride_stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Function to get initials from name
function getInitials($name) {
    if (empty($name)) return 'DR';
    $names = explode(' ', $name);
    $initials = '';
    foreach ($names as $n) {
        $initials .= strtoupper(substr($n, 0, 1));
    }
    return substr($initials, 0, 2);
}

// Create full name from fname and lname
if (!empty($driver['fname']) || !empty($driver['lname'])) {
    $driver['full_name'] = trim($driver['fname'] . ' ' . $driver['lname']);
} else {
    $driver['full_name'] = 'Driver';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Live Map</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root {
            --primary: #4285f4;
            --primary-light: #8ab4f8;
            --primary-dark: #1a56db;
            --secondary: #ff9f43;
            --secondary-light: #ffc791;
            --dark: #2c3e50;
            --light: #f8f9fa;
            --gray: #dfe6e9;
            --text-dark: #2d3436;
            --text-light: #636e72;
            --sidebar-width: 280px;
            --card-radius: 16px;
            --element-radius: 12px;
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background-color: #f5f7fb;
            display: flex;
            min-height: 100vh;
            color: var(--text-dark);
            transition: var(--transition);
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            height: 100vh;
            position: fixed;
            overflow-y: auto;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            transition: var(--transition);
            display: flex;
            flex-direction: column;
        }
        
        .sidebar-header {
            padding: 25px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-header h2 {
            font-weight: 700;
            font-size: 1.8rem;
            margin-bottom: 5px;
            letter-spacing: 1px;
        }
        
        .sidebar-header p {
            font-size: 0.9rem;
            opacity: 0.8;
        }
        
        .user-info {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            margin: 0 auto 15px;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: bold;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .avatar-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .avatar-initials {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: bold;
        }
        
        .user-info h4 {
            font-weight: 600;
            margin-bottom: 5px;
            color: white;
        }
        
        .user-info p {
            font-size: 0.9rem;
            opacity: 0.8;
            font-style: italic;
            color: white;
        }
        
        .sidebar-nav {
            padding: 20px 0;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .nav-main {
            flex: 1;
        }
        
        .nav-item {
            padding: 0 15px;
            margin-bottom: 5px;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-radius: var(--element-radius);
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }
        
        .nav-link:hover, .nav-link.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .nav-link i {
            margin-right: 12px;
            font-size: 1.1rem;
            width: 24px;
            text-align: center;
        }
        
        .sidebar-divider {
            height: 1px;
            background: rgba(255, 255, 255, 0.1);
            margin: 15px 0;
        }
        
        .sidebar-footer {
            padding: 20px;
            width: 100%;
        }
        
        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            padding: 30px;
            transition: var(--transition);
        }
        
        /* Notification Button */
        .notification-btn {
            position: absolute;
            top: 30px;
            right: 30px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            color: var(--primary);
            cursor: pointer;
            transition: var(--transition);
            z-index: 100;
        }
        
        .notification-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }
        
        .notification-badge {
            position: absolute;
            top: 5px;
            right: 5px;
            background: #dc3545;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        /* Notification Panel */
        .notification-panel {
            position: absolute;
            top: 90px;
            right: 30px;
            width: 400px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            z-index: 200;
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
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        
        .notification-header h3 {
            font-size: 18px;
            font-weight: 600;
            margin: 0;
        }
        
        .notification-actions {
            display: flex;
            gap: 10px;
        }
        
        .notification-action-btn {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 14px;
            transition: var(--transition);
        }
        
        .notification-action-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: scale(1.1);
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
            position: relative;
        }
        
        .notification-item:hover {
            background: #f8fafc;
        }
        
        .notification-item.unread {
            background: rgba(59, 130, 246, 0.05);
        }
        
        .notification-item.unread::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: var(--primary);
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
        
        .notification-icon.info { background: rgba(59, 130, 246, 0.15); color: var(--primary); }
        .notification-icon.success { background: rgba(16, 185, 129, 0.15); color: #10b981; }
        .notification-icon.warning { background: rgba(245, 158, 11, 0.15); color: #f59e0b; }
        .notification-icon.danger { background: rgba(239, 68, 68, 0.15); color: #ef4444; }
        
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
            transition: var(--transition);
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
        
        /* Enhanced Page Header */
        .page-header {
            background: linear-gradient(120deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 25px 30px;
            border-radius: var(--card-radius);
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(66, 133, 244, 0.15);
            position: relative;
            overflow: hidden;
        }
        
        .page-header::before {
            content: "";
            position: absolute;
            top: -20px;
            right: -20px;
            width: 120px;
            height: 120px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        
        .page-header::after {
            content: "";
            position: absolute;
            bottom: -30px;
            right: 50px;
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        
        .page-header h1 {
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }
        
        .page-header p {
            font-size: 1.2rem;
            opacity: 0.9;
            margin-bottom: 0;
            position: relative;
            z-index: 1;
            max-width: 600px;
            color: white;
        }
        
        .welcome-badge {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.15);
            padding: 6px 12px;
            border-radius: 20px;
            margin-top: 15px;
            font-size: 0.9rem;
            backdrop-filter: blur(4px);
            color: white;
        }
        
        .welcome-badge i {
            margin-right: 6px;
            color: white;
        }
        
        /* Map Container */
        .map-container {
            position: relative;
            height: 600px;
            border-radius: var(--card-radius);
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
        }
        
        #map {
            width: 100%;
            height: 100%;
            border-radius: var(--card-radius);
        }
        
        .map-overlay {
            position: absolute;
            top: 20px;
            left: 20px;
            right: 20px;
            z-index: 1000;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .map-search {
            background: white;
            padding: 15px 20px;
            border-radius: var(--element-radius);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 400px;
        }
        
        .map-search input {
            border: none;
            width: 100%;
            font-size: 1rem;
            outline: none;
        }
        
        .map-search input::placeholder {
            color: var(--text-light);
        }
        
        .map-controls {
            background: white;
            padding: 15px;
            border-radius: var(--element-radius);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            display: flex;
            gap: 10px;
        }
        
        .map-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .map-btn:hover {
            background: var(--primary-dark);
            transform: scale(1.1);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            transition: var(--transition);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: var(--element-radius);
            background: rgba(66, 133, 244, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--primary);
            font-size: 1.5rem;
        }
        
        .stat-info h3 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .stat-info p {
            color: var(--text-light);
            margin: 0;
        }
        
        .card {
            border: none;
            border-radius: var(--card-radius);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
        }
        
        .card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .card-header {
            background: white;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 20px;
            font-weight: 600;
            font-size: 1.2rem;
            color: var(--dark);
            border-radius: var(--card-radius) var(--card-radius) 0 0 !important;
        }
        
        .card-body {
            padding: 20px;
        }
        
        /* Active Ride Card */
        .active-ride-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: var(--card-radius);
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        
        .active-ride-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-in-progress {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .ride-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .ride-info-item {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px;
            border-radius: var(--element-radius);
        }
        
        .ride-info-item label {
            font-size: 0.8rem;
            opacity: 0.8;
            margin-bottom: 5px;
            display: block;
        }
        
        .ride-info-item .value {
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .btn-primary {
            background-color: var(--primary);
            border-color: var(--primary);
            padding: 12px 25px;
            border-radius: var(--element-radius);
            font-weight: 500;
            color: white;
            border: none;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(66, 133, 244, 0.3);
        }
        
        .btn-success {
            background-color: var(--secondary);
            border-color: var(--secondary);
            padding: 12px 25px;
            border-radius: var(--element-radius);
            font-weight: 500;
            color: white;
            border: none;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .btn-success:hover {
            background-color: #e68a00;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 159, 67, 0.3);
        }
        
        .alert {
            border-radius: var(--element-radius);
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .alert-info {
            background-color: rgba(66, 133, 244, 0.1);
            border-color: rgba(66, 133, 244, 0.2);
            color: var(--primary-dark);
        }
        
        /* Modal Styles */
        .modal-content {
            border-radius: var(--card-radius);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.2);
        }
        
        .modal-header {
            background-color: var(--primary);
            color: white;
            border-top-left-radius: var(--card-radius);
            border-top-right-radius: var(--card-radius);
        }
        
        .modal-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.1);
        }
        
        .btn-cancel {
            background-color: var(--light);
            color: var(--text-dark);
            border: none;
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-cancel:hover {
            background-color: var(--gray);
        }
        
        .btn-logout {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-logout:hover {
            background-color: var(--primary-dark);
        }
        
        /* Status indicators */
        .status-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 5px;
        }
        
        .status-online {
            background-color: #28a745;
        }
        
        .status-offline {
            background-color: #dc3545;
        }
        
        .driver-status {
            display: flex;
            align-items: center;
            margin-top: 5px;
            font-size: 0.9rem;
            color: white;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                margin-left: -280px;
                transition: var(--transition);
            }
            
            .sidebar.active {
                margin-left: 0;
            }
            
            .main-content {
                width: 100%;
                margin-left: 0;
            }
            
            .main-content.active {
                margin-left: var(--sidebar-width);
                width: calc(100% - var(--sidebar-width));
            }
            
            #sidebarToggle {
                display: block;
                position: fixed;
                top: 20px;
                left: 20px;
                z-index: 1100;
                background: var(--primary);
                color: white;
                border: none;
                padding: 10px;
                border-radius: var(--element-radius);
                box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
                transition: var(--transition);
            }
            
            #sidebarToggle:hover {
                background: var(--primary-dark);
            }
            
            .notification-panel {
                width: 350px;
                right: 20px;
            }
            
            .map-overlay {
                flex-direction: column;
                gap: 10px;
                align-items: stretch;
            }
            
            .map-search {
                max-width: 100%;
            }
            
            .map-controls {
                align-self: flex-end;
            }
        }
        
        @media (max-width: 768px) {
            .notification-panel {
                width: 300px;
                right: 10px;
                top: 80px;
            }
            
            .page-header {
                padding: 20px;
                text-align: center;
            }
            
            .page-header h1 {
                font-size: 2rem;
            }
            
            .page-header p {
                font-size: 1rem;
            }
            
            .page-header::before,
            .page-header::after {
                display: none;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .ride-info-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .map-container {
                height: 400px;
            }
        }
        
        @media (min-width: 993px) {
            #sidebarToggle {
                display: none;
            }
        }
        
        /* Leaflet custom styles */
        .leaflet-control-zoom {
            border: none !important;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1) !important;
            border-radius: var(--element-radius) !important;
        }
        
        .leaflet-control-zoom a {
            border: none !important;
            border-radius: var(--element-radius) !important;
            background: white !important;
            color: var(--primary) !important;
        }
        
        .leaflet-control-zoom a:hover {
            background: var(--primary) !important;
            color: white !important;
        }
        
        .driver-marker {
            background: var(--primary);
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.8rem;
            box-shadow: 0 2px 8px rgba(66, 133, 244, 0.5);
            border: 2px solid white;
        }
        
        .pickup-marker {
            background: #28a745;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.8rem;
            box-shadow: 0 2px 8px rgba(40, 167, 69, 0.5);
            border: 2px solid white;
        }
        
        .dropoff-marker {
            background: #dc3545;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.8rem;
            box-shadow: 0 2px 8px rgba(220, 53, 69, 0.5);
            border: 2px solid white;
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <h2>GoRide</h2>
            <p>Driver Dashboard</p>
        </div>
        
        <div class="user-info">
            <div class="user-avatar">
                <?php if (!empty($driver['profile_picture'])): ?>
                    <img src="<?php echo htmlspecialchars($driver['profile_picture']); ?>" alt="Profile" class="avatar-image">
                <?php else: ?>
                    <div class="avatar-initials" style="background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);">
                        <span><?php echo getInitials($driver['full_name']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <h4><?php echo htmlspecialchars($driver['full_name']); ?></h4>
            <p>"Safe driving is no accident"</p>
            <!-- Driver Status Indicator - Only status indicator, no toggle -->
            <div class="driver-status">
                <span class="status-indicator <?php echo $online_status ? 'status-online' : 'status-offline'; ?>"></span>
                <?php echo $online_status ? 'Online' : 'Offline'; ?>
            </div>
        </div>
        
        <div class="sidebar-nav">
            <div class="nav-main">
                <div class="nav-item">
                    <a href="driverdashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="Map.php" class="nav-link active">
                        <i class="fas fa-map-marker-alt"></i> Live Map
                    </a>
                </div>
                <div class="nav-item">
                    <a href="History.php" class="nav-link">
                        <i class="fas fa-history"></i> History
                    </a>
                </div>
                <div class="nav-item">
                    <a href="Profile.php" class="nav-link">
                        <i class="fas fa-user"></i> Profile
                    </a>
                </div>
                <div class="nav-item">
                    <a href="driver_report.php" class="nav-link">
                        <i class="fas fa-flag"></i> Report Passenger
                    </a>
                </div>
            </div>
            
            <div class="sidebar-divider"></div>
            
            <div class="nav-item">
                <a href="Settings.php" class="nav-link">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </div>
            <div class="nav-item">
                <a href="../logout.php" class="nav-link" data-bs-toggle="modal" data-bs-target="#logoutModal">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
            
            <div class="sidebar-footer">
                <p class="text-center" style="font-size: 0.8rem; opacity: 0.7;">GoRide &copy; 2025</p>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <button id="sidebarToggle" class="btn btn-primary">
            <i class="fas fa-bars"></i>
        </button>
        
        <!-- Notification Button -->
        <div class="notification-btn" id="notificationBtn">
            <i class="fas fa-bell"></i>
            <?php if ($unread_notifications_count > 0): ?>
                <div class="notification-badge"><?php echo $unread_notifications_count; ?></div>
            <?php endif; ?>
        </div>
        
        <!-- Notification Panel -->
        <div class="notification-panel" id="notificationPanel">
            <div class="notification-header">
                <h3>Driver Notifications</h3>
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
                        <h3>No Driver Notifications</h3>
                        <p>You're all caught up!</p>
                    </div>
                <?php endif; ?>
                </div>
                
                <div class="notification-footer">
                    <a href="driver_report.php" class="view-all-btn">View Driver Reports</a>
                </div>
            </div>
            
            <!-- Enhanced Page Header -->
            <div class="page-header">
                <h1>Live Map</h1>
                <p>Track your location and navigate to passengers</p>
                <div class="welcome-badge">
                    <i class="fas fa-map-marked-alt"></i> Currently in Jasaan
                </div>
            </div>
            
            <!-- Display success/error messages -->
            <?php if (!empty($success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <!-- Show offline warning message -->
            <?php if (!$online_status): ?>
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>You are currently offline.</strong> You need to be online to receive ride requests from passengers. Go to the Dashboard to change your status.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-motorcycle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_rides; ?></h3>
                        <p>Total Rides</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-info">
                        <h3>₱<?php echo number_format($total_earnings, 2); ?></h3>
                        <p>Total Earnings</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3>24</h3>
                        <p>Online Hours</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $driver['rating'] ?? '5.00'; ?></h3>
                        <p>Average Rating</p>
                    </div>
                </div>
            </div>
            
            <!-- Active Ride Information -->
            <?php if ($active_ride): ?>
            <div class="active-ride-card">
                <div class="active-ride-header">
                    <h3>Active Ride</h3>
                    <span class="status-badge status-in-progress">
                        <?php echo $active_ride['booking_status'] == 'accepted' ? 'Accepted' : 'In Progress'; ?>
                    </span>
                </div>
                
                <div class="ride-info-grid">
                    <div class="ride-info-item">
                        <label>Passenger</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['fname'] . ' ' . $active_ride['lname']); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Phone</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['phone'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Pickup Location</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['pickup_location']); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Dropoff Location</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['dropoff_location']); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Fare</label>
                        <div class="value">₱<?php echo $active_ride['fare_amount']; ?></div>
                    </div>
                </div>
                
                <div class="action-buttons">
                    <?php if ($active_ride['booking_status'] == 'accepted'): ?>
                        <form method="POST" action="driverdashboard.php" style="display:inline;">
                            <input type="hidden" name="booking_id" value="<?php echo $active_ride['booking_id']; ?>">
                            <button type="submit" name="start_ride" class="btn btn-success">
                                <i class="fas fa-play me-2"></i>Start Ride
                            </button>
                        </form>
                    <?php elseif ($active_ride['booking_status'] == 'in_progress'): ?>
                        <form method="POST" action="driverdashboard.php" style="display:inline;">
                            <input type="hidden" name="booking_id" value="<?php echo $active_ride['booking_id']; ?>">
                            <button type="submit" name="complete_ride" class="btn btn-success">
                                <i class="fas fa-flag-checkered me-2"></i>Complete Ride
                            </button>
                        </form>
                    <?php endif; ?>
                    
                    <form method="POST" action="driverdashboard.php" style="display:inline;">
                        <input type="hidden" name="booking_id" value="<?php echo $active_ride['booking_id']; ?>">
                        <button type="submit" name="reject_ride" class="btn btn-danger" onclick="return confirm('Are you sure you want to reject this ride?')">
                            <i class="fas fa-times me-2"></i>Cancel Ride
                        </button>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>
                You currently have no active rides. When you accept a ride, it will appear here with navigation instructions.
            </div>
            <?php endif; ?>
            
            <!-- Map Container -->
            <div class="map-container">
                <div id="map"></div>
                <div class="map-overlay">
                    <div class="map-search">
                        <input type="text" placeholder="Search for locations..." id="mapSearch">
                    </div>
                    <div class="map-controls">
                        <button class="map-btn" id="locateMe" title="Locate Me">
                            <i class="fas fa-location-arrow"></i>
                        </button>
                        <button class="map-btn" id="zoomIn" title="Zoom In">
                            <i class="fas fa-plus"></i>
                        </button>
                        <button class="map-btn" id="zoomOut" title="Zoom Out">
                            <i class="fas fa-minus"></i>
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Instructions Card -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-info-circle me-2"></i>Map Instructions
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="driver-marker me-3"></div>
                                <div>
                                    <h6 class="mb-0">Your Location</h6>
                                    <small class="text-muted">Blue marker shows your current position</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="pickup-marker me-3"></div>
                                <div>
                                    <h6 class="mb-0">Pickup Point</h6>
                                    <small class="text-muted">Green marker shows passenger pickup location</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="dropoff-marker me-3"></div>
                                <div>
                                    <h6 class="mb-0">Destination</h6>
                                    <small class="text-muted">Red marker shows passenger destination</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <hr>
                    <p class="mb-0"><i class="fas fa-lightbulb text-warning me-2"></i>Use the search bar to find locations, or click the location button to center the map on your current position.</p>
                </div>
            </div>
        </div>

        <!-- Logout Confirmation Modal -->
        <div class="modal fade" id="logoutModal" tabindex="-1" aria-labelledby="logoutModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="logoutModalLabel">Confirm Logout</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Are you sure you want to logout from your account?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Cancel</button>
                        <a href="../logout.php" class="btn btn-logout">Logout</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Leaflet JS -->
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
        <!-- jQuery -->
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <!-- Bootstrap Bundle -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
        
        <script>
            $(document).ready(function() {
                // Toggle sidebar on mobile
                $('#sidebarToggle').on('click', function() {
                    $('.sidebar, .main-content').toggleClass('active');
                });
                
                // Close sidebar when clicking outside on mobile
                $(document).on('click', function(event) {
                    if ($(window).width() < 993) {
                        if (!$(event.target).closest('.sidebar, #sidebarToggle').length) {
                            $('.sidebar, .main-content').removeClass('active');
                        }
                    }
                });
                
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

                // Initialize map
                let map = L.map('map').setView([8.6532, 124.7614], 15); // Jasaan coordinates
                
                // Add OpenStreetMap tiles
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap contributors',
                    maxZoom: 19
                }).addTo(map);
                
                // Default location marker (Driver's position)
                let driverMarker = L.marker([8.6532, 124.7614], {
                    icon: L.divIcon({
                        className: 'driver-marker',
                        html: '<i class="fas fa-motorcycle"></i>',
                        iconSize: [30, 30]
                    })
                }).addTo(map);
                
                // Add popup to driver marker
                driverMarker.bindPopup('<b>Your Location</b><br>You are here').openPopup();
                
                // If there's an active ride, add pickup and dropoff markers
                <?php if ($active_ride): ?>
                    // Add pickup marker (slightly offset from driver for visibility)
                    let pickupLat = 8.6542;
                    let pickupLng = 124.7624;
                    
                    let pickupMarker = L.marker([pickupLat, pickupLng], {
                        icon: L.divIcon({
                            className: 'pickup-marker',
                            html: '<i class="fas fa-user"></i>',
                            iconSize: [30, 30]
                        })
                    }).addTo(map);
                    
                    pickupMarker.bindPopup('<b>Pickup Location</b><br><?php echo addslashes($active_ride["pickup_location"]); ?>');
                    
                    // Add dropoff marker (further away)
                    let dropoffLat = 8.6562;
                    let dropoffLng = 124.7664;
                    
                    let dropoffMarker = L.marker([dropoffLat, dropoffLng], {
                        icon: L.divIcon({
                            className: 'dropoff-marker',
                            html: '<i class="fas fa-flag"></i>',
                            iconSize: [30, 30]
                        })
                    }).addTo(map);
                    
                    dropoffMarker.bindPopup('<b>Destination</b><br><?php echo addslashes($active_ride["dropoff_location"]); ?>');
                    
                    // Add routing line from driver to pickup to dropoff
                    let routeCoordinates = [
                        [8.6532, 124.7614], // Driver
                        [pickupLat, pickupLng], // Pickup
                        [dropoffLat, dropoffLng] // Dropoff
                    ];
                    
                    let routeLine = L.polyline(routeCoordinates, {
                        color: '#4285f4',
                        weight: 4,
                        opacity: 0.7,
                        dashArray: '10, 10'
                    }).addTo(map);
                    
                    // Fit map to show all markers
                    let group = L.featureGroup([driverMarker, pickupMarker, dropoffMarker]);
                    map.fitBounds(group.getBounds().pad(0.2));
                <?php endif; ?>
                
                // Map controls
                $('#locateMe').on('click', function() {
                    if (navigator.geolocation) {
                        navigator.geolocation.getCurrentPosition(function(position) {
                            const lat = position.coords.latitude;
                            const lng = position.coords.longitude;
                            
                            // Update driver marker position
                            map.setView([lat, lng], 16);
                            driverMarker.setLatLng([lat, lng]);
                            
                            // Create notification for location update
                            const locationNotification = `Your location has been updated: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                            
                            // Send notification to server
                            $.ajax({
                                url: 'driverdashboard.php',
                                method: 'POST',
                                data: {
                                    create_notification: true,
                                    title: 'Location Updated',
                                    message: locationNotification,
                                    type: 'info'
                                }
                            });
                            
                            // Update popup
                            driverMarker.bindPopup('<b>Your Location</b><br>Lat: ' + lat.toFixed(6) + '<br>Lng: ' + lng.toFixed(6)).openPopup();
                        }, function(error) {
                            alert('Unable to get your location. Please enable location services.');
                        });
                    } else {
                        alert('Geolocation is not supported by your browser.');
                    }
                });
                
                $('#zoomIn').on('click', function() {
                    map.zoomIn();
                });
                
                $('#zoomOut').on('click', function() {
                    map.zoomOut();
                });
                
                // Search functionality (basic implementation)
                $('#mapSearch').on('keypress', function(e) {
                    if (e.which === 13) {
                        const searchTerm = $(this).val();
                        if (searchTerm.trim() !== '') {
                            // In a real application, you would use a geocoding service here
                            // For demo, we'll just show an alert
                            alert('Searching for: ' + searchTerm + '\n\nNote: This is a demo. In a real application, this would search for locations and add markers.');
                        }
                    }
                });
                
                // Auto-refresh active ride status every 30 seconds
                function checkActiveRide() {
                    $.ajax({
                        url: 'check_active_ride.php',
                        method: 'GET',
                        success: function(response) {
                            try {
                                const data = JSON.parse(response);
                                if (data.hasActiveRide) {
                                    console.log('Active ride check complete');
                                    // Create notification if there's a new active ride
                                    if (data.hasNewRide) {
                                        $.ajax({
                                            url: 'driverdashboard.php',
                                            method: 'POST',
                                            data: {
                                                create_notification: true,
                                                title: 'New Ride Available',
                                                message: 'A new ride request is available on your dashboard.',
                                                type: 'success'
                                            }
                                        });
                                    }
                                }
                            } catch (e) {
                                console.log('No active ride or error parsing response');
                            }
                        }
                    });
                }
                
                // Check every 30 seconds
                setInterval(checkActiveRide, 30000);
                
                // Simulate driver movement for demo purposes
                function simulateDriverMovement() {
                    // Only simulate if there's an active ride
                    <?php if ($active_ride): ?>
                        const currentLatLng = driverMarker.getLatLng();
                        const pickupLat = 8.6542;
                        const pickupLng = 124.7624;
                        
                        // Move slightly towards pickup if not too close
                        const latDiff = pickupLat - currentLatLng.lat;
                        const lngDiff = pickupLng - currentLatLng.lng;
                        
                        const distance = Math.sqrt(latDiff * latDiff + lngDiff * lngDiff);
                        
                        if (distance > 0.001) { // If more than ~100m away
                            const newLat = currentLatLng.lat + (latDiff * 0.0001);
                            const newLng = currentLatLng.lng + (lngDiff * 0.0001);
                            
                            driverMarker.setLatLng([newLat, newLng]);
                            
                            // Update popup
                            driverMarker.bindPopup('<b>Your Location</b><br>Moving towards pickup...');
                            
                            // Create notification when arriving at pickup
                            if (distance < 0.002) { // When within ~200m
                                $.ajax({
                                    url: 'driverdashboard.php',
                                    method: 'POST',
                                    data: {
                                        create_notification: true,
                                        title: 'Approaching Pickup',
                                        message: 'You are approaching the pickup location.',
                                        type: 'info'
                                    }
                                });
                            }
                        }
                    <?php endif; ?>
                }
                
                // Simulate movement every 5 seconds for demo
                setInterval(simulateDriverMovement, 5000);
            });
        </script>
    </body>
</html>