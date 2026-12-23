<?php
$currentPage = basename($_SERVER['PHP_SELF']);

$adminMenus = [
    [
        'title' => 'MAIN MENU',
        'items' => [
            ['file' => 'dashboard.php', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2'],
        ]
    ],
    [
        'title' => 'MANAGEMENT',
        'items' => [
            ['file' => 'inventory.php', 'label' => 'Inventory', 'icon' => 'bi-box-seam'],
            ['file' => 'categories.php', 'label' => 'Categories', 'icon' => 'bi-tags'],
            ['file' => 'rooms.php', 'label' => 'Room Management', 'icon' => 'bi-door-open'],
        ]
    ],
    [
        'title' => 'BOOKINGS',
        'items' => [
            ['file' => 'item-bookings.php', 'label' => 'Item Bookings', 'icon' => 'bi-clipboard-check'],
            ['file' => 'room-bookings.php', 'label' => 'Room Bookings', 'icon' => 'bi-calendar-check'],
        ]
    ],
    [
        'title' => 'SERVICES',
        'items' => [
            ['file' => 'complaints.php', 'label' => 'Complaints', 'icon' => 'bi-chat-left-text'],
            ['file' => 'announcements.php', 'label' => 'Announcements', 'icon' => 'bi-megaphone'],
        ]
    ],
    [
        'title' => 'PAYMENTS',
        'items' => [
            ['file' => 'payments.php', 'label' => 'Payments', 'icon' => 'bi-credit-card'],
            ['file' => 'verify-payment.php', 'label' => 'Verify Payments', 'icon' => 'bi-receipt'],
        ]
    ]
];
?>

<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="bi bi-grid-1x2-fill me-2"></i> MPP CONNECT
    </div>

    <?php foreach ($adminMenus as $group): ?>
        <div class="sidebar-section-title">
            <?= htmlspecialchars($group['title']) ?>
        </div>

        <ul class="sidebar-menu">
            <?php foreach ($group['items'] as $item): ?>
                <li>
                    <a
                        href="<?= htmlspecialchars($item['file']) ?>"
                        class="<?= $currentPage === $item['file'] ? 'active' : '' ?>"
                    >
                        <i class="bi <?= htmlspecialchars($item['icon']) ?>"></i>
                        <?= htmlspecialchars($item['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>

    <hr class="border-light opacity-25">

    <a href="../logout.php" class="text-white text-decoration-none d-flex align-items-center gap-2 px-3">
        <i class="bi bi-box-arrow-left"></i> Logout
    </a>
</aside>