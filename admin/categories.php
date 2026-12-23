```php
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = "";
$messageType = "success";

// Add category
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $message = "Invalid request. Please refresh the page.";
        $messageType = "danger";

    } else {

        $categoryName = trim($_POST['category_name'] ?? "");

        if ($categoryName === "") {
            $message = "Please enter a category name.";
            $messageType = "danger";

        } elseif (mb_strlen($categoryName) > 100) {
            $message = "Category name must not exceed 100 characters.";
            $messageType = "danger";

        } else {

            $check = $pdo->prepare("
                SELECT category_id
                FROM item_categories
                WHERE LOWER(category_name) = LOWER(?)
                LIMIT 1
            ");

            $check->execute([$categoryName]);

            if ($check->fetch()) {
                $message = "This category already exists.";
                $messageType = "warning";

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO item_categories (category_name)
                    VALUES (?)
                ");

                $stmt->execute([$categoryName]);

                $message = "Category added successfully!";
                $messageType = "success";
            }
        }
    }
}

// Get categories
$stmt = $pdo->query("
    SELECT
        c.category_id,
        c.category_name,
        COUNT(i.item_id) AS total_items
    FROM item_categories c
    LEFT JOIN items i
        ON c.category_id = i.category_id
    GROUP BY c.category_id, c.category_name
    ORDER BY c.category_id DESC
");

$categories = $stmt->fetchAll();

$totalCategories = count($categories);
$totalItems = 0;

foreach ($categories as $category) {
    $totalItems += (int)$category['total_items'];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Category Management | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .page-heading {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
            color: #263B40;
        }

        .category-card,
        .category-table {
            background: #fff;
            border: 1px solid #E8EEEE;
            border-radius: 14px;
            padding: 22px;
            height: 100%;
        }

        .category-icon {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: #E7F1F1;
            color: #0A5765;
            font-size: 21px;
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

        .form-control:focus {
            border-color: #16818A;
            box-shadow: 0 0 0 .2rem rgba(22,129,138,.12);
        }

        .table th {
            color: #718387;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }
    </style>
</head>

<body>

<div class="admin-wrapper">

    <!-- SHARED SIDEBAR -->
    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOPBAR -->
        <div class="topbar">

            <div>
                <h4>Category Management</h4>
                <small class="text-muted">Manage equipment categories</small>
            </div>

            <div class="admin-profile">

                <div class="admin-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

                <span>
                    <?= e($_SESSION['admin_name'] ?? 'Administrator') ?>
                </span>

            </div>

        </div>

        <!-- PAGE HEADING -->
        <div class="mb-4">

            <h3 class="page-heading">Equipment Categories</h3>

            <p class="text-muted">
                Organise and manage equipment categories in MPP CONNECT.
            </p>

        </div>

        <!-- ALERT -->
        <?php if ($message !== ""): ?>

            <div class="alert alert-<?= e($messageType) ?> alert-dismissible fade show">

                <?= e($message) ?>

                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

            </div>

        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-md-6">

                <div class="category-card">

                    <div class="category-icon mb-3">
                        <i class="bi bi-tags"></i>
                    </div>

                    <h3 class="fw-bold">
                        <?= number_format($totalCategories) ?>
                    </h3>

                    <p class="text-muted mb-0">
                        Total Categories
                    </p>

                </div>

            </div>

            <div class="col-md-6">

                <div class="category-card">

                    <div class="category-icon mb-3">
                        <i class="bi bi-box-seam"></i>
                    </div>

                    <h3 class="fw-bold">
                        <?= number_format($totalItems) ?>
                    </h3>

                    <p class="text-muted mb-0">
                        Total Equipment Records
                    </p>

                </div>

            </div>

        </div>

        <!-- CATEGORY CONTENT -->
        <div class="row g-4">

            <!-- ADD CATEGORY -->
            <div class="col-lg-4">

                <div class="category-card">

                    <h5 class="fw-bold mb-3">
                        <i class="bi bi-plus-circle me-2"></i>
                        Add New Category
                    </h5>

                    <p class="text-muted small">
                        Enter a name for your new equipment category.
                    </p>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <div class="mb-3">

                            <label class="form-label fw-semibold">
                                Category Name
                            </label>

                            <input
                                type="text"
                                name="category_name"
                                class="form-control"
                                placeholder="e.g. Audio Equipment"
                                maxlength="100"
                                required
                            >

                        </div>

                        <button type="submit" class="btn btn-teal w-100">

                            <i class="bi bi-plus-lg me-2"></i>
                            Add Category

                        </button>

                    </form>

                </div>

            </div>

            <!-- CATEGORY LIST -->
            <div class="col-lg-8">

                <div class="category-table">

                    <div class="d-flex justify-content-between align-items-center mb-3">

                        <h5 class="fw-bold mb-0">
                            Category List
                        </h5>

                        <span class="badge text-bg-light">
                            <?= number_format($totalCategories) ?> Categories
                        </span>

                    </div>

                    <div class="table-responsive">

                        <table class="table align-middle">

                            <thead>

                                <tr>
                                    <th>ID</th>
                                    <th>Category Name</th>
                                    <th>Equipment</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (empty($categories)): ?>

                                    <tr>
                                        <td colspan="3" class="text-center py-4 text-muted">
                                            No categories added yet.
                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($categories as $category): ?>

                                        <tr>

                                            <td>
                                                #<?= e($category['category_id']) ?>
                                            </td>

                                            <td class="fw-semibold">
                                                <?= e($category['category_name']) ?>
                                            </td>

                                            <td>
                                                <span class="badge rounded-pill text-bg-light">
                                                    <?= (int)$category['total_items'] ?> items
                                                </span>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

        </div>

        <!-- FOOTER -->
        <footer class="text-center text-muted mt-4 small">
            © <?= date('Y') ?> MPP CONNECT. All Rights Reserved.
        </footer>

    </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
```