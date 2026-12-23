
<?php
session_start();

require_once __DIR__ . "/config/database.php";

date_default_timezone_set('Asia/Kuala_Lumpur');

if (empty($_SESSION['complaint_csrf'])) {
    $_SESSION['complaint_csrf'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$errors = [];

$studentName = '';
$studentId = '';
$phone = '';
$email = '';
$subject = '';
$description = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['complaint_csrf'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid request. Please refresh the page and try again.";
    }

    $studentName = trim($_POST['student_name'] ?? '');
    $studentId = trim($_POST['student_id'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($studentName === '' || mb_strlen($studentName) > 150) {
        $errors[] = "Please enter a valid student name.";
    }

    if ($studentId === '' || mb_strlen($studentId) > 30) {
        $errors[] = "Please enter a valid student ID.";
    }

    if (
        $phone === '' ||
        !preg_match('/^[0-9+\-\s()]{8,20}$/', $phone)
    ) {
        $errors[] = "Please enter a valid phone number.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($subject === '' || mb_strlen($subject) > 200) {
        $errors[] = "Please enter a subject (maximum 200 characters).";
    }

    if ($description === '' || mb_strlen($description) < 10) {
        $errors[] = "Description must contain at least 10 characters.";
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO complaints
                (
                    user_id,
                    student_name,
                    student_id,
                    phone,
                    email,
                    subject,
                    description,
                    complaint_status
                )
                VALUES
                (
                    NULL,
                    :student_name,
                    :student_id,
                    :phone,
                    :email,
                    :subject,
                    :description,
                    'submitted'
                )
            ");

            $stmt->execute([
                ':student_name' => $studentName,
                ':student_id' => $studentId,
                ':phone' => $phone,
                ':email' => $email,
                ':subject' => $subject,
                ':description' => $description
            ]);

            $reference = $pdo->lastInsertId();

            $_SESSION['complaint_success'] = $reference;
            $_SESSION['complaint_csrf'] = bin2hex(random_bytes(32));

            header("Location: complaint.php?success=1");
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to submit your complaint. Please try again.";
        }
    }
}

$successReference = null;

if (isset($_GET['success']) && isset($_SESSION['complaint_success'])) {
    $successReference = $_SESSION['complaint_success'];
    unset($_SESSION['complaint_success']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Submit Complaint | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #0A5765;
            --dark: #08434D;
            --accent: #16818A;
            --light: #E7F1F1;
            --background: #F5F8F8;
            --text: #263B40;
            --muted: #718387;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: 'Inter', sans-serif;
        }

        .navbar {
            background: white;
            padding: 17px 0;
            box-shadow: 0 2px 12px rgba(0,0,0,.04);
        }

        .brand {
            color: var(--primary);
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            font-size: 23px;
            text-decoration: none;
        }

        .hero {
            background: linear-gradient(120deg, #0A5765, #16818A);
            color: white;
            padding: 55px 20px;
            text-align: center;
        }

        .hero h1 {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
        }

        .form-card {
            background: white;
            border-radius: 18px;
            padding: 35px;
            box-shadow: 0 8px 30px rgba(0,0,0,.05);
            border: 1px solid #E8EEEE;
        }

        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-control {
            padding: 12px 14px;
            border-radius: 9px;
            border: 1px solid #DCE5E5;
        }

        .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 .2rem rgba(22,129,138,.12);
        }

        .btn-primary-custom {
            background: var(--primary);
            color: white;
            padding: 13px 25px;
            border: none;
            border-radius: 9px;
            font-weight: 600;
        }

        .btn-primary-custom:hover {
            background: var(--dark);
            color: white;
        }

        .info-box {
            background: var(--light);
            border-radius: 12px;
            padding: 18px;
            color: var(--primary);
        }

        footer {
            color: var(--muted);
            text-align: center;
            padding: 25px 15px;
            font-size: 13px;
        }

        @media(max-width:576px) {
            .form-card {
                padding: 22px;
            }
        }
    </style>
</head>

<body>

<nav class="navbar">
    <div class="container">
        <a href="index.php" class="brand">
            <i class="bi bi-grid-1x2-fill"></i> MPP CONNECT
        </a>

        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> Home
        </a>
    </div>
</nav>

<section class="hero">
    <div class="container">
        <i class="bi bi-chat-square-text fs-1"></i>
        <h1 class="mt-3">Complaints & Feedback</h1>
        <p class="mb-0">
            Your voice matters. Share your concerns and feedback with MPP.
        </p>
    </div>
</section>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <?php if ($successReference): ?>

                <div class="form-card text-center">
                    <i class="bi bi-check-circle-fill text-success" style="font-size:65px;"></i>

                    <h3 class="mt-3 fw-bold">Complaint Submitted!</h3>

                    <p class="text-secondary">
                        Your complaint has been successfully submitted.
                        The MPP team will review your submission.
                    </p>

                    <div class="info-box my-4">
                        <small>Complaint Reference Number</small>
                        <h3 class="fw-bold mb-0">
                            #<?= e($successReference) ?>
                        </h3>
                    </div>

                    <a href="index.php" class="btn btn-primary-custom">
                        Back to Home
                    </a>
                </div>

            <?php else: ?>

                <div class="form-card">

                    <h4 class="fw-bold mb-2">Submit Your Complaint</h4>

                    <p class="text-secondary mb-4">
                        Please complete all required information below.
                    </p>

                    <?php if ($errors): ?>
                        <div class="alert alert-danger">
                            <strong>Please check the following:</strong>
                            <ul class="mb-0 mt-2">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="complaint.php">

                        <input type="hidden" name="csrf_token"
                               value="<?= e($_SESSION['complaint_csrf']) ?>">

                        <h6 class="fw-bold mb-3">
                            <i class="bi bi-person-fill"></i>
                            Student Information
                        </h6>

                        <div class="mb-3">
                            <label class="form-label">Full Name *</label>
                            <input type="text" name="student_name"
                                   class="form-control" maxlength="150"
                                   value="<?= e($studentName) ?>"
                                   required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Student ID *</label>
                                <input type="text" name="student_id"
                                       class="form-control" maxlength="30"
                                       value="<?= e($studentId) ?>"
                                       required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone Number *</label>
                                <input type="tel" name="phone"
                                       class="form-control" maxlength="20"
                                       value="<?= e($phone) ?>"
                                       placeholder="e.g. 0123456789"
                                       required>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Email Address *</label>
                            <input type="email" name="email"
                                   class="form-control" maxlength="150"
                                   value="<?= e($email) ?>"
                                   required>
                        </div>

                        <hr class="my-4">

                        <h6 class="fw-bold mb-3">
                            <i class="bi bi-chat-left-text-fill"></i>
                            Complaint Details
                        </h6>

                        <div class="mb-3">
                            <label class="form-label">Subject *</label>
                            <input type="text" name="subject"
                                   class="form-control" maxlength="200"
                                   value="<?= e($subject) ?>"
                                   placeholder="Enter complaint subject"
                                   required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Description *</label>
                            <textarea name="description"
                                      class="form-control"
                                      rows="6"
                                      minlength="10"
                                      placeholder="Explain your complaint or feedback in detail..."
                                      required><?= e($description) ?></textarea>
                        </div>

                        <div class="info-box mb-4">
                            <i class="bi bi-info-circle-fill"></i>
                            Your complaint will initially be marked as
                            <strong>Submitted</strong> and reviewed by the MPP team.
                        </div>

                        <button type="submit"
                                class="btn btn-primary-custom w-100">
                            <i class="bi bi-send-fill"></i>
                            Submit Complaint
                        </button>

                    </form>
                </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<footer>
    © <?= date('Y') ?> MPP CONNECT | UiTM Cawangan Selangor
</footer>

</body>
</html>
