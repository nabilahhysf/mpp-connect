
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$itemId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$itemId) {
    header("Location: inventory.php");
    exit;
}

// Get equipment details
$stmt = $pdo->prepare("
    SELECT *
    FROM items
    WHERE item_id = :id
");
$stmt->execute(['id' => $itemId]);
$item = $stmt->fetch();

if (!$item) {
    header("Location: inventory.php?error=notfound");
    exit;
}

// Get categories
$categories = $pdo->query("
    SELECT category_id, category_name
    FROM item_categories
    ORDER BY category_name ASC
")->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        die("Invalid request. Please refresh the page.");
    }

    $itemName = trim($_POST['item_name'] ?? '');
    $categoryId = filter_var(
        $_POST['category_id'] ?? '',
        FILTER_VALIDATE_INT
    );
    $description = trim($_POST['description'] ?? '');
    $quantity = filter_var(
        $_POST['quantity'] ?? '',
        FILTER_VALIDATE_INT
    );
    $rentalFee = $_POST['rental_fee'] ?? '';
    $deposit = $_POST['deposit'] ?? '';
    $itemStatus = $_POST['item_status'] ?? '';

    if ($itemName === '') {
        $errors[] = "Equipment name is required.";
    }

    if (!$categoryId) {
        $errors[] = "Please select a category.";
    } else {
        $checkCategory = $pdo->prepare("
            SELECT category_id
            FROM item_categories
            WHERE category_id = ?
        ");
        $checkCategory->execute([$categoryId]);

        if (!$checkCategory->fetch()) {
            $errors[] = "Selected category does not exist.";
        }
    }

    if ($quantity === false || $quantity < 0) {
        $errors[] = "Quantity must be zero or more.";
    }

    if (!is_numeric($rentalFee) || $rentalFee < 0) {
        $errors[] = "Please enter a valid rental fee.";
    }

    if (!is_numeric($deposit) || $deposit < 0) {
        $errors[] = "Please enter a valid deposit.";
    }

    $allowedStatuses = [
        'available',
        'unavailable',
        'maintenance'
    ];

    if (!in_array($itemStatus, $allowedStatuses, true)) {
        $errors[] = "Invalid equipment status.";
    }

    if (empty($errors)) {
        $update = $pdo->prepare("
            UPDATE items
            SET
                category_id = :category_id,
                item_name = :item_name,
                description = :description,
                quantity = :quantity,
                rental_fee = :rental_fee,
                deposit = :deposit,
                item_status = :item_status
            WHERE item_id = :item_id
        ");

        $update->execute([
            'category_id' => $categoryId,
            'item_name' => $itemName,
            'description' => $description,
            'quantity' => $quantity,
            'rental_fee' => $rentalFee,
            'deposit' => $deposit,
            'item_status' => $itemStatus,
            'item_id' => $itemId
        ]);

        header("Location: inventory.php?updated=1");
        exit;
    }

    // Keep submitted values if validation fails
    $item['item_name'] = $itemName;
    $item['category_id'] = $categoryId;
    $item['description'] = $description;
    $item['quantity'] = $quantity;
    $item['rental_fee'] = $rentalFee;
    $item['deposit'] = $deposit;
    $item['item_status'] = $itemStatus;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Equipment | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">
</head>

<body>

<div class="admin-wrapper">

    <aside class="sidebar">
        <div class="sidebar-brand">MPP CONNECT</div>

        <ul class="sidebar-menu">
            <li>
                <a href="dashboard.php">
                    <i class="bi bi-grid"></i> Dashboard
                </a>
            </li>
            <li>
                <a href="inventory.php" class="active">
                    <i class="bi bi-box-seam"></i> Inventory
                </a>
            </li>
            <li>
                <a href="categories.php">
                    <i class="bi bi-tags"></i> Categories
                </a>
            </li>
        </ul>
    </aside>

    <main class="main-content">

        <div class="topbar">
            <div>
                <h4>Edit Equipment</h4>
                <small class="text-muted">Update equipment information</small>
            </div>

            <a href="inventory.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Back to Inventory
            </a>
        </div>

        <div class="content-card">

            <h5 class="mb-4">Equipment Details</h5>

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

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <div class="mb-3">
                    <label class="form-label">Equipment Name</label>
                    <input
                        type="text"
                        name="item_name"
                        class="form-control"
                        maxlength="150"
                        value="<?= e($item['item_name']) ?>"
                        required
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label">Category</label>
                    <select name="category_id" class="form-select" required>
                        <option value="">Select Category</option>

                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= e($category['category_id']) ?>"
                                <?= (string)$item['category_id'] === (string)$category['category_id'] ? 'selected' : '' ?>
                            >
                                <?= e($category['category_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea
                        name="description"
                        class="form-control"
                        rows="4"
                    ><?= e($item['description']) ?></textarea>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Quantity</label>
                        <input
                            type="number"
                            name="quantity"
                            class="form-control"
                            min="0"
                            value="<?= e($item['quantity']) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Rental Fee (RM)</label>
                        <input
                            type="number"
                            name="rental_fee"
                            class="form-control"
                            min="0"
                            step="0.01"
                            value="<?= e($item['rental_fee']) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Deposit (RM)</label>
                        <input
                            type="number"
                            name="deposit"
                            class="form-control"
                            min="0"
                            step="0.01"
                            value="<?= e($item['deposit']) ?>"
                            required
                        >
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Equipment Status</label>
                    <select name="item_status" class="form-select" required>
                        <option value="available" <?= $item['item_status'] === 'available' ? 'selected' : '' ?>>
                            Available
                        </option>
                        <option value="unavailable" <?= $item['item_status'] === 'unavailable' ? 'selected' : '' ?>>
                            Unavailable
                        </option>
                        <option value="maintenance" <?= $item['item_status'] === 'maintenance' ? 'selected' : '' ?>>
                            Under Maintenance
                        </option>
                    </select>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-circle"></i> Save Changes
                    </button>

                    <a href="inventory.php" class="btn btn-light">
                        Cancel
                    </a>
                </div>

            </form>

        </div>

    </main>

</div>

</body>
</html>
