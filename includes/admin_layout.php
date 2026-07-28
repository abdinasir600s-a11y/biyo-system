<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Admin Layout Template (includes/admin_layout.php)
 * ============================================================================
 * 
 * Filekan waa admin panel-ka layout-ka guud (template).
 * Bog kasta oo admin/ ama driver/ ku jiro wuxuu isticmaalaa filekan
 * si uu u helo sidebar, topbar, iyo page structure-ka guud.
 * 
 * BOG KASTA WUXUU U DIRAA:
 * - $pageTitle: Cinwaanka bogga
 * - $activePage: Menu item-ka active
 * - $content: Content-ka bogga (HTML)
 * 
 * QAYBAHA LAYOUT-KA:
 * 1. HEAD: CSS, favicon, meta tags
 * 2. SIDEBAR: Navigation menu (Admin vs Driver)
 * 3. TOPBAR: Welcome message, theme toggle, logout
 * 4. CONTENT: Bogga content-kiisa ($content)
 * 5. TOAST: Flash message notifications
 * 6. SCRIPTS: admin.js
 * ============================================================================
 */

/** @var string $pageTitle  - Cinwaanka bogga */
/** @var string $activePage - Menu item-ka active (tusaale: 'orders', 'customers') */
/** @var string $content    - HTML content-ka bogga */

// ── FLASH MESSAGE ──
// Haddii flash message jiro (success/error), soo qaad si loo muujiyo
$flash = admin_get_flash();

// ── DARK MODE CHECK ──
// Cookie-ga 'theme' ayaa laga hubiyaa in dark mode la doortay
$isDark = isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'dark';

// ── FILE VERSIONING (Cache Busting) ──
// Waqtiga file-ka la beddelay ayaa loo isticmaalaa ?v= parameter
// si browser-ku uu CSS/JS cusub u soo dejiyo
$adminCssVer = @filemtime(__DIR__ . '/../assets/css/admin.css') ?: time();
$adminJsVer = @filemtime(__DIR__ . '/../assets/js/admin.js') ?: time();
$layoutCompanyName = function_exists('admin_setting') ? admin_setting($pdo, 'company_name', 'Sahal Water Delivery') : 'Sahal Water Delivery';
$layoutSupportEmail = function_exists('admin_setting') ? admin_setting($pdo, 'support_email', 'info@sahalwater.com') : 'info@sahalwater.com';
$layoutFooterText = function_exists('admin_setting') ? admin_setting($pdo, 'receipt_footer_text', 'Water Tanker System. All rights reserved.') : 'Water Tanker System. All rights reserved.';
$logoVer = @filemtime(__DIR__ . '/../assets/img/logo.png') ?: time();

// ── DRIVER PANEL CHECK ──
// Haddii isticmaaluhu Driver yahay, menu-ga kala duwan ayaa la muujiyaa
$isDriverPanel = function_exists('admin_is_driver') && admin_is_driver();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Page Title: [Page Name] | Admin/Driver -->
    <title><?php echo htmlspecialchars($pageTitle); ?> | <?php echo $isDriverPanel ? 'Driver' : 'Admin'; ?></title>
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

<!-- ═══════════════════════════════════════════════════════ -->
<!-- ADMIN APP CONTAINER                                     -->
<!-- ═══════════════════════════════════════════════════════ -->
<div class="admin-app">

    <!-- ── SIDEBAR (Navigation Menu) ── -->
    <aside id="sidebar" class="sidebar">
        <!-- Brand/Logo -->
        <a class="brand" href="/biyo-system/admin/index.php" aria-label="Assignedter Delivery Home">
            <img src="/biyo-system/assets/img/logo.png" alt="Sahal Water Delivery logo">
            <span>Sahal Water Delivery</span>
        </a>
        <!-- Navigation Menu -->
        <nav class="menu">
            <?php if ($isDriverPanel): ?>
                <!-- ═══ DRIVER MENU (Menu-ga Driver-ka) ═══ -->
                <a class="menu-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="/biyo-system/driver/index.php"><i class="fi fi-rr-home menu-ic"></i>Dashboard</a>
                <a class="menu-link <?php echo $activePage === 'orders' ? 'active' : ''; ?>" href="/biyo-system/driver/orders.php"><i class="fi fi-rr-file-invoice menu-ic"></i>My Orders</a>
                <a class="menu-link <?php echo $activePage === 'earnings' ? 'active' : ''; ?>" href="/biyo-system/driver/earnings.php"><i class="fi fi-rr-money-bill-wave menu-ic"></i>My Earnings</a>
                <a class="menu-link <?php echo $activePage === 'expenses' ? 'active' : ''; ?>" href="/biyo-system/driver/expenses.php"><i class="fi fi-rr-gas-pump menu-ic"></i>Request Expenses</a>
                <a class="menu-link <?php echo $activePage === 'ratings' ? 'active' : ''; ?>" href="/biyo-system/driver/ratings.php"><i class="fi fi-rr-star menu-ic"></i>My Ratings</a>
            <?php else: ?>
                <!-- ═══ ADMIN MENU (Menu-ga Admin-ka) ═══ -->
                <a class="menu-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>" href="/biyo-system/admin/index.php"><i class="fi fi-rr-home menu-ic"></i>Dashboard</a>
                <a class="menu-link <?php echo $activePage === 'orders' ? 'active' : ''; ?>" href="/biyo-system/admin/orders.php"><i class="fi fi-rr-file-invoice menu-ic"></i>Orders</a>
                <a class="menu-link <?php echo $activePage === 'employees' ? 'active' : ''; ?>" href="/biyo-system/admin/employees.php"><i class="fi fi-rr-users menu-ic"></i>Employees</a>

                <!-- Customer Management Group -->
                <button class="menu-group-toggle" type="button"><span class="menu-left"><i class="fi fi-rr-user menu-ic"></i>Customer Management</span><span class="group-arrow">▼</span></button>
                <div class="menu-group">
                    <a class="menu-link <?php echo $activePage === 'customers' ? 'active' : ''; ?>" href="/biyo-system/admin/customers.php"><i class="fi fi-rr-user menu-ic"></i>Customers</a>
                    <a class="menu-link <?php echo $activePage === 'customer_debt' ? 'active' : ''; ?>" href="/biyo-system/admin/customer_debts.php"><i class="fi fi-rr-wallet menu-ic"></i>Customer Debt</a>
                    <a class="menu-link <?php echo $activePage === 'customer_feedback' ? 'active' : ''; ?>" href="/biyo-system/admin/customer_feedback.php"><i class="fi fi-rr-comment-alt menu-ic"></i>Customer Feedback</a>
                </div>

                <!-- Operations Group -->
                <button class="menu-group-toggle" type="button"><span class="menu-left"><i class="fi fi-rr-settings menu-ic"></i>Operations</span><span class="group-arrow">▼</span></button>
                <div class="menu-group">
                    <a class="menu-link <?php echo $activePage === 'purchases' ? 'active' : ''; ?>" href="/biyo-system/admin/purchases.php"><i class="fi fi-rr-shopping-cart menu-ic"></i>Purchases</a>
                    <a class="menu-link <?php echo $activePage === 'payables' ? 'active' : ''; ?>" href="/biyo-system/admin/payables.php"><i class="fi fi-rr-money-bill-wave menu-ic"></i>Payables</a>
                    <a class="menu-link <?php echo $activePage === 'expenses' ? 'active' : ''; ?>" href="/biyo-system/admin/expenses.php"><i class="fi fi-rr-gas-pump menu-ic"></i>Fuel and Maintenance Expenses</a>
                </div>

                <!-- Master Data Group -->
                <button class="menu-group-toggle" type="button"><span class="menu-left"><i class="fi fi-rr-apps menu-ic"></i>Master Data</span><span class="group-arrow">▼</span></button>
                <div class="menu-group">
                    <a class="menu-link <?php echo $activePage === 'sources' ? 'active' : ''; ?>" href="/biyo-system/admin/sources.php"><i class="fi fi-rr-water menu-ic"></i>Sources</a>
                    <a class="menu-link <?php echo $activePage === 'tanker_types' ? 'active' : ''; ?>" href="/biyo-system/admin/tanker_types.php"><i class="fi fi-rr-truck-side menu-ic"></i>Tanker Types</a>
                    <a class="menu-link <?php echo $activePage === 'vehicles' ? 'active' : ''; ?>" href="/biyo-system/admin/vehicles.php"><i class="fi fi-rr-truck-moving menu-ic"></i>Vehicles</a>
                </div>

                <!-- Delivery Locations Group -->
                <button class="menu-group-toggle" type="button"><span class="menu-left"><i class="fi fi-rr-marker menu-ic"></i>Delivery Locations</span><span class="group-arrow">▼</span></button>
                <div class="menu-group">
                    <a class="menu-link <?php echo $activePage === 'regions' ? 'active' : ''; ?>" href="/biyo-system/admin/regions.php"><i class="fi fi-rr-map menu-ic"></i>Regions</a>
                    <a class="menu-link <?php echo $activePage === 'districts' ? 'active' : ''; ?>" href="/biyo-system/admin/districts.php"><i class="fi fi-rr-map-marker menu-ic"></i>Districts</a>
                </div>

                <!-- Finance Group -->
                <button class="menu-group-toggle" type="button"><span class="menu-left"><i class="fi fi-rr-wallet menu-ic"></i>Finance</span><span class="group-arrow">▼</span></button>
                <div class="menu-group">
                    <a class="menu-link <?php echo $activePage === 'company_accounts' ? 'active' : ''; ?>" href="/biyo-system/admin/company_accounts.php"><i class="fi fi-rr-wallet menu-ic"></i>Company Accounts</a>
                    <a class="menu-link <?php echo $activePage === 'account_types' ? 'active' : ''; ?>" href="/biyo-system/admin/account_types.php"><i class="fi fi-rr-list-check menu-ic"></i>Account Types</a>
                    <a class="menu-link <?php echo $activePage === 'account_transfer' ? 'active' : ''; ?>" href="/biyo-system/admin/account_transfer.php"><i class="fi fi-rr-redo menu-ic"></i>Account Transfer</a>
                    <a class="menu-link <?php echo $activePage === 'payment_methods' ? 'active' : ''; ?>" href="/biyo-system/admin/payment_methods.php"><i class="fi fi-rr-credit-card menu-ic"></i>Payment Methods</a>
                    <a class="menu-link <?php echo $activePage === 'payments' ? 'active' : ''; ?>" href="/biyo-system/admin/payments.php"><i class="fi fi-rr-credit-card menu-ic"></i>Payments</a>
                    <a class="menu-link <?php echo $activePage === 'payment_requests' ? 'active' : ''; ?>" href="/biyo-system/admin/payment_requests.php"><i class="fi fi-rr-hourglass-end menu-ic"></i>Payment Requests</a>
                </div>
                <!-- Reports & System Group -->
                <button class="menu-group-toggle" type="button"><span class="menu-left"><i class="fi fi-rr-chart-histogram menu-ic"></i>Reports & System</span><span class="group-arrow">▼</span></button>
                <div class="menu-group">
                    <a class="menu-link <?php echo $activePage === 'driver_performance' ? 'active' : ''; ?>" href="/biyo-system/admin/driver_performance.php"><i class="fi fi-rr-chart-user menu-ic"></i>Driver Performance</a>
                    <a class="menu-link <?php echo $activePage === 'reports' ? 'active' : ''; ?>" href="/biyo-system/admin/reports.php"><i class="fi fi-rr-chart-line-up menu-ic"></i>Reports</a>
                    <a class="menu-link <?php echo $activePage === 'audit_logs' ? 'active' : ''; ?>" href="/biyo-system/admin/audit_logs.php"><i class="fi fi-rr-time-past menu-ic"></i>Audit Logs</a>
                </div>
            <?php endif; ?>
        </nav>
    </aside>

    <!-- ── MAIN CONTENT AREA ── -->
    <main class="main">
        <!-- Top Bar: Page title, welcome message, theme toggle, logout -->
        <header class="topbar">
            <button id="mobileOpen" class="mobile-open" type="button" aria-label="Open menu" title="Menu"><i class="fi fi-rr-menu-burger" aria-hidden="true"></i></button>
            <div class="topbar-title"><strong><?php echo htmlspecialchars($pageTitle); ?></strong> <span class="muted topbar-welcome">| Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? ($isDriverPanel ? 'Driver' : 'Admin')); ?></span></div>
            <div class="topbar-right">
                <!-- Dark/Light Mode Toggle -->
                <button id="themeToggleAdmin" class="theme-toggle" type="button" aria-label="<?php echo $isDark ? 'Switch to light mode' : 'Switch to dark mode'; ?>" title="<?php echo $isDark ? 'Light' : 'Dark'; ?>">
                    <i class="fi <?php echo $isDark ? 'fi-rr-sun' : 'fi-rr-moon'; ?>" aria-hidden="true"></i>
                    <span class="theme-label"><?php echo $isDark ? 'Light' : 'Dark'; ?></span>
                </button>
                <!-- Logout Button -->
                <a class="logout-btn" href="/biyo-system/logout.php" aria-label="Logout" title="Logout"><i class="fi fi-rr-sign-out-alt" aria-hidden="true"></i><span class="logout-label">Logout</span></a>
            </div>
        </header>

        <!-- Flash Message (Server-side success/error notifications) -->
        <?php if ($flash): ?>
            <div id="serverFlash" data-type="<?php echo htmlspecialchars($flash['type']); ?>" data-message="<?php echo htmlspecialchars($flash['message']); ?>"></div>
        <?php endif; ?>

        <!-- ═══ PAGE CONTENT (Bogga content-kiisa) ═══ -->
        <?php echo $content; ?>
        
        <footer style="margin-top: 2rem; padding: 1rem; text-align: center; font-size: 0.9rem; color: #666;">
            <p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($layoutCompanyName); ?> - <?php echo htmlspecialchars($layoutFooterText); ?></p>
            <?php if ($layoutSupportEmail !== ''): ?>
                <p><a href="mailto:<?php echo htmlspecialchars($layoutSupportEmail); ?>" style="color: #666; text-decoration: underline;"><?php echo htmlspecialchars($layoutSupportEmail); ?></a></p>
            <?php endif; ?>
        </footer>
    </main>
</div>

<!-- Toast Notification Container -->
<div id="toastRoot" class="toast-root"></div>

<!-- Admin JavaScript (versioned for cache busting) -->
<script src="/biyo-system/assets/js/admin.js?v=<?php echo $adminJsVer; ?>"></script>
</body>
</html>
