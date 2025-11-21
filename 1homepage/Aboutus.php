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
$passenger_info = [];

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
    
} catch (PDOException $e) {
    $error_message = "Database error: " . $e->getMessage();
} catch (Exception $e) {
    $error_message = $e->getMessage();
}

// Function to get initials from name
function getInitials($fname, $lname) {
    if (empty($fname) && empty($lname)) return 'US';
    $initials = '';
    if (!empty($fname)) $initials .= strtoupper(substr($fname, 0, 1));
    if (!empty($lname)) $initials .= strtoupper(substr($lname, 0, 1));
    return $initials ?: 'US';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GoRide - About Us</title>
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
        
        /* About Us Styles */
        .about-card {
            background: white;
            border-radius: var(--card-radius);
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
            transition: var(--transition);
        }
        
        .about-card:hover {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .about-section {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--gray);
        }
        
        .about-section:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .about-section h3 {
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--dark);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }
        
        .about-section h3 i {
            margin-right: 10px;
            color: var(--primary);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 25px 0;
        }
        
        .stat-item {
            text-align: center;
            padding: 20px;
            background: var(--light);
            border-radius: var(--element-radius);
            transition: var(--transition);
        }
        
        .stat-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: var(--text-light);
            font-weight: 500;
        }
        
        .team-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .team-member {
            background: var(--light);
            padding: 20px;
            border-radius: var(--element-radius);
            text-align: center;
            transition: var(--transition);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        
        .team-member:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        
        .member-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            margin: 0 auto 15px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: bold;
            border: 3px solid var(--primary-light);
            transition: var(--transition);
            overflow: hidden;
        }
        
        .member-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .team-member:hover .member-avatar {
            border-color: var(--primary);
        }
        
        .team-member h4 {
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .team-member p {
            color: var(--text-light);
            margin: 0;
        }
        
        .member-role {
            color: var(--primary);
            font-weight: 500;
            margin-bottom: 10px;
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
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(66, 133, 244, 0.3);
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
        
        /* Alert Styles */
        .alert {
            border-radius: var(--element-radius);
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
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
            
            .team-grid {
                grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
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
            
            .team-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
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
                    <a href="../1homepage/homepage.php" class="nav-link">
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
                <a href="Aboutus.php" class="nav-link active">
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
        
        <!-- Display error messages -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <h1>About GoRide</h1>
            <p>Learn more about our mission, vision, and the team behind GoRide</p>
            <div class="welcome-badge">
                <i class="fas fa-heart"></i> Serving communities since 2025
            </div>
        </div>
        
        <div class="about-card">
            <div class="about-section">
                <h3><i class="fas fa-history"></i> Our Story</h3>
                <p>Founded in 2025, GoRide began as a small startup with a big vision: to transform urban transportation in Jasaan, Misamis Oriental. What started as a simple ride-sharing service has now grown into a comprehensive mobility platform serving the local community.</p>
                <p>Our journey has been driven by a passion for innovation and a commitment to making transportation more accessible, affordable, and sustainable for everyone in our community.</p>
                
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-number">500+</div>
                        <div class="stat-label">Happy Riders</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number">50+</div>
                        <div class="stat-label">Trusted Drivers</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number">17</div>
                        <div class="stat-label">Locations Served</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number">99%</div>
                        <div class="stat-label">Satisfaction Rate</div>
                    </div>
                </div>
            </div>
            
            <div class="about-section">
                <h3><i class="fas fa-bullseye"></i> Our Mission & Vision</h3>
                <p>At GoRide, our mission is to revolutionize the way people move around Jasaan and surrounding areas. We believe that transportation should be:</p>
                <ul>
                    <li><strong>Accessible:</strong> Available to everyone in our community</li>
                    <li><strong>Affordable:</strong> Priced fairly for both riders and drivers</li>
                    <li><strong>Safe:</strong> Prioritizing the well-being of our community</li>
                    <li><strong>Reliable:</strong> Consistent and dependable service</li>
                </ul>
                <p><strong>Our Vision:</strong> To become the most trusted and preferred transportation service in Northern Mindanao, connecting communities and empowering local economies.</p>
            </div>
            
            <div class="about-section">
                <h3><i class="fas fa-users"></i> Meet Our Team</h3>
                <p>Behind GoRide is a dedicated team of local professionals who understand the unique transportation needs of our community. We're proud to serve Jasaan and surrounding areas with passion and commitment.</p>
                
                <div class="team-grid">
                    <div class="team-member">
                        <div class="member-avatar">
                            <img src="../PROF/494339044_1562120914713268_9021352613987547545_n.jpg" alt="Nielche">
                        </div>
                        <h4>Nielche</h4>
                        <div class="member-role">CEO & Founder</div>
                        <p>Leading our vision and strategy</p>
                    </div>
                    <div class="team-member">
                        <div class="member-avatar">
                            <img src="../PROF/Jerick.png" alt="AraJerick">
                        </div>
                        <h4>Jerick</h4>
                        <div class="member-role">Lead Developer</div>
                        <p>Building our technology platform</p>
                    </div>
                    <div class="team-member">
                        <div class="member-avatar">
                            <img src="../PROF/494333062_1342576530334486_6231416226156293356_n.jpg" alt="Scott Wynn">
                        </div>
                        <h4>Scott</h4>
                        <div class="member-role">Support Developer</div>
                        <p>Ensuring system reliability</p>
                    </div>
                    <div class="team-member">
                        <div class="member-avatar">
                            <img src="../PROF/552877792_1104082495204135_7291749903310239159_n.jpg" alt="Camille">
                        </div>
                        <h4>Camille</h4>
                        <div class="member-role">Operations Manager</div>
                        <p>Managing daily operations</p>
                    </div>
                    <div class="team-member">
                        <div class="member-avatar">
                            <img src="../PROF/Kyle.png" alt="Kyle">
                        </div>
                        <h4>Kyle</h4>
                        <div class="member-role">Database Administrator</div>
                        <p>Managing data and analytics</p>
                    </div>
                </div>
            </div>
            
            <div class="about-section">
                <h3><i class="fas fa-map-marker-alt"></i> Our Service Area</h3>
                <p>We proudly serve the following locations in and around Jasaan, Misamis Oriental:</p>
                <div class="row">
                    <div class="col-md-6">
                        <ul>
                            <li>Jasaan Lower</li>
                            <li>Punta Gorda</li>
                            <li>San Antonio</li>
                            <li>Jampason</li>
                            <li>Bobontugan</li>
                            <li>Kimaya</li>
                            <li>Solana Upper</li>
                            <li>Solana Lower</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <ul>
                            <li>Aplaya</li>
                            <li>Corrales</li>
                            <li>Danao</li>
                            <li>I.S. Cruz</li>
                            <li>Luz Banzon</li>
                            <li>Natubo</li>
                            <li>San Isidro</li>
                            <li>San Nicolas</li>
                            <li>Upper Jasaan</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="about-section">
                <h3><i class="fas fa-envelope"></i> Contact Us</h3>
                <p>Have questions, feedback, or need support? We're here to help!</p>
                
                <div class="row">
                    <div class="col-md-6">
                        <p><strong><i class="fas fa-envelope me-2"></i>Email:</strong><br>support@goride-jasaan.com</p>
                        <p><strong><i class="fas fa-phone me-2"></i>Phone:</strong><br>+63 (912) 345-6789</p>
                    </div>
                    <div class="col-md-6">
                        <p><strong><i class="fas fa-map-marker-alt me-2"></i>Address:</strong><br>Jasaan Public Market Complex<br>Jasaan, Misamis Oriental<br>Philippines 9003</p>
                    </div>
                </div>
                
                <p><strong><i class="fas fa-clock me-2"></i>Customer Support Hours:</strong><br>Monday - Sunday: 6:00 AM - 10:00 PM</p>
                
                <button class="btn btn-logout mt-3" onclick="alert('Contact form would open here. In a real application, this would allow you to send a message to our support team.')">
                    <i class="fas fa-paper-plane me-2"></i> Send Message
                </button>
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
        });
    </script>
</body>
</html>