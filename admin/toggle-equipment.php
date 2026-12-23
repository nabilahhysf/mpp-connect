
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: inventory.php");
    exit;
}

// Verify CSRF token
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (!$sessionToken || !hash_equals($sessionToken, $submittedToken)) {
    die("Invalid request. Please refresh the page.");
}

$itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';

if (!$itemId || !in_array($action, ['deactivate', 'reactivate'], true)) {
    header("Location: inventory.php?error=invalid");
    exit;
}

// Check equipment exists
$stmt = $pdo->prepare("
    SELECT item_id, item_status
    FROM items
    WHERE item_id = ?
");
$stmt->execute([$itemId]);
$item = $stmt->fetch();

if (!$item) {
    header("Location: inventory.php?error=notfound");
    exit;
}

// Update equipment status
$newStatus = ($action === 'deactivate')
    ? 'unavailable'
    : 'available';

$update = $pdo->prepare("
    UPDATE items
    SET item_status = ?
    WHERE item_id = ?
");

$update->execute([$newStatus, $itemId]);

if ($action === 'deactivate') {
    header("Location: inventory.php?status=deactivated");
} else {
    header("Location: inventory.php?status=reactivated");
}

exit;
