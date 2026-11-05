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

// Geoapify API Key - IMPORTANT: Replace with your actual Geoapify API key
$geoapify_api_key = 'd1ef545d68ff40658706d67d169dace9'; // Get free API key from https://www.geoapify.com/

// Initialize variables
$error = '';
$success = '';
$passenger_info = [];
$available_drivers = [];
$nearby_drivers = [];
$total_drivers_count = 0;
$active_ride = null;

// Define Jasaan coordinates as center point
$jasaan_coords = [
    'lat' => 8.6542,
    'lng' => 124.7550
];

// Define barangay coordinates in Jasaan
$barangay_coords = [
    'Jasaan Lower' => ['lat' => 8.6542, 'lng' => 124.7550],
    'Punta Gorda' => ['lat' => 8.6580, 'lng' => 124.7600],
    'San Antonio' => ['lat' => 8.6500, 'lng' => 124.7500],
    'Jampason' => ['lat' => 8.6600, 'lng' => 124.7450],
    'Bobontugan' => ['lat' => 8.6650, 'lng' => 124.7400],
    'Kimaya' => ['lat' => 8.6700, 'lng' => 124.7350],
    'Solana Upper' => ['lat' => 8.6750, 'lng' => 124.7300],
    'Solana Lower' => ['lat' => 8.6800, 'lng' => 124.7250],
    'Aplaya' => ['lat' => 8.6550, 'lng' => 124.7650],
    'Corrales' => ['lat' => 8.6500, 'lng' => 124.7700],
    'Danao' => ['lat' => 8.6450, 'lng' => 124.7750],
    'I.S. Cruz' => ['lat' => 8.6400, 'lng' => 124.7800],
    'Luz Banzon' => ['lat' => 8.6350, 'lng' => 124.7850],
    'Natubo' => ['lat' => 8.6300, 'lng' => 124.7900],
    'San Isidro' => ['lat' => 8.6250, 'lng' => 124.7950],
    'San Nicolas' => ['lat' => 8.6200, 'lng' => 124.8000],
    'Upper Jasaan' => ['lat' => 8.6600, 'lng' => 124.7650]
];

// Handle booking form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_ride'])) {
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $driver_id = $_POST['driver_id'];
        $pickup_location = $_POST['pickup_location'];
        $dropoff_location = $_POST['dropoff_location'];
        $fare_amount = $_POST['fare_amount'];
        $estimated_distance = $_POST['estimated_distance'];
        $estimated_eta = $_POST['estimated_eta'];
        
        // Check if passenger already has an active ride
        $stmt = $conn->prepare("
            SELECT booking_id 
            FROM ride_bookings 
            WHERE passenger_id = :passenger_id 
            AND booking_status IN ('pending', 'accepted', 'ongoing')
            LIMIT 1
        ");
        $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $error = "You already have an active ride. Please complete your current ride before booking a new one.";
        } else {
            // Insert booking into database
            $stmt = $conn->prepare("
                INSERT INTO ride_bookings 
                (passenger_id, driver_id, pickup_location, dropoff_location, fare_amount, estimated_distance, estimated_eta, booking_status, created_at) 
                VALUES 
                (:passenger_id, :driver_id, :pickup_location, :dropoff_location, :fare_amount, :estimated_distance, :estimated_eta, 'pending', NOW())
            ");
            
            $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
            $stmt->bindParam(':driver_id', $driver_id);
            $stmt->bindParam(':pickup_location', $pickup_location);
            $stmt->bindParam(':dropoff_location', $dropoff_location);
            $stmt->bindParam(':fare_amount', $fare_amount);
            $stmt->bindParam(':estimated_distance', $estimated_distance);
            $stmt->bindParam(':estimated_eta', $estimated_eta);
            
            if ($stmt->execute()) {
                // Create notification for driver
                $booking_id = $conn->lastInsertId();
                
                // Get passenger name for notification
                $stmt = $conn->prepare("SELECT fname, lname FROM passengers WHERE passenger_id = :passenger_id");
                $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
                $stmt->execute();
                $passenger = $stmt->fetch(PDO::FETCH_ASSOC);
                $passenger_name = $passenger['fname'] . ' ' . $passenger['lname'];
                
                // Insert notification for driver
                $stmt = $conn->prepare("
                    INSERT INTO driver_notifications 
                    (driver_id, title, message, type, related_report_id, is_read) 
                    VALUES 
                    (:driver_id, 'New Ride Request', :message, 'info', :booking_id, 0)
                ");
                
                $notification_message = "New ride request from " . $passenger_name . 
                                       " from " . $pickup_location . " to " . $dropoff_location . 
                                       ". Fare: ₱" . $fare_amount;
                
                $stmt->bindParam(':driver_id', $driver_id);
                $stmt->bindParam(':message', $notification_message);
                $stmt->bindParam(':booking_id', $booking_id);
                $stmt->execute();
                
                $success = "Ride booked successfully! The driver has been notified.";
            } else {
                $error = "Failed to book ride. Please try again.";
            }
        }
        
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Handle ride completion via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'complete_ride') {
    header('Content-Type: application/json');
    
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $booking_id = $_POST['booking_id'] ?? 0;
        
        // Update ride status to completed
        $stmt = $conn->prepare("
            UPDATE ride_bookings 
            SET booking_status = 'completed', completed_at = NOW() 
            WHERE booking_id = :booking_id 
            AND passenger_id = :passenger_id
            AND booking_status IN ('accepted', 'ongoing')
        ");
        
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            // Update driver's availability
            $stmt = $conn->prepare("
                UPDATE drivers d
                JOIN ride_bookings rb ON d.driver_id = rb.driver_id
                SET d.is_available = 1
                WHERE rb.booking_id = :booking_id
            ");
            $stmt->bindParam(':booking_id', $booking_id);
            $stmt->execute();
            
            echo json_encode([
                'success' => true,
                'message' => 'Ride completed successfully!'
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'No active ride found to complete.'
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

// Handle AJAX request for nearby drivers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'get_nearby_drivers') {
    header('Content-Type: application/json');
    
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $user_lat = $_POST['user_lat'] ?? $jasaan_coords['lat'];
        $user_lng = $_POST['user_lng'] ?? $jasaan_coords['lng'];
        $radius = $_POST['radius'] ?? 5; // Default 5km radius
        
        // Get all available drivers
        $stmt = $conn->prepare("
            SELECT d.*, v.vehicle_type, v.vehicle_plate 
            FROM drivers d
            LEFT JOIN driver_vehicles v ON d.driver_id = v.driver_id
            WHERE d.is_available = 1 
            AND d.online_status = 1 
            AND d.is_restricted = 0
        ");
        $stmt->execute();
        $all_drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $nearby_drivers = [];
        
        // Calculate distance for each driver and filter by radius
        foreach ($all_drivers as $driver) {
            // Get random barangay for driver location
            $barangays = array_keys($barangay_coords);
            $driver_location = $barangays[array_rand($barangays)];
            $driver_coords = $barangay_coords[$driver_location] ?? $jasaan_coords;
            
            // Calculate distance
            $distance = calculateDistance(
                $user_lat, $user_lng,
                $driver_coords['lat'], $driver_coords['lng']
            );
            
            // Add distance to driver data
            $driver['distance'] = round($distance, 1);
            $driver['driver_lat'] = $driver_coords['lat'];
            $driver['driver_lng'] = $driver_coords['lng'];
            $driver['driver_location'] = $driver_location;
            
            // Check if driver is within radius
            if ($distance <= $radius) {
                $nearby_drivers[] = $driver;
            }
        }
        
        // Sort by distance
        usort($nearby_drivers, function($a, $b) {
            return $a['distance'] <=> $b['distance'];
        });
        
        echo json_encode([
            'success' => true,
            'nearby_drivers' => $nearby_drivers,
            'total_count' => count($all_drivers),
            'nearby_count' => count($nearby_drivers)
        ]);
        
    } catch (PDOException $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
    exit();
}

// Handle AJAX request for geocoding (address to coordinates)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'geocode_address') {
    header('Content-Type: application/json');
    
    $address = $_POST['address'] ?? '';
    
    if (empty($address)) {
        echo json_encode([
            'success' => false,
            'message' => 'Address is required'
        ]);
        exit();
    }
    
    // Use Geoapify Geocoding API
    $geocoding_url = "https://api.geoapify.com/v1/geocode/search?text=" . urlencode($address . ", Jasaan, Philippines") . "&apiKey=" . $geoapify_api_key;
    
    try {
        $response = file_get_contents($geocoding_url);
        $data = json_decode($response, true);
        
        if (isset($data['features']) && count($data['features']) > 0) {
            $feature = $data['features'][0];
            $coordinates = $feature['geometry']['coordinates'];
            $properties = $feature['properties'];
            
            echo json_encode([
                'success' => true,
                'lat' => $coordinates[1],
                'lng' => $coordinates[0],
                'formatted_address' => $properties['formatted'],
                'address_line1' => $properties['address_line1'] ?? '',
                'address_line2' => $properties['address_line2'] ?? '',
                'city' => $properties['city'] ?? '',
                'postcode' => $properties['postcode'] ?? ''
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'No results found for this address'
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Geocoding error: ' . $e->getMessage()
        ]);
    }
    exit();
}

// Handle AJAX request for reverse geocoding (coordinates to address)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'reverse_geocode') {
    header('Content-Type: application/json');
    
    $lat = $_POST['lat'] ?? '';
    $lng = $_POST['lng'] ?? '';
    
    if (empty($lat) || empty($lng)) {
        echo json_encode([
            'success' => false,
            'message' => 'Coordinates are required'
        ]);
        exit();
    }
    
    // Use Geoapify Reverse Geocoding API
    $reverse_geocoding_url = "https://api.geoapify.com/v1/geocode/reverse?lat=" . $lat . "&lon=" . $lng . "&apiKey=" . $geoapify_api_key;
    
    try {
        $response = file_get_contents($reverse_geocoding_url);
        $data = json_decode($response, true);
        
        if (isset($data['features']) && count($data['features']) > 0) {
            $feature = $data['features'][0];
            $properties = $feature['properties'];
            
            echo json_encode([
                'success' => true,
                'formatted_address' => $properties['formatted'],
                'address_line1' => $properties['address_line1'] ?? '',
                'address_line2' => $properties['address_line2'] ?? '',
                'city' => $properties['city'] ?? '',
                'postcode' => $properties['postcode'] ?? '',
                'country' => $properties['country'] ?? ''
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'No address found for these coordinates'
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Reverse geocoding error: ' . $e->getMessage()
        ]);
    }
    exit();
}

// Handle AJAX request for route calculation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_request']) && $_POST['ajax_request'] === 'calculate_route') {
    header('Content-Type: application/json');
    
    $start_lat = $_POST['start_lat'] ?? '';
    $start_lng = $_POST['start_lng'] ?? '';
    $end_lat = $_POST['end_lat'] ?? '';
    $end_lng = $_POST['end_lng'] ?? '';
    
    if (empty($start_lat) || empty($start_lng) || empty($end_lat) || empty($end_lng)) {
        echo json_encode([
            'success' => false,
            'message' => 'All coordinates are required'
        ]);
        exit();
    }
    
    // Use Geoapify Routing API
    $routing_url = "https://api.geoapify.com/v1/routing?waypoints=" . $start_lat . "," . $start_lng . "|" . $end_lat . "," . $end_lng . "&mode=drive&apiKey=" . $geoapify_api_key;
    
    try {
        $response = file_get_contents($routing_url);
        $data = json_decode($response, true);
        
        if (isset($data['features']) && count($data['features']) > 0) {
            $feature = $data['features'][0];
            $properties = $feature['properties'];
            
            echo json_encode([
                'success' => true,
                'distance' => $properties['distance'], // in meters
                'time' => $properties['time'], // in seconds
                'legs' => $properties['legs'] ?? []
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'No route found'
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Routing error: ' . $e->getMessage()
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
    
    // Get active ride for passenger (accepted or ongoing)
    $stmt = $conn->prepare("
        SELECT rb.*, 
               d.fname as driver_fname, 
               d.lname as driver_lname,
               d.phone as driver_phone,
               d.profile_picture as driver_photo,
               v.vehicle_type,
               v.vehicle_plate
        FROM ride_bookings rb
        LEFT JOIN drivers d ON rb.driver_id = d.driver_id
        LEFT JOIN driver_vehicles v ON d.driver_id = v.driver_id
        WHERE rb.passenger_id = :passenger_id 
        AND rb.booking_status IN ('accepted', 'ongoing')
        ORDER BY rb.created_at DESC 
        LIMIT 1
    ");
    $stmt->bindParam(':passenger_id', $_SESSION['user_id']);
    $stmt->execute();
    $active_ride = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // If there's an active ride, check if it's completed (this shouldn't happen but just in case)
    if ($active_ride && $active_ride['booking_status'] === 'completed') {
        $active_ride = null;
    }
    
    // Get available drivers (those with is_available = 1 and online_status = 1)
    $stmt = $conn->prepare("
        SELECT d.*, v.vehicle_type, v.vehicle_plate 
        FROM drivers d
        LEFT JOIN driver_vehicles v ON d.driver_id = v.driver_id
        WHERE d.is_available = 1 
        AND d.online_status = 1 
        AND d.is_restricted = 0
    ");
    $stmt->execute();
    $available_drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_drivers_count = count($available_drivers);
    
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

// Function to calculate distance between two coordinates in km
function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371; // Earth's radius in kilometers
    
    $latFrom = deg2rad($lat1);
    $lonFrom = deg2rad($lon1);
    $latTo = deg2rad($lat2);
    $lonTo = deg2rad($lon2);
    
    $latDelta = $latTo - $latFrom;
    $lonDelta = $lonTo - $lonFrom;
    
    $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
        cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));
    
    return $angle * $earthRadius;
}

// Function to estimate ETA based on distance and traffic
function estimateETA($distance, $traffic = 'normal') {
    $averageSpeed = 30; // Average speed in km/h
    
    // Adjust speed based on traffic
    if ($traffic == 'heavy') {
        $averageSpeed = 15;
    } elseif ($traffic == 'light') {
        $averageSpeed = 40;
    }
    
    $hours = $distance / $averageSpeed;
    $minutes = round($hours * 60);
    
    // Add buffer time
    $minutes += round($minutes * 0.2); // Add 20% buffer
    
    return max(3, $minutes); // Minimum 3 minutes
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Map & Find Rides</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.7.1/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet-control-geocoder/dist/Control.Geocoder.css" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
    <style>
        :root {
            --primary: #4285f4;
            --primary-light: #8ab4f8;
            --primary-dark: #1a56db;
            --secondary: #ff9f43;
            --secondary-light: #ffc791;
            --success: #34c759;
            --warning: #ffcc00;
            --danger: #ff3b30;
            --dark: #2c3e50;
            --light: #f8f9fa;
            --gray: #dfe6e9;
            --text-dark: #2d3436;
            --text-light: #636e72;
            --sidebar-width: 280px;
            --card-radius: 12px;
            --element-radius: 8px;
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
            overflow-x: hidden;
        }
        
        /* Dark Mode Styles */
        body.dark-mode {
            background-color: var(--bg-dark);
            color: var(--text-dark-mode);
        }
        
        body.dark-mode .main-content {
            background-color: var(--bg-dark);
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
        
        /* Non-scrollable Sidebar Styles */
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
            overflow: hidden;
        }
        
        .sidebar-header {
            padding: 25px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            flex-shrink: 0;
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
            flex-shrink: 0;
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
            overflow: hidden;
        }
        
        .nav-main {
            flex: 1;
            overflow-y: auto;
            min-height: 0;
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
            flex-shrink: 0;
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
        
        /* Page Header */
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
        
        /* UPDATED: Active Ride Section - Blue color like driver map.php */
        .active-ride-section {
            margin-bottom: 20px;
        }
        
        .active-ride-card {
            background: linear-gradient(120deg, #4285f4 0%, #1a56db 100%);
            color: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 10px 20px rgba(66, 133, 244, 0.3);
            margin-bottom: 20px;
            position: relative;
            overflow: hidden;
        }
        
        .active-ride-card::before {
            content: "";
            position: absolute;
            top: -20px;
            right: -20px;
            width: 120px;
            height: 120px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        
        .active-ride-card::after {
            content: "";
            position: absolute;
            bottom: -30px;
            right: 50px;
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        
        .active-ride-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            position: relative;
            z-index: 1;
        }
        
        .active-ride-header h3 {
            margin: 0;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            color: white;
            font-size: 1.8rem;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.2);
        }
        
        .ride-status-badge {
            background: rgba(255, 255, 255, 0.2);
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            color: white;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .ride-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
            position: relative;
            z-index: 1;
        }
        
        .ride-info-item {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px;
            border-radius: var(--element-radius);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: var(--transition);
        }
        
        .ride-info-item:hover {
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-2px);
        }
        
        .ride-info-item label {
            font-size: 0.85rem;
            opacity: 0.9;
            margin-bottom: 8px;
            display: block;
            color: rgba(255, 255, 255, 0.95);
            font-weight: 500;
        }
        
        .ride-info-item .value {
            font-weight: 600;
            font-size: 1.2rem;
            color: white;
        }
        
        .ride-info-item .value a {
            color: white;
            text-decoration: none;
            transition: var(--transition);
        }
        
        .ride-info-item .value a:hover {
            color: var(--secondary-light);
            text-decoration: underline;
        }
        
        /* Ride Action Buttons */
        .ride-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            position: relative;
            z-index: 1;
        }
        
        /* Stats Cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            transition: var(--transition);
        }
        
        body.dark-mode .stat-card {
            background: var(--bg-card-dark);
            border: 1px solid var(--border-dark);
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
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
        
        body.dark-mode .stat-info h3 {
            color: var(--text-dark-mode);
        }
        
        .stat-info p {
            color: var(--text-light);
            margin: 0;
        }
        
        /* Map Container */
        .map-container {
            position: relative;
            margin-bottom: 20px;
            height: 500px;
        }
        
        #map {
            height: 100%;
            border-radius: var(--card-radius);
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            transition: var(--transition);
        }
        
        .map-overlay {
            position: absolute;
            top: 10px;
            left: 10px;
            z-index: 1000;
            background: white;
            border-radius: var(--element-radius);
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            width: 300px;
            max-height: 400px;
            overflow-y: auto;
        }
        
        body.dark-mode .map-overlay {
            background: var(--bg-card-dark);
            border: 1px solid var(--border-dark);
        }
        
        .location-status {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .location-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 8px;
        }
        
        .location-dot.active {
            background-color: var(--success);
            animation: pulse 2s infinite;
        }
        
        .location-dot.inactive {
            background-color: var(--danger);
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        /* Controls */
        .controls-container {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .search-box {
            flex: 1;
            display: flex;
            gap: 10px;
        }
        
        .destination-input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid var(--gray);
            border-radius: var(--element-radius);
            font-size: 0.9rem;
            transition: var(--transition);
            background: white;
        }
        
        body.dark-mode .destination-input {
            background: var(--bg-dark);
            border-color: var(--border-dark);
        }
        
        .destination-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(66, 133, 244, 0.1);
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
        }
        
        .btn {
            padding: 10px 20px;
            border-radius: var(--element-radius);
            font-weight: 500;
            border: none;
            cursor: pointer;
            transition: var(--transition);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-primary {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
        }
        
        .btn-success {
            background-color: var(--success);
            color: white;
        }
        
        .btn-success:hover {
            background-color: #2da44e;
        }
        
        .btn-danger {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #e02d20;
        }
        
        .btn-outline {
            background-color: transparent;
            border: 1px solid var(--gray);
            color: var(--text-dark);
        }
        
        body.dark-mode .btn-outline {
            border-color: var(--border-dark);
            color: var(--text-dark-mode);
        }
        
        .btn-outline:hover {
            background-color: var(--light);
        }
        
        body.dark-mode .btn-outline:hover {
            background-color: var(--border-dark);
        }
        
        /* Nearby Drivers Section */
        .nearby-drivers-section {
            margin-bottom: 25px;
        }
        
        .nearby-drivers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        /* Driver List */
        .drivers-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .driver-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            transition: var(--transition);
            cursor: pointer;
            border: 2px solid transparent;
        }
        
        body.dark-mode .driver-card {
            background: var(--bg-card-dark);
            border-color: var(--border-dark);
        }
        
        .driver-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border-color: var(--primary);
        }
        
        .driver-card.selected {
            border-color: var(--primary);
            background-color: rgba(66, 133, 244, 0.05);
        }
        
        .driver-header {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .driver-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 500;
            margin-right: 10px;
        }
        
        .driver-info h5 {
            font-weight: 500;
            margin-bottom: 2px;
            color: var(--dark);
        }
        
        body.dark-mode .driver-info h5 {
            color: var(--text-dark-mode);
        }
        
        .driver-info .rating {
            color: var(--warning);
            font-size: 0.85rem;
        }
        
        .driver-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
            font-size: 0.85rem;
        }
        
        .detail-item {
            display: flex;
            align-items: center;
            gap: 5px;
            color: var(--text-light);
        }
        
        body.dark-mode .detail-item {
            color: var(--text-muted-dark);
        }
        
        .detail-item i {
            color: var(--primary);
        }
        
        .driver-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px solid var(--gray);
        }
        
        body.dark-mode .driver-footer {
            border-top-color: var(--border-dark);
        }
        
        .price {
            font-weight: 600;
            color: var(--success);
            font-size: 1.1rem;
        }
        
        .distance {
            color: var(--text-light);
            font-size: 0.85rem;
        }
        
        /* Modal Styles */
        .modal-content {
            border-radius: var(--card-radius);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.15);
        }
        
        body.dark-mode .modal-content {
            background-color: var(--bg-card-dark);
            color: var(--text-dark-mode);
            border: 1px solid var(--border-dark);
        }
        
        .modal-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
            padding: 15px;
        }
        
        body.dark-mode .modal-header {
            border-bottom-color: var(--border-dark);
        }
        
        .modal-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.1);
            padding: 15px;
        }
        
        body.dark-mode .modal-footer {
            border-top-color: var(--border-dark);
        }
        
        /* Loading Spinner */
        .loading-spinner {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        
        .spinner {
            width: 50px;
            height: 50px;
            border: 5px solid var(--light);
            border-top: 5px solid var(--primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Custom Map Popups */
        .leaflet-popup-content {
            font-family: 'Poppins', sans-serif;
        }
        
        .driver-popup {
            min-width: 200px;
        }
        
        .driver-popup b {
            color: var(--primary);
            font-size: 1.1rem;
        }
        
        .driver-popup button {
            margin-top: 10px;
            width: 100%;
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
                padding: 15px;
            }
            
            .main-content.active {
                margin-left: var(--sidebar-width);
                width: calc(100% - var(--sidebar-width));
            }
            
            #sidebarToggle {
                display: block;
                position: fixed;
                top: 15px;
                left: 15px;
                z-index: 1100;
                background: var(--primary);
                color: white;
                border: none;
                padding: 8px;
                border-radius: var(--element-radius);
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
                transition: var(--transition);
                font-size: 0.9rem;
            }
            
            .controls-container {
                flex-direction: column;
            }
            
            .stats-cards {
                grid-template-columns: 1fr;
            }
            
            .nearby-drivers-grid,
            .drivers-list {
                grid-template-columns: 1fr;
            }
            
            .map-overlay {
                width: calc(100% - 30px);
                left: 15px;
            }
            
            .map-container {
                height: 400px;
            }
            
            .ride-info-grid {
                grid-template-columns: 1fr;
            }
            
            .active-ride-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .ride-status-badge {
                align-self: flex-start;
            }
            
            .ride-actions {
                flex-direction: column;
            }
        }
        
        @media (min-width: 993px) {
            #sidebarToggle {
                display: none;
            }
        }
        
        /* New styles for nearby drivers */
        .nearby-badge {
            background-color: var(--success);
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.75rem;
            margin-left: 5px;
        }
        
        .distance-badge {
            background-color: var(--primary);
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.75rem;
        }
        
        .nearby-driver-card {
            border-left: 4px solid var(--success);
        }
        
        /* Geoapify specific styles */
        .geocode-results {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid #ddd;
            border-radius: 5px;
            margin-top: 5px;
        }
        
        .geocode-result-item {
            padding: 8px;
            cursor: pointer;
            border-bottom: 1px solid #eee;
        }
        
        .geocode-result-item:hover {
            background-color: #f8f9fa;
        }
        
        .geocode-result-item:last-child {
            border-bottom: none;
        }
        
        .geocode-address-type {
            font-size: 0.8em;
            color: #666;
            background-color: #e9ecef;
            padding: 2px 5px;
            border-radius: 3px;
            margin-left: 5px;
        }
        
        body.dark-mode .geocode-result-item:hover {
            background-color: #2a2f35;
        }
        
        body.dark-mode .geocode-address-type {
            background-color: #3a3f45;
            color: #ccc;
        }
        
        /* Add this to your existing CSS */
        .search-box {
            position: relative;
        }
        
        .address-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #ddd;
            border-radius: 5px;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
        }
        
        body.dark-mode .address-results {
            background: var(--bg-card-dark);
            border-color: var(--border-dark);
        }
        
        .address-result-item {
            padding: 8px 12px;
            cursor: pointer;
            border-bottom: 1px solid #eee;
        }
        
        body.dark-mode .address-result-item {
            border-bottom-color: var(--border-dark);
        }
        
        .address-result-item:hover {
            background-color: #f8f9fa;
        }
        
        body.dark-mode .address-result-item:hover {
            background-color: #2a2f35;
        }
        
        .address-result-item:last-child {
            border-bottom: none;
        }
        
        .address-details {
            font-size: 0.8em;
            color: #666;
        }
        
        body.dark-mode .address-details {
            color: #aaa;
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
                    <a href="dashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="map.php" class="nav-link active">
                        <i class="fas fa-map-marked-alt"></i> Find Rides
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
        <button id="sidebarToggle" class="btn btn-primary">
            <i class="fas fa-bars"></i>
        </button>
        
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-car"></i> Find Your Ride</h1>
            <p>Enter your destination to find available drivers nearby. Click on a driver to see their location.</p>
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
        
        <!-- UPDATED: Active Ride Section - Blue color, with action buttons -->
        <?php if ($active_ride): ?>
        <div class="active-ride-section">
            <div class="active-ride-card">
                <div class="active-ride-header">
                    <h3><i class="fas fa-car"></i> Active Ride</h3>
                    <span class="ride-status-badge"><?php echo strtoupper($active_ride['booking_status']); ?></span>
                </div>
                
                <div class="ride-info-grid">
                    <div class="ride-info-item">
                        <label>Driver</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['driver_fname'] . ' ' . $active_ride['driver_lname']); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Driver Phone</label>
                        <div class="value">
                            <?php if (!empty($active_ride['driver_phone'])): ?>
                                <a href="tel:<?php echo htmlspecialchars($active_ride['driver_phone']); ?>">
                                    <i class="fas fa-phone"></i> <?php echo htmlspecialchars($active_ride['driver_phone']); ?>
                                </a>
                            <?php else: ?>
                                Not available
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="ride-info-item">
                        <label>Pickup Location</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['pickup_location']); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Dropoff Location</label>
                        <div class="value"><?php echo htmlspecialchars($active_ride['dropoff_location']); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Fare</label>
                        <div class="value">₱<?php echo number_format($active_ride['fare_amount'], 2); ?></div>
                    </div>
                    <div class="ride-info-item">
                        <label>Vehicle</label>
                        <div class="value"><?php echo htmlspecialchars(($active_ride['vehicle_type'] ?? 'Car') . ' • ' . ($active_ride['vehicle_plate'] ?? 'N/A')); ?></div>
                    </div>
                </div>
                
                <!-- Ride Action Buttons -->
                <div class="ride-actions">
                    <button class="btn btn-success" onclick="completeRide(<?php echo $active_ride['booking_id']; ?>)">
                        <i class="fas fa-check-circle"></i> Mark as Completed
                    </button>
                    <button class="btn btn-outline" onclick="cancelRide(<?php echo $active_ride['booking_id']; ?>)">
                        <i class="fas fa-times-circle"></i> Cancel Ride
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Geoapify API Key (hidden) -->
        <input type="hidden" id="geoapifyApiKey" value="<?php echo htmlspecialchars($geoapify_api_key); ?>">
        <input type="hidden" id="passengerId" value="<?php echo $_SESSION['user_id']; ?>">
        
        <!-- Stats Cards -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3 id="totalDriversCount"><?php echo $total_drivers_count; ?></h3>
                    <p>Total Drivers Available</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-map-marker-alt"></i>
                </div>
                <div class="stat-info">
                    <h3 id="nearbyDriversCount">0</h3>
                    <p>Drivers Nearby</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3 id="averageETA">0</h3>
                    <p>Average ETA (min)</p>
                </div>
            </div>
        </div>
        
        <!-- Only show booking controls if there's no active ride -->
        <?php if (!$active_ride): ?>
        <!-- Controls -->
        <div class="controls-container">
            <div class="search-box">
                <input type="text" class="destination-input" placeholder="Enter your destination address" id="destinationInput">
                <div class="address-results" id="addressResults"></div>
                <select class="destination-input" id="destinationSelect" style="max-width: 250px;">
                    <option value="">Select Barangay</option>
                    <?php foreach ($barangay_coords as $barangay => $coords): ?>
                        <option value="<?php echo htmlspecialchars($barangay); ?>"><?php echo htmlspecialchars($barangay); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary" id="searchBtn">
                    <i class="fas fa-search"></i> Search
                </button>
            </div>
            <div class="action-buttons">
                <button class="btn btn-outline" id="refreshBtn">
                    <i class="fas fa-sync-alt"></i> Refresh Drivers
                </button>
                <button class="btn btn-success" id="bookRideBtn" disabled>
                    <i class="fas fa-car"></i> Book Selected Ride
                </button>
            </div>
        </div>
        <?php else: ?>
        <!-- Message when there's an active ride -->
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> You have an active ride. Please complete or cancel your current ride before booking a new one.
        </div>
        <?php endif; ?>
        
        <!-- Map Container -->
        <div class="map-container">
            <div id="map"></div>
            <div class="map-overlay">
                <div class="location-status">
                    <div class="location-dot" id="locationStatus"></div>
                    <span id="locationText">Getting your location...</span>
                </div>
                <div id="selectedDriverInfo" style="display: none; margin-top: 10px;">
                    <h6 class="mb-2">Selected Driver</h6>
                    <div id="driverDetails"></div>
                </div>
                <div id="routeInfo" style="display: none; margin-top: 10px;">
                    <h6 class="mb-2">Route Information</h6>
                    <div id="routeDetails"></div>
                </div>
                <div id="nearbyInfo" style="margin-top: 10px;">
                    <h6 class="mb-2">Nearby Drivers (<span id="mapNearbyCount">0</span>)</h6>
                    <div id="nearbyList"></div>
                </div>
            </div>
        </div>
        
        <!-- Only show driver listings if there's no active ride -->
        <?php if (!$active_ride): ?>
        <!-- Nearby Drivers Section -->
        <div class="nearby-drivers-section">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-map-marker-alt"></i> Nearby Drivers <span class="badge bg-success" id="nearbyDriversBadge">0</span></h5>
                    <small class="text-muted">Drivers within 5km radius from your location</small>
                </div>
                <div class="card-body">
                    <div class="nearby-drivers-grid" id="nearbyDriversGrid">
                        <!-- Nearby drivers will be populated by JavaScript -->
                        <div class="text-center py-4">
                            <i class="fas fa-map-marker-alt text-muted" style="font-size: 2rem;"></i>
                            <p class="mt-2">Getting your location to find nearby drivers...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Available Drivers Section -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-users"></i> All Available Drivers (<span id="totalDriversHeader"><?php echo count($available_drivers); ?></span>)</h5>
            </div>
            <div class="card-body">
                <div class="drivers-list" id="driversList">
                    <?php if (empty($available_drivers)): ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> No drivers available at the moment. Please try again later.
                        </div>
                    <?php else: ?>
                        <?php foreach ($available_drivers as $index => $driver): ?>
                            <?php
                            // Get random barangay for driver location
                            $barangays = array_keys($barangay_coords);
                            $driver_location = $barangays[array_rand($barangays)];
                            $driver_coords = $barangay_coords[$driver_location] ?? $jasaan_coords;
                            
                            // Calculate distance from user to driver (will be calculated dynamically in JS)
                            $distance = 0; // Will be calculated in JavaScript
            
                            // Calculate estimated price based on base rate and distance (will be updated in JS)
                            $basePrice = 50.00; // Base fare
                            $price = $basePrice; // Initial price
                            
                            // Calculate ETA (will be updated in JS)
                            $eta = 0;
                            ?>
                            <div class="driver-card" 
                                 data-driver-id="<?php echo $driver['driver_id']; ?>"
                                 data-lat="<?php echo $driver_coords['lat']; ?>"
                                 data-lng="<?php echo $driver_coords['lng']; ?>"
                                 data-location="<?php echo htmlspecialchars($driver_location); ?>"
                                 data-name="<?php echo htmlspecialchars(($driver['fname'] ?? 'Driver') . ' ' . ($driver['lname'] ?? '')); ?>"
                                 data-vehicle="<?php echo htmlspecialchars(($driver['vehicle_type'] ?? 'Car') . ' - ' . ($driver['vehicle_plate'] ?? 'ABC-123')); ?>"
                                 data-base-price="<?php echo $basePrice; ?>"
                                 data-rating="<?php echo $driver['rating'] ?? '5.0'; ?>"
                                 data-total-rides="<?php echo $driver['total_rides'] ?? 0; ?>">
                                <div class="driver-header">
                                    <div class="driver-avatar">
                                        <?php echo getInitials($driver['fname'] ?? '', $driver['lname'] ?? ''); ?>
                                    </div>
                                    <div class="driver-info">
                                        <h5><?php echo htmlspecialchars(($driver['fname'] ?? 'Driver') . ' ' . ($driver['lname'] ?? '')); ?></h5>
                                        <div class="rating">
                                            <i class="fas fa-star"></i> 
                                            <?php echo number_format($driver['rating'] ?? (rand(40, 50) / 10), 1); ?> 
                                            (<?php echo $driver['total_rides'] ?? rand(50, 200); ?> rides)
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="driver-details">
                                    <div class="detail-item">
                                        <i class="fas fa-car"></i>
                                        <span><?php echo htmlspecialchars($driver['vehicle_type'] ?? 'Car'); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <i class="fas fa-id-card"></i>
                                        <span><?php echo htmlspecialchars($driver['vehicle_plate'] ?? 'ABC-123'); ?></span>
                                    </div>
                                    <div class="detail-item">
                                        <i class="fas fa-star"></i>
                                        <span><?php echo number_format($driver['rating'] ?? 5.0, 1); ?> Rating</span>
                                    </div>
                                    <div class="detail-item">
                                        <i class="fas fa-road"></i>
                                        <span><?php echo $driver['total_rides'] ?? 0; ?> Rides</span>
                                    </div>
                                </div>
                                
                                <div class="driver-footer">
                                    <div>
                                        <div class="price" id="price-<?php echo $driver['driver_id']; ?>">₱<?php echo number_format($price, 2); ?></div>
                                        <div class="distance" id="distance-<?php echo $driver['driver_id']; ?>">Location: <?php echo $driver_location; ?></div>
                                    </div>
                                    <div class="text-end">
                                        <div class="text-primary fw-bold" id="eta-<?php echo $driver['driver_id']; ?>">ETA: Calculating...</div>
                                        <small class="text-muted">Click to view on map</small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Loading Spinner -->
    <div class="loading-spinner" id="loadingSpinner">
        <div class="spinner"></div>
    </div>

    <!-- Ride Booking Modal -->
    <div class="modal fade" id="bookingModal" tabindex="-1" aria-labelledby="bookingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="bookingModalLabel">Confirm Ride Booking</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="bookingForm" method="POST" action="">
                    <div class="modal-body">
                        <div id="bookingDetails">
                            <!-- Booking details will be inserted here -->
                        </div>
                        <input type="hidden" name="book_ride" value="1">
                        <input type="hidden" name="driver_id" id="bookingDriverId">
                        <input type="hidden" name="pickup_location" id="bookingPickupLocation">
                        <input type="hidden" name="dropoff_location" id="bookingDropoffLocation">
                        <input type="hidden" name="fare_amount" id="bookingFareAmount">
                        <input type="hidden" name="estimated_distance" id="bookingDistance">
                        <input type="hidden" name="estimated_eta" id="bookingETA">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Confirm Booking</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Cancel Ride Confirmation Modal -->
    <div class="modal fade" id="cancelRideModal" tabindex="-1" aria-labelledby="cancelRideModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cancelRideModalLabel">Cancel Ride</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to cancel this ride? This action cannot be undone.</p>
                    <input type="hidden" id="cancelBookingId" value="">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-bs-dismiss="modal">No, Keep Ride</button>
                    <button type="button" class="btn btn-danger" onclick="confirmCancelRide()">Yes, Cancel Ride</button>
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
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to logout from your account?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                    <a href="../logout.php" class="btn btn-primary">Logout</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.7.1/dist/leaflet.js"></script>
    <script src="https://unpkg.com/leaflet-control-geocoder/dist/Control.Geocoder.js"></script>
    <script>
        $(document).ready(function() {
            // Initialize variables
            let map, userMarker, userLocation = null;
            let driverMarkers = [];
            let selectedDriver = null;
            let destinationMarker = null;
            let userRouteControl = null;
            let destinationRouteControl = null;
            let currentDestination = null;
            let currentDestinationCoords = null;
            let nearbyDrivers = [];
            let geoapifyApiKey = $('#geoapifyApiKey').val();
            let passengerId = $('#passengerId').val();
            let hasActiveRide = <?php echo $active_ride ? 'true' : 'false'; ?>;
            
            // If there's an active ride, disable booking functionality
            if (hasActiveRide) {
                $('.driver-card').css('pointer-events', 'none').css('opacity', '0.6');
                $('#destinationInput, #destinationSelect, #searchBtn').prop('disabled', true);
            }
            
            // Geoapify autocomplete for address input
            let addressTimeout;
            $('#destinationInput').on('input', function() {
                if (hasActiveRide) return;
                clearTimeout(addressTimeout);
                const query = $(this).val().trim();
                
                if (query.length < 3) {
                    $('#addressResults').hide().empty();
                    return;
                }
                
                addressTimeout = setTimeout(() => {
                    searchAddresses(query);
                }, 300);
            });
            
            // Search addresses using Geoapify
            function searchAddresses(query) {
                if (!geoapifyApiKey || geoapifyApiKey === 'YOUR_GEOAPIFY_API_KEY') {
                    console.warn('Geoapify API key not configured');
                    return;
                }
                
                const url = `https://api.geoapify.com/v1/geocode/autocomplete?text=${encodeURIComponent(query + ', Jasaan, Philippines')}&apiKey=${geoapifyApiKey}`;
                
                $.ajax({
                    url: url,
                    method: 'GET',
                    success: function(data) {
                        if (data.features && data.features.length > 0) {
                            displayAddressResults(data.features);
                        } else {
                            $('#addressResults').hide().empty();
                        }
                    },
                    error: function() {
                        $('#addressResults').hide().empty();
                    }
                });
            }
            
            // Display address results
            function displayAddressResults(features) {
                const resultsDiv = $('#addressResults');
                resultsDiv.empty();
                
                features.forEach(feature => {
                    const properties = feature.properties;
                    const item = $('<div>').addClass('address-result-item');
                    
                    item.html(`
                        <div><strong>${properties.formatted}</strong></div>
                        <div class="address-details">
                            ${properties.address_line1 || ''} 
                            ${properties.address_line2 ? ', ' + properties.address_line2 : ''}
                        </div>
                    `);
                    
                    item.on('click', function() {
                        $('#destinationInput').val(properties.formatted);
                        resultsDiv.hide();
                        
                        // Store the coordinates for later use
                        currentDestinationCoords = {
                            lat: feature.geometry.coordinates[1],
                            lng: feature.geometry.coordinates[0]
                        };
                        currentDestination = properties.formatted;
                        
                        // Show on map
                        showDestinationOnMap(properties.formatted, currentDestinationCoords);
                    });
                    
                    resultsDiv.append(item);
                });
                
                resultsDiv.show();
            }
            
            // Hide address results when clicking outside
            $(document).on('click', function(e) {
                if (!$(e.target).closest('.search-box').length) {
                    $('#addressResults').hide();
                }
            });
            
            // Show destination on map
            function showDestinationOnMap(address, coords) {
                // Remove existing destination marker
                if (destinationMarker) {
                    map.removeLayer(destinationMarker);
                }
                
                // Add destination marker
                destinationMarker = L.marker([coords.lat, coords.lng], {
                    icon: L.icon({
                        iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-orange.png',
                        shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                        iconSize: [25, 41],
                        iconAnchor: [12, 41],
                        popupAnchor: [1, -34],
                        shadowSize: [41, 41]
                    })
                }).addTo(map)
                .bindPopup(`<b>Destination</b><br>${address}`)
                .openPopup();
                
                // Center map on destination
                map.setView([coords.lat, coords.lng], 14);
                
                // Show routes
                if (selectedDriver) {
                    showRouteToDestination();
                }
            }
            
            // Initialize map
            function initMap(lat, lng) {
                const defaultCoords = [<?php echo $jasaan_coords['lat']; ?>, <?php echo $jasaan_coords['lng']; ?>];
                
                // Use user location if available, otherwise use default
                const mapCoords = userLocation ? [userLocation.lat, userLocation.lng] : defaultCoords;
                
                // Initialize map
                map = L.map('map').setView(mapCoords, 14);
                
                // Use OpenStreetMap tiles
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                    maxZoom: 19
                }).addTo(map);
                
                // Add Geoapify geocoder control
                if (geoapifyApiKey && geoapifyApiKey !== 'YOUR_GEOAPIFY_API_KEY') {
                    L.Control.geocoder({
                        defaultMarkGeocode: false,
                        geocoder: L.Control.Geocoder.geoapify(geoapifyApiKey),
                        placeholder: 'Search for an address...',
                        errorMessage: 'Nothing found.',
                        suggestMinLength: 3,
                        suggestTimeout: 250,
                        markers: false
                    })
                    .on('markgeocode', function(e) {
                        if (hasActiveRide) return;
                        const result = e.geocode;
                        const address = result.name;
                        const center = result.center;
                        
                        $('#destinationInput').val(address);
                        currentDestination = address;
                        currentDestinationCoords = { lat: center.lat, lng: center.lng };
                        
                        showDestinationOnMap(address, currentDestinationCoords);
                    })
                    .addTo(map);
                }
                
                // Add user marker if location is available
                if (userLocation) {
                    addUserMarker();
                }
                
                // Add drivers from PHP data only if no active ride
                if (!hasActiveRide) {
                    addDriverMarkers();
                }
                
                // Add map controls
                L.control.scale().addTo(map);
            }
            
            // Add user marker with reverse geocoding
            function addUserMarker() {
                if (userMarker) {
                    map.removeLayer(userMarker);
                }
                
                userMarker = L.marker([userLocation.lat, userLocation.lng], {
                    icon: L.icon({
                        iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-blue.png',
                        shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                        iconSize: [25, 41],
                        iconAnchor: [12, 41],
                        popupAnchor: [1, -34],
                        shadowSize: [41, 41]
                    })
                }).addTo(map);
                
                // Get address from coordinates using reverse geocoding
                getAddressFromCoordinates(userLocation.lat, userLocation.lng).then(address => {
                    userMarker.bindPopup(`<b>Your Location</b><br>${address}`).openPopup();
                    $('#locationText').html(`
                        <strong>Location Found</strong><br>
                        <small>${address}</small>
                    `);
                }).catch(error => {
                    userMarker.bindPopup('<b>Your Location</b><br>You are here').openPopup();
                    $('#locationText').html(`
                        <strong>Location Found</strong><br>
                        <small>Lat: ${userLocation.lat.toFixed(6)}, Lng: ${userLocation.lng.toFixed(6)}</small>
                    `);
                });
                
                // Update driver distances after user location is set
                updateDriverDistances();
                
                // Load nearby drivers only if no active ride
                if (!hasActiveRide) {
                    loadNearbyDrivers();
                }
            }
            
            // Get address from coordinates using Geoapify reverse geocoding
            function getAddressFromCoordinates(lat, lng) {
                return new Promise((resolve, reject) => {
                    if (!geoapifyApiKey || geoapifyApiKey === 'YOUR_GEOAPIFY_API_KEY') {
                        reject('API key not configured');
                        return;
                    }
                    
                    $.ajax({
                        url: '',
                        type: 'POST',
                        data: {
                            ajax_request: 'reverse_geocode',
                            lat: lat,
                            lng: lng
                        },
                        success: function(response) {
                            if (response.success) {
                                resolve(response.formatted_address);
                            } else {
                                reject(response.message);
                            }
                        },
                        error: function() {
                            reject('Failed to get address');
                        }
                    });
                });
            }
            
            // Load nearby drivers via AJAX
            function loadNearbyDrivers() {
                if (!userLocation || hasActiveRide) return;
                
                $.ajax({
                    url: '',
                    type: 'POST',
                    data: {
                        ajax_request: 'get_nearby_drivers',
                        user_lat: userLocation.lat,
                        user_lng: userLocation.lng,
                        radius: 5 // 5km radius
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            nearbyDrivers = response.nearby_drivers;
                            
                            // Update counts
                            $('#nearbyDriversCount').text(response.nearby_count);
                            $('#mapNearbyCount').text(response.nearby_count);
                            $('#nearbyDriversBadge').text(response.nearby_count);
                            $('#totalDriversCount').text(response.total_count);
                            
                            // Update nearby drivers grid
                            updateNearbyDriversGrid();
                            
                            // Update nearby drivers list in map overlay
                            updateNearbyDriversList();
                            
                            // Calculate and update average ETA
                            calculateAverageETA();
                        }
                    },
                    error: function() {
                        console.log('Error loading nearby drivers');
                    }
                });
            }
            
            // Update nearby drivers grid
            function updateNearbyDriversGrid() {
                const grid = $('#nearbyDriversGrid');
                
                if (nearbyDrivers.length === 0) {
                    grid.html(`
                        <div class="text-center py-4">
                            <i class="fas fa-users text-muted" style="font-size: 2rem;"></i>
                            <p class="mt-2">No drivers found nearby</p>
                            <small class="text-muted">Try refreshing or check back later</small>
                        </div>
                    `);
                    return;
                }
                
                let html = '';
                nearbyDrivers.forEach(function(driver) {
                    const initials = getInitials(driver.fname, driver.lname);
                    const price = calculatePrice(driver.distance);
                    const eta = estimateETA(driver.distance);
                    
                    html += `
                        <div class="driver-card nearby-driver-card" 
                             data-driver-id="${driver.driver_id}"
                             data-lat="${driver.driver_lat}"
                             data-lng="${driver.driver_lng}"
                             data-location="${driver.driver_location}"
                             data-name="${driver.fname} ${driver.lname}"
                             data-vehicle="${driver.vehicle_type} - ${driver.vehicle_plate}"
                             data-base-price="50"
                             data-rating="${driver.rating || '5.0'}"
                             data-total-rides="${driver.total_rides || 0}">
                            <div class="driver-header">
                                <div class="driver-avatar">
                                    ${initials}
                                </div>
                                <div class="driver-info">
                                    <h5>${driver.fname} ${driver.lname} <span class="nearby-badge">Nearby</span></h5>
                                    <div class="rating">
                                        <i class="fas fa-star"></i> ${driver.rating || '5.0'} (${driver.total_rides || 0} rides)
                                    </div>
                                </div>
                            </div>
                            
                            <div class="driver-details">
                                <div class="detail-item">
                                    <i class="fas fa-car"></i>
                                    <span>${driver.vehicle_type || 'Car'}</span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-id-card"></i>
                                    <span>${driver.vehicle_plate || 'ABC-123'}</span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-road"></i>
                                    <span class="distance-badge">${driver.distance} km</span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-clock"></i>
                                    <span>${eta} min</span>
                                </div>
                            </div>
                            
                            <div class="driver-footer">
                                <div>
                                    <div class="price">₱${price.toFixed(2)}</div>
                                    <div class="distance">${driver.driver_location}</div>
                                </div>
                                <div class="text-end">
                                    <div class="text-primary fw-bold">ETA: ${eta} min</div>
                                    <small class="text-muted">Click to select</small>
                                </div>
                            </div>
                        </div>
                    `;
                });
                
                grid.html(html);
            }
            
            // Update nearby drivers list in map overlay
            function updateNearbyDriversList() {
                const list = $('#nearbyList');
                
                if (nearbyDrivers.length === 0) {
                    list.html('<small class="text-muted">No drivers nearby</small>');
                    return;
                }
                
                let html = '<div class="list-group">';
                nearbyDrivers.slice(0, 3).forEach(function(driver) {
                    const eta = estimateETA(driver.distance);
                    html += `
                        <div class="list-group-item list-group-item-action p-2" 
                             style="cursor: pointer;"
                             onclick="selectDriverFromList(${driver.driver_id})">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong>${driver.fname} ${driver.lname}</strong>
                                    <div class="small">${driver.vehicle_type} • ${driver.distance} km</div>
                                </div>
                                <div class="text-end">
                                    <div class="text-success fw-bold">${eta} min</div>
                                    <span class="badge bg-primary">${driver.distance} km</span>
                                </div>
                            </div>
                        </div>
                    `;
                });
                
                if (nearbyDrivers.length > 3) {
                    html += `
                        <div class="list-group-item text-center p-2">
                            <small class="text-muted">+${nearbyDrivers.length - 3} more drivers nearby</small>
                        </div>
                    `;
                }
                
                html += '</div>';
                list.html(html);
            }
            
            // Calculate average ETA
            function calculateAverageETA() {
                if (nearbyDrivers.length === 0) {
                    $('#averageETA').text('0');
                    return;
                }
                
                let totalETA = 0;
                nearbyDrivers.forEach(function(driver) {
                    totalETA += estimateETA(driver.distance);
                });
                
                const averageETA = Math.round(totalETA / nearbyDrivers.length);
                $('#averageETA').text(averageETA);
            }
            
            // Calculate price based on distance
            function calculatePrice(distance) {
                const basePrice = 50;
                const pricePerKm = 10;
                return basePrice + (distance * pricePerKm);
            }
            
            // Add driver markers to map
            function addDriverMarkers() {
                // Clear existing markers
                driverMarkers.forEach(marker => map.removeLayer(marker));
                driverMarkers = [];
                
                // Get all driver cards
                $('.driver-card').each(function() {
                    const $card = $(this);
                    const lat = parseFloat($card.data('lat'));
                    const lng = parseFloat($card.data('lng'));
                    const name = $card.data('name');
                    const vehicle = $card.data('vehicle');
                    const basePrice = parseFloat($card.data('base-price'));
                    const driverId = $card.data('driver-id');
                    const location = $card.data('location');
                    
                    if (!isNaN(lat) && !isNaN(lng)) {
                        // Create custom driver icon
                        const driverIcon = L.icon({
                            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-green.png',
                            shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                            iconSize: [25, 41],
                            iconAnchor: [12, 41],
                            popupAnchor: [1, -34],
                            shadowSize: [41, 41]
                        });
                        
                        // Create marker
                        const marker = L.marker([lat, lng], {
                            icon: driverIcon,
                            driverId: driverId
                        }).addTo(map);
                        
                        // Store marker reference
                        driverMarkers.push(marker);
                        
                        // Add click event to marker
                        marker.on('click', function() {
                            selectDriver(driverId);
                        });
                        
                        // Add popup with updated price
                        updateDriverPopup(marker, driverId);
                    }
                });
            }
            
            // Update driver popup with current information
            function updateDriverPopup(marker, driverId) {
                const $card = $(`.driver-card[data-driver-id="${driverId}"]`);
                if ($card.length) {
                    const name = $card.data('name');
                    const vehicle = $card.data('vehicle');
                    const location = $card.data('location');
                    const price = $card.data('price') || $card.data('base-price');
                    const distance = $card.data('distance') || 0;
                    const eta = $card.data('eta') || 'Calculating...';
                    
                    marker.bindPopup(`
                        <div class="driver-popup">
                            <b>${name}</b><br>
                            <small>${vehicle}</small><br>
                            <small>Location: ${location}</small><br>
                            <small>Price: ₱${parseFloat(price).toFixed(2)}</small><br>
                            <small>Distance: ${distance} km</small><br>
                            <small>ETA: ${eta} min</small><br>
                            <button class="btn btn-sm btn-primary mt-2 select-driver-btn" data-driver-id="${driverId}">
                                Select Driver
                            </button>
                        </div>
                    `);
                    
                    // Add event listener to select driver button in popup
                    marker.on('popupopen', function() {
                        $('.select-driver-btn').off('click').on('click', function() {
                            const driverId = $(this).data('driver-id');
                            selectDriver(driverId);
                            marker.closePopup();
                        });
                    });
                }
            }
            
            // Update driver distances and prices based on user location
            function updateDriverDistances() {
                if (!userLocation || hasActiveRide) return;
                
                $('.driver-card').each(function() {
                    const $card = $(this);
                    const driverId = $card.data('driver-id');
                    const lat = parseFloat($card.data('lat'));
                    const lng = parseFloat($card.data('lng'));
                    const basePrice = parseFloat($card.data('base-price'));
                    
                    if (!isNaN(lat) && !isNaN(lng)) {
                        // Calculate distance from user to driver
                        const distance = calculateDistance(
                            userLocation.lat, userLocation.lng,
                            lat, lng
                        );
                        
                        // Calculate price based on distance
                        const pricePerKm = 10; // 10 pesos per km
                        const price = basePrice + (distance * pricePerKm);
                        
                        // Calculate ETA
                        const eta = estimateETA(distance);
                        
                        // Update card data
                        $card.data('distance', distance);
                        $card.data('price', price);
                        $card.data('eta', eta);
                        
                        // Update UI
                        $(`#distance-${driverId}`).html(`Distance: ${distance.toFixed(1)} km`);
                        $(`#price-${driverId}`).html(`₱${price.toFixed(2)}`);
                        $(`#eta-${driverId}`).html(`ETA: ${eta} min`);
                        
                        // Update marker popup
                        const marker = driverMarkers.find(m => m.options.driverId == driverId);
                        if (marker) {
                            updateDriverPopup(marker, driverId);
                        }
                    }
                });
            }
            
            // Get user's current location
            function getUserLocation() {
                if (navigator.geolocation) {
                    $('#locationStatus').addClass('active');
                    $('#locationText').text('Getting location...');
                    
                    navigator.geolocation.getCurrentPosition(
                        function(position) {
                            userLocation = {
                                lat: position.coords.latitude,
                                lng: position.coords.longitude
                            };
                            
                            $('#locationStatus').addClass('active');
                            
                            // Update map if already initialized
                            if (map) {
                                map.setView([userLocation.lat, userLocation.lng], 15);
                                addUserMarker();
                            } else {
                                initMap(userLocation.lat, userLocation.lng);
                            }
                            
                            // Start watching position for updates
                            navigator.geolocation.watchPosition(
                                function(position) {
                                    if (userLocation) {
                                        userLocation.lat = position.coords.latitude;
                                        userLocation.lng = position.coords.longitude;
                                        
                                        if (userMarker) {
                                            userMarker.setLatLng([userLocation.lat, userLocation.lng]);
                                        }
                                        
                                        // Update driver distances when user moves
                                        updateDriverDistances();
                                        
                                        // Update nearby drivers when user moves
                                        loadNearbyDrivers();
                                        
                                        // Update route if driver is selected
                                        if (selectedDriver && userRouteControl) {
                                            showRouteToDriver();
                                        }
                                    }
                                },
                                function(error) {
                                    console.log('Location watch error:', error);
                                },
                                {
                                    enableHighAccuracy: true,
                                    maximumAge: 10000,
                                    timeout: 5000
                                }
                            );
                        },
                        function(error) {
                            console.error('Geolocation error:', error);
                            $('#locationStatus').removeClass('active').addClass('inactive');
                            
                            let errorMessage = 'Location access denied. Using Jasaan as default.';
                            switch(error.code) {
                                case error.PERMISSION_DENIED:
                                    errorMessage = "Location access denied. Using Jasaan as default.";
                                    break;
                                case error.POSITION_UNAVAILABLE:
                                    errorMessage = "Location information unavailable.";
                                    break;
                                case error.TIMEOUT:
                                    errorMessage = "Location request timed out.";
                                    break;
                                default:
                                    errorMessage = "Unknown error getting location.";
                                    break;
                            }
                            
                            $('#locationText').text(errorMessage);
                            
                            // Initialize map with default location
                            if (!map) {
                                initMap();
                            }
                            
                            // Still load drivers even without location
                            if (!hasActiveRide) {
                                loadNearbyDrivers();
                            }
                        },
                        {
                            enableHighAccuracy: true,
                            timeout: 10000,
                            maximumAge: 0
                        }
                    );
                } else {
                    $('#locationStatus').removeClass('active').addClass('inactive');
                    $('#locationText').text('Geolocation not supported. Using Jasaan as default location.');
                    
                    if (!map) {
                        initMap();
                    }
                    
                    // Still load drivers even without geolocation
                    if (!hasActiveRide) {
                        loadNearbyDrivers();
                    }
                }
            }
            
            // Select a driver
            function selectDriver(driverId) {
                if (hasActiveRide) {
                    alert('You have an active ride. Please complete or cancel your current ride before selecting a new driver.');
                    return;
                }
                
                // Reset previous selection
                $('.driver-card').removeClass('selected');
                driverMarkers.forEach(marker => {
                    marker.setIcon(L.icon({
                        iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-green.png',
                        shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                        iconSize: [25, 41],
                        iconAnchor: [12, 41],
                        popupAnchor: [1, -34],
                        shadowSize: [41, 41]
                    }));
                });
                
                // Find and select the driver
                const $driverCard = $(`.driver-card[data-driver-id="${driverId}"]`);
                if ($driverCard.length) {
                    selectedDriver = {
                        id: driverId,
                        name: $driverCard.data('name'),
                        vehicle: $driverCard.data('vehicle'),
                        price: parseFloat($driverCard.data('price')) || parseFloat($driverCard.data('base-price')),
                        distance: parseFloat($driverCard.data('distance')) || 0,
                        eta: parseInt($driverCard.data('eta')) || 0,
                        lat: parseFloat($driverCard.data('lat')),
                        lng: parseFloat($driverCard.data('lng')),
                        location: $driverCard.data('location'),
                        rating: $driverCard.data('rating'),
                        totalRides: $driverCard.data('total-rides')
                    };
                    
                    // Update UI
                    $driverCard.addClass('selected');
                    $('#bookRideBtn').prop('disabled', false);
                    
                    // Update selected driver info
                    $('#selectedDriverInfo').show();
                    $('#driverDetails').html(`
                        <div class="mb-2">
                            <strong>${selectedDriver.name}</strong><br>
                            <small>${selectedDriver.vehicle}</small>
                        </div>
                        <div class="row">
                            <div class="col-6">
                                <small>Price: ₱${selectedDriver.price.toFixed(2)}</small>
                            </div>
                            <div class="col-6">
                                <small>ETA: ${selectedDriver.eta} min</small>
                            </div>
                        </div>
                    `);
                    
                    // Highlight driver marker
                    const driverMarker = driverMarkers.find(marker => marker.options.driverId == driverId);
                    if (driverMarker) {
                        driverMarker.setIcon(L.icon({
                            iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
                            shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/0.7.7/images/marker-shadow.png',
                            iconSize: [25, 41],
                            iconAnchor: [12, 41],
                            popupAnchor: [1, -34],
                            shadowSize: [41, 41]
                        }));
                        
                        // Center map on selected driver
                        map.setView([selectedDriver.lat, selectedDriver.lng], 16);
                        
                        // Show route from user to driver if user location is available
                        if (userLocation) {
                            showRouteToDriver();
                        }
                    }
                }
            }
            
            // Global function to select driver from list
            window.selectDriverFromList = function(driverId) {
                selectDriver(driverId);
            };
            
            // Show route from user to driver
            function showRouteToDriver() {
                // Remove existing route
                if (userRouteControl) {
                    map.removeControl(userRouteControl);
                }
                
                if (userLocation && selectedDriver) {
                    // Calculate route using Geoapify Routing API
                    calculateRoute(userLocation.lat, userLocation.lng, selectedDriver.lat, selectedDriver.lng)
                        .then(routeData => {
                            if (routeData.success) {
                                // Draw route on map
                                const routeCoordinates = routeData.route.geometry.coordinates.map(coord => [coord[1], coord[0]]);
                                
                                userRouteControl = L.polyline(routeCoordinates, {
                                    color: '#4285f4',
                                    weight: 4,
                                    opacity: 0.8
                                }).addTo(map);
                                
                                // Display route information
                                const distance = (routeData.route.properties.distance / 1000).toFixed(1);
                                const time = Math.round(routeData.route.properties.time / 60);
                                
                                $('#routeInfo').show();
                                $('#routeDetails').html(`
                                    <div class="mb-2">
                                        <small><strong>Driver to You:</strong> ${distance} km • ${time} min</small>
                                    </div>
                                `);
                            }
                        })
                        .catch(error => {
                            console.log('Error calculating route:', error);
                        });
                }
            }
            
            // Show route from driver to destination
            function showRouteToDestination() {
                // Remove existing route
                if (destinationRouteControl) {
                    map.removeControl(destinationRouteControl);
                }
                
                if (selectedDriver && currentDestinationCoords) {
                    // Calculate route using Geoapify Routing API
                    calculateRoute(selectedDriver.lat, selectedDriver.lng, currentDestinationCoords.lat, currentDestinationCoords.lng)
                        .then(routeData => {
                            if (routeData.success) {
                                // Draw route on map
                                const routeCoordinates = routeData.route.geometry.coordinates.map(coord => [coord[1], coord[0]]);
                                
                                destinationRouteControl = L.polyline(routeCoordinates, {
                                    color: '#ff9f43',
                                    weight: 4,
                                    opacity: 0.8,
                                    dashArray: '10, 10'
                                }).addTo(map);
                                
                                // Display route information
                                const distance = (routeData.route.properties.distance / 1000).toFixed(1);
                                const time = Math.round(routeData.route.properties.time / 60);
                                
                                $('#routeInfo').show();
                                $('#routeDetails').append(`
                                    <div>
                                        <small><strong>To Destination:</strong> ${distance} km • ${time} min</small>
                                    </div>
                                `);
                            }
                        })
                        .catch(error => {
                            console.log('Error calculating route:', error);
                        });
                }
            }
            
            // Calculate route using Geoapify
            function calculateRoute(startLat, startLng, endLat, endLng) {
                return new Promise((resolve, reject) => {
                    $.ajax({
                        url: '',
                        type: 'POST',
                        data: {
                            ajax_request: 'calculate_route',
                            start_lat: startLat,
                            start_lng: startLng,
                            end_lat: endLat,
                            end_lng: endLng
                        },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                // Convert the response to a GeoJSON feature
                                const routeFeature = {
                                    type: 'Feature',
                                    geometry: {
                                        type: 'LineString',
                                        coordinates: []
                                    },
                                    properties: response
                                };
                                
                                // Create a simple straight line for now (in production, use actual routing)
                                routeFeature.geometry.coordinates = [
                                    [startLng, startLat],
                                    [endLng, endLat]
                                ];
                                
                                resolve({
                                    success: true,
                                    route: routeFeature
                                });
                            } else {
                                reject(response.message);
                            }
                        },
                        error: function() {
                            reject('Failed to calculate route');
                        }
                    });
                });
            }
            
            // Search for destination
            function searchDestination() {
                if (hasActiveRide) {
                    alert('You have an active ride. Please complete or cancel your current ride before searching for a new destination.');
                    return;
                }
                
                let destination = $('#destinationInput').val().trim();
                const selectedBarangay = $('#destinationSelect').val();
                
                if (!destination && !selectedBarangay) {
                    alert('Please enter a destination or select a barangay.');
                    return;
                }
                
                // Use selected barangay if no manual input
                if (!destination && selectedBarangay) {
                    destination = selectedBarangay;
                    // Get coordinates for selected barangay
                    const barangayCoords = <?php echo json_encode($barangay_coords); ?>;
                    if (barangayCoords[destination]) {
                        currentDestinationCoords = barangayCoords[destination];
                        showDestinationOnMap(destination, currentDestinationCoords);
                        return;
                    }
                }
                
                // Show loading
                $('#loadingSpinner').show();
                
                // Remove existing destination marker
                if (destinationMarker) {
                    map.removeLayer(destinationMarker);
                }
                
                // Geocode the address using Geoapify
                $.ajax({
                    url: '',
                    type: 'POST',
                    data: {
                        ajax_request: 'geocode_address',
                        address: destination
                    },
                    dataType: 'json',
                    success: function(response) {
                        $('#loadingSpinner').hide();
                        
                        if (response.success) {
                            currentDestination = response.formatted_address;
                            currentDestinationCoords = {
                                lat: response.lat,
                                lng: response.lng
                            };
                            
                            showDestinationOnMap(response.formatted_address, currentDestinationCoords);
                        } else {
                            alert('Address not found: ' + response.message);
                        }
                    },
                    error: function() {
                        $('#loadingSpinner').hide();
                        alert('Error searching for address. Please try again.');
                    }
                });
            }
            
            // Book a ride
            function bookRide() {
                if (hasActiveRide) {
                    alert('You have an active ride. Please complete or cancel your current ride before booking a new one.');
                    return;
                }
                
                if (!selectedDriver) {
                    alert('Please select a driver first.');
                    return;
                }
                
                if (!currentDestination) {
                    alert('Please enter a destination first.');
                    return;
                }
                
                // Get passenger's current location
                let pickupLocation = "Your Current Location";
                if (userLocation) {
                    // Get address from coordinates
                    getAddressFromCoordinates(userLocation.lat, userLocation.lng)
                        .then(address => {
                            pickupLocation = address;
                            completeBooking(pickupLocation);
                        })
                        .catch(() => {
                            pickupLocation = `Lat: ${userLocation.lat.toFixed(6)}, Lng: ${userLocation.lng.toFixed(6)}`;
                            completeBooking(pickupLocation);
                        });
                } else {
                    completeBooking(pickupLocation);
                }
            }
            
            // Complete booking after getting pickup location
            function completeBooking(pickupLocation) {
                // Calculate total estimated distance and ETA
                let totalDistance = selectedDriver.distance;
                let totalETA = selectedDriver.eta;
                
                if (currentDestinationCoords) {
                    // Estimate additional distance to destination
                    const destDistance = calculateDistance(
                        selectedDriver.lat, 
                        selectedDriver.lng,
                        currentDestinationCoords.lat,
                        currentDestinationCoords.lng
                    );
                    totalDistance += destDistance;
                    totalETA += estimateETA(destDistance);
                }
                
                // Show booking details in modal
                $('#bookingDetails').html(`
                    <div class="booking-summary">
                        <h6>Ride Summary</h6>
                        <div class="mb-3">
                            <strong>Driver:</strong> ${selectedDriver.name}<br>
                            <strong>Vehicle:</strong> ${selectedDriver.vehicle}<br>
                            <strong>Pickup:</strong> ${pickupLocation}<br>
                            <strong>Destination:</strong> ${currentDestination}<br>
                            <strong>Estimated Price:</strong> ₱${selectedDriver.price.toFixed(2)}<br>
                            <strong>Total Distance:</strong> ${totalDistance.toFixed(1)} km<br>
                            <strong>Total ETA:</strong> ${Math.round(totalETA)} minutes<br>
                            <strong>Driver Rating:</strong> ${selectedDriver.rating} ⭐<br>
                            <strong>Total Rides:</strong> ${selectedDriver.totalRides}
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> The driver will be notified of your booking request and will contact you shortly.
                        </div>
                    </div>
                `);
                
                // Set form values
                $('#bookingDriverId').val(selectedDriver.id);
                $('#bookingPickupLocation').val(pickupLocation);
                $('#bookingDropoffLocation').val(currentDestination);
                $('#bookingFareAmount').val(selectedDriver.price);
                $('#bookingDistance').val(totalDistance.toFixed(1));
                $('#bookingETA').val(Math.round(totalETA));
                
                // Show booking modal
                const bookingModal = new bootstrap.Modal(document.getElementById('bookingModal'));
                bookingModal.show();
            }
            
            // Refresh drivers
            function refreshDrivers() {
                if (hasActiveRide) {
                    alert('You have an active ride. Please complete or cancel your current ride before refreshing drivers.');
                    return;
                }
                
                $('#loadingSpinner').show();
                
                // Reload the page to refresh drivers
                setTimeout(() => {
                    $('#loadingSpinner').hide();
                    location.reload();
                }, 1000);
            }
            
            // Calculate distance between two coordinates
            function calculateDistance(lat1, lon1, lat2, lon2) {
                const earthRadius = 6371;
                
                const latFrom = deg2rad(lat1);
                const lonFrom = deg2rad(lon1);
                const latTo = deg2rad(lat2);
                const lonTo = deg2rad(lon2);
                
                const latDelta = latTo - latFrom;
                const lonDelta = lonTo - lonFrom;
                
                const angle = 2 * Math.asin(Math.sqrt(Math.pow(Math.sin(latDelta / 2), 2) +
                    Math.cos(latFrom) * Math.cos(latTo) * Math.pow(Math.sin(lonDelta / 2), 2)));
                
                return angle * earthRadius;
            }
            
            function deg2rad(deg) {
                return deg * (Math.PI/180);
            }
            
            // Estimate ETA based on distance
            function estimateETA(distance, traffic = 'normal') {
                let averageSpeed = 30;
                
                if (traffic == 'heavy') {
                    averageSpeed = 15;
                } else if (traffic == 'light') {
                    averageSpeed = 40;
                }
                
                let hours = distance / averageSpeed;
                let minutes = Math.round(hours * 60);
                minutes += Math.round(minutes * 0.2);
                
                return Math.max(3, minutes);
            }
            
            // Get initials from name
            function getInitials(fname, lname) {
                if (!fname && !lname) return 'DR';
                let initials = '';
                if (fname) initials += fname.charAt(0).toUpperCase();
                if (lname) initials += lname.charAt(0).toUpperCase();
                return initials || 'DR';
            }
            
            // Complete a ride via AJAX
            window.completeRide = function(bookingId) {
                if (confirm('Are you sure you want to mark this ride as completed?')) {
                    $('#loadingSpinner').show();
                    
                    $.ajax({
                        url: '',
                        type: 'POST',
                        data: {
                            ajax_request: 'complete_ride',
                            booking_id: bookingId
                        },
                        dataType: 'json',
                        success: function(response) {
                            $('#loadingSpinner').hide();
                            if (response.success) {
                                alert(response.message);
                                location.reload(); // Reload to update the page
                            } else {
                                alert('Error: ' + response.message);
                            }
                        },
                        error: function() {
                            $('#loadingSpinner').hide();
                            alert('Error completing ride. Please try again.');
                        }
                    });
                }
            };
            
            // Cancel a ride
            window.cancelRide = function(bookingId) {
                $('#cancelBookingId').val(bookingId);
                const cancelModal = new bootstrap.Modal(document.getElementById('cancelRideModal'));
                cancelModal.show();
            };
            
            // Confirm cancel ride
            window.confirmCancelRide = function() {
                const bookingId = $('#cancelBookingId').val();
                
                $('#loadingSpinner').show();
                const cancelModal = bootstrap.Modal.getInstance(document.getElementById('cancelRideModal'));
                cancelModal.hide();
                
                // In a real implementation, you would call an AJAX endpoint to cancel the ride
                // For now, we'll just show a message and reload
                setTimeout(() => {
                    $('#loadingSpinner').hide();
                    alert('Ride cancelled successfully!');
                    location.reload();
                }, 1500);
            };
            
            // Event Listeners
            $('#searchBtn').on('click', searchDestination);
            $('#refreshBtn').on('click', refreshDrivers);
            $('#bookRideBtn').on('click', bookRide);
            
            // Driver card click event
            $(document).on('click', '.driver-card', function() {
                const driverId = $(this).data('driver-id');
                selectDriver(driverId);
            });
            
            // Destination input enter key
            $('#destinationInput').on('keypress', function(e) {
                if (e.which === 13) {
                    searchDestination();
                }
            });
            
            // Destination select change
            $('#destinationSelect').on('change', function() {
                if ($(this).val()) {
                    $('#destinationInput').val($(this).val());
                }
            });
            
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
            
            // Initialize
            getUserLocation();
            
            // Fallback: if location not retrieved in 3 seconds, initialize map
            setTimeout(() => {
                if (!map) {
                    initMap();
                }
            }, 3000);
            
            // Show warning if API key is not configured
            if (!geoapifyApiKey || geoapifyApiKey === 'YOUR_GEOAPIFY_API_KEY') {
                console.warn('Geoapify API key not configured. Please get a free API key from https://www.geoapify.com/');
                // Show a notification to the user
                setTimeout(() => {
                    const alertDiv = $('<div class="alert alert-warning alert-dismissible fade show" role="alert">' +
                        '<i class="fas fa-exclamation-triangle"></i> ' +
                        'Geoapify API key not configured. Some features may not work properly. ' +
                        '<a href="https://www.geoapify.com/" target="_blank">Get a free API key</a>' +
                        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                        '</div>');
                    $('.page-header').after(alertDiv);
                }, 2000);
            }
        });
    </script>
</body>
</html>