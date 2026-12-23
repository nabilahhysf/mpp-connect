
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
$error = '';

/* VERIFY OR REJECT PAYMENT */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $error = "Invalid security token.";
    } else {

        $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
        $action = $_POST['action'] ?? '';

        if (!$paymentId || !in_array($action, ['verify', 'reject'], true)) {
            $error = "Invalid payment information.";
        } else {

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT payment_id, payment_status
                    FROM payments
                    WHERE payment_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$paymentId]);
                $payment = $stmt->fetch();

                if (!$payment || $payment['payment_status'] !== 'receipt_submitted') {
                    throw new Exception(
                        "Payment not found or receipt has already been processed."
                    );
                }

                $newStatus = $action === 'verify' ? 'verified' : 'rejected';

                $update = $pdo->prepare("
                    UPDATE payments
                    SET
                        payment_status = ?,
                        verified_by = ?,
                        verified_at = NOW()
                    WHERE payment_id = ?
                ");

                $update->execute([
                    $newStatus,
                    $_SESSION['admin_id'],
                    $paymentId
                ]);

                $pdo->commit();

                header("Location: verify-payment.php?result=" . $newStatus);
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
$success = '';

if (($_GET['result'] ?? '') === 'verified') {
    $success = "Payment successfully verified.";
} elseif (($_GET['result'] ?? '') === 'rejected') {
    $success = "Payment receipt has been rejected.";
}

/* PAYMENT RECORDS WITH LATEST RECEIPT */
$stmt = $pdo->query("
    SELECT
        p.payment_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.created_at,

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

        pr.receipt_id,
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

    WHERE pr.receipt_id IS NOT NULL

    ORDER BY pr.uploaded_at DESC
");

$payments = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Verify Payments | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .page-heading {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
        }

        .content-card {
            background: white;
            border: 1px solid #E8EEEE;
            border-radius: 14px;
            padding: 22px;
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

    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <main class="main-content">

        <div class="topbar">
            <h4>Verify Payments</h4>

            <div class="admin-profile">
                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>
                <span>Administrator</span>
            </div>
        </div>

        <h3 class="page-heading mb-2">Payment Verification</h3>

        <p class="text-muted mb-4">
            Review student payment receipts and verify submitted payments.
        </p>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle me-2"></i>
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <div class="content-card">

            <h5 class="mb-3">Submitted Payment Receipts</h5>

            <div class="table-responsive">

                <table class="table table-hover">

                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Student</th>
                            <th>Booking</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Receipt</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($payments)): ?>

                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No payment receipts have been submitted yet.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td>
                                    #<?= (int)$payment['payment_id'] ?>
                                </td>

                                <td>
                                    <strong><?= e($payment['student_name']) ?></strong><br>
                                    <small class="text-muted">
                                        <?= e($payment['student_id']) ?>
                                    </small>
                                </td>

                                <td><?= e($payment['booking_name']) ?></td>

                                <td><?= e($payment['booking_type']) ?></td>

                                <td>
                                    RM <?= number_format((float)$payment['amount'], 2) ?>
                                </td>

                                <td>
                                    <a
                                        href="view-payment-receipt.php?id=<?= (int)$payment['receipt_id'] ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="btn btn-sm btn-outline-primary"
                                    >
                                        <i class="bi bi-eye me-1"></i>
                                        View Receipt
                                    </a>

                                    <br>

                                    <small class="text-muted">
                                        <?= e($payment['uploaded_at']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?php if ($payment['payment_status'] === 'receipt_submitted'): ?>

                                        <span class="badge bg-info text-dark">
                                            Receipt Submitted
                                        </span>

                                    <?php elseif ($payment['payment_status'] === 'verified'): ?>

                                        <span class="badge bg-success">
                                            Verified
                                        </span>

                                    <?php elseif ($payment['payment_status'] === 'rejected'): ?>

                                        <span class="badge bg-danger">
                                            Rejected
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            <?= e($payment['payment_status']) ?>
                                        </span>

                                    <?php endif; ?>
                                </td>

                                <td>

                                    <?php if ($payment['payment_status'] === 'receipt_submitted'): ?>

                                        <div class="d-flex gap-2">

                                            <form
                                                method="POST"
                                                onsubmit="return confirm('Verify this payment?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($csrfToken) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="payment_id"
                                                    value="<?= (int)$payment['payment_id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="verify"
                                                >

                                                <button type="submit" class="btn btn-sm btn-success">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>

                                            </form>

                                            <form
                                                method="POST"
                                                onsubmit="return confirm('Reject this receipt?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($csrfToken) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="payment_id"
                                                    value="<?= (int)$payment['payment_id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="reject"
                                                >

                                                <button type="submit" class="btn btn-sm btn-danger">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>

                                            </form>

                                        </div>

                                    <?php else: ?>

                                        <span class="text-muted">Processed</span>

                                    <?php endif; ?>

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

</body>
</html>
