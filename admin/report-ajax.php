<?php
session_start();

// Database configuration
$db_host = 'localhost';
$db_name = 'goride';
$db_user = 'root';
$db_pass = '';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_name'])) {
    echo json_encode(['error' => 'Unauthorized access']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_report_details') {
    if (!isset($_GET['report_id'])) {
        echo json_encode(['error' => 'Report ID is required']);
        exit;
    }
    
    $report_id = $_GET['report_id'];
    
    // Get report details
    $stmt = $pdo->prepare("
        SELECT 
            ur.*,
            CASE 
                WHEN ur.reporter_type = 'passenger' THEN CONCAT(p.fname, ' ', p.lname)
                WHEN ur.reporter_type = 'driver' THEN CONCAT(d.fname, ' ', d.lname)
            END as reporter_name,
            CASE 
                WHEN ur.reported_user_type = 'passenger' THEN CONCAT(p2.fname, ' ', p2.lname)
                WHEN ur.reported_user_type = 'driver' THEN CONCAT(d2.fname, ' ', d2.lname)
            END as reported_user_name,
            rb.pickup_location,
            rb.dropoff_location,
            rb.booking_time,
            rb.booking_status,
            a.fname as admin_fname,
            a.lname as admin_lname
        FROM user_reports ur
        LEFT JOIN passengers p ON ur.reporter_type = 'passenger' AND ur.reporter_id = p.passenger_id
        LEFT JOIN drivers d ON ur.reporter_type = 'driver' AND ur.reporter_id = d.driver_id
        LEFT JOIN passengers p2 ON ur.reported_user_type = 'passenger' AND ur.reported_user_id = p2.passenger_id
        LEFT JOIN drivers d2 ON ur.reported_user_type = 'driver' AND ur.reported_user_id = d2.driver_id
        LEFT JOIN ride_bookings rb ON ur.ride_id = rb.booking_id
        LEFT JOIN admins a ON ur.resolved_by = a.admin_id
        WHERE ur.report_id = ?
    ");
    
    $stmt->execute([$report_id]);
    $report = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$report) {
        echo json_encode(['error' => 'Report not found']);
        exit;
    }
    
    // Get report actions
    $stmt = $pdo->prepare("
        SELECT ra.*, a.fname, a.lname 
        FROM report_actions ra
        LEFT JOIN admins a ON ra.admin_id = a.admin_id
        WHERE ra.report_id = ?
        ORDER BY ra.created_at DESC
    ");
    $stmt->execute([$report_id]);
    $actions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $report['actions'] = $actions;
    
    echo json_encode($report);
    exit;
}

echo json_encode(['error' => 'Invalid request']);
?>