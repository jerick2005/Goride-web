<?php
session_start();

// Database configuration
$db_host = 'localhost';
$db_name = 'goride';
$db_user = 'root';
$db_pass = '';

// Google OAuth Configuration - YOU MUST REPLACE THESE WITH YOUR ACTUAL VALUES
$google_client_id = 'YOUR_ACTUAL_GOOGLE_CLIENT_ID.apps.googleusercontent.com';
$google_client_secret = 'YOUR_ACTUAL_GOOGLE_CLIENT_SECRET';
$google_redirect_uri = 'http://localhost/goride/LNS.php'; // Make sure this matches exactly in Google Console

// Handle Google OAuth callback
if (isset($_GET['code'])) {
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Exchange authorization code for access token
        $token_url = 'https://oauth2.googleapis.com/token';
        $token_data = [
            'code' => $_GET['code'],
            'client_id' => $google_client_id,
            'client_secret' => $google_client_secret,
            'redirect_uri' => $google_redirect_uri,
            'grant_type' => 'authorization_code'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $token_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($token_data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $token_response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code !== 200) {
            throw new Exception("Token exchange failed. HTTP Code: $http_code. Response: $token_response");
        }

        $token_data = json_decode($token_response, true);

        if (!isset($token_data['access_token'])) {
            throw new Exception("No access token received: " . $token_response);
        }

        // Get user info from Google
        $user_info_url = 'https://www.googleapis.com/oauth2/v2/userinfo';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $user_info_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token_data['access_token']
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $user_info_response = curl_exec($ch);
        $user_info_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($user_info_http_code !== 200) {
            throw new Exception("Failed to get user info. HTTP Code: $user_info_http_code. Response: $user_info_response");
        }

        $user_info = json_decode($user_info_response, true);

        if (isset($user_info['email'])) {
            $email = $user_info['email'];
            $first_name = $user_info['given_name'] ?? '';
            $last_name = $user_info['family_name'] ?? '';
            
            // Check if user exists in database
            $stmt = $conn->prepare("
                SELECT 'passenger' as user_type, passenger_id as id, fname, lname, email, password 
                FROM passengers WHERE email = :email
                UNION
                SELECT 'driver' as user_type, driver_id as id, fname, lname, email, password 
                FROM drivers WHERE email = :email
                UNION
                SELECT 'admin' as user_type, admin_id as id, fname, lname, email, password 
                FROM admins WHERE email = :email
            ");
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                // User exists, log them in
                if ($user['user_type'] === 'admin') {
                    $_SESSION['admin_id'] = $user['id'];
                    $_SESSION['admin_email'] = $user['email'];
                    $_SESSION['admin_name'] = $user['fname'] . ' ' . $user['lname'];
                    $_SESSION['user_type'] = 'admin';
                    header("Location: admin/1admindashboard.php");
                } elseif ($user['user_type'] === 'driver') {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['fname'] . ' ' . $user['lname'];
                    $_SESSION['user_type'] = 'driver';
                    header("Location: DriverDash/driverdashboard.php");
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['fname'] . ' ' . $user['lname'];
                    $_SESSION['user_type'] = 'passenger';
                    header("Location: 1homepage/homepage.php");
                }
                exit();
            } else {
                // User doesn't exist, create new account
                $user_type = 'passenger'; // Default to passenger for Google signups
                
                // Generate a random password for Google users
                $random_password = bin2hex(random_bytes(8));
                $hashed_password = password_hash($random_password, PASSWORD_DEFAULT);
                
                // First, check if passengers table has google_connected column
                $check_column = $conn->prepare("SHOW COLUMNS FROM passengers LIKE 'google_connected'");
                $check_column->execute();
                
                if ($check_column->rowCount() > 0) {
                    // Column exists
                    $stmt = $conn->prepare("
                        INSERT INTO passengers (fname, lname, email, password, google_connected) 
                        VALUES (:first_name, :last_name, :email, :password, 1)
                    ");
                } else {
                    // Column doesn't exist, insert without it
                    $stmt = $conn->prepare("
                        INSERT INTO passengers (fname, lname, email, password) 
                        VALUES (:first_name, :last_name, :email, :password)
                    ");
                }
                
                $stmt->bindParam(':first_name', $first_name);
                $stmt->bindParam(':last_name', $last_name);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':password', $hashed_password);
                $stmt->execute();
                
                $user_id = $conn->lastInsertId();
                
                // Log the user in
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                $_SESSION['user_type'] = 'passenger';
                $_SESSION['google_login'] = true;
                
                header("Location: 1homepage/homepage.php");
                exit();
            }
        } else {
            throw new Exception("No email received from Google");
        }
    } catch (Exception $e) {
        $error = "Google authentication failed: " . $e->getMessage();
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        if (isset($_POST['login_email'])) {
            // Login form submitted
            $email = $_POST['login_email'];
            $password = $_POST['login_password'];
            
            // Check in all user tables
            $stmt = $conn->prepare("
                SELECT 'passenger' as user_type, passenger_id as id, fname, lname, email, password 
                FROM passengers WHERE email = :email
                UNION
                SELECT 'driver' as user_type, driver_id as id, fname, lname, email, password 
                FROM drivers WHERE email = :email
                UNION
                SELECT 'admin' as user_type, admin_id as id, fname, lname, email, password 
                FROM admins WHERE email = :email
            ");
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($password, $user['password'])) {
                // Set session variables based on user type
                if ($user['user_type'] === 'admin') {
                    $_SESSION['admin_id'] = $user['id'];
                    $_SESSION['admin_email'] = $user['email'];
                    $_SESSION['admin_name'] = $user['fname'] . ' ' . $user['lname'];
                    $_SESSION['user_type'] = 'admin';
                    header("Location: admin/1admindashboard.php");
                    exit();
                } elseif ($user['user_type'] === 'driver') {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['fname'] . ' ' . $user['lname'];
                    $_SESSION['user_type'] = 'driver';
                    header("Location: DriverDash/driverdashboard.php");
                    exit();
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['fname'] . ' ' . $user['lname'];
                    $_SESSION['user_type'] = 'passenger';
                    header("Location: 1homepage/homepage.php");
                    exit();
                }
            } else {
                $login_error = "Invalid email or password.";
            }
        } elseif (isset($_POST['signup_email'])) {
            // Signup form submitted
            $first_name = trim($_POST['first_name']);
            $last_name = trim($_POST['last_name']);
            $email = trim($_POST['signup_email']);
            $password = $_POST['signup_password'];
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            // Validate inputs
            if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
                throw new Exception("All fields are required.");
            }
            
            if ($password !== $confirm_password) {
                throw new Exception("Passwords do not match.");
            }
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format.");
            }
            
            if (strlen($password) < 8) {
                throw new Exception("Password must be at least 8 characters long.");
            }
            
            // Check if email exists in any table
            $stmt = $conn->prepare("
                SELECT email FROM passengers WHERE email = :email
                UNION
                SELECT email FROM drivers WHERE email = :email
                UNION
                SELECT email FROM admins WHERE email = :email
            ");
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                throw new Exception("Email already registered.");
            }
            
            // Determine user type based on email
            if (strpos($email, '@driver.com') !== false) {
                $user_type = 'driver';
            } elseif ($email === 'admin@goride.com') {
                $user_type = 'admin';
            } else {
                $user_type = 'passenger';
            }
            
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Start transaction
            $conn->beginTransaction();
            
            try {
                // Insert into appropriate table based on user type
                if ($user_type === 'driver') {
                    $stmt = $conn->prepare("
                        INSERT INTO drivers (fname, lname, email, password, license_number, vehicle_type, vehicle_plate) 
                        VALUES (:first_name, :last_name, :email, :password, 'PENDING', 'PENDING', 'PENDING')
                    ");
                } elseif ($user_type === 'admin') {
                    $stmt = $conn->prepare("
                        INSERT INTO admins (fname, lname, email, password, admin_role) 
                        VALUES (:first_name, :last_name, :email, :password, 'support_admin')
                    ");
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO passengers (fname, lname, email, password) 
                        VALUES (:first_name, :last_name, :email, :password)
                    ");
                }
                
                $stmt->bindParam(':first_name', $first_name);
                $stmt->bindParam(':last_name', $last_name);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':password', $hashed_password);
                $stmt->execute();
                
                // Get the new user's ID
                $user_id = $conn->lastInsertId();
                
                // Commit transaction
                $conn->commit();
                
                // Log the user in automatically after signup
                if ($user_type === 'admin') {
                    $_SESSION['admin_id'] = $user_id;
                    $_SESSION['admin_email'] = $email;
                    $_SESSION['admin_name'] = $first_name . ' ' . $last_name;
                    $_SESSION['user_type'] = 'admin';
                    header("Location: admin/1admindashboard.php");
                } elseif ($user_type === 'driver') {
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['user_email'] = $email;
                    $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                    $_SESSION['user_type'] = 'driver';
                    header("Location: DriverDash/driverdashboard.php");
                } else {
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['user_email'] = $email;
                    $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                    $_SESSION['user_type'] = 'passenger';
                    header("Location: 1homepage/homepage.php");
                }
                exit();
                
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollBack();
                throw new Exception("Registration failed: " . $e->getMessage());
            }
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Generate Google OAuth URL
$google_oauth_url = "https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query([
    'client_id' => $google_client_id,
    'redirect_uri' => $google_redirect_uri,
    'response_type' => 'code',
    'scope' => 'email profile',
    'access_type' => 'online',
    'prompt' => 'consent'
]);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Access</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Arial', sans-serif;
        }

        body {
            background-color: #f8f9fa;
            display: flex;
            min-height: 100vh;
            justify-content: center;
            align-items: center;
            padding: 5px;
        }

        .container {
            display: flex;
            width: 90%;
            max-width: 1200px;
            border: 1px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            height: 90vh;
            margin: 0;
            padding: 0;
        }

        .column {
            padding: 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            height: 100%;
        }

        .left-column {
            width: 70%;
            background-color: white;
            position: relative;
            padding: 0 !important;
            margin: 0;
        }

        .right-column {
           width: 30%;
           background-color: #fefefe;
           padding: 20px !important;
           overflow: hidden;
        }

        .image-container {
            width: 100%;
            height: 100%;
            position: relative;
            margin: 0;
            padding: 0;
            overflow: hidden;
        }

        .image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .text-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            padding: 40px;
            color: white;
            background: rgb(0 0 0 / 0%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            margin: 0;
        }

        h1 {
            font-size: 20px;
            margin-bottom: 15px;
            color: #222;
            font-weight: 600;
        }

        .name-group {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .name-half {
            flex: 1;
        }

        .input-group {
            margin-bottom: 12px;
            position: relative;
        }

        input {
            width: 100%;
            padding: 10px;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            font-size: 14px;
            transition: border 0.3s;
            padding-right: 40px;
        }

        input:focus {
            outline: none;
            border-color: #4285f4;
        }

        .submit-btn {
            background: #4285f4;
            color: white;
            border: none;
            padding: 10px;
            border-radius: 6px;
            width: 100%;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            margin-top: 8px;
        }

        .submit-btn:hover {
            background: #3367d6;
        }

        .divider {
            height: 1px;
            background: #eee;
            margin: 20px 0;
            position: relative;
        }

        .divider::after {
            content: "OR";
            position: absolute;
            top: -10px;
            left: 50%;
            transform: translateX(-50%);
            background: #fefefe;
            padding: 0 15px;
            color: #999;
            font-size: 14px;
        }

        .social-section {
            margin-top: 10px;
            text-align: center;
        }

        .social-label {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
            display: block;
        }

        .social-buttons {
            display: flex;
            gap: 10px;
        }

        .social-btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 6px;
            color: white;
            font-weight: 600;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            font-size: 14px;
            transition: opacity 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .social-btn:hover {
            opacity: 0.9;
            text-decoration: none;
            color: white;
        }

        .google {
            background: #DB4437;
        }

        .facebook {
            background: #4267B2;
        }

        .signup-label {
            color: #666;
            margin-bottom: 5px;
            font-size: 14px;
            display: block;
        }

        .password-toggle {
            position: absolute;
            right: 10px;
            top: 38px;
            cursor: pointer;
            color: #666;
            font-size: 18px;
            user-select: none;
            background: none;
            border: none;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
        }

        .password-toggle:hover {
            color: #4285f4;
        }

        .toggle-link {
            margin-top: 20px;
            text-align: center;
            color: #666;
            font-size: 14px;
        }

        .toggle-link a {
            color: #4285f4;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s;
            cursor: pointer;
        }

        .toggle-link a:hover {
            color: #3367d6;
            text-decoration: underline;
        }

        /* Form states */
        .login-form {
            display: block;
        }

        .signup-form {
            display: none;
        }

        .user-type-notice {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .admin-notice {
            font-size: 12px;
            color: #dc3545;
            margin-top: 5px;
            font-weight: bold;
        }

        .google-icon {
            width: 18px;
            height: 18px;
        }

        .setup-notice {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 6px;
            padding: 10px;
            margin-bottom: 15px;
            font-size: 12px;
            color: #856404;
        }

        @media (max-width: 900px) {
            .container {
                flex-direction: column;
                height: auto;
                min-height: 70vh;
            }
            .column {
                width: 100% !important;
                padding: 20px !important;
            }
            .left-column {
                min-height: 300px;
                height: auto;
            }
            .right-column {
                height: auto;
            }
            .text-overlay {
                padding: 20px !important;
            }
            .name-group {
                flex-direction: column;
                gap: 0;
            }
            .social-buttons {
                flex-direction: column;
                gap: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="column left-column">
            <div class="image-container">
                <img src="IMG/Screenshot_2025-08-31_010158-removebg-preview__1_-removebg-preview (1).png" alt="Background Image">
                <div class="text-overlay">
                </div>
            </div>
        </div>

        <div class="column right-column">
            <!-- Setup Notice -->
            <?php if ($google_client_id === 'YOUR_ACTUAL_GOOGLE_CLIENT_ID.apps.googleusercontent.com'): ?>
                <div class="setup-notice">
                    <strong>Setup Required:</strong> You need to configure Google OAuth. See instructions below.
                </div>
            <?php endif; ?>

            <!-- Display error messages -->
            <?php if (isset($login_error)): ?>
                <div class="alert alert-danger"><?php echo $login_error; ?></div>
            <?php elseif (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Login Form -->
            <div class="login-form" id="loginForm">
                <h1>Login to your account</h1>
                <form id="login-form" method="POST">
                    <div class="input-group">
                        <div class="signup-label">Email</div>
                        <input type="email" name="login_email" placeholder="your@email.com" required>
                    </div>
                    <div class="input-group">
                        <div class="signup-label">Password</div>
                        <input type="password" id="loginPassword" name="login_password" placeholder="••••••••" required>
                        <button type="button" class="password-toggle" id="toggleLoginPassword">
                            <ion-icon name="eye-off-outline" id="loginEyeIcon"></ion-icon>
                        </button>
                    </div>
                    <button type="submit" class="submit-btn">Login</button>
                </form>

                <div class="divider"></div>

                <div class="social-section">
                    <span class="social-label">Login with</span>
                    <div class="social-buttons">
                        <a href="<?php echo $google_oauth_url; ?>" class="social-btn google">
                            <svg class="google-icon" viewBox="0 0 24 24" width="18" height="18">
                                <path fill="#FFFFFF" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                <path fill="#FFFFFF" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                <path fill="#FFFFFF" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                <path fill="#FFFFFF" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                            </svg>
                            Google
                        </a>
                        <a href="#" class="social-btn facebook">Facebook</a>
                    </div>
                    <div class="toggle-link">
                        Don't have an account? <a id="showSignup">Sign Up</a>
                    </div>
                </div>
            </div>

            <!-- Signup Form -->
            <div class="signup-form" id="signupForm">
                <h1>Create an account</h1>
                <form id="signup-form" method="POST">
                    <div class="name-group">
                        <div class="name-half">
                            <div class="signup-label">First Name</div>
                            <input type="text" name="first_name" placeholder="First Name" required>
                        </div>
                        <div class="name-half">
                            <div class="signup-label">Last Name</div>
                            <input type="text" name="last_name" placeholder="Last Name" required>
                        </div>
                    </div>
                    <div class="input-group">
                        <div class="signup-label">Email</div>
                        <input type="email" name="signup_email" placeholder="your@email.com" required>
                        <div class="user-type-notice">Use @driver.com to register as a driver</div>
                        <div class="admin-notice">Use admin@goride.com for admin access</div>
                    </div>
                    <div class="input-group">
                        <div class="signup-label">Password</div>
                        <input type="password" id="signupPassword" name="signup_password" placeholder="••••••••" required>
                        <button type="button" class="password-toggle" id="toggleSignupPassword">
                            <ion-icon name="eye-off-outline" id="signupEyeIcon"></ion-icon>
                        </button>
                    </div>
                    <div class="input-group">
                        <div class="signup-label">Confirm Password</div>
                        <input type="password" id="confirmPassword" name="confirm_password" placeholder="••••••••" required>
                        <button type="button" class="password-toggle" id="toggleConfirmPassword">
                            <ion-icon name="eye-off-outline" id="confirmEyeIcon"></ion-icon>
                        </button>
                    </div>
                    <button type="submit" class="submit-btn">Sign Up</button>
                </form>

                <div class="divider"></div>

                <div class="social-section">
                    <span class="social-label">Sign up with</span>
                    <div class="social-buttons">
                        <a href="<?php echo $google_oauth_url; ?>" class="social-btn google">
                            <svg class="google-icon" viewBox="0 0 24 24" width="18" height="18">
                                <path fill="#FFFFFF" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                <path fill="#FFFFFF" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                <path fill="#FFFFFF" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                <path fill="#FFFFFF" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                            </svg>
                            Google
                        </a>
                        <a href="#" class="social-btn facebook">Facebook</a>
                    </div>
                    <div class="toggle-link">
                        Already have an account? <a id="showLogin">Login</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Ionicons scripts -->
    <script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
    <script nomodule src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.js"></script>

    <script>
        // Form toggle functionality
        document.getElementById('showSignup').addEventListener('click', function() {
            document.getElementById('loginForm').style.display = 'none';
            document.getElementById('signupForm').style.display = 'block';
            // Clear any existing messages
            document.querySelectorAll('.alert').forEach(el => el.remove());
        });

        document.getElementById('showLogin').addEventListener('click', function() {
            document.getElementById('signupForm').style.display = 'none';
            document.getElementById('loginForm').style.display = 'block';
            // Clear any existing messages
            document.querySelectorAll('.alert').forEach(el => el.remove());
        });

        // Password toggle functionality for login form
        const toggleLoginPassword = document.getElementById('toggleLoginPassword');
        const loginPassword = document.getElementById('loginPassword');
        const loginEyeIcon = document.getElementById('loginEyeIcon');

        toggleLoginPassword.addEventListener('click', function() {
            const type = loginPassword.getAttribute('type') === 'password' ? 'text' : 'password';
            loginPassword.setAttribute('type', type);
            loginEyeIcon.setAttribute('name', type === 'password' ? 'eye-off-outline' : 'eye-outline');
        });

        // Password toggle functionality for signup form
        const toggleSignupPassword = document.getElementById('toggleSignupPassword');
        const signupPassword = document.getElementById('signupPassword');
        const signupEyeIcon = document.getElementById('signupEyeIcon');

        toggleSignupPassword.addEventListener('click', function() {
            const type = signupPassword.getAttribute('type') === 'password' ? 'text' : 'password';
            signupPassword.setAttribute('type', type);
            signupEyeIcon.setAttribute('name', type === 'password' ? 'eye-off-outline' : 'eye-outline');
        });

        // Password toggle functionality for confirm password
        const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
        const confirmPassword = document.getElementById('confirmPassword');
        const confirmEyeIcon = document.getElementById('confirmEyeIcon');

        toggleConfirmPassword.addEventListener('click', function() {
            const type = confirmPassword.getAttribute('type') === 'password' ? 'text' : 'password';
            confirmPassword.setAttribute('type', type);
            confirmEyeIcon.setAttribute('name', type === 'password' ? 'eye-off-outline' : 'eye-outline');
        });
    </script>
</body>
</html>