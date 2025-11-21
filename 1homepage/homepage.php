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
$error = '';
$success = '';
$user = [];
$passenger_info = [];
$drivers = [];
$total_rides = 0;
$total_spent = 0;
$distance_traveled = 0;
$average_rating = 5.00;

// IMPROVED AUTO-CANCEL SCHEDULED RIDES FUNCTIONALITY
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
                
                // Check if scheduled time is not more than 7 days in the future
                $max_scheduled_time = (new DateTime())->modify('+7 days');
                if ($scheduled_datetime > $max_scheduled_time) {
                    $error = "Scheduled rides cannot be more than 7 days in advance.";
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
                    
                    // Insert ride booking
                    $stmt = $conn->prepare("
                        INSERT INTO ride_bookings (passenger_id, driver_id, pickup_location, dropoff_location, fare_amount, payment_method, booking_status, payment_status, is_scheduled, scheduled_time, scheduled_expiry, created_at)
                        VALUES (:passenger_id, :driver_id, :pickup_location, :dropoff_location, :fare_amount, :payment_method, 'pending', 'pending', :is_scheduled, :scheduled_time, :scheduled_expiry, NOW())
                    ");
                    
                    $stmt->bindParam(':passenger_id', $passenger_id);
                    $stmt->bindParam(':driver_id', $driver_id);
                    $stmt->bindParam(':pickup_location', $pickup_location);
                    $stmt->bindParam(':dropoff_location', $dropoff_location);
                    $stmt->bindParam(':fare_amount', $fare_amount);
                    $stmt->bindParam(':payment_method', $payment_method);
                    $stmt->bindParam(':is_scheduled', $is_scheduled);
                    $stmt->bindParam(':scheduled_time', $scheduled_time);
                    $stmt->bindParam(':scheduled_expiry', $scheduled_expiry);
                    
                    if ($stmt->execute()) {
                        $booking_id = $conn->lastInsertId();
                        
                        if ($is_scheduled && $scheduled_time) {
                            $_SESSION['success'] = "Ride scheduled successfully! Your driver will be notified 15 minutes before the scheduled time.";
                        } else {
                            $_SESSION['success'] = "Ride requested successfully! The driver will be notified.";
                        }
                        
                        header("Location: History.php?filter=active");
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
        }
        
        .driver-avatar-small img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .driver-details {
            flex: 1;
        }
        
        .driver-details h5 {
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark);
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
                margin-top: 10px;
                align-self: flex-end;
            }
            
            .driver-contact-info {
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
                    <a href="../1homepage/homepage.php" class="nav-link active">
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
                        Available Drivers
                    </div>
                    <div class="card-body">
                        <?php if ($pending_requests > 0): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                You have a pending ride request. Please wait for driver response or cancel your current request before requesting another ride.
                                <div class="mt-2">
                                    <a href="History.php?filter=active" class="btn btn-sm btn-primary">View Active Requests</a>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (count($drivers) > 0): ?>
                            <?php foreach ($drivers as $driver): ?>
                                <div class="driver-item">
                                    <?php echo getDriverAvatar($driver, 'small'); ?>
                                    <div class="driver-details">
                                        <h5><?php echo htmlspecialchars($driver['fname'] . ' ' . $driver['lname']); ?></h5>
                                        <p>
                                            <i class="fas fa-motorcycle me-2"></i><?php echo htmlspecialchars($driver['vehicle_type']); ?> • 
                                            <i class="fas fa-tag me-2"></i><?php echo htmlspecialchars($driver['vehicle_plate']); ?> • 
                                            <i class="fas fa-star text-warning me-2"></i><?php echo $driver['rating']; ?>
                                        </p>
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
                                    Scheduled rides must be at least 30 minutes in the future and within 7 days. Your ride will be automatically cancelled if there's no response within 15 minutes of the scheduled time.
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
            
            // Form validation for scheduled rides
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
                    
                    // Validate scheduled time is not more than 7 days in the future
                    const maxTime = new Date(now.getTime() + 7 * 24 * 60 * 60000); // 7 days from now
                    if (scheduledTime > maxTime) {
                        e.preventDefault();
                        alert('Scheduled rides cannot be more than 7 days in advance. Please select an earlier time.');
                        $('#scheduledTime').focus();
                        return false;
                    }
                }
            });
        });
    </script>
</body>
</html>