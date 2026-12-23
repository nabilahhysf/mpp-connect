
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../admin-login.php");
    exit;
}

require_once __DIR__ . "/../config/database.php";

date_default_timezone_set('Asia/Kuala_Lumpur');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$allowedStatuses = ['draft', 'published', 'archived'];

if (empty($_SESSION['announcement_csrf'])) {
    $_SESSION['announcement_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';

$title = '';
$content = '';
$publishDate = '';

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: null;

// HANDLE POST REQUEST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['announcement_csrf'], $token)
    ) {
        $errors[] = "Invalid security token. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        // SAVE ANNOUNCEMENT
        if ($action === 'save') {

            $id = filter_input(
                INPUT_POST,
                'announcement_id',
                FILTER_VALIDATE_INT
            ) ?: null;

            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $publishDate = trim($_POST['publish_date'] ?? '');

            if ($title === '' || mb_strlen($title) > 200) {
                $errors[] = "Title is required and must not exceed 200 characters.";
            }

            if ($content === '') {
                $errors[] = "Announcement content is required.";
            }

            $dateValue = null;

            if ($publishDate !== '') {

                $dateObject = DateTime::createFromFormat(
                    'Y-m-d\TH:i',
                    $publishDate
                );

                if (
                    !$dateObject ||
                    $dateObject->format('Y-m-d\TH:i') !== $publishDate
                ) {
                    $errors[] = "Please enter a valid publish date.";

                } else {
                    $dateValue = $dateObject->format('Y-m-d H:i:s');
                }
            }

            if (!$errors) {

                try {

                    if ($id) {

                        $check = $pdo->prepare("
                            SELECT announcement_id
                            FROM announcements
                            WHERE announcement_id = :id
                        ");

                        $check->execute([':id' => $id]);

                        if (!$check->fetch()) {
                            throw new RuntimeException("Announcement not found.");
                        }

                        $stmt = $pdo->prepare("
                            UPDATE announcements
                            SET
                                title = :title,
                                content = :content,
                                publish_date = :publish_date
                            WHERE announcement_id = :id
                        ");

                        $stmt->execute([
                            ':title' => $title,
                            ':content' => $content,
                            ':publish_date' => $dateValue,
                            ':id' => $id
                        ]);

                        $_SESSION['announcement_flash'] =
                            "Announcement updated successfully.";

                    } else {

                        $stmt = $pdo->prepare("
                            INSERT INTO announcements (
                                user_id,
                                title,
                                content,
                                publish_date,
                                announcement_status
                            )
                            VALUES (
                                :user_id,
                                :title,
                                :content,
                                :publish_date,
                                'draft'
                            )
                        ");

                        $stmt->execute([
                            ':user_id' => $_SESSION['admin_id'],
                            ':title' => $title,
                            ':content' => $content,
                            ':publish_date' => $dateValue
                        ]);

                        $_SESSION['announcement_flash'] =
                            "Announcement created as draft.";
                    }

                    $_SESSION['announcement_csrf'] =
                        bin2hex(random_bytes(32));

                    header("Location: announcements.php");
                    exit;

                } catch (Throwable $ex) {

                    error_log($ex->getMessage());

                    $errors[] =
                        "Unable to save announcement. Please try again.";
                }
            }

        // CHANGE ANNOUNCEMENT STATUS
        } elseif ($action === 'status') {

            $id = filter_input(
                INPUT_POST,
                'announcement_id',
                FILTER_VALIDATE_INT
            );

            $newStatus = $_POST['announcement_status'] ?? '';

            if (
                !$id ||
                !in_array($newStatus, $allowedStatuses, true)
            ) {
                $errors[] = "Invalid announcement or status.";

            } else {

                try {

                    $check = $pdo->prepare("
                        SELECT announcement_id
                        FROM announcements
                        WHERE announcement_id = :id
                    ");

                    $check->execute([':id' => $id]);

                    if (!$check->fetch()) {
                        throw new RuntimeException("Announcement not found.");
                    }

                    $stmt = $pdo->prepare("
                        UPDATE announcements
                        SET announcement_status = :status
                        WHERE announcement_id = :id
                    ");

                    $stmt->execute([
                        ':status' => $newStatus,
                        ':id' => $id
                    ]);

                    $_SESSION['announcement_flash'] =
                        "Announcement status updated successfully.";

                    $_SESSION['announcement_csrf'] =
                        bin2hex(random_bytes(32));

                    header("Location: announcements.php");
                    exit;

                } catch (Throwable $ex) {

                    error_log($ex->getMessage());

                    $errors[] =
                        "Unable to update announcement status. Please try again.";
                }
            }
        }
    }
}

// LOAD EDIT DATA
if ($editId && $_SERVER['REQUEST_METHOD'] !== 'POST') {

    $stmt = $pdo->prepare("
        SELECT *
        FROM announcements
        WHERE announcement_id = :id
    ");

    $stmt->execute([':id' => $editId]);

    $announcement = $stmt->fetch();

    if ($announcement) {

        $title = $announcement['title'];
        $content = $announcement['content'];

        $publishDate = $announcement['publish_date']
            ? date(
                'Y-m-d\TH:i',
                strtotime($announcement['publish_date'])
            )
            : '';

    } else {

        $editId = null;

        $_SESSION['announcement_flash'] =
            "Announcement not found.";

        header("Location: announcements.php");
        exit;
    }
}

// FLASH MESSAGE
if (isset($_SESSION['announcement_flash'])) {

    $success = $_SESSION['announcement_flash'];

    unset($_SESSION['announcement_flash']);
}

// SEARCH AND FILTER
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

// ANNOUNCEMENT LIST
$sql = "
    SELECT
        announcement_id,
        title,
        content,
        publish_date,
        announcement_status,
        created_at
    FROM announcements
    WHERE 1=1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            title LIKE :title
            OR content LIKE :content
        )
    ";

    $params[':title'] = "%{$search}%";
    $params[':content'] = "%{$search}%";
}

if ($statusFilter !== '') {

    $sql .= "
        AND announcement_status = :status
    ";

    $params[':status'] = $statusFilter;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$announcements = $stmt->fetchAll();

// STATISTICS
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(announcement_status = 'draft') AS drafts,
        SUM(announcement_status = 'published') AS published,
        SUM(announcement_status = 'archived') AS archived
    FROM announcements
")->fetch();

// STATUS LABEL
function announcementStatusLabel($status) {

    return match ($status) {
        'draft' => 'Draft',
        'published' => 'Published',
        'archived' => 'Archived',
        default => 'Unknown'
    };
}

// STATUS CLASS
function announcementStatusClass($status) {

    return match ($status) {
        'draft' => 'status-draft',
        'published' => 'status-published',
        'archived' => 'status-archived',
        default => ''
    };
}

$adminName = $_SESSION['admin_name'] ?? 'Administrator';
$adminInitial = strtoupper(substr($adminName, 0, 1));

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Announcements | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>

        .stat-number {
            font-size: 27px;
            font-weight: 700;
            margin: 0;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-draft {
            background: #FFF3CD;
            color: #856404;
        }

        .status-published {
            background: #D7F1E2;
            color: #176B3A;
        }

        .status-archived {
            background: #E2E3E5;
            color: #41464B;
        }

        .announcement-content {
            max-width: 350px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            color: #718387;
            font-size: 13px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #16818A;
            box-shadow: 0 0 0 .2rem rgba(22,129,138,.12);
        }

        .content-card {
            margin-bottom: 24px;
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

        .announcement-title {
            font-weight: 600;
            color: #263B40;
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
                <h4>Announcements Management</h4>
                <small class="text-secondary">
                    Create and manage MPP announcements
                </small>
            </div>

            <div class="admin-profile">

                <div class="text-end">
                    <strong><?= e($adminName) ?></strong>
                    <div class="text-secondary small">
                        Administrator
                    </div>
                </div>

                <div class="admin-avatar">
                    <?= e($adminInitial) ?>
                </div>

            </div>

        </div>

        <!-- PAGE HEADING -->
        <div class="mb-4">

            <h5 class="fw-bold mb-1">
                Announcement Management
            </h5>

            <p class="text-muted mb-0">
                Create, publish and manage announcements for students.
            </p>

        </div>

        <!-- ALERTS -->
        <?php if ($success): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <i class="bi bi-check-circle-fill me-2"></i>
                <?= e($success) ?>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
                </button>

            </div>

        <?php endif; ?>

        <?php if ($errors): ?>

            <div class="alert alert-danger alert-dismissible fade show">

                <i class="bi bi-exclamation-circle-fill me-2"></i>

                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
                </button>

            </div>

        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-md-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-megaphone"></i>
                    </div>

                    <p class="text-secondary mb-1">
                        Total Announcements
                    </p>

                    <h3 class="stat-number">
                        <?= (int)($stats['total'] ?? 0) ?>
                    </h3>

                </div>

            </div>

            <div class="col-md-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-file-earmark-text"></i>
                    </div>

                    <p class="text-secondary mb-1">
                        Drafts
                    </p>

                    <h3 class="stat-number">
                        <?= (int)($stats['drafts'] ?? 0) ?>
                    </h3>

                </div>

            </div>

            <div class="col-md-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-broadcast"></i>
                    </div>

                    <p class="text-secondary mb-1">
                        Published
                    </p>

                    <h3 class="stat-number">
                        <?= (int)($stats['published'] ?? 0) ?>
                    </h3>

                </div>

            </div>

            <div class="col-md-6 col-xl-3">

                <div class="stat-card">

                    <div class="stat-icon">
                        <i class="bi bi-archive"></i>
                    </div>

                    <p class="text-secondary mb-1">
                        Archived
                    </p>

                    <h3 class="stat-number">
                        <?= (int)($stats['archived'] ?? 0) ?>
                    </h3>

                </div>

            </div>

        </div>

        <!-- ADD / EDIT ANNOUNCEMENT -->
        <div class="content-card">

            <h5 class="fw-bold mb-1">

                <?= $editId
                    ? 'Edit Announcement'
                    : 'Create New Announcement' ?>

            </h5>

            <p class="text-secondary small mb-4">

                <?= $editId
                    ? 'Update the announcement details below.'
                    : 'New announcements will be saved as drafts.' ?>

            </p>

            <form
                method="POST"
                action="announcements.php<?= $editId ? '?edit=' . (int)$editId : '' ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['announcement_csrf']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="save"
                >

                <input
                    type="hidden"
                    name="announcement_id"
                    value="<?= (int)($editId ?? 0) ?>"
                >

                <div class="mb-3">

                    <label class="form-label fw-semibold">
                        Announcement Title *
                    </label>

                    <input
                        type="text"
                        name="title"
                        class="form-control"
                        maxlength="200"
                        required
                        value="<?= e($title) ?>"
                        placeholder="Enter announcement title"
                    >

                </div>

                <div class="mb-3">

                    <label class="form-label fw-semibold">
                        Announcement Content *
                    </label>

                    <textarea
                        name="content"
                        class="form-control"
                        rows="6"
                        required
                        placeholder="Write your announcement here..."
                    ><?= e($content) ?></textarea>

                </div>

                <div class="mb-4">

                    <label class="form-label fw-semibold">
                        Publish Date & Time
                    </label>

                    <input
                        type="datetime-local"
                        name="publish_date"
                        class="form-control"
                        value="<?= e($publishDate) ?>"
                    >

                    <small class="text-secondary">
                        Optional. This date is displayed as the announcement date.
                    </small>

                </div>

                <button type="submit" class="btn btn-teal">

                    <i class="bi bi-save me-1"></i>

                    <?= $editId
                        ? 'Save Changes'
                        : 'Save as Draft' ?>

                </button>

                <?php if ($editId): ?>

                    <a
                        href="announcements.php"
                        class="btn btn-outline-secondary"
                    >
                        Cancel
                    </a>

                <?php endif; ?>

            </form>

        </div>

        <!-- ANNOUNCEMENT LIST -->
        <div class="content-card">

            <div class="mb-4">

                <h5 class="fw-bold mb-1">
                    All Announcements
                </h5>

                <small class="text-secondary">
                    <?= count($announcements) ?> record(s) found
                </small>

            </div>

            <!-- SEARCH AND FILTER -->
            <form method="GET" class="row g-3 mb-4">

                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Search Announcement
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search announcement..."
                        value="<?= e($search) ?>"
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label fw-semibold">
                        Announcement Status
                    </label>

                    <select name="status" class="form-select">

                        <option value="">
                            All Status
                        </option>

                        <?php foreach ($allowedStatuses as $status): ?>

                            <option
                                value="<?= e($status) ?>"
                                <?= $statusFilter === $status ? 'selected' : '' ?>
                            >
                                <?= e(announcementStatusLabel($status)) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-2 d-flex align-items-end gap-2">

                    <button type="submit" class="btn btn-teal w-100">

                        <i class="bi bi-search me-1"></i>
                        Search

                    </button>

                    <a
                        href="announcements.php"
                        class="btn btn-light border"
                    >
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>

                </div>

            </form>

            <!-- TABLE -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Announcement</th>
                            <th>Publish Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!$announcements): ?>

                        <tr>

                            <td colspan="5" class="text-center py-5 text-secondary">

                                <i class="bi bi-inbox fs-1 d-block mb-2"></i>

                                <h6 class="fw-bold">
                                    No announcements found
                                </h6>

                                <p class="mb-0">
                                    No records match your search or filter.
                                </p>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($announcements as $item): ?>

                            <tr>

                                <td>
                                    #<?= (int)$item['announcement_id'] ?>
                                </td>

                                <td style="min-width:220px;">

                                    <div class="announcement-title">
                                        <?= e($item['title']) ?>
                                    </div>

                                    <div class="announcement-content mt-1">
                                        <?= e(mb_strimwidth(
                                            $item['content'],
                                            0,
                                            110,
                                            '...'
                                        )) ?>
                                    </div>

                                </td>

                                <td>

                                    <?php if ($item['publish_date']): ?>

                                        <?= e(date(
                                            'd M Y, h:i A',
                                            strtotime($item['publish_date'])
                                        )) ?>

                                    <?php else: ?>

                                        <span class="text-secondary">
                                            Not set
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="status-badge <?= e(announcementStatusClass($item['announcement_status'])) ?>">
                                        <?= e(announcementStatusLabel($item['announcement_status'])) ?>
                                    </span>

                                </td>

                                <td style="min-width:190px;">

                                    <a
                                        href="announcements.php?edit=<?= (int)$item['announcement_id'] ?>"
                                        class="btn btn-sm btn-outline-primary mb-2"
                                    >
                                        <i class="bi bi-pencil me-1"></i>
                                        Edit
                                    </a>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['announcement_csrf']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="status"
                                        >

                                        <input
                                            type="hidden"
                                            name="announcement_id"
                                            value="<?= (int)$item['announcement_id'] ?>"
                                        >

                                        <select
                                            name="announcement_status"
                                            class="form-select form-select-sm mb-2"
                                        >

                                            <?php foreach ($allowedStatuses as $status): ?>

                                                <option
                                                    value="<?= e($status) ?>"
                                                    <?= $item['announcement_status'] === $status ? 'selected' : '' ?>
                                                >
                                                    <?= e(announcementStatusLabel($status)) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn btn-teal btn-sm w-100"
                                        >
                                            <i class="bi bi-check2-circle me-1"></i>
                                            Update Status
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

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
