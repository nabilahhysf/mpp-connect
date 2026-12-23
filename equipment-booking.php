<?php
session_start();
date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/config/database.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = $_SESSION['booking_success'] ?? '';
$bookingReference = $_SESSION['booking_reference'] ?? '';

unset($_SESSION['booking_success'], $_SESSION['booking_reference']);

$form = [
    'student_name' => '',
    'student_id' => '',
    'phone' => '',
    'email' => '',
    'item_id' => '',
    'quantity' => '1',
    'booking_date' => '',
    'return_date' => '',
    'purpose' => ''
];

// Get available equipment
$stmt = $pdo->query("
    SELECT
        i.item_id,
        i.item_name,
        i.description,
        i.quantity,
        i.rental_fee,
        i.deposit,
        c.category_name
    FROM items i
    LEFT JOIN item_categories c
        ON i.category_id = c.category_id
    WHERE i.item_status = 'available'
      AND i.quantity > 0
    ORDER BY i.item_name ASC
");

$items = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($form as $key => $value) {
        $form[$key] = trim($_POST[$key] ?? '');
    }

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    }

    if ($form['student_name'] === '' || mb_strlen($form['student_name']) > 150) {
        $errors[] = 'Please enter a valid full name.';
    }

    if ($form['student_id'] === '' || mb_strlen($form['student_id']) > 30) {
        $errors[] = 'Please enter a valid student matrix number.';
    }

    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 150) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (!preg_match('/^[0-9+\-\s()]{8,20}$/', $form['phone'])) {
        $errors[] = 'Please enter a valid phone number.';
    }

    $itemId = filter_var($form['item_id'], FILTER_VALIDATE_INT);
    $quantity = filter_var($form['quantity'], FILTER_VALIDATE_INT);

    if (!$itemId || $itemId < 1) {
        $errors[] = 'Please select an equipment item to book.';
    }

    if (!$quantity || $quantity < 1) {
        $errors[] = 'Quantity must be at least 1.';
    }

    $today = date('Y-m-d');

    $bookingDate = DateTime::createFromFormat('!Y-m-d', $form['booking_date']);
    $returnDate = DateTime::createFromFormat('!Y-m-d', $form['return_date']);

    if (
        !$bookingDate ||
        $bookingDate->format('Y-m-d') !== $form['booking_date']
    ) {
        $errors[] = 'Please select a valid borrowing date.';
    } elseif ($form['booking_date'] < $today) {
        $errors[] = 'Borrowing date cannot be in the past.';
    }

    if (
        !$returnDate ||
        $returnDate->format('Y-m-d') !== $form['return_date']
    ) {
        $errors[] = 'Please select a valid return date.';
    } elseif (
        $bookingDate &&
        $returnDate &&
        $returnDate < $bookingDate
    ) {
        $errors[] = 'Return date must be on or after the borrowing date.';
    }

    if ($form['purpose'] === '') {
        $errors[] = 'Please state the purpose of your booking.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Lock selected item to prevent simultaneous stock overbooking
            $itemStmt = $pdo->prepare("
                SELECT item_id, item_name, quantity, item_status
                FROM items
                WHERE item_id = :item_id
                FOR UPDATE
            ");

            $itemStmt->execute(['item_id' => $itemId]);
            $item = $itemStmt->fetch();

            if (!$item || $item['item_status'] !== 'available') {
                throw new Exception('This equipment is currently unavailable.');
            }

            // Calculate stock already reserved during overlapping dates
            $reservedStmt = $pdo->prepare("
                SELECT COALESCE(SUM(quantity), 0)
                FROM item_bookings
                WHERE item_id = :item_id
                  AND booking_status IN ('pending', 'approved')
                  AND booking_date <= :return_date
                  AND return_date >= :booking_date
            ");

            $reservedStmt->execute([
                'item_id' => $itemId,
                'return_date' => $form['return_date'],
                'booking_date' => $form['booking_date']
            ]);

            $reservedQuantity = (int)$reservedStmt->fetchColumn();
            $availableQuantity = (int)$item['quantity'] - $reservedQuantity;

            if ($quantity > $availableQuantity) {
                throw new Exception(
                    'Insufficient stock. Available quantity for the selected dates: '
                    . max(0, $availableQuantity) . '.'
                );
            }

            // Create booking
            $insertStmt = $pdo->prepare("
                INSERT INTO item_bookings (
                    user_id,
                    student_name,
                    student_id,
                    phone,
                    email,
                    item_id,
                    quantity,
                    booking_date,
                    return_date,
                    purpose,
                    booking_status
                ) VALUES (
                    NULL,
                    :student_name,
                    :student_id,
                    :phone,
                    :email,
                    :item_id,
                    :quantity,
                    :booking_date,
                    :return_date,
                    :purpose,
                    'pending'
                )
            ");

            $insertStmt->execute([
                'student_name' => $form['student_name'],
                'student_id' => $form['student_id'],
                'phone' => $form['phone'],
                'email' => $form['email'],
                'item_id' => $itemId,
                'quantity' => $quantity,
                'booking_date' => $form['booking_date'],
                'return_date' => $form['return_date'],
                'purpose' => $form['purpose']
            ]);

            $bookingId = $pdo->lastInsertId();

            $pdo->commit();

            $_SESSION['booking_success'] =
                'Your equipment booking application has been submitted successfully.';
            $_SESSION['booking_reference'] = $bookingId;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: equipment-booking.php');
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $errors[] = 'A system error occurred. Please try again later.';
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Equipment Booking | MPP CONNECT</title>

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

        .booking-header {
            background: linear-gradient(120deg, #08434D, #16818A);
            color: white;
            padding: 55px 20px;
            text-align: center;
        }

        .booking-header h1 {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
        }

        .booking-container {
            max-width: 850px;
            margin: 40px auto;
            padding: 0 15px;
        }

        .booking-card {
            background: white;
            padding: 32px;
            border-radius: 16px;
            border: 1px solid #E8EEEE;
            box-shadow: 0 5px 20px rgba(0,0,0,.04);
        }

        .section-title {
            color: #0A5765;
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
            font-size: 18px;
            margin: 25px 0 18px;
        }

        .form-label {
            font-weight: 600;
            font-size: 14px;
        }

        .form-control,
        .form-select {
            padding: 11px 13px;
            border-radius: 9px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #16818A;
            box-shadow: 0 0 0 .2rem rgba(22,129,138,.12);
        }

        .btn-teal {
            background: #0A5765;
            color: white;
            padding: 12px 25px;
            border-radius: 9px;
            font-weight: 600;
            border: none;
        }

        .btn-teal:hover {
            background: #08434D;
            color: white;
        }

        .item-info {
            background: #E7F1F1;
            border-radius: 10px;
            padding: 15px;
            margin-top: 12px;
            display: none;
        }

        .back-link {
            color: #0A5765;
            text-decoration: none;
            font-weight: 600;
        }

        @media(max-width:576px) {
            .booking-card {
                padding: 22px 17px;
            }
        }
    </style>
</head>

<body>

<header class="booking-header">
    <div class="container">
        <h1>Equipment Booking</h1>
        <p class="mb-0">
            MPP Equipment Rental & Borrowing Application Form
        </p>
    </div>
</header>

<main class="booking-container">

    <a href="index.php" class="back-link">
        <i class="bi bi-arrow-left me-1"></i> Back to Homepage
    </a>

    <div class="booking-card mt-3">

        <h4 class="fw-bold mb-2">Equipment Booking Application</h4>

        <p class="text-muted">
            Please complete the details below to submit your request.
            Your application will be reviewed by the MPP administrator.
        </p>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <h5 class="fw-bold">
                    <i class="bi bi-check-circle me-2"></i> Application Submitted!
                </h5>
                <?= e($success) ?>
                <br>
                Reference Number:
                <strong>#<?= e($bookingReference) ?></strong>
                <br>
                Status: <strong>Pending</strong>
            </div>
        <?php endif; ?>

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

        <?php if (empty($items)): ?>

            <div class="alert alert-warning">
                No equipment is currently available for booking.
                Please contact the MPP office for more information.
            </div>

        <?php else: ?>

        <form method="POST" action="equipment-booking.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <h5 class="section-title">1. Student Information</h5>

            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input
                    type="text"
                    name="student_name"
                    class="form-control"
                    maxlength="150"
                    value="<?= e($form['student_name']) ?>"
                    placeholder="Enter your full name"
                    required
                >
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Student Matrix Number</label>
                    <input
                        type="text"
                        name="student_id"
                        class="form-control"
                        maxlength="30"
                        value="<?= e($form['student_id']) ?>"
                        placeholder="e.g. 2026123456"
                        required
                    >
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Phone Number</label>
                    <input
                        type="tel"
                        name="phone"
                        class="form-control"
                        maxlength="20"
                        value="<?= e($form['phone']) ?>"
                        placeholder="e.g. 0123456789"
                        required
                    >
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Email Address</label>
                <input
                    type="email"
                    name="email"
                    class="form-control"
                    maxlength="150"
                    value="<?= e($form['email']) ?>"
                    placeholder="e.g. student@email.com"
                    required
                >
            </div>

            <h5 class="section-title">2. Equipment Details</h5>

            <div class="mb-3">
                <label class="form-label">Select Equipment</label>

                <select
                    name="item_id"
                    id="item_id"
                    class="form-select"
                    required
                >
                    <option value="">-- Select equipment --</option>

                    <?php foreach ($items as $item): ?>
                        <option
                            value="<?= e($item['item_id']) ?>"
                            data-description="<?= e($item['description'] ?? '') ?>"
                            data-category="<?= e($item['category_name'] ?? 'General') ?>"
                            data-stock="<?= e($item['quantity']) ?>"
                            data-fee="<?= e($item['rental_fee']) ?>"
                            data-deposit="<?= e($item['deposit']) ?>"
                            <?= $form['item_id'] == $item['item_id'] ? 'selected' : '' ?>
                        >
                            <?= e($item['item_name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <div class="item-info" id="itemInfo">
                    <strong id="itemName"></strong>
                    <p class="mb-1 mt-2" id="itemDescription"></p>
                    <small id="itemDetails"></small>
                    <br>
                    <small class="text-muted">
                        Displayed stock is the total inventory.
                        Actual availability will be checked based on your selected dates.
                    </small>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Quantity Requested</label>
                <input
                    type="number"
                    name="quantity"
                    class="form-control"
                    min="1"
                    value="<?= e($form['quantity']) ?>"
                    required
                >
            </div>

            <h5 class="section-title">3. Borrowing Period</h5>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Borrowing Date</label>
                    <input
                        type="date"
                        name="booking_date"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= e($form['booking_date']) ?>"
                        required
                    >
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Return Date</label>
                    <input
                        type="date"
                        name="return_date"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= e($form['return_date']) ?>"
                        required
                    >
                </div>
            </div>

            <h5 class="section-title">4. Purpose of Booking</h5>

            <div class="mb-4">
                <label class="form-label">State Your Purpose</label>
                <textarea
                    name="purpose"
                    class="form-control"
                    rows="4"
                    placeholder="e.g. For student event or club activity."
                    required
                ><?= e($form['purpose']) ?></textarea>
            </div>

            <div class="alert alert-info">
                <strong>Note:</strong>
                Submitting this form does not confirm approval.
                The MPP team will review your application first.
            </div>

            <button type="submit" class="btn btn-teal w-100">
                <i class="bi bi-send me-2"></i> Submit Application
            </button>

        </form>

        <?php endif; ?>

    </div>
</main>

<script>
const itemSelect = document.getElementById('item_id');
const itemInfo = document.getElementById('itemInfo');

if (itemSelect) {
    itemSelect.addEventListener('change', function () {
        const option = this.options[this.selectedIndex];

        if (!this.value) {
            itemInfo.style.display = 'none';
            return;
        }

        const fee = parseFloat(option.dataset.fee || 0);
        const deposit = parseFloat(option.dataset.deposit || 0);

        document.getElementById('itemName').textContent = option.text;
        document.getElementById('itemDescription').textContent =
            option.dataset.description || 'No description available.';

        document.getElementById('itemDetails').textContent =
            'Category: ' + option.dataset.category +
            ' | Total Stock: ' + option.dataset.stock +
            ' | Rental Fee: RM' + fee.toFixed(2) +
            ' | Deposit: RM' + deposit.toFixed(2);

        itemInfo.style.display = 'block';
    });

    if (itemSelect.value) {
        itemSelect.dispatchEvent(new Event('change'));
    }
}
</script>

</body>
</html>