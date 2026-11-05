<?php
session_start();

// Database configuration
$db_host = 'localhost';
$db_name = 'goride';
$db_user = 'root';
$db_pass = '';

$error = '';
$success = '';
$show_form = true;
$valid_token = false;

// Check if token is provided
if (!isset($_GET['token'])) {
    $error = "Invalid or missing reset token.";
    $show_form = false;
} else {
    $token = $_GET['token'];
    
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Check if token exists and is valid
        $stmt = $conn->prepare("
            SELECT email, user_type, expires_at 
            FROM password_reset_tokens 
            WHERE token = :token AND expires_at > NOW()
        ");
        $stmt->bindParam(':token', $token);
        $stmt->execute();
        
        $token_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$token_data) {
            $error = "Invalid or expired reset token. Please request a new password reset.";
            $show_form = false;
        } else {
            $valid_token = true;
            $email = $token_data['email'];
            $user_type = $token_data['user_type'];
        }
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
        $show_form = false;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
    try {
        $conn = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $token = $_POST['token'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate passwords
        if (empty($new_password) || empty($confirm_password)) {
            throw new Exception("Both password fields are required.");
        }
        
        if ($new_password !== $confirm_password) {
            throw new Exception("Passwords do not match.");
        }
        
        if (strlen($new_password) < 8) {
            throw new Exception("Password must be at least 8 characters long.");
        }
        
        // Check if token is still valid
        $stmt = $conn->prepare("
            SELECT email, user_type 
            FROM password_reset_tokens 
            WHERE token = :token AND expires_at > NOW()
        ");
        $stmt->bindParam(':token', $token);
        $stmt->execute();
        
        $token_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$token_data) {
            throw new Exception("Token has expired. Please request a new password reset.");
        }
        
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update password in appropriate table
        if ($token_data['user_type'] === 'passenger') {
            $stmt = $conn->prepare("UPDATE passengers SET password = :password WHERE email = :email");
        } elseif ($token_data['user_type'] === 'driver') {
            $stmt = $conn->prepare("UPDATE drivers SET password = :password WHERE email = :email");
        } elseif ($token_data['user_type'] === 'admin') {
            $stmt = $conn->prepare("UPDATE admins SET password = :password WHERE email = :email");
        } else {
            throw new Exception("Invalid user type.");
        }
        
        $stmt->bindParam(':password', $hashed_password);
        $stmt->bindParam(':email', $token_data['email']);
        $stmt->execute();
        
        // Delete the used token
        $stmt = $conn->prepare("DELETE FROM password_reset_tokens WHERE token = :token");
        $stmt->bindParam(':token', $token);
        $stmt->execute();
        
        // Also delete any other expired tokens for this email
        $stmt = $conn->prepare("DELETE FROM password_reset_tokens WHERE email = :email AND expires_at <= NOW()");
        $stmt->bindParam(':email', $token_data['email']);
        $stmt->execute();
        
        $success = "Password reset successfully! You can now login with your new password.";
        $show_form = false;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - GoRide</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4285f4;
            --primary-dark: #3367d6;
            --secondary-color: #764ba2;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --border-radius: 12px;
            --box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .reset-container {
            background: white;
            padding: 40px;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            width: 100%;
            max-width: 500px;
            animation: slideIn 0.5s ease-out;
            position: relative;
            overflow: hidden;
        }
        
        .reset-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .logo-container {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .logo-img {
            max-width: 180px;
            height: auto;
            margin-bottom: 15px;
            transition: var(--transition);
        }
        
        .logo-img:hover {
            transform: scale(1.05);
        }
        
        .logo-text {
            color: var(--dark-color);
            font-weight: 600;
            font-size: 18px;
            margin-bottom: 5px;
            letter-spacing: 0.5px;
        }
        
        .logo-subtext {
            color: #666;
            font-size: 14px;
            font-weight: 400;
        }
        
        .alert {
            margin-bottom: 25px;
            border-radius: 10px;
            border: none;
            padding: 16px 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            animation: fadeIn 0.5s ease-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .alert-success {
            background-color: #e8f7ef;
            color: var(--success-color);
            border-left: 4px solid var(--success-color);
        }
        
        .alert-danger {
            background-color: #fdeaea;
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }
        
        .alert i {
            margin-right: 10px;
            font-size: 18px;
        }
        
        .info-box {
            background: linear-gradient(135deg, #e8f4fd 0%, #f0f8ff 100%);
            border: 1px solid #c3e0ff;
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 25px;
            font-size: 14px;
            color: #1a73e8;
            box-shadow: 0 4px 8px rgba(26, 115, 232, 0.05);
        }
        
        .info-box i {
            margin-right: 10px;
            color: var(--primary-color);
        }
        
        .form-label {
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--dark-color);
            font-size: 15px;
            display: flex;
            align-items: center;
        }
        
        .form-label i {
            margin-right: 8px;
            color: var(--primary-color);
        }
        
        .form-control {
            padding: 14px 16px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
            transition: var(--transition);
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.05);
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(66, 133, 244, 0.2);
        }
        
        .password-toggle {
            position: absolute;
            right: 16px;
            top: 42px;
            cursor: pointer;
            color: #888;
            background: none;
            border: none;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            z-index: 2;
            transition: var(--transition);
        }
        
        .password-toggle:hover {
            color: var(--primary-color);
            transform: scale(1.1);
        }
        
        .input-group {
            position: relative;
            margin-bottom: 24px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            border: none;
            padding: 15px;
            font-weight: 600;
            width: 100%;
            border-radius: 8px;
            font-size: 16px;
            transition: var(--transition);
            margin-top: 15px;
            box-shadow: 0 4px 12px rgba(66, 133, 244, 0.2);
            letter-spacing: 0.5px;
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, #2a56c4 100%);
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(51, 103, 214, 0.3);
        }
        
        .btn-primary:active {
            transform: translateY(-1px);
        }
        
        .btn-primary:disabled {
            background: #cccccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .back-link {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .back-link a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
        }
        
        .back-link a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }
        
        .back-link a i {
            margin-right: 8px;
        }
        
        .password-strength {
            margin-top: 10px;
            font-size: 13px;
            color: #666;
        }
        
        .strength-meter {
            height: 6px;
            background: #eee;
            border-radius: 3px;
            margin-top: 8px;
            overflow: hidden;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.1);
        }
        
        .strength-fill {
            height: 100%;
            width: 0%;
            border-radius: 3px;
            transition: width 0.4s, background-color 0.4s;
        }
        
        .password-requirements {
            background: #f9f9f9;
            border-radius: 8px;
            padding: 16px;
            margin-top: 20px;
            border: 1px solid #eee;
        }
        
        .password-requirements h6 {
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--dark-color);
            font-size: 14px;
            display: flex;
            align-items: center;
        }
        
        .password-requirements h6 i {
            margin-right: 8px;
            color: var(--primary-color);
        }
        
        .password-requirements ul {
            list-style-type: none;
            padding-left: 0;
            margin-bottom: 0;
        }
        
        .password-requirements li {
            margin-bottom: 8px;
            font-size: 13px;
            display: flex;
            align-items: center;
            transition: var(--transition);
        }
        
        .password-requirements li i {
            margin-right: 10px;
            font-size: 12px;
        }
        
        .requirement-met {
            color: var(--success-color);
        }
        
        .requirement-not-met {
            color: #888;
        }
        
        .password-match {
            margin-top: 8px;
            font-size: 13px;
            font-weight: 500;
        }
        
        .match-success {
            color: var(--success-color);
        }
        
        .match-error {
            color: var(--danger-color);
        }
        
        .loading-spinner {
            display: inline-block;
            width: 1rem;
            height: 1rem;
            vertical-align: middle;
            border: 0.2em solid currentColor;
            border-right-color: transparent;
            border-radius: 50%;
            animation: spinner-border .75s linear infinite;
            margin-right: 8px;
        }
        
        @keyframes spinner-border {
            to { transform: rotate(360deg); }
        }
        
        .footer-text {
            text-align: center;
            margin-top: 25px;
            color: #888;
            font-size: 12px;
        }
        
        /* Responsive adjustments */
        @media (max-width: 576px) {
            .reset-container {
                padding: 30px 25px;
            }
            
            .logo-img {
                max-width: 150px;
            }
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="logo-container">
            <!-- Replace with your logo image path -->
            <img src="assets/images/Screenshot_2025-08-31_010158-removebg-preview__1_-removebg-preview (1).png" alt="GoRide Logo" class="logo-img">
            <div class="logo-text">Reset Your Password</div>
            <div class="logo-subtext">Create a new secure password for your account</div>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <strong>Error!</strong> <?php echo htmlspecialchars($error); ?>
            </div>
            <div class="back-link">
                <a href="index.php"><i class="fas fa-arrow-left"></i> Return to Login</a>
            </div>
        <?php elseif ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <strong>Success!</strong> <?php echo htmlspecialchars($success); ?>
            </div>
            <div class="back-link">
                <a href="index.php"><i class="fas fa-sign-in-alt"></i> Login with New Password</a>
            </div>
        <?php elseif ($show_form && $valid_token): ?>
            <div class="info-box">
                <i class="fas fa-info-circle"></i>
                <strong>Security Note:</strong> Your new password must be at least 8 characters long and contain a mix of uppercase, lowercase, numbers, and special characters.
            </div>
            
            <form method="POST" id="resetForm">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                
                <div class="input-group">
                    <label class="form-label">
                        <i class="fas fa-lock"></i> New Password
                    </label>
                    <input type="password" id="newPassword" name="new_password" class="form-control" 
                           placeholder="Enter your new password" required 
                           onkeyup="checkPasswordStrength()" autocomplete="new-password">
                    <button type="button" class="password-toggle" id="toggleNewPassword">
                        <i class="fas fa-eye" id="newPasswordEyeIcon"></i>
                    </button>
                    <div class="password-strength">
                        <span id="strengthText">Password strength: </span>
                        <div class="strength-meter">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                    </div>
                </div>
                
                <div class="input-group">
                    <label class="form-label">
                        <i class="fas fa-lock"></i> Confirm Password
                    </label>
                    <input type="password" id="confirmPassword" name="confirm_password" class="form-control" 
                           placeholder="Confirm your new password" required 
                           onkeyup="checkPasswordMatch()" autocomplete="new-password">
                    <button type="button" class="password-toggle" id="toggleConfirmPassword">
                        <i class="fas fa-eye" id="confirmPasswordEyeIcon"></i>
                    </button>
                    <div class="password-match">
                        <span id="matchText"></span>
                    </div>
                </div>
                
                <div class="password-requirements">
                    <h6><i class="fas fa-shield-alt"></i> Password Requirements</h6>
                    <ul>
                        <li id="reqLength" class="requirement-not-met">
                            <i class="fas fa-circle"></i> At least 8 characters
                        </li>
                        <li id="reqUppercase" class="requirement-not-met">
                            <i class="fas fa-circle"></i> Contains uppercase letter
                        </li>
                        <li id="reqLowercase" class="requirement-not-met">
                            <i class="fas fa-circle"></i> Contains lowercase letter
                        </li>
                        <li id="reqNumber" class="requirement-not-met">
                            <i class="fas fa-circle"></i> Contains number
                        </li>
                        <li id="reqSpecial" class="requirement-not-met">
                            <i class="fas fa-circle"></i> Contains special character
                        </li>
                    </ul>
                </div>
                
                <button type="submit" class="btn btn-primary" id="submitBtn">
                    <i class="fas fa-key"></i> Reset Password
                </button>
            </form>
            
            <div class="back-link">
                <a href="index.php"><i class="fas fa-arrow-left"></i> Back to Login</a>
            </div>
            
            <div class="footer-text">
                <i class="far fa-copyright"></i> <?php echo date('Y'); ?> GoRide. All rights reserved.
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Password toggle functionality
        const toggleNewPassword = document.getElementById('toggleNewPassword');
        const newPassword = document.getElementById('newPassword');
        const newPasswordEyeIcon = document.getElementById('newPasswordEyeIcon');
        
        if (toggleNewPassword && newPassword && newPasswordEyeIcon) {
            toggleNewPassword.addEventListener('click', function() {
                const type = newPassword.getAttribute('type') === 'password' ? 'text' : 'password';
                newPassword.setAttribute('type', type);
                newPasswordEyeIcon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
            });
        }
        
        const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
        const confirmPassword = document.getElementById('confirmPassword');
        const confirmPasswordEyeIcon = document.getElementById('confirmPasswordEyeIcon');
        
        if (toggleConfirmPassword && confirmPassword && confirmPasswordEyeIcon) {
            toggleConfirmPassword.addEventListener('click', function() {
                const type = confirmPassword.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmPassword.setAttribute('type', type);
                confirmPasswordEyeIcon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
            });
        }
        
        // Password strength checker
        function checkPasswordStrength() {
            const password = document.getElementById('newPassword').value;
            const strengthFill = document.getElementById('strengthFill');
            const strengthText = document.getElementById('strengthText');
            
            // Requirements
            const hasLength = password.length >= 8;
            const hasUppercase = /[A-Z]/.test(password);
            const hasLowercase = /[a-z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            const hasSpecial = /[^A-Za-z0-9]/.test(password);
            
            // Update requirement indicators
            updateRequirement('reqLength', hasLength);
            updateRequirement('reqUppercase', hasUppercase);
            updateRequirement('reqLowercase', hasLowercase);
            updateRequirement('reqNumber', hasNumber);
            updateRequirement('reqSpecial', hasSpecial);
            
            // Calculate strength score
            let score = 0;
            if (hasLength) score++;
            if (hasUppercase) score++;
            if (hasLowercase) score++;
            if (hasNumber) score++;
            if (hasSpecial) score++;
            
            // Update strength meter
            let percentage = (score / 5) * 100;
            let color = '#dc3545'; // Red
            let text = 'Weak';
            let icon = 'fas fa-times-circle';
            
            if (score >= 4) {
                color = '#28a745'; // Green
                text = 'Strong';
                icon = 'fas fa-check-circle';
            } else if (score >= 3) {
                color = '#ffc107'; // Yellow
                text = 'Medium';
                icon = 'fas fa-exclamation-circle';
            }
            
            strengthFill.style.width = percentage + '%';
            strengthFill.style.backgroundColor = color;
            strengthText.innerHTML = `<i class="${icon}"></i> Password strength: ${text}`;
            
            // Check if all requirements are met
            const allMet = hasLength && hasUppercase && hasLowercase && hasNumber && hasSpecial;
            document.getElementById('submitBtn').disabled = !allMet;
            
            // Also check password match
            checkPasswordMatch();
        }
        
        function updateRequirement(elementId, met) {
            const element = document.getElementById(elementId);
            if (met) {
                element.className = 'requirement-met';
                element.innerHTML = '<i class="fas fa-check-circle"></i> ' + element.textContent.substring(2);
            } else {
                element.className = 'requirement-not-met';
                element.innerHTML = '<i class="fas fa-circle"></i> ' + element.textContent.substring(2);
            }
        }
        
        // Password match checker
        function checkPasswordMatch() {
            const password = document.getElementById('newPassword').value;
            const confirm = document.getElementById('confirmPassword').value;
            const matchText = document.getElementById('matchText');
            const submitBtn = document.getElementById('submitBtn');
            
            if (confirm.length === 0) {
                matchText.textContent = '';
                matchText.className = '';
                return;
            }
            
            if (password === confirm) {
                matchText.innerHTML = '<i class="fas fa-check-circle"></i> Passwords match';
                matchText.className = 'match-success';
                
                // Enable submit button only if all requirements are met
                const hasLength = password.length >= 8;
                const hasUppercase = /[A-Z]/.test(password);
                const hasLowercase = /[a-z]/.test(password);
                const hasNumber = /[0-9]/.test(password);
                const hasSpecial = /[^A-Za-z0-9]/.test(password);
                const allMet = hasLength && hasUppercase && hasLowercase && hasNumber && hasSpecial;
                
                submitBtn.disabled = !allMet;
            } else {
                matchText.innerHTML = '<i class="fas fa-times-circle"></i> Passwords do not match';
                matchText.className = 'match-error';
                submitBtn.disabled = true;
            }
        }
        
        // Form validation
        document.getElementById('resetForm').addEventListener('submit', function(e) {
            const newPass = document.getElementById('newPassword').value;
            const confirmPass = document.getElementById('confirmPassword').value;
            
            if (newPass !== confirmPass) {
                e.preventDefault();
                showAlert('Passwords do not match!', 'error');
                return false;
            }
            
            if (newPass.length < 8) {
                e.preventDefault();
                showAlert('Password must be at least 8 characters long!', 'error');
                return false;
            }
            
            // Check for all requirements
            const hasUppercase = /[A-Z]/.test(newPass);
            const hasLowercase = /[a-z]/.test(newPass);
            const hasNumber = /[0-9]/.test(newPass);
            const hasSpecial = /[^A-Za-z0-9]/.test(newPass);
            
            if (!hasUppercase || !hasLowercase || !hasNumber || !hasSpecial) {
                e.preventDefault();
                showAlert('Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character!', 'error');
                return false;
            }
            
            // Show loading state
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.innerHTML = '<span class="loading-spinner"></span> Resetting Password...';
            submitBtn.disabled = true;
            
            return true;
        });
        
        function showAlert(message, type) {
            // Create alert element
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type === 'error' ? 'danger' : 'success'}`;
            alertDiv.innerHTML = `
                <i class="fas fa-${type === 'error' ? 'exclamation-circle' : 'check-circle'}"></i>
                <strong>${type === 'error' ? 'Error!' : 'Success!'}</strong> ${message}
            `;
            
            // Insert before the form
            const form = document.getElementById('resetForm');
            const container = document.querySelector('.reset-container');
            const infoBox = document.querySelector('.info-box');
            
            if (infoBox) {
                container.insertBefore(alertDiv, infoBox);
            } else if (form) {
                container.insertBefore(alertDiv, form);
            }
            
            // Remove alert after 5 seconds
            setTimeout(() => {
                alertDiv.remove();
            }, 5000);
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            checkPasswordStrength();
            
            // Add animation to form elements
            const formElements = document.querySelectorAll('.form-control, .btn-primary');
            formElements.forEach((element, index) => {
                element.style.animationDelay = `${index * 0.1}s`;
                element.style.animation = 'fadeIn 0.5s ease-out forwards';
            });
        });
    </script>
</body>
</html>