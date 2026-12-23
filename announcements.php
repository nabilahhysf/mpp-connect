
<?php
require_once __DIR__ . "/config/database.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Get published announcements only
$stmt = $pdo->prepare("
    SELECT
        announcement_id,
        title,
        content,
        publish_date,
        created_at
    FROM announcements
    WHERE announcement_status = 'published'
      AND (publish_date IS NULL OR publish_date <= NOW())
    ORDER BY COALESCE(publish_date, created_at) DESC
");

$stmt->execute();
$announcements = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Announcements | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .announcement-header {
            background: #0A5765;
            color: white;
            padding: 65px 0;
        }

        .announcement-card {
            background: white;
            border: 1px solid #e5eeee;
            border-radius: 15px;
            padding: 25px;
            height: 100%;
            box-shadow: 0 4px 15px rgba(0,0,0,0.04);
        }

        .announcement-date {
            color: #16818A;
            font-size: 13px;
            font-weight: 600;
        }

        .announcement-title {
            color: #0A5765;
            font-weight: 700;
            margin: 12px 0;
        }

        .announcement-content {
            color: #52666A;
            line-height: 1.8;
            white-space: pre-line;
        }

        .empty-announcement {
            background: white;
            border-radius: 15px;
            padding: 60px 20px;
            text-align: center;
        }

        .empty-announcement i {
            font-size: 45px;
            color: #16818A;
        }
    </style>
</head>

<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top">
    <div class="container">

        <a class="navbar-brand fw-bold" href="index.php">
            <span class="brand-icon">
                <i class="bi bi-mortarboard-fill"></i>
            </span>
            MPP CONNECT
        </a>

        <button class="navbar-toggler" type="button"
            data-bs-toggle="collapse"
            data-bs-target="#mainNavbar">

            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">

                <li class="nav-item">
                    <a class="nav-link" href="index.php">Home</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="announcements.php">Announcements</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="index.php#services">Services</a>
                </li>

                <li class="nav-item">
                    <a href="admin-login.php" class="btn btn-primary-custom">
                        Admin Login
                    </a>
                </li>

            </ul>

        </div>
    </div>
</nav>


<!-- HEADER -->
<section class="announcement-header">
    <div class="container">

        <span class="text-uppercase small">
            <i class="bi bi-megaphone-fill me-2"></i>
            MPP UiTM Cawangan Selangor
        </span>

        <h1 class="fw-bold mt-3">Announcements</h1>

        <p class="mb-0">
            Stay updated with the latest news, notices and announcements from MPP.
        </p>

    </div>
</section>


<!-- ANNOUNCEMENTS -->
<section class="py-5" style="background:#F5F8F8;">

    <div class="container">

        <div class="mb-4">
            <h3 class="fw-bold" style="color:#0A5765;">
                Latest Updates
            </h3>

            <p class="text-secondary">
                Official announcements and important information for students.
            </p>
        </div>

        <?php if (count($announcements) > 0): ?>

            <div class="row g-4">

                <?php foreach ($announcements as $announcement): ?>

                    <div class="col-lg-6">

                        <div class="announcement-card">

                            <div class="announcement-date">
                                <i class="bi bi-calendar-event me-2"></i>

                                <?php
                                $date = $announcement['publish_date']
                                    ?: $announcement['created_at'];

                                echo e(date("d F Y, h:i A", strtotime($date)));
                                ?>
                            </div>

                            <h4 class="announcement-title">
                                <?php echo e($announcement['title']); ?>
                            </h4>

                            <div class="announcement-content">
                                <?php echo e($announcement['content']); ?>
                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-announcement">

                <i class="bi bi-megaphone"></i>

                <h4 class="mt-3 fw-bold" style="color:#0A5765;">
                    No Announcements Yet
                </h4>

                <p class="text-secondary mb-0">
                    There are currently no published announcements.
                    Please check again later.
                </p>

            </div>

        <?php endif; ?>

    </div>

</section>


<!-- FOOTER -->
<footer class="footer">
    <div class="container">

        <div class="row align-items-center">

            <div class="col-md-6">
                <strong>MPP CONNECT</strong>
                <p>MPP UiTM Cawangan Selangor</p>
            </div>

            <div class="col-md-6 text-md-end">
                <small>
                    &copy; <?php echo date("Y"); ?>
                    MPP Connect. All Rights Reserved.
                </small>
            </div>

        </div>

    </div>
</footer>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
