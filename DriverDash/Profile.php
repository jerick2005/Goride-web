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
$success_message = '';
$error_message = '';

// File upload configuration
$upload_dir = "uploads/drivers/";
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
$max_size = 2 * 1024 * 1024; // 2MB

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
    
    // Rating statistics query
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
    
    // Process form submission for profile update
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Handle profile picture upload
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_picture'];
            $file_type = $file['type'];
            $file_size = $file['size'];
            $file_tmp = $file['tmp_name'];
            
            // Validate file type
            if (!in_array($file_type, $allowed_types)) {
                $error_message = "Only JPG, JPEG, PNG & GIF files are allowed.";
            }
            // Validate file size
            elseif ($file_size > $max_size) {
                $error_message = "File size must be less than 2MB.";
            }
            else {
                // Generate unique filename
                $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'driver_' . $_SESSION['user_id'] . '_' . time() . '.' . $file_extension;
                $destination = $upload_dir . $filename;
                
                // Move uploaded file
                if (move_uploaded_file($file_tmp, $destination)) {
                    // Delete old profile picture if exists
                    if (!empty($driver['profile_picture']) && file_exists($driver['profile_picture'])) {
                        unlink($driver['profile_picture']);
                    }
                    
                    // Update database with new profile picture path
                    $stmt = $conn->prepare("UPDATE drivers SET profile_picture = :profile_picture WHERE driver_id = :driver_id");
                    $stmt->bindParam(':profile_picture', $destination);
                    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                    $stmt->execute();
                    
                    // Update driver data in memory
                    $driver['profile_picture'] = $destination;
                    $success_message = "Profile picture updated successfully!";
                } else {
                    $error_message = "Failed to upload profile picture.";
                }
            }
        }
        
        // Handle remove avatar request
        if (isset($_POST['remove_avatar']) && $_POST['remove_avatar'] == '1') {
            if (!empty($driver['profile_picture']) && file_exists($driver['profile_picture'])) {
                unlink($driver['profile_picture']);
            }
            
            $stmt = $conn->prepare("UPDATE drivers SET profile_picture = NULL WHERE driver_id = :driver_id");
            $stmt->bindParam(':driver_id', $_SESSION['user_id']);
            $stmt->execute();
            
            $driver['profile_picture'] = null;
            $success_message = "Profile picture removed successfully!";
        }
        
        // Handle other profile information update (only if no error from file upload)
        if (empty($error_message) && !isset($_POST['remove_avatar'])) {
            $fname = $_POST['fname'] ?? '';
            $lname = $_POST['lname'] ?? '';
            $email = $_POST['email'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $license_number = $_POST['license_number'] ?? '';
            $vehicle_type = $_POST['vehicle_type'] ?? '';
            $vehicle_plate = $_POST['vehicle_plate'] ?? '';
            
            // Validate required fields
            if (empty($fname) || empty($lname) || empty($email)) {
                $error_message = "First name, last name, and email are required fields.";
            } else {
                try {
                    // Update driver information
                    $stmt = $conn->prepare("
                        UPDATE drivers 
                        SET fname = :fname, lname = :lname, email = :email, phone = :phone, 
                            license_number = :license_number, vehicle_type = :vehicle_type, vehicle_plate = :vehicle_plate,
                            updated_at = NOW()
                        WHERE driver_id = :driver_id
                    ");
                    $stmt->bindParam(':fname', $fname);
                    $stmt->bindParam(':lname', $lname);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':license_number', $license_number);
                    $stmt->bindParam(':vehicle_type', $vehicle_type);
                    $stmt->bindParam(':vehicle_plate', $vehicle_plate);
                    $stmt->bindParam(':driver_id', $_SESSION['user_id']);
                    
                    if ($stmt->execute()) {
                        // Update driver data in memory
                        $driver['fname'] = $fname;
                        $driver['lname'] = $lname;
                        $driver['email'] = $email;
                        $driver['phone'] = $phone;
                        $driver['license_number'] = $license_number;
                        $driver['vehicle_type'] = $vehicle_type;
                        $driver['vehicle_plate'] = $vehicle_plate;
                        
                        if (empty($success_message)) {
                            $success_message = "Profile updated successfully!";
                        }
                    } else {
                        $error_message = "Error updating profile. Please try again.";
                    }
                    
                } catch (PDOException $e) {
                    $error_message = "Error updating profile: " . $e->getMessage();
                }
            }
        }
    }
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error_message = $e->getMessage();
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

// Calculate driver since date
$driver_since = !empty($driver['created_at']) ? date('M Y', strtotime($driver['created_at'])) : 'Sep 2022';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - Driver Profile</title>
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
        
        /* Profile Styles */
        .profile-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
        }
        
        .profile-card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .profile-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2.5rem;
            font-weight: bold;
            margin-right: 20px;
            box-shadow: 0 4px 10px rgba(66, 133, 244, 0.3);
            cursor: pointer;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }
        
        .profile-avatar:hover {
            transform: scale(1.05);
        }
        
        .profile-avatar:hover::after {
            content: 'Change Photo';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0, 0, 0, 0.7);
            color: white;
            padding: 5px;
            font-size: 0.8rem;
            text-align: center;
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
            font-size: 2.5rem;
            font-weight: bold;
        }
        
        .profile-info h2 {
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .profile-info p {
            color: var(--text-light);
            margin-bottom: 10px;
        }
        
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-box {
            background: var(--light);
            padding: 15px;
            border-radius: var(--element-radius);
            text-align: center;
            transition: var(--transition);
        }
        
        .stat-box:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-box h3 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
            color: var(--primary);
        }
        
        .stat-box p {
            color: var(--text-light);
            margin: 0;
        }
        
        .stat-box small {
            font-size: 0.8rem;
            color: var(--text-light);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
            display: block;
            color: var(--dark);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--gray);
            border-radius: var(--element-radius);
            font-size: 1rem;
            transition: var(--transition);
        }
        
        .form-control:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 3px rgba(66, 133, 244, 0.2);
        }
        
        .btn-primary {
            background-color: var(--primary);
            border-color: var(--primary);
            padding: 12px 25px;
            border-radius: var(--element-radius);
            font-weight: 500;
            color: white;
            border: none;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(66, 133, 244, 0.3);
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
        
        /* Alert Styles */
        .alert {
            border-radius: var(--element-radius);
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        /* Avatar Upload Styles */
        .avatar-actions {
            margin-top: 10px;
            text-align: center;
            margin-bottom: 20px;
        }
        
        .btn-avatar {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: var(--element-radius);
            font-size: 0.9rem;
            cursor: pointer;
            transition: var(--transition);
            margin: 5px;
        }
        
        .btn-avatar:hover {
            background-color: var(--primary-dark);
        }
        
        .btn-remove-avatar {
            background-color: #e74c3c;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: var(--element-radius);
            font-size: 0.9rem;
            cursor: pointer;
            transition: var(--transition);
            margin: 5px;
        }
        
        .btn-remove-avatar:hover {
            background-color: #c0392b;
        }
        
        .avatar-upload {
            display: none;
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
            
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-avatar {
                margin-right: 0;
                margin-bottom: 15px;
            }
            
            .profile-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 576px) {
            .profile-stats {
                grid-template-columns: 1fr;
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
            <div class="nav-item">
                <a href="driverdashboard.php" class="nav-link">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </div>
            <div class="nav-item">
                <a href="History.php" class="nav-link">
                    <i class="fas fa-history"></i> History
                </a>
            </div>
            <div class="nav-item">
                <a href="Profile.php" class="nav-link active">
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
            <h1>Driver Profile</h1>
            <p>Manage your personal information and account settings</p>
            <div class="welcome-badge">
                <i class="fas fa-user"></i> Driver since <?php echo $driver_since; ?>
            </div>
        </div>
        
        <div class="profile-card">
            <div class="profile-header">
                <div class="profile-avatar" onclick="document.getElementById('avatarUpload').click()">
                    <?php if (!empty($driver['profile_picture'])): ?>
                        <img src="<?php echo htmlspecialchars($driver['profile_picture']); ?>" alt="Profile" class="avatar-image">
                    <?php else: ?>
                        <div class="avatar-initials" style="background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);">
                            <span><?php echo getInitials($driver['full_name']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="profile-info">
                    <h2><?php echo htmlspecialchars($driver['full_name']); ?></h2>
                    <p><i class="fas fa-envelope me-2"></i> <?php echo htmlspecialchars($driver['email'] ?? 'Not provided'); ?></p>
                    <p><i class="fas fa-phone me-2"></i> <?php echo htmlspecialchars($driver['phone'] ?? 'Not provided'); ?></p>
                </div>
            </div>
            
            <!-- Avatar Upload Form -->
            <div class="avatar-actions">
                <form method="POST" action="" enctype="multipart/form-data" id="avatarForm">
                    <input type="file" name="profile_picture" id="avatarUpload" class="avatar-upload" accept="image/*">
                    <button type="button" class="btn-avatar" onclick="document.getElementById('avatarUpload').click()">
                        <i class="fas fa-camera me-1"></i> Change Photo
                    </button>
                    <?php if (!empty($driver['profile_picture'])): ?>
                        <button type="button" class="btn-remove-avatar" onclick="removeAvatar()">
                            <i class="fas fa-trash me-1"></i> Remove Photo
                        </button>
                    <?php endif; ?>
                </form>
            </div>
            
            <!-- Success/Error Messages -->
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <!-- Profile Stats -->
            <div class="profile-stats">
                <div class="stat-box">
                    <h3><?php echo $total_rides; ?></h3>
                    <p>Total Rides</p>
                </div>
                <div class="stat-box">
                    <h3>₱<?php echo number_format($total_earnings, 2); ?></h3>
                    <p>Total Earnings</p>
                </div>
                <div class="stat-box">
                    <h3><?php echo number_format($avg_rating, 1); ?></h3>
                    <p>Average Rating</p>
                    <small class="text-muted">(<?php echo $total_ratings; ?> ratings)</small>
                </div>
                <div class="stat-box">
                    <h3><?php echo number_format($rating_percentage, 0); ?>%</h3>
                    <p>Rating Rate</p>
                    <small class="text-muted"><?php echo $total_ratings; ?>/<?php echo $total_completed_rides; ?> rides rated</small>
                </div>
            </div>
            
            <form method="POST" action="" enctype="multipart/form-data">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">First Name</label>
                            <input type="text" class="form-control" name="fname" value="<?php echo htmlspecialchars($driver['fname'] ?? ''); ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Last Name</label>
                            <input type="text" class="form-control" name="lname" value="<?php echo htmlspecialchars($driver['lname'] ?? ''); ?>" required>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($driver['email'] ?? ''); ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($driver['phone'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Driver's License Number</label>
                            <input type="text" class="form-control" name="license_number" value="<?php echo htmlspecialchars($driver['license_number'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Vehicle Type</label>
                            <input type="text" class="form-control" name="vehicle_type" value="<?php echo htmlspecialchars($driver['vehicle_type'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Vehicle Plate Number</label>
                            <input type="text" class="form-control" name="vehicle_plate" value="<?php echo htmlspecialchars($driver['vehicle_plate'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="col-12">
                        <button type="submit" class="btn-primary">Save Changes</button>
                    </div>
                </div>
            </form>
        </div>
        
        <div class="card">
            <div class="card-header">
                Account Information
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Driver ID</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($driver['driver_id'] ?? ''); ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Account Created</label>
                            <input type="text" class="form-control" value="<?php echo !empty($driver['created_at']) ? date('M j, Y g:i A', strtotime($driver['created_at'])) : 'Not available'; ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Last Updated</label>
                            <input type="text" class="form-control" value="<?php echo !empty($driver['updated_at']) ? date('M j, Y g:i A', strtotime($driver['updated_at'])) : 'Not available'; ?>" readonly>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Online Status</label>
                            <input type="text" class="form-control" value="<?php echo ($driver['online_status'] ?? 0) ? 'Online' : 'Offline'; ?>" readonly>
                        </div>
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
            
            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);
            
            // Auto-submit form when avatar is selected
            $('#avatarUpload').on('change', function() {
                if (this.files && this.files[0]) {
                    $('#avatarForm').submit();
                }
            });
        });
        
        function removeAvatar() {
            if (confirm('Are you sure you want to remove your profile picture?')) {
                // Create a hidden form to remove the avatar
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'remove_avatar';
                input.value = '1';
                
                form.appendChild(input);
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>
</html>