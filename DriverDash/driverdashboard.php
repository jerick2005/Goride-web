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
$driver = [];
$rides = [];
$accepted_rides = [];
$in_progress_rides = [];
$total_rides = 0;
$total_earnings = 0;
$scheduled_rides = [];
$total_scheduled_rides = 0; // NEW: Counter for scheduled rides
$unread_notifications_count = 0;
$recent_notifications = [];
$online_status = 0;

// IMPROVED AUTO-CANCEL SCHEDULED RIDES FUNCTIONALITY - CHANGED FROM 7 DAYS TO 24 HOURS
try {
    $conn_auto_cancel = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn_auto_cancel->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get current datetime
    $current_datetime = date('Y-m-d H:i:s');
    
    // Find scheduled rides that have passed their expiry time and are still pending
    // CHANGED: Now also check rides where scheduled time was more than 24 hours ago
    $stmt = $conn_auto_cancel->prepare("
        SELECT booking_id, passenger_id, driver_id, scheduled_time, created_at
        FROM ride_bookings 
        WHERE is_scheduled = 1 
        AND booking_status = 'pending' 
        AND driver_id IS NULL
        AND (
            (scheduled_expiry IS NOT NULL AND scheduled_expiry <= :current_datetime)
            OR 
            (scheduled_time IS NOT NULL AND DATE_ADD(scheduled_time, INTERVAL 24 HOUR) <= :current_datetime)
        )
    ");
    $stmt->bindParam(':current_datetime', $current_datetime);
    $stmt->execute();
    $expired_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($expired_rides) > 0) {
        // Update expired rides to cancelled status
        $stmt = $conn_auto_cancel->prepare("
            UPDATE ride_bookings 
            SET booking_status = 'cancelled', 
                cancellation_reason = 'Automatically cancelled: No driver available within 24 hours of scheduled time',
                cancelled_at = NOW()
            WHERE is_scheduled = 1 
            AND booking_status = 'pending' 
            AND driver_id IS NULL
            AND (
                (scheduled_expiry IS NOT NULL AND scheduled_expiry <= :current_datetime)
                OR 
                (scheduled_time IS NOT NULL AND DATE_ADD(scheduled_time, INTERVAL 24 HOUR) <= :current_datetime)
            )
        ");
        $stmt->bindParam(':current_datetime', $current_datetime);
        $stmt->execute();
        
        // Also clean up old scheduled rides that were created more than 24 hours ago
        $stmt = $conn_auto_cancel->prepare("
            UPDATE ride_bookings 
            SET booking_status = 'cancelled', 
                cancellation_reason = 'Automatically cancelled: Ride not claimed within 24 hours',
                cancelled_at = NOW()
            WHERE is_scheduled = 1 
            AND booking_status = 'pending' 
            AND driver_id IS NULL
            AND DATE_ADD(created_at, INTERVAL 24 HOUR) <= :current_datetime
        ");
        $stmt->bindParam(':current_datetime', $current_datetime);
        $stmt->execute();
        
        // Log the auto-cancellations
        error_log("Auto-cancelled " . count($expired_rides) . " scheduled rides at " . $current_datetime . " (24-hour limit)");
    }
    
    $conn_auto_cancel = null; // Close connection
    
} catch (PDOException $e) {
    error_log("Auto-cancellation script error in driver dashboard: " . $e->getMessage());
    // Continue with the page even if auto-cancel fails
}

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
            header("Location: driverdashboard.php");
            exit();
        }
        
        if (isset($_POST['mark_as_read'])) {
            $notification_id = $_POST['notification_id'];
            $stmt = $conn->prepare("UPDATE driver_notifications SET is_read = 1 WHERE id = :id AND driver_id = :driver_id");
            $stmt->bindParam(':id', $notification_id);
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: driverdashboard.php");
            exit();
        }
        
        if (isset($_POST['clear_all_notifications'])) {
            $stmt = $conn->prepare("DELETE FROM driver_notifications WHERE driver_id = :driver_id");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            header("Location: driverdashboard.php");
            exit();
        }
    }
    
    // Handle online status toggle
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
        
        // First check if the ride is still available AND if this driver is the invited driver
        $check_stmt = $conn->prepare("
            SELECT rb.*, ri.driver_id as invited_driver_id 
            FROM ride_bookings rb 
            LEFT JOIN ride_invitations ri ON rb.booking_id = ri.booking_id
            WHERE rb.booking_id = :booking_id 
            AND rb.booking_status = 'pending' 
            AND rb.driver_id IS NULL
        ");
        $check_stmt->bindParam(':booking_id', $booking_id);
        $check_stmt->execute();
        $ride = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ride) {
            // Check if this driver is the invited driver for this ride
            if ($ride['invited_driver_id'] == $_SESSION['user_id']) {
                // Update ride booking status and assign to this driver
                $stmt = $conn->prepare("UPDATE ride_bookings SET driver_id = :driver_id, booking_status = 'accepted', accepted_at = NOW() WHERE booking_id = :booking_id");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':booking_id', $booking_id);
                
                if ($stmt->execute() && $stmt->rowCount() > 0) {
                    $success = "Ride accepted successfully!";
                    
                    // Create notification for accepted ride
                    $notification_message = "You have accepted ride #{$booking_id}. Please proceed to pickup location.";
                    $stmt = $conn->prepare("
                        INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                        VALUES (:driver_id, 'Ride Accepted', :message, 'success', NOW())
                    ");
                    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                    $stmt->bindParam(':message', $notification_message);
                    $stmt->execute();
                    
                } else {
                    $error = "Failed to accept ride. Please try again.";
                }
            } else {
                $error = "This ride was not requested for you. The passenger selected a different driver.";
            }
        } else {
            $error = "This ride is no longer available. It may have been taken by another driver or cancelled.";
        }
    }
    
    // Handle start ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Check if the ride is assigned to this driver and is in accepted status
        $check_stmt = $conn->prepare("SELECT * FROM ride_bookings WHERE booking_id = :booking_id AND driver_id = :driver_id AND booking_status = 'accepted'");
        $check_stmt->bindParam(':booking_id', $booking_id);
        $check_stmt->bindParam(':driver_id', $_SESSION['user_id']);
        $check_stmt->execute();
        $ride = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ride) {
            // Update ride booking status to in_progress and set pickup_time
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'in_progress', pickup_time = NOW() WHERE booking_id = :booking_id");
            $stmt->bindParam(':booking_id', $booking_id);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                $success = "Ride started successfully!";
                
                // Create notification for started ride
                $notification_message = "You have started ride #{$booking_id}. Please drive safely to the destination.";
                $stmt = $conn->prepare("
                    INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                    VALUES (:driver_id, 'Ride Started', :message, 'success', NOW())
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':message', $notification_message);
                $stmt->execute();
                
            } else {
                $error = "Failed to start ride. Please try again.";
            }
        } else {
            $error = "This ride cannot be started. It may not be assigned to you or is not in accepted status.";
        }
    }
    
    // Handle complete ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Check if the ride is assigned to this driver and is in progress
        $check_stmt = $conn->prepare("SELECT * FROM ride_bookings WHERE booking_id = :booking_id AND driver_id = :driver_id AND booking_status = 'in_progress'");
        $check_stmt->bindParam(':booking_id', $booking_id);
        $check_stmt->bindParam(':driver_id', $_SESSION['user_id']);
        $check_stmt->execute();
        $ride = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ride) {
            // Update ride booking status to completed
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'completed', completion_time = NOW() WHERE booking_id = :booking_id");
            $stmt->bindParam(':booking_id', $booking_id);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                // Update driver's total rides count
                $stmt = $conn->prepare("UPDATE drivers SET total_rides = total_rides + 1 WHERE driver_id = :driver_id");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->execute();
                
                $success = "Ride completed successfully!";
                
                // Create notification for completed ride
                $notification_message = "You have completed ride #{$booking_id}. You earned ₱" . number_format($ride['fare_amount'], 2);
                $stmt = $conn->prepare("
                    INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                    VALUES (:driver_id, 'Ride Completed', :message, 'success', NOW())
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':message', $notification_message);
                $stmt->execute();
                
            } else {
                $error = "Failed to complete ride. Please try again.";
            }
        } else {
            $error = "This ride cannot be completed. It may not be assigned to you or is not in progress.";
        }
    }
    
    // Handle reject/cancel ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reject_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Only reject if ride is pending, not assigned to any driver yet, AND this driver is the invited driver
        $check_stmt = $conn->prepare("
            SELECT rb.*, ri.driver_id as invited_driver_id 
            FROM ride_bookings rb 
            LEFT JOIN ride_invitations ri ON rb.booking_id = ri.booking_id
            WHERE rb.booking_id = :booking_id 
            AND rb.booking_status = 'pending' 
            AND rb.driver_id IS NULL
        ");
        $check_stmt->bindParam(':booking_id', $booking_id);
        $check_stmt->execute();
        $ride = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ride && $ride['invited_driver_id'] == $_SESSION['user_id']) {
            $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'cancelled', cancellation_reason = 'Driver rejected the ride' WHERE booking_id = :booking_id");
            $stmt->bindParam(':booking_id', $booking_id);
            
            if ($stmt->execute() && $stmt->rowCount() > 0) {
                $success = "Ride rejected successfully!";
                
                // Create notification for rejected ride
                $notification_message = "You have rejected ride #{$booking_id}.";
                $stmt = $conn->prepare("
                    INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                    VALUES (:driver_id, 'Ride Rejected', :message, 'warning', NOW())
                ");
                $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                $stmt->bindParam(':message', $notification_message);
                $stmt->execute();
                
            } else {
                $error = "Failed to reject ride.";
            }
        } else {
            $error = "You cannot reject this ride. It was not requested for you.";
        }
    }
    
    // Handle cancel accepted ride functionality
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_accepted_ride'])) {
        $booking_id = $_POST['booking_id'];
        
        // Cancel ride that was accepted by this driver
        $stmt = $conn->prepare("UPDATE ride_bookings SET booking_status = 'cancelled', cancellation_reason = 'Cancelled by driver', driver_id = NULL WHERE booking_id = :booking_id AND driver_id = :driver_id AND booking_status IN ('accepted', 'in_progress')");
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            $success = "Ride cancelled successfully!";
            
            // Create notification for cancelled ride
            $notification_message = "You have cancelled ride #{$booking_id}.";
            $stmt = $conn->prepare("
                INSERT INTO driver_notifications (driver_id, title, message, type, created_at)
                VALUES (:driver_id, 'Ride Cancelled', :message, 'warning', NOW())
            ");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->bindParam(':message', $notification_message);
            $stmt->execute();
            
        } else {
            $error = "Failed to cancel ride. It may have already been completed or cancelled.";
        }
    }
    
    // Get the current online status
    $online_status = $driver['online_status'] ?? 0;
    
    // Get ONLY ride requests INVITED to this specific driver (pending with no driver assigned)
    $stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone, ri.driver_id as invited_driver_id
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        LEFT JOIN ride_invitations ri ON rb.booking_id = ri.booking_id
        WHERE rb.booking_status = 'pending' 
        AND rb.driver_id IS NULL
        AND ri.driver_id = :driver_id
        -- CHANGED: Exclude scheduled rides that were created more than 24 hours ago
        AND NOT (
            rb.is_scheduled = 1 
            AND DATE_ADD(rb.created_at, INTERVAL 24 HOUR) <= NOW()
        )
        ORDER BY rb.created_at DESC
    ");
    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $stmt->execute();
    $rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get accepted rides for this driver
    $accepted_rides_stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        WHERE rb.driver_id = :driver_id 
        AND rb.booking_status = 'accepted'
        ORDER BY rb.accepted_at DESC
    ");
    $accepted_rides_stmt->bindParam(':driver_id', $_SESSION['user_id']);
    $accepted_rides_stmt->execute();
    $accepted_rides = $accepted_rides_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get in-progress rides for this driver - FIXED: changed rb.started_at to rb.pickup_time
    $in_progress_rides_stmt = $conn->prepare("
        SELECT rb.*, p.fname, p.lname, p.phone
        FROM ride_bookings rb 
        JOIN passengers p ON rb.passenger_id = p.passenger_id 
        WHERE rb.driver_id = :driver_id 
        AND rb.booking_status = 'in_progress'
        ORDER BY rb.pickup_time DESC
    ");
    $in_progress_rides_stmt->bindParam(':driver_id', $_SESSION['user_id']);
$in_progress_rides_stmt->execute();
$in_progress_rides = $in_progress_rides_stmt->fetchAll(PDO::FETCH_ASSOC);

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

// Get scheduled rides count for the driver - NEW: Count all active scheduled rides
$scheduled_count_stmt = $conn->prepare("
    SELECT COUNT(*) as total_scheduled
    FROM ride_bookings 
    WHERE driver_id = :driver_id 
    AND is_scheduled = 1 
    AND booking_status NOT IN ('completed', 'cancelled')
    -- CHANGED: Exclude scheduled rides that were created more than 24 hours ago
    AND NOT (DATE_ADD(created_at, INTERVAL 24 HOUR) <= NOW())
");
$scheduled_count_stmt->bindParam(':driver_id', $_SESSION['user_id']);
$scheduled_count_stmt->execute();
$scheduled_count_result = $scheduled_count_stmt->fetch(PDO::FETCH_ASSOC);
$total_scheduled_rides = $scheduled_count_result['total_scheduled'] ?? 0;

// Get scheduled rides for the driver
$scheduled_rides_stmt = $conn->prepare("
    SELECT rb.*, p.fname, p.lname, p.phone
    FROM ride_bookings rb 
    JOIN passengers p ON rb.passenger_id = p.passenger_id 
    WHERE rb.driver_id = :driver_id 
    AND rb.is_scheduled = 1 
    AND rb.booking_status NOT IN ('completed', 'cancelled')
    -- CHANGED: Exclude scheduled rides that were created more than 24 hours ago
    AND NOT (DATE_ADD(rb.created_at, INTERVAL 24 HOUR) <= NOW())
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

// Function to check if a scheduled ride should be displayed - UPDATED FOR 24 HOUR LIMIT
function shouldDisplayScheduledRide($ride) {
    // Don't display completed or cancelled scheduled rides
    if (in_array($ride['booking_status'], ['completed', 'cancelled'])) {
        return false;
    }
    
    // For scheduled rides, check if the ride was created more than 24 hours ago
    if (!empty($ride['created_at'])) {
        $createdTime = new DateTime($ride['created_at']);
        $currentTime = new DateTime();
        $interval = $currentTime->diff($createdTime);
        
        // CHANGED: If ride was created more than 24 hours ago and is still pending, don't show
        if ($interval->days >= 1 && $ride['booking_status'] === 'pending') {
            return false;
        }
    }
    
    // For scheduled rides, also check if the scheduled time has passed by more than 24 hours
    if (!empty($ride['scheduled_time'])) {
        $scheduledTime = new DateTime($ride['scheduled_time']);
        $currentTime = new DateTime();
        $interval = $currentTime->diff($scheduledTime);
        
        // CHANGED: If scheduled time was more than 24 hours ago and ride is not completed, don't show
        if ($scheduledTime < $currentTime && $interval->days >= 1) {
            return false;
        }
    }
    
    return true;
}

// NEW: Function to determine if ride is scheduled or regular
function isScheduledRide($ride) {
    return isset($ride['is_scheduled']) && $ride['is_scheduled'] == 1;
}

// NEW: Function to get ride type badge
function getRideTypeBadge($ride) {
    if (isScheduledRide($ride)) {
        return '<span class="badge bg-info"><i class="fas fa-calendar-alt me-1"></i>Scheduled</span>';
    } else {
        return '<span class="badge bg-success"><i class="fas fa-bolt me-1"></i>Instant</span>';
    }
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
            transition: var(--transition);
        }
        
        /* Sidebar Styles - FIXED TO MATCH MAP.PHP */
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
        
        .btn-warning {
            background-color: #ffc107;
            border-color: #ffc107;
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            transition: var(--transition);
        }
        
        .btn-warning:hover {
            background-color: #e0a800;
            border-color: #e0a800;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 193, 7, 0.3);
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
        
        /* Accepted Rides Styles */
        .accepted-ride {
            background-color: #e8f4ff;
            border-left: 4px solid #17a2b8;
        }
        
        .in-progress-ride {
            background-color: #e8f5e8;
            border-left: 4px solid #28a745;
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
            background-color: #fff5f5;
            border-left: 4px solid #dc3545;
        }
        
        .scheduled-badge {
            background-color: #17a2b8;
        }
        
        .regular-badge {
            background-color: #28a745;
        }
        
        /* Ride Actions Container */
        .ride-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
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
                width: 100%;
                justify-content: flex-end;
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
    <!-- Sidebar Navigation - UPDATED TO MATCH MAP.PHP -->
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
            <div class="nav-main">
                <div class="nav-item">
                    <a href="driverdashboard.php" class="nav-link active">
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
                <a href="Settings.php" class="nav-link">
                    <i class="fas fa-cog"></i> Settings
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
            
            <!-- IMPORTANT: Show message when driver is offline -->
            <?php if (!$online_status): ?>
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>You are currently offline.</strong> You need to be online to see and accept ride requests from passengers.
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
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo $total_scheduled_rides; ?></h3>
                        <p>Scheduled Rides</p>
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
            
            <!-- In Progress Rides Section -->
            <?php if (count($in_progress_rides) > 0): ?>
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-car-side me-2"></i>In Progress Rides</span>
                    <span class="badge bg-primary"><?php echo count($in_progress_rides); ?> in progress</span>
                </div>
                <div class="card-body">
                    <?php foreach ($in_progress_rides as $ride): ?>
                        <div class="ride-item in-progress-ride">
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
                                    </span>
                                </p>
                                <?php if (!empty($ride['pickup_time'])): ?>
                                    <p class="text-muted">
                                        <small><i class="fas fa-play-circle me-1"></i>Started: <?php echo formatScheduledDate($ride['pickup_time']); ?></small>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="ride-actions">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                    <button type="submit" name="complete_ride" class="btn btn-success me-2">
                                        <i class="fas fa-check-circle me-1"></i>Complete Ride
                                    </button>
                                </form>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                    <button type="submit" name="cancel_accepted_ride" class="btn btn-danger" onclick="return confirm('Are you sure you want to cancel this ride?')">
                                        <i class="fas fa-times-circle me-1"></i>Cancel
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Accepted Rides Section -->
            <?php if (count($accepted_rides) > 0): ?>
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-check-circle me-2"></i>Accepted Rides</span>
                    <span class="badge bg-info"><?php echo count($accepted_rides); ?> accepted</span>
                </div>
                <div class="card-body">
                    <?php foreach ($accepted_rides as $ride): ?>
                        <div class="ride-item accepted-ride">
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
                                    </span>
                                </p>
                                <?php if (!empty($ride['accepted_at'])): ?>
                                    <p class="text-muted">
                                        <small><i class="fas fa-check me-1"></i>Accepted: <?php echo formatScheduledDate($ride['accepted_at']); ?></small>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="ride-actions">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                    <button type="submit" name="start_ride" class="btn btn-warning me-2">
                                        <i class="fas fa-play-circle me-1"></i>Start Ride
                                    </button>
                                </form>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                    <button type="submit" name="cancel_accepted_ride" class="btn btn-danger" onclick="return confirm('Are you sure you want to cancel this ride?')">
                                        <i class="fas fa-times-circle me-1"></i>Cancel
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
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
            
            <!-- Ride Requests Section - ONLY SHOW RIDES INVITED TO THIS DRIVER -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Your Ride Requests</span>
                    <button class="btn btn-sm btn-outline-primary" id="refreshRequests">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </button>
                </div>
                <div class="card-body" id="rideRequestsContainer">
                    <?php if (count($rides) > 0): ?>
                        <?php foreach ($rides as $ride): ?>
                            <div class="ride-item available-ride" data-ride-id="<?php echo $ride['booking_id']; ?>">
                                <div class="ride-details">
                                    <h5>Ride from <?php echo htmlspecialchars($ride['pickup_location']); ?> to <?php echo htmlspecialchars($ride['dropoff_location']); ?></h5>
                                    <p>
                                        <i class="fas fa-user me-2"></i><?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?> •
                                        <?php if (!empty($ride['phone'])): ?>
                                            <i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($ride['phone']); ?> •
                                        <?php endif; ?>
                                        <i class="fas fa-money-bill me-2"></i>₱<?php echo $ride['fare_amount']; ?> •
                                        <?php echo getRideTypeBadge($ride); ?> • <!-- NEW: Added ride type badge -->
                                        <span class="badge <?php echo getStatusBadge($ride['booking_status']); ?>">
                                            <?php echo getStatusText($ride['booking_status']); ?> (Requested for You)
                                        </span>
                                    </p>
                                    <?php if (isScheduledRide($ride) && !empty($ride['scheduled_time'])): ?>
                                        <p class="text-muted">
                                            <small>
                                                <i class="fas fa-calendar-alt me-1"></i>
                                                Scheduled for: <?php echo formatScheduledDate($ride['scheduled_time']); ?>
                                            </small>
                                        </p>
                                    <?php else: ?>
                                        <p class="text-muted">
                                            <small>
                                                <i class="fas fa-bolt me-1"></i>
                                                Instant ride request
                                            </small>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <div class="ride-actions">
                                    <?php if ($online_status): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="accept_ride" class="btn btn-success me-2">
                                                <i class="fas fa-check-circle me-1"></i>Accept
                                            </button>
                                        </form>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="booking_id" value="<?php echo $ride['booking_id']; ?>">
                                            <button type="submit" name="reject_ride" class="btn btn-danger">
                                                <i class="fas fa-times-circle me-1"></i>Reject
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn btn-secondary" disabled title="You need to be online to accept rides">
                                            <i class="fas fa-wifi-slash me-1"></i>Go Online to Accept
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <div class="mt-3 text-center text-muted">
                            <i class="fas fa-info-circle"></i> Showing <?php echo count($rides); ?> ride request(s) specifically for you
                        </div>
                        
                    <?php else: ?>
                        <div class="no-rides">
                            <i class="fas fa-envelope-open" style="font-size: 3rem; margin-bottom: 15px;"></i>
                            <h3>No ride requests for you</h3>
                            <p>When passengers specifically request you for a ride, they will appear here.</p>
                            <?php if (!$online_status): ?>
                                <div class="alert alert-warning mt-3">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong>You are currently offline.</strong> 
                                    Passengers cannot see you as available when you're offline.
                                </div>
                            <?php else: ?>
                                <p class="text-muted">Passengers need to specifically select you when requesting a ride.</p>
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

                // Online status toggle functionality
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
                    
                    $.ajax({
                        url: 'driverdashboard.php',
                        method: 'POST',
                        data: { online_status: isOnline },
                        success: function(response) {
                            try {
                                const result = JSON.parse(response);
                                if (result.success) {
                                    updateStatusText(isOnline);
                                    
                                    // Show success message
                                    showAlert('Status updated successfully! ' + (isOnline ? 'You can now receive ride requests.' : 'You will not receive new ride requests.'), 'success');
                                    
                                    // Refresh the page to update ride requests
                                    setTimeout(function() {
                                        location.reload();
                                    }, 1500);
                                    
                                } else {
                                    alert('Error: ' + result.message);
                                    toggleSwitch.prop('checked', !isOnline);
                                    updateStatusText(!isOnline);
                                }
                            } catch (e) {
                                alert('An error occurred. Please try again.');
                                toggleSwitch.prop('checked', !isOnline);
                                updateStatusText(!isOnline);
                            }
                        },
                        error: function() {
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
                
                // Confirm ride actions
                $('form').on('submit', function(e) {
                    const buttonText = $(this).find('button[type="submit"]').text().trim();
                    let message = '';
                    
                    if (buttonText === 'Accept') {
                        message = 'Are you sure you want to accept this ride?';
                    } else if (buttonText === 'Start Ride') {
                        message = 'Are you sure you want to start this ride?';
                    } else if (buttonText === 'Complete Ride') {
                        message = 'Are you sure you want to complete this ride?';
                    } else if (buttonText === 'Cancel' || buttonText === 'Reject') {
                        message = 'Are you sure you want to cancel/reject this ride?';
                    }
                    
                    if (message && !confirm(message)) {
                        e.preventDefault();
                    }
                });
                
                // Auto-refresh every 30 seconds when online
                setInterval(function() {
                    if ($('#onlineToggle').is(':checked')) {
                        // Refresh the page to check for new rides
                        location.reload();
                    }
                }, 30000);
            });
        </script>
    </body>
</html>