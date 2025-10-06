<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'driver') {
    header("Location: login.php");
    exit();
}
include("db.php");

$driver_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT v.*, u.name as driver_name FROM vehicles v 
                       JOIN users u ON v.driver_id = u.id 
                       WHERE v.driver_id = ? LIMIT 1");
$stmt->execute([$driver_id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);
$vehicle_id = $vehicle ? $vehicle['id'] : 0;

// Get current position
$current_position = ['lat' => 0.3476, 'lng' => 32.5825];

if ($vehicle_id) {
    try {
        $stmt = $conn->prepare("SELECT gps_lat, gps_lng FROM positions 
                               WHERE vehicle_id = ? ORDER BY timestamp DESC LIMIT 1");
        $stmt->execute([$vehicle_id]);
        $pos = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($pos && !is_null($pos['gps_lat']) && !is_null($pos['gps_lng'])) {
            $current_position = [
                'lat' => floatval($pos['gps_lat']),
                'lng' => floatval($pos['gps_lng'])
            ];
        }
    } catch (PDOException $e) {
        error_log("Positions table error: " . $e->getMessage());
    }
}

// Get active alerts
$alerts = [];
if ($vehicle_id) {
    try {
        $stmt = $conn->prepare("SELECT * FROM alerts 
                               WHERE vehicle_id = ? AND resolved = FALSE 
                               ORDER BY timestamp DESC LIMIT 10");
        $stmt->execute([$vehicle_id]);
        $alerts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Alerts table error: " . $e->getMessage());
    }
}

// Get sensor data
$sensors = [];
if ($vehicle_id) {
    try {
        $stmt = $conn->prepare("SELECT sensor_type, value, unit, timestamp FROM sensors 
                               WHERE vehicle_id = ? ORDER BY timestamp DESC LIMIT 10");
        $stmt->execute([$vehicle_id]);
        $sensors = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Sensors table error: " . $e->getMessage());
        // Initialize with default sensor data
        $sensors = [
            ['sensor_type' => 'temperature', 'value' => 28.0, 'unit' => '°C', 'timestamp' => date('Y-m-d H:i:s')],
            ['sensor_type' => 'co_level', 'value' => 45.0, 'unit' => 'ppm', 'timestamp' => date('Y-m-d H:i:s')],
            ['sensor_type' => 'battery', 'value' => 12.4, 'unit' => 'V', 'timestamp' => date('Y-m-d H:i:s')]
        ];
    }
}

// Get driver statistics
$driver_stats = [];
if ($driver_id) {
    try {
        $stmt = $conn->prepare("SELECT * FROM driver_stats WHERE driver_id = ? ORDER BY date DESC LIMIT 1");
        $stmt->execute([$driver_id]);
        $driver_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        // Table might not exist
        $driver_stats = [
            'driving_score' => 85,
            'total_trips' => 24,
            'total_distance' => 1250,
            'fuel_efficiency' => 12.5
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uganda Driving Simulation</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #1a2a6c, #b21f1f, #1a2a6c);
            color: white;
            min-height: 100vh;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            margin-bottom: 20px;
            border-bottom: 2px solid rgba(255, 255, 255, 0.1);
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .logo h1 {
            font-size: 1.8rem;
            background: linear-gradient(to right, #FFCC00, #ffffff);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-weight: 700;
        }
        
        .system-status {
            display: flex;
            align-items: center;
            gap: 15px;
            background: rgba(255, 255, 255, 0.1);
            padding: 10px 20px;
            border-radius: 30px;
            font-size: 1rem;
        }
        
        .status-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: #27ae60;
            box-shadow: 0 0 10px #27ae60;
            animation: pulse 1.5s infinite;
        }
        
        @keyframes pulse {
            0% { opacity: 0.8; }
            50% { opacity: 0.4; }
            100% { opacity: 0.8; }
        }
        
        .simulation-controls {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        
        .sim-btn {
            padding: 15px 25px;
            border: none;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
            color: white;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            min-width: 200px;
        }
        
        .sim-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(0,0,0,0.3);
        }
        
        .sim-btn.danger { background: #e74c3c; }
        .sim-btn.success { background: #27ae60; }
        .sim-btn.warning { background: #f39c12; }
        .sim-btn.purple { background: #9c27b0; }
        .sim-btn.info { background: #3498db; }
        .sim-btn.secondary { background: #7f8c8d; }
        
        .map-container {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
            height: 500px;
            position: relative;
            overflow: hidden;
        }
        
        #map {
            height: 100%;
            background: #1a2b3c;
            border-radius: 15px;
            position: relative;
        }
        
        .road {
            position: absolute;
            width: 100%;
            height: 80px;
            background: #4a4a4a;
            top: 50%;
            transform: translateY(-50%);
            border-top: 3px dashed #ffcc00;
            border-bottom: 3px dashed #ffcc00;
        }
        
        .car {
            position: absolute;
            width: 40px;
            height: 20px;
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
            z-index: 10;
            transform: translateX(-50%);
            transition: left 0.1s linear;
        }
        
        .user-car {
            background: #3498db;
            box-shadow: 0 0 15px rgba(52, 152, 219, 0.8);
            top: 50%;
            left: 20%;
        }
        
        .other-car {
            background: #e74c3c;
            box-shadow: 0 0 10px rgba(231, 76, 60, 0.6);
        }
        
        .emergency-car {
            background: #ff0000;
            box-shadow: 0 0 20px rgba(255, 0, 0, 0.8);
            animation: emergencyFlash 1s infinite;
        }
        
        @keyframes emergencyFlash {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        
        .accident-marker {
            position: absolute;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #e74c3c;
            box-shadow: 0 0 20px rgba(231, 76, 60, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 15;
            animation: pulse 1.5s infinite;
            cursor: pointer;
        }
        
        .curve-zone {
            position: absolute;
            width: 100px;
            height: 80px;
            border: 2px dashed #f39c12;
            border-radius: 50%;
            top: 50%;
            transform: translateY(-50%);
            z-index: 5;
            opacity: 0.7;
        }
        
        .curve-warning {
            position: absolute;
            background: rgba(243, 156, 18, 0.3);
            border: 2px solid #f39c12;
            border-radius: 10px;
            padding: 5px 10px;
            font-size: 12px;
            z-index: 20;
            display: none;
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: rgba(30, 30, 46, 0.95);
            border-left: 4px solid #f39c12;
            padding: 15px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 15px;
            transform: translateX(110%);
            transition: transform 0.5s ease;
            z-index: 1000;
            width: 300px;
        }
        
        .notification.show {
            transform: translateX(0);
        }
        
        .notification.critical { border-left-color: #e74c3c; }
        .notification.success { border-left-color: #27ae60; }
        .notification.info { border-left-color: #3498db; }
        
        .alerts-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
            max-height: 300px;
            overflow-y: auto;
        }
        
        .alert-item {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 15px;
            border-left: 4px solid #f39c12;
        }
        
        .alert-item.critical {
            border-left-color: #e74c3c;
            background: rgba(231, 76, 60, 0.2);
        }
        
        .php-integration-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .php-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .php-info-card {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 15px;
            text-align: center;
        }
        
        .php-info-card .value {
            font-size: 1.2rem;
            font-weight: bold;
            color: #3498db;
            margin: 5px 0;
        }
        
        .php-info-card .label {
            font-size: 0.8rem;
            opacity: 0.8;
        }
        
        .btn {
            padding: 5px 10px;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            display: inline-block;
            margin-left: 10px;
        }
        
        .btn-secondary {
            background: #3498db;
        }
        
        .btn-danger {
            background: #e74c3c;
        }
        
        #voice-indicator {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(52, 152, 219, 0.9);
            color: white;
            padding: 20px;
            border-radius: 50%;
            z-index: 1000;
        }
        
        .voice-controls {
            display: flex;
            gap: 10px;
            margin-top: 10px;
            flex-wrap: wrap;
        }
        
        .voice-btn {
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            background: rgba(255, 255, 255, 0.1);
            color: white;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .voice-btn.active {
            background: #3498db;
        }
        
        .voice-btn:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .hardware-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .sensor-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .sensor-card {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            border-left: 4px solid #3498db;
        }
        
        .sensor-card.critical {
            border-left-color: #e74c3c;
            background: rgba(231, 76, 60, 0.2);
        }
        
        .sensor-card .value {
            font-size: 1.4rem;
            font-weight: bold;
            margin: 5px 0;
        }
        
        .sensor-card .unit {
            font-size: 0.8rem;
            opacity: 0.8;
        }
        
        .lcd-display {
            background: #2c3e50;
            border: 10px solid #34495e;
            border-radius: 10px;
            padding: 15px;
            font-family: 'Courier New', monospace;
            color: #00ff00;
            text-align: center;
            margin: 15px 0;
            min-height: 80px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .lcd-line {
            margin: 2px 0;
            font-size: 1.1rem;
        }
        
        .emergency-panel {
            background: rgba(231, 76, 60, 0.2);
            border: 2px solid #e74c3c;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .emergency-btn {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 15px 25px;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: bold;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 10px 0;
            width: 100%;
            justify-content: center;
            transition: all 0.3s;
        }
        
        .emergency-btn:hover {
            background: #c0392b;
            transform: scale(1.05);
        }
        
        .database-warning {
            background: rgba(243, 156, 18, 0.3);
            border: 2px solid #f39c12;
            border-radius: 10px;
            padding: 15px;
            margin: 10px 0;
            text-align: center;
        }
        
        /* New CSS for Enhanced Features */
        
        .ai-analytics-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .analytics-card {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            border-left: 4px solid #3498db;
        }
        
        .analytics-card .score {
            font-size: 2rem;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .analytics-card .score.excellent { color: #27ae60; }
        .analytics-card .score.good { color: #f39c12; }
        .analytics-card .score.poor { color: #e74c3c; }
        
        .progress-bar {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            height: 8px;
            margin: 10px 0;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #27ae60, #2ecc71);
            border-radius: 10px;
            transition: width 0.3s ease;
        }
        
        .communication-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .message-container {
            max-height: 200px;
            overflow-y: auto;
            margin: 15px 0;
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 15px;
        }
        
        .message {
            padding: 10px;
            margin: 5px 0;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            border-left: 3px solid #3498db;
        }
        
        .message.emergency {
            border-left-color: #e74c3c;
            background: rgba(231, 76, 60, 0.2);
        }
        
        .message-input {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }
        
        .message-input input {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        .message-input button {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            background: #3498db;
            color: white;
            cursor: pointer;
        }
        
        .safety-features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .safety-feature {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            border: 2px solid #27ae60;
        }
        
        .safety-feature.inactive {
            border-color: #7f8c8d;
            opacity: 0.6;
        }
        
        .safety-feature.active {
            border-color: #27ae60;
            box-shadow: 0 0 15px rgba(39, 174, 96, 0.5);
        }
        
        .safety-feature.warning {
            border-color: #f39c12;
            box-shadow: 0 0 15px rgba(243, 156, 18, 0.5);
        }
        
        .safety-feature.danger {
            border-color: #e74c3c;
            box-shadow: 0 0 15px rgba(231, 76, 60, 0.5);
        }
        
        .weather-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .weather-info {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-top: 10px;
        }
        
        .weather-icon {
            font-size: 2rem;
            color: #3498db;
        }
        
        .route-optimization {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .route-option {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 15px;
            margin: 10px 0;
            border-left: 4px solid #3498db;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .route-option:hover {
            background: rgba(52, 152, 219, 0.2);
            transform: translateX(5px);
        }
        
        .route-option.best {
            border-left-color: #27ae60;
            background: rgba(39, 174, 96, 0.2);
        }
        
        .maintenance-panel {
            background: rgba(30, 30, 46, 0.85);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .maintenance-item {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 15px;
            margin: 10px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .maintenance-progress {
            flex: 1;
            margin: 0 15px;
        }
        
        /* Additional styles for new map elements */
        .lane-marking {
            position: absolute;
            height: 3px;
            background: #ffcc00;
            top: 50%;
            transform: translateY(-50%);
            z-index: 2;
        }
        
        .blind-spot {
            position: absolute;
            width: 60px;
            height: 60px;
            border: 2px dashed #e74c3c;
            border-radius: 50%;
            z-index: 8;
            opacity: 0.7;
            display: none;
        }
        
        .traffic-light {
            position: absolute;
            width: 20px;
            height: 60px;
            background: #2c3e50;
            border-radius: 10px;
            z-index: 5;
        }
        
        .traffic-light::before {
            content: '';
            position: absolute;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #e74c3c;
            top: 5px;
            left: 2px;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div class="logo">
                <i class="fas fa-car fa-2x" style="color: #ffcc00;"></i>
                <h1>UGANDA DRIVING SIMULATOR</h1>
            </div>
            <div class="system-status">
                <div class="status-indicator"></div>
                <span>DRIVING MODE: ACTIVE</span>
                <span>Welcome, <?php echo $_SESSION['name']; ?> (Driver)</span>
                <a href="dashboard_driver.php" class="btn btn-secondary">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-danger">Logout</a>
            </div>
        </header>
        
        <!-- Database Warning -->
        <?php if (empty($sensors) && $vehicle_id): ?>
        <div class="database-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Sensor Database Not Configured</strong>
            <p>Some features may not save data permanently. Run the SQL setup script to enable full functionality.</p>
        </div>
        <?php endif; ?>
        
        <!-- AI Analytics Panel -->
        <div class="ai-analytics-panel">
            <h2><i class="fas fa-brain"></i> AI Driver Analytics</h2>
            <div class="analytics-grid">
                <div class="analytics-card">
                    <div class="label">Driving Score</div>
                    <div class="score excellent" id="driving-score">85</div>
                    <div class="progress-bar">
                        <div class="progress-fill" id="score-progress" style="width: 85%"></div>
                    </div>
                    <div class="label">Safety Performance</div>
                </div>
                <div class="analytics-card">
                    <div class="label">Trip Distance</div>
                    <div class="score good" id="trip-distance">0 km</div>
                    <div class="label">Current Trip</div>
                </div>
                <div class="analytics-card">
                    <div class="label">Fuel Efficiency</div>
                    <div class="score good" id="fuel-efficiency">12.5 km/L</div>
                    <div class="label">Average Consumption</div>
                </div>
                <div class="analytics-card">
                    <div class="label">CO₂ Saved</div>
                    <div class="score excellent" id="co2-saved">24 kg</div>
                    <div class="label">Environmental Impact</div>
                </div>
            </div>
        </div>
        
        <!-- Safety Features Panel -->
        <div class="hardware-panel">
            <h2><i class="fas fa-shield-alt"></i> Advanced Safety Systems</h2>
            <div class="safety-features">
                <div class="safety-feature active" id="lane-departure">
                    <i class="fas fa-road fa-2x"></i>
                    <div>Lane Assist</div>
                    <small>ACTIVE</small>
                </div>
                <div class="safety-feature active" id="collision-warning">
                    <i class="fas fa-car-crash fa-2x"></i>
                    <div>Collision Warning</div>
                    <small>ACTIVE</small>
                </div>
                <div class="safety-feature active" id="blind-spot">
                    <i class="fas fa-eye-slash fa-2x"></i>
                    <div>Blind Spot</div>
                    <small>MONITORING</small>
                </div>
                <div class="safety-feature active" id="fatigue-detection">
                    <i class="fas fa-bed fa-2x"></i>
                    <div>Fatigue Detection</div>
                    <small>ACTIVE</small>
                </div>
                <div class="safety-feature active" id="speed-assist">
                    <i class="fas fa-tachometer-alt fa-2x"></i>
                    <div>Speed Assist</div>
                    <small>ACTIVE</small>
                </div>
                <div class="safety-feature active" id="parking-assist">
                    <i class="fas fa-parking fa-2x"></i>
                    <div>Parking Assist</div>
                    <small>READY</small>
                </div>
            </div>
        </div>
        
        <!-- Weather & Environment Panel -->
        <div class="weather-panel">
            <h2><i class="fas fa-cloud-sun"></i> Weather & Environment</h2>
            <div class="weather-info">
                <div class="weather-icon">
                    <i class="fas fa-sun" id="weather-icon"></i>
                </div>
                <div>
                    <div class="value" id="weather-temp">28°C</div>
                    <div class="label" id="weather-desc">Sunny</div>
                </div>
                <div style="margin-left: auto; text-align: right;">
                    <div class="value" id="air-quality">45 AQI</div>
                    <div class="label">Air Quality</div>
                </div>
            </div>
            <div class="sensor-grid" style="margin-top: 15px;">
                <div class="sensor-card">
                    <div class="label">Visibility</div>
                    <div class="value" id="visibility-value">12 km</div>
                    <div class="unit">Clear</div>
                </div>
                <div class="sensor-card">
                    <div class="label">Wind Speed</div>
                    <div class="value" id="wind-speed">15 km/h</div>
                    <div class="unit">Gentle Breeze</div>
                </div>
                <div class="sensor-card">
                    <div class="label">Road Condition</div>
                    <div class="value" id="road-condition">DRY</div>
                    <div class="unit">Good</div>
                </div>
                <div class="sensor-card">
                    <div class="label">Humidity</div>
                    <div class="value" id="humidity-value">65%</div>
                    <div class="unit">Comfortable</div>
                </div>
            </div>
        </div>
        
        <!-- Route Optimization Panel -->
        <div class="route-optimization">
            <h2><i class="fas fa-route"></i> Smart Route Optimization</h2>
            <div id="route-options">
                <div class="route-option best">
                    <h4><i class="fas fa-crown"></i> Recommended Route</h4>
                    <p>Via Northern Bypass - 45 minutes</p>
                    <small>Less traffic • Better road conditions</small>
                </div>
                <div class="route-option">
                    <h4><i class="fas fa-clock"></i> Alternative Route</h4>
                    <p>Via City Center - 58 minutes</p>
                    <small>More scenic • Higher traffic</small>
                </div>
                <div class="route-option">
                    <h4><i class="fas fa-leaf"></i> Eco Route</h4>
                    <p>Via Southern Route - 52 minutes</p>
                    <small>Better fuel efficiency • Longer distance</small>
                </div>
            </div>
        </div>
        
        <!-- Communication Panel -->
        <div class="communication-panel">
            <h2><i class="fas fa-comments"></i> Fleet Communication</h2>
            <div class="message-container" id="message-container">
                <div class="message">
                    <strong>Fleet Manager:</strong> Welcome to your shift. 
                    <small>Drive safely!</small>
                </div>
                <div class="message">
                    <strong>System:</strong> Traffic alert on the Road
                    <small>Just Now</small>
                </div>
            </div>
            <div class="message-input">
                <input type="text" id="message-input" placeholder="Type your message...">
                <button onclick="sendMessage()">Send</button>
            </div>
        </div>
        
        <!-- Maintenance Panel -->
        <div class="maintenance-panel">
            <h2><i class="fas fa-tools"></i> Vehicle Health & Maintenance</h2>
            <div class="maintenance-item">
                <i class="fas fa-oil-can"></i>
                <div style="flex: 1; margin-left: 15px;">
                    <div>Engine Oil</div>
                    <small>Next change: 2,500 km</small>
                </div>
                <div class="maintenance-progress">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: 75%"></div>
                    </div>
                </div>
                <div>75%</div>
            </div>
            <div class="maintenance-item">
                <i class="fas fa-tire"></i>
                <div style="flex: 1; margin-left: 15px;">
                    <div>Tire Pressure</div>
                    <small>All tires optimal</small>
                </div>
                <div class="maintenance-progress">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: 95%"></div>
                    </div>
                </div>
                <div>95%</div>
            </div>
            <div class="maintenance-item">
                <i class="fas fa-battery-full"></i>
                <div style="flex: 1; margin-left: 15px;">
                    <div>Battery Health</div>
                    <small>Good condition</small>
                </div>
                <div class="maintenance-progress">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: 80%"></div>
                    </div>
                </div>
                <div>80%</div>
            </div>
        </div>

        <!-- Emergency Panel -->
        <div class="emergency-panel">
            <h2><i class="fas fa-bell"></i> Emergency Systems</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px;">
                <button class="emergency-btn" id="sos-emergency">
                    <i class="fas fa-bell"></i> SOS EMERGENCY
                </button>
                <button class="emergency-btn" id="auto-accident-detection">
                    <i class="fas fa-car-crash"></i> AUTO ACCIDENT DETECTION
                </button>
                <button class="emergency-btn" id="test-gsm-alert">
                    <i class="fas fa-sms"></i> TEST GSM ALERT
                </button>
            </div>
        </div>
        
        <!-- Hardware Simulation Panel -->
        <div class="hardware-panel">
            <h2><i class="fas fa-microchip"></i> IoT Hardware Simulation</h2>
            
            <!-- Virtual LCD Display -->
            <div class="lcd-display">
                <div class="lcd-line" id="lcd-line1">ATmega328P SYSTEM READY</div>
                <div class="lcd-line" id="lcd-line2">GPS: ACTIVE | SPEED: 0 km/h</div>
            </div>
            
            <div class="sensor-grid">
                <div class="sensor-card" id="mems-sensor">
                    <div class="label">MEMS Accelerometer</div>
                    <div class="value" id="accel-value">1.02g</div>
                    <div class="unit">X:0.1 Y:0.0 Z:1.0</div>
                </div>
                <div class="sensor-card" id="co-sensor">
                    <div class="label">CO Sensor</div>
                    <div class="value" id="co-value">45 ppm</div>
                    <div class="unit">Carbon Monoxide</div>
                </div>
                <div class="sensor-card" id="ir-sensor">
                    <div class="label">IR Sensor</div>
                    <div class="value" id="ir-value">CLEAR</div>
                    <div class="unit">Object Detection</div>
                </div>
                <div class="sensor-card" id="ultrasonic-sensor">
                    <div class="label">Ultrasonic</div>
                    <div class="value" id="ultrasonic-value">2.5m</div>
                    <div class="unit">Distance</div>
                </div>
                <div class="sensor-card" id="temperature-sensor">
                    <div class="label">Temperature</div>
                    <div class="value" id="temp-value">28°C</div>
                    <div class="unit">Engine</div>
                </div>
                <div class="sensor-card" id="battery-sensor">
                    <div class="label">Battery</div>
                    <div class="value" id="battery-value">12.4V</div>
                    <div class="unit">Power Supply</div>
                </div>
            </div>
        </div>
        
        <!-- PHP Integration Panel -->
        <div class="php-integration-panel">
            <div class="panel-header">
                <h2>Live System Integration</h2>
            </div>
            <div class="php-info-grid">
                <div class="php-info-card">
                    <div class="label">Vehicle</div>
                    <div class="value"><?php echo $vehicle ? $vehicle['plate_no'] : 'Not assigned'; ?></div>
                    <div class="label"><?php echo $vehicle ? $vehicle['model'] : ''; ?></div>
                </div>
                <div class="php-info-card">
                    <div class="label">Current Position</div>
                    <div class="value">
                        <?php 
                        if (isset($current_position['lat']) && isset($current_position['lng'])) {
                            echo round(floatval($current_position['lat']), 4) . ', ' . round(floatval($current_position['lng']), 4);
                        } else {
                            echo '0.3476, 32.5825';
                        }
                        ?>
                    </div>
                    <div class="label">Latitude, Longitude</div>
                </div>
                <div class="php-info-card">
                    <div class="label">Active Alerts</div>
                    <div class="value"><?php echo count($alerts); ?></div>
                    <div class="label">System Notifications</div>
                </div>
                <div class="php-info-card">
                    <div class="label">Driver ID</div>
                    <div class="value"><?php echo $driver_id; ?></div>
                    <div class="label">Vehicle ID: <?php echo $vehicle_id; ?></div>
                </div>
            </div>
            
            <!-- Voice Controls -->
            <div style="margin-top: 15px;">
                <h4>Voice Alert Settings</h4>
                <div class="voice-controls">
                    <button class="voice-btn active" id="toggle-voice" onclick="toggleVoiceAlerts()">
                        <i class="fas fa-volume-up"></i> Voice On
                    </button>
                    <button class="voice-btn" onclick="changeLanguage('en')">
                        <i class="fas fa-language"></i> English
                    </button>
                    <button class="voice-btn" onclick="changeLanguage('sw')">
                        <i class="fas fa-language"></i> Swahili
                    </button>
                    <button class="voice-btn" onclick="changeLanguage('lg')">
                        <i class="fas fa-language"></i> Luganda
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Enhanced Simulation Map -->
        <div class="map-container">
            <h2>Uganda Highway - AI Enhanced Simulation</h2>
            <div id="map">
                <div class="road"></div>
                
                <!-- Lane Markings -->
                <div class="lane-marking" style="width: 100%; top: 45%;"></div>
                <div class="lane-marking" style="width: 100%; top: 55%;"></div>
                
                <!-- Blind Spot Indicators -->
                <div class="blind-spot" id="blind-spot-left" style="top: 45%; left: 15%;"></div>
                <div class="blind-spot" id="blind-spot-right" style="top: 55%; left: 15%;"></div>
                
                <!-- Traffic Light -->
                <div class="traffic-light" style="top: 30%; left: 50%;"></div>
                
                <!-- Curve Zones -->
                <div class="curve-zone" style="left: 35%;" data-curve-id="curve1"></div>
                <div class="curve-zone" style="left: 65%;" data-curve-id="curve2"></div>
                
                <!-- Curve Warnings -->
                <div class="curve-warning" id="curve-warning1" style="top: 30%; left: 35%;">
                    <i class="fas fa-exclamation-triangle"></i> CURVE AHEAD
                </div>
                <div class="curve-warning" id="curve-warning2" style="top: 30%; left: 65%;">
                    <i class="fas fa-exclamation-triangle"></i> DANGEROUS CURVE
                </div>
                
                <!-- User Car -->
                <div class="car user-car" id="user-car" style="top: 50%; left: 20%;">
                    <i class="fas fa-car"></i>
                </div>
                
                <!-- Speed Display -->
                <div style="position: absolute; top: 20px; left: 20px; background: rgba(0, 0, 0, 0.5); padding: 10px 20px; border-radius: 30px;">
                    <i class="fas fa-tachometer-alt"></i> <span id="speed-value">0</span> km/h
                </div>
                
                <!-- AI Status Display -->
                <div style="position: absolute; top: 60px; left: 20px; background: rgba(0, 0, 0, 0.5); padding: 10px 20px; border-radius: 30px;">
                    <i class="fas fa-brain"></i> AI: <span id="ai-status">ACTIVE</span>
                </div>
                
                <!-- L293D Motor Control Status -->
                <div style="position: absolute; top: 20px; right: 20px; background: rgba(0, 0, 0, 0.5); padding: 10px 20px; border-radius: 30px;">
                    <i class="fas fa-cogs"></i> L293D: <span id="motor-status">READY</span>
                </div>
                
                <!-- Accident Markers Container -->
                <div id="accident-markers"></div>
                
                <!-- Other Vehicles -->
                <div class="car other-car" id="other-car1" style="top: 45%; left: 40%;">
                    <i class="fas fa-car"></i>
                </div>
                <div class="car other-car" id="other-car2" style="top: 55%; left: 60%;">
                    <i class="fas fa-car"></i>
                </div>
                
                <!-- Emergency Vehicle -->
                <div class="car emergency-car" id="emergency-car" style="top: 45%; left: 80%; display: none;">
                    <i class="fas fa-ambulance"></i>
                </div>
            </div>
        </div>
        
        <!-- Alerts Panel -->
        <div class="alerts-panel">
            <h3><i class="fas fa-bell"></i> AI Enhanced Alerts</h3>
            <div id="alerts-container">
                <!-- PHP Alerts -->
                <?php foreach($alerts as $alert): ?>
                    <div class="alert-item <?php echo $alert['type'] === 'speed' || $alert['type'] === 'safety' ? 'critical' : ''; ?>">
                        <div style="width: 40px; height: 40px; border-radius: 50%; background: <?php echo $alert['type'] === 'speed' || $alert['type'] === 'safety' ? '#e74c3c' : '#f39c12'; ?>; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div>
                            <h4><?php echo ucfirst($alert['type']); ?> Alert</h4>
                            <p><?php echo $alert['description']; ?></p>
                            <small><?php echo $alert['timestamp']; ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <!-- Simulation Alerts will be added here -->
            </div>
        </div>
        
        <!-- Enhanced Simulation Controls -->
        <div class="simulation-controls">
            <button class="sim-btn danger" id="report-accident">
                <i class="fas fa-car-crash"></i> Report Accident
            </button>
            <button class="sim-btn secondary" id="simulate-emergency-vehicle">
                <i class="fas fa-ambulance"></i> Emergency Vehicle
            </button>
            <button class="sim-btn warning" id="simulate-high-co">
                <i class="fas fa-smog"></i> High CO Level
            </button>
            <button class="sim-btn info" id="simulate-weather-change">
                <i class="fas fa-cloud-rain"></i> Change Weather
            </button>
            <button class="sim-btn purple" id="clear-vehicles">
                <i class="fas fa-car"></i> Clear Accident Vehicles
            </button>
            <button class="sim-btn" id="clear-accident">
                <i class="fas fa-trash-alt"></i> Clear Accident
            </button>
            <button class="sim-btn warning" id="simulate-traffic">
                <i class="fas fa-traffic-light"></i> Simulate Traffic Jam
            </button>
            <button class="sim-btn success" id="start-drive">
                <i class="fas fa-play"></i> Start Driving Simulation
            </button>
            <button class="sim-btn" id="simulate-fatigue">
                <i class="fas fa-bed"></i> Simulate Fatigue
            </button>
            <button class="sim-btn info" id="save-position">
                <i class="fas fa-save"></i> Save Current Position
            </button>
            <button class="sim-btn info" id="test-voice">
                <i class="fas fa-volume-up"></i> Test Voice Alert
            </button>
            <button class="sim-btn secondary" id="ai-analysis">
                <i class="fas fa-brain"></i> AI Analysis
            </button>
        </div>
    </div>
    
    <!-- Notification -->
    <div class="notification" id="main-notification">
        <i class="fas fa-exclamation-triangle"></i>
        <div>
            <h3>Notification</h3>
            <p>This is a notification message</p>
        </div>
    </div>
    
    <!-- Voice Indicator -->
    <div id="voice-indicator">
        <i class="fas fa-volume-up fa-2x"></i>
    </div>
    
    <script>
        // PHP Variables
        const phpVehicleId = <?php echo $vehicle_id ?: 0; ?>;
        const phpDriverId = <?php echo $driver_id; ?>;
        const phpCurrentPosition = {
            lat: <?php echo isset($current_position['lat']) ? floatval($current_position['lat']) : 0.3476; ?>,
            lng: <?php echo isset($current_position['lng']) ? floatval($current_position['lng']) : 32.5825; ?>
        };

        // Enhanced Simulation Variables
        let isDriving = false;
        let simulationInterval;
        let speed = 0;
        let accidents = [];
        let alertCount = 0;
        let emergencyVehicleActive = false;
        let autoAccidentDetection = true;
        let coLevel = 45;
        let memsData = {x: 0.1, y: 0.0, z: 1.0};
        
        // New AI Variables
        let drivingScore = 85;
        let tripDistance = 0;
        let fuelEfficiency = 12.5;
        let weatherCondition = 'sunny';
        let laneDepartureWarning = false;
        let blindSpotWarning = false;

        // Enhanced Voice Alert System
        const voiceAlerts = {
            accident: {
                en: "Warning! Accident reported ahead. Alternative route suggested.",
                sw: "Onyo! Ajali imeripotiwa mbele. Njia mbadala imependekezwa.",
                lg: "Okulaburibwa! Akabenje mumaso awo. Kozessa ekubo eddala olemwe okutawanyizibwa."
            },
            fatigue: {
                en: "Driver fatigue detected. Please take a break soon.",
                sw: "Uchovu wa dereva umegundulika. Tafadhali pumzika hivi karibuni.",
                lg: "Omuddu aliko omusanvu. Saba otuulewo emisana."
            },
            traffic: {
                en: "Alert! Traffic congestion ahead. Consider alternate route.",
                sw: "Taarifa! Msongamano wa magari mbele. Fikiria njia mbadala.",
                lg: "Okulabirira! Emisinde egenda okubawo. Londa enkola endala."
            },
            speeding: {
                en: "Warning! You are exceeding the speed limit. Slow down.",
                sw: "Onyo! Unazidi kasi ya kikomo. Punguza mwendo.",
                lg: "Okulabirira! Osukka ekibanga ekikulu. Wansi."
            },
            test: {
                en: "Voice alert system is working correctly.",
                sw: "Mfumo wa sauti unafanya kazi vizuri.",
                lg: "Sisitemu y'okwogera ekola bulungi."
            },
            emergency: {
                en: "Emergency vehicle detected. Please give way.",
                sw: "Gari la dharura limedhihirika. Tafadhali pisha njia.",
                lg: "Emotoka y'okwewunya erabika. Saba owaayo enkola."
            },
            curve: {
                en: "Dangerous curve ahead. Reduce speed.",
                sw: "Mteremko hatari mbele. Punguza mwendo.",
                lg: "Akulukuta akaluma. Wansi omutindo."
            },
            co_alert: {
                en: "Warning! High carbon monoxide levels detected.",
                sw: "Onyo! Viwango vya monoksidi kabonia vimeongezeka.",
                lg: "Okulabirira! CO enkana enkulu erabikiddwa."
            },
            gsm_alert: {
                en: "Emergency alert sent to authorities via GSM.",
                sw: "Taarifa ya dharura imetumwa kwa mamlaka kupitia GSM.",
                lg: "Okulabirira okw'okwewunya kutudde eri abakulembezze."
            },
            // New AI Alerts
            lane_departure: {
                en: "Warning! Lane departure detected.",
                sw: "Onyo! Umepita njia ya mkondo.",
                lg: "Okulabirira! Oweddemu enkola."
            },
            blind_spot: {
                en: "Caution! Vehicle in blind spot.",
                sw: "Makini! Gari kwenye eneo la upofu.",
                lg: "Okulabirira! Emotoka mu kifo eky'eddembe."
            },
            fatigue_warning: {
                en: "Fatigue levels critical. Take a break.",
                sw: "Kiwango cha uchovu kikubwa. Pumzika.",
                lg: "Obunafu bukakali. Weerayo."
            },
            weather_alert: {
                en: "Weather conditions deteriorating.",
                sw: "Hali ya hewa inazidi kuwa mbaya.",
                lg: "Embeera y'obudde ebikyuuse."
            },
            maintenance_alert: {
                en: "Vehicle maintenance required soon.",
                sw: "Matengenezo ya gari yanahitajika hivi karibuni.",
                lg: "Okukakasa emmotoka kyetagisewo."
            }
        };

        let currentLanguage = 'en';
        let voiceEnabled = true;

        // Initialize the enhanced simulation
        function initSimulation() {
            console.log('Initializing enhanced AI simulation...');
            
            // Set up button event listeners
            document.getElementById('report-accident').addEventListener('click', reportAccident);
            document.getElementById('clear-accident').addEventListener('click', clearAccidents);
            document.getElementById('clear-vehicles').addEventListener('click', clearAccidentVehicles);
            document.getElementById('simulate-traffic').addEventListener('click', simulateTrafficJam);
            document.getElementById('start-drive').addEventListener('click', startDriveSimulation);
            document.getElementById('simulate-fatigue').addEventListener('click', simulateFatigue);
            document.getElementById('save-position').addEventListener('click', saveCurrentPosition);
            document.getElementById('test-voice').addEventListener('click', testVoiceAlert);
            document.getElementById('simulate-emergency-vehicle').addEventListener('click', simulateEmergencyVehicle);
            document.getElementById('simulate-high-co').addEventListener('click', simulateHighCO);
            document.getElementById('sos-emergency').addEventListener('click', triggerSOSEmergency);
            document.getElementById('auto-accident-detection').addEventListener('click', toggleAutoAccidentDetection);
            document.getElementById('test-gsm-alert').addEventListener('click', testGSMAlert);
            document.getElementById('simulate-weather-change').addEventListener('click', simulateWeatherChange);
            document.getElementById('ai-analysis').addEventListener('click', runAIAnalysis);
            
            // Initialize enhanced systems
            setInterval(updateSensorData, 2000);
            setInterval(checkCurveZones, 1000);
            setInterval(simulateMEMSData, 500);
            setInterval(updateAISystems, 3000);
            setInterval(checkSafetySystems, 1500);
            setInterval(updateAnalytics, 5000);
            
            console.log('Enhanced AI systems initialized');
            
            // Test enhanced voice system
            setTimeout(() => {
                if (voiceEnabled) {
                    playVoiceAlert('test', 'AI Enhanced Driver Assistance System activated. All safety systems online.');
                }
                updateLCDDisplay('AI SYSTEM READY', 'ALL SAFETY SYSTEMS ACTIVE');
            }, 1000);
        }

        // ==================== ENHANCED AI FEATURES ====================

        // AI Analytics System
        function updateAnalytics() {
            if (!isDriving) return;
            
            // Update driving score based on behavior
            updateDrivingScore();
            
            // Update trip distance
            tripDistance += speed / 3600; // km per second
            document.getElementById('trip-distance').textContent = tripDistance.toFixed(1) + ' km';
            
            // Update fuel efficiency (simulated)
            fuelEfficiency = 12.5 + (Math.random() - 0.5) * 2;
            document.getElementById('fuel-efficiency').textContent = fuelEfficiency.toFixed(1) + ' km/L';
            
            // Update CO2 savings
            const co2Saved = (tripDistance * 0.12).toFixed(0);
            document.getElementById('co2-saved').textContent = co2Saved + ' kg';
        }

        function updateDrivingScore() {
            // Simulate score changes based on driving behavior
            const scoreChange = (Math.random() - 0.4) * 2; // -0.8 to +1.2
            drivingScore = Math.max(0, Math.min(100, drivingScore + scoreChange));
            
            document.getElementById('driving-score').textContent = Math.round(drivingScore);
            document.getElementById('score-progress').style.width = drivingScore + '%';
            
            // Update score color
            const scoreElement = document.getElementById('driving-score');
            scoreElement.className = 'score ';
            if (drivingScore >= 80) scoreElement.classList.add('excellent');
            else if (drivingScore >= 60) scoreElement.classList.add('good');
            else scoreElement.classList.add('poor');
        }

        // Advanced Safety Systems
        function checkSafetySystems() {
            if (!isDriving) return;
            
            // Lane Departure Warning
            checkLaneDeparture();
            
            // Blind Spot Monitoring
            checkBlindSpot();
            
            // Forward Collision Warning
            checkForwardCollision();
            
            // Speed Limit Compliance
            checkSpeedCompliance();
        }

        function checkLaneDeparture() {
            const userCar = document.getElementById('user-car');
            const userPosition = parseFloat(userCar.style.left) || 20;
            
            // Simulate random lane departures
            if (Math.random() < 0.01 && speed > 40) {
                laneDepartureWarning = true;
                document.getElementById('lane-departure').classList.add('warning');
                
                playVoiceAlert('lane_departure');
                reportAlertToDatabase('safety', 'Lane departure detected by AI vision system');
                showNotification('LANE DEPARTURE!', 'Please stay in your lane', 'warning');
                
                // Reset after 3 seconds
                setTimeout(() => {
                    laneDepartureWarning = false;
                    document.getElementById('lane-departure').classList.remove('warning');
                }, 3000);
            }
        }

        function checkBlindSpot() {
            // Simulate blind spot detection
            if (Math.random() < 0.008 && speed > 30) {
                blindSpotWarning = true;
                document.getElementById('blind-spot').classList.add('warning');
                document.getElementById('blind-spot-left').style.display = 'block';
                document.getElementById('blind-spot-right').style.display = 'block';
                
                playVoiceAlert('blind_spot');
                reportAlertToDatabase('safety', 'Vehicle detected in blind spot');
                showNotification('BLIND SPOT WARNING!', 'Check your mirrors', 'warning');
                
                // Reset after 4 seconds
                setTimeout(() => {
                    blindSpotWarning = false;
                    document.getElementById('blind-spot').classList.remove('warning');
                    document.getElementById('blind-spot-left').style.display = 'none';
                    document.getElementById('blind-spot-right').style.display = 'none';
                }, 4000);
            }
        }

        function checkForwardCollision() {
            // Simulate forward collision warning
            const userCar = document.getElementById('user-car');
            const otherCar1 = document.getElementById('other-car1');
            
            if (!userCar || !otherCar1) return;
            
            const userPos = parseFloat(userCar.style.left) || 20;
            const otherPos = parseFloat(otherCar1.style.left) || 40;
            const distance = Math.abs(userPos - otherPos);
            
            if (distance < 15 && speed > 50) {
                document.getElementById('collision-warning').classList.add('danger');
                playVoiceAlert('emergency');
                reportAlertToDatabase('safety', 'Forward collision risk detected');
                showNotification('COLLISION WARNING!', 'Maintain safe distance', 'critical');
                
                setTimeout(() => {
                    document.getElementById('collision-warning').classList.remove('danger');
                }, 2000);
            }
        }

        function checkSpeedCompliance() {
            // Speed limit compliance monitoring
            if (speed > 80) {
                document.getElementById('speed-assist').classList.add('warning');
                if (Math.random() < 0.1) {
                    playVoiceAlert('speeding');
                }
            } else {
                document.getElementById('speed-assist').classList.remove('warning');
            }
        }

        // Weather System
        function simulateWeatherChange() {
            const weatherConditions = [
                { type: 'sunny', temp: 28, icon: 'fa-sun', desc: 'Sunny', visibility: 12 },
                { type: 'rainy', temp: 22, icon: 'fa-cloud-rain', desc: 'Rainy', visibility: 4 },
                { type: 'cloudy', temp: 24, icon: 'fa-cloud', desc: 'Cloudy', visibility: 8 },
                { type: 'foggy', temp: 20, icon: 'fa-smog', desc: 'Foggy', visibility: 2 }
            ];
            
            const newWeather = weatherConditions[Math.floor(Math.random() * weatherConditions.length)];
            weatherCondition = newWeather.type;
            
            document.getElementById('weather-icon').className = 'fas ' + newWeather.icon;
            document.getElementById('weather-temp').textContent = newWeather.temp + '°C';
            document.getElementById('weather-desc').textContent = newWeather.desc;
            document.getElementById('visibility-value').textContent = newWeather.visibility + ' km';
            
            // Update road condition based on weather
            const roadCondition = weatherCondition === 'rainy' || weatherCondition === 'foggy' ? 'WET' : 'DRY';
            document.getElementById('road-condition').textContent = roadCondition;
            
            // Weather alerts
            if (weatherCondition === 'rainy' || weatherCondition === 'foggy') {
                playVoiceAlert('weather_alert');
                reportAlertToDatabase('weather', `Weather changed to ${newWeather.desc}. Reduced visibility.`);
                showNotification('WEATHER ALERT', `Conditions: ${newWeather.desc}`, 'warning');
            }
        }

        // AI Analysis System
        function runAIAnalysis() {
            const analysisResults = [
                "AI Analysis: Driving pattern optimal. Maintain current speed.",
                "AI Suggestion: Consider taking next rest stop in 45 minutes.",
                "Route Analysis: Current route has 15% less traffic than alternative.",
                "Vehicle Health: All systems functioning within normal parameters.",
                "Fuel Efficiency: Current consumption better than fleet average.",
                "Safety Score: Excellent driving behavior detected."
            ];
            
            const randomAnalysis = analysisResults[Math.floor(Math.random() * analysisResults.length)];
            
            // Add to message container
            const messageContainer = document.getElementById('message-container');
            const newMessage = document.createElement('div');
            newMessage.className = 'message';
            newMessage.innerHTML = `<strong>AI Assistant:</strong> ${randomAnalysis} <small>${new Date().toLocaleTimeString()}</small>`;
            messageContainer.appendChild(newMessage);
            messageContainer.scrollTop = messageContainer.scrollHeight;
            
            showNotification('AI ANALYSIS', randomAnalysis, 'info');
        }

        // Communication System
        function sendMessage() {
            const messageInput = document.getElementById('message-input');
            const message = messageInput.value.trim();
            
            if (message) {
                const messageContainer = document.getElementById('message-container');
                const newMessage = document.createElement('div');
                newMessage.className = 'message';
                newMessage.innerHTML = `<strong>You:</strong> ${message} <small>${new Date().toLocaleTimeString()}</small>`;
                messageContainer.appendChild(newMessage);
                messageContainer.scrollTop = messageContainer.scrollHeight;
                
                // Simulate response
                setTimeout(() => {
                    const responses = [
                        "Message received. Drive safely!",
                        "Acknowledged. We're monitoring your route.",
                        "Thanks for the update. Traffic looks clear ahead.",
                        "Noted. Your ETA is still accurate.",
                        "Received. Continue with current route."
                    ];
                    const response = responses[Math.floor(Math.random() * responses.length)];
                    
                    const responseMessage = document.createElement('div');
                    responseMessage.className = 'message';
                    responseMessage.innerHTML = `<strong>Fleet Manager:</strong> ${response} <small>${new Date().toLocaleTimeString()}</small>`;
                    messageContainer.appendChild(responseMessage);
                    messageContainer.scrollTop = messageContainer.scrollHeight;
                }, 2000);
                
                messageInput.value = '';
            }
        }

        // Enhanced AI Systems Update
        function updateAISystems() {
            if (!isDriving) return;
            
            // Update AI status display
            const aiStatus = document.getElementById('ai-status');
            const statuses = ['ACTIVE', 'MONITORING', 'ANALYZING', 'OPTIMIZING'];
            aiStatus.textContent = statuses[Math.floor(Math.random() * statuses.length)];
            
            // Random AI insights
            if (Math.random() < 0.05) {
                runAIAnalysis();
            }
        }

        // ==================== IOT HARDWARE FEATURES ====================

        // MEMS Accelerometer Simulation
        function simulateMEMSData() {
            if (!isDriving) {
                memsData = {x: 0.1, y: 0.0, z: 1.0};
                updateMEMSDisplay();
                return;
            }

            // Simulate realistic accelerometer data
            memsData.x = (Math.random() - 0.5) * 0.5;
            memsData.y = (Math.random() - 0.5) * 0.3;
            memsData.z = 1.0 + (Math.random() - 0.5) * 0.2;

            // Simulate sudden impact (accident) occasionally
            if (autoAccidentDetection && Math.random() < 0.005 && speed > 40) {
                simulateAutomaticAccidentDetection();
            }

            updateMEMSDisplay();
        }

        function updateMEMSDisplay() {
            const accelValue = Math.sqrt(memsData.x**2 + memsData.y**2 + memsData.z**2).toFixed(2);
            document.getElementById('accel-value').textContent = accelValue + 'g';
            document.getElementById('mems-sensor').querySelector('.unit').textContent = 
                `X:${memsData.x.toFixed(1)} Y:${memsData.y.toFixed(1)} Z:${memsData.z.toFixed(1)}`;
        }

        function simulateAutomaticAccidentDetection() {
            console.log('MEMS Accelerometer detected possible accident!');
            
            // Create accident marker at current position
            const userCar = document.getElementById('user-car');
            const accidentLocation = parseFloat(userCar.style.left) || 20;
            
            const accidentId = 'auto-accident-' + Date.now();
            const accidentMarker = document.createElement('div');
            accidentMarker.className = 'accident-marker';
            accidentMarker.id = accidentId;
            accidentMarker.style.top = '50%';
            accidentMarker.style.left = accidentLocation + '%';
            accidentMarker.innerHTML = '<i class="fas fa-car-crash"></i>';
            
            document.getElementById('accident-markers').appendChild(accidentMarker);
            accidents.push({id: accidentId, location: accidentLocation, automatic: true});
            
            // Report to database
            reportAlertToDatabase('safety', `Automatic accident detection at position ${accidentLocation.toFixed(1)}% via MEMS accelerometer`);
            
            // Trigger GSM emergency alert
            triggerGSMEmergencyAlert(accidentLocation);
            
            // Play voice alert
            playVoiceAlert('accident');
            
            showNotification('AUTO ACCIDENT DETECTED!', 'MEMS sensor triggered emergency protocol', 'critical');
            
            // Stop the vehicle
            if (isDriving) {
                speed = 0;
                updateSpeedDisplay();
            }
        }

        // Emergency Vehicle Detection (Ultrasonic Sensor Simulation)
        function simulateEmergencyVehicle() {
            console.log('Activating emergency vehicle simulation');
            
            const emergencyCar = document.getElementById('emergency-car');
            emergencyCar.style.display = 'block';
            emergencyCar.style.left = '80%';
            emergencyVehicleActive = true;
            
            // Simulate ultrasonic sensor detection
            document.getElementById('ultrasonic-sensor').classList.add('critical');
            document.getElementById('ultrasonic-value').textContent = 'EMERGENCY';
            document.getElementById('ultrasonic-sensor').querySelector('.unit').textContent = 'Vehicle Detected';
            
            // Report to database
            reportAlertToDatabase('emergency', 'Emergency vehicle detected via ultrasonic sensors');
            
            // Play voice alert
            playVoiceAlert('emergency');
            
            showNotification('EMERGENCY VEHICLE', 'Ultrasonic sensors detected emergency vehicle', 'critical');
            
            // Clear after 10 seconds
            setTimeout(() => {
                emergencyCar.style.display = 'none';
                emergencyVehicleActive = false;
                document.getElementById('ultrasonic-sensor').classList.remove('critical');
                document.getElementById('ultrasonic-value').textContent = '2.5m';
                document.getElementById('ultrasonic-sensor').querySelector('.unit').textContent = 'Distance';
            }, 10000);
        }

        // Curved Road Assistance (IR Sensor Simulation)
        function checkCurveZones() {
            if (!isDriving) return;
            
            const userCar = document.getElementById('user-car');
            const userPosition = parseFloat(userCar.style.left) || 20;
            
            // Check curve 1 (35%)
            if (userPosition > 30 && userPosition < 40) {
                document.getElementById('curve-warning1').style.display = 'block';
                document.getElementById('ir-sensor').classList.add('critical');
                document.getElementById('ir-value').textContent = 'CURVE';
                
                // Play curve warning only once when entering
                if (Math.abs(userPosition - 35) < 1) {
                    playVoiceAlert('curve');
                    reportAlertToDatabase('road', 'Dangerous curve detected via IR sensors');
                }
            } else {
                document.getElementById('curve-warning1').style.display = 'none';
            }
            
            // Check curve 2 (65%)
            if (userPosition > 60 && userPosition < 70) {
                document.getElementById('curve-warning2').style.display = 'block';
                document.getElementById('ir-sensor').classList.add('critical');
                document.getElementById('ir-value').textContent = 'CURVE';
                
                if (Math.abs(userPosition - 65) < 1) {
                    playVoiceAlert('curve');
                    reportAlertToDatabase('road', 'Dangerous curve detected via IR sensors');
                }
            } else {
                document.getElementById('curve-warning2').style.display = 'none';
                document.getElementById('ir-sensor').classList.remove('critical');
                document.getElementById('ir-value').textContent = 'CLEAR';
            }
        }

        // CO Sensor Monitoring
        function simulateHighCO() {
            console.log('Simulating high CO levels');
            
            coLevel = 150 + Math.random() * 50; // Dangerous levels
            updateCODisplay();
            
            document.getElementById('co-sensor').classList.add('critical');
            
            // Report to database
            reportAlertToDatabase('environment', `High CO levels detected: ${coLevel.toFixed(0)} ppm`);
            
            // Play voice alert
            playVoiceAlert('co_alert');
            
            showNotification('CARBON MONOXIDE ALERT!', `Dangerous levels: ${coLevel.toFixed(0)} ppm`, 'critical');
            
            // Return to normal after 8 seconds
            setTimeout(() => {
                coLevel = 45;
                updateCODisplay();
                document.getElementById('co-sensor').classList.remove('critical');
            }, 8000);
        }

        function updateCODisplay() {
            document.getElementById('co-value').textContent = coLevel.toFixed(0) + ' ppm';
        }

        // L293D Motor Control Simulation
        function updateMotorControlStatus() {
            const motorStatus = document.getElementById('motor-status');
            if (speed === 0) {
                motorStatus.textContent = 'STOPPED';
                motorStatus.style.color = '#e74c3c';
            } else if (speed < 40) {
                motorStatus.textContent = 'LOW SPEED';
                motorStatus.style.color = '#f39c12';
            } else if (speed < 80) {
                motorStatus.textContent = 'CRUISING';
                motorStatus.style.color = '#27ae60';
            } else {
                motorStatus.textContent = 'HIGH SPEED';
                motorStatus.style.color = '#e74c3c';
            }
        }

        // GSM Emergency Alert System
        function triggerGSMEmergencyAlert(location) {
            console.log('Sending GSM emergency alert...');
            
            // Simulate GSM transmission
            reportAlertToDatabase('emergency', `GSM alert sent to authorities. Location: ${location.toFixed(1)}%`);
            
            // Update LCD display
            updateLCDDisplay('GSM ALERT SENT', 'AUTHORITIES NOTIFIED');
            
            // Play voice confirmation
            playVoiceAlert('gsm_alert');
            
            showNotification('GSM ALERT SENT', 'Emergency services notified via GSM', 'info');
        }

        function testGSMAlert() {
            triggerGSMEmergencyAlert(50);
        }

        // SOS Emergency Function
        function triggerSOSEmergency() {
            console.log('SOS Emergency triggered');
            
            const userCar = document.getElementById('user-car');
            const userPosition = parseFloat(userCar.style.left) || 20;
            
            // Create emergency marker
            const emergencyId = 'sos-' + Date.now();
            const emergencyMarker = document.createElement('div');
            emergencyMarker.className = 'accident-marker';
            emergencyMarker.style.background = '#ff0000';
            emergencyMarker.id = emergencyId;
            emergencyMarker.style.top = '50%';
            emergencyMarker.style.left = userPosition + '%';
            emergencyMarker.innerHTML = '<i class="fas fa-bell"></i>';
            
            document.getElementById('accident-markers').appendChild(emergencyMarker);
            
            // Report to database
            reportAlertToDatabase('emergency', `SOS emergency triggered at position ${userPosition.toFixed(1)}%`);
            
            // Send GSM alert
            triggerGSMEmergencyAlert(userPosition);
            
            // Flash the user car
            const userCarElement = document.getElementById('user-car');
            let flashCount = 0;
            const flashInterval = setInterval(() => {
                userCarElement.style.background = flashCount % 2 === 0 ? '#ff0000' : '#3498db';
                flashCount++;
                if (flashCount > 6) {
                    clearInterval(flashInterval);
                    userCarElement.style.background = '#3498db';
                }
            }, 500);
            
            showNotification('SOS EMERGENCY!', 'Emergency services alerted with your location', 'critical');
        }

        // Toggle Auto Accident Detection
        function toggleAutoAccidentDetection() {
            autoAccidentDetection = !autoAccidentDetection;
            const btn = document.getElementById('auto-accident-detection');
            
            if (autoAccidentDetection) {
                btn.innerHTML = '<i class="fas fa-car-crash"></i> AUTO DETECTION: ON';
                btn.style.background = '#27ae60';
                showNotification('Auto Detection Enabled', 'MEMS accelerometer monitoring active', 'success');
            } else {
                btn.innerHTML = '<i class="fas fa-car-crash"></i> AUTO DETECTION: OFF';
                btn.style.background = '#e74c3c';
                showNotification('Auto Detection Disabled', 'Manual accident reporting only', 'warning');
            }
        }

        // Virtual LCD Display
        function updateLCDDisplay(line1, line2) {
            document.getElementById('lcd-line1').textContent = line1;
            document.getElementById('lcd-line2').textContent = line2;
        }

        // Sensor Data Updates
        function updateSensorData() {
            // Update temperature randomly
            const temp = 25 + Math.random() * 10;
            document.getElementById('temp-value').textContent = temp.toFixed(1) + '°C';
            
            // Update battery voltage
            const voltage = 12.0 + Math.random() * 1.5;
            document.getElementById('battery-value').textContent = voltage.toFixed(1) + 'V';
            
            // Update ultrasonic distance when no emergency vehicle
            if (!emergencyVehicleActive) {
                const distance = 1.5 + Math.random() * 3;
                document.getElementById('ultrasonic-value').textContent = distance.toFixed(1) + 'm';
            }
            
            // Save sensor data to database
            if (phpVehicleId && isDriving) {
                saveSensorDataToDatabase();
            }
        }

        // ==================== EXISTING FUNCTIONS (UPDATED) ====================

        // Voice Alert Functions
        function playVoiceAlert(type, customMessage = null) {
            if (!voiceEnabled) return;
            
            const synth = window.speechSynthesis;
            
            // Cancel any ongoing speech
            if (synth.speaking) {
                synth.cancel();
            }
            
            // Get the message
            const message = customMessage || (voiceAlerts[type] ? voiceAlerts[type][currentLanguage] : null);
            
            if (!message) {
                console.log('No message found for alert type:', type);
                return;
            }
            
            // Create speech utterance
            const utterance = new SpeechSynthesisUtterance(message);
            
            // Configure voice settings
            utterance.volume = 0.8;
            utterance.rate = 0.9;
            utterance.pitch = 1.0;
            
            // Try to use a local accent voice if available
            const voices = synth.getVoices();
            const preferredVoices = voices.filter(voice => 
                voice.lang.includes('en-') || voice.lang.includes('sw-') || voice.lang.includes('af-')
            );
            
            if (preferredVoices.length > 0) {
                utterance.voice = preferredVoices[0];
            }
            
            // Speak the message
            synth.speak(utterance);
            
            // Visual feedback for voice activity
            showVoiceIndicator();
            
            console.log('Voice alert played:', message);
        }

        function showVoiceIndicator() {
            const indicator = document.getElementById('voice-indicator');
            if (indicator) {
                indicator.style.display = 'block';
                setTimeout(() => {
                    indicator.style.display = 'none';
                }, 2000);
            }
        }

        function toggleVoiceAlerts() {
            voiceEnabled = !voiceEnabled;
            const btn = document.getElementById('toggle-voice');
            if (btn) {
                btn.innerHTML = voiceEnabled ? 
                    '<i class="fas fa-volume-up"></i> Voice On' : 
                    '<i class="fas fa-volume-mute"></i> Voice Off';
                btn.className = voiceEnabled ? 'voice-btn active' : 'voice-btn';
            }
            
            showNotification(
                voiceEnabled ? 'Voice Alerts Enabled' : 'Voice Alerts Disabled',
                voiceEnabled ? 'You will hear voice warnings' : 'Voice alerts are muted',
                voiceEnabled ? 'success' : 'warning'
            );
            
            if (voiceEnabled) {
                playVoiceAlert('test');
            }
        }

        function changeLanguage(lang) {
            currentLanguage = lang;
            showNotification('Language Changed', `Voice alerts now in ${lang.toUpperCase()}`, 'info');
            playVoiceAlert('test');
        }

        function testVoiceAlert() {
            playVoiceAlert('test');
            showNotification('Voice Test', 'Testing voice alert system', 'info');
        }

        // Simulation Functions
        function reportAccident() {
            console.log('Report accident button clicked');
            
            // Create accident marker
            const accidentId = 'accident-' + Date.now();
            const accidentLocation = 30 + Math.random() * 40; // Random position between 30% and 70%
            
            const accidentMarker = document.createElement('div');
            accidentMarker.className = 'accident-marker';
            accidentMarker.id = accidentId;
            accidentMarker.style.top = '50%';
            accidentMarker.style.left = accidentLocation + '%';
            accidentMarker.innerHTML = '<i class="fas fa-car-crash"></i>';
            
            document.getElementById('accident-markers').appendChild(accidentMarker);
            
            // Add to accidents array
            accidents.push({id: accidentId, location: accidentLocation});
            
            // Report to database
            reportAlertToDatabase('safety', `Accident reported at simulation position ${accidentLocation.toFixed(1)}%`);
            
            // Play voice alert
            playVoiceAlert('accident');
            
            // Show notification
            showNotification('Accident Reported!', 'Accident marker added to map', 'critical');
            
            console.log('Accident reported at location: ' + accidentLocation);
        }

        function clearAccidents() {
            console.log('Clear accidents button clicked');
            
            // Remove all accident markers
            const accidentMarkers = document.getElementById('accident-markers');
            accidentMarkers.innerHTML = '';
            
            // Clear accidents array
            accidents = [];
            
            // Show notification
            showNotification('Accidents Cleared!', 'All accident markers removed', 'success');
        }

        function clearAccidentVehicles() {
            console.log('Clear accident vehicles button clicked');
            // This would remove vehicles involved in accidents
            showNotification('Vehicles Cleared!', 'Accident vehicles removed', 'success');
        }

        function simulateTrafficJam() {
            console.log('Simulate traffic jam button clicked');
            
            // Reduce speed to simulate traffic
            if (speed > 30) {
                speed = 30;
                updateSpeedDisplay();
                updateMotorControlStatus();
            }
            
            // Report traffic to database
            reportAlertToDatabase('traffic', 'Heavy traffic jam simulated in driving simulation');
            
            // Play voice alert
            playVoiceAlert('traffic');
            
            showNotification('Traffic Jam!', 'Speed reduced to 30 km/h', 'warning');
        }

        // Enhanced driving simulation start
        function startDriveSimulation() {
            console.log('Start enhanced drive simulation button clicked');
            
            const btn = document.getElementById('start-drive');
            
            if (isDriving) {
                // Stop driving
                clearInterval(simulationInterval);
                isDriving = false;
                btn.innerHTML = '<i class="fas fa-play"></i> Start Driving Simulation';
                btn.classList.remove('success');
                speed = 0;
                updateSpeedDisplay();
                updateMotorControlStatus();
                updateLCDDisplay('SYSTEM STANDBY', 'READY FOR DRIVING');
                showNotification('Simulation Stopped', 'AI systems in standby mode', 'warning');
            } else {
                // Start driving
                isDriving = true;
                btn.innerHTML = '<i class="fas fa-pause"></i> Stop Simulation';
                btn.classList.add('success');
                speed = 60;
                updateSpeedDisplay();
                updateMotorControlStatus();
                updateLCDDisplay('AI DRIVING MODE', `SPEED: ${speed} km/h | SCORE: ${drivingScore}`);
                
                // Start enhanced simulation loop
                simulationInterval = setInterval(() => {
                    moveVehicles();
                    
                    // Enhanced random events with AI
                    if (Math.random() < 0.03) {
                        simulateEnhancedRandomEvent();
                    }
                }, 1000);
                
                showNotification('AI SIMULATION STARTED', 'All advanced systems active', 'success');
            }
        }

        function simulateEnhancedRandomEvent() {
            const events = [
                {type: 'weather', message: 'Weather pattern changing - AI adjusting route'},
                {type: 'traffic', message: 'AI detected faster alternative route'},
                {type: 'safety', message: 'AI safety systems calibration complete'},
                {type: 'vehicle', message: 'Predictive maintenance alert generated'},
                {type: 'environment', message: 'Eco-driving mode optimized by AI'}
            ];
            
            const event = events[Math.floor(Math.random() * events.length)];
            reportAlertToDatabase(event.type, event.message + ' (AI enhanced event)');
            
            // Add to alerts container
            addAlertToContainer(event.type, event.message);
        }

        function simulateFatigue() {
            console.log('Simulate fatigue button clicked');
            
            // Report fatigue to database
            reportAlertToDatabase('fatigue', 'Driver fatigue detected in simulation');
            
            // Play voice alert
            playVoiceAlert('fatigue');
            
            showNotification('Fatigue Alert!', 'Driver fatigue simulation activated', 'warning');
        }

        function saveCurrentPosition() {
            console.log('Save position button clicked');
            
            if (phpVehicleId) {
                const userCar = document.getElementById('user-car');
                const userPosition = parseFloat(userCar.style.left) || 20;
                
                const simToGpsRatio = 0.01;
                const newLat = phpCurrentPosition.lat + (userPosition - 50) * simToGpsRatio;
                const newLng = phpCurrentPosition.lng + (userPosition - 50) * simToGpsRatio;
                
                savePositionToDatabase(newLat, newLng, speed);
                
                showNotification('Position Saved!', 'Current location saved to database', 'success');
            } else {
                showNotification('Error', 'No vehicle assigned to save position', 'critical');
            }
        }

        // Helper Functions
        function moveVehicles() {
            if (!isDriving) return;
            
            // Move user car
            const userCar = document.getElementById('user-car');
            let userPosition = parseFloat(userCar.style.left) || 20;
            userPosition = (userPosition + (speed / 100)) % 100;
            userCar.style.left = userPosition + '%';
            
            // Enhanced LCD with AI data
            updateLCDDisplay('AI DRIVING MODE', `POS:${userPosition.toFixed(0)}% SPD:${speed} SCORE:${Math.round(drivingScore)}`);
            
            // Move other cars with AI-like behavior
            for (let i = 1; i <= 2; i++) {
                const car = document.getElementById('other-car' + i);
                let position = parseFloat(car.style.left) || 30;
                // AI-like movement patterns
                const aiSpeed = 0.2 + (Math.random() * 0.4);
                position = (position + aiSpeed) % 100;
                car.style.left = position + '%';
            }
            
            // Move emergency vehicle if active
            if (emergencyVehicleActive) {
                const emergencyCar = document.getElementById('emergency-car');
                let position = parseFloat(emergencyCar.style.left) || 80;
                position = (position - 0.5) % 100;
                if (position < 0) position = 100;
                emergencyCar.style.left = position + '%';
            }
        }

        function simulateRandomEvent() {
            const events = [
                {type: 'weather', message: 'Rain starting - visibility reduced'},
                {type: 'road', message: 'Road construction ahead - reduce speed'},
                {type: 'vehicle', message: 'Vehicle maintenance reminder'},
                {type: 'safety', message: 'Safety check recommended'}
            ];
            
            const event = events[Math.floor(Math.random() * events.length)];
            reportAlertToDatabase(event.type, event.message + ' (simulation event)');
            
            // Add to alerts container
            addAlertToContainer(event.type, event.message);
        }

        function updateSpeedDisplay() {
            document.getElementById('speed-value').textContent = speed;
            updateMotorControlStatus();
        }

        function showNotification(title, message, type = 'warning') {
            const notification = document.getElementById('main-notification');
            notification.querySelector('h3').textContent = title;
            notification.querySelector('p').textContent = message;
            notification.className = `notification ${type} show`;
            
            setTimeout(() => {
                notification.classList.remove('show');
            }, 5000);
        }

        function addAlertToContainer(type, message) {
            const container = document.getElementById('alerts-container');
            const alert = document.createElement('div');
            alert.className = `alert-item ${type === 'speed' || type === 'safety' ? 'critical' : ''}`;
            alert.innerHTML = `
                <div style="width: 40px; height: 40px; border-radius: 50%; background: ${type === 'speed' || type === 'safety' ? '#e74c3c' : '#f39c12'}; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <div>
                    <h4>${type.charAt(0).toUpperCase() + type.slice(1)} Alert</h4>
                    <p>${message}</p>
                    <small>Just now</small>
                </div>
            `;
            
            container.insertBefore(alert, container.firstChild);
        }

        // API Functions
        function savePositionToDatabase(lat, lng, speed) {
            if (!phpVehicleId) return;
            
            fetch('api/update_position.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    vehicle_id: phpVehicleId,
                    lat: lat,
                    lng: lng,
                    speed: speed
                })
            })
            .then(response => response.json())
            .then(data => {
                console.log('Position saved:', data);
            })
            .catch(error => {
                console.error('Error saving position:', error);
            });
        }

        function saveSensorDataToDatabase() {
            if (!phpVehicleId) return;
            
            const sensorData = [
                { type: 'temperature', value: parseFloat(document.getElementById('temp-value').textContent), unit: '°C' },
                { type: 'co_level', value: coLevel, unit: 'ppm' },
                { type: 'battery', value: parseFloat(document.getElementById('battery-value').textContent), unit: 'V' },
                { type: 'acceleration', value: parseFloat(document.getElementById('accel-value').textContent), unit: 'g' }
            ];
            
            sensorData.forEach(sensor => {
                fetch('api/update_sensor_data.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        vehicle_id: phpVehicleId,
                        sensor_type: sensor.type,
                        value: sensor.value,
                        unit: sensor.unit
                    })
                })
                .catch(error => console.error('Error saving sensor data:', error));
            });
        }

        function reportAlertToDatabase(type, description) {
            if (!phpVehicleId) {
                console.log('No vehicle ID available');
                return;
            }
            
            fetch('api/report_alert.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    vehicle_id: phpVehicleId,
                    type: type,
                    description: description
                })
            })
            .then(response => response.json())
            .then(data => {
                console.log('Alert reported to database:', data);
            })
            .catch(error => {
                console.error('Error reporting alert:', error);
            });
        }

        // Initialize when page loads
        window.onload = initSimulation;
        console.log('Enhanced AI driving simulation loaded');
    </script>
</body>
</html>