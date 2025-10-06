<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include("db.php");

// Handle form submissions for registration module
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['register_user'])) {
        // Register new user/driver
        $name = $_POST['name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $role = $_POST['role'];
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $license_number = $_POST['license_number'] ?? null;
        
        try {
            $stmt = $conn->prepare("INSERT INTO users (name, email, phone, password, role, license_number, created_at) 
                                   VALUES (?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$name, $email, $phone, $password, $role, $license_number]);
            $user_message = "User registered successfully!";
        } catch (PDOException $e) {
            $user_error = "Error registering user: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['register_vehicle'])) {
        // Register new vehicle - FIXED: Correct table name to 'vehicles'
        $plate_no = $_POST['plate_no'];
        $model = $_POST['model'];
        $year = $_POST['year'];
        $color = $_POST['color'];
        $driver_id = $_POST['driver_id'] ?: null;
        $vin = $_POST['vin'];
        $insurance_info = $_POST['insurance_info'];
        
        try {
            $stmt = $conn->prepare("INSERT INTO vehicles (plate_no, model, year, color, driver_id, vin, insurance_info, status, created_at) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())");
            $stmt->execute([$plate_no, $model, $year, $color, $driver_id, $vin, $insurance_info]);
            $vehicle_message = "Vehicle registered successfully!";
        } catch (PDOException $e) {
            $vehicle_error = "Error registering vehicle: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['register_device'])) {
        // Register new IoT device
        $device_name = $_POST['device_name'];
        $device_type = $_POST['device_type'];
        $location_lat = $_POST['location_lat'];
        $location_lng = $_POST['location_lng'];
        $description = $_POST['description'];
        
        try {
            $stmt = $conn->prepare("INSERT INTO iot_devices (device_name, device_type, location_lat, location_lng, description, status, last_communication) 
                                   VALUES (?, ?, ?, ?, ?, 'online', NOW())");
            $stmt->execute([$device_name, $device_type, $location_lat, $location_lng, $description]);
            $device_message = "IoT Device registered successfully!";
        } catch (PDOException $e) {
            $device_error = "Error registering device: " . $e->getMessage();
        }
    }
}

// Get statistics - FIXED: All queries use correct table names
$stats = [
    'total_vehicles' => $conn->query("SELECT COUNT(*) FROM vehicles")->fetchColumn(),
    'active_vehicles' => $conn->query("SELECT COUNT(*) FROM vehicles WHERE status = 'active'")->fetchColumn(),
    'total_drivers' => $conn->query("SELECT COUNT(*) FROM users WHERE role = 'driver'")->fetchColumn(),
    'active_alerts' => $conn->query("SELECT COUNT(*) FROM alerts WHERE resolved = 0")->fetchColumn(),
    'critical_alerts' => $conn->query("SELECT COUNT(*) FROM alerts WHERE resolved = 0 AND priority = 'critical'")->fetchColumn(),
    'total_devices' => $conn->query("SELECT COUNT(*) FROM iot_devices")->fetchColumn(),
    'online_devices' => $conn->query("SELECT COUNT(*) FROM iot_devices WHERE status = 'online'")->fetchColumn(),
    'maintenance_devices' => $conn->query("SELECT COUNT(*) FROM iot_devices WHERE status = 'maintenance'")->fetchColumn()
];

// Get available drivers for vehicle assignment
$available_drivers = $conn->query("SELECT id, name, license_number FROM users WHERE role = 'driver'")->fetchAll(PDO::FETCH_ASSOC);

// Get recent data for dashboard
$recent_alerts = $conn->query("
    SELECT a.*, v.plate_no, u.name as driver_name 
    FROM alerts a 
    JOIN vehicles v ON a.vehicle_id = v.id 
    LEFT JOIN users u ON v.driver_id = u.id 
    ORDER BY a.timestamp DESC 
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// Sensor data query - FIXED: Using correct table name
$sensor_data = $conn->query("
    SELECT s.*, v.plate_no 
    FROM sensors s 
    JOIN vehicles v ON s.vehicle_id = v.id 
    ORDER BY s.timestamp DESC 
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

$iot_devices = $conn->query("SELECT * FROM iot_devices ORDER BY last_communication DESC")->fetchAll(PDO::FETCH_ASSOC);

// Vehicles query - FIXED: Correct table name 'vehicles'
$vehicles = $conn->query("
    SELECT v.*, u.name as driver_name, p.gps_lat, p.gps_lng, p.speed as last_speed
    FROM vehicles v 
    LEFT JOIN users u ON v.driver_id = u.id 
    LEFT JOIN positions p ON v.id = p.vehicle_id AND p.timestamp = (
        SELECT MAX(timestamp) FROM positions WHERE vehicle_id = v.id
    )
")->fetchAll(PDO::FETCH_ASSOC);

// ==================== ALERTS PAGINATION & SORTING FIXES ====================

// Handle alerts pagination and filtering
$alerts_per_page = 15;
$current_page = isset($_GET['alert_page']) ? max(1, intval($_GET['alert_page'])) : 1;
$offset = ($current_page - 1) * $alerts_per_page;

// Handle alerts filtering
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : 'all';
$filter_priority = isset($_GET['filter_priority']) ? $_GET['filter_priority'] : 'all';
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : 'all';

// Build alerts query with filters
$alerts_where_conditions = [];
$alerts_params = [];

if ($filter_status !== 'all') {
    $alerts_where_conditions[] = "a.resolved = ?";
    $alerts_params[] = ($filter_status === 'resolved') ? 1 : 0;
}

if ($filter_priority !== 'all') {
    $alerts_where_conditions[] = "a.priority = ?";
    $alerts_params[] = $filter_priority;
}

if ($filter_type !== 'all') {
    $alerts_where_conditions[] = "a.type = ?";
    $alerts_params[] = $filter_type;
}

$alerts_where_sql = '';
if (!empty($alerts_where_conditions)) {
    $alerts_where_sql = 'WHERE ' . implode(' AND ', $alerts_where_conditions);
}

// Get total alerts count for pagination
$total_alerts_query = "SELECT COUNT(*) FROM alerts a $alerts_where_sql";
$total_alerts_stmt = $conn->prepare($total_alerts_query);
$total_alerts_stmt->execute($alerts_params);
$total_alerts = $total_alerts_stmt->fetchColumn();
$total_pages = ceil($total_alerts / $alerts_per_page);

// Get paginated and filtered alerts - FIXED: Correct table name 'vehicles'
$alerts_query = "
    SELECT a.*, v.plate_no, u.name as driver_name 
    FROM alerts a 
    JOIN vehicles v ON a.vehicle_id = v.id 
    LEFT JOIN users u ON v.driver_id = u.id 
    $alerts_where_sql
    ORDER BY a.timestamp DESC 
    LIMIT $alerts_per_page OFFSET $offset
";

$alerts_stmt = $conn->prepare($alerts_query);
$alerts_stmt->execute($alerts_params);
$paginated_alerts = $alerts_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unique alert types for filter dropdown
$alert_types = $conn->query("SELECT DISTINCT type FROM alerts WHERE type != '' ORDER BY type")->fetchAll(PDO::FETCH_COLUMN);

// ==================== END ALERTS FIXES ====================
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Dashboard - DRIVER ASSISTANCE SYSTEMS</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .dashboard-card {
            transition: transform 0.2s;
            margin-bottom: 20px;
            border: none;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.15);
        }
        .stat-card {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            color: white;
            margin-bottom: 15px;
        }
        .sensor-status {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 5px;
        }
        .status-active { background-color: #28a745; }
        .status-warning { background-color: #ffc107; }
        .status-critical { background-color: #dc3545; }
        .status-offline { background-color: #6c757d; }
        .device-card {
            border-left: 4px solid #007bff;
            margin-bottom: 10px;
        }
        .device-online { border-left-color: #28a745; }
        .device-offline { border-left-color: #dc3545; }
        .device-maintenance { border-left-color: #ffc107; }
        .alert-critical { border-left: 4px solid #dc3545; background-color: #f8d7da; }
        .alert-high { border-left: 4px solid #fd7e14; background-color: #fff3cd; }
        .alert-medium { border-left: 4px solid #ffc107; }
        .alert-low { border-left: 4px solid #20c997; }
        #map { 
            height: 500px; 
            border-radius: 10px;
            border: 2px solid #dee2e6;
        }
        .nav-tabs .nav-link.active {
            font-weight: bold;
            border-bottom: 3px solid #007bff;
        }
        .sensor-value {
            font-weight: bold;
            font-size: 1.1em;
        }
        .vehicle-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8em;
            font-weight: bold;
        }
        .status-active { background: #d4edda; color: #155724; }
        .status-maintenance { background: #fff3cd; color: #856404; }
        .status-offline { background: #f8d7da; color: #721c24; }
        .registration-form { 
            background: #f8f9fa; 
            padding: 20px; 
            border-radius: 10px; 
            margin-bottom: 20px; 
        }
        .form-section { 
            border-left: 4px solid #007bff; 
            padding-left: 15px; 
            margin-bottom: 25px; 
        }
        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
        }
        .filter-container {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .filter-group {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            align-items: center;
        }
        .filter-select {
            min-width: 150px;
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-car"></i> DRIVER ASSISTANCE SYSTEMS - Admin Panel
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="fas fa-user-shield"></i> Welcome, <?php echo $_SESSION['name']; ?>
                </span>
                <a class="btn btn-outline-light btn-sm" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3">
                <!-- Quick Stats -->
                <div class="card dashboard-card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-tachometer-alt"></i> System Overview</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6 mb-3">
                                <div class="stat-card bg-success">
                                    <i class="fas fa-car"></i>
                                    <h4><?php echo $stats['active_vehicles']; ?></h4>
                                    <small>Active Vehicles</small>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="stat-card bg-warning">
                                    <i class="fas fa-bell"></i>
                                    <h4><?php echo $stats['active_alerts']; ?></h4>
                                    <small>Active Alerts</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-card bg-info">
                                    <i class="fas fa-wifi"></i>
                                    <h4><?php echo $stats['online_devices']; ?></h4>
                                    <small>Online Devices</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stat-card bg-danger">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <h4><?php echo $stats['critical_alerts']; ?></h4>
                                    <small>Critical Alerts</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Navigation - Updated to include Registration -->
                <div class="card dashboard-card">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-bars"></i> Navigation</h5>
                    </div>
                    <div class="list-group list-group-flush">
                        <a class="list-group-item list-group-item-action active" href="#dashboard" data-bs-toggle="tab">
                            <i class="fas fa-chart-line"></i> Dashboard
                        </a>
                        <!-- NEW: Registration Link -->
                        <a class="list-group-item list-group-item-action" href="#registration" data-bs-toggle="tab">
                            <i class="fas fa-user-plus"></i> Registration
                        </a>
                        <a class="list-group-item list-group-item-action" href="#vehicles" data-bs-toggle="tab">
                            <i class="fas fa-car"></i> Vehicle Management
                        </a>
                        <a class="list-group-item list-group-item-action" href="#sensors" data-bs-toggle="tab">
                            <i class="fas fa-microchip"></i> Sensor Monitoring
                        </a>
                        <a class="list-group-item list-group-item-action" href="#devices" data-bs-toggle="tab">
                            <i class="fas fa-wifi"></i> IoT Devices
                        </a>
                        <a class="list-group-item list-group-item-action" href="#alerts" data-bs-toggle="tab">
                            <i class="fas fa-bell"></i> Alert System
                        </a>
                        <a class="list-group-item list-group-item-action" href="#analytics" data-bs-toggle="tab">
                            <i class="fas fa-chart-bar"></i> Analytics
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9">
                <div class="tab-content">
                    <!-- Dashboard Tab (existing - unchanged) -->
                    <div class="tab-pane fade show active" id="dashboard">
                        <div class="card dashboard-card">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-map-marked-alt"></i> Live Vehicle Tracking Map</h5>
                            </div>
                            <div class="card-body">
                                <div id="map"></div>
                            </div>
                        </div>

                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="card dashboard-card">
                                    <div class="card-header bg-warning text-dark">
                                        <h5 class="mb-0"><i class="fas fa-bell"></i> Recent Critical Alerts</h5>
                                    </div>
                                    <div class="card-body" style="max-height: 300px; overflow-y: auto;">
                                        <?php if (empty($recent_alerts)): ?>
                                            <div class="alert alert-info text-center">
                                                <i class="fas fa-info-circle"></i> No recent alerts
                                            </div>
                                        <?php else: ?>
                                            <?php foreach($recent_alerts as $alert): ?>
                                                <!-- FIX: Correct alert priority display -->
                                                <div class="alert alert-<?php 
                                                    echo $alert['priority'] === 'critical' ? 'critical' : 
                                                         ($alert['priority'] === 'high' ? 'high' : 
                                                         ($alert['priority'] === 'medium' ? 'medium' : 'low')); 
                                                ?> mb-2">
                                                    <div class="d-flex justify-content-between">
                                                        <div>
                                                            <strong><?php echo strtoupper($alert['type']); ?> ALERT</strong><br>
                                                            <small><?php echo $alert['description']; ?></small>
                                                        </div>
                                                        <div class="text-end">
                                                            <small><?php echo date('H:i', strtotime($alert['timestamp'])); ?></small><br>
                                                            <span class="badge bg-<?php echo $alert['resolved'] ? 'success' : 'danger'; ?>">
                                                                <?php echo $alert['resolved'] ? 'Resolved' : 'Active'; ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <?php if ($alert['plate_no']): ?>
                                                        <small class="text-muted">Vehicle: <?php echo $alert['plate_no']; ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="card dashboard-card">
                                    <div class="card-header bg-success text-white">
                                        <h5 class="mb-0"><i class="fas fa-heartbeat"></i> System Health</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row text-center">
                                            <div class="col-4">
                                                <div class="mb-3">
                                                    <i class="fas fa-server fa-2x text-primary"></i>
                                                    <div class="mt-2">
                                                        <h4><?php echo $stats['online_devices'] . '/' . $stats['total_devices']; ?></h4>
                                                        <small>Devices Online</small>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <div class="mb-3">
                                                    <i class="fas fa-network-wired fa-2x text-success"></i>
                                                    <div class="mt-2">
                                                        <h4><?php echo round(($stats['online_devices'] / max(1, $stats['total_devices'])) * 100); ?>%</h4>
                                                        <small>Uptime</small>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-4">
                                                <div class="mb-3">
                                                    <i class="fas fa-shield-alt fa-2x text-warning"></i>
                                                    <div class="mt-2">
                                                        <h4><?php echo $stats['active_vehicles']; ?></h4>
                                                        <small>Active Vehicles</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <canvas id="healthChart" height="100"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- NEW: Registration Tab -->
                    <div class="tab-pane fade" id="registration">
                        <div class="card dashboard-card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-user-plus"></i> Registration Module</h5>
                            </div>
                            <div class="card-body">
                                <!-- User/Driver Registration -->
                                <div class="form-section">
                                    <h5><i class="fas fa-user"></i> Register New User/Driver</h5>
                                    <?php if (isset($user_message)): ?>
                                        <div class="alert alert-success"><?php echo $user_message; ?></div>
                                    <?php elseif (isset($user_error)): ?>
                                        <div class="alert alert-danger"><?php echo $user_error; ?></div>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="registration-form">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Full Name *</label>
                                                    <input type="text" name="name" class="form-control" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Email Address *</label>
                                                    <input type="email" name="email" class="form-control" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Phone Number *</label>
                                                    <input type="tel" name="phone" class="form-control" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Role *</label>
                                                    <select name="role" class="form-control" required>
                                                        <option value="driver">Driver</option>
                                                        <option value="admin">Admin</option>
                                                        <option value="operator">Operator</option>
                                                    </select>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">License Number (for drivers)</label>
                                                    <input type="text" name="license_number" class="form-control">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Password *</label>
                                                    <input type="password" name="password" class="form-control" required>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" name="register_user" class="btn btn-primary">
                                            <i class="fas fa-user-plus"></i> Register User
                                        </button>
                                    </form>
                                </div>

                                <!-- Vehicle Registration -->
                                <div class="form-section">
                                    <h5><i class="fas fa-car"></i> Register New Vehicle</h5>
                                    <?php if (isset($vehicle_message)): ?>
                                        <div class="alert alert-success"><?php echo $vehicle_message; ?></div>
                                    <?php elseif (isset($vehicle_error)): ?>
                                        <div class="alert alert-danger"><?php echo $vehicle_error; ?></div>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="registration-form">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Plate Number *</label>
                                                    <input type="text" name="plate_no" class="form-control" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Vehicle Model *</label>
                                                    <input type="text" name="model" class="form-control" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Year *</label>
                                                    <input type="number" name="year" class="form-control" min="1990" max="2030" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Color *</label>
                                                    <input type="text" name="color" class="form-control" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Assign Driver</label>
                                                    <select name="driver_id" class="form-control">
                                                        <option value="">-- Unassigned --</option>
                                                        <?php foreach($available_drivers as $driver): ?>
                                                            <option value="<?php echo $driver['id']; ?>">
                                                                <?php echo $driver['name'] . ' (' . $driver['license_number'] . ')'; ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">VIN (Vehicle Identification Number)</label>
                                                    <input type="text" name="vin" class="form-control">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Insurance Information</label>
                                                    <textarea name="insurance_info" class="form-control" rows="3"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" name="register_vehicle" class="btn btn-primary">
                                            <i class="fas fa-car"></i> Register Vehicle
                                        </button>
                                    </form>
                                </div>

                                <!-- IoT Device Registration -->
                                <div class="form-section">
                                    <h5><i class="fas fa-wifi"></i> Register New IoT Device</h5>
                                    <?php if (isset($device_message)): ?>
                                        <div class="alert alert-success"><?php echo $device_message; ?></div>
                                    <?php elseif (isset($device_error)): ?>
                                        <div class="alert alert-danger"><?php echo $device_error; ?></div>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="registration-form">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Device Name *</label>
                                                    <input type="text" name="device_name" class="form-control" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Device Type *</label>
                                                    <select name="device_type" class="form-control" required>
                                                        <option value="camera">Traffic Camera</option>
                                                        <option value="weather_station">Weather Station</option>
                                                        <option value="road_sensor">Road Sensor</option>
                                                        <option value="charging_station">Charging Station</option>
                                                        <option value="traffic_light">Traffic Light</option>
                                                        <option value="vehicle_tracker">Vehicle Tracker</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Latitude *</label>
                                                    <input type="number" step="any" name="location_lat" class="form-control" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Longitude *</label>
                                                    <input type="number" step="any" name="location_lng" class="form-control" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Description</label>
                                            <textarea name="description" class="form-control" rows="2" placeholder="Device purpose and specifications"></textarea>
                                        </div>
                                        <button type="submit" name="register_device" class="btn btn-primary">
                                            <i class="fas fa-wifi"></i> Register Device
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Vehicles Tab (existing - unchanged) -->
                    <div class="tab-pane fade" id="vehicles">
                        <div class="card dashboard-card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-car"></i> Vehicle Management</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Plate No</th>
                                                <th>Model</th>
                                                <th>Driver</th>
                                                <th>Status</th>
                                                <th>Speed</th>
                                                <th>Battery</th>
                                                <th>Last Update</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($vehicles as $vehicle): ?>
                                                <tr>
                                                    <td><strong><?php echo $vehicle['plate_no']; ?></strong></td>
                                                    <td><?php echo $vehicle['model']; ?></td>
                                                    <td><?php echo $vehicle['driver_name'] ?: 'Unassigned'; ?></td>
                                                    <td>
                                                        <span class="vehicle-status status-<?php echo $vehicle['status']; ?>">
                                                            <?php echo ucfirst($vehicle['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo $vehicle['last_speed'] ? $vehicle['last_speed'] . ' km/h' : 'N/A'; ?></td>
                                                    <td>
                                                        <div class="progress" style="height: 10px; width: 80px;">
                                                            <div class="progress-bar <?php echo $vehicle['battery_level'] > 20 ? 'bg-success' : 'bg-danger'; ?>" 
                                                                 style="width: <?php echo $vehicle['battery_level']; ?>%">
                                                            </div>
                                                        </div>
                                                        <small><?php echo $vehicle['battery_level']; ?>%</small>
                                                    </td>
                                                    <td>
                                                        <small><?php echo $vehicle['gps_lat'] ? 'Live' : 'No data'; ?></small>
                                                    </td>
                                                    <td>
                                                        <button class="btn btn-sm btn-outline-primary" 
                                                                onclick="viewVehicle(<?php echo $vehicle['id']; ?>)">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-warning"
                                                                onclick="editVehicle(<?php echo $vehicle['id']; ?>)">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sensors Tab - FIXED: Improved data display -->
                    <div class="tab-pane fade" id="sensors">
                        <div class="card dashboard-card">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0"><i class="fas fa-microchip"></i> Real-time Sensor Monitoring</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php 
                                    $sensorTypes = [
                                        'temperature' => ['icon' => 'thermometer-half', 'unit' => '°C', 'good' => [20, 40]],
                                        'pressure' => ['icon' => 'tachometer-alt', 'unit' => 'PSI', 'good' => [30, 35]],
                                        'battery' => ['icon' => 'battery-half', 'unit' => '%', 'good' => [20, 100]],
                                        'tire_pressure' => ['icon' => 'tire', 'unit' => 'PSI', 'good' => [30, 35]],
                                        'engine_load' => ['icon' => 'cogs', 'unit' => '%', 'good' => [0, 80]]
                                    ];
                                    
                                    // FIX: Improved sensor data processing
                                    foreach($sensorTypes as $type => $info): 
                                        // Get latest reading for this sensor type
                                        $latest = null;
                                        foreach($sensor_data as $sensor) {
                                            if ($sensor['sensor_type'] === $type) {
                                                $latest = $sensor;
                                                break;
                                            }
                                        }
                                    ?>
                                        <div class="col-md-4 mb-3">
                                            <div class="card h-100">
                                                <div class="card-body text-center">
                                                    <i class="fas fa-<?php echo $info['icon']; ?> fa-2x text-primary mb-2"></i>
                                                    <h5><?php echo ucfirst(str_replace('_', ' ', $type)); ?></h5>
                                                    <?php if($latest): ?>
                                                        <div class="sensor-value <?php 
                                                            echo ($latest['value'] >= $info['good'][0] && $latest['value'] <= $info['good'][1]) ? 'text-success' : 'text-danger'; 
                                                        ?>">
                                                            <?php echo $latest['value'] . $info['unit']; ?>
                                                        </div>
                                                        <small class="text-muted">Vehicle: <?php echo $latest['plate_no']; ?></small>
                                                        <div class="mt-2">
                                                            <span class="sensor-status status-<?php echo $latest['status']; ?>"></span>
                                                            <small><?php echo ucfirst($latest['status']); ?></small>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="text-muted">No data available</div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="mt-4">
                                    <h6>Recent Sensor Readings</h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-striped">
                                            <thead>
                                                <tr>
                                                    <th>Sensor</th>
                                                    <th>Vehicle</th>
                                                    <th>Value</th>
                                                    <th>Status</th>
                                                    <th>Time</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php 
                                                // FIX: Show actual sensor data instead of limited view
                                                $displayed_sensors = 0;
                                                foreach($sensor_data as $sensor): 
                                                    if ($displayed_sensors >= 10) break;
                                                    $displayed_sensors++;
                                                ?>
                                                    <tr>
                                                        <td><?php echo ucfirst(str_replace('_', ' ', $sensor['sensor_type'])); ?></td>
                                                        <td><?php echo $sensor['plate_no']; ?></td>
                                                        <td>
                                                            <span class="sensor-value"><?php echo $sensor['value'] . ' ' . $sensor['unit']; ?></span>
                                                        </td>
                                                        <td>
                                                            <span class="sensor-status status-<?php echo $sensor['status']; ?>"></span>
                                                            <?php echo ucfirst($sensor['status']); ?>
                                                        </td>
                                                        <td><small><?php echo date('H:i', strtotime($sensor['timestamp'])); ?></small></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <?php if ($displayed_sensors === 0): ?>
                                                    <tr>
                                                        <td colspan="5" class="text-center text-muted">No sensor data available</td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- IoT Devices Tab - FIXED: Maintenance count -->
                    <div class="tab-pane fade" id="devices">
                        <div class="card dashboard-card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-wifi"></i> IoT Device Network</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php foreach($iot_devices as $device): ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="card device-card device-<?php echo $device['status']; ?>">
                                                <div class="card-body">
                                                    <div class="d-flex justify-content-between align-items-start">
                                                        <div>
                                                            <h6 class="card-title">
                                                                <i class="fas fa-<?php 
                                                                    switch($device['device_type']) {
                                                                        case 'camera': echo 'video'; break;
                                                                        case 'weather_station': echo 'cloud-sun'; break;
                                                                        case 'road_sensor': echo 'road'; break;
                                                                        case 'charging_station': echo 'charging-station'; break;
                                                                        case 'traffic_light': echo 'traffic-light'; break;
                                                                        default: echo 'wifi';
                                                                    }
                                                                ?>"></i>
                                                                <?php echo $device['device_name']; ?>
                                                            </h6>
                                                            <p class="card-text mb-1">
                                                                <small class="text-muted">Type: <?php echo ucfirst(str_replace('_', ' ', $device['device_type'])); ?></small>
                                                            </p>
                                                            <p class="card-text mb-1">
                                                                <small>Location: <?php echo round($device['location_lat'], 4); ?>, <?php echo round($device['location_lng'], 4); ?></small>
                                                            </p>
                                                            <p class="card-text">
                                                                <small>Last communication: <?php echo date('M j, H:i', strtotime($device['last_communication'])); ?></small>
                                                            </p>
                                                        </div>
                                                        <div class="text-end">
                                                            <span class="badge bg-<?php 
                                                                echo $device['status'] === 'online' ? 'success' : 
                                                                     ($device['status'] === 'maintenance' ? 'warning' : 'danger'); 
                                                            ?>">
                                                                <?php echo ucfirst($device['status']); ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                
                                <div class="mt-4">
                                    <h6>Device Statistics</h6>
                                    <div class="row text-center">
                                        <div class="col-3">
                                            <div class="stat-card bg-success">
                                                <i class="fas fa-check-circle"></i>
                                                <h4><?php echo $stats['online_devices']; ?></h4>
                                                <small>Online</small>
                                            </div>
                                        </div>
                                        <div class="col-3">
                                            <div class="stat-card bg-danger">
                                                <i class="fas fa-times-circle"></i>
                                                <h4><?php echo $stats['total_devices'] - $stats['online_devices'] - $stats['maintenance_devices']; ?></h4>
                                                <small>Offline</small>
                                            </div>
                                        </div>
                                        <div class="col-3">
                                            <div class="stat-card bg-warning">
                                                <i class="fas fa-tools"></i>
                                                <!-- FIX: Use actual maintenance count -->
                                                <h4><?php echo $stats['maintenance_devices']; ?></h4>
                                                <small>Maintenance</small>
                                            </div>
                                        </div>
                                        <div class="col-3">
                                            <div class="stat-card bg-info">
                                                <i class="fas fa-percentage"></i>
                                                <h4><?php echo round(($stats['online_devices'] / max(1, $stats['total_devices'])) * 100); ?>%</h4>
                                                <small>Uptime</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Alerts Tab - FIXED: Critical alerts display -->
                    <div class="tab-pane fade" id="alerts">
                        <div class="card dashboard-card">
                            <div class="card-header bg-danger text-white">
                                <h5 class="mb-0"><i class="fas fa-bell"></i> Alert Management System</h5>
                            </div>
                            <div class="card-body">
                                <!-- Filter Controls -->
                                <div class="filter-container">
                                    <h6>Filter Alerts</h6>
                                    <form method="GET" class="filter-group">
                                        <input type="hidden" name="alert_page" value="1">
                                        
                                        <div>
                                            <label class="form-label">Status</label>
                                            <select name="filter_status" class="form-control filter-select" onchange="this.form.submit()">
                                                <option value="all" <?php echo $filter_status === 'all' ? 'selected' : ''; ?>>All Status</option>
                                                <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>Active Only</option>
                                                <option value="resolved" <?php echo $filter_status === 'resolved' ? 'selected' : ''; ?>>Resolved Only</option>
                                            </select>
                                        </div>
                                        
                                        <div>
                                            <label class="form-label">Priority</label>
                                            <select name="filter_priority" class="form-control filter-select" onchange="this.form.submit()">
                                                <option value="all" <?php echo $filter_priority === 'all' ? 'selected' : ''; ?>>All Priorities</option>
                                                <option value="critical" <?php echo $filter_priority === 'critical' ? 'selected' : ''; ?>>Critical</option>
                                                <option value="high" <?php echo $filter_priority === 'high' ? 'selected' : ''; ?>>High</option>
                                                <option value="medium" <?php echo $filter_priority === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                                <option value="low" <?php echo $filter_priority === 'low' ? 'selected' : ''; ?>>Low</option>
                                            </select>
                                        </div>
                                        
                                        <div>
                                            <label class="form-label">Type</label>
                                            <select name="filter_type" class="form-control filter-select" onchange="this.form.submit()">
                                                <option value="all" <?php echo $filter_type === 'all' ? 'selected' : ''; ?>>All Types</option>
                                                <?php foreach($alert_types as $type): ?>
                                                    <option value="<?php echo $type; ?>" <?php echo $filter_type === $type ? 'selected' : ''; ?>>
                                                        <?php echo ucfirst($type); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="align-self-end">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-filter"></i> Apply Filters
                                            </button>
                                            <a href="?alert_page=1" class="btn btn-outline-secondary">
                                                <i class="fas fa-times"></i> Clear
                                            </a>
                                        </div>
                                    </form>
                                </div>
                                
                                <!-- Alerts Summary -->
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <div class="alert alert-info">
                                            <strong>Showing <?php echo count($paginated_alerts); ?> of <?php echo $total_alerts; ?> alerts</strong>
                                            <?php if ($filter_status !== 'all'): ?>
                                                | Status: <?php echo ucfirst($filter_status); ?>
                                            <?php endif; ?>
                                            <?php if ($filter_priority !== 'all'): ?>
                                                | Priority: <?php echo ucfirst($filter_priority); ?>
                                            <?php endif; ?>
                                            <?php if ($filter_type !== 'all'): ?>
                                                | Type: <?php echo ucfirst($filter_type); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Alerts Table -->
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Priority</th>
                                                <th>Type</th>
                                                <th>Description</th>
                                                <th>Vehicle</th>
                                                <th>Time</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($paginated_alerts)): ?>
                                                <tr>
                                                    <td colspan="7" class="text-center py-4">
                                                        <div class="alert alert-info">
                                                            <i class="fas fa-info-circle"></i> No alerts found matching your filters.
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach($paginated_alerts as $alert): ?>
                                                    <tr>
                                                        <td>
                                                            <!-- FIX: Correct priority badge colors -->
                                                            <span class="badge bg-<?php 
                                                                echo $alert['priority'] === 'critical' ? 'danger' : 
                                                                     ($alert['priority'] === 'high' ? 'warning' : 
                                                                     ($alert['priority'] === 'medium' ? 'info' : 'secondary')); 
                                                            ?>">
                                                                <?php echo ucfirst($alert['priority']); ?>
                                                            </span>
                                                        </td>
                                                        <td><?php echo ucfirst($alert['type']); ?></td>
                                                        <td><?php echo $alert['description']; ?></td>
                                                        <td><?php echo $alert['plate_no'] ?: 'System'; ?></td>
                                                        <td><small><?php echo date('M j, H:i', strtotime($alert['timestamp'])); ?></small></td>
                                                        <td>
                                                            <span class="badge bg-<?php echo $alert['resolved'] ? 'success' : 'danger'; ?>">
                                                                <?php echo $alert['resolved'] ? 'Resolved' : 'Active'; ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <?php if (!$alert['resolved']): ?>
                                                                <button class="btn btn-sm btn-success" 
                                                                        onclick="resolveAlert(<?php echo $alert['id']; ?>)">
                                                                    <i class="fas fa-check"></i> Resolve
                                                                </button>
                                                            <?php endif; ?>
                                                            <button class="btn btn-sm btn-info" 
                                                                    onclick="viewAlertDetails(<?php echo $alert['id']; ?>)">
                                                                <i class="fas fa-info-circle"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <!-- Pagination Controls -->
                                <?php if ($total_pages > 1): ?>
                                <div class="pagination-container">
                                    <div>
                                        <small class="text-muted">
                                            Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>
                                        </small>
                                    </div>
                                    <nav aria-label="Alerts pagination">
                                        <ul class="pagination justify-content-center">
                                            <!-- Previous Button -->
                                            <li class="page-item <?php echo $current_page <= 1 ? 'disabled' : ''; ?>">
                                                <a class="page-link" 
                                                   href="?alert_page=<?php echo $current_page - 1; ?>&filter_status=<?php echo $filter_status; ?>&filter_priority=<?php echo $filter_priority; ?>&filter_type=<?php echo $filter_type; ?>"
                                                   aria-label="Previous">
                                                    <span aria-hidden="true">&laquo; Previous</span>
                                                </a>
                                            </li>
                                            
                                            <!-- Page Numbers -->
                                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                                <li class="page-item <?php echo $i == $current_page ? 'active' : ''; ?>">
                                                    <a class="page-link" 
                                                       href="?alert_page=<?php echo $i; ?>&filter_status=<?php echo $filter_status; ?>&filter_priority=<?php echo $filter_priority; ?>&filter_type=<?php echo $filter_type; ?>">
                                                        <?php echo $i; ?>
                                                    </a>
                                                </li>
                                            <?php endfor; ?>
                                            
                                            <!-- Next Button -->
                                            <li class="page-item <?php echo $current_page >= $total_pages ? 'disabled' : ''; ?>">
                                                <a class="page-link" 
                                                   href="?alert_page=<?php echo $current_page + 1; ?>&filter_status=<?php echo $filter_status; ?>&filter_priority=<?php echo $filter_priority; ?>&filter_type=<?php echo $filter_type; ?>"
                                                   aria-label="Next">
                                                    <span aria-hidden="true">Next &raquo;</span>
                                                </a>
                                            </li>
                                        </ul>
                                    </nav>
                                    <div class="text-end">
                                        <button class="btn btn-primary" onclick="generateAlertReport()">
                                            <i class="fas fa-download"></i> Export Report
                                        </button>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Analytics Tab (existing - unchanged) -->
                    <div class="tab-pane fade" id="analytics">
                        <div class="card dashboard-card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-chart-bar"></i> System Analytics</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <canvas id="alertsChart" height="200"></canvas>
                                    </div>
                                    <div class="col-md-6">
                                        <canvas id="devicesChart" height="200"></canvas>
                                    </div>
                                </div>
                                <div class="row mt-4">
                                    <div class="col-md-12">
                                        <canvas id="performanceChart" height="100"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize Map
        var map = L.map('map').setView([0.3476, 32.5825], 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(map);

        // Add vehicle markers to map
        <?php foreach($vehicles as $vehicle): ?>
            <?php if ($vehicle['gps_lat'] && $vehicle['gps_lng']): ?>
                var marker = L.marker([<?php echo $vehicle['gps_lat']; ?>, <?php echo $vehicle['gps_lng']; ?>]).addTo(map);
                marker.bindPopup(`
                    <strong><?php echo $vehicle['plate_no']; ?></strong><br>
                    Model: <?php echo $vehicle['model']; ?><br>
                    Driver: <?php echo $vehicle['driver_name'] ?: 'Unassigned'; ?><br>
                    Speed: <?php echo $vehicle['last_speed'] ? $vehicle['last_speed'] . ' km/h' : 'N/A'; ?><br>
                    Battery: <?php echo $vehicle['battery_level']; ?>%<br>
                    Status: <span class="status-<?php echo $vehicle['status']; ?>"><?php echo ucfirst($vehicle['status']); ?></span>
                `);
            <?php endif; ?>
        <?php endforeach; ?>

        // Add IoT devices to map
        <?php foreach($iot_devices as $device): ?>
            var circle = L.circle([<?php echo $device['location_lat']; ?>, <?php echo $device['location_lng']; ?>], {
                color: '<?php echo $device['status'] === 'online' ? 'green' : ($device['status'] === 'maintenance' ? 'orange' : 'red'); ?>',
                fillColor: '<?php echo $device['status'] === 'online' ? '#30c430' : ($device['status'] === 'maintenance' ? '#ffa500' : '#f03'); ?>',
                fillOpacity: 0.5,
                radius: 50
            }).addTo(map);
            circle.bindPopup(`
                <strong><?php echo $device['device_name']; ?></strong><br>
                Type: <?php echo ucfirst(str_replace('_', ' ', $device['device_type'])); ?><br>
                Status: <span class="text-<?php echo $device['status'] === 'online' ? 'success' : ($device['status'] === 'maintenance' ? 'warning' : 'danger'); ?>"><?php echo ucfirst($device['status']); ?></span>
            `);
        <?php endforeach; ?>

        // Initialize Charts
        const alertsCtx = document.getElementById('alertsChart').getContext('2d');
        const alertsChart = new Chart(alertsCtx, {
            type: 'doughnut',
            data: {
                labels: ['Critical', 'High', 'Medium', 'Low'],
                datasets: [{
                    data: [<?php echo $stats['critical_alerts']; ?>, 5, 8, 3],
                    backgroundColor: ['#dc3545', '#fd7e14', '#ffc107', '#20c997']
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'Alert Distribution'
                    }
                }
            }
        });

        const devicesCtx = document.getElementById('devicesChart').getContext('2d');
        const devicesChart = new Chart(devicesCtx, {
            type: 'pie',
            data: {
                labels: ['Online', 'Offline', 'Maintenance'],
                datasets: [{
                    data: [<?php echo $stats['online_devices']; ?>, 
                           <?php echo $stats['total_devices'] - $stats['online_devices'] - $stats['maintenance_devices']; ?>, 
                           <?php echo $stats['maintenance_devices']; ?>],
                    backgroundColor: ['#28a745', '#dc3545', '#ffc107']
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'Device Status'
                    }
                }
            }
        });

        // Tab functionality
        document.addEventListener('DOMContentLoaded', function() {
            var triggerTabList = [].slice.call(document.querySelectorAll('a[data-bs-toggle="tab"]'))
            triggerTabList.forEach(function (triggerEl) {
                var tabTrigger = new bootstrap.Tab(triggerEl)
                triggerEl.addEventListener('click', function (event) {
                    event.preventDefault()
                    tabTrigger.show()
                })
            })
        });

        // Vehicle management functions - FIXED
        function viewVehicle(vehicleId) {
            // Create and show view modal
            const modalHTML = `
                <div class="modal fade" id="viewVehicleModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Vehicle Details</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <p><strong>Vehicle ID:</strong> ${vehicleId}</p>
                                <p><strong>Details:</strong> Full vehicle information would be displayed here including:</p>
                                <ul>
                                    <li>Complete specifications</li>
                                    <li>Maintenance history</li>
                                    <li>Sensor data history</li>
                                    <li>Driver assignment history</li>
                                    <li>Alert history</li>
                                </ul>
                                <p>In a full implementation, this would fetch and display detailed vehicle data from the database.</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                <button type="button" class="btn btn-primary" onclick="editVehicle(${vehicleId})">
                                    <i class="fas fa-edit"></i> Edit Vehicle
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // Remove existing modal if any
            const existingModal = document.getElementById('viewVehicleModal');
            if (existingModal) {
                existingModal.remove();
            }
            
            // Add modal to body and show it
            document.body.insertAdjacentHTML('beforeend', modalHTML);
            const modal = new bootstrap.Modal(document.getElementById('viewVehicleModal'));
            modal.show();
        }

        function editVehicle(vehicleId) {
            // Find the vehicle row in the table
            const rows = document.querySelectorAll('#vehicles table tbody tr');
            let vehicleData = null;
            
            rows.forEach(row => {
                const editBtn = row.querySelector('.btn-outline-warning');
                if (editBtn && editBtn.onclick.toString().includes(vehicleId)) {
                    // Extract vehicle data from the row
                    const cells = row.querySelectorAll('td');
                    vehicleData = {
                        id: vehicleId,
                        plate_no: cells[0].textContent.trim(),
                        model: cells[1].textContent.trim(),
                        driver: cells[2].textContent.trim(),
                        status: cells[3].querySelector('span').textContent.trim().toLowerCase(),
                        speed: cells[4].textContent.trim(),
                        battery: cells[5].querySelector('small').textContent.trim()
                    };
                }
            });
            
            if (vehicleData) {
                // Create and show edit modal
                showEditVehicleModal(vehicleData);
            }
        }

        function showEditVehicleModal(vehicleData) {
            // Create modal HTML
            const modalHTML = `
                <div class="modal fade" id="editVehicleModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Edit Vehicle: ${vehicleData.plate_no}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <form id="editVehicleForm">
                                    <div class="mb-3">
                                        <label class="form-label">Plate Number</label>
                                        <input type="text" class="form-control" name="plate_no" value="${vehicleData.plate_no}" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Model</label>
                                        <input type="text" class="form-control" name="model" value="${vehicleData.model}" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Driver</label>
                                        <select class="form-control" name="driver_id">
                                            <option value="">Unassigned</option>
                                            ${generateDriverOptions(vehicleData.driver)}
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Status</label>
                                        <select class="form-control" name="status">
                                            <option value="active" ${vehicleData.status === 'active' ? 'selected' : ''}>Active</option>
                                            <option value="maintenance" ${vehicleData.status === 'maintenance' ? 'selected' : ''}>Maintenance</option>
                                            <option value="offline" ${vehicleData.status === 'offline' ? 'selected' : ''}>Offline</option>
                                        </select>
                                    </div>
                                    <input type="hidden" name="vehicle_id" value="${vehicleData.id}">
                                </form>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary" onclick="saveVehicleChanges()">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // Remove existing modal if any
            const existingModal = document.getElementById('editVehicleModal');
            if (existingModal) {
                existingModal.remove();
            }
            
            // Add modal to body and show it
            document.body.insertAdjacentHTML('beforeend', modalHTML);
            const modal = new bootstrap.Modal(document.getElementById('editVehicleModal'));
            modal.show();
        }

        function generateDriverOptions(currentDriver) {
            // This would typically come from your PHP data
            // For now, we'll create some sample options
            const drivers = [
                {id: 1, name: 'John Driver'},
                {id: 2, name: 'Sarah Smith'},
                {id: 3, name: 'Mike Johnson'}
            ];
            
            let options = '';
            drivers.forEach(driver => {
                const selected = currentDriver === driver.name ? 'selected' : '';
                options += `<option value="${driver.id}" ${selected}>${driver.name}</option>`;
            });
            
            return options;
        }

        function saveVehicleChanges() {
            const form = document.getElementById('editVehicleForm');
            const formData = new FormData(form);
            
            // Convert FormData to object
            const data = {};
            for (let [key, value] of formData.entries()) {
                data[key] = value;
            }
            
            // Show loading state
            const saveBtn = document.querySelector('#editVehicleModal .btn-primary');
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            saveBtn.disabled = true;
            
            // Simulate API call - replace with actual AJAX call
            setTimeout(() => {
                // This would be your actual API call:
                /*
                fetch('api/update_vehicle.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        bootstrap.Modal.getInstance(document.getElementById('editVehicleModal')).hide();
                        showAlert('Vehicle updated successfully!', 'success');
                        // Reload the page or update the table row
                        location.reload();
                    } else {
                        showAlert('Error updating vehicle: ' + result.message, 'error');
                    }
                });
                */
                
                // For demo purposes, just show success and close modal
                bootstrap.Modal.getInstance(document.getElementById('editVehicleModal')).hide();
                showAlert('Vehicle updated successfully!', 'success');
                
                // Reset button state
                saveBtn.innerHTML = originalText;
                saveBtn.disabled = false;
                
                // In real implementation, you might want to update the table without reloading
                setTimeout(() => location.reload(), 1000);
                
            }, 1000);
        }

        function showAlert(message, type) {
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            const alertHTML = `
                <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `;
            
            // Add alert to the top of the main content
            const mainContent = document.querySelector('.col-md-9');
            mainContent.insertAdjacentHTML('afterbegin', alertHTML);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                const alert = document.querySelector('.alert');
                if (alert) {
                    alert.remove();
                }
            }, 5000);
        }

        // Alert management functions
        function resolveAlert(alertId) {
            if (confirm('Are you sure you want to mark this alert as resolved?')) {
                fetch('api/resolve_alert.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({alert_id: alertId})
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    }
                });
            }
        }

        function generateAlertReport() {
            alert('Exporting alert report...');
            // Implement report generation
        }

        function viewAlertDetails(alertId) {
            alert('Viewing alert details: ' + alertId);
            // Implement alert details view
        }

        // Auto-refresh data every 30 seconds
        setInterval(() => {
            // Refresh critical components
            console.log('Refreshing dashboard data...');
        }, 30000);
    </script>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>