
<?php
session_start();
date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . "/config/database.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$errors = [];
$success = $_SESSION['booking_success'] ?? '';
$bookingReference = $_SESSION['booking_reference'] ?? '';

unset($_SESSION['booking_success'], $_SESSION['booking_reference']);

$form = [
    'student_name' => '',
    'student_id' => '',
    'phone' => '',
    'email' => '',
    'room_id' => '',
    'booking_date' => '',
    'start_time' => '',
    'end_time' => '',
    'total_users' => '',
    'purpose' => ''
];

// HANDLE FORM SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($form as $key => $value) {
        $form[$key] = trim($_POST[$key] ?? '');
    }

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $submittedToken)) {
        $errors[] = "Invalid security token. Please refresh the page.";
    }

    // Validate student details
    if ($form['student_name'] === '' || mb_strlen($form['student_name']) > 150) {
        $errors[] = "Please enter a valid full name.";
    }

    if ($form['student_id'] === '' || mb_strlen($form['student_id']) > 30) {
        $errors[] = "Please enter a valid student matrix number.";
    }

    if (!preg_match('/^[0-9+\-\s()]{8,20}$/', $form['phone'])) {
        $errors[] = "Please enter a valid phone number.";
    }

    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) ||
        mb_strlen($form['email']) > 150) {
        $errors[] = "Please enter a valid email address.";
    }

    // Validate room
    $roomId = filter_var($form['room_id'], FILTER_VALIDATE_INT);

    if (!$roomId || $roomId < 1) {
        $errors[] = "Please select a valid room.";
    }

    // Validate date
    $dateObject = DateTime::createFromFormat('!Y-m-d', $form['booking_date']);

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $form['booking_date'] ||
        $form['booking_date'] < date('Y-m-d')
    ) {
        $errors[] = "Please select a valid booking date. Past dates are not allowed.";
    }

    // Validate time
    $startObject = DateTime::createFromFormat('!H:i', $form['start_time']);
    $endObject = DateTime::createFromFormat('!H:i', $form['end_time']);

    if (
        !$startObject ||
        !$endObject ||
        $startObject->format('H:i') !== $form['start_time'] ||
        $endObject->format('H:i') !== $form['end_time'] ||
        $form['start_time'] >= $form['end_time']
    ) {
        $errors[] = "Please select a valid start and end time.";
    }

    // Do not allow past times for today
    if (
        $dateObject &&
        $dateObject->format('Y-m-d') === date('Y-m-d') &&
        $startObject &&
        $startObject->format('H:i') <= date('H:i')
    ) {
        $errors[] = "The selected start time has already passed.";
    }

    // Validate number of users
    $totalUsers = filter_var(
        $form['total_users'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$totalUsers) {
        $errors[] = "Please enter a valid number of users.";
    }

    if ($form['purpose'] === '' || mb_strlen($form['purpose']) > 5000) {
        $errors[] = "Please enter the purpose of your booking.";
    }

    // SAVE BOOKING
    if (empty($errors)) {

        try {
            $pdo->beginTransaction();

            // Lock selected room while checking availability
            $roomStmt = $pdo->prepare("
                SELECT room_id, room_name, capacity, room_status
                FROM rooms
                WHERE room_id = :room_id
                FOR UPDATE
            ");

            $roomStmt->execute(['room_id' => $roomId]);
            $room = $roomStmt->fetch();

            if (!$room || $room['room_status'] !== 'available') {

                $errors[] = "This room is currently unavailable.";

            } elseif (
                $room['capacity'] !== null &&
                $totalUsers > (int)$room['capacity']
            ) {

                $errors[] = "The number of users exceeds the room capacity.";

            } else {

                // Check overlapping pending or approved bookings
                $overlapStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM room_bookings
                    WHERE room_id = :room_id
                    AND booking_date = :booking_date
                    AND booking_status IN ('pending', 'approved')
                    AND start_time < :end_time
                    AND end_time > :start_time
                ");

                $overlapStmt->execute([
                    'room_id' => $roomId,
                    'booking_date' => $form['booking_date'],
                    'end_time' => $form['end_time'],
                    'start_time' => $form['start_time']
                ]);

                if ($overlapStmt->fetchColumn() > 0) {

                    $errors[] = "This room already has a booking request or approved booking during the selected time.";

                } else {

                    $insertStmt = $pdo->prepare("
                        INSERT INTO room_bookings (
                            user_id,
                            student_name,
                            student_id,
                            phone,
                            email,
                            room_id,
                            booking_date,
                            start_time,
                            end_time,
                            total_users,
                            purpose,
                            booking_status
                        ) VALUES (
                            NULL,
                            :student_name,
                            :student_id,
                            :phone,
                            :email,
                            :room_id,
                            :booking_date,
                            :start_time,
                            :end_time,
                            :total_users,
                            :purpose,
                            'pending'
                        )
                    ");

                    $insertStmt->execute([
                        'student_name' => $form['student_name'],
                        'student_id' => $form['student_id'],
                        'phone' => $form['phone'],
                        'email' => $form['email'],
                        'room_id' => $roomId,
                        'booking_date' => $form['booking_date'],
                        'start_time' => $form['start_time'],
                        'end_time' => $form['end_time'],
                        'total_users' => $totalUsers,
                        'purpose' => $form['purpose']
                    ]);

                    $newBookingId = $pdo->lastInsertId();

                    $pdo->commit();

                    $_SESSION['booking_success'] =
                        "Your room booking application has been submitted successfully.";

                    $_SESSION['booking_reference'] = $newBookingId;

                    header("Location: room-booking.php?submitted=1");
                    exit;
                }
            }

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());
            $errors[] = "Unable to submit your booking. Please try again.";
        }
    }
}

// GET AVAILABLE ROOMS
$roomStmt = $pdo->query("
    SELECT room_id, room_name, capacity, room_location
    FROM rooms
    WHERE room_status = 'available'
    ORDER BY room_name ASC
");

$rooms = $roomStmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Room Booking | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <link href="assets/css/style.css" rel="stylesheet">

    <style>
        body {
            background: #F5F8F8;
            color: #263B40;
        }

        .booking-header {
            background: linear-gradient(120deg, #0A5765, #16818A);
            color: white;
            padding: 55px 20px;
            text-align: center;
        }

        .booking-header h1 {
            font-weight: 700;
        }

        .booking-container {
            max-width: 900px;
            margin: -25px auto 60px;
            position: relative;
        }

        .booking-card {
            background: white;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 8px 30px rgba(0,0,0,.05);
        }

        .section-heading {
            color: #0A5765;
            font-weight: 700;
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

        .btn-submit {
            background: #0A5765;
            color: white;
            padding: 13px 25px;
            border: none;
            border-radius: 9px;
            font-weight: 600;
        }

        .btn-submit:hover {
            background: #08434D;
            color: white;
        }

        .room-info {
            background: #E7F1F1;
            padding: 15px;
            border-radius: 10px;
            margin-top: 12px;
            font-size: 14px;
        }

        .required {
            color: #DC3545;
        }

        @media(max-width:576px) {
            .booking-card {
                padding: 20px;
            }
        }
    </style>

</head>

<body>

<!-- HEADER -->
<section class="booking-header">

    <h1>Room Booking</h1>

    <p class="mb-0">
        Submit your room booking application through MPP CONNECT.
    </p>

</section>

<div class="container booking-container">

    <div class="booking-card">

        <div class="mb-4">

            <h3 class="fw-bold">Room Booking Application</h3>

            <p class="text-muted mb-0">
                Please complete all required information before submitting.
            </p>

        </div>

        <?php if ($success): ?>

            <div class="alert alert-success">

                <h5 class="fw-bold">
                    <i class="bi bi-check-circle me-2"></i>
                    Application Submitted
                </h5>

                <?= e($success) ?>

                <p class="mb-0 mt-2">
                    Booking Reference:
                    <strong>#<?= e($bookingReference) ?></strong>
                </p>

                <small class="d-block mt-2">
                    Your application is currently pending admin review.
                </small>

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

        <?php if (empty($rooms)): ?>

            <div class="alert alert-warning">
                No rooms are currently available for booking.
                Please contact the MPP administrator.
            </div>

        <?php else: ?>

        <form method="POST" action="room-booking.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <!-- STUDENT DETAILS -->
            <h5 class="section-heading">
                <i class="bi bi-person-circle me-2"></i>
                Student Information
            </h5>

            <div class="mb-3">

                <label class="form-label">
                    Full Name <span class="required">*</span>
                </label>

                <input
                    type="text"
                    name="student_name"
                    class="form-control"
                    maxlength="150"
                    placeholder="Enter your full name"
                    value="<?= e($form['student_name']) ?>"
                    required
                >

            </div>

            <div class="row">

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Student Matrix Number <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="student_id"
                        class="form-control"
                        maxlength="30"
                        placeholder="Enter your matrix number"
                        value="<?= e($form['student_id']) ?>"
                        required
                    >

                </div>

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Phone Number <span class="required">*</span>
                    </label>

                    <input
                        type="tel"
                        name="phone"
                        class="form-control"
                        maxlength="20"
                        placeholder="Example: 0123456789"
                        value="<?= e($form['phone']) ?>"
                        required
                    >

                </div>

            </div>

            <div class="mb-3">

                <label class="form-label">
                    Email Address <span class="required">*</span>
                </label>

                <input
                    type="email"
                    name="email"
                    class="form-control"
                    maxlength="150"
                    placeholder="Enter your email address"
                    value="<?= e($form['email']) ?>"
                    required
                >

            </div>

            <!-- BOOKING DETAILS -->
            <h5 class="section-heading">
                <i class="bi bi-calendar-check me-2"></i>
                Booking Information
            </h5>

            <div class="mb-3">

                <label class="form-label">
                    Select Room <span class="required">*</span>
                </label>

                <select
                    name="room_id"
                    id="room_id"
                    class="form-select"
                    required
                >

                    <option value="">Choose a room</option>

                    <?php foreach ($rooms as $room): ?>

                        <option
                            value="<?= (int)$room['room_id'] ?>"
                            data-capacity="<?= e($room['capacity']) ?>"
                            data-location="<?= e($room['room_location']) ?>"
                            <?= $form['room_id'] == $room['room_id'] ? 'selected' : '' ?>
                        >

                            <?= e($room['room_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <div class="room-info" id="roomInfo">
                    <i class="bi bi-info-circle me-1"></i>
                    Select a room to view its details.
                </div>

            </div>

            <div class="mb-3">

                <label class="form-label">
                    Booking Date <span class="required">*</span>
                </label>

                <input
                    type="date"
                    name="booking_date"
                    class="form-control"
                    min="<?= date('Y-m-d') ?>"
                    value="<?= e($form['booking_date']) ?>"
                    required
                >

            </div>

            <div class="row">

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Start Time <span class="required">*</span>
                    </label>

                    <input
                        type="time"
                        name="start_time"
                        class="form-control"
                        value="<?= e($form['start_time']) ?>"
                        required
                    >

                </div>

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        End Time <span class="required">*</span>
                    </label>

                    <input
                        type="time"
                        name="end_time"
                        class="form-control"
                        value="<?= e($form['end_time']) ?>"
                        required
                    >

                </div>

            </div>

            <div class="mb-3">

                <label class="form-label">
                    Number of Users <span class="required">*</span>
                </label>

                <input
                    type="number"
                    name="total_users"
                    id="total_users"
                    class="form-control"
                    min="1"
                    placeholder="Enter number of users"
                    value="<?= e($form['total_users']) ?>"
                    required
                >

                <small class="text-muted" id="capacityInfo"></small>

            </div>

            <div class="mb-4">

                <label class="form-label">
                    Purpose of Booking <span class="required">*</span>
                </label>

                <textarea
                    name="purpose"
                    class="form-control"
                    rows="4"
                    maxlength="5000"
                    placeholder="Explain the purpose of your room booking..."
                    required
                ><?= e($form['purpose']) ?></textarea>

            </div>

            <div class="alert alert-info small">

                <i class="bi bi-info-circle me-1"></i>

                Your booking application will be submitted with
                <strong>Pending</strong> status. The MPP administrator
                will review your application before approval.

            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>
                    Back to Home
                </a>

                <button type="submit" class="btn btn-submit">

                    <i class="bi bi-send me-2"></i>
                    Submit Application

                </button>

            </div>

        </form>

        <?php endif; ?>

    </div>

</div>

<script>

const roomSelect = document.getElementById('room_id');
const roomInfo = document.getElementById('roomInfo');
const capacityInfo = document.getElementById('capacityInfo');
const totalUsers = document.getElementById('total_users');

function updateRoomInfo() {

    const option = roomSelect.options[roomSelect.selectedIndex];

    if (!option || !option.value) {

        roomInfo.innerHTML =
            '<i class="bi bi-info-circle me-1"></i> Select a room to view its details.';

        capacityInfo.textContent = '';

        return;
    }

    const capacity = option.dataset.capacity;
    const location = option.dataset.location;

    roomInfo.innerHTML =
        '<strong>Capacity:</strong> ' +
        (capacity || 'Not specified') +
        ' people<br><strong>Location:</strong> ' +
        (location || 'Not specified');

    capacityInfo.textContent = capacity
        ? 'Maximum room capacity: ' + capacity + ' people.'
        : '';

    totalUsers.max = capacity || '';
}

if (roomSelect) {
    roomSelect.addEventListener('change', updateRoomInfo);
    updateRoomInfo();
}

</script>

</body>
</html>
