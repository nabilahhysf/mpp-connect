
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

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

// Handle approve / reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Invalid request. Please refresh the page.";

    } elseif (!$bookingId || !in_array($action, ['approve', 'reject'], true)) {
        $error = "Invalid booking request.";

    } else {

        try {

            if ($action === 'reject') {

                $stmt = $pdo->prepare("
                    UPDATE item_bookings
                    SET booking_status = 'rejected'
                    WHERE item_booking_id = :id
                      AND booking_status = 'pending'
                ");

                $stmt->execute(['id' => $bookingId]);

                if ($stmt->rowCount() > 0) {
                    $success = "Booking successfully rejected.";
                } else {
                    $error = "Booking not found or has already been processed.";
                }

            } else {

                $pdo->beginTransaction();

                $bookingStmt = $pdo->prepare("
                    SELECT
                        ib.item_booking_id,
                        ib.item_id,
                        ib.quantity,
                        ib.booking_date,
                        ib.return_date,
                        ib.booking_status,
                        i.quantity AS total_stock,
                        i.item_status,
                        i.item_name
                    FROM item_bookings ib
                    INNER JOIN items i
                        ON ib.item_id = i.item_id
                    WHERE ib.item_booking_id = :id
                    FOR UPDATE
                ");

                $bookingStmt->execute(['id' => $bookingId]);
                $booking = $bookingStmt->fetch();

                if (!$booking) {
                    throw new Exception("Booking record not found.");
                }

                if ($booking['booking_status'] !== 'pending') {
                    throw new Exception("This booking has already been processed.");
                }

                // Lock item stock
                $lockStmt = $pdo->prepare("
                    SELECT item_id
                    FROM items
                    WHERE item_id = :item_id
                    FOR UPDATE
                ");

                $lockStmt->execute([
                    'item_id' => $booking['item_id']
                ]);

                if ($booking['item_status'] !== 'available') {
                    throw new Exception("This equipment is currently unavailable.");
                }

                // Check overlapping reservations
                $reservedStmt = $pdo->prepare("
                    SELECT COALESCE(SUM(quantity), 0)
                    FROM item_bookings
                    WHERE item_id = :item_id
                      AND booking_status IN ('pending', 'approved')
                      AND item_booking_id <> :booking_id
                      AND booking_date <= :return_date
                      AND return_date >= :booking_date
                ");

                $reservedStmt->execute([
                    'item_id' => $booking['item_id'],
                    'booking_id' => $bookingId,
                    'return_date' => $booking['return_date'],
                    'booking_date' => $booking['booking_date']
                ]);

                $reserved = (int)$reservedStmt->fetchColumn();

                $available = (int)$booking['total_stock'] - $reserved;

                if ((int)$booking['quantity'] > $available) {
                    throw new Exception(
                        "Insufficient available stock for this booking. "
                        . "Available quantity: " . max(0, $available)
                    );
                }

                // Approve booking
                $updateStmt = $pdo->prepare("
                    UPDATE item_bookings
                    SET booking_status = 'approved'
                    WHERE item_booking_id = :id
                      AND booking_status = 'pending'
                ");

                $updateStmt->execute(['id' => $bookingId]);

                if ($updateStmt->rowCount() !== 1) {
                    throw new Exception("Unable to approve this booking.");
                }

                $pdo->commit();

                $success = "Booking successfully approved.";
            }

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());
            $error = "A database error occurred. Please try again.";

        } catch (Exception $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex->getMessage();
        }
    }
}

// Search and filters
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$allowedStatuses = [
    'pending',
    'approved',
    'rejected',
    'cancelled'
];

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        ib.student_name LIKE :name_search
        OR ib.student_id LIKE :id_search
        OR ib.phone LIKE :phone_search
        OR ib.email LIKE :email_search
        OR i.item_name LIKE :item_search
    )";

    $keyword = "%{$search}%";

    $params['name_search'] = $keyword;
    $params['id_search'] = $keyword;
    $params['phone_search'] = $keyword;
    $params['email_search'] = $keyword;
    $params['item_search'] = $keyword;
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = "ib.booking_status = :status";
    $params['status'] = $statusFilter;
}

$whereSQL = '';

if (!empty($where)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $where);
}

// Statistics
$totalBookings = (int)$pdo->query("
    SELECT COUNT(*) FROM item_bookings
")->fetchColumn();

$pendingBookings = (int)$pdo->query("
    SELECT COUNT(*) FROM item_bookings
    WHERE booking_status = 'pending'
")->fetchColumn();

$approvedBookings = (int)$pdo->query("
    SELECT COUNT(*) FROM item_bookings
    WHERE booking_status = 'approved'
")->fetchColumn();

$rejectedBookings = (int)$pdo->query("
    SELECT COUNT(*) FROM item_bookings
    WHERE booking_status = 'rejected'
")->fetchColumn();

// Booking list
$listSQL = "
    SELECT
        ib.item_booking_id,
        ib.student_name,
        ib.student_id,
        ib.phone,
        ib.email,
        ib.quantity,
        ib.booking_date,
        ib.return_date,
        ib.purpose,
        ib.booking_status,
        ib.created_at,
        COALESCE(
            NULLIF(ib.student_name, ''),
            u.full_name,
            'Unknown Student'
        ) AS display_name,
        COALESCE(
            NULLIF(ib.student_id, ''),
            u.student_id,
            '-'
        ) AS display_student_id,
        i.item_name,
        i.rental_fee,
        i.deposit,
        c.category_name
    FROM item_bookings ib
    LEFT JOIN users u
        ON ib.user_id = u.user_id
    INNER JOIN items i
        ON ib.item_id = i.item_id
    LEFT JOIN item_categories c
        ON i.category_id = c.category_id
    $whereSQL
    ORDER BY ib.created_at DESC
";

$listStmt = $pdo->prepare($listSQL);
$listStmt->execute($params);
$bookings = $listStmt->fetchAll();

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

$adminName = $_SESSION['admin_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Item Bookings | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .booking-detail {
            min-width: 180px;
        }

        .booking-actions {
            min-width: 160px;
        }

        .stat-card {
            min-height: 130px;
        }

        .filter-card {
            background: white;
            border: 1px solid #E8EEEE;
            border-radius: 14px;
            padding: 20px;
        }

        .btn-teal {
            background: #0A5765;
            color: white;
        }

        .btn-teal:hover {
            background: #08434D;
            color: white;
        }

        .student-info {
            font-size: 13px;
            color: #718387;
        }
    </style>
</head>

<body>

<div class="admin-wrapper">

    <!-- SHARED SIDEBAR -->
    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="topbar">

            <div>
                <h4>Item Bookings</h4>
                <small class="text-muted">
                    Manage equipment borrowing requests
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

        <!-- ALERTS -->
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-1"></i>
                <?= e($success) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-circle me-1"></i>
                <?= e($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- PAGE HEADING -->
        <div class="mb-4">
            <h5 class="fw-bold mb-1">Equipment Booking Management</h5>
            <p class="text-muted mb-0">
                Review and manage student equipment borrowing requests.
            </p>
        </div>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-collection"></i>
                    </div>
                    <h3><?= number_format($totalBookings) ?></h3>
                    <p>Total Bookings</p>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <h3><?= number_format($pendingBookings) ?></h3>
                    <p>Pending Bookings</p>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <h3><?= number_format($approvedBookings) ?></h3>
                    <p>Approved Bookings</p>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-x-circle"></i>
                    </div>
                    <h3><?= number_format($rejectedBookings) ?></h3>
                    <p>Rejected Bookings</p>
                </div>
            </div>

        </div>

        <!-- SEARCH AND FILTER -->
        <div class="filter-card mb-4">

            <form method="GET" class="row g-3">

                <div class="col-md-7">
                    <label class="form-label fw-semibold">
                        Search Booking
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search student, matric number, phone or equipment..."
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

                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-teal w-100">
                        <i class="bi bi-search me-1"></i>
                        Search
                    </button>
                </div>

            </form>

        </div>

        <!-- BOOKING TABLE -->
        <div class="content-card">

            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">

                <div>
                    <h5 class="mb-1">Equipment Booking Records</h5>
                    <small class="text-muted">
                        <?= count($bookings) ?> record(s) found
                    </small>
                </div>

                <a href="item-bookings.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-clockwise"></i>
                    Reset
                </a>

            </div>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Student Information</th>
                            <th>Equipment</th>
                            <th>Quantity</th>
                            <th>Loan Period</th>
                            <th>Purpose</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($bookings)): ?>

                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                No equipment booking records found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($bookings as $booking): ?>

                            <tr>

                                <td class="booking-detail">
                                    <strong>
                                        <?= e($booking['display_name']) ?>
                                    </strong>

                                    <div class="student-info mt-1">
                                        <?= e($booking['display_student_id']) ?>
                                    </div>

                                    <div class="student-info">
                                        <?= e($booking['phone'] ?: '-') ?>
                                    </div>

                                    <div class="student-info">
                                        <?= e($booking['email'] ?: '-') ?>
                                    </div>
                                </td>

                                <td class="booking-detail">
                                    <strong>
                                        <?= e($booking['item_name']) ?>
                                    </strong>

                                    <div class="student-info">
                                        <?= e($booking['category_name'] ?? 'General') ?>
                                    </div>
                                </td>

                                <td>
                                    <?= (int)$booking['quantity'] ?>
                                </td>

                                <td class="booking-detail">
                                    <div>
                                        <strong>Borrow:</strong>
                                        <?= e($booking['booking_date']) ?>
                                    </div>

                                    <div>
                                        <strong>Return:</strong>
                                        <?= e($booking['return_date']) ?>
                                    </div>
                                </td>

                                <td class="booking-detail">
                                    <?= e($booking['purpose'] ?: '-') ?>
                                </td>

                                <td>
                                    <?= statusBadge($booking['booking_status']) ?>
                                </td>

                                <td class="booking-actions">

                                    <?php if ($booking['booking_status'] === 'pending'): ?>

                                        <form method="POST" class="mb-2"
                                              onsubmit="return confirm('Approve this equipment booking?');">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($_SESSION['csrf_token']) ?>">

                                            <input type="hidden"
                                                   name="booking_id"
                                                   value="<?= (int)$booking['item_booking_id'] ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="approve">

                                            <button type="submit"
                                                    class="btn btn-success btn-sm w-100">
                                                <i class="bi bi-check-lg"></i>
                                                Approve
                                            </button>
                                        </form>

                                        <form method="POST"
                                              onsubmit="return confirm('Reject this equipment booking?');">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($_SESSION['csrf_token']) ?>">

                                            <input type="hidden"
                                                   name="booking_id"
                                                   value="<?= (int)$booking['item_booking_id'] ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="reject">

                                            <button type="submit"
                                                    class="btn btn-outline-danger btn-sm w-100">
                                                <i class="bi bi-x-lg"></i>
                                                Reject
                                            </button>
                                        </form>

                                    <?php else: ?>

                                        <span class="text-muted small">
                                            Processed
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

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
