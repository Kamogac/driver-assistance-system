<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
include("db.php");

// Handle vehicle actions
if (isset($_POST['add_vehicle'])) {
    $plate_no = $_POST['plate_no'];
    $model = $_POST['model'];
    $driver_id = $_POST['driver_id'] ?: null;
    
    $conn->prepare("INSERT INTO vehicles (plate_no, model, driver_id) VALUES (?, ?, ?)")->execute([$plate_no, $model, $driver_id]);
}

if (isset($_GET['delete'])) {
    $vehicle_id = intval($_GET['delete']);
    $conn->prepare("DELETE FROM vehicles WHERE id = ?")->execute([$vehicle_id]);
}

$vehicles = $conn->query("SELECT v.*, u.name as driver_name FROM vehicles v LEFT JOIN users u ON v.driver_id = u.id")->fetchAll(PDO::FETCH_ASSOC);
$drivers = $conn->query("SELECT * FROM users WHERE role = 'driver'")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Vehicles - Driving MVP</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="p-4">
    <h2>Manage Vehicles</h2>
    <a href="dashboard_admin.php" class="btn btn-secondary mb-3">Back to Dashboard</a>
    
    <div class="card mb-4">
        <div class="card-header">
            <h5>Add New Vehicle</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="row">
                <div class="col-md-3">
                    <input type="text" name="plate_no" class="form-control" placeholder="Plate Number" required>
                </div>
                <div class="col-md-3">
                    <input type="text" name="model" class="form-control" placeholder="Model" required>
                </div>
                <div class="col-md-3">
                    <select name="driver_id" class="form-control">
                        <option value="">Select Driver (Optional)</option>
                        <?php foreach ($drivers as $driver): ?>
                            <option value="<?php echo $driver['id']; ?>"><?php echo htmlspecialchars($driver['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" name="add_vehicle" class="btn btn-primary">Add Vehicle</button>
                </div>
            </form>
        </div>
    </div>
    
    <table class="table table-striped">
        <thead>
            <tr>
                <th>ID</th>
                <th>Plate No</th>
                <th>Model</th>
                <th>Driver</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($vehicles as $vehicle): ?>
            <tr>
                <td><?php echo $vehicle['id']; ?></td>
                <td><?php echo htmlspecialchars($vehicle['plate_no']); ?></td>
                <td><?php echo htmlspecialchars($vehicle['model']); ?></td>
                <td><?php echo $vehicle['driver_name'] ?: 'Not assigned'; ?></td>
                <td>
                    <a href="vehicles.php?delete=<?php echo $vehicle['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this vehicle?')">Delete</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>