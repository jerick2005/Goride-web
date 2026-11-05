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
$passenger_info = [];
$unread_notifications_count = 0;
$recent_notifications = [];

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
            header("Location: settings.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE passenger_notifications SET is_read = 1 WHERE id = :id AND passenger_id = :passenger_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: settings.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM passenger_notifications WHERE passenger_id = :passenger_id");
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: settings.php");
            exit();
        }
    }
    
    // Process form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['current_password']) || isset($_POST['notifications']))) {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $notifications = $_POST['notifications'] ?? '1';
        $promotional_emails = $_POST['promotional_emails'] ?? '0';
        $sms_alerts = $_POST['sms_alerts'] ?? '0';
        $dark_mode = $_POST['dark_mode'] ?? '0';
        
        // Handle password change if provided
        if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $error_message = "All password fields are required to change password.";
            } elseif ($new_password !== $confirm_password) {
                $error_message = "New password and confirmation password do not match.";
            } elseif (strlen($new_password) < 6) {
                $error_message = "New password must be at least 6 characters long.";
            } else {
                // Verify current password using password_verify for hashed passwords
                // First, check if password is hashed in database
                if (password_verify($current_password, $passenger_info['password'])) {
                    // Password is hashed, use proper password verification
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE passengers SET password = :password WHERE passenger_id = :passenger_id");
                    $stmt->bindParam(':password', $hashed_password);
                    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
                    
                    if ($stmt->execute()) {
                        $success_message = "Password updated successfully!";
                        // Clear password fields after successful update
                        $current_password = $new_password = $confirm_password = '';
                        
                        // Update the passenger_info array with new password to maintain session
                        $passenger_info['password'] = $hashed_password;
                    } else {
                        $error_message = "Failed to update password. Please try again.";
                    }
                } elseif ($current_password === $passenger_info['password']) {
                    // Password is in plain text (legacy support), update to hashed
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE passengers SET password = :password WHERE passenger_id = :passenger_id");
                    $stmt->bindParam(':password', $hashed_password);
                    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
                    
                    if ($stmt->execute()) {
                        $success_message = "Password updated successfully! Your password has been securely hashed.";
                        // Clear password fields after successful update
                        $current_password = $new_password = $confirm_password = '';
                        
                        // Update the passenger_info array with new password to maintain session
                        $passenger_info['password'] = $hashed_password;
                    } else {
                        $error_message = "Failed to update password. Please try again.";
                    }
                } else {
                    $error_message = "Current password is incorrect.";
                }
            }
        }
        
        // Update dark mode preference
        if (empty($error_message)) {
            // Store dark mode preference in database (you'll need to add this column to your passengers table)
            /*
            $stmt = $conn->prepare("UPDATE passengers SET 
                dark_mode = :dark_mode
                WHERE passenger_id = :passenger_id");
            $stmt->bindParam(':dark_mode', $dark_mode);
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
            */
            
            if (empty($success_message)) {
                $success_message = "Settings updated successfully!";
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
    <title>GoRide - Settings</title>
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
        
        body.dark-mode .settings-card {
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
        
        body.dark-mode .form-control:read-only {
            background-color: var(--bg-card-dark);
        }
        
        body.dark-mode .text-muted {
            color: var(--text-muted-dark) !important;
        }
        
        body.dark-mode .toggle-label:hover {
            background-color: var(--bg-dark);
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
        
        body.dark-mode .btn-outline-danger {
            border-color: #dc3545;
            color: #dc3545;
        }
        
        body.dark-mode .btn-outline-danger:hover {
            background-color: #dc3545;
            color: white;
        }
        
        body.dark-mode .btn-outline-warning {
            border-color: #ffc107;
            color: #ffc107;
        }
        
        body.dark-mode .btn-outline-warning:hover {
            background-color: #ffc107;
            color: var(--bg-dark);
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
        
        /* FIXED: Non-scrollable Sidebar Styles - Made consistent with other pages */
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
        
        /* Settings Styles */
        .settings-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
        }
        
        .settings-card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .settings-section {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--gray);
        }
        
        body.dark-mode .settings-section {
            border-bottom-color: var(--border-dark);
        }
        
        .settings-section:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .settings-section h3 {
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--dark);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }
        
        body.dark-mode .settings-section h3 {
            color: var(--text-dark-mode);
        }
        
        .settings-section h3 i {
            margin-right: 10px;
            color: var(--primary);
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
        
        body.dark-mode .form-label {
            color: var(--text-dark-mode);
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
        
        /* Toggle Switch */
        .toggle-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
            padding: 10px;
            border-radius: var(--element-radius);
            transition: var(--transition);
        }
        
        .toggle-label:hover {
            background-color: #f8f9fa;
        }
        
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        
        .slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .slider {
            background-color: var(--primary);
        }
        
        input:checked + .slider:before {
            transform: translateX(30px);
        }
        
        /* Dark Mode Toggle */
        .dark-mode-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
            padding: 15px;
            border-radius: var(--element-radius);
            background: linear-gradient(135deg, #2d3748 0%, #4a5568 100%);
            color: white;
            transition: var(--transition);
        }
        
        .dark-mode-toggle:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .dark-mode-info {
            display: flex;
            align-items: center;
        }
        
        .dark-mode-icon {
            font-size: 1.5rem;
            margin-right: 12px;
            color: var(--secondary);
        }
        
        .dark-mode-text h4 {
            margin: 0;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .dark-mode-text p {
            margin: 0;
            font-size: 0.9rem;
            opacity: 0.9;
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
    <!-- Sidebar Navigation - Made consistent with other pages -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <h2>GoRide</h2>
            <p>Passenger Dashboard</p>
        </div>
        
        <div class="user-info">
            <div class="user-avatar">
                <?php if (!empty($passenger_info['profile_image'])): ?>
                    <img src="<?php echo htmlspecialchars($passenger_info['profile_image']); ?>" alt="Profile Image">
                <?php else: ?>
                    <span><?php echo getInitials($passenger_info['fname'], $passenger_info['lname']); ?></span>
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
                    <a href="profile.php" class="nav-link">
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
                <a href="settings.php" class="nav-link active">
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
            <h1>Settings</h1>
            <p>Customize your GoRide experience and preferences</p>
            <div class="welcome-badge">
                <i class="fas fa-shield-alt"></i> Your privacy is protected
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
        
        <form method="POST" action="">
            <div class="settings-card">
                <div class="settings-section">
                    <h3><i class="fas fa-user-cog"></i> Account Settings</h3>
                    
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($passenger_info['email']); ?>" readonly>
                        <small class="text-muted">Contact support to change your email address</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" class="form-control" value="<?php echo !empty($passenger_info['phone']) ? htmlspecialchars($passenger_info['phone']) : 'Not provided'; ?>" readonly>
                        <small class="text-muted">Update your phone number in your profile</small>
                    </div>
                </div>
                
                <div class="settings-section">
                    <h3><i class="fas fa-lock"></i> Change Password</h3>
                    
                    <div class="form-group">
                        <label class="form-label">Current Password</label>
                        <input type="password" class="form-control" name="current_password" placeholder="Enter current password" value="<?php echo isset($_POST['current_password']) ? htmlspecialchars($_POST['current_password']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">New Password</label>
                        <input type="password" class="form-control" name="new_password" placeholder="Enter new password (min. 6 characters)" value="<?php echo isset($_POST['new_password']) ? htmlspecialchars($_POST['new_password']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" class="form-control" name="confirm_password" placeholder="Confirm new password" value="<?php echo isset($_POST['confirm_password']) ? htmlspecialchars($_POST['confirm_password']) : ''; ?>">
                    </div>
                </div>
                
                <div class="settings-section">
                    <h3><i class="fas fa-bell"></i> Notification Preferences</h3>
                    
                    <div class="toggle-label">
                        <span>Ride Notifications</span>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notifications" value="1" <?php echo (isset($_POST['notifications']) && $_POST['notifications'] == '1') || !isset($_POST['notifications']) ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    
                    <div class="toggle-label">
                        <span>Promotional Emails</span>
                        <label class="toggle-switch">
                            <input type="checkbox" name="promotional_emails" value="1" <?php echo isset($_POST['promotional_emails']) && $_POST['promotional_emails'] == '1' ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    
                    <div class="toggle-label">
                        <span>SMS Alerts</span>
                        <label class="toggle-switch">
                            <input type="checkbox" name="sms_alerts" value="1" <?php echo isset($_POST['sms_alerts']) && $_POST['sms_alerts'] == '1' ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
                
                <div class="settings-section">
                    <h3><i class="fas fa-palette"></i> Appearance</h3>
                    
                    <div class="dark-mode-toggle">
                        <div class="dark-mode-info">
                            <div class="dark-mode-icon">
                                <i class="fas fa-moon"></i>
                            </div>
                            <div class="dark-mode-text">
                                <h4>Dark Mode</h4>
                                <p>Switch between light and dark themes</p>
                            </div>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="dark_mode" value="1" id="darkModeToggle" <?php echo isset($_POST['dark_mode']) && $_POST['dark_mode'] == '1' ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>
                
                <div class="settings-section">
                    <h3><i class="fas fa-shield-alt"></i> Privacy & Security</h3>
                    
                    <div class="toggle-label">
                        <span>Share Ride History for Research</span>
                        <label class="toggle-switch">
                            <input type="checkbox" name="share_data" value="1" <?php echo isset($_POST['share_data']) && $_POST['share_data'] == '1' ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    
                    <div class="toggle-label">
                        <span>Show Profile to Other Riders</span>
                        <label class="toggle-switch">
                            <input type="checkbox" name="show_profile" value="1" <?php echo (isset($_POST['show_profile']) && $_POST['show_profile'] == '1') || !isset($_POST['show_profile']) ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Auto-logout After Inactivity</label>
                        <select class="form-control" name="auto_logout">
                            <option value="15" <?php echo (isset($_POST['auto_logout']) && $_POST['auto_logout'] == '15') ? 'selected' : ''; ?>>15 minutes</option>
                            <option value="30" <?php echo (isset($_POST['auto_logout']) && $_POST['auto_logout'] == '30') || !isset($_POST['auto_logout']) ? 'selected' : ''; ?>>30 minutes</option>
                            <option value="60" <?php echo (isset($_POST['auto_logout']) && $_POST['auto_logout'] == '60') ? 'selected' : ''; ?>>1 hour</option>
                            <option value="120" <?php echo (isset($_POST['auto_logout']) && $_POST['auto_logout'] == '120') ? 'selected' : ''; ?>>2 hours</option>
                            <option value="0" <?php echo (isset($_POST['auto_logout']) && $_POST['auto_logout'] == '0') ? 'selected' : ''; ?>>Never</option>
                        </select>
                    </div>
                </div>
                
                <div class="settings-section">
                    <h3><i class="fas fa-language"></i> Language & Region</h3>
                    
                    <div class="form-group">
                        <label class="form-label">Language</label>
                        <select class="form-control" name="language">
                            <option value="en" <?php echo (isset($_POST['language']) && $_POST['language'] == 'en') || !isset($_POST['language']) ? 'selected' : ''; ?>>English</option>
                            <option value="es" <?php echo (isset($_POST['language']) && $_POST['language'] == 'es') ? 'selected' : ''; ?>>Spanish</option>
                            <option value="fr" <?php echo (isset($_POST['language']) && $_POST['language'] == 'fr') ? 'selected' : ''; ?>>French</option>
                            <option value="de" <?php echo (isset($_POST['language']) && $_POST['language'] == 'de') ? 'selected' : ''; ?>>German</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Currency</label>
                        <select class="form-control" name="currency">
                            <option value="USD" <?php echo (isset($_POST['currency']) && $_POST['currency'] == 'USD') ? 'selected' : ''; ?>>US Dollar ($)</option>
                            <option value="EUR" <?php echo (isset($_POST['currency']) && $_POST['currency'] == 'EUR') ? 'selected' : ''; ?>>Euro (€)</option>
                            <option value="PHP" <?php echo (isset($_POST['currency']) && $_POST['currency'] == 'PHP') || !isset($_POST['currency']) ? 'selected' : ''; ?>>Philippine Peso (₱)</option>
                            <option value="GBP" <?php echo (isset($_POST['currency']) && $_POST['currency'] == 'GBP') ? 'selected' : ''; ?>>British Pound (£)</option>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-logout">Save Settings</button>
            </div>
        </form>
        
        <!-- Danger Zone Card -->
        <div class="settings-card" style="border-left: 4px solid #dc3545;">
            <div class="settings-section">
                <h3><i class="fas fa-exclamation-triangle text-danger"></i> Danger Zone</h3>
                <p class="text-muted mb-4">These actions are irreversible. Please proceed with caution.</p>
                
                <div class="d-grid gap-2 d-md-flex justify-content-md-start">
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteAccountModal">
                        <i class="fas fa-trash me-2"></i> Delete Account
                    </button>
                    <button type="button" class="btn btn-outline-warning">
                        <i class="fas fa-file-export me-2"></i> Export Data
                    </button>
                </div>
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

    <!-- Delete Account Confirmation Modal -->
    <div class="modal fade" id="deleteAccountModal" tabindex="-1" aria-labelledby="deleteAccountModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-danger" id="deleteAccountModalLabel"><i class="fas fa-exclamation-triangle me-2"></i> Delete Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <h6 class="alert-heading">Warning: This action cannot be undone!</h6>
                        <p class="mb-0">This will permanently delete your account and all associated data including ride history, payment methods, and personal information.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Please type "DELETE" to confirm:</label>
                        <input type="text" class="form-control" placeholder="Type DELETE here" id="deleteConfirmation">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDelete" disabled>
                        <i class="fas fa-trash me-2"></i> Delete Account Permanently
                    </button>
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
            
            // Delete account confirmation
            $('#deleteConfirmation').on('input', function() {
                if ($(this).val().toUpperCase() === 'DELETE') {
                    $('#confirmDelete').prop('disabled', false);
                } else {
                    $('#confirmDelete').prop('disabled', true);
                }
            });
            
            $('#confirmDelete').on('click', function() {
                alert('Account deletion functionality would be implemented here. In a real application, this would permanently delete your account.');
                $('#deleteAccountModal').modal('hide');
            });
            
            // Dark Mode Toggle Functionality
            const darkModeToggle = $('#darkModeToggle');
            const body = $('body');
            
            // Check for saved dark mode preference
            const isDarkMode = localStorage.getItem('darkMode') === 'true';
            
            // Apply dark mode if previously enabled
            if (isDarkMode) {
                body.addClass('dark-mode');
                darkModeToggle.prop('checked', true);
            }
            
            // Toggle dark mode
            darkModeToggle.on('change', function() {
                if ($(this).is(':checked')) {
                    body.addClass('dark-mode');
                    localStorage.setItem('darkMode', 'true');
                } else {
                    body.removeClass('dark-mode');
                    localStorage.setItem('darkMode', 'false');
                }
            });
            
            // Apply dark mode to form if it was previously selected
            <?php if (isset($_POST['dark_mode']) && $_POST['dark_mode'] == '1'): ?>
                body.addClass('dark-mode');
            <?php endif; ?>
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