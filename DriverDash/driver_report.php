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
$success_message = '';
$error_message = '';
$driver_info = [];
$passengers = [];
$recent_rides = [];
$user_reports = [];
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
    $driver_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$driver_info) {
        throw new Exception("Driver information not found.");
    }
    
    // Get the current online status
    $online_status = $driver_info['online_status'] ?? 0;
    
    // Get all passengers (for dropdown selection) - REPORTING PASSENGERS ONLY
    $stmt = $conn->prepare("
        SELECT passenger_id, fname, lname, email, phone, rating 
        FROM passengers 
        WHERE is_restricted = 0
        ORDER BY fname, lname
    ");
    $stmt->execute();
    $passengers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent rides for this driver (with passengers only)
    $stmt = $conn->prepare("
        SELECT DISTINCT rb.passenger_id, p.fname, p.lname, p.phone, p.rating
        FROM ride_bookings rb
        JOIN passengers p ON rb.passenger_id = p.passenger_id
        WHERE rb.driver_id = :driver_id 
        AND rb.booking_status = 'completed'
        AND rb.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ORDER BY rb.created_at DESC
        LIMIT 10
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $recent_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get driver's reports - ONLY REPORTS AGAINST PASSENGERS
    $stmt = $conn->prepare("
        SELECT ur.*, 
               p.fname as reported_passenger_fname,
               p.lname as reported_passenger_lname,
               p.phone as reported_passenger_phone,
               a.fname as admin_fname,
               a.lname as admin_lname
        FROM user_reports ur
        LEFT JOIN passengers p ON ur.reported_user_id = p.passenger_id
        LEFT JOIN admins a ON ur.resolved_by = a.admin_id
        WHERE ur.reporter_id = :driver_id 
        AND ur.reporter_type = 'driver'
        AND ur.reported_user_type = 'passenger'
        ORDER BY ur.created_at DESC
        LIMIT 20
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $user_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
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
            header("Location: driver_report.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE driver_notifications SET is_read = 1 WHERE id = :id AND driver_id = :driver_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: driver_report.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM driver_notifications WHERE driver_id = :driver_id");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: driver_report.php");
            exit();
        }
    }
    
    // Process report submission - DRIVER REPORTING PASSENGER
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_report'])) {
        $reported_passenger_id = $_POST['reported_passenger_id'];
        $report_type = $_POST['report_type'];
        $report_title = $_POST['report_title'];
        $report_description = $_POST['report_description'];
        $ride_id = $_POST['ride_id'] ?? null;
        
        // Validate required fields
        if (empty($reported_passenger_id) || empty($report_type) || empty($report_title) || empty($report_description)) {
            $error_message = "All required fields must be completed.";
        } elseif (strlen($report_description) < 20) {
            $error_message = "Please provide a more detailed description (minimum 20 characters).";
        } else {
            try {
                // Handle file upload
                $evidence_image = null;
                if (isset($_FILES['evidence_image']) && $_FILES['evidence_image']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['evidence_image'];
                    $file_name = $file['name'];
                    $file_tmp = $file['tmp_name'];
                    $file_size = $file['size'];
                    
                    // Validate file type
                    $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];
                    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                    
                    if (!in_array($file_ext, $allowed_types)) {
                        $error_message = "Only JPG, JPEG, PNG, GIF, and PDF files are allowed.";
                    } elseif ($file_size > 5 * 1024 * 1024) { // 5MB limit
                        $error_message = "File size must be less than 5MB.";
                    } else {
                        // Generate unique filename
                        $new_filename = 'evidence_' . uniqid() . '_' . time() . '.' . $file_ext;
                        $upload_dir = '../uploads/reports/';
                        
                        // Create directory if it doesn't exist
                        if (!file_exists($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }
                        
                        $destination = $upload_dir . $new_filename;
                        
                        if (move_uploaded_file($file_tmp, $destination)) {
                            $evidence_image = 'uploads/reports/' . $new_filename;
                        } else {
                            $error_message = "Failed to upload evidence file.";
                        }
                    }
                }
                
                // If no error with file upload, proceed with report submission
                if (empty($error_message)) {
                    // Insert report into database - DRIVER REPORTING PASSENGER
                    $stmt = $conn->prepare("
                        INSERT INTO user_reports (
                            reporter_id, reporter_type, reported_user_id, reported_user_type,
                            report_type, report_title, report_description, evidence_image, ride_id,
                            report_status, created_at, updated_at
                        ) VALUES (
                            :reporter_id, 'driver', :reported_passenger_id, 'passenger',
                            :report_type, :report_title, :report_description, :evidence_image, :ride_id,
                            'pending', NOW(), NOW()
                        )
                    ");
                    
                    $stmt->bindParam(':reporter_id', $_SESSION['user_id']);
                    $stmt->bindParam(':reported_passenger_id', $reported_passenger_id);
                    $stmt->bindParam(':report_type', $report_type);
                    $stmt->bindParam(':report_title', $report_title);
                    $stmt->bindParam(':report_description', $report_description);
                    $stmt->bindParam(':evidence_image', $evidence_image);
                    $stmt->bindParam(':ride_id', $ride_id);
                    
                    if ($stmt->execute()) {
                        $report_id = $conn->lastInsertId();
                        
                        // Record the action
                        $stmt = $conn->prepare("
                            INSERT INTO report_actions (report_id, admin_id, action_type, action_details, created_at)
                            VALUES (:report_id, 1, 'created', 'Driver report submitted against passenger', NOW())
                        ");
                        $stmt->bindParam(':report_id', $report_id);
                        $stmt->execute();
                        
                        // Create driver notification
                        $notification_message = "Your report #{$report_id} against a passenger has been submitted successfully. Our team will review it shortly.";
                        $stmt = $conn->prepare("
                            INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                            VALUES (:driver_id, 'Driver Report Submitted', :message, 'success', NOW())
                        ");
                        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                        $stmt->bindParam(':message', $notification_message);
                        $stmt->execute();
                        
                        // Create admin notification
                        $admin_message = "A new driver report (#{$report_id}) has been submitted against a passenger";
                        $stmt = $conn->prepare("
                            INSERT INTO admin_notifications (title, message, type, created_at)
                            VALUES ('New Driver Report', :message, 'info', NOW())
                        ");
                        $stmt->bindParam(':message', $admin_message);
                        $stmt->execute();
                        
                        $success_message = "Driver report submitted successfully! Our admin team will review it within 24-48 hours.";
                        
                        // Clear form data
                        $_POST = [];
                        
                        // Refresh reports list
                        $stmt = $conn->prepare("
                            SELECT ur.*, 
                                   p.fname as reported_passenger_fname,
                                   p.lname as reported_passenger_lname,
                                   p.phone as reported_passenger_phone,
                                   a.fname as admin_fname,
                                   a.lname as admin_lname
                            FROM user_reports ur
                            LEFT JOIN passengers p ON ur.reported_user_id = p.passenger_id
                            LEFT JOIN admins a ON ur.resolved_by = a.admin_id
                            WHERE ur.reporter_id = :driver_id 
                            AND ur.reporter_type = 'driver'
                            AND ur.reported_user_type = 'passenger'
                            ORDER BY ur.created_at DESC
                            LIMIT 20
                        ");
                        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                        $stmt->execute();
                        $user_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                    } else {
                        $error_message = "Failed to submit driver report. Please try again.";
                    }
                }
                
            } catch (PDOException $e) {
                $error_message = "Database error: " . $e->getMessage();
            }
        }
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error_message = $e->getMessage();
}

// Function to get initials from name
function getInitials($fname, $lname) {
    if (empty($fname) && empty($lname)) return 'DR';
    $initials = '';
    if (!empty($fname)) $initials .= strtoupper(substr($fname, 0, 1));
    if (!empty($lname)) $initials .= strtoupper(substr($lname, 0, 1));
    return $initials ?: 'DR';
}

// Function to get report type label
function getReportTypeLabel($type) {
    $labels = [
        'inappropriate_behavior' => 'Inappropriate Behavior',
        'safety_concern' => 'Safety Concern',
        'fraud' => 'Fraud',
        'poor_service' => 'Poor Service',
        'damage_claim' => 'Vehicle Damage',
        'no_show' => 'Passenger No-Show',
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

// Create full name from fname and lname
if (!empty($driver_info['fname']) || !empty($driver_info['lname'])) {
    $driver_info['full_name'] = trim($driver_info['fname'] . ' ' . $driver_info['lname']);
} else {
    $driver_info['full_name'] = 'Driver';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Driver: Report Passenger</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
    <style>
        /* ALL CSS STAYS EXACTLY THE SAME AS YOUR ORIGINAL CODE */
        :root {
            --primary: #4285f4;
            --primary-light: #8ab4f8;
            --primary-dark: #1a56db;
            --secondary: #ff9f43;
            --secondary-light: #ffc791;
            --danger: #dc3545;
            --danger-light: #f8d7da;
            --danger-dark: #721c24;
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
        
        /* Sidebar Styles - UPDATED to match Map.php */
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
        
        /* Status indicators - ADDED to match Map.php */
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
        
        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            padding: 30px;
            transition: var(--transition);
        }
        
        /* Rest of the CSS remains exactly the same */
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
            background: var(--danger);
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
            background: linear-gradient(120deg, var(--danger) 0%, #a71d2a 100%);
            color: white;
            padding: 25px 30px;
            border-radius: var(--card-radius);
            margin-bottom: 30px;
            box-shadow: 0 10px 20px rgba(220, 53, 69, 0.15);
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
        
        /* Report Form Styles */
        .report-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
            border-left: 4px solid var(--danger);
        }
        
        .report-section {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--gray);
        }
        
        .report-section h3 {
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--dark);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }
        
        .report-section h3 i {
            margin-right: 10px;
            color: var(--danger);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
            display: block;
            color: var(--dark);
        }
        
        .form-label.required::after {
            content: " *";
            color: var(--danger);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--gray);
            border-radius: var(--element-radius);
            font-size: 1rem;
            transition: var(--transition);
        }
        
        .form-control:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 3px rgba(66, 133, 244, 0.2);
        }
        
        /* Report Type Selection */
        .report-types-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .report-type-item {
            border: 2px solid var(--gray);
            border-radius: var(--element-radius);
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .report-type-item:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .report-type-item.selected {
            border-color: var(--danger);
            background-color: var(--danger-light);
        }
        
        .report-type-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--danger) 0%, #a71d2a 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin-bottom: 10px;
        }
        
        .report-type-item.selected .report-type-icon {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        }
        
        /* Passenger Selection */
        .passenger-info-card {
            background-color: #f8f9fa;
            border-radius: var(--element-radius);
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary);
        }
        
        .passenger-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .passenger-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            margin-right: 15px;
            font-size: 1.2rem;
        }
        
        /* Recent Rides */
        .recent-rides {
            margin-top: 20px;
        }
        
        .recent-ride-item {
            border: 1px solid var(--gray);
            border-radius: var(--element-radius);
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .recent-ride-item:hover {
            border-color: var(--primary);
            background-color: #f8f9fa;
        }
        
        .recent-ride-item.selected {
            border-color: var(--danger);
            background-color: var(--danger-light);
        }
        
        /* File Upload */
        .file-upload-area {
            border: 2px dashed var(--gray);
            border-radius: var(--element-radius);
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            margin-bottom: 10px;
        }
        
        .file-upload-area:hover {
            border-color: var(--primary);
            background-color: #f8f9fa;
        }
        
        /* My Reports Section */
        .my-reports-container {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-top: 30px;
            border-left: 4px solid var(--primary);
        }
        
        .reports-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--gray);
        }
        
        .reports-header h3 {
            font-weight: 600;
            color: var(--dark);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .reports-header h3 i {
            color: var(--primary);
        }
        
        .reports-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .reports-table th {
            background-color: #f8f9fa;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 2px solid var(--gray);
        }
        
        .reports-table td {
            padding: 15px;
            border-bottom: 1px solid var(--gray);
            vertical-align: top;
        }
        
        .report-id {
            font-weight: 600;
            color: var(--primary);
            font-family: monospace;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending { background-color: rgba(245, 158, 11, 0.1); color: #f59e0b; }
        .status-under_review { background-color: rgba(59, 130, 246, 0.1); color: var(--primary); }
        .status-resolved { background-color: rgba(16, 185, 129, 0.1); color: #10b981; }
        .status-dismissed { background-color: rgba(239, 68, 68, 0.1); color: #ef4444; }
        
        .report-type-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            background-color: rgba(139, 92, 246, 0.1);
            color: #8b5cf6;
        }
        
        .report-actions {
            display: flex;
            gap: 8px;
        }
        
        .btn-view {
            padding: 6px 12px;
            background-color: rgba(59, 130, 246, 0.1);
            color: var(--primary);
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-view:hover {
            background-color: var(--primary);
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
            max-width: 800px;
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
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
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
        
        .admin-response {
            background: rgba(16, 185, 129, 0.05);
            border-left: 4px solid #10b981;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
        }
        
        .admin-response h4 {
            color: var(--dark);
            margin-bottom: 15px;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .admin-response h4 i {
            color: #10b981;
        }
        
        .evidence-image {
            max-width: 100%;
            max-height: 300px;
            border-radius: 8px;
            margin-top: 10px;
            border: 1px solid #e2e8f0;
        }
        
        /* No Data Message */
        .no-data {
            text-align: center;
            padding: 40px 20px;
            color: var(--gray);
        }
        
        .no-data i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        /* Responsive - Updated to match Map.php */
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
            
            .report-types-grid {
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            }
            
            .notification-panel {
                width: 350px;
                right: 20px;
            }
        }
        
        @media (max-width: 768px) {
            .notification-panel {
                width: 300px;
                right: 10px;
                top: 80px;
            }
            
            .report-types-grid {
                grid-template-columns: 1fr;
            }
            
            .reports-table {
                display: block;
                overflow-x: auto;
            }
            
            .page-header {
                padding: 20px;
                text-align: center;
            }
            
            .page-header h1 {
                font-size: 2rem;
            }
            
            .page-header::before,
            .page-header::after {
                display: none;
            }
        }
        
        @media (min-width: 993px) {
            #sidebarToggle {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation - UPDATED to match Map.php -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <h2>GoRide</h2>
            <p>Driver Dashboard</p>
        </div>
        
        <div class="user-info">
            <div class="user-avatar">
                <?php if (!empty($driver_info['profile_picture'])): ?>
                    <img src="<?php echo htmlspecialchars($driver_info['profile_picture']); ?>" alt="Profile" class="avatar-image">
                <?php else: ?>
                    <div class="avatar-initials" style="background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);">
                        <span><?php echo getInitials($driver_info['fname'], $driver_info['lname']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <h4><?php echo htmlspecialchars($driver_info['full_name']); ?></h4>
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
                    <a href="Map.php" class="nav-link">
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
                    <a href="driver_report.php" class="nav-link active">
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
                <p class="text-center" style="font-size: 0.8rem; opacity: 0.7;">GoRide &copy; <?php echo date('Y'); ?></p>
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
                <a href="#myReports" class="view-all-btn">View Driver Reports</a>
            </div>
        </div>
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-flag"></i> Driver: Report a Passenger</h1>
            <p>As a driver, help us maintain a safe and professional community by reporting any concerning passenger behavior</p>
        </div>
        
        <!-- Success/Error Messages -->
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i> <?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <!-- Driver Report Form -->
        <form method="POST" action="" enctype="multipart/form-data" id="reportForm">
            <div class="report-card">
                <!-- Section 1: Passenger Information -->
                <div class="report-section">
                    <h3><i class="fas fa-user"></i> 1. Select Passenger to Report</h3>
                    
                    <div class="form-group">
                        <label class="form-label required">Passenger</label>
                        <select class="form-control" name="reported_passenger_id" id="passengerSelect" required>
                            <option value="">-- Select a passenger --</option>
                            <?php foreach ($passengers as $passenger): ?>
                                <option value="<?php echo $passenger['passenger_id']; ?>" <?php echo isset($_POST['reported_passenger_id']) && $_POST['reported_passenger_id'] == $passenger['passenger_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($passenger['fname'] . ' ' . $passenger['lname'] . ' - ' . $passenger['phone']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Selected Passenger Info -->
                    <div id="passengerInfoContainer" style="display: none;">
                        <div class="passenger-info-card">
                            <div class="passenger-header">
                                <div class="passenger-avatar" id="selectedPassengerAvatar">
                                    <span>P</span>
                                </div>
                                <div class="passenger-details">
                                    <h4 id="selectedPassengerName">Passenger Name</h4>
                                    <p id="selectedPassengerDetails">Phone: • Rating: 5.0</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Passengers -->
                    <?php if (!empty($recent_rides)): ?>
                        <div class="recent-rides">
                            <h5 class="mb-3">Recent Passengers:</h5>
                            <div id="recentRidesList">
                                <?php foreach ($recent_rides as $ride): ?>
                                    <div class="recent-ride-item" data-passenger-id="<?php echo $ride['passenger_id']; ?>">
                                        <h6><?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?></h6>
                                        <p>
                                            Phone: <?php echo htmlspecialchars($ride['phone']); ?> • 
                                            Rating: <?php echo isset($ride['rating']) ? number_format($ride['rating'], 1) : 'N/A'; ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Section 2: Report Type -->
                <div class="report-section">
                    <h3><i class="fas fa-exclamation-circle"></i> 2. Select Driver Report Type</h3>
                    
                    <div class="report-types-grid">
                        <?php
                        $report_types = [
                            'inappropriate_behavior' => ['icon' => 'fas fa-user-slash', 'title' => 'Inappropriate Behavior', 'desc' => 'Harassment, discrimination, or offensive conduct'],
                            'safety_concern' => ['icon' => 'fas fa-exclamation-triangle', 'title' => 'Safety Concern', 'desc' => 'Unsafe behavior or endangering driver'],
                            'fraud' => ['icon' => 'fas fa-money-bill-wave', 'title' => 'Fraud', 'desc' => 'Payment fraud or chargeback issues'],
                            'damage_claim' => ['icon' => 'fas fa-car-crash', 'title' => 'Vehicle Damage', 'desc' => 'Damage to vehicle or property'],
                            'no_show' => ['icon' => 'fas fa-user-times', 'title' => 'Passenger No-Show', 'desc' => 'Passenger didn\'t show up for ride'],
                            'other' => ['icon' => 'fas fa-ellipsis-h', 'title' => 'Other', 'desc' => 'Any other issue not listed above']
                        ];
                        
                        foreach ($report_types as $key => $type):
                        ?>
                            <div class="report-type-item" data-type="<?php echo $key; ?>">
                                <div class="report-type-icon">
                                    <i class="<?php echo $type['icon']; ?>"></i>
                                </div>
                                <h5><?php echo $type['title']; ?></h5>
                                <p><?php echo $type['desc']; ?></p>
                                <input type="radio" name="report_type" value="<?php echo $key; ?>" style="display: none;" <?php echo isset($_POST['report_type']) && $_POST['report_type'] == $key ? 'checked' : ''; ?> required>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Section 3: Report Details -->
                <div class="report-section">
                    <h3><i class="fas fa-file-alt"></i> 3. Provide Driver Report Details</h3>
                    
                    <div class="form-group">
                        <label class="form-label required">Driver Report Title</label>
                        <input type="text" class="form-control" name="report_title" placeholder="Brief summary of the passenger issue" value="<?php echo isset($_POST['report_title']) ? htmlspecialchars($_POST['report_title']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Driver Detailed Description</label>
                        <textarea class="form-control" name="report_description" placeholder="As a driver, please provide as much detail as possible about the passenger incident" required><?php echo isset($_POST['report_description']) ? htmlspecialchars($_POST['report_description']) : ''; ?></textarea>
                        <small class="text-muted">Minimum 20 characters. Be specific and factual about the passenger behavior.</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Attach Evidence (Optional)</label>
                        <div class="file-upload-area" id="fileUploadArea">
                            <div class="file-upload-icon">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <h5>Upload Driver Evidence</h5>
                            <p>Upload photos, screenshots, or documents that support your driver report</p>
                            <button type="button" class="btn btn-outline-primary">
                                <i class="fas fa-file-upload me-2"></i> Choose File
                            </button>
                            <input type="file" name="evidence_image" id="evidenceFile" accept=".jpg,.jpeg,.png,.gif,.pdf" style="display: none;">
                            <small class="text-muted d-block mt-2">Max file size: 5MB. Allowed formats: JPG, PNG, GIF, PDF</small>
                        </div>
                        <div id="filePreview" style="display: none;">
                            <div class="file-preview">
                                <i class="fas fa-file"></i>
                                <span id="fileName"></span>
                                <button type="button" class="btn btn-sm btn-danger ms-auto" id="removeFile">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Section 4: Submission -->
                <div class="report-section">
                    <h3><i class="fas fa-paper-plane"></i> 4. Submit Driver Report</h3>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Driver Report Notice:</strong> Please ensure all information is accurate and truthful. False reports may result in driver account suspension.
                    </div>
                    
                    <div class="d-flex gap-3">
                        <button type="submit" name="submit_report" class="btn btn-danger">
                            <i class="fas fa-paper-plane me-2"></i> Submit Driver Report
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetForm">
                            <i class="fas fa-redo me-2"></i> Reset Driver Form
                        </button>
                    </div>
                </div>
            </div>
        </form>
        
        <!-- Driver Reports Section -->
        <div class="my-reports-container" id="myReports">
            <div class="reports-header">
                <h3><i class="fas fa-history"></i> My Driver Reports</h3>
                <span class="badge bg-primary"><?php echo count($user_reports); ?> driver reports</span>
            </div>
            
            <?php if (count($user_reports) > 0): ?>
                <div class="table-responsive">
                    <table class="reports-table">
                        <thead>
                            <tr>
                                <th>Driver Report ID</th>
                                <th>Reported Passenger</th>
                                <th>Type</th>
                                <th>Driver Report Title</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($user_reports as $report): ?>
                            <tr>
                                <td>
                                    <span class="report-id">Driver-#<?php echo $report['report_id']; ?></span>
                                </td>
                                <td>
                                    <?php 
                                    if ($report['reported_passenger_fname'] || $report['reported_passenger_lname']) {
                                        echo htmlspecialchars($report['reported_passenger_fname'] . ' ' . $report['reported_passenger_lname']);
                                        if ($report['reported_passenger_phone']) {
                                            echo '<br><small class="text-muted">' . htmlspecialchars($report['reported_passenger_phone']) . '</small>';
                                        }
                                    } else {
                                        echo 'Unknown Passenger';
                                    }
                                    ?>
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
                                        <button class="btn-view" onclick="viewReportDetails(<?php echo $report['report_id']; ?>)">
                                            <i class="fas fa-eye"></i> View Driver Report
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-flag"></i>
                    <h3>No Driver Reports Yet</h3>
                    <p>As a driver, you haven't submitted any reports yet. Use the form above to submit your first passenger report.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Driver Report Details Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Driver Report Details</h2>
                <button class="close-btn" onclick="closeReportModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="modalBody">
                <div class="loading">
                    <i class="fas fa-spinner fa-spin"></i> Loading driver report details...
                </div>
            </div>
        </div>
    </div>

    <!-- Logout Modal -->
    <div class="modal fade" id="logoutModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Driver Logout</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to logout as driver?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <a href="../logout.php" class="btn btn-danger">Driver Logout</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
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
            
            // Passenger data for JavaScript
            const passengers = <?php echo json_encode($passengers); ?>;
            
            // Update passenger info when selected
            $('#passengerSelect').on('change', function() {
                const passengerId = $(this).val();
                if (passengerId) {
                    const passenger = passengers.find(p => p.passenger_id == passengerId);
                    if (passenger) {
                        $('#passengerInfoContainer').show();
                        $('#selectedPassengerName').text(passenger.fname + ' ' + passenger.lname);
                        $('#selectedPassengerDetails').text('Phone: ' + (passenger.phone || 'N/A') + ' • Rating: ' + (passenger.rating ? passenger.rating.toFixed(1) : 'N/A'));
                        
                        // Update avatar initials
                        const initials = getInitials(passenger.fname, passenger.lname);
                        $('#selectedPassengerAvatar').html('<span>' + initials + '</span>');
                    }
                } else {
                    $('#passengerInfoContainer').hide();
                }
            });
            
            // Trigger change event if passenger is already selected
            <?php if (isset($_POST['reported_passenger_id'])): ?>
                $('#passengerSelect').trigger('change');
            <?php endif; ?>
            
            // Report type selection
            $('.report-type-item').on('click', function() {
                $('.report-type-item').removeClass('selected');
                $(this).addClass('selected');
                $(this).find('input[type="radio"]').prop('checked', true);
            });
            
            // Trigger click if report type is already selected
            <?php if (isset($_POST['report_type'])): ?>
                $('.report-type-item[data-type="<?php echo $_POST['report_type']; ?>"]').trigger('click');
            <?php endif; ?>
            
            // Recent passenger selection
            $('.recent-ride-item').on('click', function() {
                $('.recent-ride-item').removeClass('selected');
                $(this).addClass('selected');
                
                const passengerId = $(this).data('passenger-id');
                $('#passengerSelect').val(passengerId).trigger('change');
            });
            
            // File upload
            $('#fileUploadArea, #fileUploadArea button').on('click', function() {
                $('#evidenceFile').click();
            });
            
            $('#evidenceFile').on('change', function() {
                const file = this.files[0];
                if (file) {
                    $('#fileName').text(file.name);
                    $('#filePreview').show();
                    $('#fileUploadArea').hide();
                }
            });
            
            $('#removeFile').on('click', function() {
                $('#evidenceFile').val('');
                $('#filePreview').hide();
                $('#fileUploadArea').show();
            });
            
            // Driver Form validation
            $('#reportForm').on('submit', function(e) {
                const passengerId = $('#passengerSelect').val();
                const reportType = $('input[name="report_type"]:checked').val();
                const title = $('input[name="report_title"]').val();
                const description = $('textarea[name="report_description"]').val();
                
                if (!passengerId || !reportType || !title || !description) {
                    e.preventDefault();
                    alert('As a driver, please complete all required fields before submitting.');
                    return false;
                }
                
                if (description.length < 20) {
                    e.preventDefault();
                    alert('As a driver, please provide a more detailed description (minimum 20 characters).');
                    return false;
                }
                
                // Check file size if file is selected
                const fileInput = $('#evidenceFile')[0];
                if (fileInput.files.length > 0) {
                    const fileSize = fileInput.files[0].size / 1024 / 1024; // in MB
                    if (fileSize > 5) {
                        e.preventDefault();
                        alert('File size must be less than 5MB.');
                        return false;
                    }
                }
                
                return true;
            });
            
            // Reset driver form
            $('#resetForm').on('click', function() {
                if (confirm('Are you sure you want to reset the driver report form?')) {
                    $('#reportForm')[0].reset();
                    $('.report-type-item').removeClass('selected');
                    $('.recent-ride-item').removeClass('selected');
                    $('#passengerInfoContainer').hide();
                    $('#filePreview').hide();
                    $('#fileUploadArea').show();
                }
            });
            
            // Helper function to get initials
            function getInitials(fname, lname) {
                let initials = '';
                if (fname) initials += fname.charAt(0).toUpperCase();
                if (lname) initials += lname.charAt(0).toUpperCase();
                return initials || 'P';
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

        // View Driver Report Details
        function viewReportDetails(reportId) {
            const modal = document.getElementById('reportModal');
            const modalBody = document.getElementById('modalBody');
            
            modalBody.innerHTML = '<div class="loading"><i class="fas fa-spinner fa-spin"></i> Loading driver report details...</div>';
            modal.style.display = 'block';
            
            fetch('driver_report_ajax.php?action=get_report_details&report_id=' + reportId)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.error) {
                        modalBody.innerHTML = `<div class="alert alert-danger">Driver Report Error: ${data.error}</div>`;
                        return;
                    }
                    
                    displayDriverReportDetails(data);
                })
                .catch(error => {
                    console.error('Error:', error);
                    modalBody.innerHTML = '<div class="alert alert-danger">Error loading driver report details. Please try again.</div>';
                });
        }

        function displayDriverReportDetails(data) {
            const modalBody = document.getElementById('modalBody');
            
            const formatDate = (dateString) => {
                if (!dateString) return 'N/A';
                const date = new Date(dateString);
                return date.toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });
            };
            
            const getReportTypeLabel = (type) => {
                const labels = {
                    'inappropriate_behavior': 'Inappropriate Behavior',
                    'safety_concern': 'Safety Concern',
                    'fraud': 'Fraud',
                    'poor_service': 'Poor Service',
                    'damage_claim': 'Vehicle Damage',
                    'no_show': 'Passenger No-Show',
                    'other': 'Other'
                };
                return labels[type] || type.charAt(0).toUpperCase() + type.slice(1).replace('_', ' ');
            };
            
            modalBody.innerHTML = `
                <div class="report-details-grid">
                    <div class="detail-card">
                        <h4><i class="fas fa-user"></i> Reported Passenger Information</h4>
                        <div class="detail-item">
                            <span class="detail-label">Passenger Name:</span>
                            <span class="detail-value">${data.reported_passenger_name || 'Unknown Passenger'}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Passenger Phone:</span>
                            <span class="detail-value">${data.reported_passenger_phone || 'N/A'}</span>
                        </div>
                    </div>
                    
                    <div class="detail-card">
                        <h4><i class="fas fa-info-circle"></i> Driver Report Details</h4>
                        <div class="detail-item">
                            <span class="detail-label">Driver Report Type:</span>
                            <span class="detail-value">${getReportTypeLabel(data.report_type)}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Driver Report Status:</span>
                            <span class="detail-value"><span class="status-badge status-${data.report_status}">${data.report_status ? data.report_status.charAt(0).toUpperCase() + data.report_status.slice(1).replace('_', ' ') : 'N/A'}</span></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Driver Report Created:</span>
                            <span class="detail-value">${formatDate(data.created_at)}</span>
                        </div>
                        ${data.resolved_at ? `
                        <div class="detail-item">
                            <span class="detail-label">Driver Report Resolved:</span>
                            <span class="detail-value">${formatDate(data.resolved_at)}</span>
                        </div>
                        ` : ''}
                    </div>
                </div>
                
                <div class="report-description">
                    <h4>Driver Report Description</h4>
                    <p>${data.report_description ? data.report_description.replace(/\n/g, '<br>') : 'No driver description provided.'}</p>
                </div>
                
                ${data.evidence_image ? `
                <div class="detail-card">
                    <h4><i class="fas fa-file-image"></i> Driver Evidence</h4>
                    <img src="../${data.evidence_image}" alt="Driver Evidence" class="evidence-image" onclick="window.open('../${data.evidence_image}', '_blank')" style="cursor: pointer;">
                </div>
                ` : ''}
                
                ${data.admin_response ? `
                <div class="admin-response">
                    <h4><i class="fas fa-comment-dots"></i> Admin Response to Driver Report</h4>
                    <p>${data.admin_response.replace(/\n/g, '<br>')}</p>
                    ${data.resolved_at ? `<p><small><strong>Admin Response Date:</strong> ${formatDate(data.resolved_at)} ${data.admin_fname ? `by Admin ${data.admin_fname} ${data.admin_lname}` : ''}</small></p>` : ''}
                </div>
                ` : ''}
                
                ${data.actions && data.actions.length > 0 ? `
                <div class="report-description">
                    <h4>Driver Report Status History</h4>
                    ${data.actions.map(action => `
                        <div style="margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px solid #eee;">
                            <strong>${action.action_type ? action.action_type.charAt(0).toUpperCase() + action.action_type.slice(1).replace('_', ' ') : 'Action'}</strong>
                            ${action.action_details ? `<div style="font-size: 14px; color: #666;">${action.action_details}</div>` : ''}
                            <div style="font-size: 12px; color: #999;">${formatDate(action.created_at)} ${action.fname ? `by Admin ${action.fname} ${action.lname}` : ''}</div>
                        </div>
                    `).join('')}
                </div>
                ` : ''}
            `;
        }

        function closeReportModal() {
            document.getElementById('reportModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('reportModal');
            if (event.target === modal) {
                closeReportModal();
            }
        };
    </script>
</body>
</html>