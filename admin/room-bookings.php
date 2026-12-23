
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$success = "";
$error = "";

// HANDLE APPROVE / REJECT
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = "Invalid security token. Please try again.";

    } else {

        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        $action = $_POST['action'] ?? '';

        if (!$bookingId || !in_array($action, ['approve', 'reject'], true)) {
            $error = "Invalid booking request.";

        } else {

            try {

                $pdo->beginTransaction();

                // Lock booking record
                $stmt = $pdo->prepare("
                    SELECT *
                    FROM room_bookings
                    WHERE room_booking_id = :id
                    FOR UPDATE
                ");

                $stmt->execute(['id' => $bookingId]);
                $booking = $stmt->fetch();

                if (!$booking) {
                    throw new Exception("Booking record not found.");
                }

                if ($booking['booking_status'] !== 'pending') {
                    throw new Exception("This booking has already been processed.");
                }

                if ($action === 'approve') {

                    // Lock room record to prevent simultaneous approvals
                    $roomLock = $pdo->prepare("
                        SELECT room_id, room_status
                        FROM rooms
                        WHERE room_id = :room_id
                        FOR UPDATE
                    ");

                    $roomLock->execute([
                        'room_id' => $booking['room_id']
                    ]);

                    $room = $roomLock->fetch();

                    if (!$room) {
                        throw new Exception("Room record not found.");
                    }

                    if ($room['room_status'] !== 'available') {
                        throw new Exception("This room is currently unavailable.");
                    }

                    // Check overlapping approved bookings
                    $check = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM room_bookings
                        WHERE room_id = :room_id
                          AND booking_date = :booking_date
                          AND booking_status = 'approved'
                          AND room_booking_id != :booking_id
                          AND start_time < :end_time
                          AND end_time > :start_time
                    ");

                    $check->execute([
                        'room_id' => $booking['room_id'],
                        'booking_date' => $booking['booking_date'],
                        'booking_id' => $bookingId,
                        'end_time' => $booking['end_time'],
                        'start_time' => $booking['start_time']
                    ]);

                    if ($check->fetchColumn() > 0) {
                        throw new Exception(
                            "Cannot approve. This room already has an approved booking at the selected time."
                        );
                    }
                }

                $newStatus = ($action === 'approve')
                    ? 'approved'
                    : 'rejected';

                $update = $pdo->prepare("
                    UPDATE room_bookings
                    SET booking_status = :status
                    WHERE room_booking_id = :id
                      AND booking_status = 'pending'
                ");

                $update->execute([
                    'status' => $newStatus,
                    'id' => $bookingId
                ]);

                if ($update->rowCount() !== 1) {
                    throw new Exception("Unable to update this booking.");
                }

                $pdo->commit();

                $success = ($action === 'approve')
                    ? "Room booking successfully approved."
                    : "Room booking successfully rejected.";

            } catch (PDOException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($ex->getMessage());
                $error = "Something went wrong. Please try again.";

            } catch (Exception $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = $ex->getMessage();
            }
        }
    }
}

// SEARCH AND FILTER
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$allowedStatuses = [
    'pending',
    'approved',
    'rejected',
    'cancelled'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

// STATISTICS
$statsQuery = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(booking_status = 'pending') AS pending,
        SUM(booking_status = 'approved') AS approved,
        SUM(booking_status = 'rejected') AS rejected
    FROM room_bookings
");

$stats = $statsQuery->fetch();

// BOOKING LIST
$sql = "
    SELECT
        rb.*,
        r.room_name,
        r.room_location
    FROM room_bookings rb
    LEFT JOIN rooms r ON rb.room_id = r.room_id
    WHERE 1=1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            rb.student_name LIKE :search1
            OR rb.student_id LIKE :search2
            OR rb.phone LIKE :search3
            OR rb.email LIKE :search4
            OR r.room_name LIKE :search5
        )
    ";

    $keyword = "%{$search}%";

    $params['search1'] = $keyword;
    $params['search2'] = $keyword;
    $params['search3'] = $keyword;
    $params['search4'] = $keyword;
    $params['search5'] = $keyword;
}

if ($statusFilter !== '') {
    $sql .= " AND rb.booking_status = :status";
    $params['status'] = $statusFilter;
}

$sql .= " ORDER BY rb.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$adminName = $_SESSION['admin_name'] ?? 'Administrator';

function statusBadge($status) {

    $classes = [
        'pending' => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
        'cancelled' => 'secondary'
    ];

    $class = $classes[$status] ?? 'secondary';

    return '<span class="badge text-bg-' . $class . '">' .
        e(ucfirst($status)) .
        '</span>';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Room Bookings | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .booking-card {
            background: white;
            border: 1px solid #E8EEEE;
            border-radius: 14px;
            padding: 22px;
            height: 100%;
        }

        .booking-card .icon {
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: #E7F1F1;
            color: #0A5765;
            font-size: 21px;
            margin-bottom: 12px;
        }

        .booking-card h3 {
            font-weight: 700;
            margin: 0;
        }

        .booking-card p {
            color: #718387;
            margin: 5px 0 0;
            font-size: 14px;
        }

        .filter-card {
            background: white;
            border: 1px solid #E8EEEE;
            border-radius: 14px;
            padding: 20px;
        }

        .table th {
            color: #718387;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
            font-size: 14px;
        }

        .student-info strong {
            color: #263B40;
        }

        .student-info small {
            display: block;
            color: #718387;
        }

        .btn-teal {
            background: #0A5765;
            color: white;
            border: none;
        }

        .btn-teal:hover {
            background: #08434D;
            color: white;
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
                <h4>Room Bookings</h4>
                <small class="text-muted">
                    Manage student room booking requests
                </small>
            </div>

            <div class="admin-profile">

                <div class="text-end">
                    <strong><?= e($adminName) ?></strong>
                    <div class="text-muted small">Administrator</div>
                </div>

                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

            </div>

        </div>

        <!-- PAGE HEADING -->
        <div class="mb-4">
            <h5 class="fw-bold mb-1">Room Booking Management</h5>
            <p class="text-muted mb-0">
                View, review and manage room booking applications.
            </p>
        </div>

        <!-- ALERTS -->
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i>
                <?= e($success) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= e($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-md-6 col-xl-3">
                <div class="booking-card">
                    <div class="icon">
                        <i class="bi bi-calendar3"></i>
                    </div>
                    <h3><?= (int)($stats['total'] ?? 0) ?></h3>
                    <p>Total Bookings</p>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="booking-card">
                    <div class="icon">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <h3><?= (int)($stats['pending'] ?? 0) ?></h3>
                    <p>Pending</p>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="booking-card">
                    <div class="icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <h3><?= (int)($stats['approved'] ?? 0) ?></h3>
                    <p>Approved</p>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="booking-card">
                    <div class="icon">
                        <i class="bi bi-x-circle"></i>
                    </div>
                    <h3><?= (int)($stats['rejected'] ?? 0) ?></h3>
                    <p>Rejected</p>
                </div>
            </div>

        </div>

        <!-- BOOKING TABLE -->
        <div class="content-card">

            <div class="mb-4">
                <h5 class="fw-bold mb-1">Booking Applications</h5>
                <small class="text-muted">
                    <?= count($bookings) ?> application(s) found
                </small>
            </div>

            <!-- SEARCH AND FILTER -->
            <div class="filter-card mb-4">

                <form method="GET" class="row g-3 align-items-end">

                    <div class="col-md-7">
                        <label class="form-label fw-semibold">
                            Search Booking
                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Search student, matrix or room..."
                            value="<?= e($search) ?>"
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">
                            Booking Status
                        </label>

                        <select name="status" class="form-select">
                            <option value="">All Status</option>

                            <?php foreach ($allowedStatuses as $status): ?>
                                <option
                                    value="<?= e($status) ?>"
                                    <?= $statusFilter === $status ? 'selected' : '' ?>
                                >
                                    <?= e(ucfirst($status)) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">

                        <button type="submit" class="btn btn-teal w-100">
                            <i class="bi bi-search me-1"></i>
                            Search
                        </button>

                        <a href="room-bookings.php" class="btn btn-light">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>

                    </div>

                </form>

            </div>

            <!-- TABLE -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student Details</th>
                            <th>Room</th>
                            <th>Booking Date</th>
                            <th>Time</th>
                            <th>Purpose</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($bookings) > 0): ?>

                        <?php foreach ($bookings as $booking): ?>

                            <tr>

                                <td>
                                    #<?= (int)$booking['room_booking_id'] ?>
                                </td>

                                <td>
                                    <div class="student-info">

                                        <strong>
                                            <?= e($booking['student_name'] ?: 'Not provided') ?>
                                        </strong>

                                        <small>
                                            Matrix: <?= e($booking['student_id'] ?: '-') ?>
                                        </small>

                                        <small>
                                            <i class="bi bi-telephone"></i>
                                            <?= e($booking['phone'] ?: '-') ?>
                                        </small>

                                        <small>
                                            <i class="bi bi-envelope"></i>
                                            <?= e($booking['email'] ?: '-') ?>
                                        </small>

                                    </div>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($booking['room_name'] ?: 'Unknown room') ?>
                                    </strong>

                                    <small class="d-block text-muted">
                                        <?= e($booking['room_location'] ?: '-') ?>
                                    </small>

                                    <small class="d-block text-muted">
                                        Users: <?= (int)$booking['total_users'] ?>
                                    </small>
                                </td>

                                <td>
                                    <?= date('d M Y', strtotime($booking['booking_date'])) ?>
                                </td>

                                <td>
                                    <?= date('h:i A', strtotime($booking['start_time'])) ?>
                                    <br>
                                    to
                                    <?= date('h:i A', strtotime($booking['end_time'])) ?>
                                </td>

                                <td style="min-width:150px;">
                                    <?= e($booking['purpose'] ?: '-') ?>
                                </td>

                                <td>
                                    <?= statusBadge($booking['booking_status']) ?>
                                </td>

                                <td style="min-width:145px;">

                                    <?php if ($booking['booking_status'] === 'pending'): ?>

                                        <form method="POST"
                                              onsubmit="return confirm('Approve this room booking?');"
                                              class="mb-2">

                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int)$booking['room_booking_id'] ?>">
                                            <input type="hidden" name="action" value="approve">

                                            <button type="submit" class="btn btn-success btn-sm w-100">
                                                <i class="bi bi-check-lg me-1"></i>
                                                Approve
                                            </button>

                                        </form>

                                        <form method="POST"
                                              onsubmit="return confirm('Reject this room booking?');">

                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int)$booking['room_booking_id'] ?>">
                                            <input type="hidden" name="action" value="reject">

                                            <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                                                <i class="bi bi-x-lg me-1"></i>
                                                Reject
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="text-muted small">
                                            No action available
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="text-center py-5">

                                <i class="bi bi-calendar-x fs-1 text-muted"></i>

                                <h6 class="mt-3 fw-bold">
                                    No booking applications found
                                </h6>

                                <p class="text-muted mb-0">
                                    There are currently no records matching your search.
                                </p>

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <footer class="text-center text-muted mt-4 small">
            © <?= date('Y') ?> MPP CONNECT. All Rights Reserved.
        </footer>

    </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
