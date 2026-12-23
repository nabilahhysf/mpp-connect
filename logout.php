
<?php
session_start();

// Generate CSRF token
if (empty($_SESSION['logout_csrf'])) {
    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
}

// If logout is confirmed
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !isset($_SESSION['logout_csrf']) ||
        !hash_equals($_SESSION['logout_csrf'], $token)
    ) {
        die("Invalid request. Please try again.");
    }

    // Clear all session data
    $_SESSION = [];

    // Delete session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    // Destroy session
    session_destroy();

    header("Location: admin-login.php?logout=success");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Logout | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container d-flex justify-content-center align-items-center min-vh-100">

    <div class="card shadow-sm border-0 p-4 text-center" style="max-width: 420px; width: 100%;">

        <h4 class="mb-3">MPP CONNECT</h4>

        <p class="text-muted">
            Are you sure you want to log out from your admin account?
        </p>

        <form method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['logout_csrf']); ?>"
            >

            <button type="submit" class="btn btn-danger w-100 mb-2">
                Yes, Log Out
            </button>
        </form>

        <a href="admin/dashboard.php" class="btn btn-outline-secondary w-100">
            Cancel
        </a>

    </div>

</div>

</body>
</html>
