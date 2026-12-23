
<?php
session_start();

require_once __DIR__ . '/config/database.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$error = '';
$success = '';
$payments = [];

$bookingType = $_POST['booking_type'] ?? $_GET['type'] ?? '';
$studentId = trim($_POST['student_id'] ?? $_GET['student_id'] ?? '');
$phone = trim($_POST['phone'] ?? $_GET['phone'] ?? '');
$bookingDate = $_POST['booking_date'] ?? $_GET['booking_date'] ?? '';

$allowedTypes = ['equipment', 'room'];

/* VALIDATE BOOKING DATE */
function validBookingDate($date) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $parts = explode('-', $date);

    return checkdate(
        (int)$parts[1],
        (int)$parts[2],
        (int)$parts[0]
    );
}

/* FIND APPROVED BOOKINGS WITH PAYMENT RECORDS */
function findPayments($pdo, $type, $studentId, $phone, $bookingDate) {

    if ($type === 'equipment') {

        $sql = "
            SELECT
                p.payment_id,
                p.amount,
                p.payment_method,
                p.payment_status,
                p.created_at,

                ib.item_booking_id AS booking_id,
                ib.student_name,
                ib.student_id,
                ib.phone,
                ib.booking_date,
                ib.return_date,
                ib.quantity,
                ib.booking_status,

                i.item_name AS booking_name,

                'Equipment' AS booking_type

            FROM payments p

            INNER JOIN item_bookings ib
                ON p.item_booking_id = ib.item_booking_id

            INNER JOIN items i
                ON ib.item_id = i.item_id

            WHERE ib.student_id = ?
            AND ib.phone = ?
            AND ib.booking_date = ?
            AND ib.booking_status = 'approved'

            ORDER BY p.payment_id DESC
        ";

    } else {

        $sql = "
            SELECT
                p.payment_id,
                p.amount,
                p.payment_method,
                p.payment_status,
                p.created_at,

                rb.room_booking_id AS booking_id,
                rb.student_name,
                rb.student_id,
                rb.phone,
                rb.booking_date,
                rb.start_time,
                rb.end_time,
                rb.total_users,
                rb.booking_status,

                r.room_name AS booking_name,

                'Room' AS booking_type

            FROM payments p

            INNER JOIN room_bookings rb
                ON p.room_booking_id = rb.room_booking_id

            INNER JOIN rooms r
                ON rb.room_id = r.room_id

            WHERE rb.student_id = ?
            AND rb.phone = ?
            AND rb.booking_date = ?
            AND rb.booking_status = 'approved'

            ORDER BY p.payment_id DESC
        ";
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $studentId,
        $phone,
        $bookingDate
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* SEARCH APPROVED BOOKINGS */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['lookup_payment'])
) {

    if (!hash_equals(
        $csrfToken,
        $_POST['csrf_token'] ?? ''
    )) {

        $error = 'Invalid security token. Please refresh the page.';

    } elseif (
        !in_array($bookingType, $allowedTypes, true) ||
        $studentId === '' ||
        $phone === '' ||
        !validBookingDate($bookingDate)
    ) {

        $error = 'Please complete all search fields correctly.';

    } else {

        $payments = findPayments(
            $pdo,
            $bookingType,
            $studentId,
            $phone,
            $bookingDate
        );

        if (empty($payments)) {
            $error = 'No approved payment records were found. Please check your details or contact the MPP office.';
        }
    }
}

/* UPLOAD PAYMENT RECEIPT */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['upload_receipt'])
) {

    $paymentId = filter_input(
        INPUT_POST,
        'payment_id',
        FILTER_VALIDATE_INT
    );

    if (!hash_equals(
        $csrfToken,
        $_POST['csrf_token'] ?? ''
    )) {

        $error = 'Invalid security token. Please refresh the page.';

    } elseif (
        !in_array($bookingType, $allowedTypes, true) ||
        !$paymentId ||
        $studentId === '' ||
        $phone === '' ||
        !validBookingDate($bookingDate)
    ) {

        $error = 'Invalid payment information.';

    } else {

        $payments = findPayments(
            $pdo,
            $bookingType,
            $studentId,
            $phone,
            $bookingDate
        );

        $payment = null;

        foreach ($payments as $record) {
            if ((int)$record['payment_id'] === (int)$paymentId) {
                $payment = $record;
                break;
            }
        }

        if (!$payment) {

            $error = 'Payment record could not be found. Please search again.';

        } elseif ($payment['payment_status'] === 'verified') {

            $error = 'This payment has already been verified.';

        } elseif ($payment['payment_status'] === 'refunded') {

            $error = 'This payment has been refunded.';

        } elseif ($payment['payment_status'] === 'receipt_submitted') {

            $error = 'A receipt has already been submitted for this payment.';

        } elseif (
            !isset($_FILES['receipt']) ||
            $_FILES['receipt']['error'] !== UPLOAD_ERR_OK
        ) {

            $error = 'Please select a receipt file to upload.';

        } else {

            $file = $_FILES['receipt'];

            if ($file['size'] > 5 * 1024 * 1024) {

                $error = 'File size must not exceed 5MB.';

            } else {

                $allowedMime = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'application/pdf' => 'pdf'
                ];

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);

                if (!isset($allowedMime[$mime])) {

                    $error = 'Only JPG, PNG and PDF files are allowed.';

                } else {

                    $uploadDirectory = __DIR__ . '/uploads/payment-receipts/';

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0750, true)
                    ) {

                        $error = 'Unable to prepare the upload folder.';

                    } else {

                        $filename = bin2hex(random_bytes(20))
                            . '.' . $allowedMime[$mime];

                        $destination = $uploadDirectory . $filename;

                        if (!move_uploaded_file(
                            $file['tmp_name'],
                            $destination
                        )) {

                            $error = 'Unable to upload receipt. Please try again.';

                        } else {

                            try {

                                $pdo->beginTransaction();

                                $lock = $pdo->prepare("
                                    SELECT payment_status
                                    FROM payments
                                    WHERE payment_id = ?
                                    FOR UPDATE
                                ");

                                $lock->execute([$paymentId]);
                                $currentPayment = $lock->fetch();

                                if (
                                    !$currentPayment ||
                                    !in_array(
                                        $currentPayment['payment_status'],
                                        ['pending', 'rejected'],
                                        true
                                    )
                                ) {
                                    throw new Exception(
                                        'This payment can no longer accept a receipt.'
                                    );
                                }

                                $insert = $pdo->prepare("
                                    INSERT INTO payment_receipts
                                    (payment_id, receipt_file)
                                    VALUES (?, ?)
                                ");

                                $insert->execute([
                                    $paymentId,
                                    $filename
                                ]);

                                $update = $pdo->prepare("
                                    UPDATE payments
                                    SET payment_status = 'receipt_submitted'
                                    WHERE payment_id = ?
                                ");

                                $update->execute([$paymentId]);

                                $pdo->commit();

                                $_SESSION['payment_success'] =
                                    'Receipt uploaded successfully. Please wait for admin verification.';

                                header(
                                    'Location: payment.php?' .
                                    http_build_query([
                                        'type' => $bookingType,
                                        'student_id' => $studentId,
                                        'phone' => $phone,
                                        'booking_date' => $bookingDate
                                    ])
                                );

                                exit;

                            } catch (Exception $ex) {

                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }

                                if (is_file($destination)) {
                                    unlink($destination);
                                }

                                error_log($ex->getMessage());

                                $error = 'Unable to save receipt. Please try again.';
                            }
                        }
                    }
                }
            }
        }
    }
}

/* SUCCESS MESSAGE */
if (!empty($_SESSION['payment_success'])) {
    $success = $_SESSION['payment_success'];
    unset($_SESSION['payment_success']);
}

/* RESTORE RESULTS AFTER REDIRECT */
if (
    !$payments &&
    isset(
        $_GET['type'],
        $_GET['student_id'],
        $_GET['phone'],
        $_GET['booking_date']
    ) &&
    in_array($_GET['type'], $allowedTypes, true) &&
    trim($_GET['student_id']) !== '' &&
    trim($_GET['phone']) !== '' &&
    validBookingDate($_GET['booking_date'])
) {

    $payments = findPayments(
        $pdo,
        $_GET['type'],
        trim($_GET['student_id']),
        trim($_GET['phone']),
        $_GET['booking_date']
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #F5F8F8;
            font-family: 'Inter', sans-serif;
            color: #263B40;
        }

        .payment-header {
            background: #0A5765;
            color: white;
            padding: 45px 20px;
            text-align: center;
        }

        .payment-header h1 {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
        }

        .payment-container {
            max-width: 900px;
            margin: 35px auto;
            padding: 0 15px;
        }

        .payment-card {
            background: white;
            border: 1px solid #E8EEEE;
            border-radius: 16px;
            padding: 28px;
            margin-bottom: 22px;
        }

        .section-heading {
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
            color: #0A5765;
        }

        .qr-image {
            display: block;
            width: 100%;
            max-width: 320px;
            height: auto;
            margin: 20px auto;
            border: 1px solid #E8EEEE;
            border-radius: 12px;
            padding: 10px;
            background: white;
        }

        .amount-box {
            background: #E7F1F1;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
        }

        .amount-box h2 {
            color: #0A5765;
            font-weight: 700;
        }

        .btn-teal {
            background: #0A5765;
            color: white;
            border: none;
            padding: 12px 22px;
        }

        .btn-teal:hover {
            background: #08434D;
            color: white;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 10px 0;
            border-bottom: 1px solid #EEF1F1;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .booking-card {
            border: 1px solid #E1EAEA;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 22px;
        }

        @media(max-width: 576px) {
            .payment-card {
                padding: 20px;
            }

            .detail-row {
                flex-direction: column;
                gap: 3px;
            }
        }

    </style>

</head>

<body>

<header class="payment-header">

    <h1>MPP CONNECT</h1>

    <p class="mb-0">Secure Payment & Receipt Submission</p>

</header>

<main class="payment-container">

    <div class="mb-4">

        <a href="index.php" class="text-decoration-none" style="color:#0A5765;">
            <i class="bi bi-arrow-left"></i> Back to Homepage
        </a>

    </div>

    <?php if ($success): ?>

        <div class="alert alert-success">
            <i class="bi bi-check-circle me-2"></i>
            <?= e($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <div class="payment-card">

        <h4 class="section-heading mb-3">
            Find Your Approved Booking
        </h4>

        <p class="text-muted">
            Enter your student information and booking date to retrieve your approved payment.
        </p>

        <form method="POST">

            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <input type="hidden" name="lookup_payment" value="1">

            <div class="mb-3">

                <label class="form-label">Booking Type</label>

                <select name="booking_type" class="form-select" required>

                    <option value="">Select booking type</option>

                    <option value="equipment" <?= $bookingType === 'equipment' ? 'selected' : '' ?>>
                        Equipment Booking
                    </option>

                    <option value="room" <?= $bookingType === 'room' ? 'selected' : '' ?>>
                        Room Booking
                    </option>

                </select>

            </div>

            <div class="mb-3">

                <label class="form-label">
                    Student ID / Matric Number
                </label>

                <input
                    type="text"
                    name="student_id"
                    class="form-control"
                    required
                    value="<?= e($studentId) ?>"
                    placeholder="Enter your student ID"
                >

            </div>

            <div class="mb-3">

                <label class="form-label">Registered Phone Number</label>

                <input
                    type="tel"
                    name="phone"
                    class="form-control"
                    required
                    value="<?= e($phone) ?>"
                    placeholder="Enter your registered phone number"
                >

            </div>

            <div class="mb-3">

                <label class="form-label">Booking Date</label>

                <input
                    type="date"
                    name="booking_date"
                    class="form-control"
                    required
                    value="<?= e($bookingDate) ?>"
                >

            </div>

            <button type="submit" class="btn btn-teal w-100">

                <i class="bi bi-search me-2"></i>
                Find My Booking

            </button>

        </form>

    </div>

    <?php if (!empty($payments)): ?>

        <h4 class="section-heading mb-3">
            Your Approved Payment Records
        </h4>

        <?php foreach ($payments as $payment): ?>

            <?php

                $receiptStmt = $pdo->prepare("
                    SELECT uploaded_at
                    FROM payment_receipts
                    WHERE payment_id = ?
                    ORDER BY receipt_id DESC
                    LIMIT 1
                ");

                $receiptStmt->execute([$payment['payment_id']]);

                $latestReceipt = $receiptStmt->fetch(PDO::FETCH_ASSOC);

            ?>

            <div class="booking-card">

                <h5 class="section-heading mb-3">
                    <?= e($payment['booking_name']) ?>
                </h5>

                <div class="detail-row">
                    <span class="text-muted">Student Name</span>
                    <strong><?= e($payment['student_name']) ?></strong>
                </div>

                <div class="detail-row">
                    <span class="text-muted">Student ID</span>
                    <strong><?= e($payment['student_id']) ?></strong>
                </div>

                <div class="detail-row">
                    <span class="text-muted">Booking Type</span>
                    <strong><?= e($payment['booking_type']) ?></strong>
                </div>

                <div class="detail-row">
                    <span class="text-muted">Booking Reference</span>
                    <strong>#<?= (int)$payment['booking_id'] ?></strong>
                </div>

                <div class="detail-row">
                    <span class="text-muted">Booking Date</span>
                    <strong><?= e($payment['booking_date']) ?></strong>
                </div>

                <?php if ($bookingType === 'equipment'): ?>

                    <div class="detail-row">
                        <span class="text-muted">Quantity</span>
                        <strong><?= (int)$payment['quantity'] ?></strong>
                    </div>

                    <div class="detail-row">
                        <span class="text-muted">Return Date</span>
                        <strong><?= e($payment['return_date']) ?></strong>
                    </div>

                <?php else: ?>

                    <div class="detail-row">
                        <span class="text-muted">Start Time</span>
                        <strong><?= e($payment['start_time']) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span class="text-muted">End Time</span>
                        <strong><?= e($payment['end_time']) ?></strong>
                    </div>

                    <div class="detail-row">
                        <span class="text-muted">Number of Users</span>
                        <strong><?= (int)$payment['total_users'] ?></strong>
                    </div>

                <?php endif; ?>

                <div class="amount-box mt-4">

                    <p class="text-muted mb-1">
                        Total Amount to Pay
                    </p>

                    <h2>
                        RM <?= number_format((float)$payment['amount'], 2) ?>
                    </h2>

                </div>

                <div class="mt-4">

                    <h5 class="section-heading text-center">
                        DuitNow QR Payment
                    </h5>

                    <p class="text-muted text-center">
                        Scan the QR code below to complete your payment.
                    </p>

                    <img
                        src="assets/images/payment-qr.png"
                        alt="MPP DuitNow QR Code"
                        class="qr-image"
                    >

                    <p class="text-center text-muted small">
                        Please ensure the payment amount matches the amount displayed above.
                    </p>

                </div>

                <hr>

                <h5 class="section-heading mb-3">
                    Payment Receipt
                </h5>

                <?php if ($payment['payment_status'] === 'verified'): ?>

                    <div class="alert alert-success mb-0">

                        <i class="bi bi-check-circle-fill me-2"></i>

                        Your payment has been verified. Thank you!

                    </div>

                <?php elseif ($payment['payment_status'] === 'refunded'): ?>

                    <div class="alert alert-secondary mb-0">
                        This payment has been refunded.
                    </div>

                <?php elseif ($payment['payment_status'] === 'receipt_submitted'): ?>

                    <div class="alert alert-info">

                        <i class="bi bi-clock-history me-2"></i>

                        Your receipt has been submitted. Please wait for admin verification.

                    </div>

                    <?php if ($latestReceipt): ?>

                        <p class="text-muted small mb-0">

                            Latest receipt uploaded:
                            <?= e($latestReceipt['uploaded_at']) ?>

                        </p>

                    <?php endif; ?>

                <?php else: ?>

                    <?php if ($payment['payment_status'] === 'rejected'): ?>

                        <div class="alert alert-danger">

                            Your previous receipt was rejected.
                            Please upload a new receipt.

                        </div>

                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($csrfToken) ?>"
                        >

                        <input
                            type="hidden"
                            name="upload_receipt"
                            value="1"
                        >

                        <input
                            type="hidden"
                            name="payment_id"
                            value="<?= (int)$payment['payment_id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="booking_type"
                            value="<?= e($bookingType) ?>"
                        >

                        <input
                            type="hidden"
                            name="student_id"
                            value="<?= e($studentId) ?>"
                        >

                        <input
                            type="hidden"
                            name="phone"
                            value="<?= e($phone) ?>"
                        >

                        <input
                            type="hidden"
                            name="booking_date"
                            value="<?= e($bookingDate) ?>"
                        >

                        <div class="mb-3">

                            <label class="form-label">
                                Select Receipt File
                            </label>

                            <input
                                type="file"
                                name="receipt"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.pdf"
                                required
                            >

                            <small class="text-muted">
                                Accepted formats: JPG, PNG and PDF.
                                Maximum file size: 5MB.
                            </small>

                        </div>

                        <button type="submit" class="btn btn-teal w-100">

                            <i class="bi bi-cloud-arrow-up me-2"></i>

                            Submit Payment Receipt

                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

<footer class="text-center py-4 text-muted small">

    © <?= date('Y') ?> MPP CONNECT. All Rights Reserved.

</footer>

</body>
</html>
