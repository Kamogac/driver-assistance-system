<?php
$host = 'localhost';
$dbname = 'driving_mvp';
$username = 'root';
$password = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create all necessary tables
    $tables = [
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin','driver') NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS vehicles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            plate_no VARCHAR(20) UNIQUE NOT NULL,
            model VARCHAR(100),
            driver_id INT,
            current_speed INT DEFAULT 0,
            battery_level INT DEFAULT 100,
            distance_traveled DECIMAL(10,2) DEFAULT 0,
            status ENUM('active','maintenance','offline') DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE SET NULL
        )",
        
        "CREATE TABLE IF NOT EXISTS positions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_id INT NOT NULL,
            gps_lat DECIMAL(10,8) NOT NULL,
            gps_lng DECIMAL(11,8) NOT NULL,
            speed DECIMAL(5,2) DEFAULT 0,
            timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
        )",
        
        "CREATE TABLE IF NOT EXISTS alerts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_id INT NOT NULL,
            type ENUM('speed','location','maintenance','safety','fatigue','traffic','weather','system') NOT NULL,
            description TEXT NOT NULL,
            priority ENUM('low','medium','high','critical') DEFAULT 'medium',
            resolved BOOLEAN DEFAULT FALSE,
            timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
        )",
        
        "CREATE TABLE IF NOT EXISTS sensors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_id INT NOT NULL,
            sensor_type ENUM('temperature','pressure','proximity','fuel','battery','engine_load','tire_pressure','camera','gps','gyroscope') NOT NULL,
            value DECIMAL(10,2) NOT NULL,
            unit VARCHAR(10),
            status ENUM('active','warning','critical','offline') DEFAULT 'active',
            timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
        )",
        
        "CREATE TABLE IF NOT EXISTS iot_devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            device_name VARCHAR(100) NOT NULL,
            device_type ENUM('traffic_light','camera','weather_station','road_sensor','charging_station','communication_tower') NOT NULL,
            location_lat DECIMAL(10,8),
            location_lng DECIMAL(11,8),
            status ENUM('online','offline','maintenance') DEFAULT 'online',
            last_communication TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            metadata JSON,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS driving_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vehicle_id INT NOT NULL,
            driver_id INT NOT NULL,
            start_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            end_time TIMESTAMP NULL,
            distance_traveled DECIMAL(10,2) DEFAULT 0,
            average_speed DECIMAL(5,2) DEFAULT 0,
            max_speed DECIMAL(5,2) DEFAULT 0,
            alerts_triggered INT DEFAULT 0,
            safety_score INT DEFAULT 100,
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
            FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE
        )"
    ];
    
    foreach ($tables as $table) {
        $conn->exec($table);
    }
    
    // Insert default admin user
    $checkAdmin = $conn->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
    if ($checkAdmin == 0) {
        $hashedPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $conn->exec("INSERT INTO users (name, email, password, role) VALUES 
                    ('Admin', 'admin@system.com', '$hashedPassword', 'admin')");
    }
    
    // Insert sample IoT devices
    $checkDevices = $conn->query("SELECT COUNT(*) FROM iot_devices")->fetchColumn();
    if ($checkDevices == 0) {
        $sampleDevices = [
            "('Nakawa Traffic Camera', 'camera', 0.3476, 32.5825, 'online', '{\"range\": \"200m\", \"resolution\": \"1080p\"}')",
            "('Kampala Weather Station', 'weather_station', 0.3470, 32.5830, 'online', '{\"parameters\": [\"temperature\", \"humidity\", \"rainfall\"]}')",
            "('Entebbe Road Sensor', 'road_sensor', 0.3472, 32.5840, 'online', '{\"type\": \"vibration\", \"sensitivity\": \"high\"}')",
            "('Shell Charging Station', 'charging_station', 0.3478, 32.5850, 'online', '{\"ports\": 4, \"fast_charging\": true}')"
        ];
        
        foreach ($sampleDevices as $device) {
            $conn->exec("INSERT INTO iot_devices (device_name, device_type, location_lat, location_lng, status, metadata) VALUES $device");
        }
    }
    
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
?>