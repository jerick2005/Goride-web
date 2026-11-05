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
$unread_notifications_count = 0;
$recent_notifications = [];
$online_status = 0;

// Default settings for drivers
$driver_settings = [
    'notifications_enabled' => true,
    'email_notifications' => true,
    'sms_notifications' => false,
    'auto_accept_rides' => false,
    'show_traffic_info' => true,
    'privacy_mode' => false,
    'dark_mode' => false,
    'language' => 'en',
    'timezone' => 'UTC'
];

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
    
    // Create driver_preferences table if it doesn't exist
    $conn->exec("
        CREATE TABLE IF NOT EXISTS driver_preferences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            driver_id INT NOT NULL,
            preference_name VARCHAR(100) NOT NULL,
            preference_value VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_driver_preference (driver_id, preference_name),
            INDEX idx_driver_id (driver_id),
            FOREIGN KEY (driver_id) REFERENCES drivers(driver_id) ON DELETE CASCADE
        )
    ");
    
    // Get driver preferences from database
    $stmt = $conn->prepare("SELECT preference_name, preference_value FROM driver_preferences WHERE driver_id = :driver_id");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $db_preferences = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Override default settings with database values if they exist
    foreach ($driver_settings as $key => $value) {
        if (isset($db_preferences[$key])) {
            if (in_array($key, ['dark_mode', 'notifications_enabled', 'email_notifications', 'sms_notifications',
                'auto_accept_rides', 'show_traffic_info', 'privacy_mode'])) {
                $driver_settings[$key] = filter_var($db_preferences[$key], FILTER_VALIDATE_BOOLEAN);
            } else {
                $driver_settings[$key] = $db_preferences[$key];
            }
        }
    }
    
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
            header("Location: Settings.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE driver_notifications SET is_read = 1 WHERE id = :id AND driver_id = :driver_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Settings.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM driver_notifications WHERE driver_id = :driver_id");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: Settings.php");
            exit();
        }
    }
    
    // Process form submissions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['update_password'])) {
            // Update password
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $error_message = "Please fill in all password fields.";
            } elseif ($new_password !== $confirm_password) {
                $error_message = "New passwords do not match.";
            } else {
                // Verify current password
                if (password_verify($current_password, $driver['password'])) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("
                        UPDATE drivers 
                        SET password = :password, updated_at = NOW()
                        WHERE driver_id = :driver_id
                    ");
                    $stmt->bindParam(':password', $hashed_password);
                    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                    
                    if ($stmt->execute()) {
                        $success_message = "Password updated successfully!";
                        
                        // Create notification
                        $notification_message = "Your password has been updated successfully.";
                        $stmt = $conn->prepare("
                            INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                            VALUES (:driver_id, 'Password Updated', :message, 'success', NOW())
                        ");
                        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                        $stmt->bindParam(':message', $notification_message);
                        $stmt->execute();
                    } else {
                        $error_message = "Error updating password.";
                    }
                } else {
                    $error_message = "Current password is incorrect.";
                }
            }
        }
        
        if (isset($_POST['update_preferences'])) {
            // Update driver preferences
            $updated_count = 0;
            
            // Update boolean preferences
            $boolean_preferences = ['notifications_enabled', 'email_notifications', 'sms_notifications', 
                                   'auto_accept_rides', 'show_traffic_info', 'privacy_mode', 'dark_mode'];
            
            foreach ($boolean_preferences as $pref) {
                $value = isset($_POST[$pref]) ? '1' : '0';
                
                $stmt = $conn->prepare("
                    INSERT INTO driver_preferences (driver_id, preference_name, preference_value)
                    VALUES (:driver_id, :preference_name, :preference_value)
                    ON DUPLICATE KEY UPDATE 
                    preference_value = :preference_value,
                    updated_at = NOW()
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':preference_name', $pref);
                $stmt->bindParam(':preference_value', $value);
                
                if ($stmt->execute()) {
                    $driver_settings[$pref] = ($value === '1');
                    $updated_count++;
                }
            }
            
            // Update language preference
            if (isset($_POST['language'])) {
                $language = $_POST['language'];
                $stmt = $conn->prepare("
                    INSERT INTO driver_preferences (driver_id, preference_name, preference_value)
                    VALUES (:driver_id, 'language', :preference_value)
                    ON DUPLICATE KEY UPDATE 
                    preference_value = :preference_value,
                    updated_at = NOW()
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':preference_value', $language);
                
                if ($stmt->execute()) {
                    $driver_settings['language'] = $language;
                    $updated_count++;
                }
            }
            
            // Update timezone preference
            if (isset($_POST['timezone'])) {
                $timezone = $_POST['timezone'];
                $stmt = $conn->prepare("
                    INSERT INTO driver_preferences (driver_id, preference_name, preference_value)
                    VALUES (:driver_id, 'timezone', :preference_value)
                    ON DUPLICATE KEY UPDATE 
                    preference_value = :preference_value,
                    updated_at = NOW()
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':preference_value', $timezone);
                
                if ($stmt->execute()) {
                    $driver_settings['timezone'] = $timezone;
                    $updated_count++;
                }
            }
            
            if ($updated_count > 0) {
                $success_message = "Preferences updated successfully!";
                
                // Create notification
                $notification_message = "Your preferences have been updated successfully.";
                $stmt = $conn->prepare("
                    INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                    VALUES (:driver_id, 'Preferences Updated', :message, 'success', NOW())
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':message', $notification_message);
                $stmt->execute();
            }
        }
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error_message = $e->getMessage();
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
    <title>GoRide - Driver Settings</title>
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
        }
        
        /* Dark mode variables */
        body.dark-mode {
            --primary: #5e97f6;
            --primary-light: #8ab4f8;
            --primary-dark: #3b82f6;
            --secondary: #ff9f43;
            --secondary-light: #ffc791;
            --dark: #121826;
            --light: #1e293b;
            --gray: #334155;
            --text-dark: #e2e8f0;
            --text-light: #94a3b8;
            --sidebar-bg: #1e293b;
            --card-bg: #1e293b;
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
        
        body.dark-mode {
            background-color: #0f172a;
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
        
        body.dark-mode .sidebar {
            background: linear-gradient(180deg, var(--sidebar-bg) 0%, #121826 100%);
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
        
        body.dark-mode .notification-btn {
            background: var(--card-bg);
            color: var(--primary-light);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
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
        
        body.dark-mode .notification-panel {
            background: var(--card-bg);
            border-color: var(--gray);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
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
        
        body.dark-mode .notification-header {
            background: linear-gradient(135deg, var(--sidebar-bg) 0%, #121826 100%);
            border-color: var(--gray);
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
        
        body.dark-mode .notification-item {
            border-color: var(--gray);
        }
        
        .notification-item:hover {
            background: #f8fafc;
        }
        
        body.dark-mode .notification-item:hover {
            background: rgba(255, 255, 255, 0.05);
        }
        
        .notification-item.unread {
            background: rgba(59, 130, 246, 0.05);
        }
        
        body.dark-mode .notification-item.unread {
            background: rgba(59, 130, 246, 0.1);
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
        
        body.dark-mode .notification-icon.info { background: rgba(59, 130, 246, 0.25); }
        body.dark-mode .notification-icon.success { background: rgba(16, 185, 129, 0.25); }
        body.dark-mode .notification-icon.warning { background: rgba(245, 158, 11, 0.25); }
        body.dark-mode .notification-icon.danger { background: rgba(239, 68, 68, 0.25); }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 4px;
            font-size: 14px;
        }
        
        body.dark-mode .notification-title {
            color: var(--text-dark);
        }
        
        .notification-message {
            color: var(--text-light);
            font-size: 13px;
            line-height: 1.4;
        }
        
        .notification-time {
            font-size: 11px;
            color: var(--text-light);
            margin-top: 4px;
        }
        
        .notification-footer {
            padding: 15px 20px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
        }
        
        body.dark-mode .notification-footer {
            border-color: var(--gray);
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
            color: var(--text-light);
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
        
        body.dark-mode .page-header {
            background: linear-gradient(120deg, var(--sidebar-bg) 0%, #121826 100%);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.3);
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
        
        body.dark-mode .alert-success {
            background-color: rgba(21, 87, 36, 0.3);
            color: #d1e7dd;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        body.dark-mode .alert-danger {
            background-color: rgba(114, 28, 36, 0.3);
            color: #f8d7da;
        }
        
        /* Settings specific styles */
        .settings-section {
            margin-bottom: 30px;
        }
        
        .settings-section-title {
            font-size: 1.4rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--text-dark);
            padding-bottom: 10px;
            border-bottom: 2px solid var(--primary-light);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: 500;
            margin-bottom: 8px;
            color: var(--text-dark);
        }
        
        .form-control {
            border-radius: var(--element-radius);
            padding: 12px 15px;
            border: 1px solid #e2e8f0;
            transition: var(--transition);
            background: white;
            color: var(--text-dark);
        }
        
        body.dark-mode .form-control {
            background: var(--light);
            border-color: var(--gray);
            color: var(--text-dark);
        }
        
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(66, 133, 244, 0.15);
        }
        
        body.dark-mode .form-control:focus {
            box-shadow: 0 0 0 3px rgba(66, 133, 244, 0.3);
        }
        
        .settings-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
        }
        
        body.dark-mode .settings-card {
            background: var(--card-bg);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .settings-card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        body.dark-mode .settings-card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
        }
        
        /* Toggle Switch */
        .setting-toggle {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
            flex-shrink: 0;
        }
        
        .setting-toggle input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: var(--transition);
            border-radius: 34px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: var(--transition);
            border-radius: 50%;
        }
        
        .setting-toggle input:checked + .toggle-slider {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        }
        
        .setting-toggle input:checked + .toggle-slider:before {
            transform: translateX(30px);
        }
        
        /* Simple Setting Items */
        .setting-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        body.dark-mode .setting-item {
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .setting-item:last-child {
            border-bottom: none;
        }
        
        .setting-label {
            flex: 1;
        }
        
        .setting-name {
            font-weight: 500;
            color: var(--text-dark);
            margin-bottom: 3px;
        }
        
        .setting-desc {
            font-size: 13px;
            color: var(--text-light);
        }
        
        /* Button Styles */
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
        
        /* Simple Security Form */
        .simple-form {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
        }
        
        body.dark-mode .simple-form {
            background: var(--card-bg);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .form-title {
            font-size: 1.4rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--text-dark);
            padding-bottom: 10px;
            border-bottom: 2px solid var(--primary-light);
            display: flex;
            align-items: center;
        }
        
        .form-title i {
            margin-right: 10px;
            color: var(--primary);
        }
        
        .simple-form .form-group {
            margin-bottom: 20px;
        }
        
        /* Simple Layout */
        .setting-category {
            margin-bottom: 30px;
        }
        
        .category-title {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            color: var(--text-dark);
        }
        
        .category-title i {
            margin-right: 10px;
            color: var(--primary);
            font-size: 1.2rem;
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
            
            /* Notification Panel Responsive */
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
<body class="<?php echo $driver_settings['dark_mode'] ? 'dark-mode' : ''; ?>">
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
            <!-- Driver Status Indicator -->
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
                    <a href="driver_report.php" class="nav-link">
                        <i class="fas fa-flag"></i> Report Passenger
                    </a>
                </div>
            </div>
            
            <div class="sidebar-divider"></div>
            
            <div class="nav-item">
                <a href="Settings.php" class="nav-link active">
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
            <h1>Driver Settings</h1>
            <p>Manage your account preferences and security settings</p>
            <div class="welcome-badge">
                <i class="fas fa-user-shield"></i> Driver Account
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
        
        <!-- Simple Security Settings -->
        <div class="simple-form">
            <h3 class="form-title">
                <i class="fas fa-lock"></i>
                Security Settings
            </h3>
            <form method="POST" action="">
                <div class="form-group">
                    <label class="form-label">Current Password</label>
                    <input type="password" class="form-control" name="current_password" required placeholder="Enter your current password">
                </div>
                
                <div class="form-group">
                    <label class="form-label">New Password</label>
                    <input type="password" class="form-control" name="new_password" required placeholder="Enter your new password">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Confirm New Password</label>
                    <input type="password" class="form-control" name="confirm_password" required placeholder="Confirm your new password">
                </div>
                
                <button type="submit" name="update_password" class="btn-primary">
                    <i class="fas fa-key me-2"></i> Change Password
                </button>
            </form>
        </div>
        
        <!-- Preferences Section -->
        <div class="settings-card">
            <h3 class="settings-section-title">
                <i class="fas fa-sliders-h me-2" style="color: #ff9f43;"></i>
                Preferences
            </h3>
            
            <form method="POST" action="" id="preferencesForm">
                <!-- Appearance Settings -->
                <div class="setting-category">
                    <h5 class="category-title">
                        <i class="fas fa-palette"></i>
                        Appearance
                    </h5>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">Dark Mode</div>
                            <div class="setting-desc">Switch to dark theme for better visibility</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="dark_mode" <?php echo $driver_settings['dark_mode'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Notification Settings -->
                <div class="setting-category">
                    <h5 class="category-title">
                        <i class="fas fa-bell"></i>
                        Notifications
                    </h5>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">Enable Notifications</div>
                            <div class="setting-desc">Receive ride requests and updates</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="notifications_enabled" <?php echo $driver_settings['notifications_enabled'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">Email Notifications</div>
                            <div class="setting-desc">Receive notifications via email</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="email_notifications" <?php echo $driver_settings['email_notifications'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">SMS Notifications</div>
                            <div class="setting-desc">Receive notifications via SMS</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="sms_notifications" <?php echo $driver_settings['sms_notifications'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Ride Settings -->
                <div class="setting-category">
                    <h5 class="category-title">
                        <i class="fas fa-car"></i>
                        Ride Preferences
                    </h5>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">Auto-Accept Rides</div>
                            <div class="setting-desc">Automatically accept ride requests</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="auto_accept_rides" <?php echo $driver_settings['auto_accept_rides'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">Show Traffic Info</div>
                            <div class="setting-desc">Display traffic information on map</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="show_traffic_info" <?php echo $driver_settings['show_traffic_info'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Privacy Settings -->
                <div class="setting-category">
                    <h5 class="category-title">
                        <i class="fas fa-user-shield"></i>
                        Privacy
                    </h5>
                    <div class="setting-item">
                        <div class="setting-label">
                            <div class="setting-name">Privacy Mode</div>
                            <div class="setting-desc">Hide personal details from passengers</div>
                        </div>
                        <label class="setting-toggle">
                            <input type="checkbox" name="privacy_mode" <?php echo $driver_settings['privacy_mode'] ? 'checked' : ''; ?>>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
                
                <!-- Language & Region -->
                <div class="setting-category">
                    <h5 class="category-title">
                        <i class="fas fa-globe"></i>
                        Language & Region
                    </h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Language</label>
                                <select class="form-control" name="language">
                                    <option value="en" <?php echo $driver_settings['language'] == 'en' ? 'selected' : ''; ?>>English</option>
                                    <option value="es" <?php echo $driver_settings['language'] == 'es' ? 'selected' : ''; ?>>Spanish</option>
                                    <option value="fr" <?php echo $driver_settings['language'] == 'fr' ? 'selected' : ''; ?>>French</option>
                                    <option value="de" <?php echo $driver_settings['language'] == 'de' ? 'selected' : ''; ?>>German</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Timezone</label>
                                <select class="form-control" name="timezone">
                                    <option value="UTC" <?php echo $driver_settings['timezone'] == 'UTC' ? 'selected' : ''; ?>>UTC</option>
                                    <option value="America/New_York" <?php echo $driver_settings['timezone'] == 'America/New_York' ? 'selected' : ''; ?>>Eastern Time</option>
                                    <option value="America/Chicago" <?php echo $driver_settings['timezone'] == 'America/Chicago' ? 'selected' : ''; ?>>Central Time</option>
                                    <option value="America/Los_Angeles" <?php echo $driver_settings['timezone'] == 'America/Los_Angeles' ? 'selected' : ''; ?>>Pacific Time</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mt-4">
                    <button type="submit" name="update_preferences" class="btn-primary">
                        <i class="fas fa-save me-2"></i> Save Preferences
                    </button>
                </div>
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
            
            // Form submission handling with loading states
            $('form').on('submit', function() {
                const submitBtn = $(this).find('button[type="submit"]');
                const originalText = submitBtn.text();
                
                // Show saving state
                submitBtn.html('<i class="fas fa-spinner fa-spin"></i> Saving...');
                submitBtn.prop('disabled', true);
                
                // Re-enable button after 3 seconds if still disabled (in case of error)
                setTimeout(function() {
                    if (submitBtn.prop('disabled')) {
                        submitBtn.text(originalText);
                        submitBtn.prop('disabled', false);
                    }
                }, 3000);
            });
            
            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);
            
            // Dark mode toggle effect
            $('input[name="dark_mode"]').on('change', function() {
                const isDark = $(this).is(':checked');
                $('body').toggleClass('dark-mode', isDark);
                
                // Update database via form submission
                $('#preferencesForm').submit();
            });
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
    </script>
</body>
</html>