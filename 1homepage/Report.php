<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'passenger') {
    header("Location: ../LNS.php");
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
$passenger_info = [];
$drivers = [];
$recent_rides = [];
$user_reports = [];
$unread_notifications_count = 0;

try {
    $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get passenger information
    $stmt = $conn->prepare("SELECT * FROM passengers WHERE passenger_id = :passenger_id");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $passenger_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$passenger_info) {
        throw new Exception("Passenger information not found.");
    }
    
    // Get all drivers (for dropdown selection)
    $stmt = $conn->prepare("
        SELECT driver_id, fname, lname, email, vehicle_type, vehicle_plate, rating 
        FROM drivers 
        WHERE is_restricted = 0
        ORDER BY fname, lname
    ");
    $stmt->execute();
    $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent rides for this passenger
    $stmt = $conn->prepare("
        SELECT DISTINCT rb.driver_id, d.fname, d.lname, d.vehicle_type, d.vehicle_plate, d.rating
        FROM ride_bookings rb
        JOIN drivers d ON rb.driver_id = d.driver_id
        WHERE rb.passenger_id = :passenger_id 
        AND rb.booking_status = 'completed'
        AND rb.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ORDER BY rb.created_at DESC
        LIMIT 10
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $recent_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get user's reports with admin responses
    $stmt = $conn->prepare("
        SELECT ur.*, 
               d.fname as reported_driver_fname,
               d.lname as reported_driver_lname,
               d.vehicle_plate as reported_vehicle_plate,
               a.fname as admin_fname,
               a.lname as admin_lname
        FROM user_reports ur
        LEFT JOIN drivers d ON ur.reported_user_id = d.driver_id AND ur.reported_user_type = 'driver'
        LEFT JOIN admins a ON ur.resolved_by = a.admin_id
        WHERE ur.reporter_id = :passenger_id 
        AND ur.reporter_type = 'passenger'
        ORDER BY ur.created_at DESC
        LIMIT 20
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $user_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unread notifications count
    $stmt = $conn->prepare("
        SELECT COUNT(*) as count 
        FROM passenger_notifications 
        WHERE passenger_id = :passenger_id 
        AND is_read = 0
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $unread_notifications_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    // Get recent notifications
    $stmt = $conn->prepare("
        SELECT * 
        FROM passenger_notifications 
        WHERE passenger_id = :passenger_id 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $recent_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Handle notification actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['mark_all_read'])) {
            $stmt = $conn->prepare("UPDATE passenger_notifications SET is_read = 1 WHERE passenger_id = :passenger_id AND is_read = 0");
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Report.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE passenger_notifications SET is_read = 1 WHERE id = :id AND passenger_id = :passenger_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Report.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM passenger_notifications WHERE passenger_id = :passenger_id");
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Report.php");
            exit();
        }
    }
    
    // Process report submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_report'])) {
        $reported_driver_id = $_POST['reported_driver_id'];
        $report_type = $_POST['report_type'];
        $report_title = $_POST['report_title'];
        $report_description = $_POST['report_description'];
        $ride_id = $_POST['ride_id'] ?? null;
        
        // Validate required fields
        if (empty($reported_driver_id) || empty($report_type) || empty($report_title) || empty($report_description)) {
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
                    // Insert report into database
                    $stmt = $conn->prepare("
                        INSERT INTO user_reports (
                            reporter_id, reporter_type, reported_user_id, reported_user_type,
                            report_type, report_title, report_description, evidence_image, ride_id,
                            report_status, created_at, updated_at
                        ) VALUES (
                            :reporter_id, 'passenger', :reported_driver_id, 'driver',
                            :report_type, :report_title, :report_description, :evidence_image, :ride_id,
                            'pending', NOW(), NOW()
                        )
                    ");
                    
                    $stmt->bindParam(':reporter_id', $_SESSION['user_id']);
                    $stmt->bindParam(':reported_driver_id', $reported_driver_id);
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
                            VALUES (:report_id, 1, 'created', 'Report submitted by passenger', NOW())
                        ");
                        $stmt->bindParam(':report_id', $report_id);
                        $stmt->execute();
                        
                        // Create passenger notification - FIXED: removed related_report_id
                        $notification_message = "Your report #{$report_id} has been submitted successfully. Our team will review it shortly.";
                        $stmt = $conn->prepare("
                            INSERT INTO passenger_notifications (passenger_id, title, message, type, created_at)
                            VALUES (:passenger_id, 'Report Submitted', :message, 'success', NOW())
                        ");
                        $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
                        $stmt->bindParam(':message', $notification_message);
                        $stmt->execute();
                        
                        // Create admin notification - FIXED: removed related_report_id
                        $admin_message = "A new report (#{$report_id}) has been submitted by a passenger";
                        $stmt = $conn->prepare("
                            INSERT INTO admin_notifications (title, message, type, created_at)
                            VALUES ('New Report Submitted', :message, 'info', NOW())
                        ");
                        $stmt->bindParam(':message', $admin_message);
                        $stmt->execute();
                        
                        $success_message = "Report submitted successfully! Our admin team will review it within 24-48 hours.";
                        
                        // Clear form data
                        $_POST = [];
                        
                        // Refresh reports list
                        $stmt = $conn->prepare("
                            SELECT ur.*, 
                                   d.fname as reported_driver_fname,
                                   d.lname as reported_driver_lname,
                                   d.vehicle_plate as reported_vehicle_plate,
                                   a.fname as admin_fname,
                                   a.lname as admin_lname
                            FROM user_reports ur
                            LEFT JOIN drivers d ON ur.reported_user_id = d.driver_id AND ur.reported_user_type = 'driver'
                            LEFT JOIN admins a ON ur.resolved_by = a.admin_id
                            WHERE ur.reporter_id = :passenger_id 
                            AND ur.reporter_type = 'passenger'
                            ORDER BY ur.created_at DESC
                            LIMIT 20
                        ");
                        $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
                        $stmt->execute();
                        $user_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                    } else {
                        $error_message = "Failed to submit report. Please try again.";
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
    if (empty($fname) && empty($lname)) return 'US';
    $initials = '';
    if (!empty($fname)) $initials .= strtoupper(substr($fname, 0, 1));
    if (!empty($lname)) $initials .= strtoupper(substr($lname, 0, 1));
    return $initials ?: 'US';
}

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
    <title>GoRide - Report Driver</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
    <style>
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
        
        /* FIXED: Non-scrollable Sidebar Styles - Made consistent with homepage.php and Profile.php */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            height: 100vh;
            position: fixed;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            overflow: hidden; /* Prevents scrolling */
        }
        
        .sidebar-header {
            padding: 25px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            flex-shrink: 0; /* Prevent shrinking */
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
            flex-shrink: 0; /* Prevent shrinking */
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
        
        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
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
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden; /* Prevents scrolling */
        }
        
        .nav-main {
            flex: 1;
            overflow-y: auto; /* Allow scrolling only in nav area if needed */
            min-height: 0; /* Important for flex scrolling */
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
            flex-shrink: 0;
        }
        
        .sidebar-footer {
            padding: 20px;
            width: 100%;
            flex-shrink: 0; /* Prevent shrinking */
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: auto;
        }
        
        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            padding: 30px;
            transition: var(--transition);
            min-height: 100vh;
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
        
        /* Driver Selection */
        .driver-info-card {
            background-color: #f8f9fa;
            border-radius: var(--element-radius);
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary);
        }
        
        .driver-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .driver-avatar {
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
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                margin-left: -280px;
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
        }
        
        @media (min-width: 993px) {
            #sidebarToggle {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation - Made consistent with homepage.php and Profile.php -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <h2>GoRide</h2>
            <p>Passenger Dashboard</p>
        </div>
        
        <div class="user-info">
            <div class="user-avatar">
                <?php if (!empty($passenger_info['profile_image'])): ?>
                    <img src="<?php echo htmlspecialchars($passenger_info['profile_image']); ?>" alt="Profile Image" id="sidebar-avatar">
                <?php else: ?>
                    <span id="sidebar-initials"><?php echo getInitials($passenger_info['fname'], $passenger_info['lname']); ?></span>
                <?php endif; ?>
            </div>
            <h4><?php echo htmlspecialchars($passenger_info['fname'] . ' ' . $passenger_info['lname']); ?></h4>
            <p>"A journey is best measured in friends rather than miles"</p>
        </div>
        
        <div class="sidebar-nav">
            <div class="nav-main">
                <div class="nav-item">
                    <a href="../1homepage/homepage.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="Map.php" class="nav-link">
                        <i class="fas fa-map-marked-alt"></i> Map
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
                    <a href="Report.php" class="nav-link active">
                        <i class="fas fa-flag"></i> Report Driver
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
                <a href="Aboutus.php" class="nav-link">
                    <i class="fas fa-info-circle"></i> About Us
                </a>
            </div>
            <div class="nav-item">
                <a href="#" class="nav-link" data-bs-toggle="modal" data-bs-target="#logoutModal">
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
        <button id="sidebarToggle" class="btn">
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
                <a href="#myReports" class="view-all-btn">View All Reports</a>
            </div>
        </div>
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-flag"></i> Report a Driver</h1>
            <p>Help us maintain a safe and professional community by reporting any concerning behavior</p>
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
        
        <!-- Report Form -->
        <form method="POST" action="" enctype="multipart/form-data" id="reportForm">
            <div class="report-card">
                <!-- Section 1: Driver Information -->
                <div class="report-section">
                    <h3><i class="fas fa-user"></i> 1. Select Driver to Report</h3>
                    
                    <div class="form-group">
                        <label class="form-label required">Driver</label>
                        <select class="form-control" name="reported_driver_id" id="driverSelect" required>
                            <option value="">-- Select a driver --</option>
                            <?php foreach ($drivers as $driver): ?>
                                <option value="<?php echo $driver['driver_id']; ?>" <?php echo isset($_POST['reported_driver_id']) && $_POST['reported_driver_id'] == $driver['driver_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname'] . ' - ' . $driver['vehicle_type'] . ' (' . $driver['vehicle_plate'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Selected Driver Info -->
                    <div id="driverInfoContainer" style="display: none;">
                        <div class="driver-info-card">
                            <div class="driver-header">
                                <div class="driver-avatar" id="selectedDriverAvatar">
                                    <span>D</span>
                                </div>
                                <div class="driver-details">
                                    <h4 id="selectedDriverName">Driver Name</h4>
                                    <p id="selectedDriverDetails">Vehicle Type • Rating: 5.0</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Rides -->
                    <?php if (!empty($recent_rides)): ?>
                        <div class="recent-rides">
                            <h5 class="mb-3">Recent Drivers:</h5>
                            <div id="recentRidesList">
                                <?php foreach ($recent_rides as $ride): ?>
                                    <div class="recent-ride-item" data-driver-id="<?php echo $ride['driver_id']; ?>">
                                        <h6><?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?></h6>
                                        <p>
                                            <?php echo htmlspecialchars($ride['vehicle_type'] . ' (' . $ride['vehicle_plate'] . ')'); ?> • 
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
                    <h3><i class="fas fa-exclamation-circle"></i> 2. Select Report Type</h3>
                    
                    <div class="report-types-grid">
                        <?php
                        $report_types = [
                            'inappropriate_behavior' => ['icon' => 'fas fa-user-slash', 'title' => 'Inappropriate Behavior', 'desc' => 'Harassment, discrimination, or offensive conduct'],
                            'safety_concern' => ['icon' => 'fas fa-exclamation-triangle', 'title' => 'Safety Concern', 'desc' => 'Reckless driving or unsafe vehicle condition'],
                            'fraud' => ['icon' => 'fas fa-money-bill-wave', 'title' => 'Fraud', 'desc' => 'Overcharging or payment issues'],
                            'poor_service' => ['icon' => 'fas fa-thumbs-down', 'title' => 'Poor Service', 'desc' => 'Rude behavior or unprofessionalism'],
                            'vehicle_issue' => ['icon' => 'fas fa-car-crash', 'title' => 'Vehicle Issue', 'desc' => 'Damaged or unsuitable vehicle'],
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
                    <h3><i class="fas fa-file-alt"></i> 3. Provide Details</h3>
                    
                    <div class="form-group">
                        <label class="form-label required">Report Title</label>
                        <input type="text" class="form-control" name="report_title" placeholder="Brief summary of the issue" value="<?php echo isset($_POST['report_title']) ? htmlspecialchars($_POST['report_title']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Detailed Description</label>
                        <textarea class="form-control" name="report_description" placeholder="Please provide as much detail as possible about the incident" required><?php echo isset($_POST['report_description']) ? htmlspecialchars($_POST['report_description']) : ''; ?></textarea>
                        <small class="text-muted">Minimum 20 characters. Be specific and factual.</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Attach Evidence (Optional)</label>
                        <div class="file-upload-area" id="fileUploadArea">
                            <div class="file-upload-icon">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </div>
                            <h5>Upload Evidence</h5>
                            <p>Upload photos, screenshots, or documents that support your report</p>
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
                    <h3><i class="fas fa-paper-plane"></i> 4. Submit Report</h3>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Important:</strong> Please ensure all information is accurate and truthful. False reports may result in account suspension.
                    </div>
                    
                    <div class="d-flex gap-3">
                        <button type="submit" name="submit_report" class="btn btn-danger">
                            <i class="fas fa-paper-plane me-2"></i> Submit Report
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetForm">
                            <i class="fas fa-redo me-2"></i> Reset Form
                        </button>
                    </div>
                </div>
            </div>
        </form>
        
        <!-- My Reports Section -->
        <div class="my-reports-container" id="myReports">
            <div class="reports-header">
                <h3><i class="fas fa-history"></i> My Reports</h3>
                <span class="badge bg-primary"><?php echo count($user_reports); ?> reports</span>
            </div>
            
            <?php if (count($user_reports) > 0): ?>
                <div class="table-responsive">
                    <table class="reports-table">
                        <thead>
                            <tr>
                                <th>Report ID</th>
                                <th>Driver</th>
                                <th>Type</th>
                                <th>Title</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($user_reports as $report): ?>
                            <tr>
                                <td>
                                    <span class="report-id">#<?php echo $report['report_id']; ?></span>
                                </td>
                                <td>
                                    <?php 
                                    if ($report['reported_driver_fname'] || $report['reported_driver_lname']) {
                                        echo htmlspecialchars($report['reported_driver_fname'] . ' ' . $report['reported_driver_lname']);
                                        if ($report['reported_vehicle_plate']) {
                                            echo '<br><small class="text-muted">' . htmlspecialchars($report['reported_vehicle_plate']) . '</small>';
                                        }
                                    } else {
                                        echo 'Unknown Driver';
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
                                            <i class="fas fa-eye"></i> View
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
                    <h3>No Reports Yet</h3>
                    <p>You haven't submitted any reports yet. Use the form above to submit your first report.</p>
                </div>
            <?php endif; ?>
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

    <!-- Logout Modal -->
    <div class="modal fade" id="logoutModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Logout</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to logout?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <a href="../logout.php" class="btn btn-danger">Logout</a>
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
            
            // Driver data for JavaScript
            const drivers = <?php echo json_encode($drivers); ?>;
            
            // Update driver info when selected
            $('#driverSelect').on('change', function() {
                const driverId = $(this).val();
                if (driverId) {
                    const driver = drivers.find(d => d.driver_id == driverId);
                    if (driver) {
                        $('#driverInfoContainer').show();
                        $('#selectedDriverName').text(driver.fname + ' ' + driver.lname);
                        $('#selectedDriverDetails').text(driver.vehicle_type + ' (' + driver.vehicle_plate + ') • Rating: ' + (driver.rating ? driver.rating.toFixed(1) : 'N/A'));
                        
                        // Update avatar initials
                        const initials = getInitials(driver.fname, driver.lname);
                        $('#selectedDriverAvatar').html('<span>' + initials + '</span>');
                    }
                } else {
                    $('#driverInfoContainer').hide();
                }
            });
            
            // Trigger change event if driver is already selected
            <?php if (isset($_POST['reported_driver_id'])): ?>
                $('#driverSelect').trigger('change');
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
            
            // Recent ride selection
            $('.recent-ride-item').on('click', function() {
                $('.recent-ride-item').removeClass('selected');
                $(this).addClass('selected');
                
                const driverId = $(this).data('driver-id');
                $('#driverSelect').val(driverId).trigger('change');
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
            
            // Form validation
            $('#reportForm').on('submit', function(e) {
                const driverId = $('#driverSelect').val();
                const reportType = $('input[name="report_type"]:checked').val();
                const title = $('input[name="report_title"]').val();
                const description = $('textarea[name="report_description"]').val();
                
                if (!driverId || !reportType || !title || !description) {
                    e.preventDefault();
                    alert('Please complete all required fields before submitting.');
                    return false;
                }
                
                if (description.length < 20) {
                    e.preventDefault();
                    alert('Please provide a more detailed description (minimum 20 characters).');
                    return false;
                }
                
                return true;
            });
            
            // Reset form
            $('#resetForm').on('click', function() {
                if (confirm('Are you sure you want to reset the form?')) {
                    $('#reportForm')[0].reset();
                    $('.report-type-item').removeClass('selected');
                    $('.recent-ride-item').removeClass('selected');
                    $('#driverInfoContainer').hide();
                    $('#filePreview').hide();
                    $('#fileUploadArea').show();
                }
            });
            
            // Helper function to get initials
            function getInitials(fname, lname) {
                let initials = '';
                if (fname) initials += fname.charAt(0).toUpperCase();
                if (lname) initials += lname.charAt(0).toUpperCase();
                return initials || 'D';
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

        // View Report Details
        function viewReportDetails(reportId) {
            const modal = document.getElementById('reportModal');
            const modalBody = document.getElementById('modalBody');
            
            modalBody.innerHTML = '<div class="loading"><i class="fas fa-spinner fa-spin"></i> Loading report details...</div>';
            modal.style.display = 'block';
            
            fetch('passenger_report_ajax.php?action=get_report_details&report_id=' + reportId)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        modalBody.innerHTML = `<div class="alert alert-danger">Error: ${data.error}</div>`;
                        return;
                    }
                    
                    displayReportDetails(data);
                })
                .catch(error => {
                    console.error('Error:', error);
                    modalBody.innerHTML = '<div class="alert alert-danger">Error loading report details</div>';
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
                        <h4><i class="fas fa-user"></i> Reported Driver Information</h4>
                        <div class="detail-item">
                            <span class="detail-label">Name:</span>
                            <span class="detail-value">${data.reported_driver_name || 'Unknown Driver'}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Vehicle:</span>
                            <span class="detail-value">${data.reported_driver_vehicle || 'N/A'}</span>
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
                        ${data.resolved_at ? `
                        <div class="detail-item">
                            <span class="detail-label">Resolved:</span>
                            <span class="detail-value">${formatDate(data.resolved_at)}</span>
                        </div>
                        ` : ''}
                    </div>
                </div>
                
                <div class="report-description">
                    <h4>Report Description</h4>
                    <p>${data.report_description || 'No description provided.'}</p>
                </div>
                
                ${data.evidence_image ? `
                <div class="detail-card">
                    <h4><i class="fas fa-file-image"></i> Evidence</h4>
                    <img src="../${data.evidence_image}" alt="Evidence" class="evidence-image" onclick="window.open('../${data.evidence_image}', '_blank')" style="cursor: pointer;">
                </div>
                ` : ''}
                
                ${data.admin_response ? `
                <div class="admin-response">
                    <h4><i class="fas fa-comment-dots"></i> Admin Response</h4>
                    <p>${data.admin_response}</p>
                    ${data.resolved_at ? `<p><small><strong>Response Date:</strong> ${formatDate(data.resolved_at)} ${data.admin_fname ? `by ${data.admin_fname} ${data.admin_lname}` : ''}</small></p>` : ''}
                </div>
                ` : ''}
                
                ${data.actions && data.actions.length > 0 ? `
                <div class="report-description">
                    <h4>Status History</h4>
                    ${data.actions.map(action => `
                        <div style="margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px solid #eee;">
                            <strong>${action.action_type ? action.action_type.charAt(0).toUpperCase() + action.action_type.slice(1).replace('_', ' ') : 'Action'}</strong>
                            ${action.action_details ? `<div style="font-size: 14px; color: #666;">${action.action_details}</div>` : ''}
                            <div style="font-size: 12px; color: #999;">${formatDate(action.created_at)}</div>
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
    </script>
</body>
</html>