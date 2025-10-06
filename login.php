<?php
session_start();
include("db.php");

$error = '';

// Remember email functionality
$remembered_email = '';
if (isset($_COOKIE['remembered_email'])) {
    $remembered_email = $_COOKIE['remembered_email'];
}

if ($_POST) {
    $email = $_POST['email'];
    $password = $_POST['password'];
    $remember_me = isset($_POST['remember_me']) ? true : false;
    
    // Set cookie if remember me is checked
    if ($remember_me) {
        setcookie('remembered_email', $email, time() + (30 * 24 * 60 * 60), "/"); // 30 days
    } else {
        setcookie('remembered_email', '', time() - 3600, "/"); // Remove cookie
    }
    
    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        
        if ($user['role'] == 'admin') {
            header("Location: dashboard_admin.php");
        } else {
            header("Location: dashboard_driver.php");
        }
        exit();
    } else {
        $error = "Invalid email or password!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Driver Assistant System</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #2563eb;
            --secondary: #7c3aed;
            --accent: #f59e0b;
            --success: #10b981;
            --danger: #ef4444;
            --dark: #1e293b;
            --light: #f8fafc;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #f093fb 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Inter', 'Segoe UI', system-ui, sans-serif;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }
        
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                radial-gradient(circle at 20% 80%, rgba(120, 119, 198, 0.3) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(255, 119, 198, 0.3) 0%, transparent 50%),
                radial-gradient(circle at 40% 40%, rgba(120, 219, 255, 0.2) 0%, transparent 50%);
            animation: float 6s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(1deg); }
        }
        
        .login-wrapper {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            position: relative;
            z-index: 2;
        }
        
        .login-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            box-shadow: 
                0 25px 50px -12px rgba(0, 0, 0, 0.25),
                0 0 0 1px rgba(255, 255, 255, 0.1);
            overflow: hidden;
            animation: slideInUp 0.8s cubic-bezier(0.25, 0.46, 0.45, 0.94);
            transition: all 0.4s ease;
        }
        
        .login-container:hover {
            transform: translateY(-8px);
            box-shadow: 
                0 35px 60px -12px rgba(0, 0, 0, 0.3),
                0 0 0 1px rgba(255, 255, 255, 0.15);
        }
        
        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(60px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        .login-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 3rem 2.5rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .login-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            transform: rotate(45deg);
            animation: shine 3s infinite;
        }
        
        @keyframes shine {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }
        
        .logo {
            font-size: 4rem;
            margin-bottom: 1.5rem;
            display: inline-block;
            animation: bounce 3s infinite;
            filter: drop-shadow(0 10px 20px rgba(0,0,0,0.2));
        }
        
        @keyframes bounce {
            0%, 100% { transform: translateY(0) scale(1); }
            50% { transform: translateY(-15px) scale(1.05); }
        }
        
        .login-body {
            padding: 3rem 2.5rem;
        }
        
        .form-group {
            margin-bottom: 2rem;
            position: relative;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 0.75rem;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .input-wrapper {
            position: relative;
            background: var(--light);
            border-radius: 16px;
            border: 2px solid transparent;
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .input-wrapper:focus-within {
            border-color: var(--primary);
            background: white;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
            transform: translateY(-2px);
        }
        
        .form-control {
            border: none;
            background: transparent;
            padding: 1.25rem 1.5rem 1.25rem 3.5rem;
            font-size: 1rem;
            width: 100%;
            outline: none;
            color: var(--dark);
            transition: all 0.3s ease;
        }
        
        .form-control::placeholder {
            color: #94a3b8;
        }
        
        .input-icon {
            position: absolute;
            left: 1.5rem;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
            font-size: 1.1rem;
            transition: all 0.3s ease;
        }
        
        .input-wrapper:focus-within .input-icon {
            color: var(--primary);
            transform: translateY(-50%) scale(1.1);
        }
        
        .password-toggle {
            position: absolute;
            right: 1.5rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #64748b;
            cursor: pointer;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            padding: 0.5rem;
            border-radius: 8px;
        }
        
        .password-toggle:hover {
            color: var(--primary);
            background: rgba(37, 99, 235, 0.1);
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border: none;
            padding: 1.25rem 2rem;
            font-weight: 600;
            font-size: 1.1rem;
            letter-spacing: 0.5px;
            border-radius: 16px;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
            width: 100%;
            color: white;
            box-shadow: 0 10px 25px rgba(37, 99, 235, 0.3);
        }
        
        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.6s;
        }
        
        .btn-login:hover::before {
            left: 100%;
        }
        
        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(37, 99, 235, 0.4);
        }
        
        .btn-login:active {
            transform: translateY(-1px);
        }
        
        .test-accounts {
            background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
            border-radius: 20px;
            padding: 2rem;
            margin-top: 2.5rem;
            border-left: 4px solid var(--success);
            position: relative;
            overflow: hidden;
        }
        
        .test-accounts::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, var(--success), var(--primary));
        }
        
        .role-badge {
            font-size: 0.75rem;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: 600;
        }
        
        .feature-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-top: 2rem;
        }
        
        .feature-card {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            padding: 2rem 1.5rem;
            text-align: center;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
        }
        
        .feature-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
        }
        
        .feature-card:hover {
            transform: translateY(-10px) scale(1.02);
            background: rgba(255, 255, 255, 0.15);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }
        
        .feature-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            color: white;
            font-size: 1.8rem;
            transition: all 0.4s ease;
            box-shadow: 0 10px 20px rgba(37, 99, 235, 0.3);
        }
        
        .feature-card:hover .feature-icon {
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 15px 30px rgba(37, 99, 235, 0.4);
        }
        
        .quick-fill-btn {
            background: var(--success);
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 12px;
            font-size: 0.85rem;
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
        }
        
        .quick-fill-btn:hover {
            transform: translateY(-2px);
            background: #0da271;
            box-shadow: 0 5px 15px rgba(16, 185, 129, 0.4);
        }
        
        .form-check-input:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }
        
        .language-selector {
            position: absolute;
            top: 2rem;
            right: 2rem;
            z-index: 10;
        }
        
        .language-selector .form-select {
            border-radius: 12px;
            border: 2px solid rgba(255, 255, 255, 0.2);
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            color: white;
            font-weight: 500;
        }
        
        .language-selector .form-select option {
            color: var(--dark);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .stat-item {
            text-align: center;
            padding: 1rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            backdrop-filter: blur(10px);
        }
        
        .security-badge {
            background: linear-gradient(135deg, var(--success), #059669);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 20px;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            box-shadow: 0 5px 15px rgba(16, 185, 129, 0.3);
        }
        
        .floating-shapes {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            pointer-events: none;
            z-index: 1;
        }
        
        .shape {
            position: absolute;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            animation: floatShape 15s infinite linear;
        }
        
        .shape:nth-child(1) { width: 80px; height: 80px; top: 10%; left: 5%; animation-delay: 0s; }
        .shape:nth-child(2) { width: 120px; height: 120px; top: 60%; left: 80%; animation-delay: -2s; }
        .shape:nth-child(3) { width: 60px; height: 60px; top: 80%; left: 10%; animation-delay: -4s; }
        .shape:nth-child(4) { width: 100px; height: 100px; top: 20%; left: 90%; animation-delay: -6s; }
        
        @keyframes floatShape {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            25% { transform: translateY(-20px) rotate(90deg); }
            50% { transform: translateY(0px) rotate(180deg); }
            75% { transform: translateY(20px) rotate(270deg); }
        }
        
        @media (max-width: 768px) {
            .login-body {
                padding: 2rem 1.5rem;
            }
            
            .login-header {
                padding: 2rem 1.5rem;
            }
            
            .feature-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }
    </style>
</head>
<body>
    <!-- Floating Background Shapes -->
    <div class="floating-shapes">
        <div class="shape"></div>
        <div class="shape"></div>
        <div class="shape"></div>
        <div class="shape"></div>
    </div>
    
    <div class="login-wrapper">
        <div class="row justify-content-center">
            <div class="col-xxl-10">
                <div class="row align-items-stretch">
                    <!-- Features Section -->
                    <div class="col-lg-6 mb-4 d-none d-lg-block">
                        <div class="text-white text-center mb-5">
                            <h1 class="display-4 fw-bold mb-4">🚗 Driver Assistant System</h1>
                            <p class="lead fs-4 opacity-90 mb-4">Next-Generation Vehicle Intelligence Platform</p>
                            <div class="security-badge">
                                <i class="fas fa-shield-alt"></i>
                                <span>Enterprise Security • 24/7 Monitoring</span>
                            </div>
                        </div>
                        
                        <div class="feature-grid">
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-satellite-dish"></i>
                                </div>
                                <h5 class="text-white fw-bold mb-2">Live GPS Tracking</h5>
                                <p class="text-white opacity-90 mb-0">Real-time vehicle monitoring with precision accuracy</p>
                            </div>
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-robot"></i>
                                </div>
                                <h5 class="text-white fw-bold mb-2">AI Safety Alerts</h5>
                                <p class="text-white opacity-90 mb-0">Smart notifications for critical events</p>
                            </div>
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-chart-network"></i>
                                </div>
                                <h5 class="text-white fw-bold mb-2">Advanced Analytics</h5>
                                <p class="text-white opacity-90 mb-0">Deep insights into fleet performance</p>
                            </div>
                            <div class="feature-card">
                                <div class="feature-icon">
                                    <i class="fas fa-user-astronaut"></i>
                                </div>
                                <h5 class="text-white fw-bold mb-2">Driver Safety</h5>
                                <p class="text-white opacity-90 mb-0">Advanced protection systems</p>
                            </div>
                        </div>
                        
                        <div class="stats-grid">
                            <div class="stat-item">
                                <h3 class="text-white fw-bold mb-1">22+</h3>
                                <small class="text-white opacity-80">Active Vehicles</small>
                            </div>
                            <div class="stat-item">
                                <h3 class="text-white fw-bold mb-1">45+</h3>
                                <small class="text-white opacity-80">IoT Sensors</small>
                            </div>
                            <div class="stat-item">
                                <h3 class="text-white fw-bold mb-1">99.9%</h3>
                                <small class="text-white opacity-80">Uptime</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Login Form Section -->
                    <div class="col-lg-6">
                        <div class="login-container">
                            <!-- Language Selector -->
                            <div class="language-selector">
                                <select class="form-select form-select-sm">
                                    <option>🌐 English</option>
                                    <option>🇺🇬 Luganda</option>
                                    <option>🇹🇿 Swahili</option>
                                </select>
                            </div>
                            
                            <div class="login-header">
                                <div class="logo">
                                    <i class="fas fa-car-side"></i>
                                </div>
                                <h2 class="fw-bold display-6">Welcome Back!</h2>
                                <p class="mb-0 fs-5 opacity-90">Sign in to access your dashboard</p>
                            </div>
                            
                            <div class="login-body">
                                <?php if ($error): ?>
                                    <div class="alert alert-danger d-flex align-items-center border-0 rounded-3 shadow-sm" role="alert" style="background: linear-gradient(135deg, #fee2e2, #fecaca);">
                                        <i class="fas fa-exclamation-triangle me-3 fs-4"></i>
                                        <div>
                                            <strong class="d-block">Authentication Failed</strong>
                                            <small class="d-block mt-1"><?php echo $error; ?></small>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <form method="POST" id="loginForm">
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-envelope"></i>
                                            Email Address
                                        </label>
                                        <div class="input-wrapper">
                                            <i class="input-icon fas fa-envelope"></i>
                                            <input type="email" name="email" class="form-control" 
                                                   placeholder="your.email@drivingmvp.com" 
                                                   value="<?php echo htmlspecialchars($remembered_email); ?>" 
                                                   required
                                                   autocomplete="email">
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-lock"></i>
                                            Password
                                        </label>
                                        <div class="input-wrapper">
                                            <i class="input-icon fas fa-lock"></i>
                                            <input type="password" name="password" class="form-control" 
                                                   id="passwordInput"
                                                   placeholder="Enter your secure password" 
                                                   required
                                                   autocomplete="current-password">
                                            <button type="button" class="password-toggle" id="togglePassword">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </div>
                                        <div class="form-text mt-2 d-flex align-items-center gap-2">
                                            <i class="fas fa-shield-check text-success"></i>
                                            <span>Your password is securely encrypted</span>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group d-flex justify-content-between align-items-center mb-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="remember_me" id="rememberMe" <?php echo $remembered_email ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-500" for="rememberMe">
                                                Remember my email
                                            </label>
                                        </div>
                                        <a href="#" class="text-decoration-none text-secondary fw-500">
                                            <i class="fas fa-key me-1"></i>Forgot password?
                                        </a>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-login mb-4">
                                        <i class="fas fa-sign-in-alt me-2"></i>Access Dashboard
                                    </button>
                                    
                                    <div class="text-center mb-4">
                                        <div class="d-inline-flex align-items-center gap-2 text-muted">
                                            <i class="fas fa-shield-check text-success"></i>
                                            
                                        </div>
                                    </div>
                                </form>
                                
                                <!-- Quick Test Accounts -->
                                <div class="test-accounts">
                                    <h6 class="fw-bold mb-3 d-flex align-items-center gap-2">
                                        <i class="fas fa-rocket text-success"></i>
                                        Quick Test Access
                                        <small class="text-muted ms-auto">(Click to auto-fill)</small>
                                    </h6>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="p-3 border-0 rounded-3 bg-white shadow-sm h-100">
                                                <small class="d-block fw-bold text-dark mb-1">👑 Administrator</small>
                                                <small class="text-muted d-block mb-2">Full system access</small>
                                                <div class="d-flex align-items-center justify-content-between">
                                                    <button class="quick-fill-btn" data-email="admin@drivingmvp.com" data-password="password">
                                                        <i class="fas fa-bolt me-1"></i>Auto-Fill
                                                    </button>
                                                    <span class="badge bg-danger role-badge">Admin</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="p-3 border-0 rounded-3 bg-white shadow-sm h-100">
                                                <small class="d-block fw-bold text-dark mb-1">🚚 Driver Account</small>
                                                <small class="text-muted d-block mb-2">Vehicle operations</small>
                                                <div class="d-flex align-items-center justify-content-between">
                                                    <button class="quick-fill-btn" data-email="robert.mugisha@drivingmvp.com" data-password="password">
                                                        <i class="fas fa-bolt me-1"></i>Auto-Fill
                                                    </button>
                                                    <span class="badge bg-primary role-badge">Driver</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Password visibility toggle
            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('passwordInput');
            
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
            });

            // Quick fill buttons
            document.querySelectorAll('.quick-fill-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const email = this.getAttribute('data-email');
                    const password = this.getAttribute('data-password');
                    
                    document.querySelector('input[name="email"]').value = email;
                    document.querySelector('input[name="password"]').value = password;
                    
                    // Add visual feedback
                    const originalHTML = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-check me-1"></i>Filled!';
                    this.style.background = '#10b981';
                    
                    setTimeout(() => {
                        this.innerHTML = originalHTML;
                        this.style.background = '';
                    }, 2000);
                });
            });

            // Form submission loading state
            const form = document.getElementById('loginForm');
            form.addEventListener('submit', function(e) {
                const btn = this.querySelector('button[type="submit"]');
                const originalHTML = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Authenticating...';
                btn.disabled = true;
                
                setTimeout(() => {
                    if (!document.querySelector('.alert-danger')) {
                        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading Dashboard...';
                    }
                }, 1500);
                
                // Re-enable button after 5 seconds in case of error
                setTimeout(() => {
                    btn.disabled = false;
                    btn.innerHTML = originalHTML;
                }, 5000);
            });

            // Auto-focus on email field
            document.querySelector('input[name="email"]').focus();

            // Keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                if (e.ctrlKey) {
                    if (e.key === '1') {
                        e.preventDefault();
                        document.querySelector('[data-email="admin@drivingmvp.com"]').click();
                    } else if (e.key === '2') {
                        e.preventDefault();
                        document.querySelector('[data-email="john.kamau@drivingmvp.com"]').click();
                    }
                }
            });

            // Add input validation styling
            const inputs = document.querySelectorAll('input[required]');
            inputs.forEach(input => {
                input.addEventListener('blur', function() {
                    if (this.value.trim() !== '') {
                        this.parentElement.classList.add('is-valid');
                    } else {
                        this.parentElement.classList.remove('is-valid');
                    }
                });
            });

            // Add floating particles effect
            function createParticle() {
                const particle = document.createElement('div');
                particle.className = 'shape';
                particle.style.width = Math.random() * 60 + 20 + 'px';
                particle.style.height = particle.style.width;
                particle.style.left = Math.random() * 100 + '%';
                particle.style.top = Math.random() * 100 + '%';
                particle.style.animationDelay = Math.random() * -20 + 's';
                document.querySelector('.floating-shapes').appendChild(particle);
                
                setTimeout(() => {
                    particle.remove();
                }, 20000);
            }
            
            // Create initial particles
            for (let i = 0; i < 8; i++) {
                setTimeout(createParticle, i * 500);
            }
            
            // Continue creating particles
            setInterval(createParticle, 2000);
        });
    </script>
</body>
</html>