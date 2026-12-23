
<?php
session_start();

require_once __DIR__ . "/../config/database.php";

// Admin access protection
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = "";

$itemName = "";
$categoryId = "";
$description = "";
$quantity = "1";
$rentalFee = "0.00";
$deposit = "0.00";
$itemStatus = "available";

// Get categories
$stmt = $pdo->query("
    SELECT category_id, category_name
    FROM item_categories
    ORDER BY category_name ASC
");

$categories = $stmt->fetchAll();

// Process form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $itemName = trim($_POST['item_name'] ?? "");
        $categoryId = $_POST['category_id'] ?? "";
        $description = trim($_POST['description'] ?? "");
        $quantity = trim($_POST['quantity'] ?? "");
        $rentalFee = trim($_POST['rental_fee'] ?? "0");
        $deposit = trim($_POST['deposit'] ?? "0");
        $itemStatus = $_POST['item_status'] ?? "available";

        // Validate required fields
        if (
            $itemName === "" ||
            $categoryId === "" ||
            $quantity === ""
        ) {
            $error = "Please complete all required fields.";

        } elseif (mb_strlen($itemName) > 150) {
            $error = "Equipment name must not exceed 150 characters.";

        } elseif (!ctype_digit($categoryId)) {
            $error = "Please select a valid category.";

        } elseif (!ctype_digit($quantity) || (int)$quantity < 0) {
            $error = "Quantity must be a valid number (0 or above).";

        } elseif (
            !is_numeric($rentalFee) ||
            (float)$rentalFee < 0 ||
            (float)$rentalFee > 99999999.99
        ) {
            $error = "Please enter a valid rental fee.";

        } elseif (
            !is_numeric($deposit) ||
            (float)$deposit < 0 ||
            (float)$deposit > 99999999.99
        ) {
            $error = "Please enter a valid deposit amount.";

        } elseif (
            !in_array(
                $itemStatus,
                ['available', 'unavailable', 'maintenance'],
                true
            )
        ) {
            $error = "Invalid equipment status.";

        } else {

            try {

                // Check category exists
                $check = $pdo->prepare("
                    SELECT category_id
                    FROM item_categories
                    WHERE category_id = ?
                ");

                $check->execute([$categoryId]);

                if (!$check->fetch()) {
                    $error = "Selected category does not exist.";

                } else {

                    // Insert equipment
                    $stmt = $pdo->prepare("
                        INSERT INTO items (
                            category_id,
                            item_name,
                            description,
                            quantity,
                            rental_fee,
                            deposit,
                            item_status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        (int)$categoryId,
                        $itemName,
                        $description !== "" ? $description : null,
                        (int)$quantity,
                        number_format((float)$rentalFee, 2, '.', ''),
                        number_format((float)$deposit, 2, '.', ''),
                        $itemStatus
                    ]);

                    // Redirect to avoid duplicate submission
                    header("Location: inventory.php?added=1");
                    exit;
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "Unable to add equipment. Please try again.";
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

    <title>Add Equipment | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>

        .page-heading {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            color: #263B40;
        }

        .form-card {
            background: white;
            border: 1px solid #E8EEEE;
            border-radius: 14px;
            padding: 28px;
        }

        .form-label {
            font-weight: 600;
            font-size: 14px;
            color: #263B40;
        }

        .form-control,
        .form-select {
            min-height: 45px;
            border-radius: 8px;
            border-color: #DCE5E5;
            font-size: 14px;
        }

        textarea.form-control {
            min-height: 110px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #16818A;
            box-shadow: 0 0 0 .2rem rgba(22,129,138,.12);
        }

        .btn-teal {
            background: #0A5765;
            color: white;
            border: none;
        }

        .btn-teal:hover {
            background: #08434D;
            color: white;
        }

        .required {
            color: #DC3545;
        }

        .section-title {
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
            font-size: 17px;
            margin-bottom: 20px;
        }

    </style>

</head>

<body>

<div class="admin-wrapper">

    <!-- Sidebar -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            MPP CONNECT
        </div>

        <ul class="sidebar-menu">

            <li>
                <a href="dashboard.php">
                    <i class="bi bi-grid"></i>
                    Dashboard
                </a>
            </li>

            <li>
                <a href="inventory.php" class="active">
                    <i class="bi bi-box-seam"></i>
                    Inventory
                </a>
            </li>

            <li>
                <a href="categories.php">
                    <i class="bi bi-tags"></i>
                    Categories
                </a>
            </li>

            <li>
                <a href="#">
                    <i class="bi bi-calendar-check"></i>
                    Bookings
                </a>
            </li>

            <li>
                <a href="#">
                    <i class="bi bi-door-open"></i>
                    Room Management
                </a>
            </li>

            <li>
                <a href="#">
                    <i class="bi bi-chat-left-text"></i>
                    Complaints
                </a>
            </li>

        </ul>

    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <div class="topbar">

            <h4>Add Equipment</h4>

            <div class="admin-profile">

                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

                <span>
                    <?= e($_SESSION['admin_name'] ?? 'Administrator') ?>
                </span>

            </div>

        </div>

        <!-- Heading -->
        <div class="mb-4">

            <a href="inventory.php"
               class="text-decoration-none small"
               style="color:#0A5765;">

                <i class="bi bi-arrow-left me-1"></i>
                Back to Inventory

            </a>

            <h3 class="page-heading mt-3">
                Add New Equipment
            </h3>

            <p class="text-muted">
                Enter the equipment information below.
            </p>

        </div>

        <!-- Error -->
        <?php if ($error !== ""): ?>

            <div class="alert alert-danger">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <!-- Form -->
        <div class="form-card">

            <?php if (empty($categories)): ?>

                <div class="alert alert-warning">

                    <i class="bi bi-exclamation-triangle me-2"></i>

                    No categories found. Please add a category first.

                    <a href="categories.php" class="fw-bold">
                        Manage Categories
                    </a>

                </div>

            <?php else: ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <!-- Basic Information -->
                    <h5 class="section-title">
                        <i class="bi bi-info-circle me-2"></i>
                        Basic Information
                    </h5>

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Equipment Name <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                name="item_name"
                                class="form-control"
                                placeholder="e.g. Wireless Microphone"
                                maxlength="150"
                                value="<?= e($itemName) ?>"
                                required
                            >

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Category <span class="required">*</span>
                            </label>

                            <select
                                name="category_id"
                                class="form-select"
                                required
                            >

                                <option value="">Select Category</option>

                                <?php foreach ($categories as $category): ?>

                                    <option
                                        value="<?= e($category['category_id']) ?>"
                                        <?= (string)$categoryId === (string)$category['category_id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($category['category_name']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-12">

                            <label class="form-label">
                                Description
                            </label>

                            <textarea
                                name="description"
                                class="form-control"
                                placeholder="Enter equipment description..."
                            ><?= e($description) ?></textarea>

                        </div>

                    </div>

                    <hr class="my-4">

                    <!-- Stock and Fees -->
                    <h5 class="section-title">
                        <i class="bi bi-box-seam me-2"></i>
                        Stock & Rental Details
                    </h5>

                    <div class="row g-3">

                        <div class="col-md-4">

                            <label class="form-label">
                                Quantity <span class="required">*</span>
                            </label>

                            <input
                                type="number"
                                name="quantity"
                                class="form-control"
                                min="0"
                                step="1"
                                value="<?= e($quantity) ?>"
                                required
                            >

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Rental Fee (RM)
                            </label>

                            <input
                                type="number"
                                name="rental_fee"
                                class="form-control"
                                min="0"
                                max="99999999.99"
                                step="0.01"
                                value="<?= e($rentalFee) ?>"
                            >

                        </div>

                        <div class="col-md-4">

                            <label class="form-label">
                                Deposit (RM)
                            </label>

                            <input
                                type="number"
                                name="deposit"
                                class="form-control"
                                min="0"
                                max="99999999.99"
                                step="0.01"
                                value="<?= e($deposit) ?>"
                            >

                        </div>

                    </div>

                    <hr class="my-4">

                    <!-- Status -->
                    <h5 class="section-title">
                        <i class="bi bi-clipboard-check me-2"></i>
                        Equipment Status
                    </h5>

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Status
                            </label>

                            <select
                                name="item_status"
                                class="form-select"
                            >

                                <option value="available"
                                    <?= $itemStatus === 'available' ? 'selected' : '' ?>>
                                    Available
                                </option>

                                <option value="unavailable"
                                    <?= $itemStatus === 'unavailable' ? 'selected' : '' ?>>
                                    Unavailable
                                </option>

                                <option value="maintenance"
                                    <?= $itemStatus === 'maintenance' ? 'selected' : '' ?>>
                                    Maintenance
                                </option>

                            </select>

                        </div>

                    </div>

                    <!-- Buttons -->
                    <div class="d-flex justify-content-end gap-2 mt-4">

                        <a href="inventory.php" class="btn btn-light px-4">
                            Cancel
                        </a>

                        <button
                            type="submit"
                            class="btn btn-teal px-4"
                        >
                            <i class="bi bi-plus-lg me-2"></i>
                            Save Equipment
                        </button>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    </main>

</div>

</body>
</html>
