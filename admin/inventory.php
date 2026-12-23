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

// Search and filters
$search = trim($_GET['search'] ?? '');
$categoryFilter = $_GET['category'] ?? '';
$statusFilter = $_GET['status_filter'] ?? '';

// Statistics
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_equipment,
        COALESCE(SUM(quantity), 0) AS total_stock,
        COALESCE(SUM(CASE WHEN item_status = 'available' THEN 1 ELSE 0 END), 0) AS available_equipment,
        COALESCE(SUM(CASE WHEN item_status = 'maintenance' THEN 1 ELSE 0 END), 0) AS maintenance_equipment
    FROM items
")->fetch();

// Categories
$categories = $pdo->query("
    SELECT category_id, category_name
    FROM item_categories
    ORDER BY category_name ASC
")->fetchAll();

// Inventory query (Fixed duplicate PDO placeholder)
$sql = "
    SELECT
        items.*,
        item_categories.category_name
    FROM items
    LEFT JOIN item_categories
        ON items.category_id = item_categories.category_id
    WHERE 1=1
";

$params = [];

if ($search !== '') {
    $sql .= " AND (
        items.item_name LIKE :search_item
        OR item_categories.category_name LIKE :search_cat
    )";
    $keyword = "%{$search}%";
    $params[':search_item'] = $keyword;
    $params[':search_cat'] = $keyword;
}

if ($categoryFilter !== '' && filter_var($categoryFilter, FILTER_VALIDATE_INT) !== false) {
    $sql .= " AND items.category_id = :category";
    $params[':category'] = (int)$categoryFilter;
}

$allowedStatuses = ['available', 'unavailable', 'maintenance'];

if (in_array($statusFilter, $allowedStatuses, true)) {
    $sql .= " AND items.item_status = :status";
    $params[':status'] = $statusFilter;
}

$sql .= " ORDER BY items.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .inventory-stat {
            background: #fff;
            border: 1px solid #e8eeee;
            border-radius: 14px;
            padding: 20px;
            height: 100%;
        }
        .inventory-stat .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #E7F1F1;
            color: #0A5765;
            font-size: 20px;
            margin-bottom: 12px;
        }
        .inventory-stat h3 { font-weight: 700; margin: 0; }
        .inventory-stat p { color: #718387; font-size: 13px; margin: 4px 0 0; }
        .content-card, .filter-card {
            background: #fff;
            border: 1px solid #e8eeee;
            border-radius: 14px;
            padding: 22px;
        }
        .equipment-name { font-weight: 600; color: #263B40; }
        .equipment-description { color: #718387; font-size: 12px; }
        .status-badge {
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        .status-available { background: #d9f4e4; color: #167342; }
        .status-unavailable { background: #fce5e5; color: #b42318; }
        .status-maintenance { background: #fff0d4; color: #996000; }
        .table th { color: #718387; font-size: 12px; text-transform: uppercase; white-space: nowrap; }
        .table td { vertical-align: middle; }
        .btn-primary { background: #0A5765; border-color: #0A5765; }
        .btn-primary:hover { background: #08434D; border-color: #08434D; }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <?php require_once __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <main class="main-content">
        <div class="topbar">
            <div>
                <h4>Inventory Management</h4>
                <small class="text-muted">Manage MPP equipment and inventory</small>
            </div>
            <div class="admin-profile">
                <div class="admin-avatar"><i class="bi bi-person-fill"></i></div>
                <span><?= e($_SESSION['admin_name'] ?? 'Administrator') ?></span>
            </div>
        </div>

        <?php if (($_GET['added'] ?? '') === '1'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle"></i> Equipment added successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (($_GET['updated'] ?? '') === '1'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle"></i> Equipment updated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (($_GET['status'] ?? '') === 'deactivated'): ?>
            <div class="alert alert-warning alert-dismissible fade show">
                <i class="bi bi-pause-circle"></i> Equipment deactivated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif (($_GET['status'] ?? '') === 'reactivated'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle"></i> Equipment reactivated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (($_GET['error'] ?? '') === 'notfound'): ?>
            <div class="alert alert-danger">Equipment record could not be found.</div>
        <?php elseif (($_GET['error'] ?? '') === 'invalid'): ?>
            <div class="alert alert-danger">Invalid equipment request.</div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h5 class="fw-bold mb-1">Equipment Inventory</h5>
                <p class="text-muted mb-0">View and manage all registered equipment.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="categories.php" class="btn btn-outline-secondary">
                    <i class="bi bi-tags"></i> Categories
                </a>
                <a href="add-equipment.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Add Equipment
                </a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-6 col-xl-3">
                <div class="inventory-stat">
                    <div class="stat-icon"><i class="bi bi-box-seam"></i></div>
                    <h3><?= number_format((int)$stats['total_equipment']) ?></h3>
                    <p>Total Equipment</p>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="inventory-stat">
                    <div class="stat-icon"><i class="bi bi-boxes"></i></div>
                    <h3><?= number_format((int)$stats['total_stock']) ?></h3>
                    <p>Total Stock Quantity</p>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="inventory-stat">
                    <div class="stat-icon"><i class="bi bi-check-circle"></i></div>
                    <h3><?= number_format((int)$stats['available_equipment']) ?></h3>
                    <p>Available Equipment</p>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="inventory-stat">
                    <div class="stat-icon"><i class="bi bi-tools"></i></div>
                    <h3><?= number_format((int)$stats['maintenance_equipment']) ?></h3>
                    <p>Under Maintenance</p>
                </div>
            </div>
        </div>

        <div class="filter-card mb-4">
            <form method="GET">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Search Equipment</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Search equipment or category..." value="<?= e($search) ?>">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Category</label>
                        <select name="category" class="form-select">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category['category_id']) ?>" <?= (string)$categoryFilter === (string)$category['category_id'] ? 'selected' : '' ?>>
                                    <?= e($category['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select name="status_filter" class="form-select">
                            <option value="">All Status</option>
                            <option value="available" <?= $statusFilter === 'available' ? 'selected' : '' ?>>Available</option>
                            <option value="unavailable" <?= $statusFilter === 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
                            <option value="maintenance" <?= $statusFilter === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="inventory.php" class="btn btn-light"><i class="bi bi-arrow-counterclockwise"></i></a>
                    </div>
                </div>
            </form>
        </div>

        <div class="content-card">
            <div class="mb-3">
                <h5 class="fw-bold mb-1">Equipment List</h5>
                <small class="text-muted"><?= count($items) ?> equipment record(s) found</small>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Equipment</th>
                            <th>Category</th>
                            <th>Quantity</th>
                            <th>Rental Fee</th>
                            <th>Deposit</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5">
                                <i class="bi bi-inbox fs-1 text-muted"></i>
                                <p class="text-muted mt-2 mb-0">No equipment found.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>#<?= e($item['item_id']) ?></td>
                                <td>
                                    <div class="equipment-name"><?= e($item['item_name']) ?></div>
                                    <div class="equipment-description"><?= e($item['description'] ?? 'No description') ?></div>
                                </td>
                                <td><?= e($item['category_name'] ?? 'Uncategorized') ?></td>
                                <td><?= number_format((int)$item['quantity']) ?></td>
                                <td>RM <?= number_format((float)$item['rental_fee'], 2) ?></td>
                                <td>RM <?= number_format((float)$item['deposit'], 2) ?></td>
                                <td>
                                    <?php if ($item['item_status'] === 'available'): ?>
                                        <span class="status-badge status-available">Available</span>
                                    <?php elseif ($item['item_status'] === 'unavailable'): ?>
                                        <span class="status-badge status-unavailable">Unavailable</span>
                                    <?php else: ?>
                                        <span class="status-badge status-maintenance">Maintenance</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <a href="edit-equipment.php?id=<?= e($item['item_id']) ?>" class="btn btn-sm btn-outline-primary" title="Edit Equipment">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        <?php if ($item['item_status'] === 'available'): ?>
                                            <form method="POST" action="toggle-equipment.php" class="d-inline" onsubmit="return confirm('Are you sure you want to deactivate this equipment?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item['item_id']) ?>">
                                                <input type="hidden" name="action" value="deactivate">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Deactivate">
                                                    <i class="bi bi-pause-circle"></i>
                                                </button>
                                            </form>
                                        <?php elseif ($item['item_status'] === 'unavailable'): ?>
                                            <form method="POST" action="toggle-equipment.php" class="d-inline" onsubmit="return confirm('Reactivate this equipment?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item['item_id']) ?>">
                                                <input type="hidden" name="action" value="reactivate">
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Reactivate">
                                                    <i class="bi bi-play-circle"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Under Maintenance">
                                                <i class="bi bi-tools"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <footer class="text-center text-muted mt-4 small">
            © <?= date('Y') ?> MPP CONNECT. All Rights Reserved.
        </footer>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>