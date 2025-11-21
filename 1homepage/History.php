<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'passenger') {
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
$passenger_info = [];

// Check for success message from homepage
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

// Get filter parameter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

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
    
    // Handle cancel ride request
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Update ride status to cancelled
        $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'cancelled', cancellation_reason = 'Cancelled by passenger' WHERE booking_id = :booking_id AND passenger_id = :passenger_id");
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            $success = "Ride cancelled successfully!";
            // Refresh the page to show updated status
            header("Location: History.php?filter=$filter");
            exit();
        } else {
            $error = "Failed to cancel ride. Please try again.";
        }
    }
    
    // Handle delete ride request
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Delete ride from database
        $stmt = $conn->prepare("DELETE FROM ride_bookings WHERE booking_id = :booking_id AND passenger_id = :passenger_id");
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            $success = "Ride deleted successfully!";
            // Refresh the page to show updated list
            header("Location: History.php?filter=$filter");
            exit();
        } else {
            $error = "Failed to delete ride. Please try again.";
        }
    }
    
    // Handle rating submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_rating'])) {
        $booking_id = $_POST['booking_id'];
        $rating = $_POST['rating'];
        $feedback = $_POST['feedback'] ?? '';
        
        // Validate rating
        if ($rating >= 1 && $rating <= 5) {
            // Update ride with rating and feedback
            $stmt = $conn->prepare("UPDATE ride_bookings SET rating = :rating, feedback = :feedback WHERE booking_id = :booking_id AND passenger_id = :passenger_id AND booking_status = 'completed'");
            $stmt->bindParam(':rating', $rating);
            $stmt->bindParam(':feedback', $feedback);
            $stmt->bindParam(':booking_id', $booking_id);
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            
            if ($stmt->execute()) {
                // Get the driver_id for this booking
                $stmt = $conn->prepare("SELECT driver_id FROM ride_bookings WHERE booking_id = :booking_id");
                $stmt->bindParam(':booking_id', $booking_id);
                $stmt->execute();
                $ride_data = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($ride_data && !empty($ride_data['driver_id'])) {
                    // Calculate new average rating for the driver
                    $stmt = $conn->prepare("
                        SELECT 
                            AVG(rating) as avg_rating,
                            COUNT(rating) as rating_count
                        FROM ride_bookings 
                        WHERE driver_id = :driver_id 
                        AND rating IS NOT NULL
                        AND booking_status = 'completed'
                    ");
                    $stmt->bindParam(':driver_id', $ride_data['driver_id']);
                    $stmt->execute();
                    $rating_stats = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Update driver's average rating
                    $new_avg_rating = $rating_stats['avg_rating'] ?? 0;
                    $stmt = $conn->prepare("UPDATE drivers SET rating = :rating WHERE driver_id = :driver_id");
                    $stmt->bindParam(':rating', $new_avg_rating);
                    $stmt->bindParam(':driver_id', $ride_data['driver_id']);
                    $stmt->execute();
                }
                
                $success = "Thank you for your rating!";
                header("Location: History.php?filter=$filter");
                exit();
            } else {
                $error = "Failed to submit rating. Please try again.";
            }
        } else {
            $error = "Please select a valid rating between 1 and 5 stars.";
        }
    }
    
    // Get all rides for passenger
    $passenger_id = $_SESSION['user_id'];
    
    // Auto-cancel expired scheduled rides (24 hours after booking)
    $current_datetime = date('Y-m-d H:i:s');
    $stmt = $conn->prepare("
        UPDATE ride_bookings 
        SET booking_status = 'cancelled', 
            cancellation_reason = 'Automatically cancelled: 24-hour time limit expired'
        WHERE passenger_id = :passenger_id 
        AND booking_status IN ('pending', 'accepted')
        AND automatic_cancel_time IS NOT NULL 
        AND automatic_cancel_time <= :current_datetime
    ");
    $stmt->bindParam(':passenger_id', $passenger_id);
    $stmt->bindParam(':current_datetime', $current_datetime);
    $stmt->execute();
    
    // Get all ride bookings for this passenger with proper driver information
    $stmt = $conn->prepare("
        SELECT rb.*, 
               d.fname as driver_fname, d.lname as driver_lname, 
               d.vehicle_type, d.vehicle_plate, d.rating as driver_rating,
               d.phone as driver_phone
        FROM ride_bookings rb 
        LEFT JOIN drivers d ON rb.driver_id = d.driver_id 
        WHERE rb.passenger_id = :passenger_id 
        ORDER BY 
            CASE 
                WHEN rb.booking_status IN ('pending', 'accepted', 'driver_arrived', 'in_progress') THEN 1
                WHEN rb.is_scheduled = 1 AND rb.scheduled_time > NOW() THEN 2
                ELSE 3
            END,
            rb.scheduled_time ASC,
            rb.created_at DESC
    ");
    $stmt->bindParam(':passenger_id', $passenger_id);
    $stmt->execute();
    $all_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Filter rides based on status and schedule
    $completed_rides = array_filter($all_rides, function($ride) {
        return $ride['booking_status'] === 'completed';
    });
    
    $pending_rides = array_filter($all_rides, function($ride) {
        return in_array($ride['booking_status'], ['pending', 'accepted', 'driver_arrived', 'in_progress']) && $ride['is_scheduled'] == 0;
    });
    
    $scheduled_rides = array_filter($all_rides, function($ride) {
        return $ride['is_scheduled'] == 1 && 
               in_array($ride['booking_status'], ['pending', 'accepted']) &&
               strtotime($ride['scheduled_time']) > time();
    });
    
    $cancelled_rides = array_filter($all_rides, function($ride) {
        return $ride['booking_status'] === 'cancelled';
    });
    
    // Get passenger stats
    $total_rides_stmt = $conn->prepare("
        SELECT COUNT(*) as total_rides 
        FROM ride_bookings 
        WHERE passenger_id = :passenger_id AND booking_status = 'completed'
    ");
    $total_rides_stmt->bindParam(':passenger_id', $passenger_id);
    $total_rides_stmt->execute();
    $total_rides = $total_rides_stmt->fetch(PDO::FETCH_ASSOC)['total_rides'];
    
    $total_spent_stmt = $conn->prepare("
        SELECT SUM(fare_amount) as total_spent 
        FROM ride_bookings 
        WHERE passenger_id = :passenger_id AND booking_status = 'completed'
    ");
    $total_spent_stmt->bindParam(':passenger_id', $passenger_id);
    $total_spent_stmt->execute();
    $total_spent = $total_spent_stmt->fetch(PDO::FETCH_ASSOC)['total_spent'] ?? 0;
    
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Function to get initials from name
function getInitials($fname, $lname) {
    if (empty($fname) && empty($lname)) return 'US';
    $initials = '';
    if (!empty($fname)) $initials .= strtoupper(substr($fname, 0, 1));
    if (!empty($lname)) $initials .= strtoupper(substr($lname, 0, 1));
    return $initials ?: 'US';
}

// Function to get status badge class
function getStatusBadgeClass($status, $is_scheduled = 0, $scheduled_time = null) {
    if ($is_scheduled && $scheduled_time && strtotime($scheduled_time) > time()) {
        return 'status-scheduled';
    }
    
    switch ($status) {
        case 'pending': return 'status-pending';
        case 'accepted': return 'status-accepted';
        case 'driver_arrived': return 'status-arrived';
        case 'in_progress': return 'status-in-progress';
        case 'completed': return 'status-completed';
        case 'cancelled': return 'status-cancelled';
        default: return 'status-pending';
    }
}

// Function to get status display text
function getStatusText($status, $is_scheduled = 0, $scheduled_time = null) {
    if ($is_scheduled && $scheduled_time && strtotime($scheduled_time) > time()) {
        return 'Scheduled';
    }
    
    switch ($status) {
        case 'pending': return 'Pending';
        case 'accepted': return 'Accepted';
        case 'driver_arrived': return 'Driver Arrived';
        case 'in_progress': return 'In Progress';
        case 'completed': return 'Completed';
        case 'cancelled': return 'Cancelled';
        default: return ucfirst($status);
    }
}

// Function to format date for display
function formatDate($date) {
    if (empty($date)) return 'N/A';
    return date('M j, Y g:i A', strtotime($date));
}

// Function to check if scheduled ride is upcoming
function isUpcomingScheduled($ride) {
    return $ride['is_scheduled'] == 1 && 
           in_array($ride['booking_status'], ['pending', 'accepted']) &&
           strtotime($ride['scheduled_time']) > time();
}

// Function to format scheduled time
function formatScheduledTime($datetime) {
    if (empty($datetime)) return '';
    $date = new DateTime($datetime);
    return $date->format('M j, Y g:i A');
}

// Function to check if ride is near auto-cancel time (within 1 hour)
function isNearAutoCancel($automatic_cancel_time) {
    if (empty($automatic_cancel_time)) return false;
    $cancel_time = strtotime($automatic_cancel_time);
    $current_time = time();
    $time_diff = $cancel_time - $current_time;
    return $time_diff > 0 && $time_diff <= 3600; // Within 1 hour
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Passenger History</title>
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
            background-color: #f9f9f9;
            transform: translateX(5px);
        }
        
        .history-item:last-child {
            border-bottom: none;
        }
        
        .scheduled-ride {
            background-color: #fff9e6;
            border-left: 4px solid var(--secondary);
        }
        
        .upcoming-scheduled {
            background-color: #f8fff9;
            border-left: 4px solid #28a745;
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
        
        .status-arrived {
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
        
        .status-scheduled {
            background-color: #e2e3e5;
            color: #383d41;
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
        
        .btn-warning {
            background-color: #ffc107;
            border-color: #ffc107;
            color: #212529;
            padding: 8px 16px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.9rem;
        }
        
        .btn-warning:hover {
            background-color: #e0a800;
            border-color: #e0a800;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 193, 7, 0.3);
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
        
        .btn-outline-secondary {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.9rem;
        }
        
        .btn-outline-secondary:hover {
            background-color: #5a6268;
            transform: translateY(-2px);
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
        
        /* Star Rating Styles */
        .rating-stars {
            display: flex;
            justify-content: center;
            gap: 5px;
        }
        
        .rating-star {
            transition: all 0.2s ease;
        }
        
        .rating-star:hover {
            transform: scale(1.2);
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
                    <h3>₱<?php echo number_format($total_spent, 2); ?></h3>
                    <p>Total Spent</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo count($scheduled_rides); ?></h3>
                    <p>Scheduled Rides</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-hourglass-half"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo count($pending_rides); ?></h3>
                    <p>Pending Rides</p>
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
                        $is_upcoming = $is_scheduled && isUpcomingScheduled($ride);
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
                                <div class="ride-status <?php echo getStatusBadgeClass($ride['booking_status'], $ride['is_scheduled'], $ride['scheduled_time']); ?>">
                                    <?php echo getStatusText($ride['booking_status'], $ride['is_scheduled'], $ride['scheduled_time']); ?>
                                </div>
                                <p>
                                    <i class="fas fa-clock me-2"></i>
                                    <?php if ($is_scheduled && !empty($ride['scheduled_time'])): ?>
                                        <span class="<?php echo $is_upcoming ? 'upcoming-time' : 'scheduled-time'; ?>">
                                            <i class="fas fa-calendar me-1"></i><?php echo formatScheduledTime($ride['scheduled_time']); ?>
                                        </span>
                                    <?php else: ?>
                                        <?php echo formatDate($ride['booking_time']); ?>
                                    <?php endif; ?>
                                    • 
                                    <i class="fas fa-money-bill me-2"></i>₱<?php echo number_format($ride['fare_amount'], 2); ?>
                                </p>
                                <?php if (!empty($ride['driver_fname'])): ?>
                                    <p>
                                        <small>Driver: <?php echo htmlspecialchars($ride['driver_fname'] . ' ' . $ride['driver_lname']); ?></small> • 
                                        <small>Vehicle: <?php echo htmlspecialchars($ride['vehicle_type'] . ' (' . $ride['vehicle_plate'] . ')'); ?></small>
                                        <?php if (!empty($ride['driver_rating'])): ?>
                                            • <small>Driver Rating: <?php echo number_format($ride['driver_rating'], 1); ?>/5.0</small>
                                        <?php endif; ?>
                                    </p>
                                <?php elseif (in_array($ride['booking_status'], ['pending', 'accepted'])): ?>
                                    <p><small>Waiting for driver assignment...</small></p>
                                <?php else: ?>
                                    <p><small>No driver information</small></p>
                                <?php endif; ?>
                                
                                <!-- Show completion time for completed rides -->
                                <?php if ($ride['booking_status'] === 'completed' && !empty($ride['completion_time'])): ?>
                                    <p><small>Completed: <?php echo formatDate($ride['completion_time']); ?></small></p>
                                <?php endif; ?>
                                
                                <!-- Show cancellation reason if available -->
                                <?php if ($ride['booking_status'] === 'cancelled' && !empty($ride['cancellation_reason'])): ?>
                                    <p><small>Reason: <?php echo htmlspecialchars($ride['cancellation_reason']); ?></small></p>
                                <?php endif; ?>
                                
                                <!-- Show auto-cancel warning -->
                                <?php if ($is_near_cancel): ?>
                                    <div class="cancel-warning">
                                        <i class="fas fa-exclamation-triangle me-1"></i>
                                        This ride will be automatically cancelled in less than 1 hour
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Action Buttons -->
                                <div class="action-buttons">
                                    <?php if (in_array($ride['booking_status'], ['pending', 'accepted', 'driver_arrived', 'in_progress']) || $is_upcoming): ?>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="cancel_ride" class="btn btn-danger btn-sm" 
                                                    onclick="return confirm('Are you sure you want to cancel this ride?')">
                                                <i class="fas fa-times me-1"></i> Cancel Ride
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                    <!-- Rate Button for completed but unrated rides -->
                                    <?php if ($ride['booking_status'] === 'completed' && empty($ride['rating'])): ?>
                                        <button type="button" class="btn btn-warning btn-sm rate-btn" 
                                                onclick="openRatingModal('<?php echo $ride['booking_id']; ?>')">
                                            <i class="fas fa-star me-1"></i> Rate Driver
                                        </button>
                                    <?php endif; ?>
                                    
                                    <!-- Delete Button - Not available for completed rides -->
                                    <?php if ($ride['booking_status'] !== 'completed'): ?>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="delete_ride" class="btn btn-outline-secondary btn-sm" 
                                                    onclick="return confirm('Are you sure you want to delete this ride from your history? This action cannot be undone.')">
                                                <i class="fas fa-trash me-1"></i> Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div>
                                <div class="ride-price">₱<?php echo number_format($ride['fare_amount'], 2); ?></div>
                                <?php if ($ride['booking_status'] === 'completed' && !empty($ride['rating'])): ?>
                                    <div class="ride-rating">
                                        <?php
                                        $rating = $ride['rating'];
                                        $fullStars = floor($rating);
                                        $hasHalfStar = ($rating - $fullStars) >= 0.5;
                                        
                                        for ($i = 1; $i <= 5; $i++): 
                                            if ($i <= $fullStars): ?>
                                                <i class="fas fa-star text-warning"></i>
                                            <?php elseif ($i == $fullStars + 1 && $hasHalfStar): ?>
                                                <i class="fas fa-star-half-alt text-warning"></i>
                                            <?php else: ?>
                                                <i class="far fa-star text-warning"></i>
                                            <?php endif;
                                        endfor; ?>
                                        <span class="ms-1">(<?php echo number_format($rating, 1); ?>)</span>
                                        
                                        <!-- Show feedback if available -->
                                        <?php if (!empty($ride['feedback'])): ?>
                                            <div class="mt-1">
                                                <small class="text-muted">"<?php echo htmlspecialchars($ride['feedback']); ?>"</small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($ride['booking_status'] === 'completed'): ?>
                                    <div class="ride-rating">
                                        <small class="text-muted">Not rated yet</small>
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
                        <?php if ($filter === 'all'): ?>
                            <a href="../1homepage/homepage.php" class="btn btn-primary mt-3">
                                <i class="fas fa-car-side me-2"></i> Request Your First Ride
                            </a>
                        <?php endif; ?>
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

    <!-- Rating Modal -->
    <div class="modal fade" id="ratingModal" tabindex="-1" aria-labelledby="ratingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" id="ratingForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ratingModalLabel">Rate Your Driver</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="booking_id" id="rating_booking_id">
                        
                        <div class="text-center mb-4">
                            <h6>How was your ride experience?</h6>
                            <div class="rating-stars mb-3">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="far fa-star rating-star" data-rating="<?php echo $i; ?>" style="font-size: 2rem; cursor: pointer; color: #ddd; margin: 0 2px;"></i>
                                <?php endfor; ?>
                            </div>
                            <input type="hidden" name="rating" id="selected_rating" required>
                            <small class="text-muted" id="rating-text">Tap to rate</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="feedback" class="form-label">How was your experience?</label>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <button type="button" class="btn btn-outline-primary feedback-btn" data-feedback="Excellent ride, very professional">
                                    <i class="fas fa-thumbs-up me-1"></i> Excellent
                                </button>
                                <button type="button" class="btn btn-outline-primary feedback-btn" data-feedback="Good driver, safe and timely">
                                    <i class="fas fa-smile me-1"></i> Good
                                </button>
                                <button type="button" class="btn btn-outline-primary feedback-btn" data-feedback="Average experience">
                                    <i class="fas fa-meh me-1"></i> Average
                                </button>
                                <button type="button" class="btn btn-outline-primary feedback-btn" data-feedback="Could be better">
                                    <i class="fas fa-frown me-1"></i> Could Improve
                                </button>
                                <button type="button" class="btn btn-outline-primary feedback-btn" data-feedback="Poor experience">
                                    <i class="fas fa-thumbs-down me-1"></i> Poor
                                </button>
                            </div>
                            <input type="hidden" name="feedback" id="selected_feedback">
                            <div class="mt-2">
                                <small class="text-muted">Selected: <span id="feedback-preview" class="fst-italic">No feedback selected</span></small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="submit_rating" class="btn btn-primary">Submit Rating</button>
                    </div>
                </form>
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
            
            // Auto-refresh for active and scheduled rides
            function autoRefreshActiveRides() {
                const currentFilter = '<?php echo $filter; ?>';
                if (currentFilter === 'active' || currentFilter === 'scheduled') {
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
                    case 'cancel_ride':
                        message = 'Are you sure you want to cancel this ride?';
                        break;
                    case 'delete_ride':
                        message = 'Are you sure you want to delete this ride from your history? This action cannot be undone.';
                        break;
                }
                
                if (message && !confirm(message)) {
                    e.preventDefault();
                }
            });
            
            // Star rating functionality
            let currentRating = 0;
            
            $('.rating-star').on('click', function() {
                const rating = $(this).data('rating');
                currentRating = rating;
                $('#selected_rating').val(rating);
                
                // Update star display
                $('.rating-star').each(function() {
                    const starRating = $(this).data('rating');
                    if (starRating <= rating) {
                        $(this).css('color', '#ffc107'); // Gold color for selected stars
                        $(this).removeClass('far').addClass('fas'); // Filled star
                    } else {
                        $(this).css('color', '#ddd'); // Gray color for unselected stars
                        $(this).removeClass('fas').addClass('far'); // Outline star
                    }
                });
                
                // Update rating text
                const ratingTexts = {
                    1: 'Poor',
                    2: 'Fair', 
                    3: 'Good',
                    4: 'Very Good',
                    5: 'Excellent'
                };
                $('#rating-text').text(ratingTexts[rating] || 'Tap to rate');
            });
            
            // Feedback button functionality
            $('.feedback-btn').on('click', function() {
                // Remove active class from all buttons
                $('.feedback-btn').removeClass('btn-primary').addClass('btn-outline-primary');
                
                // Add active class to clicked button
                $(this).removeClass('btn-outline-primary').addClass('btn-primary');
                
                // Set the feedback value
                const feedback = $(this).data('feedback');
                $('#selected_feedback').val(feedback);
                $('#feedback-preview').text(feedback);
            });
            
            // Validate rating form
            $('#ratingForm').on('submit', function(e) {
                if (currentRating === 0) {
                    e.preventDefault();
                    alert('Please select a rating before submitting.');
                    return false;
                }
            });
        });
        
        // Function to open rating modal
        function openRatingModal(bookingId) {
            $('#rating_booking_id').val(bookingId);
            $('#selected_rating').val('');
            $('#selected_feedback').val('');
            currentRating = 0;
            
            // Reset stars
            $('.rating-star').css('color', '#ddd');
            $('.rating-star').removeClass('fas').addClass('far');
            $('#rating-text').text('Tap to rate');
            
            // Reset feedback buttons
            $('.feedback-btn').removeClass('btn-primary').addClass('btn-outline-primary');
            $('#feedback-preview').text('No feedback selected');
            
            $('#ratingModal').modal('show');
        }
    </script>
</body>
</html>