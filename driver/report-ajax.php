<?php
session_start();

// Check if user is logged in and is a driver
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'driver') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized access']);
    exit();
}

// Database configuration
$db_host = 'localhost';
$db_name = 'goride';
$db_user = 'root';
$db_pass = '';

try {
    $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get action parameter
    $action = $_GET['action'] ?? '';
    
    if ($action === 'get_report_details') {
        $report_id = $_GET['report_id'] ?? 0;
        
        if (!$report_id) {
            echo json_encode(['error' => 'Report ID is required']);
            exit();
        }
        
        // Get report details - FIXED: Drivers report passengers, so reported_user_type is 'passenger'
        $stmt = $conn->prepare("
            SELECT ur.*, 
                   p.fname as reported_passenger_fname,
                   p.lname as reported_passenger_lname,
                   p.phone as reported_passenger_phone,
                   a.fname as admin_fname,
                   a.lname as admin_lname,
                   rb.pickup_location,
                   rb.dropoff_location,
                   rb.booking_time,
                   rb.booking_status
            FROM user_reports ur
            LEFT JOIN passengers p ON ur.reported_user_id = p.passenger_id
            LEFT JOIN admins a ON ur.resolved_by = a.admin_id
            LEFT JOIN ride_bookings rb ON ur.ride_id = rb.booking_id
            WHERE ur.report_id = :report_id 
            AND ur.reporter_id = :driver_id 
            AND ur.reporter_type = 'driver'
        ");
        $stmt->bindParam(':report_id', $report_id);
        $stmt->bindParam(':driver_id', $_SESSION['user_id']);
        $stmt->execute();
        $report = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$report) {
            echo json_encode(['error' => 'Report not found or access denied']);
            exit();
        }
        
        // Get report actions
        $stmt = $conn->prepare("
            SELECT ra.*, a.fname, a.lname 
            FROM report_actions ra
            LEFT JOIN admins a ON ra.admin_id = a.admin_id
            WHERE ra.report_id = :report_id
            ORDER BY ra.created_at DESC
        ");
        $stmt->bindParam(':report_id', $report_id);
        $stmt->execute();
        $actions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Prepare response
        $response = [
            'report_id' => $report['report_id'],
            'report_type' => $report['report_type'],
            'report_title' => $report['report_title'],
            'report_description' => $report['report_description'],
            'report_status' => $report['report_status'],
            'reported_passenger_name' => ($report['reported_passenger_fname'] ?? '') . ' ' . ($report['reported_passenger_lname'] ?? ''),
            'reported_passenger_phone' => $report['reported_passenger_phone'] ?? '',
            'evidence_image' => $report['evidence_image'],
            'admin_response' => $report['admin_response'],
            'admin_fname' => $report['admin_fname'] ?? '',
            'admin_lname' => $report['admin_lname'] ?? '',
            'created_at' => $report['created_at'],
            'resolved_at' => $report['resolved_at'],
            'actions' => $actions
        ];
        
        echo json_encode($response);
        
    } else {
        echo json_encode(['error' => 'Invalid action']);
    }
    
} catch (PDOException $e) {
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>