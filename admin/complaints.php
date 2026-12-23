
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

// CSRF TOKEN
if (empty($_SESSION['complaints_admin_csrf'])) {
    $_SESSION['complaints_admin_csrf'] = bin2hex(random_bytes(32));
}

$allowedStatuses = [
    'submitted',
    'in_review',
    'in_progress',
    'resolved',
    'rejected'
];

$errors = [];

// UPDATE COMPLAINT STATUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['complaints_admin_csrf'], $token)
    ) {
        $errors[] = "Invalid security token. Please refresh the page.";

    } else {

        $complaintId = filter_input(
            INPUT_POST,
            'complaint_id',
            FILTER_VALIDATE_INT
        );

        $newStatus = $_POST['complaint_status'] ?? '';

        if (!$complaintId || !in_array($newStatus, $allowedStatuses, true)) {

            $errors[] = "Invalid complaint or status.";

        } else {

            try {

                $stmt = $pdo->prepare("
                    UPDATE complaints
                    SET complaint_status = :status
                    WHERE complaint_id = :id
                ");

                $stmt->execute([
                    ':status' => $newStatus,
                    ':id' => $complaintId
                ]);

                $_SESSION['complaints_admin_csrf'] = bin2hex(random_bytes(32));

                header("Location: complaints.php?updated=1");
                exit;

            } catch (PDOException $ex) {

                error_log($ex->getMessage());
                $errors[] = "Unable to update complaint status. Please try again.";
            }
        }
    }
}

// SEARCH AND FILTER
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

// STATISTICS
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(complaint_status = 'submitted') AS submitted,
        SUM(complaint_status = 'in_review') AS in_review,
        SUM(complaint_status = 'in_progress') AS in_progress,
        SUM(complaint_status = 'resolved') AS resolved,
        SUM(complaint_status = 'rejected') AS rejected
    FROM complaints
")->fetch();

// COMPLAINT LIST
$sql = "
    SELECT
        complaint_id,
        student_name,
        student_id,
        phone,
        email,
        subject,
        description,
        complaint_status,
        created_at
    FROM complaints
    WHERE 1=1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            student_name LIKE :name
            OR student_id LIKE :student_id
            OR subject LIKE :subject
            OR email LIKE :email
            OR phone LIKE :phone
        )
    ";

    $keyword = "%{$search}%";

    $params[':name'] = $keyword;
    $params[':student_id'] = $keyword;
    $params[':subject'] = $keyword;
    $params[':email'] = $keyword;
    $params[':phone'] = $keyword;
}

if ($statusFilter !== '') {
    $sql .= " AND complaint_status = :status";
    $params[':status'] = $statusFilter;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// STATUS LABEL
function statusLabel($status) {

    return match ($status) {
        'submitted' => 'Submitted',
        'in_review' => 'In Review',
        'in_progress' => 'In Progress',
        'resolved' => 'Resolved',
        'rejected' => 'Rejected',
        default => 'Unknown'
    };
}

// STATUS CLASS
function statusClass($status) {

    return match ($status) {
        'submitted' => 'status-submitted',
        'in_review' => 'status-review',
        'in_progress' => 'status-progress',
        'resolved' => 'status-resolved',
        'rejected' => 'status-rejected',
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

    <title>Complaints Management | MPP CONNECT</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">

    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .stat-number {
            font-size: 27px;
            font-weight: 700;
            margin: 0;
        }

        .stat-label {
            color: #718387;
            font-size: 13px;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-submitted {
            background: #FFF3CD;
            color: #856404;
        }

        .status-review {
            background: #DDEBFF;
            color: #2456A6;
        }

        .status-progress {
            background: #E5DDF8;
            color: #6243A5;
        }

        .status-resolved {
            background: #D7F1E2;
            color: #176B3A;
        }

        .status-rejected {
            background: #F8D7DA;
            color: #842029;
        }

        .table th {
            font-size: 12px;
            color: #718387;
            white-space: nowrap;
            text-transform: uppercase;
        }

        .table td {
            vertical-align: middle;
            font-size: 13px;
        }

        .student-name {
            font-weight: 600;
            color: #263B40;
        }

        .student-id {
            color: #718387;
            font-size: 12px;
        }

        .subject-text {
            font-weight: 600;
            min-width: 170px;
        }

        .action-form {
            min-width: 155px;
        }

        .content-card {
            overflow: hidden;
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

        .complaint-detail {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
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
                <h4>Complaints Management</h4>
                <small class="text-secondary">
                    Manage student complaints and feedback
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
            <h5 class="fw-bold mb-1">Student Complaints</h5>
            <p class="text-muted mb-0">
                Review complaints, monitor progress and update complaint status.
            </p>
        </div>

        <!-- ALERTS -->
        <?php if (isset($_GET['updated'])): ?>

            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i>
                Complaint status successfully updated.

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>
            </div>

        <?php endif; ?>

        <?php if ($errors): ?>

            <div class="alert alert-danger alert-dismissible fade show">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>

            </div>

        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="row g-3 mb-4">

            <div class="col-md-4 col-xl-2">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-chat-left-text"></i>
                    </div>
                    <p class="stat-label">Total Complaints</p>
                    <h3 class="stat-number">
                        <?= (int)($stats['total'] ?? 0) ?>
                    </h3>
                </div>
            </div>

            <div class="col-md-4 col-xl-2">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-inbox"></i>
                    </div>
                    <p class="stat-label">Submitted</p>
                    <h3 class="stat-number">
                        <?= (int)($stats['submitted'] ?? 0) ?>
                    </h3>
                </div>
            </div>

            <div class="col-md-4 col-xl-2">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-eye"></i>
                    </div>
                    <p class="stat-label">In Review</p>
                    <h3 class="stat-number">
                        <?= (int)($stats['in_review'] ?? 0) ?>
                    </h3>
                </div>
            </div>

            <div class="col-md-4 col-xl-2">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <p class="stat-label">In Progress</p>
                    <h3 class="stat-number">
                        <?= (int)($stats['in_progress'] ?? 0) ?>
                    </h3>
                </div>
            </div>

            <div class="col-md-4 col-xl-2">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <p class="stat-label">Resolved</p>
                    <h3 class="stat-number">
                        <?= (int)($stats['resolved'] ?? 0) ?>
                    </h3>
                </div>
            </div>

            <div class="col-md-4 col-xl-2">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="bi bi-x-circle"></i>
                    </div>
                    <p class="stat-label">Rejected</p>
                    <h3 class="stat-number">
                        <?= (int)($stats['rejected'] ?? 0) ?>
                    </h3>
                </div>
            </div>

        </div>

        <!-- COMPLAINTS TABLE -->
        <div class="content-card">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

                <div>
                    <h5 class="fw-bold mb-1">Complaint Applications</h5>
                    <small class="text-secondary">
                        <?= count($complaints) ?> record(s) found
                    </small>
                </div>

            </div>

            <!-- SEARCH AND FILTER -->
            <form method="GET" class="row g-3 mb-4">

                <div class="col-md-6">
                    <label class="form-label fw-semibold">
                        Search Complaints
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search name, matrix, subject or email..."
                        value="<?= e($search) ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">
                        Complaint Status
                    </label>

                    <select name="status" class="form-select">

                        <option value="">All Status</option>

                        <?php foreach ($allowedStatuses as $status): ?>

                            <option
                                value="<?= e($status) ?>"
                                <?= $statusFilter === $status ? 'selected' : '' ?>
                            >
                                <?= e(statusLabel($status)) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-md-2 d-flex align-items-end gap-2">

                    <button type="submit" class="btn btn-teal w-100">
                        <i class="bi bi-search me-1"></i>
                        Search
                    </button>

                    <a href="complaints.php" class="btn btn-light border">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>

                </div>

            </form>

            <!-- TABLE -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Subject</th>
                            <th>Date Submitted</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!$complaints): ?>

                        <tr>
                            <td colspan="5" class="text-center py-5 text-secondary">

                                <i class="bi bi-inbox fs-1 d-block mb-2"></i>

                                <h6 class="fw-bold">
                                    No complaints found
                                </h6>

                                <p class="mb-0">
                                    No records match your search or filter.
                                </p>

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($complaints as $complaint): ?>

                            <tr>

                                <!-- STUDENT -->
                                <td>

                                    <div class="student-name">
                                        <?= e($complaint['student_name'] ?: 'Unknown Student') ?>
                                    </div>

                                    <div class="student-id">
                                        Matrix: <?= e($complaint['student_id'] ?: '-') ?>
                                    </div>

                                    <div class="text-secondary small">
                                        <?= e($complaint['email'] ?: '-') ?>
                                    </div>

                                </td>

                                <!-- SUBJECT -->
                                <td>

                                    <div class="subject-text">
                                        <?= e($complaint['subject']) ?>
                                    </div>

                                    <button
                                        type="button"
                                        class="btn btn-sm btn-link p-0 text-decoration-none"
                                        data-bs-toggle="modal"
                                        data-bs-target="#complaint<?= (int)$complaint['complaint_id'] ?>"
                                    >
                                        <i class="bi bi-eye me-1"></i>
                                        View Details
                                    </button>

                                </td>

                                <!-- DATE -->
                                <td>

                                    <?= e(date('d M Y', strtotime($complaint['created_at']))) ?>

                                    <div class="text-secondary small">
                                        <?= e(date('h:i A', strtotime($complaint['created_at']))) ?>
                                    </div>

                                </td>

                                <!-- STATUS -->
                                <td>

                                    <span class="status-badge <?= e(statusClass($complaint['complaint_status'])) ?>">
                                        <?= e(statusLabel($complaint['complaint_status'])) ?>
                                    </span>

                                </td>

                                <!-- UPDATE STATUS -->
                                <td>

                                    <form method="POST" class="action-form">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['complaints_admin_csrf']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="complaint_id"
                                            value="<?= (int)$complaint['complaint_id'] ?>"
                                        >

                                        <select
                                            name="complaint_status"
                                            class="form-select form-select-sm mb-2"
                                        >

                                            <?php foreach ($allowedStatuses as $status): ?>

                                                <option
                                                    value="<?= e($status) ?>"
                                                    <?= $complaint['complaint_status'] === $status ? 'selected' : '' ?>
                                                >
                                                    <?= e(statusLabel($status)) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn btn-teal btn-sm w-100"
                                        >
                                            <i class="bi bi-check2-circle me-1"></i>
                                            Update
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

        <!-- COMPLAINT DETAIL MODALS -->
        <?php foreach ($complaints as $complaint): ?>

            <div
                class="modal fade"
                id="complaint<?= (int)$complaint['complaint_id'] ?>"
                tabindex="-1"
                aria-hidden="true"
            >

                <div class="modal-dialog modal-lg modal-dialog-centered">

                    <div class="modal-content">

                        <div class="modal-header">

                            <div>
                                <h5 class="modal-title fw-bold">
                                    Complaint Details
                                </h5>

                                <small class="text-muted">
                                    Reference #<?= (int)$complaint['complaint_id'] ?>
                                </small>
                            </div>

                            <button
                                type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"
                            ></button>

                        </div>

                        <div class="modal-body">

                            <h6 class="fw-bold mb-3">
                                <i class="bi bi-person-circle me-2"></i>
                                Student Information
                            </h6>

                            <div class="row g-3 mb-4">

                                <div class="col-md-6">
                                    <small class="text-muted d-block">Full Name</small>
                                    <strong><?= e($complaint['student_name']) ?></strong>
                                </div>

                                <div class="col-md-6">
                                    <small class="text-muted d-block">Student ID</small>
                                    <strong><?= e($complaint['student_id']) ?></strong>
                                </div>

                                <div class="col-md-6">
                                    <small class="text-muted d-block">Phone Number</small>
                                    <strong><?= e($complaint['phone']) ?></strong>
                                </div>

                                <div class="col-md-6">
                                    <small class="text-muted d-block">Email Address</small>
                                    <strong><?= e($complaint['email']) ?></strong>
                                </div>

                            </div>

                            <hr>

                            <h6 class="fw-bold mb-3">
                                <i class="bi bi-chat-square-text me-2"></i>
                                Complaint Information
                            </h6>

                            <div class="mb-3">

                                <small class="text-muted d-block">
                                    Subject
                                </small>

                                <strong>
                                    <?= e($complaint['subject']) ?>
                                </strong>

                            </div>

                            <div class="mb-3">

                                <small class="text-muted d-block mb-2">
                                    Description
                                </small>

                                <div class="bg-light p-3 rounded complaint-detail">
                                    <?= e($complaint['description']) ?>
                                </div>

                            </div>

                            <div class="mt-3">

                                <small class="text-muted d-block">
                                    Current Status
                                </small>

                                <span class="status-badge <?= e(statusClass($complaint['complaint_status'])) ?>">
                                    <?= e(statusLabel($complaint['complaint_status'])) ?>
                                </span>

                            </div>

                        </div>

                        <div class="modal-footer">

                            <button
                                type="button"
                                class="btn btn-secondary"
                                data-bs-dismiss="modal"
                            >
                                Close
                            </button>

                        </div>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

        <!-- FOOTER -->
        <footer class="text-center text-muted mt-4 small">
            © <?= date('Y') ?> MPP CONNECT. All Rights Reserved.
        </footer>

    </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
