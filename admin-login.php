<?php
session_start();

require_once __DIR__ . "/config/database.php";

// Redirect to dashboard if admin is already logged in
if (isset($_SESSION['admin_id'])) {
    header("Location: admin/dashboard.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = "";
$username = "";

// Handle login form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $username = trim($_POST['username'] ?? "");
        $password = $_POST['password'] ?? "";

        if ($username === "" || $password === "") {
            $error = "Please enter your username and password.";
        } else {

            try {
                $stmt = $pdo->prepare("
                    SELECT
                        users.user_id,
                        users.full_name,
                        users.email,
                        users.password,
                        users.status
                    FROM users
                    INNER JOIN roles
                        ON users.role_id = roles.role_id
                    WHERE users.email = :username
                    AND roles.role_name = 'admin'
                    LIMIT 1
                ");

                $stmt->execute([
                    ":username" => $username
                ]);

                $admin = $stmt->fetch();

                if (
                    $admin &&
                    $admin['status'] === 'active' &&
                    password_verify($password, $admin['password'])
                ) {

                    // Regenerate session ID to prevent session fixation
                    session_regenerate_id(true);

                    // Store admin session data
                    $_SESSION['admin_id'] = $admin['user_id'];
                    $_SESSION['admin_name'] = $admin['full_name'];

                    // Refresh CSRF token
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header("Location: admin/dashboard.php");
                    exit;

                } else {
                    $error = "Incorrect username or password.";
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "Unable to log in. Please try again later.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Login | MPP CONNECT</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        :root {
            --primary: #0A5765;
            --primary-dark: #08434D;
            --accent: #16818A;
            --light-teal: #E7F1F1;
            --background: #F5F8F8;
            --text: #263B40;
            --muted: #718387;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--background);
            font-family: 'Inter', sans-serif;
            color: var(--text);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-wrapper {
            width: 100%;
            max-width: 950px;
            min-height: 570px;
            background: white;
            border-radius: 22px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 1fr 1fr;
            box-shadow: 0 15px 50px rgba(10, 87, 101, 0.10);
        }

        .login-banner {
            background: linear-gradient(145deg, var(--primary), var(--accent));
            color: white;
            padding: 55px 45px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .brand {
            font-family: 'Poppins', sans-serif;
            font-size: 25px;
            font-weight: 700;
        }

        .brand span {
            color: #BFE6E6;
        }

        .banner-content h1 {
            font-family: 'Poppins', sans-serif;
            font-size: 34px;
            font-weight: 700;
            line-height: 1.35;
            margin-bottom: 18px;
        }

        .banner-content p {
            color: rgba(255,255,255,.85);
            line-height: 1.8;
            font-size: 14px;
        }

        .banner-icon {
            font-size: 55px;
            margin-bottom: 20px;
        }

        .banner-footer {
            font-size: 12px;
            color: rgba(255,255,255,.7);
        }

        .login-form-section {
            padding: 55px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-form-section h2 {
            font-family: 'Poppins', sans-serif;
            font-size: 26px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .subtitle {
            color: var(--muted);
            font-size: 14px;
            margin-bottom: 32px;
        }

        .form-label {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .form-control {
            min-height: 49px;
            border: 1px solid #DCE5E5;
            border-radius: 9px;
            padding: 12px 14px;
            font-size: 14px;
        }

        .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(22,129,138,.12);
        }

        .input-group-text {
            background: white;
            border-color: #DCE5E5;
            color: var(--muted);
        }

        .password-toggle {
            cursor: pointer;
        }

        .btn-login {
            width: 100%;
            min-height: 49px;
            border: none;
            border-radius: 9px;
            background: var(--primary);
            color: white;
            font-weight: 600;
            font-size: 14px;
            margin-top: 12px;
            transition: .2s;
        }

        .btn-login:hover {
            background: var(--primary-dark);
            color: white;
        }

        .alert {
            font-size: 13px;
            border-radius: 9px;
        }

        .back-home {
            display: inline-block;
            margin-top: 25px;
            text-align: center;
            color: var(--muted);
            font-size: 13px;
            text-decoration: none;
        }

        .back-home:hover {
            color: var(--primary);
        }

        .security-note {
            background: var(--light-teal);
            padding: 13px;
            border-radius: 9px;
            font-size: 12px;
            color: var(--primary);
            margin-top: 24px;
        }

        @media (max-width: 768px) {
            .login-wrapper {
                grid-template-columns: 1fr;
                max-width: 460px;
            }

            .login-banner {
                padding: 30px;
                min-height: 230px;
            }

            .banner-content h1 {
                font-size: 25px;
            }

            .banner-content p,
            .banner-footer {
                display: none;
            }

            .banner-icon {
                font-size: 35px;
                margin-bottom: 10px;
            }

            .login-form-section {
                padding: 35px 28px;
            }
        }
    </style>
</head>

<body>

<div class="login-wrapper">

    <!-- Left Banner -->
    <div class="login-banner">
        <div class="brand">
            MPP <span>CONNECT</span>
        </div>

        <div class="banner-content">
            <div class="banner-icon">
                <i class="bi bi-shield-lock"></i>
            </div>

            <h1>Welcome Back, Admin!</h1>

            <p>
                Access the MPP CONNECT administration
                system to manage student services,
                equipment bookings, room reservations
                and complaints.
            </p>
        </div>

        <div class="banner-footer">
            © <?= date('Y') ?> MPP CONNECT | UiTM Cawangan Selangor
        </div>
    </div>

    <!-- Right Login Form -->
    <div class="login-form-section">
        <h2>Admin Login</h2>

        <p class="subtitle">
            Sign in to access your administration dashboard.
        </p>

        <?php if (($_GET['logout'] ?? '') === 'success'): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle me-2"></i>
                You have been logged out successfully.
            </div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <!-- Username -->
            <div class="mb-3">
                <label for="username" class="form-label">
                    Username
                </label>

                <input
                    type="text"
                    name="username"
                    id="username"
                    class="form-control"
                    placeholder="Enter your username"
                    autocomplete="username"
                    value="<?= e($username) ?>"
                    required
                >
            </div>

            <!-- Password -->
            <div class="mb-3">
                <label for="password" class="form-label">
                    Password
                </label>

                <div class="input-group">
                    <input
                        type="password"
                        name="password"
                        id="password"
                        class="form-control"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <span
                        class="input-group-text password-toggle"
                        onclick="togglePassword()"
                    >
                        <i class="bi bi-eye" id="toggleIcon"></i>
                    </span>
                </div>
            </div>

            <button type="submit" class="btn btn-login">
                <i class="bi bi-box-arrow-in-right me-2"></i>
                Sign In
            </button>
        </form>

        <div class="security-note">
            <i class="bi bi-shield-check me-2"></i>
            This portal is restricted to authorised MPP administrators only.
        </div>

        <a href="index.php" class="back-home">
            <i class="bi bi-arrow-left me-1"></i>
            Back to Homepage
        </a>
    </div>

</div>

<script>
function togglePassword() {
    const passwordInput = document.getElementById("password");
    const toggleIcon = document.getElementById("toggleIcon");

    if (passwordInput.type === "password") {
        passwordInput.type = "text";
        toggleIcon.classList.remove("bi-eye");
        toggleIcon.classList.add("bi-eye-slash");
    } else {
        passwordInput.type = "password";
        toggleIcon.classList.remove("bi-eye-slash");
        toggleIcon.classList.add("bi-eye");
    }
}
</script>

</body>
</html>