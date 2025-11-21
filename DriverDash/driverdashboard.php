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
    
    // Handle online status toggle - FIXED VERSION
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['online_status'])) {
        $online_status = $_POST['online_status'] === 'true' ? 1 : 0;
        
        $stmt = $conn->prepare("UPDATE drivers SET online_status = :online_status WHERE driver_id = :driver_id");
        $stmt->bindParam(':online_status', $online_status, PDO::PARAM_INT);
        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'status' => $online_status]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update status']);
        }
        exit();
    }
    
    // Handle accept ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Update ride booking status and assign to this driver
        $stmt = $conn->prepare("UPDATE ride_bookings SET driver_id = :driver_id, booking_status = 'accepted' WHERE booking_id = :booking_id AND booking_status = 'pending' AND driver_id IS NULL");
        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
        $stmt->bindParam(':booking_id', $booking_id);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            $success = "Ride accepted successfully!";
        } else {
            $error = "Failed to accept ride. The ride may have been taken by another driver.";
        }
    }
    
    // Handle start ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Update ride status to in_progress and set pickup time
        $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'in_progress', pickup_time = NOW() WHERE booking_id = :booking_id AND driver_id = :driver_id AND booking_status = 'accepted'");
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            $success = "Ride started successfully!";
        } else {
            $error = "Failed to start ride. Please try again.";
        }
    }
    
    // Handle reject ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_ride'])) {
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
    
    // Handle complete ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Update ride status to completed
        $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'completed', completion_time = NOW() WHERE booking_id = :booking_id AND driver_id = :driver_id AND booking_status = 'in_progress'");
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            $success = "Ride completed successfully!";
            
            // Update driver's total rides
            $stmt = $conn->prepare("
                UPDATE drivers 
                SET total_rides = total_rides + 1 
                WHERE driver_id = :driver_id
            ");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
        } else {
            $error = "Failed to complete ride. Please try again.";
        }
    }
    
    // Get the current online status
    $online_status = $driver['online_status'] ?? 0;
    
    // Get ride requests - Show all pending rides without driver assignment
    $stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        WHERE (
            -- Show all pending rides that are not assigned to any driver (available for all drivers)
            (rb.booking_status = 'pending' AND rb.driver_id IS NULL)
            OR 
            -- Show rides that are specifically assigned to this driver (regardless of status)
            (rb.driver_id = :driver_id)
        )
        AND rb.booking_status NOT IN ('completed', 'cancelled')
        ORDER BY 
            CASE 
                -- Priority 1: Rides assigned to this driver that are in progress
                WHEN rb.driver_id = :driver_id AND rb.booking_status = 'in_progress' THEN 1
                -- Priority 2: Rides assigned to this driver that are accepted
                WHEN rb.driver_id = :driver_id AND rb.booking_status = 'accepted' THEN 2
                -- Priority 3: Available pending rides (no driver assigned)
                WHEN rb.booking_status = 'pending' AND rb.driver_id IS NULL THEN 3
                -- Priority 4: Other rides assigned to this driver
                ELSE 4
            END,
            rb.created_at DESC
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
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
    
    // Get scheduled rides for the driver - EXCLUDE completed and cancelled rides
    $scheduled_rides_stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        WHERE rb.driver_id = :driver_id 
        AND rb.is_scheduled = 1 
        AND rb.booking_status NOT IN ('completed', 'cancelled')
        ORDER BY rb.scheduled_time ASC
    ");
    $scheduled_rides_stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $scheduled_rides_stmt->execute();
    $scheduled_rides = $scheduled_rides_stmt->fetchAll(PDO::FETCH_ASSOC);
    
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

// Function to get status badge class
function getStatusBadge($status) {
    switch ($status) {
        case 'pending':
            return 'bg-warning';
        case 'accepted':
            return 'bg-info';
        case 'in_progress':
            return 'bg-primary';
        case 'completed':
            return 'bg-success';
        case 'cancelled':
            return 'bg-danger';
        default:
            return 'bg-secondary';
    }
}

// Function to get status text
function getStatusText($status) {
    switch ($status) {
        case 'pending':
            return 'Requested';
        case 'accepted':
            return 'Accepted';
        case 'in_progress':
            return 'In Progress';
        case 'completed':
            return 'Completed';
        case 'cancelled':
            return 'Cancelled';
        default:
            return $status;
    }
}

// Function to format date for display
function formatScheduledDate($datetime) {
    if (empty($datetime)) return 'Not scheduled';
    $date = new DateTime($datetime);
    return $date->format('M j, Y g:i A');
}

// Function to check if a scheduled ride should be displayed
function shouldDisplayScheduledRide($ride) {
    // Don't display completed or cancelled scheduled rides
    if (in_array($ride['booking_status'], ['completed', 'cancelled'])) {
        return false;
    }
    
    // For scheduled rides, also check if the scheduled time has passed by more than 24 hours
    if (!empty($ride['scheduled_time'])) {
        $scheduledTime = new DateTime($ride['scheduled_time']);
        $currentTime = new DateTime();
        $interval = $currentTime->diff($scheduledTime);
        
        // If scheduled time was more than 24 hours ago and ride is not completed, don't show
        if ($scheduledTime < $currentTime && $interval->days >= 1) {
            return false;
        }
    }
    
    return true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Driver Dashboard</title>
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
            position: absolute;
            bottom: 0;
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
        
        .ride-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            transition: var(--transition);
        }
        
        .ride-item:hover {
            background-color: #f9f9f9;
            transform: translateX(5px);
        }
        
        .ride-item:last-child {
            border-bottom: none;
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
        
        .btn-success {
            background-color: var(--secondary);
            border-color: var(--secondary);
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-success:hover {
            background-color: #e68a00;
            border-color: #e68a00;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 159, 67, 0.3);
        }
        
        .btn-danger {
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(220, 53, 69, 0.3);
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
        
        /* Online Status Toggle */
        .status-toggle {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            background: white;
            padding: 15px 20px;
            border-radius: var(--card-radius);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
        
        .status-text {
            margin-right: 10px;
            font-weight: 500;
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
            background-color: var(--secondary);
        }
        
        input:checked + .slider:before {
            transform: translateX(30px);
        }
        
        /* No Rides Message */
        .no-rides {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-light);
        }
        
        .no-rides i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: var(--primary-light);
        }
        
        /* Logout Modal Styles */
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
        }
        
        .btn-cancel:hover {
            background-color: var(--gray);
        }
        
        .btn-logout {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-logout:hover {
            background-color: var(--primary-dark);
        }
        
        /* Ride Request Styles */
        .refresh-btn {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: var(--element-radius);
            transition: var(--transition);
        }
        
        .refresh-btn:hover {
            background-color: var(--primary-dark);
        }
        
        .badge {
            padding: 8px 12px;
            border-radius: 20px;
            font-weight: 500;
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
        
        /* Scheduled Rides Styles */
        .scheduled-ride {
            background-color: #fff9e6;
            border-left: 4px solid var(--secondary);
        }
        
        .scheduled-time {
            font-weight: 600;
            color: var(--secondary);
        }
        
        /* Available Ride Styles */
        .available-ride {
            background-color: #e8f5e8;
            border-left: 4px solid #28a745;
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
            
            .ride-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .ride-actions {
                margin-top: 10px;
                align-self: flex-end;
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
                    <div class="avatar-initials" style="background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);">
                        <span><?php echo getInitials($driver['full_name']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <h4><?php echo htmlspecialchars($driver['full_name']); ?></h4>
            <p>"Safe driving is no accident"</p>
            <div class="driver-status">
                <span class="status-indicator <?php echo $online_status ? 'status-online' : 'status-offline'; ?>"></span>
                <?php echo $online_status ? 'Online' : 'Offline'; ?>
            </div>
        </div>
        
        <div class="sidebar-nav">
            <div class="nav-item">
                <a href="driverdashboard.php" class="nav-link active">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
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
        
        <!-- Moved Settings and Logout to the bottom -->
        <div class="sidebar-nav" style="margin-top: 45%; padding-bottom: 30px;">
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
        </div>
        
        <div class="sidebar-footer">
            <p class="text-center" style="font-size: 0.8rem; opacity: 0.7;">GoRide &copy; 2023</p>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <button id="sidebarToggle" class="btn">
            <i class="fas fa-bars"></i>
        </button>
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1>Driver Dashboard</h1>
            <p>Welcome back, <?php echo htmlspecialchars($driver['fname']); ?>! Ready to hit the road?</p>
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
        
        <!-- Online Status Toggle -->
        <div class="status-toggle">
            <span class="status-text">Offline</span>
            <label class="toggle-switch">
                <input type="checkbox" id="onlineToggle" <?php echo $online_status ? 'checked' : ''; ?>>
                <span class="slider"></span>
            </label>
            <span class="status-text">Online</span>
        </div>
        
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
        
        <!-- Scheduled Rides Section -->
        <?php 
        // Filter scheduled rides to exclude completed and cancelled ones
        $active_scheduled_rides = array_filter($scheduled_rides, 'shouldDisplayScheduledRide');
        ?>
        <?php if (count($active_scheduled_rides) > 0): ?>
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-calendar-alt me-2"></i>Scheduled Rides</span>
                <span class="badge bg-secondary"><?php echo count($active_scheduled_rides); ?> scheduled</span>
            </div>
            <div class="card-body">
                <?php foreach ($active_scheduled_rides as $ride): ?>
                    <?php if (shouldDisplayScheduledRide($ride)): ?>
                        <div class="ride-item scheduled-ride">
                            <div class="ride-details">
                                <h5>Ride from <?php echo htmlspecialchars($ride['pickup_location']); ?> to <?php echo htmlspecialchars($ride['dropoff_location']); ?></h5>
                                <p>
                                    <i class="fas fa-user me-2"></i><?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?> •
                                    <?php if (!empty($ride['phone'])): ?>
                                        <i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($ride['phone']); ?> •
                                    <?php endif; ?>
                                    <i class="fas fa-money-bill me-2"></i>₱<?php echo $ride['fare_amount']; ?> •
                                    <span class="scheduled-time">
                                        <i class="fas fa-clock me-1"></i><?php echo formatScheduledDate($ride['scheduled_time']); ?>
                                    </span>
                                </p>
                            </div>
                            <div class="ride-actions">
                                <span class="badge <?php echo getStatusBadge($ride['booking_status']); ?>">
                                    <?php echo getStatusText($ride['booking_status']); ?>
                                </span>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Ride Requests Section -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Ride Requests</span>
                <button class="btn btn-sm btn-outline-primary" id="refreshRequests">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
            <div class="card-body" id="rideRequestsContainer">
                <?php if (count($rides) > 0): ?>
                    <?php foreach ($rides as $ride): ?>
                        <?php 
                        // Determine if this is an available ride (pending with no driver) or assigned to this driver
                        $isAvailableRide = ($ride['booking_status'] == 'pending' && empty($ride['driver_id']));
                        $isAssignedToMe = ($ride['driver_id'] == $_SESSION['user_id']);
                        ?>
                        
                        <div class="ride-item <?php echo $isAvailableRide ? 'available-ride' : ''; ?>" data-ride-id="<?php echo $ride['booking_id']; ?>">
                            <div class="ride-details">
                                <h5>Ride from <?php echo htmlspecialchars($ride['pickup_location']); ?> to <?php echo htmlspecialchars($ride['dropoff_location']); ?></h5>
                                <p>
                                    <i class="fas fa-user me-2"></i><?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?> •
                                    <?php if (!empty($ride['phone'])): ?>
                                        <i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($ride['phone']); ?> •
                                    <?php endif; ?>
                                    <i class="fas fa-money-bill me-2"></i>₱<?php echo $ride['fare_amount']; ?> •
                                    <span class="badge <?php echo getStatusBadge($ride['booking_status']); ?>">
                                        <?php echo getStatusText($ride['booking_status']); ?>
                                        <?php if ($isAvailableRide): ?>
                                            (Available)
                                        <?php endif; ?>
                                    </span>
                                </p>
                            </div>
                            <div class="ride-actions">
                                <?php if ($isAssignedToMe): ?>
                                    <!-- This driver is assigned to this ride -->
                                    <?php if ($ride['booking_status'] == 'accepted'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="start_ride" class="btn btn-primary me-2">Start Ride</button>
                                        </form>
                                    <?php elseif ($ride['booking_status'] == 'in_progress'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="complete_ride" class="btn btn-success">Complete Ride</button>
                                        </form>
                                    <?php endif; ?>
                                <?php elseif ($isAvailableRide): ?>
                                    <!-- This is a pending ride request available for any driver -->
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                        <button type="submit" name="accept_ride" class="btn btn-success me-2">Accept</button>
                                    </form>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                        <button type="submit" name="reject_ride" class="btn btn-danger">Reject</button>
                                    </form>
                                <?php elseif (!empty($ride['driver_id']) && !$isAssignedToMe): ?>
                                    <span class="badge bg-secondary">Assigned to another driver</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-rides">
                        <i class="fas fa-clock" style="font-size: 3rem; margin-bottom: 15px;"></i>
                        <h3>No ride requests</h3>
                        <p>When passengers request rides, they will appear here.</p>
                        <p class="text-muted">Make sure you're online to receive ride requests.</p>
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
            
            // Online status toggle functionality - FIXED VERSION
            const toggleSwitch = $('#onlineToggle');
            const statusText = $('.status-text');
            const statusIndicator = $('.status-indicator');
            
            // Set initial state
            updateStatusText(toggleSwitch.is(':checked'));
            
            function updateStatusText(isOnline) {
                if (isOnline) {
                    statusText.eq(0).text('Online');
                    statusText.eq(1).text('Online');
                    statusIndicator.removeClass('status-offline').addClass('status-online');
                    $('.driver-status').html('<span class="status-indicator status-online"></span>Online');
                } else {
                    statusText.eq(0).text('Offline');
                    statusText.eq(1).text('Offline');
                    statusIndicator.removeClass('status-online').addClass('status-offline');
                    $('.driver-status').html('<span class="status-indicator status-offline"></span>Offline');
                }
            }
            
            toggleSwitch.on('change', function() {
                const isOnline = this.checked;
                
                console.log("Toggling status to:", isOnline);
                
                $.ajax({
                    url: 'driverdashboard.php',
                    method: 'POST',
                    data: { online_status: isOnline },
                    success: function(response) {
                        console.log("Server response:", response);
                        try {
                            const result = JSON.parse(response);
                            if (result.success) {
                                updateStatusText(isOnline);
                                console.log("Status updated successfully to:", isOnline ? "Online" : "Offline");
                                
                                // Show success message
                                showAlert('Status updated successfully!', 'success');
                                
                                // Refresh the page to update ride requests
                                setTimeout(function() {
                                    location.reload();
                                }, 1000);
                            } else {
                                alert('Error: ' + result.message);
                                toggleSwitch.prop('checked', !isOnline);
                                updateStatusText(!isOnline);
                            }
                        } catch (e) {
                            console.error("JSON parse error:", e);
                            alert('An error occurred. Please try again.');
                            toggleSwitch.prop('checked', !isOnline);
                            updateStatusText(!isOnline);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("AJAX error:", error);
                        alert('An error occurred. Please try again.');
                        toggleSwitch.prop('checked', !isOnline);
                        updateStatusText(!isOnline);
                    }
                });
            });
            
            // Function to show alert messages
            function showAlert(message, type) {
                const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
                const alertHtml = `
                    <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                        ${message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `;
                $('.main-content').prepend(alertHtml);
                
                // Auto remove after 3 seconds
                setTimeout(function() {
                    $('.alert').alert('close');
                }, 3000);
            }
            
            // Refresh ride requests
            $('#refreshRequests').on('click', function() {
                const btn = $(this);
                btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Refreshing...');
                
                // Reload the page after a short delay to show new requests
                setTimeout(function() {
                    location.reload();
                }, 1000);
            });
            
            // Auto-refresh ride requests every 10 seconds when online
            function autoRefreshRides() {
                if ($('#onlineToggle').is(':checked')) {
                    console.log("Auto-refreshing ride requests...");
                    // You can implement AJAX refresh here if needed
                }
            }
            
            // Auto-refresh every 10 seconds
            setInterval(autoRefreshRides, 10000);
        });
    </script>
</body>
</html>