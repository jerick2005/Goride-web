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
$completed_rides = [];
$pending_rides = [];
$cancelled_rides = [];
$scheduled_rides = [];
$all_rides = [];
$error = '';
$success = '';

// Get filter parameter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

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
    
    // Auto-cancel expired scheduled rides (24 hours after booking)
    $current_datetime = date('Y-m-d H:i:s');
    $stmt = $conn->prepare("
        UPDATE ride_bookings 
        SET booking_status = 'cancelled', 
            cancellation_reason = 'Automatically cancelled: 24-hour time limit expired'
        WHERE driver_id = :driver_id 
        AND booking_status IN ('pending', 'accepted')
        AND automatic_cancel_time IS NOT NULL 
        AND automatic_cancel_time <= :current_datetime
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->bindParam(':current_datetime', $current_datetime);
    $stmt->execute();
    
    // Get all rides for driver with passenger information and ratings
    $stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone, p.profile_image
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        WHERE rb.driver_id = :driver_id 
        ORDER BY 
            CASE 
                WHEN rb.is_scheduled = 1 AND rb.booking_status = 'pending' THEN 1
                WHEN rb.booking_status = 'in_progress' THEN 2
                WHEN rb.booking_status = 'accepted' THEN 3
                WHEN rb.booking_status = 'pending' THEN 4
                ELSE 5
            END,
            rb.scheduled_time ASC,
            rb.created_at DESC
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $all_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Filter rides based on status
    $completed_rides = array_filter($all_rides, function($ride) {
        return $ride['booking_status'] === 'completed';
    });
    
    $pending_rides = array_filter($all_rides, function($ride) {
        return in_array($ride['booking_status'], ['pending', 'accepted', 'in_progress']);
    });
    
    $cancelled_rides = array_filter($all_rides, function($ride) {
        return $ride['booking_status'] === 'cancelled';
    });
    
    $scheduled_rides = array_filter($all_rides, function($ride) {
        return $ride['is_scheduled'] == 1 && $ride['booking_status'] == 'pending';
    });
    
    // Get driver stats with rating information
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
    
    // Get rating statistics
    $rating_stats_stmt = $conn->prepare("
        SELECT 
            AVG(rating) as avg_rating,
            COUNT(rating) as total_ratings,
            COUNT(*) as total_completed_rides
        FROM ride_bookings 
        WHERE driver_id = :driver_id 
        AND booking_status = 'completed'
    ");
    $rating_stats_stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $rating_stats_stmt->execute();
    $rating_stats = $rating_stats_stmt->fetch(PDO::FETCH_ASSOC);
    
    $avg_rating = $rating_stats['avg_rating'] ?? 0;
    $total_ratings = $rating_stats['total_ratings'] ?? 0;
    $total_completed_rides = $rating_stats['total_completed_rides'] ?? 0;
    $rating_percentage = $total_completed_rides > 0 ? ($total_ratings / $total_completed_rides) * 100 : 0;
    
    // Handle ride actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['accept_ride'])) {
            $booking_id = $_POST['booking_id'];
            
            // Update ride booking status and assign to this driver
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'accepted' WHERE booking_id = :booking_id AND booking_status = 'pending'");
            $stmt->bindParam(':booking_id', $booking_id);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                $success = "Ride accepted successfully!";
            } else {
                $error = "Failed to accept ride. The ride may have been taken by another driver.";
            }
        }
        
        if (isset($_POST['start_ride'])) {
            $booking_id = $_POST['booking_id'];
            
            // Update ride status to in_progress and set pickup time
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'in_progress', pickup_time = NOW() WHERE booking_id = :booking_id AND booking_status = 'accepted'");
            $stmt->bindParam(':booking_id', $booking_id);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                $success = "Ride started successfully!";
            } else {
                $error = "Failed to start ride. Please try again.";
            }
        }
        
        if (isset($_POST['complete_ride'])) {
            $booking_id = $_POST['booking_id'];
            
            // Update ride status to completed and set completion time
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'completed', completion_time = NOW() WHERE booking_id = :booking_id AND booking_status = 'in_progress'");
            $stmt->bindParam(':booking_id', $booking_id);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                $success = "Ride completed successfully!";
            } else {
                $error = "Failed to complete ride. Please try again.";
            }
        }
                    
        if (isset($_POST['reject_ride'])) {
            $booking_id = $_POST['booking_id'];
            
            // Only reject if this driver was assigned
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'cancelled', cancellation_reason = 'Driver rejected the ride' WHERE booking_id = :booking_id AND driver_id = :driver_id");
            $stmt->bindParam(':booking_id', $booking_id);
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                $success = "Ride rejected successfully!";
            } else {
                $error = "Failed to reject ride. Please try again.";
            }
        }
        
        // Refresh the page to show updated status
        header("Location: History.php?filter=" . $filter);
        exit();
    }
    
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Function to get status badge class
function getStatusBadgeClass($status) {
    switch ($status) {
        case 'pending': return 'status-pending';
        case 'accepted': return 'status-accepted';
        case 'in_progress': return 'status-in-progress';
        case 'completed': return 'status-completed';
        case 'cancelled': return 'status-cancelled';
        default: return 'status-pending';
    }
}

// Function to get status display text
function getStatusText($status) {
    switch ($status) {
        case 'pending': return 'Pending';
        case 'accepted': return 'Accepted';
        case 'in_progress': return 'In Progress';
        case 'completed': return 'Completed';
        case 'cancelled': return 'Cancelled';
        default: return ucfirst($status);
    }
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

// Function to format scheduled time
function formatScheduledTime($datetime) {
    if (empty($datetime)) return '';
    $date = new DateTime($datetime);
    return $date->format('M j, Y g:i A');
}

// Function to check if scheduled ride is upcoming
function isUpcomingScheduled($scheduled_time) {
    if (empty($scheduled_time)) return false;
    $now = new DateTime();
    $scheduled = new DateTime($scheduled_time);
    return $scheduled > $now;
}

// Function to check if ride is near auto-cancel time (within 1 hour)
function isNearAutoCancel($automatic_cancel_time) {
    if (empty($automatic_cancel_time)) return false;
    $cancel_time = strtotime($automatic_cancel_time);
    $current_time = time();
    $time_diff = $cancel_time - $current_time;
    return $time_diff > 0 && $time_diff <= 3600; // Within 1 hour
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
    <title>GoRide - Driver History</title>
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
        
        /* History Styles */
        .history-filters {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 10px 20px;
            border: 2px solid var(--primary);
            border-radius: var(--element-radius);
            background: white;
            color: var(--primary);
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .filter-btn:hover, .filter-btn.active {
            background: var(--primary);
            color: white;
        }
        
        .filter-btn.active {
            box-shadow: 0 2px 8px rgba(66, 133, 244, 0.3);
        }
        
        .history-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            background: white;
            border-radius: var(--card-radius);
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
        
        .scheduled-ride {
            border-left: 4px solid var(--secondary);
            background: #fff9e6;
        }
        
        .upcoming-scheduled {
            border-left: 4px solid #28a745;
            background: #f8fff9;
        }
        
        .near-cancel {
            background-color: #fff5f5;
            border-left: 4px solid #dc3545;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { background-color: #fff5f5; }
            50% { background-color: #ffe6e6; }
            100% { background-color: #fff5f5; }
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
        
        .ride-price {
            font-weight: 700;
            color: var(--primary);
            font-size: 1.1rem;
        }
        
        .ride-rating {
            color: var(--secondary);
            font-size: 0.9rem;
        }
        
        .ride-status {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 5px;
            display: inline-block;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-accepted {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        .status-in-progress {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        .status-completed {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-cancelled {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .scheduled-badge {
            background-color: var(--secondary);
            color: white;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-left: 8px;
        }
        
        .scheduled-time {
            color: var(--secondary);
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .upcoming-time {
            color: #28a745;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .cancel-warning {
            color: #dc3545;
            font-weight: 600;
            font-size: 0.8rem;
            background: #ffe6e6;
            padding: 4px 8px;
            border-radius: 8px;
            margin-top: 5px;
            display: inline-block;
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
        
        /* Action Buttons */
        .btn-primary {
            background-color: var(--primary);
            border-color: var(--primary);
            padding: 8px 16px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.9rem;
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(66, 133, 244, 0.3);
        }
        
        .btn-success {
            background-color: var(--secondary);
            border-color: var(--secondary);
            padding: 8px 16px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.9rem;
        }
        
        .btn-success:hover {
            background-color: #e68a00;
            border-color: #e68a00;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 159, 67, 0.3);
        }
        
        .btn-danger {
            padding: 8px 16px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.9rem;
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(220, 53, 69, 0.3);
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            flex-wrap: wrap;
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
        
        .no-rides {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-light);
        }
        
        .no-rides i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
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
            
            .history-filters {
                flex-direction: column;
            }
            
            .filter-btn {
                width: 100%;
            }
            
            .history-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .ride-actions {
                margin-top: 10px;
                align-self: flex-end;
            }
            
            .action-buttons {
                justify-content: flex-start;
                width: 100%;
            }
        }
        
        @media (min-width: 993px) {
            #sidebarToggle {
                display: none;
            }
        }
        
        /* Responsive adjustments for page header */
        @media (max-width: 768px) {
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
                    <span><?php echo getInitials($driver['full_name']); ?></span>
                <?php endif; ?>
            </div>
            <h4><?php echo htmlspecialchars($driver['full_name']); ?></h4>
            <p>"Safe driving is no accident"</p>
        </div>
        
        <div class="sidebar-nav">
            <div class="nav-main">
                <div class="nav-item">
                    <a href="driverdashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="History.php" class="nav-link active">
                        <i class="fas fa-history"></i> History
                    </a>
                </div>
                <div class="nav-item">
                    <a href="Profile.php" class="nav-link">
                        <i class="fas fa-user"></i> Profile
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
        <button id="sidebarToggle" class="btn">
            <i class="fas fa-bars"></i>
        </button>
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1>Ride History</h1>
            <p>Review your past trips and manage current requests</p>
            <div class="welcome-badge">
                <i class="fas fa-receipt"></i> <?php echo count($all_rides); ?> Total Rides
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
                    <i class="fas fa-star"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($avg_rating, 1); ?></h3>
                    <p>Average Rating</p>
                    <small><?php echo $total_ratings; ?> ratings</small>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-percentage"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($rating_percentage, 0); ?>%</h3>
                    <p>Rating Rate</p>
                    <small><?php echo $total_ratings; ?>/<?php echo $total_completed_rides; ?> rated</small>
                </div>
            </div>
        </div>
        
        <!-- Filter Buttons -->
        <div class="history-filters">
            <a href="History.php?filter=all" class="filter-btn <?php echo $filter === 'all' ? 'active' : ''; ?>">
                <i class="fas fa-list me-2"></i>All Rides
            </a>
            <a href="History.php?filter=active" class="filter-btn <?php echo $filter === 'active' ? 'active' : ''; ?>">
                <i class="fas fa-clock me-2"></i>Active
            </a>
            <a href="History.php?filter=scheduled" class="filter-btn <?php echo $filter === 'scheduled' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt me-2"></i>Scheduled
            </a>
            <a href="History.php?filter=completed" class="filter-btn <?php echo $filter === 'completed' ? 'active' : ''; ?>">
                <i class="fas fa-check-circle me-2"></i>Completed
            </a>
            <a href="History.php?filter=cancelled" class="filter-btn <?php echo $filter === 'cancelled' ? 'active' : ''; ?>">
                <i class="fas fa-times-circle me-2"></i>Cancelled
            </a>
        </div>

        <!-- Ride List based on filter -->
        <?php 
        $rides_to_show = [];
        $card_title = '';
        
        switch ($filter) {
            case 'active':
                $rides_to_show = $pending_rides;
                $card_title = 'Active Ride Requests';
                break;
            case 'scheduled':
                $rides_to_show = $scheduled_rides;
                $card_title = 'Scheduled Rides';
                break;
            case 'completed':
                $rides_to_show = $completed_rides;
                $card_title = 'Completed Rides';
                break;
            case 'cancelled':
                $rides_to_show = $cancelled_rides;
                $card_title = 'Cancelled Rides';
                break;
            default:
                $rides_to_show = $all_rides;
                $card_title = 'All Rides';
                break;
        }
        ?>

        <div class="card">
            <div class="card-header">
                <?php echo $card_title; ?>
                <span class="badge bg-primary ms-2"><?php echo count($rides_to_show); ?></span>
            </div>
            <div class="card-body">
                <?php if (count($rides_to_show) > 0): ?>
                    <?php foreach ($rides_to_show as $ride): ?>
                        <?php 
                        $is_scheduled = $ride['is_scheduled'] == 1;
                        $is_upcoming = $is_scheduled && isUpcomingScheduled($ride['scheduled_time']);
                        $is_near_cancel = isNearAutoCancel($ride['automatic_cancel_time']);
                        $item_class = $is_scheduled ? 'scheduled-ride' : '';
                        $item_class .= $is_upcoming ? ' upcoming-scheduled' : '';
                        $item_class .= $is_near_cancel ? ' near-cancel' : '';
                        ?>
                        <div class="history-item <?php echo $item_class; ?>">
                            <div class="ride-details">
                                <h5>
                                    <?php echo htmlspecialchars($ride['pickup_location']); ?> to <?php echo htmlspecialchars($ride['dropoff_location']); ?>
                                    <?php if ($is_scheduled): ?>
                                        <span class="scheduled-badge">
                                            <i class="fas fa-clock me-1"></i>Scheduled
                                        </span>
                                    <?php endif; ?>
                                </h5>
                                <div class="ride-status <?php echo getStatusBadgeClass($ride['booking_status']); ?>">
                                    <?php echo getStatusText($ride['booking_status']); ?>
                                </div>
                                <p>
                                    <i class="fas fa-clock me-2"></i>
                                    <?php if ($is_scheduled && !empty($ride['scheduled_time'])): ?>
                                        <span class="<?php echo $is_upcoming ? 'upcoming-time' : 'scheduled-time'; ?>">
                                            <i class="fas fa-calendar me-1"></i><?php echo formatScheduledTime($ride['scheduled_time']); ?>
                                        </span>
                                    <?php else: ?>
                                        <?php echo date('M j, Y g:i A', strtotime($ride['booking_time'])); ?>
                                    <?php endif; ?>
                                </p>
                                <p>
                                    <small>Passenger: <?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?></small>
                                    <?php if (!empty($ride['phone'])): ?>
                                        <br><small>Phone: <?php echo htmlspecialchars($ride['phone']); ?></small>
                                    <?php endif; ?>
                                </p>
                                
                                <!-- Show passenger rating for completed rides -->
                                <?php if ($ride['booking_status'] === 'completed' && !empty($ride['rating'])): ?>
                                    <p>
                                        <small>Passenger Rating: 
                                            <?php
                                            $rating = $ride['rating'];
                                            $fullStars = floor($rating);
                                            $hasHalfStar = ($rating - $fullStars) >= 0.5;
                                            
                                            for ($i = 1; $i <= 5; $i++): 
                                                if ($i <= $fullStars): ?>
                                                    <i class="fas fa-star text-warning" style="font-size: 0.8rem;"></i>
                                                <?php elseif ($i == $fullStars + 1 && $hasHalfStar): ?>
                                                    <i class="fas fa-star-half-alt text-warning" style="font-size: 0.8rem;"></i>
                                                <?php else: ?>
                                                    <i class="far fa-star text-warning" style="font-size: 0.8rem;"></i>
                                                <?php endif;
                                            endfor; ?>
                                            <span class="ms-1">(<?php echo number_format($rating, 1); ?>)</span>
                                        </small>
                                    </p>
                                    <?php if (!empty($ride['feedback'])): ?>
                                        <p><small>Feedback: "<?php echo htmlspecialchars($ride['feedback']); ?>"</small></p>
                                    <?php endif; ?>
                                <?php elseif ($ride['booking_status'] === 'completed'): ?>
                                    <p><small>Passenger Rating: <span class="text-muted">Not rated yet</span></small></p>
                                <?php endif; ?>
                                
                                <!-- Show auto-cancel warning -->
                                <?php if ($is_near_cancel): ?>
                                    <div class="cancel-warning">
                                        <i class="fas fa-exclamation-triangle me-1"></i>
                                        This ride will be automatically cancelled in less than 1 hour
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Action Buttons -->
                                <?php if (in_array($ride['booking_status'], ['pending', 'accepted', 'in_progress'])): ?>
                                <div class="action-buttons">
                                    <?php if ($ride['booking_status'] === 'pending'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="accept_ride" class="btn btn-success btn-sm">
                                                <i class="fas fa-check me-1"></i>Accept
                                            </button>
                                        </form>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="reject_ride" class="btn btn-danger btn-sm">
                                                <i class="fas fa-times me-1"></i>Reject
                                            </button>
                                        </form>
                                    <?php elseif ($ride['booking_status'] === 'accepted'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="start_ride" class="btn btn-primary btn-sm">
                                                <i class="fas fa-play me-1"></i>Start Ride
                                            </button>
                                        </form>
                                    <?php elseif ($ride['booking_status'] === 'in_progress'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="complete_ride" class="btn btn-success btn-sm">
                                                <i class="fas fa-flag-checkered me-1"></i>Complete
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div class="ride-price">₱<?php echo $ride['fare_amount']; ?></div>
                                <?php if ($ride['booking_status'] === 'completed' && !empty($ride['rating'])): ?>
                                    <div class="ride-rating">
                                        <i class="fas fa-star text-warning"></i>
                                        <i class="fas fa-star text-warning"></i>
                                        <i class="fas fa-star text-warning"></i>
                                        <i class="fas fa-star text-warning"></i>
                                        <i class="fas fa-star text-warning"></i>
                                        <span class="ms-1">(<?php echo number_format($ride['rating'], 1); ?>)</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-rides">
                        <i class="fas fa-history text-muted"></i>
                        <h4 class="mt-3">No rides found</h4>
                        <p>There are no <?php echo $filter; ?> rides in your history.</p>
                    </div>
                <?php endif; ?>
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

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        $(document).ready(function() {
            // Toggle sidebar on mobile
            $('#sidebarToggle').on('click', function() {
                $('.sidebar, .main-content').toggleClass('active');
            });
            
            // Add hover effect to history items
            $('.history-item').hover(function() {
                $(this).css('transform', 'translateY(-3px)');
                $(this).css('box-shadow', '0 5px 15px rgba(0, 0, 0, 0.1)');
            }, function() {
                $(this).css('transform', 'translateY(0)');
                $(this).css('box-shadow', '0 2px 8px rgba(0, 0, 0, 0.05)');
            });
            
            // Close sidebar when clicking outside on mobile
            $(document).on('click', function(event) {
                if ($(window).width() < 993) {
                    if (!$(event.target).closest('.sidebar, #sidebarToggle').length) {
                        $('.sidebar, .main-content').removeClass('active');
                    }
                }
            });
            
            // Auto-refresh for active rides
            function autoRefreshActiveRides() {
                if (window.location.href.includes('filter=active') || window.location.href.includes('filter=scheduled')) {
                    console.log('Auto-refreshing active/scheduled rides...');
                    location.reload();
                }
            }
            
            // Auto-refresh every 30 seconds for active/scheduled rides
            setInterval(autoRefreshActiveRides, 30000);
            
            // Confirm actions
            $('form').on('submit', function(e) {
                const action = $(this).find('button[type="submit"]').attr('name');
                let message = '';
                
                switch (action) {
                    case 'accept_ride':
                        message = 'Are you sure you want to accept this ride?';
                        break;
                    case 'reject_ride':
                        message = 'Are you sure you want to reject this ride?';
                        break;
                    case 'start_ride':
                        message = 'Are you sure you want to start this ride?';
                        break;
                    case 'complete_ride':
                        message = 'Are you sure you want to complete this ride?';
                        break;
                }
                
                if (message && !confirm(message)) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>