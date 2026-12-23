
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

date_default_timezone_set('Asia/Kuala_Lumpur');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$success = '';
$error = '';

/* CREATE PAYMENT */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_payment'])) {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please try again.";
    } else {
        $type = $_POST['booking_type'] ?? '';
        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);

        if (
            !in_array($type, ['equipment', 'room'], true) ||
            !$bookingId ||
            $amount === false ||
            $amount <= 0
        ) {
            $error = "Please enter valid payment information.";
        } else {
            try {
                $pdo->beginTransaction();

                if ($type === 'equipment') {

                    $stmt = $pdo->prepare("
                        SELECT ib.item_booking_id, ib.quantity,
                               i.rental_fee, i.deposit
                        FROM item_bookings ib
                        INNER JOIN items i ON ib.item_id = i.item_id
                        WHERE ib.item_booking_id = ?
                        AND ib.booking_status = 'approved'
                        FOR UPDATE
                    ");

                    $stmt->execute([$bookingId]);
                    $booking = $stmt->fetch();

                    if (!$booking) {
                        throw new Exception("Approved equipment booking not found.");
                    }

                    $check = $pdo->prepare("
                        SELECT payment_id
                        FROM payments
                        WHERE item_booking_id = ?
                    ");

                    $check->execute([$bookingId]);

                    if ($check->fetch()) {
                        throw new Exception("Payment record already exists for this booking.");
                    }

                    $itemBookingId = $bookingId;
                    $roomBookingId = null;

                } else {

                    $stmt = $pdo->prepare("
                        SELECT room_booking_id
                        FROM room_bookings
                        WHERE room_booking_id = ?
                        AND booking_status = 'approved'
                        FOR UPDATE
                    ");

                    $stmt->execute([$bookingId]);
                    $booking = $stmt->fetch();

                    if (!$booking) {
                        throw new Exception("Approved room booking not found.");
                    }

                    $check = $pdo->prepare("
                        SELECT payment_id
                        FROM payments
                        WHERE room_booking_id = ?
                    ");

                    $check->execute([$bookingId]);

                    if ($check->fetch()) {
                        throw new Exception("Payment record already exists for this booking.");
                    }

                    $itemBookingId = null;
                    $roomBookingId = $bookingId;
                }

                $insert = $pdo->prepare("
                    INSERT INTO payments
                    (
                        item_booking_id,
                        room_booking_id,
                        amount,
                        payment_method,
                        payment_status
                    )
                    VALUES (?, ?, ?, 'DuitNow QR', 'pending')
                ");

                $insert->execute([
                    $itemBookingId,
                    $roomBookingId,
                    $amount
                ]);

                $pdo->commit();

                header("Location: payments.php?created=1");
                exit;

            } catch (Exception $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = $ex->getMessage();
            }
        }
    }
}

/* SUCCESS MESSAGE */
if (isset($_GET['created'])) {
    $success = "Payment record created successfully.";
}

/* PAYMENT STATISTICS */
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(payment_status = 'pending') AS pending,
        SUM(payment_status = 'receipt_submitted') AS submitted,
        SUM(payment_status = 'verified') AS verified,
        SUM(payment_status = 'rejected') AS rejected
    FROM payments
")->fetch();

/* APPROVED EQUIPMENT BOOKINGS WITHOUT PAYMENT */
$equipmentBookings = $pdo->query("
    SELECT
        ib.item_booking_id,
        ib.student_name,
        ib.student_id,
        ib.quantity,
        ib.booking_date,
        ib.return_date,
        i.item_name,
        i.rental_fee,
        i.deposit,
        (
            (COALESCE(i.rental_fee, 0) + COALESCE(i.deposit, 0))
            * ib.quantity
        ) AS suggested_amount
    FROM item_bookings ib
    INNER JOIN items i ON ib.item_id = i.item_id
    LEFT JOIN payments p
        ON p.item_booking_id = ib.item_booking_id
    WHERE ib.booking_status = 'approved'
    AND p.payment_id IS NULL
    ORDER BY ib.created_at DESC
")->fetchAll();

/* APPROVED ROOM BOOKINGS WITHOUT PAYMENT */
$roomBookings = $pdo->query("
    SELECT
        rb.room_booking_id,
        rb.student_name,
        rb.student_id,
        rb.booking_date,
        rb.start_time,
        rb.end_time,
        r.room_name
    FROM room_bookings rb
    INNER JOIN rooms r ON rb.room_id = r.room_id
    LEFT JOIN payments p
        ON p.room_booking_id = rb.room_booking_id
    WHERE rb.booking_status = 'approved'
    AND p.payment_id IS NULL
    ORDER BY rb.created_at DESC
")->fetchAll();

/* ALL PAYMENT RECORDS */
$payments = $pdo->query("
    SELECT
        p.*,
        COALESCE(
            NULLIF(ib.student_name, ''),
            NULLIF(rb.student_name, ''),
            'Unknown Student'
        ) AS student_name,
        COALESCE(
            NULLIF(ib.student_id, ''),
            NULLIF(rb.student_id, ''),
            '-'
        ) AS student_id,
        COALESCE(i.item_name, r.room_name) AS booking_name,
        CASE
            WHEN p.item_booking_id IS NOT NULL THEN 'Equipment'
            WHEN p.room_booking_id IS NOT NULL THEN 'Room'
            ELSE 'Unknown'
        END AS booking_type,
        pr.receipt_file,
        pr.uploaded_at
    FROM payments p
    LEFT JOIN item_bookings ib
        ON p.item_booking_id = ib.item_booking_id
    LEFT JOIN items i
        ON ib.item_id = i.item_id
    LEFT JOIN room_bookings rb
        ON p.room_booking_id = rb.room_booking_id
    LEFT JOIN rooms r
        ON rb.room_id = r.room_id
    LEFT JOIN payment_receipts pr
        ON pr.receipt_id = (
            SELECT MAX(pr2.receipt_id)
            FROM payment_receipts pr2
            WHERE pr2.payment_id = p.payment_id
        )
    ORDER BY p.created_at DESC
")->fetchAll();

/* PAYMENT STATUS BADGE */
function paymentBadge($status) {

    $classes = [
        'pending' => 'bg-warning text-dark',
        'receipt_submitted' => 'bg-info text-dark',
        'verified' => 'bg-success',
        'rejected' => 'bg-danger',
        'refunded' => 'bg-secondary'
    ];

    $labels = [
        'pending' => 'Pending',
        'receipt_submitted' => 'Receipt Submitted',
        'verified' => 'Verified',
        'rejected' => 'Rejected',
        'refunded' => 'Refunded'
    ];

    $class = $classes[$status] ?? 'bg-secondary';
    $label = $labels[$status] ?? $status;

    return '<span class="badge ' . $class . '">' . e($label) . '</span>';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Management | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .page-heading {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
        }

        .payment-card {
            background: white;
            border: 1px solid #e8eeee;
            border-radius: 14px;
            padding: 22px;
            height: 100%;
        }

        .table th {
            white-space: nowrap;
            color: #718387;
            font-size: 13px;
        }

        .table td {
            vertical-align: middle;
            font-size: 14px;
        }

        .btn-primary-custom {
            background: #0A5765;
            color: white;
            border: none;
        }

        .btn-primary-custom:hover {
            background: #08434D;
            color: white;
        }

        .section-title {
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
        }
    </style>
</head>

<body>

<div class="admin-wrapper">

    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <main class="main-content">

        <div class="topbar">
            <h4>Payment Management</h4>

            <div class="admin-profile">
                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>
                <span><?= e($_SESSION['admin_name'] ?? 'Administrator') ?></span>
            </div>
        </div>

        <h3 class="page-heading mb-2">Payments</h3>

        <p class="text-muted mb-4">
            Manage booking payments and student payment receipts.
        </p>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-md">
                <div class="payment-card">
                    <p class="text-muted mb-1">Total Payments</p>
                    <h3><?= (int)($stats['total'] ?? 0) ?></h3>
                </div>
            </div>

            <div class="col-md">
                <div class="payment-card">
                    <p class="text-muted mb-1">Pending</p>
                    <h3><?= (int)($stats['pending'] ?? 0) ?></h3>
                </div>
            </div>

            <div class="col-md">
                <div class="payment-card">
                    <p class="text-muted mb-1">Receipts Submitted</p>
                    <h3><?= (int)($stats['submitted'] ?? 0) ?></h3>
                </div>
            </div>

            <div class="col-md">
                <div class="payment-card">
                    <p class="text-muted mb-1">Verified</p>
                    <h3><?= (int)($stats['verified'] ?? 0) ?></h3>
                </div>
            </div>

            <div class="col-md">
                <div class="payment-card">
                    <p class="text-muted mb-1">Rejected</p>
                    <h3><?= (int)($stats['rejected'] ?? 0) ?></h3>
                </div>
            </div>

        </div>

        <!-- CREATE EQUIPMENT PAYMENT -->
        <div class="payment-card mb-4">

            <h5 class="section-title mb-3">
                <i class="bi bi-box-seam me-2"></i>
                Create Equipment Payment
            </h5>

            <?php if (empty($equipmentBookings)): ?>

                <p class="text-muted mb-0">
                    No approved equipment bookings waiting for payment records.
                </p>

            <?php else: ?>

                <form method="POST">

                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="create_payment" value="1">
                    <input type="hidden" name="booking_type" value="equipment">

                    <div class="row g-3 align-items-end">

                        <div class="col-md-7">
                            <label class="form-label">
                                Approved Equipment Booking
                            </label>

                            <select name="booking_id" id="equipmentBooking" class="form-select" required>

                                <option value="">Select booking</option>

                                <?php foreach ($equipmentBookings as $booking): ?>

                                    <option
                                        value="<?= (int)$booking['item_booking_id'] ?>"
                                        data-amount="<?= e($booking['suggested_amount']) ?>"
                                    >
                                        #<?= (int)$booking['item_booking_id'] ?>
                                        - <?= e($booking['student_name']) ?>
                                        - <?= e($booking['item_name']) ?>
                                        (<?= (int)$booking['quantity'] ?> unit)
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Amount (RM)</label>

                            <input
                                type="number"
                                name="amount"
                                id="equipmentAmount"
                                class="form-control"
                                min="0.01"
                                step="0.01"
                                required
                                placeholder="0.00"
                            >
                        </div>

                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary-custom w-100">
                                <i class="bi bi-plus-circle me-1"></i>
                                Create
                            </button>
                        </div>

                    </div>

                    <small class="text-muted">
                        Suggested amount = (rental fee + deposit) × quantity.
                        Admin can adjust the amount before creating the payment.
                    </small>

                </form>

            <?php endif; ?>

        </div>

        <!-- CREATE ROOM PAYMENT -->
        <div class="payment-card mb-4">

            <h5 class="section-title mb-3">
                <i class="bi bi-door-open me-2"></i>
                Create Room Payment
            </h5>

            <?php if (empty($roomBookings)): ?>

                <p class="text-muted mb-0">
                    No approved room bookings waiting for payment records.
                </p>

            <?php else: ?>

                <form method="POST">

                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="create_payment" value="1">
                    <input type="hidden" name="booking_type" value="room">

                    <div class="row g-3 align-items-end">

                        <div class="col-md-5">
                            <label class="form-label">
                                Approved Room Booking
                            </label>

                            <select name="booking_id" class="form-select" required>

                                <option value="">Select booking</option>

                                <?php foreach ($roomBookings as $booking): ?>

                                    <option value="<?= (int)$booking['room_booking_id'] ?>">
                                        #<?= (int)$booking['room_booking_id'] ?>
                                        - <?= e($booking['student_name']) ?>
                                        - <?= e($booking['room_name']) ?>
                                        - <?= e($booking['booking_date']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label">Amount (RM)</label>

                            <input
                                type="number"
                                name="amount"
                                class="form-control"
                                min="0.01"
                                step="0.01"
                                required
                                placeholder="Enter room booking charge"
                            >
                        </div>

                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary-custom w-100">
                                <i class="bi bi-plus-circle me-1"></i>
                                Create
                            </button>
                        </div>

                    </div>

                    <small class="text-muted">
                        Room booking charges are entered manually by the admin.
                    </small>

                </form>

            <?php endif; ?>

        </div>

        <!-- PAYMENT RECORDS -->
        <div class="payment-card">

            <h5 class="section-title mb-3">
                All Payment Records
            </h5>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student</th>
                            <th>Booking</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Receipt</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($payments)): ?>

                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No payment records found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td>
                                    #<?= (int)$payment['payment_id'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($payment['student_name']) ?>
                                    </strong>
                                    <br>
                                    <small class="text-muted">
                                        <?= e($payment['student_id']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= e($payment['booking_name']) ?>
                                </td>

                                <td>
                                    <?= e($payment['booking_type']) ?>
                                </td>

                                <td>
                                    <strong>
                                        RM <?= number_format((float)$payment['amount'], 2) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($payment['payment_method']) ?>
                                </td>

                                <td>

                                    <?php if (!empty($payment['receipt_file'])): ?>

                                        <span class="text-success">
                                            <i class="bi bi-file-earmark-check"></i>
                                            Uploaded
                                        </span>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Not uploaded
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= paymentBadge($payment['payment_status']) ?>
                                </td>

                                <td>
                                    <small>
                                        <?= e($payment['created_at']) ?>
                                    </small>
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

<script>
const equipmentBooking = document.getElementById('equipmentBooking');
const equipmentAmount = document.getElementById('equipmentAmount');

if (equipmentBooking && equipmentAmount) {

    equipmentBooking.addEventListener('change', function () {

        const selected = this.options[this.selectedIndex];
        const amount = selected.getAttribute('data-amount');

        equipmentAmount.value = amount !== null
            ? Number(amount).toFixed(2)
            : '';

    });

}
</script>

</body>
</html>
