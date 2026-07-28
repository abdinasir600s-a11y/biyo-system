<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Layout Template (includes/customer_layout.php)
 * ============================================================================
 * 
 * Filekan waa layout-ka customer panel-ka (template).
 * Sida admin_layout.php, wuxuu bixiyaa sidebar, topbar, iyo content area.
 * 
 * STRUCTURE:
 * - Sidebar: Dashboard link, Orders link, Logout
 * - Topbar: Customer name, theme toggle
 * - Main: Flash messages + page content ($content)
 * 
 * VARIABLES REQUIRED: $pageTitle, $activePage, $content
 * ============================================================================
 */
/** @var string $pageTitle */
/** @var string $activePage */
/** @var string $content */
$flash = customer_get_flash();
$isDark = isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'dark';
$adminCssVer = @filemtime(__DIR__ . '/../assets/css/admin.css') ?: time();
$adminJsVer = @filemtime(__DIR__ . '/../assets/js/admin.js') ?: time();

$customerProfile = customer_profile($pdo);
$notifications = $customerProfile ? customer_notifications($pdo, (int)$customerProfile['customer_id']) : [];
$notifCount = $customerProfile ? customer_unread_notification_count($pdo, (int)$customerProfile['customer_id']) : 0;
$logoVer = @filemtime(__DIR__ . '/../assets/img/logo.png') ?: time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> | Customer</title>
    <!-- Favicon (Logo) -->
    <link rel="icon" type="image/png" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <link rel="shortcut icon" type="image/png" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <link rel="apple-touch-icon" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <!-- Flaticon Icons -->
    <link rel="stylesheet" href="https://cdn-uicons.flaticon.com/uicons-regular-rounded/css/uicons-regular-rounded.css">
    <!-- Admin CSS (versioned for cache busting) -->
    <link rel="stylesheet" href="/biyo-system/assets/css/admin.css?v=<?php echo $adminCssVer; ?>">
</head>
<body class="<?php echo $isDark ? 'dark-mode' : ''; ?>">
<div class="admin-app">
    <aside id="sidebar" class="sidebar">
        <a class="brand" href="/biyo-system/customer/index.php" aria-label="Sahal Water Delivery Home">
            <img src="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>" alt="Sahal Logo">
            <span>Sahal Water Delivery</span>
        </a>
        <nav class="menu">
            <a class="menu-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="/biyo-system/customer"><i class="fi fi-rr-home menu-ic"></i>Dashboard</a>
            <a class="menu-link <?php echo $activePage === 'orders' ? 'active' : ''; ?>" href="/biyo-system/customer/orders"><i class="fi fi-rr-file-invoice menu-ic"></i>My Orders</a>
            <a class="menu-link <?php echo $activePage === 'debts' ? 'active' : ''; ?>" href="/biyo-system/customer/debts"><i class="fi fi-rr-money-bill-wave menu-ic"></i>My Debts</a>
        </nav>
    </aside>

    <main class="main">
        <header class="topbar">
            <button id="mobileOpen" class="mobile-open" type="button" aria-label="Open menu" title="Menu"><i class="fi fi-rr-menu-burger" aria-hidden="true"></i></button>
            <div class="topbar-title"><strong><?php echo htmlspecialchars($pageTitle); ?></strong> <span class="muted topbar-welcome">| Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'Customer'); ?></span></div>
            <div class="topbar-right">
                <div class="notification-bell-wrap">
                    <button id="notifBellBtn" class="bell-btn" type="button">
                        <i class="fi fi-rr-bell"></i>
                        <?php if ($notifCount > 0): ?>
                            <span id="notifBadge" class="badge"><?php echo $notifCount; ?></span>
                        <?php endif; ?>
                    </button>
                    <div id="notifDropdown" class="notification-dropdown">
                        <div class="notification-dropdown-header">
                            <span>Notifications</span>
                            <span id="notifNewCount" class="muted"><?php echo $notifCount; ?> New</span>
                        </div>
                        <div class="notification-list">
                            <?php foreach ($notifications as $n): ?>
                                <a href="/biyo-system/customer/orders" class="notification-item <?php echo empty($n['is_read']) ? 'unread' : 'read'; ?>">
                                    <span class="notification-type"><?php echo htmlspecialchars((string)$n['type']); ?></span>
                                    <strong><?php echo htmlspecialchars((string)$n['title']); ?></strong>
                                    <div class="notification-message"><?php echo htmlspecialchars(customer_notification_display_message($n)); ?></div>
                                    <span class="meta">
                                        <?php echo htmlspecialchars((string)$n['order_no']); ?> · <?php echo htmlspecialchars((string)$n['created_at']); ?>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                            <?php if (!$notifications): ?>
                                <div class="notification-item muted">No new notifications.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <button id="themeToggleAdmin" class="theme-toggle" type="button" aria-label="<?php echo $isDark ? 'Switch to light mode' : 'Switch to dark mode'; ?>" title="<?php echo $isDark ? 'Light' : 'Dark'; ?>">
                    <i class="fi <?php echo $isDark ? 'fi-rr-sun' : 'fi-rr-moon'; ?>" aria-hidden="true"></i>
                    <span class="theme-label"><?php echo $isDark ? 'Light' : 'Dark'; ?></span>
                </button>
                <a class="logout-btn" href="/biyo-system/logout.php" aria-label="Logout" title="Logout"><i class="fi fi-rr-sign-out-alt" aria-hidden="true"></i><span class="logout-label">Logout</span></a>
            </div>
        </header>
        <?php if ($flash): ?>
            <div id="serverFlash" data-type="<?php echo htmlspecialchars($flash['type']); ?>" data-message="<?php echo htmlspecialchars($flash['message']); ?>"></div>
        <?php endif; ?>
        <?php echo $content; ?>
    </main>
</div>
<div id="toastRoot" class="toast-root"></div>
<script src="/biyo-system/assets/js/admin.js?v=<?php echo $adminJsVer; ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const bellBtn = document.getElementById('notifBellBtn');
    const dropdown = document.getElementById('notifDropdown');
    if (bellBtn && dropdown) {
        bellBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            const opened = dropdown.classList.toggle('show');
            if (!opened) return;
            fetch('/biyo-system/customer/mark_notifications_read.php', {
                method: 'POST',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(function() {
                const badge = document.getElementById('notifBadge');
                const count = document.getElementById('notifNewCount');
                if (badge) badge.remove();
                if (count) count.textContent = '0 New';
                dropdown.querySelectorAll('.notification-item.unread').forEach(function(item) {
                    item.classList.remove('unread');
                    item.classList.add('read');
                });
            }).catch(function() {});
        });
        document.addEventListener('click', function(e) {
            if (!dropdown.contains(e.target) && !bellBtn.contains(e.target)) {
                dropdown.classList.remove('show');
            }
        });
    }
});
</script>
</body>
</html>
