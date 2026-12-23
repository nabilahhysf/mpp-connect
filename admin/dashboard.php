
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

$adminName = $_SESSION['admin_name'] ?? 'Administrator';

// =====================================
// DASHBOARD STATISTICS
// =====================================

// Total equipment stock
$totalItems = (int) $pdo->query("
    SELECT COALESCE(SUM(quantity), 0)
    FROM items
")->fetchColumn();

// Total equipment bookings
$totalItemBookings = (int) $pdo->query("
    SELECT COUNT(*)
    FROM item_bookings
")->fetchColumn();

// Total room bookings
$totalRoomBookings = (int) $pdo->query("
    SELECT COUNT(*)
    FROM room_bookings
")->fetchColumn();

// Total complaints
$totalComplaints = (int) $pdo->query("
    SELECT COUNT(*)
    FROM complaints
")->fetchColumn();

// Pending item bookings
$pendingBookings = (int) $pdo->query("
    SELECT COUNT(*)
    FROM item_bookings
    WHERE booking_status = 'pending'
")->fetchColumn();

// Pending room bookings
$pendingRooms = (int) $pdo->query("
    SELECT COUNT(*)
    FROM room_bookings
    WHERE booking_status = 'pending'
")->fetchColumn();

// =====================================
// RECENT EQUIPMENT BOOKINGS
// =====================================

$recentBookings = $pdo->query("
    SELECT
        ib.item_booking_id,
        ib.booking_date,
        ib.return_date,
        ib.quantity,
        ib.booking_status,
        COALESCE(
            NULLIF(ib.student_name, ''),
            u.full_name,
            'Unknown Student'
        ) AS student_name,
        i.item_name
    FROM item_bookings ib
    LEFT JOIN users u
        ON ib.user_id = u.user_id
    INNER JOIN items i
        ON ib.item_id = i.item_id
    ORDER BY ib.created_at DESC
    LIMIT 5
")->fetchAll();

// =====================================
// STATUS BADGE
// =====================================

function statusBadge($status) {

    $status = strtolower($status);

    $classes = [
        'pending' => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
        'cancelled' => 'secondary',
        'completed' => 'primary'
    ];

    $class = $classes[$status] ?? 'secondary';

    return '<span class="badge text-bg-' . $class . '">' .
        htmlspecialchars(ucwords(str_replace('_', ' ', $status))) .
        '</span>';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | MPP CONNECT</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Admin CSS -->
    <link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>

<div class="admin-wrapper">

    <!-- =================================
         SHARED ADMIN SIDEBAR
    ================================== -->

    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>


    <!-- =================================
         MAIN CONTENT
    ================================== -->

    <main class="main-content">

        <!-- TOPBAR -->
        <div class="topbar">

            <div>

                <h4>Dashboard</h4>

                <small class="text-muted">
                    MPP CONNECT Administration
                </small>

            </div>

            <div class="admin-profile">

                <div class="text-end">

                    <strong>
                        <?= htmlspecialchars($adminName) ?>
                    </strong>

                    <div class="text-muted small">
                        Administrator
                    </div>

                </div>

                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

            </div>

        </div>


        <!-- WELCOME CARD -->
        <section class="welcome-card">

            <h3>
                Welcome back,
                <?= htmlspecialchars($adminName) ?>!
            </h3>

            <p class="mb-0">
                Manage student services and MPP operations
                through your administration dashboard.
            </p>

        </section>


        <!-- =================================
             STATISTICS
        ================================== -->

        <div class="row g-4 mb-4">

            <!-- TOTAL EQUIPMENT -->
            <div class="col-12 col-sm-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-box-seam"></i>
                    </div>

                    <h3>
                        <?= number_format($totalItems) ?>
                    </h3>

                    <p>Total Equipment Stock</p>

                </div>

            </div>


            <!-- EQUIPMENT BOOKINGS -->
            <div class="col-12 col-sm-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-calendar-check"></i>
                    </div>

                    <h3>
                        <?= number_format($totalItemBookings) ?>
                    </h3>

                    <p>Equipment Bookings</p>

                </div>

            </div>


            <!-- ROOM BOOKINGS -->
            <div class="col-12 col-sm-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-door-open"></i>
                    </div>

                    <h3>
                        <?= number_format($totalRoomBookings) ?>
                    </h3>

                    <p>Room Bookings</p>

                </div>

            </div>


            <!-- COMPLAINTS -->
            <div class="col-12 col-sm-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-chat-left-text"></i>
                    </div>

                    <h3>
                        <?= number_format($totalComplaints) ?>
                    </h3>

                    <p>Total Complaints</p>

                </div>

            </div>

        </div>


        <!-- =================================
             PENDING APPROVALS
        ================================== -->

        <div class="row g-4 mb-4">

            <!-- PENDING ITEM BOOKINGS -->
            <div class="col-md-6">

                <div class="content-card">

                    <h5>Pending Item Bookings</h5>

                    <h2 class="fw-bold mt-3" style="color:#0A5765;">
                        <?= number_format($pendingBookings) ?>
                    </h2>

                    <p class="text-muted mb-0">
                        Equipment bookings awaiting approval.
                    </p>

                </div>

            </div>


            <!-- PENDING ROOM BOOKINGS -->
            <div class="col-md-6">

                <div class="content-card">

                    <h5>Pending Room Bookings</h5>

                    <h2 class="fw-bold mt-3" style="color:#0A5765;">
                        <?= number_format($pendingRooms) ?>
                    </h2>

                    <p class="text-muted mb-0">
                        Room reservations awaiting approval.
                    </p>

                </div>

            </div>

        </div>


        <!-- =================================
             RECENT EQUIPMENT BOOKINGS
        ================================== -->

        <div class="content-card">

            <div class="d-flex justify-content-between align-items-center mb-4">

                <div>

                    <h5 class="mb-1">
                        Recent Equipment Bookings
                    </h5>

                    <small class="text-muted">
                        Latest five booking records
                    </small>

                </div>

                <a href="item-bookings.php" class="btn btn-outline-primary btn-sm">
                    View All
                </a>

            </div>


            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>

                        <tr>
                            <th>Student</th>
                            <th>Equipment</th>
                            <th>Quantity</th>
                            <th>Booking Date</th>
                            <th>Status</th>
                        </tr>

                    </thead>


                    <tbody>

                    <?php if (empty($recentBookings)): ?>

                        <tr>

                            <td colspan="5" class="text-center text-muted py-4">

                                No booking records available yet.

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($recentBookings as $booking): ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($booking['student_name']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($booking['item_name']) ?>
                                </td>

                                <td>
                                    <?= (int) $booking['quantity'] ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($booking['booking_date']) ?>
                                </td>

                                <td>
                                    <?= statusBadge($booking['booking_status']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- FOOTER -->
        <footer class="text-center text-muted mt-4 small">

            © <?= date('Y') ?> MPP CONNECT. All Rights Reserved.

        </footer>

    </main>

</div>

</body>
</html>
