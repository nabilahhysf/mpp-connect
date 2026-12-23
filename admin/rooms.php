
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status_filter'] ?? '';

$allowedStatuses = ['available', 'unavailable', 'maintenance'];

// Statistics
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_rooms,
        SUM(CASE WHEN room_status = 'available' THEN 1 ELSE 0 END) AS available_rooms,
        SUM(CASE WHEN room_status = 'unavailable' THEN 1 ELSE 0 END) AS unavailable_rooms,
        SUM(CASE WHEN room_status = 'maintenance' THEN 1 ELSE 0 END) AS maintenance_rooms
    FROM rooms
")->fetch();

// Room listing
$sql = "SELECT * FROM rooms WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= " AND (
        room_name LIKE :search
        OR room_location LIKE :search
    )";
    $params['search'] = "%$search%";
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $sql .= " AND room_status = :status";
    $params['status'] = $statusFilter;
}

$sql .= " ORDER BY room_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rooms = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Room Management | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .room-stat {
            background: #fff;
            border: 1px solid #e8eeee;
            border-radius: 14px;
            padding: 20px;
            height: 100%;
        }

        .room-stat .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: #E7F1F1;
            color: #0A5765;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            margin-bottom: 12px;
        }

        .room-stat h3 {
            font-weight: 700;
            margin: 0;
        }

        .room-stat p {
            color: #718387;
            font-size: 13px;
            margin: 4px 0 0;
        }

        .filter-card {
            background: #fff;
            border: 1px solid #e8eeee;
            border-radius: 14px;
            padding: 22px;
        }

        .room-name {
            color: #263B40;
            font-weight: 600;
        }

        .room-description {
            color: #718387;
            font-size: 12px;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-available {
            background: #d9f4e4;
            color: #167342;
        }

        .status-unavailable {
            background: #fce5e5;
            color: #b42318;
        }

        .status-maintenance {
            background: #fff0d4;
            color: #996000;
        }

        .table th {
            color: #718387;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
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

    <!-- SHARED SIDEBAR -->
    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOPBAR -->
        <div class="topbar">

            <div>
                <h4>Room Management</h4>
                <small class="text-muted">
                    Manage rooms available for booking
                </small>
            </div>

            <div class="admin-profile">
                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

                <span>
                    <?= e($_SESSION['admin_name'] ?? 'Administrator') ?>
                </span>
            </div>

        </div>

        <!-- NOTIFICATIONS -->
        <?php if (($_GET['added'] ?? '') === '1'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle"></i>
                Room added successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (($_GET['updated'] ?? '') === '1'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle"></i>
                Room updated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- PAGE HEADING -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

            <div>
                <h5 class="fw-bold mb-1">Room Directory</h5>
                <p class="text-muted mb-0">
                    View and manage all registered rooms.
                </p>
            </div>

            <a href="add-room.php" class="btn btn-primary">
                <i class="bi bi-plus-lg"></i> Add New Room
            </a>

        </div>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-md-6 col-xl-3">
                <div class="room-stat">
                    <div class="stat-icon">
                        <i class="bi bi-door-open"></i>
                    </div>
                    <h3><?= number_format((int)$stats['total_rooms']) ?></h3>
                    <p>Total Rooms</p>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="room-stat">
                    <div class="stat-icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <h3><?= number_format((int)$stats['available_rooms']) ?></h3>
                    <p>Available Rooms</p>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="room-stat">
                    <div class="stat-icon">
                        <i class="bi bi-x-circle"></i>
                    </div>
                    <h3><?= number_format((int)$stats['unavailable_rooms']) ?></h3>
                    <p>Unavailable Rooms</p>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="room-stat">
                    <div class="stat-icon">
                        <i class="bi bi-tools"></i>
                    </div>
                    <h3><?= number_format((int)$stats['maintenance_rooms']) ?></h3>
                    <p>Under Maintenance</p>
                </div>
            </div>

        </div>

        <!-- SEARCH AND FILTER -->
        <div class="filter-card mb-4">

            <form method="GET">

                <div class="row g-3 align-items-end">

                    <div class="col-md-7">
                        <label class="form-label">Search Room</label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Search room name or location..."
                            value="<?= e($search) ?>"
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Room Status</label>

                        <select name="status_filter" class="form-select">
                            <option value="">All Status</option>

                            <option value="available" <?= $statusFilter === 'available' ? 'selected' : '' ?>>
                                Available
                            </option>

                            <option value="unavailable" <?= $statusFilter === 'unavailable' ? 'selected' : '' ?>>
                                Unavailable
                            </option>

                            <option value="maintenance" <?= $statusFilter === 'maintenance' ? 'selected' : '' ?>>
                                Maintenance
                            </option>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-funnel"></i> Filter
                        </button>

                        <a href="rooms.php" class="btn btn-light">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>

                    </div>

                </div>

            </form>

        </div>

        <!-- ROOM TABLE -->
        <div class="content-card">

            <div class="mb-3">
                <h5 class="fw-bold mb-1">Room List</h5>
                <small class="text-muted">
                    <?= count($rooms) ?> room record(s) found
                </small>
            </div>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Room Name</th>
                            <th>Location</th>
                            <th>Capacity</th>
                            <th>Description</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($rooms)): ?>

                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <i class="bi bi-door-closed fs-1 text-muted"></i>
                                <p class="text-muted mt-2 mb-0">
                                    No rooms found.
                                </p>
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($rooms as $room): ?>

                            <tr>

                                <td>#<?= e($room['room_id']) ?></td>

                                <td>
                                    <div class="room-name">
                                        <?= e($room['room_name']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= e($room['room_location'] ?? '-') ?>
                                </td>

                                <td>
                                    <?= $room['capacity'] !== null
                                        ? number_format((int)$room['capacity']) . ' persons'
                                        : '-' ?>
                                </td>

                                <td>
                                    <span class="room-description">
                                        <?= e($room['description'] ?? 'No description') ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if ($room['room_status'] === 'available'): ?>

                                        <span class="status-badge status-available">
                                            Available
                                        </span>

                                    <?php elseif ($room['room_status'] === 'unavailable'): ?>

                                        <span class="status-badge status-unavailable">
                                            Unavailable
                                        </span>

                                    <?php else: ?>

                                        <span class="status-badge status-maintenance">
                                            Maintenance
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <a
                                        href="edit-room.php?id=<?= e($room['room_id']) ?>"
                                        class="btn btn-sm btn-outline-primary"
                                        title="Edit Room"
                                    >
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
