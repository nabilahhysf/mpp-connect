
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$roomId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$roomId) {
    header("Location: rooms.php");
    exit;
}

// Get room information
$stmt = $pdo->prepare("
    SELECT *
    FROM rooms
    WHERE room_id = ?
");
$stmt->execute([$roomId]);
$room = $stmt->fetch();

if (!$room) {
    header("Location: rooms.php?error=notfound");
    exit;
}

$errors = [];

$roomName = $room['room_name'];
$description = $room['description'] ?? '';
$capacity = $room['capacity'] ?? '';
$roomLocation = $room['room_location'] ?? '';
$roomStatus = $room['room_status'] ?? 'available';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        die("Invalid request. Please refresh the page.");
    }

    $roomName = trim($_POST['room_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $capacityInput = trim($_POST['capacity'] ?? '');
    $roomLocation = trim($_POST['room_location'] ?? '');
    $roomStatus = $_POST['room_status'] ?? '';

    // Validate name
    if ($roomName === '') {
        $errors[] = "Room name is required.";
    } elseif (mb_strlen($roomName) > 150) {
        $errors[] = "Room name must not exceed 150 characters.";
    }

    // Validate capacity
    if ($capacityInput === '') {
        $capacity = null;
    } elseif (
        filter_var($capacityInput, FILTER_VALIDATE_INT) === false
        || (int)$capacityInput < 1
    ) {
        $errors[] = "Capacity must be a whole number greater than zero.";
    } else {
        $capacity = (int)$capacityInput;
    }

    // Validate location
    if (mb_strlen($roomLocation) > 255) {
        $errors[] = "Room location must not exceed 255 characters.";
    }

    // Validate status
    $allowedStatuses = [
        'available',
        'unavailable',
        'maintenance'
    ];

    if (!in_array($roomStatus, $allowedStatuses, true)) {
        $errors[] = "Please select a valid room status.";
    }

    if (empty($errors)) {

        $update = $pdo->prepare("
            UPDATE rooms
            SET
                room_name = :room_name,
                description = :description,
                capacity = :capacity,
                room_location = :room_location,
                room_status = :room_status
            WHERE room_id = :room_id
        ");

        $update->execute([
            'room_name' => $roomName,
            'description' => $description !== '' ? $description : null,
            'capacity' => $capacity,
            'room_location' => $roomLocation !== '' ? $roomLocation : null,
            'room_status' => $roomStatus,
            'room_id' => $roomId
        ]);

        header("Location: rooms.php?updated=1");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Room | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .content-card {
            background: #fff;
            border: 1px solid #e8eeee;
            border-radius: 14px;
            padding: 25px;
        }

        .btn-primary {
            background: #0A5765;
            border-color: #0A5765;
        }

        .btn-primary:hover {
            background: #08434D;
            border-color: #08434D;
        }
    </style>
</head>

<body>

<div class="admin-wrapper">

    <aside class="sidebar">

        <div class="sidebar-brand">MPP CONNECT</div>

        <ul class="sidebar-menu">

            <li>
                <a href="dashboard.php">
                    <i class="bi bi-grid"></i> Dashboard
                </a>
            </li>

            <li>
                <a href="inventory.php">
                    <i class="bi bi-box-seam"></i> Inventory
                </a>
            </li>

            <li>
                <a href="categories.php">
                    <i class="bi bi-tags"></i> Categories
                </a>
            </li>

            <li>
                <a href="rooms.php" class="active">
                    <i class="bi bi-door-open"></i> Room Management
                </a>
            </li>

        </ul>

    </aside>

    <main class="main-content">

        <div class="topbar">

            <div>
                <h4>Edit Room</h4>
                <small class="text-muted">
                    Update room information
                </small>
            </div>

            <a href="rooms.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Back to Rooms
            </a>

        </div>

        <div class="content-card">

            <h5 class="fw-bold mb-1">Room Information</h5>

            <p class="text-muted mb-4">
                Room ID: #<?= e($roomId) ?>
            </p>

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <strong>Please check the following:</strong>

                    <ul class="mb-0 mt-2">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>

                </div>

            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <div class="mb-3">

                    <label class="form-label">
                        Room Name <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        name="room_name"
                        class="form-control"
                        maxlength="150"
                        value="<?= e($roomName) ?>"
                        required
                    >

                </div>

                <div class="mb-3">

                    <label class="form-label">Room Location</label>

                    <input
                        type="text"
                        name="room_location"
                        class="form-control"
                        maxlength="255"
                        value="<?= e($roomLocation) ?>"
                    >

                </div>

                <div class="mb-3">

                    <label class="form-label">Capacity</label>

                    <input
                        type="number"
                        name="capacity"
                        class="form-control"
                        min="1"
                        value="<?= e($capacity) ?>"
                    >

                </div>

                <div class="mb-3">

                    <label class="form-label">Description</label>

                    <textarea
                        name="description"
                        class="form-control"
                        rows="4"
                    ><?= e($description) ?></textarea>

                </div>

                <div class="mb-4">

                    <label class="form-label">
                        Room Status <span class="text-danger">*</span>
                    </label>

                    <select name="room_status" class="form-select" required>

                        <option value="available" <?= $roomStatus === 'available' ? 'selected' : '' ?>>
                            Available
                        </option>

                        <option value="unavailable" <?= $roomStatus === 'unavailable' ? 'selected' : '' ?>>
                            Unavailable
                        </option>

                        <option value="maintenance" <?= $roomStatus === 'maintenance' ? 'selected' : '' ?>>
                            Under Maintenance
                        </option>

                    </select>

                </div>

                <div class="d-flex gap-2">

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle"></i> Save Changes
                    </button>

                    <a href="rooms.php" class="btn btn-light">
                        Cancel
                    </a>

                </div>

            </form>

        </div>

    </main>

</div>

</body>
</html>
