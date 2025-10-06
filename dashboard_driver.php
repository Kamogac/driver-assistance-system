<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'driver') {
    header("Location: login.php");
    exit();
}
include("db.php");

$driver_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT id, plate_no, model FROM vehicles WHERE driver_id = ? LIMIT 1");
$stmt->execute([$driver_id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);
$vehicle_id = $vehicle ? $vehicle['id'] : 0;

// Get recent alerts for this vehicle
$recent_alerts = [];
if ($vehicle_id) {
    $stmt = $conn->prepare("SELECT * FROM alerts WHERE vehicle_id = ? ORDER BY timestamp DESC LIMIT 10");
    $stmt->execute([$vehicle_id]);
    $recent_alerts = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Driver Dashboard - Driving MVP</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>
    <style>
        .alert-card {
            transition: transform 0.2s;
            margin-bottom: 10px;
        }
        .alert-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .alert-critical {
            border-left: 4px solid #dc3545;
        }
        .alert-warning {
            border-left: 4px solid #ffc107;
        }
        .alert-info {
            border-left: 4px solid #0dcaf0;
        }
        .recent-alerts {
            max-height: 400px;
            overflow-y: auto;
        }
    </style>
</head>
<body class="p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2>Driver Dashboard</h2>
        <div>
            <span class="me-3">Welcome, <?php echo $_SESSION['name']; ?> (Driver)</span>
            <a href="driver_simulation.php" class="btn btn-info me-2">Driving Simulation</a>
            <a href="logout.php" class="btn btn-danger">Logout</a>
        </div>
    </div>

    <?php if ($vehicle): ?>
        <div class="alert alert-success">
            <h5>Your Vehicle: <?php echo $vehicle['plate_no']; ?> (<?php echo $vehicle['model']; ?>)</h5>
            <p class="mb-0">Vehicle ID: <?php echo $vehicle['id']; ?> | Driver ID: <?php echo $driver_id; ?></p>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">No vehicle assigned to you yet.</div>
    <?php endif; ?>

    <div class="row mt-3">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-line"></i> Today's Summary</h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-4">
                            <h3 id="distance-today">0</h3>
                            <p class="text-muted">Distance (km)</p>
                        </div>
                        <div class="col-md-4">
                            <h3 id="time-today">0:00</h3>
                            <p class="text-muted">Drive Time</p>
                        </div>
                        <div class="col-md-4">
                            <h3 id="avg-speed">0</h3>
                            <p class="text-muted">Avg Speed (km/h)</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card mt-3">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-bolt"></i> Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <button class="btn btn-info" onclick="reportIssue()">
                            <i class="fas fa-exclamation-circle"></i> Report Issue
                        </button>
                        <button class="btn btn-warning" onclick="requestMaintenance()">
                            <i class="fas fa-tools"></i> Maintenance Request
                        </button>
                        <button class="btn btn-success" onclick="checkIn()">
                            <i class="fas fa-map-marker-alt"></i> Check In
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0"><i class="fas fa-bell"></i> Recent Alerts</h5>
                </div>
                <div class="card-body recent-alerts">
                    <?php if (empty($recent_alerts)): ?>
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle"></i> No recent alerts
                        </div>
                    <?php else: ?>
                        <?php foreach($recent_alerts as $alert): ?>
                            <div class="card alert-card alert-<?php 
                                echo $alert['type'] === 'speed' || $alert['type'] === 'safety' ? 'critical' : 
                                ($alert['type'] === 'maintenance' ? 'warning' : 'info'); 
                            ?>">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="card-title">
                                                <i class="fas fa-<?php 
                                                    switch($alert['type']) {
                                                        case 'speed': echo 'tachometer-alt'; break;
                                                        case 'maintenance': echo 'wrench'; break;
                                                        case 'safety': echo 'shield-alt'; break;
                                                        case 'location': echo 'map-marker-alt'; break;
                                                        case 'fatigue': echo 'bed'; break;
                                                        case 'traffic': echo 'traffic-light'; break;
                                                        default: echo 'exclamation-triangle';
                                                    }
                                                ?>"></i>
                                                <?php echo ucfirst($alert['type']); ?> Alert
                                                <?php if (!$alert['resolved']): ?>
                                                    <span class="badge bg-danger">Active</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Resolved</span>
                                                <?php endif; ?>
                                            </h6>
                                            <p class="card-text"><?php echo $alert['description']; ?></p>
                                            <small class="text-muted">
                                                <i class="fas fa-clock"></i> 
                                                <?php echo date('M j, g:i A', strtotime($alert['timestamp'])); ?>
                                            </small>
                                        </div>
                                        <?php if (!$alert['resolved']): ?>
                                            <button class="btn btn-sm btn-outline-primary" 
                                                    onclick="resolveAlert(<?php echo $alert['id']; ?>)">
                                                Mark Resolved
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-3">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-map-marked-alt"></i> Live Position Map</h5>
                </div>
                <div class="card-body">
                    <div id="map" style="height: 400px; border-radius: 5px;"></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0"><i class="fas fa-car"></i> Vehicle Status</h5>
                </div>
                <div class="card-body">
                    <div class="list-group">
                        <div class="list-group-item">
                            <i class="fas fa-battery-three-quarters text-success"></i>
                            <strong>Battery Level:</strong> <span id="battery-level">85%</span>
                        </div>
                        <div class="list-group-item">
                            <i class="fas fa-tachometer-alt text-primary"></i>
                            <strong>Current Speed:</strong> <span id="current-speed">0</span> km/h
                        </div>
                        <div class="list-group-item">
                            <i class="fas fa-thermometer-half text-warning"></i>
                            <strong>Engine Temp:</strong> <span id="engine-temp">36°C</span>
                        </div>
                        <div class="list-group-item">
                            <i class="fas fa-tire text-info"></i>
                            <strong>Tire Pressure:</strong> <span id="tire-pressure">32 PSI</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Initialize map
    var map = L.map('map').setView([0.3476, 32.5825], 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors'
    }).addTo(map);

    var marker = L.marker([0.3476, 32.5825]).addTo(map);
    marker.bindPopup("Your vehicle").openPopup();

    // Function to update dashboard data
    function updateData(){
        <?php if ($vehicle_id): ?>
        // Update vehicle position
        fetch("api/get_latest_position.php?vehicle_id=<?php echo $vehicle_id; ?>")
        .then(res => res.json())
        .then(data => {
            if(data && data.gps_lat && data.gps_lng){
                marker.setLatLng([data.gps_lat, data.gps_lng]);
                map.setView([data.gps_lat, data.gps_lng], 13);
            }
        });

        // Update driver stats
        fetch("api/get_driver_stats.php?driver_id=<?php echo $driver_id; ?>")
        .then(res => res.json())
        .then(stats => {
            document.getElementById('distance-today').textContent = stats.distance;
            document.getElementById('time-today').textContent = stats.driving_time;
            document.getElementById('avg-speed').textContent = stats.avg_speed;
            document.getElementById('current-speed').textContent = stats.current_speed || 0;
            document.getElementById('battery-level').textContent = stats.battery_level + '%';
        });

        // Update recent alerts
        fetch("api/get_alerts.php?vehicle_id=<?php echo $vehicle_id; ?>")
        .then(res => res.json())
        .then(alerts => {
            const alertsContainer = document.querySelector('.recent-alerts');
            
            if (alerts.length === 0) {
                alertsContainer.innerHTML = `
                    <div class="alert alert-info text-center">
                        <i class="fas fa-info-circle"></i> No recent alerts
                    </div>
                `;
            } else {
                alertsContainer.innerHTML = alerts.map(alert => `
                    <div class="card alert-card alert-${alert.type === 'speed' || alert.type === 'safety' ? 'critical' : 
                        (alert.type === 'maintenance' ? 'warning' : 'info')}">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="card-title">
                                        <i class="fas fa-${getAlertIcon(alert.type)}"></i>
                                        ${alert.type.charAt(0).toUpperCase() + alert.type.slice(1)} Alert
                                        ${!alert.resolved ? '<span class="badge bg-danger">Active</span>' : 
                                          '<span class="badge bg-success">Resolved</span>'}
                                    </h6>
                                    <p class="card-text">${alert.description}</p>
                                    <small class="text-muted">
                                        <i class="fas fa-clock"></i> 
                                        ${new Date(alert.timestamp).toLocaleString()}
                                    </small>
                                </div>
                                ${!alert.resolved ? `
                                    <button class="btn btn-sm btn-outline-primary" 
                                            onclick="resolveAlert(${alert.id})">
                                        Mark Resolved
                                    </button>
                                ` : ''}
                            </div>
                        </div>
                    </div>
                `).join('');
            }
        }).catch(error => {
            console.error('Error fetching alerts:', error);
        });
        <?php endif; ?>
    }

    // Function to get alert icon
    function getAlertIcon(type) {
        const icons = {
            'speed': 'tachometer-alt',
            'maintenance': 'wrench',
            'safety': 'shield-alt',
            'location': 'map-marker-alt',
            'fatigue': 'bed',
            'traffic': 'traffic-light',
            'weather': 'cloud',
            'system': 'cog'
        };
        return icons[type] || 'exclamation-triangle';
    }

    // Function to resolve alert
    function resolveAlert(alertId) {
        if (confirm('Mark this alert as resolved?')) {
            fetch('api/resolve_alert.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({alert_id: alertId})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateData(); // Refresh the alerts
                    alert('Alert resolved successfully!');
                }
            })
            .catch(error => {
                console.error('Error resolving alert:', error);
                alert('Error resolving alert. Please try again.');
            });
        }
    }

    // Quick action functions
    function reportIssue() {
        const issue = prompt("Describe the issue you want to report:");
        if (issue) {
            fetch("api/report_alert.php", {
                method: "POST",
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    vehicle_id: <?php echo $vehicle_id; ?>,
                    type: 'safety',
                    description: 'Driver reported issue: ' + issue
                })
            }).then(() => {
                alert("Issue reported successfully!");
                updateData();
            });
        }
    }

    function requestMaintenance() {
        const details = prompt("Describe the maintenance needed:");
        if (details) {
            fetch("api/report_alert.php", {
                method: "POST",
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    vehicle_id: <?php echo $vehicle_id; ?>,
                    type: 'maintenance',
                    description: 'Maintenance request: ' + details
                })
            }).then(() => {
                alert("Maintenance request submitted!");
                updateData();
            });
        }
    }

    function checkIn() {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(position => {
                fetch("api/update_position.php", {
                    method: "POST",
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        vehicle_id: <?php echo $vehicle_id; ?>,
                        lat: position.coords.latitude,
                        lng: position.coords.longitude,
                        speed: 0
                    })
                }).then(() => {
                    alert("Checked in successfully! Location updated.");
                    updateData();
                });
            });
        } else {
            alert("Geolocation is not supported by this browser.");
        }
    }

    // Initialize and update data regularly
    updateData();
    setInterval(updateData, 5000); // Update every 5 seconds
    </script>
</body>
</html>