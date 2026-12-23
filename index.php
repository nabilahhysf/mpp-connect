<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MPP Connect | UiTM Cawangan Selangor</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">
            <span class="brand-icon"><i class="bi bi-mortarboard-fill"></i></span>
            MPP CONNECT
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <li class="nav-item"><a class="nav-link active" href="#home">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="#services">Services</a></li>
                <li class="nav-item"><a class="nav-link" href="announcements.php">Announcements</a></li>
                <li class="nav-item"><a class="nav-link" href="#about">About MPP</a></li>
                <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                <li class="nav-item">
                    <a href="admin-login.php" class="btn btn-primary-custom">
                        Admin Login <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<section class="hero-section" id="home">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <span class="hero-label">
                    <i class="bi bi-stars me-2"></i> UiTM Cawangan Selangor
                </span>
                <h1>Your Campus,<br><span>Connected.</span></h1>
                <p class="hero-description">
                    Access student services, reserve facilities, manage bookings and connect with your student representatives — all in one platform.
                </p>
                <div class="d-flex flex-wrap gap-3 mt-4">
                    <a href="#services" class="btn btn-light btn-lg">
                        Explore Services <i class="bi bi-arrow-right ms-2"></i>
                    </a>
                    <a href="announcements.php" class="btn btn-outline-light btn-lg">
                        <i class="bi bi-megaphone me-2"></i> Announcements
                    </a>
                </div>
                <div class="hero-note mt-5">
                    <i class="bi bi-shield-check me-2"></i> One platform for better student services.
                </div>
            </div>

            <div class="col-lg-5 mt-5 mt-lg-0">
                <div class="hero-card">
                    <div class="hero-card-header">
                        <div>
                            <small>MPP CONNECT</small>
                            <h5>Student Services</h5>
                        </div>
                        <i class="bi bi-grid-fill"></i>
                    </div>

                    <a href="equipment-booking.php" class="mini-service text-decoration-none text-reset">
                        <div class="mini-icon blue"><i class="bi bi-box-seam"></i></div>
                        <div>
                            <strong>Rental Items</strong>
                            <small>Equipment reservation</small>
                        </div>
                        <i class="bi bi-chevron-right ms-auto"></i>
                    </a>

                    <a href="room-booking.php" class="mini-service text-decoration-none text-reset">
                        <div class="mini-icon purple"><i class="bi bi-calendar-check"></i></div>
                        <div>
                            <strong>Room Booking</strong>
                            <small>Reserve MPP facilities</small>
                        </div>
                        <i class="bi bi-chevron-right ms-auto"></i>
                    </a>

                    <a href="payment.php" class="mini-service text-decoration-none text-reset">
                        <div class="mini-icon green"><i class="bi bi-qr-code"></i></div>
                        <div>
                            <strong>QR Payment</strong>
                            <small>Payment and receipt submission</small>
                        </div>
                        <i class="bi bi-chevron-right ms-auto"></i>
                    </a>

                    <a href="complaint.php" class="mini-service text-decoration-none text-reset">
                        <div class="mini-icon orange"><i class="bi bi-chat-square-text"></i></div>
                        <div>
                            <strong>Student Feedback</strong>
                            <small>Complaints and suggestions</small>
                        </div>
                        <i class="bi bi-chevron-right ms-auto"></i>
                    </a>

                    <div class="hero-card-footer">
                        <i class="bi bi-check-circle-fill text-success me-2"></i> Everything in one place.
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="services-section" id="services">
    <div class="container">
        <div class="section-heading text-center">
            <span>OUR SERVICES</span>
            <h2>Everything You Need</h2>
            <p>Explore services provided by MPP to make your campus experience easier.</p>
        </div>

        <div class="row g-4 mt-3">
            <div class="col-md-6 col-lg-3">
                <div class="service-card">
                    <div class="service-icon blue"><i class="bi bi-box-seam"></i></div>
                    <h5>Rental Items</h5>
                    <p>Browse and request equipment available for student use.</p>
                    <a href="equipment-booking.php">Book Now <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="service-card">
                    <div class="service-icon purple"><i class="bi bi-building"></i></div>
                    <h5>Room Booking</h5>
                    <p>Check availability and reserve MPP meeting facilities.</p>
                    <a href="room-booking.php">Book Now <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="service-card">
                    <div class="service-icon green"><i class="bi bi-receipt"></i></div>
                    <h5>Payment</h5>
                    <p>Access QR payment information and submit transaction receipts.</p>
                    <a href="payment.php">Make Payment <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="service-card">
                    <div class="service-icon orange"><i class="bi bi-chat-square-text"></i></div>
                    <h5>Complaints</h5>
                    <p>Share feedback and submit complaints to MPP.</p>
                    <a href="complaint.php">Submit Feedback <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="about-section" id="about">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="about-visual">
                    <i class="bi bi-people-fill"></i>
                    <h3>Student Voice.<br>Student Service.</h3>
                    <p>MPP UiTM Cawangan Selangor</p>
                </div>
            </div>

            <div class="col-lg-6">
                <span class="section-label">ABOUT MPP CONNECT</span>
                <h2 class="about-title">Connecting Students<br>With Better Services.</h2>
                <p class="text-secondary">
                    MPP Connect is a digital platform designed to simplify student services and improve access to facilities managed by the Majlis Perwakilan Pelajar.
                </p>
                <p class="text-secondary">
                    From equipment rental to room reservations, everything is organised through one convenient platform.
                </p>
            </div>
        </div>
    </div>
</section>

<section class="contact-section" id="contact">
    <div class="container text-center">
        <span class="section-label">NEED ASSISTANCE?</span>
        <h2>We're Here to Help.</h2>
        <p>Have questions or need assistance? Share your feedback or contact your student representatives.</p>
        <a href="complaint.php" class="btn btn-primary-custom">
            Contact MPP <i class="bi bi-arrow-right ms-2"></i>
        </a>
    </div>
</section>

<footer class="footer">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-6">
                <strong>MPP CONNECT</strong>
                <p>MPP UiTM Cawangan Selangor</p>
            </div>
            <div class="col-md-6 text-md-end">
                <small>© <?= date("Y") ?> MPP Connect. All Rights Reserved.</small>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>