<?php
session_start();

// Database configuration
$db_host = 'localhost';
$db_name = 'goride';
$db_user = 'root';
$db_pass = '';

try {
    $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Check if passenger is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'passenger') {
    echo json_encode(['error' => 'Unauthorized access']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_report_details') {
    if (!isset($_GET['report_id'])) {
        echo json_encode(['error' => 'Report ID is required']);
        exit;
    }
    
    $report_id = $_GET['report_id'];
    $passenger_id = $_SESSION['user_id'];
    
    // Get report details (only if it belongs to this passenger)
    $stmt = $conn->prepare("
        SELECT 
            ur.*,
            d.fname as reported_driver_fname,
            d.lname as reported_driver_lname,
            d.vehicle_type as reported_driver_vehicle,
            d.vehicle_plate as reported_driver_plate,
            CONCAT(d.fname, ' ', d.lname) as reported_driver_name,
            a.fname as admin_fname,
            a.lname as admin_lname
        FROM user_reports ur
        LEFT JOIN drivers d ON ur.reported_user_id = d.driver_id AND ur.reported_user_type = 'driver'
        LEFT JOIN admins a ON ur.resolved_by = a.admin_id
        WHERE ur.report_id = :report_id 
        AND ur.reporter_id = :passenger_id 
        AND ur.reporter_type = 'passenger'
    ");
    
    $stmt->bindParam(':report_id', $report_id);
    $stmt->bindParam(':passenger_id', $passenger_id);
    $stmt->execute();
    $report = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$report) {
        echo json_encode(['error' => 'Report not found or access denied']);
        exit;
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
    
    $report['actions'] = $actions;
    
    echo json_encode($report);
    exit;
}

echo json_encode(['error' => 'Invalid request']);
?>