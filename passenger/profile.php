<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'passenger') {
    header("Location: index.php");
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
$total_rides = 0;
$total_spent = 0;
$passenger_info = [];
$unread_notifications_count = 0;
$recent_notifications = [];

// File upload configuration
$upload_dir = 'uploads/';
$allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
$max_size = 2 * 1024 * 1024; // 2MB

// Create uploads directory if it doesn't exist
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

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
            header("Location: profile.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE passenger_notifications SET is_read = 1 WHERE id = :id AND passenger_id = :passenger_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: profile.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM passenger_notifications WHERE passenger_id = :passenger_id");
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: profile.php");
            exit();
        }
    }
    
    // Calculate total rides and total spent for passenger
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total_rides, COALESCE(SUM(fare_amount), 0) as total_spent
        FROM ride_bookings 
        WHERE passenger_id = :passenger_id AND booking_status = 'completed'
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $ride_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_rides = $ride_stats['total_rides'];
    $total_spent = $ride_stats['total_spent'];
    
    // Process form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fname'])) {
        $fname = $_POST['fname'] ?? '';
        $lname = $_POST['lname'] ?? '';
        $email = $_POST['email'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $preferred_payment_method = $_POST['preferred_payment_method'] ?? '';
        $profile_image = $passenger_info['profile_image']; // Keep existing image by default
        
        // Validate required fields
        if (empty($fname) || empty($lname) || empty($email)) {
            $error_message = "Full name and email are required fields.";
        } else {
            try {
                // Handle profile image upload
                if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['profile_image'];
                    $file_name = $file['name'];
                    $file_tmp = $file['tmp_name'];
                    $file_size = $file['size'];
                    $file_error = $file['error'];
                    
                    // Get file extension
                    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                    
                    // Validate file type
                    if (!in_array($file_ext, $allowed_types)) {
                        $error_message = "Only JPG, JPEG, PNG, and GIF files are allowed.";
                    }
                    // Validate file size
                    elseif ($file_size > $max_size) {
                        $error_message = "File size must be less than 2MB.";
                    }
                    // Upload file
                    else {
                        // Generate unique filename
                        $new_filename = uniqid('profile_', true) . '.' . $file_ext;
                        $destination = $upload_dir . $new_filename;
                        
                        if (move_uploaded_file($file_tmp, $destination)) {
                            // Delete old profile image if it exists
                            if (!empty($passenger_info['profile_image']) && file_exists($passenger_info['profile_image'])) {
                                unlink($passenger_info['profile_image']);
                            }
                            
                            $profile_image = $destination;
                            $success_message = "Profile image updated successfully! ";
                        } else {
                            $error_message = "Failed to upload profile image.";
                        }
                    }
                }
                
                // Only proceed with database update if no errors from file upload
                if (empty($error_message)) {
                    // Update passenger information
                    $stmt = $conn->prepare("UPDATE passengers SET fname = :fname, lname = :lname, email = :email, phone = :phone, preferred_payment_method = :preferred_payment_method, profile_image = :profile_image WHERE passenger_id = :passenger_id");
                    $stmt->bindParam(':fname', $fname);
                    $stmt->bindParam(':lname', $lname);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':preferred_payment_method', $preferred_payment_method);
                    $stmt->bindParam(':profile_image', $profile_image);
                    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
                    
                    if ($stmt->execute()) {
                        // Update passenger data in local variable
                        $passenger_info['fname'] = $fname;
                        $passenger_info['lname'] = $lname;
                        $passenger_info['email'] = $email;
                        $passenger_info['phone'] = $phone;
                        $passenger_info['preferred_payment_method'] = $preferred_payment_method;
                        $passenger_info['profile_image'] = $profile_image;
                        
                        $success_message .= "Profile updated successfully!";
                    } else {
                        $error_message = "Failed to update profile. Please try again.";
                    }
                }
                
            } catch (PDOException $e) {
                $error_message = "Error updating profile: " . $e->getMessage();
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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Profile</title>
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
            --dark: #2c3e50;
            --light: #f8f9fa;
            --gray: #dfe6e9;
            --text-dark: #2d3436;
            --text-light: #636e72;
            --sidebar-width: 280px;
            --card-radius: 16px;
            --element-radius: 12px;
            --transition: all 0.3s ease;
            
            /* Dark mode variables */
            --bg-dark: #0f1419;
            --bg-card-dark: #1e2328;
            --bg-sidebar-dark: #151a21;
            --text-dark-mode: #e4e6ea;
            --text-muted-dark: #a0a4a8;
            --border-dark: #2a2f35;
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
        
        /* Dark Mode Styles */
        body.dark-mode {
            background-color: var(--bg-dark);
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .main-content {
            background-color: var(--bg-dark);
        }
        
        body.dark-mode .profile-card {
            background: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .form-control {
            background-color: var(--bg-dark);
            border-color: var(--border-dark);
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .form-control:focus {
            background-color: var(--bg-dark);
            border-color: var(--primary);
            color: var(--text-dark-mode);
            box-shadow: 0 0 0 3px rgba(66, 133, 244, 0.2);
        }
        
        body.dark-mode .text-muted {
            color: var(--text-muted-dark) !important;
        }
        
        body.dark-mode .alert-success {
            background-color: #0d3b1e;
            color: #4ade80;
            border: 1px solid #14532d;
        }
        
        body.dark-mode .alert-danger {
            background-color: #431318;
            color: #f87171;
            border: 1px solid #7f1d1d;
        }
        
        body.dark-mode .btn-cancel {
            background-color: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .btn-cancel:hover {
            background-color: var(--border-dark);
        }
        
        body.dark-mode .modal-content {
            background-color: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .modal-header {
            border-bottom-color: var(--border-dark);
        }
        
        body.dark-mode .modal-footer {
            border-top-color: var(--border-dark);
        }
        
        body.dark-mode .sidebar {
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
        }
        
        body.dark-mode .form-label {
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .stat-box {
            background: var(--bg-dark);
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .stat-box p {
            color: var(--text-muted-dark);
        }
        
        body.dark-mode .profile-info p {
            color: var(--text-muted-dark);
        }
        
        body.dark-mode .upload-help {
            color: var(--text-muted-dark);
        }
        
        /* Notification Button Styles (Added from report.php) */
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
        
        /* Notification Panel Styles (Added from report.php) */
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
        
        /* Dark mode styles for notifications */
        body.dark-mode .notification-btn {
            background: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .notification-badge {
            background: #dc3545;
            color: white;
        }
        
        body.dark-mode .notification-panel {
            background: var(--bg-card-dark);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .notification-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        
        body.dark-mode .notification-item {
            border-bottom-color: var(--border-dark);
        }
        
        body.dark-mode .notification-item:hover {
            background: var(--bg-dark);
        }
        
        body.dark-mode .notification-item.unread {
            background: rgba(59, 130, 246, 0.1);
        }
        
        body.dark-mode .notification-title {
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .notification-message {
            color: var(--text-muted-dark);
        }
        
        body.dark-mode .notification-time {
            color: var(--text-muted-dark);
        }
        
        body.dark-mode .notification-footer {
            border-top-color: var(--border-dark);
        }
        
        /* FIXED: Non-scrollable Sidebar Styles - Made consistent with dashboard.php */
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
        }
        
        .welcome-badge i {
            margin-right: 6px;
        }
        
        /* Profile Styles */
        .profile-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
        }
        
        .profile-card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .profile-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2.5rem;
            font-weight: bold;
            margin-right: 20px;
            box-shadow: 0 4px 10px rgba(66, 133, 244, 0.3);
            overflow: hidden;
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-info h2 {
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .profile-info p {
            color: var(--text-light);
            margin-bottom: 10px;
        }
        
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-box {
            background: var(--light);
            padding: 15px;
            border-radius: var(--element-radius);
            text-align: center;
            transition: var(--transition);
        }
        
        .stat-box:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-box h3 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--primary);
        }
        
        .stat-box p {
            color: var(--text-light);
            margin: 0;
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
        
        .history-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            background: white;
            border-radius: var(--element-radius);
            margin-bottom: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            transition: var(--transition);
        }
        
        .history-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .history-item:last-child {
            margin-bottom: 0;
        }
        
        .ride-details h5 {
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .ride-details p {
            color: var(--text-light);
            margin: 0;
            font-size: 0.9rem;
        }
        
        /* Alert Styles */
        .alert {
            border-radius: var(--element-radius);
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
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
        
        /* Avatar Upload Styles */
        .avatar-upload {
            position: relative;
            display: inline-block;
        }
        
        .avatar-edit {
            position: absolute;
            right: 5px;
            bottom: 5px;
            z-index: 1;
        }
        
        .avatar-edit input {
            display: none;
        }
        
        .avatar-edit label {
            display: inline-block;
            width: 34px;
            height: 34px;
            margin-bottom: 0;
            border-radius: 50%;
            background: var(--primary);
            border: 2px solid white;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
            cursor: pointer;
            font-weight: normal;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .avatar-edit label:hover {
            background: var(--primary-dark);
            transform: scale(1.1);
        }
        
        .upload-help {
            font-size: 0.8rem;
            color: var(--text-light);
            margin-top: 5px;
            text-align: center;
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
            
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-avatar {
                margin-right: 0;
                margin-bottom: 15px;
            }
            
            .profile-stats {
                grid-template-columns: 1fr;
            }
            
            /* Notification panel responsive */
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
        }
        
        @media (min-width: 993px) {
            #sidebarToggle {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Navigation - Made consistent with dashboard.php -->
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
                    <a href="../passenger/dashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="map.php" class="nav-link">
                        <i class="fas fa-map-marked-alt"></i> Map
                    </a>
                </div>
                <div class="nav-item">
                    <a href="history.php" class="nav-link">
                        <i class="fas fa-history"></i> History
                    </a>
                </div>
                <div class="nav-item">
                    <a href="profile.php" class="nav-link active">
                        <i class="fas fa-user"></i> Profile
                    </a>
                </div>
                <div class="nav-item">
                    <a href="report.php" class="nav-link">
                        <i class="fas fa-flag"></i> Report Driver
                    </a>
                </div>
            </div>
            
            <div class="sidebar-divider"></div>
            
            <div class="nav-item">
                <a href="settings.php" class="nav-link">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </div>
            <div class="nav-item">
                <a href="about.php" class="nav-link">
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
        
        <!-- Notification Button (Added from report.php) -->
        <div class="notification-btn" id="notificationBtn">
            <i class="fas fa-bell"></i>
            <?php if ($unread_notifications_count > 0): ?>
                <div class="notification-badge"><?php echo $unread_notifications_count; ?></div>
            <?php endif; ?>
        </div>
        
        <!-- Notification Panel (Added from report.php) -->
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
                <a href="#" class="view-all-btn" onclick="return false;">View All Notifications</a>
            </div>
        </div>
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1>My Profile</h1>
            <p>Manage your account information and preferences</p>
            <div class="welcome-badge">
                <i class="fas fa-user-check"></i> Member since <?php echo date('F Y', strtotime($passenger_info['created_at'])); ?>
            </div>
        </div>
        
        <!-- Updated Profile Form Section -->
        <div class="profile-card">
            <div class="profile-header">
                <div class="avatar-upload">
                    <div class="profile-avatar">
                        <?php if (!empty($passenger_info['profile_image'])): ?>
                            <img src="<?php echo htmlspecialchars($passenger_info['profile_image']); ?>" alt="Profile Image" id="profile-avatar-img">
                        <?php else: ?>
                            <span id="profile-initials"><?php echo getInitials($passenger_info['fname'], $passenger_info['lname']); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="avatar-edit">
                        <input type="file" id="imageUpload" name="profile_image" accept=".jpg,.jpeg,.png,.gif">
                        <label for="imageUpload" title="Upload new profile image">
                            <i class="fas fa-camera"></i>
                        </label>
                    </div>
                </div>
                <div class="profile-info">
                    <h2><?php echo htmlspecialchars($passenger_info['fname'] . ' ' . $passenger_info['lname']); ?></h2>
                    <p><i class="fas fa-envelope me-2"></i> <?php echo htmlspecialchars($passenger_info['email']); ?></p>
                    <p><i class="fas fa-phone me-2"></i> <?php echo !empty($passenger_info['phone']) ? htmlspecialchars($passenger_info['phone']) : 'Not provided'; ?></p>
                    <p><i class="fas fa-wallet me-2"></i> Preferred Payment: <?php echo ucfirst(str_replace('_', ' ', $passenger_info['preferred_payment_method'])); ?></p>
                </div>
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
            
            <div class="profile-stats">
                <div class="stat-box">
                    <h3><?php echo $total_rides; ?></h3>
                    <p>Total Rides</p>
                </div>
                <div class="stat-box">
                    <h3><?php echo $total_rides * 5; ?> km</h3>
                    <p>Distance Traveled</p>
                </div>
                <div class="stat-box">
                    <h3>₱<?php echo number_format($total_spent, 2); ?></h3>
                    <p>Total Spent</p>
                </div>
            </div>
            
            <form method="POST" action="" enctype="multipart/form-data" id="profileForm">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">First Name</label>
                            <input type="text" class="form-control" name="fname" value="<?php echo htmlspecialchars($passenger_info['fname']); ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Last Name</label>
                            <input type="text" class="form-control" name="lname" value="<?php echo htmlspecialchars($passenger_info['lname']); ?>" required>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($passenger_info['email']); ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Phone Number</label>
                    <input type="tel" class="form-control" name="phone" value="<?php echo !empty($passenger_info['phone']) ? htmlspecialchars($passenger_info['phone']) : ''; ?>" placeholder="Add your phone number">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Preferred Payment Method</label>
                    <select class="form-control" name="preferred_payment_method">
                        <option value="cash" <?php echo ($passenger_info['preferred_payment_method'] == 'cash') ? 'selected' : ''; ?>>Cash</option>
                        <option value="credit_card" <?php echo ($passenger_info['preferred_payment_method'] == 'credit_card') ? 'selected' : ''; ?>>Credit Card</option>
                        <option value="e_wallet" <?php echo ($passenger_info['preferred_payment_method'] == 'e_wallet') ? 'selected' : ''; ?>>E-Wallet</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Profile Image</label>
                    <input type="file" class="form-control" name="profile_image" id="formFileInput" accept=".jpg,.jpeg,.png,.gif">
                    <div class="upload-help">Max file size: 2MB. Allowed formats: JPG, JPEG, PNG, GIF</div>
                </div>
                
                <button type="submit" class="btn btn-logout">Save Changes</button>
            </form>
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
            
            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);
            
            // Sync both file inputs
            $('#imageUpload, #formFileInput').on('change', function(e) {
                var file = e.target.files[0];
                if (file) {
                    // Update the other file input
                    if (this.id === 'imageUpload') {
                        $('#formFileInput')[0].files = e.target.files;
                    } else {
                        $('#imageUpload')[0].files = e.target.files;
                    }
                    
                    // Preview image
                    var reader = new FileReader();
                    reader.onload = function(e) {
                        // Update profile avatar
                        if ($('#profile-avatar-img').length) {
                            $('#profile-avatar-img').attr('src', e.target.result);
                        } else {
                            $('#profile-initials').hide();
                            $('.profile-avatar').append('<img src="' + e.target.result + '" alt="Profile Image" id="profile-avatar-img">');
                        }
                        
                        // Update sidebar avatar
                        if ($('#sidebar-avatar').length) {
                            $('#sidebar-avatar').attr('src', e.target.result);
                        } else {
                            $('#sidebar-initials').hide();
                            $('.user-avatar').append('<img src="' + e.target.result + '" alt="Profile Image" id="sidebar-avatar">');
                        }
                    }
                    reader.readAsDataURL(file);
                }
            });
            
            // Auto-submit form when image is selected via camera icon (optional)
            $('#imageUpload').on('change', function() {
                if (this.files.length > 0) {
                    // You can auto-submit the form here if desired
                    // $('#profileForm').submit();
                }
            });
            
            // Dark Mode Functionality
            const body = $('body');
            
            // Check for saved dark mode preference
            const isDarkMode = localStorage.getItem('darkMode') === 'true';
            
            // Apply dark mode if previously enabled
            if (isDarkMode) {
                body.addClass('dark-mode');
            }
        });
        
        // Notification Panel Toggle (Added from report.php)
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
    </script>
</body>
</html>