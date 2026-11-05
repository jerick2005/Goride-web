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
$error = '';
$success = '';
$user = [];
$passenger_info = [];
$drivers = [];
$total_rides = 0;
$total_spent = 0;
$distance_traveled = 0;
$average_rating = 5.00;
$unread_notifications_count = 0;
$recent_notifications = [];

// IMPROVED AUTO-CANCEL SCHEDULED RIDES FUNCTIONALITY - CHANGED FROM 7 DAYS TO 24 HOURS
try {
    $conn_auto_cancel = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn_auto_cancel->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get current datetime
    $current_datetime = date('Y-m-d H:i:s');
    
    // Find scheduled rides that have passed their expiry time and are still pending
    // Only check rides where scheduled time has already passed
    $stmt = $conn_auto_cancel->prepare("
        SELECT booking_id, passenger_id, driver_id, scheduled_time
        FROM ride_bookings 
        WHERE is_scheduled = 1 
        AND booking_status = 'pending' 
        AND scheduled_expiry IS NOT NULL 
        AND scheduled_expiry <= :current_datetime
        AND scheduled_time <= :current_datetime
    ");
    $stmt->bindParam(':current_datetime', $current_datetime);
    $stmt->execute();
    $expired_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($expired_rides) > 0) {
        // Update expired rides to cancelled status
        $stmt = $conn_auto_cancel->prepare("
            UPDATE ride_bookings 
            SET booking_status = 'cancelled', 
                cancellation_reason = 'Automatically cancelled: Driver did not respond within scheduled time',
                cancelled_at = NOW()
            WHERE is_scheduled = 1 
            AND booking_status = 'pending' 
            AND scheduled_expiry IS NOT NULL 
            AND scheduled_expiry <= :current_datetime
            AND scheduled_time <= :current_datetime
        ");
        $stmt->bindParam(':current_datetime', $current_datetime);
        $stmt->execute();
        
        // Log the auto-cancellations
        error_log("Auto-cancelled " . count($expired_rides) . " scheduled rides at " . $current_datetime);
    }
    
    $conn_auto_cancel = null; // Close connection
    
} catch (PDOException $e) {
    error_log("Auto-cancellation script error: " . $e->getMessage());
    // Continue with the page even if auto-cancel fails
}

// Handle AJAX fare calculation request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'get_fare') {
    header('Content-Type: application/json');
    
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $pickup_location = $_POST['pickup_location'] ?? '';
        $dropoff_location = $_POST['dropoff_location'] ?? '';
        
        if (!empty($pickup_location) && !empty($dropoff_location)) {
            // Get fare amount from fares table
            $stmt = $conn->prepare("
                SELECT fare_amount FROM fares 
                WHERE from_location = :from_location AND to_location = :to_location
            ");
            $stmt->bindParam(':from_location', $pickup_location);
            $stmt->bindParam(':to_location', $dropoff_location);
            $stmt->execute();
            $fare_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($fare_data) {
                echo json_encode([
                    'success' => true,
                    'fare' => number_format($fare_data['fare_amount'], 2)
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Fare not found for this route'
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Missing location data'
            ]);
        }
    } catch (PDOException $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
    exit();
}

// Handle AJAX request for driver details
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'get_driver_details') {
    header('Content-Type: application/json');
    
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $driver_id = $_POST['driver_id'] ?? '';
        
        if (!empty($driver_id)) {
            // Get basic driver information first
            $stmt = $conn->prepare("
                SELECT 
                    d.*,
                    d.rating as driver_rating
                FROM drivers d
                WHERE d.driver_id = :driver_id
            ");
            $stmt->bindParam(':driver_id', $driver_id);
            $stmt->execute();
            $driver_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($driver_data) {
                // Get driver stats
                $stats_stmt = $conn->prepare("
                    SELECT 
                        COUNT(rb.booking_id) as total_completed_rides,
                        COALESCE(SUM(rb.fare_amount), 0) as total_earnings,
                        COALESCE(AVG(rb.rating), 0) as avg_rating,
                        COUNT(rb.rating) as total_ratings
                    FROM ride_bookings rb
                    WHERE rb.driver_id = :driver_id 
                    AND rb.booking_status = 'completed'
                ");
                $stats_stmt->bindParam(':driver_id', $driver_id);
                $stats_stmt->execute();
                $driver_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
                
                // Get driver's most recent reviews
                $reviews_stmt = $conn->prepare("
                    SELECT rb.*, p.fname as passenger_fname, p.lname as passenger_lname
                    FROM ride_bookings rb
                    JOIN passengers p ON rb.passenger_id = p.passenger_id
                    WHERE rb.driver_id = :driver_id 
                    AND rb.rating IS NOT NULL
                    ORDER BY rb.created_at DESC
                    LIMIT 5
                ");
                $reviews_stmt->bindParam(':driver_id', $driver_id);
                $reviews_stmt->execute();
                $reviews = $reviews_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Get average response time
                $response_stmt = $conn->prepare("
                    SELECT 
                        COALESCE(AVG(TIMESTAMPDIFF(MINUTE, rb.created_at, rb.accepted_at)), 0) as average_response_time
                    FROM ride_bookings rb
                    WHERE rb.driver_id = :driver_id 
                    AND rb.accepted_at IS NOT NULL
                ");
                $response_stmt->bindParam(':driver_id', $driver_id);
                $response_stmt->execute();
                $response_time = $response_stmt->fetch(PDO::FETCH_ASSOC);
                
                // Format the response
                $response = [
                    'success' => true,
                    'driver' => [
                        'driver_id' => $driver_data['driver_id'],
                        'full_name' => $driver_data['fname'] . ' ' . $driver_data['lname'],
                        'fname' => $driver_data['fname'],
                        'lname' => $driver_data['lname'],
                        'email' => $driver_data['email'],
                        'phone' => $driver_data['phone'] ?: 'Not provided',
                        'license_number' => $driver_data['license_number'] ?: 'Not provided',
                        'vehicle_type' => $driver_data['vehicle_type'] ?: 'Not specified',
                        'vehicle_plate' => $driver_data['vehicle_plate'] ?: 'Not provided',
                        'profile_picture' => $driver_data['profile_picture'],
                        'rating' => number_format($driver_data['driver_rating'], 1),
                        'total_rides' => $driver_stats['total_completed_rides'] ?? 0,
                        'total_earnings' => number_format($driver_stats['total_earnings'] ?? 0, 2),
                        'avg_rating' => number_format($driver_stats['avg_rating'] ?? 0, 1),
                        'total_ratings' => $driver_stats['total_ratings'] ?? 0,
                        'joined_date' => date('M Y', strtotime($driver_data['created_at'])),
                        'online_status' => $driver_data['online_status'] ? 'Online' : 'Offline',
                        'response_time' => $response_time['average_response_time'] ? round($response_time['average_response_time']) . ' mins' : 'N/A'
                    ],
                    'reviews' => $reviews
                ];
                
                echo json_encode($response);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'Driver not found'
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Driver ID is required'
            ]);
        }
    } catch (PDOException $e) {
        error_log("Driver profile AJAX error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
    exit();
}

// Handle notification actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        if (isset($_POST['mark_all_read_notifications'])) {
            $stmt = $conn->prepare("UPDATE passenger_notifications SET is_read = 1 WHERE passenger_id = :passenger_id AND is_read = 0");
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
        }
        
        if (isset($_POST['mark_as_read_notification'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE passenger_notifications SET is_read = 1 WHERE id = :id AND passenger_id = :passenger_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM passenger_notifications WHERE passenger_id = :passenger_id");
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->execute();
        }
    } catch (PDOException $e) {
        error_log("Notification action error: " . $e->getMessage());
    }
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
    
    // Get available drivers - Only check online_status (ONLY SHOW ONLINE DRIVERS)
    $stmt = $conn->prepare("
        SELECT * FROM drivers 
        WHERE online_status = 1
    ");
    $stmt->execute();
    $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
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
    $average_rating = $passenger_info['rating'];
    
    // Check if passenger has any pending ride requests
    $stmt = $conn->prepare("
        SELECT COUNT(*) as pending_requests 
        FROM ride_bookings 
        WHERE passenger_id = :passenger_id 
        AND booking_status = 'pending'
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $pending_requests = $stmt->fetch(PDO::FETCH_ASSOC)['pending_requests'];
    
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
    
    // Handle ride request form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_ride'])) {
        $driver_id = $_POST['driver_id'];
        $pickup_location = $_POST['pickup_location'];
        $dropoff_location = $_POST['dropoff_location'];
        $passenger_id = $_SESSION['user_id'];
        $is_scheduled = isset($_POST['is_scheduled']) ? 1 : 0;
        $scheduled_time = $_POST['scheduled_time'] ?? null;
        
        // Check if passenger already has a pending request
        if ($pending_requests > 0) {
            $error = "You already have a pending ride request. Please wait for driver response or cancel your current request before requesting another ride.";
        } else {
            // Validate scheduled time if it's a scheduled ride
            if ($is_scheduled && $scheduled_time) {
                $scheduled_datetime = new DateTime($scheduled_time);
                $current_datetime = new DateTime();
                $min_scheduled_time = (new DateTime())->modify('+30 minutes');
                
                // Check if scheduled time is at least 30 minutes in the future
                if ($scheduled_datetime < $min_scheduled_time) {
                    $error = "Scheduled rides must be at least 30 minutes in the future.";
                }
                
                // CHANGED: Check if scheduled time is not more than 24 hours in the future (was 7 days)
                $max_scheduled_time = (new DateTime())->modify('+24 hours'); // Changed from +7 days
                if ($scheduled_datetime > $max_scheduled_time) {
                    $error = "Scheduled rides cannot be more than 24 hours in advance."; // Updated error message
                }
            }
            
            // If no validation errors, proceed with booking
            if (empty($error)) {
                // Get fare amount from fares table
                $stmt = $conn->prepare("
                    SELECT fare_amount FROM fares 
                    WHERE from_location = :from_location AND to_location = :to_location
                ");
                $stmt->bindParam(':from_location', $pickup_location);
                $stmt->bindParam(':to_location', $dropoff_location);
                $stmt->execute();
                $fare_data = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($fare_data) {
                    $fare_amount = $fare_data['fare_amount'];
                    $payment_method = $passenger_info['preferred_payment_method'] ?? 'cash';
                    
                    // Calculate scheduled expiry (15 minutes after scheduled time for scheduled rides)
                    $scheduled_expiry = null;
                    if ($is_scheduled && $scheduled_time) {
                        $scheduled_datetime = new DateTime($scheduled_time);
                        $scheduled_datetime->modify('+15 minutes'); // Increased from 5 to 15 minutes
                        $scheduled_expiry = $scheduled_datetime->format('Y-m-d H:i:s');
                    }
                    
                    // FIX: Insert ride booking WITHOUT driver_id initially
                    // The driver will be assigned when they accept the ride
                    $stmt = $conn->prepare("
                        INSERT INTO ride_bookings (passenger_id, pickup_location, dropoff_location, fare_amount, payment_method, booking_status, payment_status, is_scheduled, scheduled_time, scheduled_expiry, created_at)
                        VALUES (:passenger_id, :pickup_location, :dropoff_location, :fare_amount, :payment_method, 'pending', 'pending', :is_scheduled, :scheduled_time, :scheduled_expiry, NOW())
                    ");
                    
                    $stmt->bindParam(':passenger_id', $passenger_id);
                    $stmt->bindParam(':pickup_location', $pickup_location);
                    $stmt->bindParam(':dropoff_location', $dropoff_location);
                    $stmt->bindParam(':fare_amount', $fare_amount);
                    $stmt->bindParam(':payment_method', $payment_method);
                    $stmt->bindParam(':is_scheduled', $is_scheduled);
                    $stmt->bindParam(':scheduled_time', $scheduled_time);
                    $stmt->bindParam(':scheduled_expiry', $scheduled_expiry);
                    
                    if ($stmt->execute()) {
                        $booking_id = $conn->lastInsertId();
                        
                        // Store the selected driver ID in a separate table for tracking
                        // This allows us to notify the specific driver without assigning the ride yet
                        $stmt = $conn->prepare("
                            INSERT INTO ride_invitations (booking_id, driver_id, passenger_id, status, created_at)
                            VALUES (:booking_id, :driver_id, :passenger_id, 'sent', NOW())
                        ");
                        $stmt->bindParam(':booking_id', $booking_id);
                        $stmt->bindParam(':driver_id', $driver_id);
                        $stmt->bindParam(':passenger_id', $passenger_id);
                        $stmt->execute();
                        
                        if ($is_scheduled && $scheduled_time) {
                            $_SESSION['success'] = "Ride scheduled successfully! Your driver will be notified 15 minutes before the scheduled time.";
                        } else {
                            $_SESSION['success'] = "Ride requested successfully! The driver will be notified.";
                        }
                        
                        header("Location: history.php?filter=active");
                        exit();
                    } else {
                        $error = "Failed to request ride. Please try again.";
                    }
                } else {
                    $error = "Fare information not found for this route. Please contact support.";
                }
            }
        }
    }
    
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

// Function to get driver avatar HTML
function getDriverAvatar($driver, $size = 'small') {
    $class = $size === 'small' ? 'driver-avatar-small' : 'driver-avatar';
    
    if (!empty($driver['profile_picture']) && file_exists($driver['profile_picture'])) {
        return '<div class="' . $class . '"><img src="' . htmlspecialchars($driver['profile_picture']) . '" alt="' . htmlspecialchars($driver['fname'] . ' ' . $driver['lname']) . '"></div>';
    } else {
        $initials = getInitials($driver['fname'], $driver['lname']);
        return '<div class="' . $class . '"><span>' . $initials . '</span></div>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Passenger Dashboard</title>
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
        
        body.dark-mode .stat-card {
            background: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .stat-info h3 {
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .stat-info p {
            color: var(--text-muted-dark);
        }
        
        body.dark-mode .card {
            background: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .card-header {
            background-color: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border-bottom: 1px solid var(--border-dark);
        }
        
        body.dark-mode .driver-item {
            border-bottom: 1px solid var(--border-dark);
        }
        
        body.dark-mode .driver-item:hover {
            background-color: var(--bg-dark);
        }
        
        body.dark-mode .driver-details h5 {
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .driver-details p {
            color: var(--text-muted-dark);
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
        
        body.dark-mode .alert-warning {
            background-color: #3d2e0d;
            color: #fbbf24;
            border: 1px solid #713f12;
        }
        
        body.dark-mode .alert-info {
            background-color: #0d2538;
            color: #60a5fa;
            border: 1px solid #1e3a5f;
        }
        
        body.dark-mode .btn-cancel {
            background-color: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .btn-cancel:hover {
            background-color: var(--border-dark);
        }
        
        body.dark-mode .btn-secondary {
            background-color: var(--bg-card-dark);
            border-color: var(--border-dark);
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .btn-secondary:hover {
            background-color: var(--border-dark);
            border-color: var(--border-dark);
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
        
        body.dark-mode .driver-info-card {
            background-color: var(--bg-dark);
            border-left: 4px solid var(--primary);
        }
        
        body.dark-mode .schedule-section {
            background-color: var(--bg-dark);
            border: 1px solid var(--border-dark);
        }
        
        body.dark-mode .fare-display {
            background-color: rgba(66, 133, 244, 0.2);
            color: var(--primary-light);
        }
        
        body.dark-mode .schedule-note {
            background-color: rgba(255, 159, 67, 0.2);
            border-left: 4px solid var(--secondary);
            color: var(--text-muted-dark);
        }
        
        /* FIXED: Non-scrollable Sidebar Styles */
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
        
        /* Notification Button Styles */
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
        
        body.dark-mode .notification-btn {
            background: var(--bg-card-dark);
            color: var(--primary-light);
        }
        
        body.dark-mode .notification-badge {
            background: #ef4444;
        }
        
        /* Notification Panel Styles */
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
            background: var(--bg-card-dark);
            border-color: var(--border-dark);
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
            border-bottom-color: var(--border-dark);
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
            border-bottom-color: var(--border-dark);
        }
        
        .notification-item:hover {
            background: #f8fafc;
        }
        
        body.dark-mode .notification-item:hover {
            background: var(--bg-dark);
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
            color: var(--text-dark-mode);
        }
        
        .notification-message {
            color: var(--gray);
            font-size: 13px;
            line-height: 1.4;
        }
        
        body.dark-mode .notification-message {
            color: var(--text-muted-dark);
        }
        
        .notification-time {
            font-size: 11px;
            color: var(--gray);
            margin-top: 4px;
        }
        
        body.dark-mode .notification-time {
            color: var(--text-muted-dark);
        }
        
        .notification-footer {
            padding: 15px 20px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
        }
        
        body.dark-mode .notification-footer {
            border-top-color: var(--border-dark);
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
        
        body.dark-mode .no-notifications {
            color: var(--text-muted-dark);
        }
        
        .no-notifications i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        body.dark-mode .no-notifications i {
            color: var(--border-dark);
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
        
        /* Driver Item Styles with Avatar */
        .driver-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            transition: var(--transition);
        }
        
        .driver-item:hover {
            background-color: #f9f9f9;
        }
        
        .driver-item:last-child {
            border-bottom: none;
        }
        
        .driver-avatar-small {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            margin-right: 15px;
            overflow: hidden;
            flex-shrink: 0;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .driver-avatar-small:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }
        
        .driver-avatar-small img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .driver-details {
            flex: 1;
            cursor: pointer;
        }
        
        .driver-details:hover h5 {
            color: var(--primary);
        }
        
        .driver-details h5 {
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark);
            transition: color 0.2s ease;
        }
        
        .driver-details p {
            color: var(--text-light);
            margin: 0;
            font-size: 0.9rem;
        }
        
        .driver-rating {
            font-weight: 700;
            color: var(--primary);
        }
        
        .btn-primary {
            background-color: var(--primary);
            border-color: var(--primary);
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(66, 133, 244, 0.3);
        }
        
        .btn-outline-secondary {
            border-radius: var(--element-radius);
            padding: 10px 20px;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-outline-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .alert-info {
            background-color: rgba(66, 133, 244, 0.1);
            border-color: rgba(66, 133, 244, 0.2);
            color: var(--primary-dark);
            border-radius: var(--element-radius);
        }
        
        /* Request Ride Modal Styles */
        .request-ride-modal .modal-content {
            border-radius: var(--card-radius);
            overflow: hidden;
        }
        
        .request-ride-modal .modal-header {
            background: linear-gradient(120deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        
        .request-ride-modal .modal-body {
            padding: 25px;
            max-height: 70vh;
            overflow-y: auto;
        }
        
        .request-ride-modal .form-label {
            font-weight: 500;
            color: var(--dark);
            margin-bottom: 8px;
        }
        
        body.dark-mode .request-ride-modal .form-label {
            color: var(--text-dark-mode);
        }
        
        .request-ride-modal .form-control {
            border-radius: var(--element-radius);
            padding: 12px 15px;
            border: 1px solid #e0e0e0;
            transition: var(--transition);
        }
        
        .request-ride-modal .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 0.2rem rgba(66, 133, 244, 0.25);
        }
        
        .fare-display {
            background-color: rgba(66, 133, 244, 0.1);
            padding: 12px 15px;
            border-radius: var(--element-radius);
            font-weight: 600;
            color: var(--primary-dark);
        }
        
        /* Driver Info Styles */
        .driver-info-card {
            background-color: #f8f9fa;
            border-radius: var(--element-radius);
            padding: 15px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary);
        }
        
        .driver-info-header {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .driver-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            margin-right: 15px;
            overflow: hidden;
        }
        
        .driver-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .driver-info-details h5 {
            margin: 0;
            font-weight: 600;
        }
        
        .driver-info-details p {
            margin: 0;
            color: var(--text-light);
            font-size: 0.9rem;
        }
        
        .driver-contact-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        
        .contact-item {
            display: flex;
            align-items: center;
            font-size: 0.9rem;
        }
        
        .contact-item i {
            margin-right: 8px;
            color: var(--primary);
            width: 16px;
        }
        
        /* Schedule Section Styles */
        .schedule-section {
            background-color: #f8f9fa;
            border-radius: var(--element-radius);
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
        }
        
        .schedule-toggle {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            cursor: pointer;
        }
        
        .schedule-toggle input {
            margin-right: 10px;
        }
        
        .schedule-fields {
            display: none;
            animation: fadeIn 0.3s ease;
        }
        
        .schedule-fields.show {
            display: block;
        }
        
        .schedule-note {
            background-color: rgba(255, 159, 67, 0.1);
            border-left: 4px solid var(--secondary);
            padding: 10px 15px;
            border-radius: 4px;
            margin-top: 10px;
            font-size: 0.85rem;
            color: var(--text-light);
        }
        
        /* Enhanced Driver Profile Modal Styles */
        .driver-profile-modal .modal-content {
            border-radius: var(--card-radius);
            overflow: hidden;
            max-width: 900px;
            border: none;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        
        .driver-profile-modal .modal-header {
            background: linear-gradient(120deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 25px 30px;
            border-bottom: none;
            position: relative;
            overflow: hidden;
        }
        
        .driver-profile-modal .modal-header::after {
            content: "";
            position: absolute;
            bottom: -50px;
            right: -50px;
            width: 150px;
            height: 150px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        
        .driver-profile-modal .modal-header .btn-close {
            filter: invert(1);
            opacity: 0.8;
        }
        
        .driver-profile-modal .modal-header .btn-close:hover {
            opacity: 1;
        }
        
        .driver-profile-modal .modal-body {
            padding: 0;
            max-height: 80vh;
            overflow-y: auto;
            background: #fff;
        }
        
        body.dark-mode .driver-profile-modal .modal-body {
            background: var(--bg-card-dark);
        }
        
        .driver-profile-container {
            display: flex;
            flex-direction: column;
        }
        
        .driver-profile-header {
            background: linear-gradient(120deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 40px;
            display: flex;
            align-items: center;
            border-bottom: 1px solid #dee2e6;
            position: relative;
        }
        
        body.dark-mode .driver-profile-header {
            background: linear-gradient(120deg, var(--bg-card-dark) 0%, var(--bg-dark) 100%);
            border-bottom-color: var(--border-dark);
        }
        
        .driver-profile-avatar {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3.5rem;
            font-weight: bold;
            margin-right: 35px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            border: 5px solid white;
        }
        
        body.dark-mode .driver-profile-avatar {
            border-color: var(--bg-card-dark);
        }
        
        .driver-profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .driver-profile-info {
            flex: 1;
        }
        
        .driver-profile-info h3 {
            font-size: 2.2rem;
            font-weight: 800;
            margin-bottom: 8px;
            color: var(--dark);
            letter-spacing: -0.5px;
        }
        
        body.dark-mode .driver-profile-info h3 {
            color: var(--text-dark-mode);
        }
        
        .driver-profile-info .driver-tagline {
            color: var(--text-light);
            font-size: 1.1rem;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        body.dark-mode .driver-profile-info .driver-tagline {
            color: var(--text-muted-dark);
        }
        
        .driver-status-badge {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .status-online {
            background-color: rgba(46, 204, 113, 0.2);
            color: #27ae60;
        }
        
        .status-offline {
            background-color: rgba(189, 195, 199, 0.2);
            color: #7f8c8d;
        }
        
        .driver-profile-stats {
            display: flex;
            gap: 20px;
            margin-top: 15px;
            flex-wrap: wrap;
        }
        
        .driver-stat {
            text-align: center;
            padding: 15px 20px;
            background: white;
            border-radius: var(--card-radius);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            min-width: 120px;
            transition: all 0.3s ease;
        }
        
        .driver-stat:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        }
        
        body.dark-mode .driver-stat {
            background: var(--bg-card-dark);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }
        
        body.dark-mode .driver-stat:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
        }
        
        .driver-stat-value {
            font-size: 2rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 5px;
            line-height: 1;
        }
        
        .driver-stat-label {
            font-size: 0.9rem;
            color: var(--text-light);
            font-weight: 500;
        }
        
        body.dark-mode .driver-stat-label {
            color: var(--text-muted-dark);
        }
        
        .driver-profile-content {
            display: flex;
            padding: 40px;
            gap: 40px;
        }
        
        .driver-info-section {
            flex: 1;
        }
        
        .driver-reviews-section {
            flex: 1;
            max-width: 400px;
        }
        
        .info-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
            border: none;
            transition: all 0.3s ease;
        }
        
        .info-card:hover {
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }
        
        body.dark-mode .info-card {
            background: var(--bg-card-dark);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }
        
        body.dark-mode .info-card:hover {
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.4);
        }
        
        .info-card h4 {
            font-weight: 700;
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.2rem;
            padding-bottom: 15px;
            border-bottom: 2px solid rgba(66, 133, 244, 0.2);
        }
        
        body.dark-mode .info-card h4 {
            color: var(--text-dark-mode);
            border-bottom-color: rgba(66, 133, 244, 0.3);
        }
        
        .info-card h4 i {
            color: var(--primary);
            font-size: 1.3rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .info-label {
            font-size: 0.85rem;
            color: var(--text-light);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        body.dark-mode .info-label {
            color: var(--text-muted-dark);
        }
        
        .info-value {
            font-weight: 600;
            color: var(--dark);
            font-size: 1.05rem;
        }
        
        body.dark-mode .info-value {
            color: var(--text-dark-mode);
        }
        
        .reviews-list {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }
        
        .reviews-list::-webkit-scrollbar {
            width: 6px;
        }
        
        .reviews-list::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .reviews-list::-webkit-scrollbar-thumb {
            background: var(--primary-light);
            border-radius: 10px;
        }
        
        .reviews-list::-webkit-scrollbar-thumb:hover {
            background: var(--primary);
        }
        
        .review-item {
            background: white;
            border-radius: var(--card-radius);
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.05);
            border-left: 4px solid var(--primary);
            transition: all 0.3s ease;
        }
        
        .review-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        body.dark-mode .review-item {
            background: var(--bg-card-dark);
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
        }
        
        body.dark-mode .review-item:hover {
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
        }
        
        .review-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .review-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            margin-right: 15px;
            font-size: 1rem;
            flex-shrink: 0;
        }
        
        .reviewer-info {
            flex: 1;
        }
        
        .reviewer-name {
            font-weight: 700;
            color: var(--dark);
            font-size: 1.05rem;
        }
        
        body.dark-mode .reviewer-name {
            color: var(--text-dark-mode);
        }
        
        .review-date {
            font-size: 0.8rem;
            color: var(--text-light);
            margin-top: 3px;
        }
        
        body.dark-mode .review-date {
            color: var(--text-muted-dark);
        }
        
        .review-rating {
            color: #ffc107;
            font-size: 1rem;
        }
        
        .review-comment {
            color: var(--text-dark);
            font-size: 0.95rem;
            line-height: 1.6;
            font-style: italic;
        }
        
        body.dark-mode .review-comment {
            color: var(--text-dark-mode);
        }
        
        .no-reviews {
            text-align: center;
            padding: 50px 20px;
            color: var(--text-light);
        }
        
        body.dark-mode .no-reviews {
            color: var(--text-muted-dark);
        }
        
        .no-reviews i {
            font-size: 3.5rem;
            margin-bottom: 20px;
            color: #dee2e6;
            opacity: 0.5;
        }
        
        body.dark-mode .no-reviews i {
            color: var(--border-dark);
        }
        
        .no-reviews p {
            font-size: 1.1rem;
            margin-bottom: 10px;
        }
        
        .view-profile-btn {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
            padding: 6px 15px;
            border-radius: var(--element-radius);
            font-size: 0.85rem;
            cursor: pointer;
            transition: var(--transition);
            margin-left: 10px;
        }
        
        .view-profile-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .driver-profile-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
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
        
        .driver-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .profile-hint {
            font-size: 0.8rem;
            color: var(--text-light);
            margin-top: 5px;
            font-style: italic;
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
            
            .driver-profile-content {
                flex-direction: column;
            }
            
            .driver-reviews-section {
                max-width: 100%;
            }
            
            .driver-profile-header {
                flex-direction: column;
                text-align: center;
                padding: 30px 20px;
            }
            
            .driver-profile-avatar {
                margin-right: 0;
                margin-bottom: 25px;
                width: 120px;
                height: 120px;
                font-size: 2.5rem;
            }
            
            .driver-profile-stats {
                justify-content: center;
                flex-wrap: wrap;
            }
            
            .driver-stat {
                min-width: 100px;
                padding: 12px 15px;
            }
            
            .driver-stat-value {
                font-size: 1.7rem;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .driver-actions {
                flex-direction: column;
                width: 100%;
            }
            
            .driver-actions .btn {
                width: 100%;
                text-align: center;
            }
            
            /* Notification panel responsive */
            .notification-panel {
                width: 350px;
                right: 20px;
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
            
            .driver-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .driver-avatar-small {
                margin-bottom: 10px;
            }
            
            .driver-actions {
                margin-top: 15px;
                width: 100%;
                align-items: stretch;
            }
            
            .driver-actions .btn {
                width: 100%;
            }
            
            .driver-contact-info {
                grid-template-columns: 1fr;
            }
            
            .driver-profile-modal .modal-dialog {
                margin: 10px;
            }
            
            .driver-profile-content {
                padding: 20px;
            }
            
            .driver-profile-header {
                padding: 30px 20px;
            }
            
            /* Notification panel responsive */
            .notification-panel {
                width: 300px;
                right: 10px;
                top: 80px;
            }
            
            .notification-btn {
                top: 20px;
                right: 20px;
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
                    <a href="dashboard.php" class="nav-link active">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="map.php" class="nav-link ">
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
                        <button type="submit" name="mark_all_read_notifications" class="notification-action-btn" title="Mark all as read">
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
                                    <button type="submit" name="mark_as_read_notification" class="notification-action-btn" title="Mark as read">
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
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1>Passenger Dashboard</h1>
            <p>Welcome back, <?php echo htmlspecialchars($passenger_info['fname']); ?>! Ready for your next adventure?</p>
            <div class="welcome-badge">
                <i class="fas fa-map-marker-alt"></i> Currently in Jasaan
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
                    <i class="fas fa-road"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $total_rides * 5; ?> km</h3>
                    <p>Distance Traveled</p>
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
        </div>
        
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <span>Available Drivers</span>
                            
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if ($pending_requests > 0): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                You have a pending ride request. Please wait for driver response or cancel your current request before requesting another ride.
                                <div class="mt-2">
                                    <a href="history.php?filter=active" class="btn btn-sm btn-primary">View Active Requests</a>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (count($drivers) > 0): ?>
                            <?php foreach ($drivers as $driver): ?>
                                <div class="driver-item">
                                    <!-- Clickable Avatar for Profile View -->
                                    <div class="driver-avatar-small view-driver-profile-btn" 
                                         data-driver-id="<?php echo $driver['driver_id']; ?>"
                                         data-driver-name="<?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?>"
                                         data-driver-phone="<?php echo !empty($driver['phone']) ? htmlspecialchars($driver['phone']) : 'Not provided'; ?>"
                                         data-driver-email="<?php echo htmlspecialchars($driver['email']); ?>"
                                         data-driver-vehicle="<?php echo htmlspecialchars($driver['vehicle_type'] . ' (' . $driver['vehicle_plate'] . ')'); ?>"
                                         data-driver-rating="<?php echo $driver['rating']; ?>"
                                         data-driver-rides="<?php echo $driver['total_rides']; ?>"
                                         data-driver-avatar="<?php echo !empty($driver['profile_picture']) ? htmlspecialchars($driver['profile_picture']) : ''; ?>"
                                         data-driver-initials="<?php echo getInitials($driver['fname'], $driver['lname']); ?>">
                                        <?php if (!empty($driver['profile_picture'])): ?>
                                            <img src="<?php echo htmlspecialchars($driver['profile_picture']); ?>" alt="<?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?>">
                                        <?php else: ?>
                                            <span><?php echo getInitials($driver['fname'], $driver['lname']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Clickable Driver Details for Profile View -->
                                    <div class="driver-details view-driver-profile-btn"
                                         data-driver-id="<?php echo $driver['driver_id']; ?>"
                                         data-driver-name="<?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?>"
                                         data-driver-phone="<?php echo !empty($driver['phone']) ? htmlspecialchars($driver['phone']) : 'Not provided'; ?>"
                                         data-driver-email="<?php echo htmlspecialchars($driver['email']); ?>"
                                         data-driver-vehicle="<?php echo htmlspecialchars($driver['vehicle_type'] . ' (' . $driver['vehicle_plate'] . ')'); ?>"
                                         data-driver-rating="<?php echo $driver['rating']; ?>"
                                         data-driver-rides="<?php echo $driver['total_rides']; ?>"
                                         data-driver-avatar="<?php echo !empty($driver['profile_picture']) ? htmlspecialchars($driver['profile_picture']) : ''; ?>"
                                         data-driver-initials="<?php echo getInitials($driver['fname'], $driver['lname']); ?>">
                                        <h5><?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?></h5>
                                        <p>
                                            <i class="fas fa-motorcycle me-2"></i><?php echo htmlspecialchars($driver['vehicle_type']); ?> • 
                                            <i class="fas fa-tag me-2"></i><?php echo htmlspecialchars($driver['vehicle_plate']); ?> • 
                                            <i class="fas fa-star text-warning me-2"></i><?php echo $driver['rating']; ?>
                                        </p>
                                        <div class="profile-hint">Click to view full profile</div>
                                    </div>
                                    <div class="driver-actions">
                                        <?php if ($pending_requests > 0): ?>
                                            <button class="btn btn-secondary" disabled>
                                                <i class="fas fa-clock me-2"></i> Request Pending
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-primary request-ride-btn" 
                                                    data-driver-id="<?php echo $driver['driver_id']; ?>"
                                                    data-driver-name="<?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?>"
                                                    data-driver-phone="<?php echo !empty($driver['phone']) ? htmlspecialchars($driver['phone']) : 'Not provided'; ?>"
                                                    data-driver-email="<?php echo htmlspecialchars($driver['email']); ?>"
                                                    data-driver-vehicle="<?php echo htmlspecialchars($driver['vehicle_type'] . ' (' . $driver['vehicle_plate'] . ')'); ?>"
                                                    data-driver-rating="<?php echo $driver['rating']; ?>"
                                                    data-driver-rides="<?php echo $driver['total_rides']; ?>"
                                                    data-driver-avatar="<?php echo !empty($driver['profile_picture']) ? htmlspecialchars($driver['profile_picture']) : ''; ?>"
                                                    data-driver-initials="<?php echo getInitials($driver['fname'], $driver['lname']); ?>">
                                                <i class="fas fa-motorcycle me-2"></i> Request Ride
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-motorcycle text-muted" style="font-size: 3rem;"></i>
                                <h4 class="mt-3">No drivers available at the moment</h4>
                                <p>Please check back later or try again in a few minutes.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Request Ride Modal -->
    <div class="modal fade request-ride-modal" id="requestRideModal" tabindex="-1" aria-labelledby="requestRideModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="requestRideModalLabel">Request a Ride</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="rideRequestForm" method="POST" action="">
                    <input type="hidden" name="request_ride" value="1">
                    <input type="hidden" id="selectedDriverId" name="driver_id">
                    <div class="modal-body">
                        <!-- Driver Information Card -->
                        <div class="driver-info-card">
                            <div class="driver-info-header">
                                <div class="driver-avatar" id="driverAvatarModal">
                                    <!-- Avatar will be populated by JavaScript -->
                                </div>
                                <div class="driver-info-details">
                                    <h5 id="selectedDriverNameModal">Select a driver first</h5>
                                    <p id="driverVehicleModal">Vehicle information will appear here</p>
                                </div>
                            </div>
                            <div class="driver-contact-info">
                                <div class="contact-item">
                                    <i class="fas fa-phone"></i>
                                    <span id="driverPhoneModal">Not available</span>
                                </div>
                                <div class="contact-item">
                                    <i class="fas fa-envelope"></i>
                                    <span id="driverEmailModal">Not available</span>
                                </div>
                                <div class="contact-item">
                                    <i class="fas fa-star"></i>
                                    <span id="driverRatingModal">No rating</span>
                                </div>
                                <div class="contact-item">
                                    <i class="fas fa-motorcycle"></i>
                                    <span id="driverRidesModal">0 rides</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="pickupLocation" class="form-label">From</label>
                            <select class="form-control" id="pickupLocation" name="pickup_location" required>
                                <option value="Jasaan Lower" selected>Jasaan Lower</option>
                                <option value="Punta Gorda">Punta Gorda</option>
                                <option value="San Antonio">San Antonio</option>
                                <option value="Jampason">Jampason</option>
                                <option value="Bobontugan">Bobontugan</option>
                                <option value="Kimaya">Kimaya</option>
                                <option value="Solana Upper">Solana Upper</option>
                                <option value="Solana Lower">Solana Lower</option>
                                <option value="Aplaya">Aplaya</option>
                                <option value="Corrales">Corrales</option>
                                <option value="Danao">Danao</option>
                                <option value="I.S. Cruz">I.S. Cruz</option>
                                <option value="Luz Banzon">Luz Banzon</option>
                                <option value="Natubo">Natubo</option>
                                <option value="San Isidro">San Isidro</option>
                                <option value="San Nicolas">San Nicolas</option>
                                <option value="Upper Jasaan">Upper Jasaan</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="dropoffLocation" class="form-label">To</label>
                            <select class="form-control" id="dropoffLocation" name="dropoff_location" required>
                                <option value="">Select destination</option>
                                <option value="Jasaan Lower">Jasaan Lower</option>
                                <option value="Punta Gorda">Punta Gorda</option>
                                <option value="San Antonio">San Antonio</option>
                                <option value="Jampason">Jampason</option>
                                <option value="Bobontugan">Bobontugan</option>
                                <option value="Kimaya">Kimaya</option>
                                <option value="Solana Upper">Solana Upper</option>
                                <option value="Solana Lower">Solana Lower</option>
                                <option value="Aplaya">Aplaya</option>
                                <option value="Corrales">Corrales</option>
                                <option value="Danao">Danao</option>
                                <option value="I.S. Cruz">I.S. Cruz</option>
                                <option value="Luz Banzon">Luz Banzon</option>
                                <option value="Natubo">Natubo</option>
                                <option value="San Isidro">San Isidro</option>
                                <option value="San Nicolas">San Nicolas</option>
                                <option value="Upper Jasaan">Upper Jasaan</option>
                            </select>
                        </div>
                        
                        <!-- Schedule Section -->
                        <div class="schedule-section">
                            <div class="schedule-toggle">
                                <input type="checkbox" id="isScheduled" name="is_scheduled" value="1">
                                <label for="isScheduled" class="form-label mb-0">
                                    <i class="fas fa-clock me-2"></i>Schedule this ride for later
                                </label>
                            </div>
                            
                            <div class="schedule-fields" id="scheduleFields">
                                <div class="mb-3">
                                    <label for="scheduledTime" class="form-label">Schedule Time</label>
                                    <input type="datetime-local" class="form-control" id="scheduledTime" name="scheduled_time" min="<?php echo date('Y-m-d\TH:i'); ?>">
                                </div>
                                <div class="schedule-note">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <!-- CHANGED: Updated message from 7 days to 24 hours -->
                                    Scheduled rides must be at least 30 minutes in the future and within 24 hours. Your ride will be automatically cancelled if there's no response within 15 minutes of the scheduled time.
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Estimated Fare</label>
                            <div class="fare-display">₱<span id="estimatedFare">0.00</span></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-logout">Request Ride</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Enhanced Driver Profile Modal -->
    <div class="modal fade driver-profile-modal" id="driverProfileModal" tabindex="-1" aria-labelledby="driverProfileModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="driverProfileModalLabel">Driver Profile</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="driver-profile-container">
                        <!-- Header section will be populated by JavaScript -->
                        <div class="driver-profile-header" id="driverProfileHeader">
                            <div class="driver-profile-avatar" id="driverProfileAvatar">
                                <span>DR</span>
                            </div>
                            <div class="driver-profile-info">
                                <h3 id="driverProfileName">Driver Name</h3>
                                <div class="driver-status-badge status-online" id="driverStatusBadge">Online</div>
                                <p class="driver-tagline" id="driverTagline">Safe and reliable driver</p>
                                <div class="driver-profile-stats" id="driverProfileStats">
                                    <!-- Stats will be populated by JavaScript -->
                                </div>
                            </div>
                        </div>
                        
                        <!-- Content section -->
                        <div class="driver-profile-content">
                            <!-- Left column: Driver Information -->
                            <div class="driver-info-section">
                                <div class="info-card">
                                    <h4><i class="fas fa-user-circle"></i> Personal Information</h4>
                                    <div class="info-grid" id="personalInfoGrid">
                                        <!-- Personal info will be populated by JavaScript -->
                                    </div>
                                </div>
                                
                                <div class="info-card">
                                    <h4><i class="fas fa-car"></i> Vehicle Information</h4>
                                    <div class="info-grid" id="vehicleInfoGrid">
                                        <!-- Vehicle info will be populated by JavaScript -->
                                    </div>
                                </div>
                                
                                <div class="info-card">
                                    <h4><i class="fas fa-chart-line"></i> Performance</h4>
                                    <div class="info-grid" id="performanceGrid">
                                        <!-- Performance info will be populated by JavaScript -->
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Right column: Reviews -->
                            <div class="driver-reviews-section">
                                <div class="info-card">
                                    <h4><i class="fas fa-star"></i> Passenger Reviews</h4>
                                    <div class="reviews-list" id="reviewsList">
                                        <!-- Reviews will be populated by JavaScript -->
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="driver-profile-actions">
                        <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-logout" id="requestRideFromProfileBtn">
                            <i class="fas fa-motorcycle me-2"></i>Request Ride
                        </button>
                    </div>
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

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        $(document).ready(function() {
            // Check for saved dark mode preference
            const isDarkMode = localStorage.getItem('darkMode') === 'true';
            const body = $('body');
            
            // Apply dark mode if previously enabled
            if (isDarkMode) {
                body.addClass('dark-mode');
            }
            
            // Toggle sidebar on mobile
            $('#sidebarToggle').on('click', function() {
                $('.sidebar, .main-content').toggleClass('active');
            });
            
            // Add active class to clicked nav item
            $('.nav-link').on('click', function() {
                $('.nav-link').removeClass('active');
                $(this).addClass('active');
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

            if (notificationBtn && notificationPanel) {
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
            }
            
            // Toggle schedule fields
            $('#isScheduled').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#scheduleFields').addClass('show');
                    // Set minimum datetime to 30 minutes from now
                    const now = new Date();
                    const minDateTime = new Date(now.getTime() + 30 * 60000).toISOString().slice(0, 16);
                    $('#scheduledTime').attr('min', minDateTime);
                    // Set default to 1 hour from now
                    const defaultDateTime = new Date(now.getTime() + 60 * 60000).toISOString().slice(0, 16);
                    $('#scheduledTime').val(defaultDateTime);
                } else {
                    $('#scheduleFields').removeClass('show');
                    $('#scheduledTime').val('');
                }
            });
            
            // Function to calculate fare based on locations
            function calculateFare(pickup, dropoff) {
                if (!pickup || !dropoff) {
                    $('#estimatedFare').text('0.00');
                    return;
                }
                
                // Make AJAX call to get fare from the same page
                $.ajax({
                    url: '', // Current page
                    type: 'POST',
                    data: {
                        ajax_request: 'get_fare',
                        pickup_location: pickup,
                        dropoff_location: dropoff
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#estimatedFare').text(response.fare);
                        } else {
                            $('#estimatedFare').text('0.00');
                            console.log('Fare not found for this route');
                        }
                    },
                    error: function() {
                        $('#estimatedFare').text('0.00');
                        console.log('Error calculating fare');
                    }
                });
            }
            
            // Calculate fare when pickup or dropoff location changes
            $('#pickupLocation, #dropoffLocation').on('change', function() {
                const pickup = $('#pickupLocation').val();
                const dropoff = $('#dropoffLocation').val();
                
                if (pickup && dropoff) {
                    calculateFare(pickup, dropoff);
                } else {
                    $('#estimatedFare').text('0.00');
                }
            });
            
            // Also calculate fare when modal is shown with pre-filled data
            $('#requestRideModal').on('show.bs.modal', function() {
                const pickup = $('#pickupLocation').val();
                const dropoff = $('#dropoffLocation').val();
                
                if (pickup && dropoff) {
                    calculateFare(pickup, dropoff);
                }
                
                // Reset schedule fields
                $('#isScheduled').prop('checked', false);
                $('#scheduleFields').removeClass('show');
                $('#scheduledTime').val('');
            });
            
            // Handle request ride button click
            $('.request-ride-btn').on('click', function() {
                const driverId = $(this).data('driver-id');
                const driverName = $(this).data('driver-name');
                const driverPhone = $(this).data('driver-phone');
                const driverEmail = $(this).data('driver-email');
                const driverVehicle = $(this).data('driver-vehicle');
                const driverRating = $(this).data('driver-rating');
                const driverRides = $(this).data('driver-rides');
                const driverAvatar = $(this).data('driver-avatar');
                const driverInitials = $(this).data('driver-initials');
                
                $('#selectedDriverId').val(driverId);
                $('#selectedDriverNameModal').text(driverName);
                $('#driverPhoneModal').text(driverPhone);
                $('#driverEmailModal').text(driverEmail);
                $('#driverVehicleModal').text(driverVehicle);
                $('#driverRatingModal').text(driverRating + ' rating');
                $('#driverRidesModal').text(driverRides + ' rides');
                
                // Set driver avatar - show image if available, otherwise show initials
                const driverAvatarModal = $('#driverAvatarModal');
                driverAvatarModal.empty();
                
                if (driverAvatar) {
                    driverAvatarModal.html('<img src="' + driverAvatar + '" alt="' + driverName + '">');
                } else {
                    driverAvatarModal.html('<span>' + driverInitials + '</span>');
                }
                
                $('#requestRideModal').modal('show');
            });
            
            // Handle view driver profile button click (both avatar and driver details)
            $(document).on('click', '.view-driver-profile-btn', function() {
                const driverId = $(this).data('driver-id');
                loadDriverProfile(driverId);
            });
            
            // Function to load driver profile data
            function loadDriverProfile(driverId) {
                // Show loading state
                $('#driverProfileModalLabel').text('Loading Driver Profile...');
                $('#driverProfileName').text('Loading...');
                $('#driverProfileStats').html('<div class="driver-stat"><div class="driver-stat-value">...</div><div class="driver-stat-label">Loading</div></div>');
                $('#personalInfoGrid').html('<div class="info-item"><div class="info-label">Loading...</div><div class="info-value">Please wait</div></div>');
                $('#reviewsList').html('<div class="no-reviews"><i class="fas fa-spinner fa-spin"></i><p>Loading reviews...</p></div>');
                
                // Make AJAX call to get driver details
                $.ajax({
                    url: '', // Current page
                    type: 'POST',
                    data: {
                        ajax_request: 'get_driver_details',
                        driver_id: driverId
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            const driver = response.driver;
                            const reviews = response.reviews;
                            
                            // Update modal title
                            $('#driverProfileModalLabel').text(driver.full_name + ' - Driver Profile');
                            
                            // Update header
                            $('#driverProfileName').text(driver.full_name);
                            $('#driverTagline').text('Professional driver with ' + driver.total_rides + ' completed rides');
                            
                            // Update status badge
                            const statusBadge = $('#driverStatusBadge');
                            statusBadge.removeClass('status-online status-offline');
                            if (driver.online_status === 'Online') {
                                statusBadge.addClass('status-online').text('Online');
                            } else {
                                statusBadge.addClass('status-offline').text('Offline');
                            }
                            
                            // Update avatar
                            const driverProfileAvatar = $('#driverProfileAvatar');
                            driverProfileAvatar.empty();
                            if (driver.profile_picture) {
                                driverProfileAvatar.html('<img src="' + driver.profile_picture + '" alt="' + driver.full_name + '">');
                            } else {
                                const initials = getInitials(driver.fname, driver.lname);
                                driverProfileAvatar.html('<span>' + initials + '</span>');
                            }
                            
                            // Update stats
                            const statsHtml = `
                                <div class="driver-stat">
                                    <div class="driver-stat-value">${driver.total_rides}</div>
                                    <div class="driver-stat-label">Total Rides</div>
                                </div>
                                <div class="driver-stat">
                                    <div class="driver-stat-value">${driver.avg_rating}</div>
                                    <div class="driver-stat-label">Rating</div>
                                </div>
                                <div class="driver-stat">
                                    <div class="driver-stat-value">₱${driver.total_earnings}</div>
                                    <div class="driver-stat-label">Earnings</div>
                                </div>
                                <div class="driver-stat">
                                    <div class="driver-stat-value">${driver.response_time}</div>
                                    <div class="driver-stat-label">Avg. Response</div>
                                </div>
                            `;
                            $('#driverProfileStats').html(statsHtml);
                            
                            // Update personal information
                            const personalInfoHtml = `
                                <div class="info-item">
                                    <div class="info-label">Full Name</div>
                                    <div class="info-value">${driver.full_name}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Email</div>
                                    <div class="info-value">${driver.email}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Phone</div>
                                    <div class="info-value">${driver.phone}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">License Number</div>
                                    <div class="info-value">${driver.license_number}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Member Since</div>
                                    <div class="info-value">${driver.joined_date}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Driver ID</div>
                                    <div class="info-value">${driver.driver_id}</div>
                                </div>
                            `;
                            $('#personalInfoGrid').html(personalInfoHtml);
                            
                            // Update vehicle information
                            const vehicleInfoHtml = `
                                <div class="info-item">
                                    <div class="info-label">Vehicle Type</div>
                                    <div class="info-value">${driver.vehicle_type}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Plate Number</div>
                                    <div class="info-value">${driver.vehicle_plate}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Status</div>
                                    <div class="info-value"><span class="badge ${driver.online_status === 'Online' ? 'bg-success' : 'bg-secondary'}">${driver.online_status}</span></div>
                                </div>
                            `;
                            $('#vehicleInfoGrid').html(vehicleInfoHtml);
                            
                            // Update performance information
                            const performanceHtml = `
                                <div class="info-item">
                                    <div class="info-label">Average Rating</div>
                                    <div class="info-value">${driver.avg_rating} <i class="fas fa-star text-warning"></i></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Total Ratings</div>
                                    <div class="info-value">${driver.total_ratings}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Total Earnings</div>
                                    <div class="info-value">₱${driver.total_earnings}</div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Response Time</div>
                                    <div class="info-value">${driver.response_time}</div>
                                </div>
                            `;
                            $('#performanceGrid').html(performanceHtml);
                            
                            // Update reviews
                            if (reviews && reviews.length > 0) {
                                let reviewsHtml = '';
                                reviews.forEach(function(review) {
                                    const ratingStars = getStarRating(review.rating);
                                    const reviewDate = new Date(review.created_at).toLocaleDateString('en-US', {
                                        year: 'numeric',
                                        month: 'short',
                                        day: 'numeric'
                                    });
                                    const passengerName = (review.passenger_fname || '') + ' ' + (review.passenger_lname || '');
                                    const passengerInitials = getInitials(review.passenger_fname, review.passenger_lname);
                                    
                                    reviewsHtml += `
                                        <div class="review-item">
                                            <div class="review-header">
                                                <div class="review-avatar">
                                                    <span>${passengerInitials}</span>
                                                </div>
                                                <div class="reviewer-info">
                                                    <div class="reviewer-name">${passengerName.trim() || 'Anonymous Passenger'}</div>
                                                    <div class="review-date">${reviewDate}</div>
                                                </div>
                                                <div class="review-rating">
                                                    ${ratingStars}
                                                </div>
                                            </div>
                                            <div class="review-comment">
                                                ${review.rating_comment ? review.rating_comment : 'No comment provided.'}
                                            </div>
                                        </div>
                                    `;
                                });
                                $('#reviewsList').html(reviewsHtml);
                            } else {
                                $('#reviewsList').html(`
                                    <div class="no-reviews">
                                        <i class="fas fa-comment-slash"></i>
                                        <p>No reviews yet</p>
                                        <small class="text-muted">This driver hasn't received any reviews yet.</small>
                                    </div>
                                `);
                            }
                            
                            // Set the driver ID for the request ride button in the profile modal
                            $('#requestRideFromProfileBtn').data('driver-id', driverId);
                            
                            // Show the modal
                            $('#driverProfileModal').modal('show');
                        } else {
                            console.error('AJAX error:', response.message);
                            alert('Error loading driver profile: ' + response.message);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX request failed:', status, error);
                        alert('Error loading driver profile. Please try again.');
                    }
                });
            }
            
            // Helper function to get initials
            function getInitials(fname, lname) {
                if (!fname && !lname) return 'US';
                let initials = '';
                if (fname) initials += fname.charAt(0).toUpperCase();
                if (lname) initials += lname.charAt(0).toUpperCase();
                return initials || 'US';
            }
            
            // Helper function to get star rating HTML
            function getStarRating(rating) {
                let stars = '';
                const fullStars = Math.floor(rating);
                const hasHalfStar = rating % 1 >= 0.5;
                
                for (let i = 0; i < fullStars; i++) {
                    stars += '<i class="fas fa-star"></i>';
                }
                
                if (hasHalfStar) {
                    stars += '<i class="fas fa-star-half-alt"></i>';
                }
                
                const emptyStars = 5 - fullStars - (hasHalfStar ? 1 : 0);
                for (let i = 0; i < emptyStars; i++) {
                    stars += '<i class="far fa-star"></i>';
                }
                
                return stars;
            }
            
            // Handle request ride from profile modal
            $('#requestRideFromProfileBtn').on('click', function() {
                const driverId = $(this).data('driver-id');
                
                // Find the corresponding request ride button for this driver
                const requestRideBtn = $('.request-ride-btn[data-driver-id="' + driverId + '"]');
                
                if (requestRideBtn.length > 0) {
                    // Close the profile modal
                    $('#driverProfileModal').modal('hide');
                    
                    // Trigger click on the request ride button after a short delay
                    setTimeout(function() {
                        requestRideBtn.click();
                    }, 300);
                } else {
                    alert('Cannot request ride from this driver at the moment.');
                }
            });
            
            // Form validation for scheduled rides - CHANGED FROM 7 DAYS TO 24 HOURS
            $('#rideRequestForm').on('submit', function(e) {
                if ($('#isScheduled').is(':checked') && !$('#scheduledTime').val()) {
                    e.preventDefault();
                    alert('Please select a scheduled time for your ride.');
                    $('#scheduledTime').focus();
                    return false;
                }
                
                // Validate scheduled time is at least 30 minutes in the future
                if ($('#isScheduled').is(':checked') && $('#scheduledTime').val()) {
                    const scheduledTime = new Date($('#scheduledTime').val());
                    const now = new Date();
                    const minTime = new Date(now.getTime() + 30 * 60000); // 30 minutes from now
                    
                    if (scheduledTime <= minTime) {
                        e.preventDefault();
                        alert('Scheduled rides must be at least 30 minutes in the future. Please select a later time.');
                        $('#scheduledTime').focus();
                        return false;
                    }
                    
                    // CHANGED: Validate scheduled time is not more than 24 hours in the future (was 7 days)
                    const maxTime = new Date(now.getTime() + 24 * 60 * 60000); // 24 hours from now (changed from 7 days)
                    if (scheduledTime > maxTime) {
                        e.preventDefault();
                        alert('Scheduled rides cannot be more than 24 hours in advance. Please select an earlier time.');
                        $('#scheduledTime').focus();
                        return false;
                    }
                }
            });
        });
    </script>
</body>
</html>