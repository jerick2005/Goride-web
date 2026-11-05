<?php
session_start();

// Check if user is logged in as passenger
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
$driver_info = [];
$reviews = [];
$total_rides = 0;
$total_earnings = 0;
$average_rating = 5.00;

try {
    $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Check if driver_id is provided
    if (!isset($_GET['driver_id'])) {
        header("Location: ../passenger/dashboard.php");
        exit();
    }
    
    $driver_id = $_GET['driver_id'];
    
    // Get driver information
    $stmt = $conn->prepare("SELECT * FROM drivers WHERE driver_id = :driver_id");
    $stmt->bindParam(':driver_id', $driver_id);
    $stmt->execute();
    $driver_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$driver_info) {
        $error = "Driver not found.";
    } else {
        // Get driver statistics
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_rides,
                COALESCE(SUM(fare_amount), 0) as total_earnings
            FROM ride_bookings 
            WHERE driver_id = :driver_id AND booking_status = 'completed'
        ");
        $stmt->bindParam(':driver_id', $driver_id);
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $total_rides = $stats['total_rides'];
        $total_earnings = $stats['total_earnings'];
        $average_rating = $driver_info['rating'];
        
        // Get driver reviews
        $stmt = $conn->prepare("
            SELECT rb.*, p.fname, p.lname, p.profile_image
            FROM ride_bookings rb
            JOIN passengers p ON rb.passenger_id = p.passenger_id
            WHERE rb.driver_id = :driver_id 
            AND rb.rating IS NOT NULL 
            ORDER BY rb.created_at DESC
            LIMIT 10
        ");
        $stmt->bindParam(':driver_id', $driver_id);
        $stmt->execute();
        $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get recent completed rides
        $stmt = $conn->prepare("
            SELECT rb.*, p.fname, p.lname
            FROM ride_bookings rb
            JOIN passengers p ON rb.passenger_id = p.passenger_id
            WHERE rb.driver_id = :driver_id AND rb.booking_status = 'completed'
            ORDER BY rb.created_at DESC
            LIMIT 5
        ");
        $stmt->bindParam(':driver_id', $driver_id);
        $stmt->execute();
        $recent_rides = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
}

// Function to get initials from name
function getInitials($fname, $lname) {
    if (empty($fname) && empty($lname)) return 'DR';
    $initials = '';
    if (!empty($fname)) $initials .= strtoupper(substr($fname, 0, 1));
    if (!empty($lname)) $initials .= strtoupper(substr($lname, 0, 1));
    return $initials ?: 'DR';
}

// Function to format date
function formatDate($date) {
    $dateTime = new DateTime($date);
    return $dateTime->format('M j, Y \a\t g:i A');
}

// Function to generate star rating HTML
function generateStarRating($rating) {
    $html = '';
    $fullStars = floor($rating);
    $hasHalfStar = ($rating - $fullStars) >= 0.5;
    $emptyStars = 5 - $fullStars - ($hasHalfStar ? 1 : 0);
    
    for ($i = 0; $i < $fullStars; $i++) {
        $html .= '<i class="fas fa-star text-warning"></i>';
    }
    
    if ($hasHalfStar) {
        $html .= '<i class="fas fa-star-half-alt text-warning"></i>';
    }
    
    for ($i = 0; $i < $emptyStars; $i++) {
        $html .= '<i class="far fa-star text-warning"></i>';
    }
    
    return $html;
}

// Function to get status badge color
function getStatusBadge($status) {
    return $status == 1 ? '<span class="badge bg-success">Online</span>' : '<span class="badge bg-secondary">Offline</span>';
}

// Create driver's full name
$driver_full_name = htmlspecialchars(($driver_info['fname'] ?? '') . ' ' . ($driver_info['lname'] ?? ''));
$driver_initials = getInitials($driver_info['fname'] ?? '', $driver_info['lname'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $driver_full_name; ?> - Driver Profile | GoRide</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <style>
        :root {
            --primary: #4285f4;
            --primary-light: #8ab4f8;
            --primary-dark: #1a56db;
            --secondary: #ff9f43;
            --secondary-light: #ffc791;
            --accent: #34a853;
            --accent-light: #81c995;
            --danger: #ea4335;
            --dark: #2c3e50;
            --dark-gray: #4a5568;
            --medium-gray: #718096;
            --light-gray: #e2e8f0;
            --light: #f8fafc;
            --white: #ffffff;
            --card-shadow: 0 10px 25px rgba(0, 0, 0, 0.05);
            --card-shadow-hover: 0 15px 35px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            --border-radius: 16px;
            --border-radius-sm: 12px;
            --border-radius-xs: 8px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fb 0%, #e4edf5 100%);
            min-height: 100vh;
            color: var(--dark);
            line-height: 1.6;
        }
        
        /* Header Styles */
        .profile-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
            padding: 80px 0 40px;
            position: relative;
            overflow: hidden;
            margin-bottom: 40px;
        }
        
        .profile-header::before {
            content: "";
            position: absolute;
            top: -100px;
            right: -100px;
            width: 300px;
            height: 300px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            z-index: 1;
        }
        
        .profile-header::after {
            content: "";
            position: absolute;
            bottom: -150px;
            left: -100px;
            width: 400px;
            height: 400px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 50%;
            z-index: 1;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            position: relative;
            z-index: 2;
        }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 40px;
        }
        
        .back-button {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.15);
            color: var(--white);
            padding: 10px 20px;
            border-radius: var(--border-radius-sm);
            text-decoration: none;
            font-weight: 500;
            transition: var(--transition);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .back-button:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-2px);
            color: var(--white);
        }
        
        .back-button i {
            margin-right: 8px;
            font-size: 1.1rem;
        }
        
        .driver-intro {
            display: flex;
            align-items: center;
            gap: 30px;
            flex-wrap: wrap;
        }
        
        .driver-avatar-large {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--accent) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 3rem;
            font-weight: 700;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            border: 5px solid var(--white);
            position: relative;
            z-index: 2;
        }
        
        .driver-avatar-large img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .driver-intro-details {
            flex: 1;
            min-width: 300px;
        }
        
        .driver-name {
            font-size: 2.8rem;
            font-weight: 800;
            margin-bottom: 10px;
            color: var(--white);
            line-height: 1.2;
        }
        
        .driver-tagline {
            font-size: 1.2rem;
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 20px;
            max-width: 600px;
        }
        
        .driver-meta {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.2);
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 0.9rem;
            font-weight: 500;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .status-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: var(--accent);
            margin-right: 8px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .rating-display {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 1.1rem;
            color: var(--white);
        }
        
        .rating-number {
            font-weight: 700;
            background: rgba(0, 0, 0, 0.2);
            padding: 5px 12px;
            border-radius: var(--border-radius-xs);
        }
        
        /* Main Content */
        .main-content {
            padding: 0 0 60px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }
        
        .stat-card {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 25px;
            box-shadow: var(--card-shadow);
            display: flex;
            align-items: center;
            transition: var(--transition);
            border: 1px solid var(--light-gray);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--card-shadow-hover);
            border-color: var(--primary-light);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: var(--border-radius-sm);
            background: linear-gradient(135deg, var(--primary-light) 0%, var(--primary) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            color: var(--white);
            font-size: 1.5rem;
        }
        
        .stat-info h3 {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
            color: var(--dark);
            line-height: 1;
        }
        
        .stat-info p {
            color: var(--medium-gray);
            margin: 0;
            font-size: 0.95rem;
        }
        
        /* Card Styles */
        .card {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--card-shadow);
            margin-bottom: 30px;
            transition: var(--transition);
            border: 1px solid var(--light-gray);
            overflow: hidden;
        }
        
        .card:hover {
            box-shadow: var(--card-shadow-hover);
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--white) 0%, var(--light) 100%);
            border-bottom: 1px solid var(--light-gray);
            padding: 25px;
            font-weight: 700;
            font-size: 1.3rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .card-header i {
            color: var(--primary);
        }
        
        .card-body {
            padding: 25px;
        }
        
        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }
        
        .info-item {
            display: flex;
            align-items: flex-start;
            padding: 15px;
            background: var(--light);
            border-radius: var(--border-radius-sm);
            transition: var(--transition);
        }
        
        .info-item:hover {
            background: var(--light-gray);
            transform: translateX(5px);
        }
        
        .info-icon {
            width: 45px;
            height: 45px;
            border-radius: var(--border-radius-sm);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            color: var(--white);
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        
        .info-content h5 {
            margin: 0 0 5px;
            font-size: 0.95rem;
            color: var(--medium-gray);
            font-weight: 500;
        }
        
        .info-content p {
            margin: 0;
            font-weight: 600;
            color: var(--dark);
            font-size: 1.1rem;
        }
        
        /* Review Styles */
        .review-item {
            border-bottom: 1px solid var(--light-gray);
            padding: 25px 0;
            transition: var(--transition);
        }
        
        .review-item:hover {
            background: var(--light);
            padding-left: 15px;
            padding-right: 15px;
            margin-left: -15px;
            margin-right: -15px;
            border-radius: var(--border-radius-sm);
        }
        
        .review-item:last-child {
            border-bottom: none;
        }
        
        .review-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .reviewer-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 700;
            margin-right: 15px;
            overflow: hidden;
            flex-shrink: 0;
        }
        
        .reviewer-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .reviewer-info {
            flex: 1;
        }
        
        .reviewer-info h5 {
            margin: 0;
            font-size: 1.1rem;
            color: var(--dark);
            font-weight: 600;
        }
        
        .review-date {
            font-size: 0.85rem;
            color: var(--medium-gray);
            margin-top: 3px;
        }
        
        .review-rating {
            color: #FFC107;
            margin-bottom: 10px;
            font-size: 1.1rem;
        }
        
        .review-text {
            color: var(--dark-gray);
            line-height: 1.7;
            font-size: 0.95rem;
        }
        
        /* Ride History */
        .ride-item {
            display: flex;
            align-items: center;
            padding: 20px;
            background: var(--light);
            border-radius: var(--border-radius-sm);
            margin-bottom: 15px;
            transition: var(--transition);
        }
        
        .ride-item:hover {
            background: var(--light-gray);
            transform: translateX(5px);
        }
        
        .ride-icon {
            width: 50px;
            height: 50px;
            border-radius: var(--border-radius-sm);
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            margin-right: 15px;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        
        .route-info {
            flex: 1;
        }
        
        .route-info h6 {
            margin: 0;
            font-size: 1rem;
            color: var(--dark);
            font-weight: 600;
        }
        
        .route-details {
            display: flex;
            align-items: center;
            margin-top: 5px;
        }
        
        .route-details .text-muted {
            font-size: 0.9rem;
            color: var(--medium-gray);
        }
        
        .ride-details {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            text-align: right;
        }
        
        .ride-fare {
            font-weight: 700;
            color: var(--primary);
            font-size: 1.2rem;
        }
        
        .ride-date {
            color: var(--medium-gray);
            font-size: 0.85rem;
            margin-top: 5px;
        }
        
        /* Alert Styles */
        .alert {
            border-radius: var(--border-radius-sm);
            padding: 20px;
            margin-bottom: 25px;
            border: none;
            box-shadow: var(--card-shadow);
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #fee 0%, #fff5f5 100%);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }
        
        /* Action Button */
        .action-card {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
            border-radius: var(--border-radius);
            padding: 30px;
            text-align: center;
            box-shadow: var(--card-shadow);
        }
        
        .action-card h4 {
            font-weight: 700;
            margin-bottom: 15px;
            font-size: 1.5rem;
        }
        
        .action-card p {
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 25px;
        }
        
        .btn-action {
            background: var(--white);
            color: var(--primary);
            border: none;
            padding: 15px 40px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1.1rem;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .btn-action:hover {
            background: var(--light);
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            color: var(--primary-dark);
        }
        
        .btn-action.disabled {
            background: var(--light-gray);
            color: var(--medium-gray);
            cursor: not-allowed;
        }
        
        .btn-action.disabled:hover {
            transform: none;
            box-shadow: none;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--medium-gray);
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: var(--light-gray);
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 20px;
            }
            
            .driver-intro {
                flex-direction: column;
                text-align: center;
                gap: 20px;
            }
            
            .driver-avatar-large {
                margin: 0 auto;
            }
            
            .driver-meta {
                justify-content: center;
            }
        }
        
        @media (max-width: 768px) {
            .driver-name {
                font-size: 2.2rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .ride-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .ride-details {
                align-items: flex-start;
                text-align: left;
                margin-top: 15px;
            }
            
            .profile-header {
                padding: 60px 0 30px;
            }
        }
        
        @media (max-width: 576px) {
            .driver-name {
                font-size: 1.8rem;
            }
            
            .driver-avatar-large {
                width: 120px;
                height: 120px;
                font-size: 2.5rem;
            }
            
            .stat-card {
                flex-direction: column;
                text-align: center;
                padding: 20px;
            }
            
            .stat-icon {
                margin-right: 0;
                margin-bottom: 15px;
            }
            
            .card-header {
                padding: 20px;
            }
            
            .card-body {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="profile-header">
        <div class="container">
            <div class="header-content">
                <a href="../passenger/dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $error; ?>
                </div>
            <?php elseif (!empty($driver_info)): ?>
                <div class="driver-intro animate__animated animate__fadeIn">
                    <!-- Driver Avatar -->
                    <div class="driver-avatar-large">
                        <?php if (!empty($driver_info['profile_picture'])): ?>
                            <img src="<?php echo htmlspecialchars($driver_info['profile_picture']); ?>" alt="<?php echo $driver_full_name; ?>">
                        <?php else: ?>
                            <span><?php echo $driver_initials; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Driver Details -->
                    <div class="driver-intro-details">
                        <h1 class="driver-name"><?php echo $driver_full_name; ?></h1>
                        <p class="driver-tagline">Professional driver committed to providing safe, comfortable, and timely rides.</p>
                        
                        <div class="driver-meta">
                            <div class="status-badge">
                                <span class="status-indicator"></span>
                                <?php echo $driver_info['online_status'] == 1 ? 'Online Now • Accepting Rides' : 'Currently Offline'; ?>
                            </div>
                            
                            <div class="rating-display">
                                <?php echo generateStarRating($driver_info['rating']); ?>
                                <span class="rating-number"><?php echo number_format($driver_info['rating'], 1); ?></span>
                                <span class="text-light">(<?php echo count($reviews); ?> reviews)</span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </header>
    
    <!-- Main Content -->
    <main class="main-content">
        <div class="container">
            <?php if (!empty($error)): ?>
                <!-- Error already displayed in header -->
            <?php elseif (!empty($driver_info)): ?>
                <!-- Stats Grid -->
                <div class="stats-grid animate__animated animate__fadeInUp">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-motorcycle"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($total_rides); ?></h3>
                            <p>Total Rides Completed</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <div class="stat-info">
                            <h3>₱<?php echo number_format($total_earnings, 0); ?></h3>
                            <p>Total Earnings</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($driver_info['rating'], 1); ?></h3>
                            <p>Average Rating</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo !empty($driver_info['created_at']) ? date('Y', strtotime($driver_info['created_at'])) : 'N/A'; ?></h3>
                            <p>Member Since</p>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <!-- Left Column: Driver Information & Recent Rides -->
                    <div class="col-lg-7">
                        <!-- Driver Information Card -->
                        <div class="card animate__animated animate__fadeInLeft">
                            <div class="card-header">
                                <i class="fas fa-user-circle me-2"></i> Driver Information
                            </div>
                            <div class="card-body">
                                <div class="info-grid">
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-phone"></i>
                                        </div>
                                        <div class="info-content">
                                            <h5>Contact Number</h5>
                                            <p><?php echo !empty($driver_info['phone']) ? htmlspecialchars($driver_info['phone']) : 'Not provided'; ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-envelope"></i>
                                        </div>
                                        <div class="info-content">
                                            <h5>Email Address</h5>
                                            <p><?php echo htmlspecialchars($driver_info['email']); ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-motorcycle"></i>
                                        </div>
                                        <div class="info-content">
                                            <h5>Vehicle Type</h5>
                                            <p><?php echo htmlspecialchars($driver_info['vehicle_type']); ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-tag"></i>
                                        </div>
                                        <div class="info-content">
                                            <h5>License Plate</h5>
                                            <p><?php echo htmlspecialchars($driver_info['vehicle_plate']); ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-id-card"></i>
                                        </div>
                                        <div class="info-content">
                                            <h5>Driver's License</h5>
                                            <p><?php echo !empty($driver_info['license_number']) ? htmlspecialchars($driver_info['license_number']) : 'Verified'; ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="info-item">
                                        <div class="info-icon">
                                            <i class="fas fa-map-marker-alt"></i>
                                        </div>
                                        <div class="info-content">
                                            <h5>Service Area</h5>
                                            <p>Jasaan, Misamis Oriental</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Recent Rides Card -->
                        <div class="card animate__animated animate__fadeInLeft">
                            <div class="card-header">
                                <i class="fas fa-history me-2"></i> Recent Rides
                            </div>
                            <div class="card-body">
                                <?php if (!empty($recent_rides)): ?>
                                    <?php foreach ($recent_rides as $ride): ?>
                                        <div class="ride-item">
                                            <div class="ride-icon">
                                                <i class="fas fa-route"></i>
                                            </div>
                                            <div class="route-info">
                                                <h6><?php echo htmlspecialchars($ride['pickup_location']); ?> → <?php echo htmlspecialchars($ride['dropoff_location']); ?></h6>
                                                <div class="route-details">
                                                    <span class="text-muted">
                                                        <i class="fas fa-user me-1"></i>
                                                        <?php echo htmlspecialchars($ride['fname'] . ' ' . $ride['lname']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="ride-details">
                                                <span class="ride-fare">₱<?php echo number_format($ride['fare_amount'], 2); ?></span>
                                                <span class="ride-date"><?php echo formatDate($ride['created_at']); ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-history"></i>
                                        <p>No recent rides yet</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column: Reviews & Action Card -->
                    <div class="col-lg-5">
                        <!-- Reviews Card -->
                        <div class="card animate__animated animate__fadeInRight">
                            <div class="card-header">
                                <i class="fas fa-star me-2"></i> Passenger Reviews
                            </div>
                            <div class="card-body">
                                <?php if (!empty($reviews)): ?>
                                    <?php foreach ($reviews as $review): ?>
                                        <div class="review-item">
                                            <div class="review-header">
                                                <div class="reviewer-avatar">
                                                    <?php if (!empty($review['profile_image'])): ?>
                                                        <img src="<?php echo htmlspecialchars($review['profile_image']); ?>" alt="<?php echo htmlspecialchars($review['fname'] . ' ' . $review['lname']); ?>">
                                                    <?php else: ?>
                                                        <span><?php echo getInitials($review['fname'], $review['lname']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="reviewer-info">
                                                    <h5><?php echo htmlspecialchars($review['fname'] . ' ' . $review['lname']); ?></h5>
                                                    <div class="review-date"><?php echo formatDate($review['created_at']); ?></div>
                                                </div>
                                            </div>
                                            <div class="review-rating">
                                                <?php echo generateStarRating($review['rating']); ?>
                                            </div>
                                            <?php if (!empty($review['review']) && isset($review['review'])): ?>
                                                <div class="review-text">
                                                    "<?php echo nl2br(htmlspecialchars($review['review'])); ?>"
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-star"></i>
                                        <p>No reviews yet. Be the first to ride with <?php echo htmlspecialchars($driver_info['fname']); ?>!</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Action Card -->
                        <div class="action-card animate__animated animate__fadeInUp">
                            <h4>Ready to Ride?</h4>
                            <p>Book <?php echo htmlspecialchars($driver_info['fname']); ?> for your next journey</p>
                            
                            <?php if ($driver_info['online_status'] == 1): ?>
                                <a href="../passenger/dashboard.php?driver_id=<?php echo $driver_id; ?>" class="btn-action">
                                    <i class="fas fa-motorcycle"></i> Request Ride Now
                                </a>
                                <p class="mt-3 mb-0" style="font-size: 0.9rem; opacity: 0.8;">
                                    <i class="fas fa-bolt me-1"></i> Driver is online • Estimated response: 2-5 minutes
                                </p>
                            <?php else: ?>
                                <button class="btn-action disabled" disabled>
                                    <i class="fas fa-clock"></i> Driver Offline
                                </button>
                                <p class="mt-3 mb-0" style="font-size: 0.9rem; opacity: 0.8;">
                                    <i class="fas fa-moon me-1"></i> Driver is currently offline. Check back later.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        $(document).ready(function() {
            // Add animation to elements on scroll
            function animateOnScroll() {
                $('.animate__animated').each(function() {
                    var elementTop = $(this).offset().top;
                    var elementBottom = elementTop + $(this).outerHeight();
                    var viewportTop = $(window).scrollTop();
                    var viewportBottom = viewportTop + $(window).height();
                    
                    if (elementBottom > viewportTop && elementTop < viewportBottom) {
                        $(this).addClass('animate__fadeIn');
                    }
                });
            }
            
            // Initial animation check
            animateOnScroll();
            
            // Check on scroll
            $(window).scroll(function() {
                animateOnScroll();
            });
            
            // Smooth scroll for anchor links
            $('a[href^="#"]').on('click', function(event) {
                var target = $(this.getAttribute('href'));
                if (target.length) {
                    event.preventDefault();
                    $('html, body').stop().animate({
                        scrollTop: target.offset().top - 80
                    }, 1000);
                }
            });
        });
    </script>
</body>
</html>