<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Admin Bootstrap (includes/admin_bootstrap.php)
 * ============================================================================
 * 
 * Filekan waa "gatekeeper"-ka admin panel-ka. File kasta oo admin/ folder-ka
 * ku jira wuxuu marka hore include-gareynyaa filekan.
 * 
 * SHAQADA GUUD:
 * 1. Session-ka bilawga (session_start)
 * 2. Dependencies soo dejinta (database, ui_components, admin_domain)
 * 3. Authentication hubinta (logged in?)
 * 4. Role-based access control (Admin vs Driver vs Customer)
 * 5. Redirect logic (driver ka admin page, admin ka driver page)
 * 6. Flash message functions (success/error messages)
 * ============================================================================
 */

// ── SESSION BILOWGA ──
// Hubinta in session-ku horey u bilaabmin inta laga soo qaadin
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── DEPENDENCIES (Soo dejinta file-yada lagama maarmanka ah) ──
require_once __DIR__ . '/../config/database.php';     // Database connection
require_once __DIR__ . '/ui_components.php';           // UI helper functions (buttons, inputs, etc.)
require_once __DIR__ . '/admin_domain.php';            // Business logic functions
admin_ensure_operational_schema($pdo);
admin_ensure_mobile_money_standalone_schema($pdo);

// ── AUTHENTICATION CHECK (Hubinta Login) ──
// Haddii isticmaaluhu uusan logged in aheyn, redirect login page
if (!isset($_SESSION['user_id'])) {
    header('Location: /biyo-system/auth/login.php');
    exit();
}

/**
 * admin_user_role() - Helitaanka role-ka isticmaalaha hadda
 * ─────────────────────────────────────────────────────────
 * @return string  Role-ka (admin, driver, customer) oo lowercase ah
 */
function admin_user_role(): string {
    return strtolower(trim((string)($_SESSION['role'] ?? '')));
}

function admin_role_group(): string {
    $role = admin_user_role();
    if ($role === '') {
        return 'unknown';
    }
    if (str_contains($role, 'admin') || $role === 'dmin' || str_contains($role, 'cashier')) {
        return 'admin';
    }
    if (str_contains($role, 'driver')) {
        return 'driver';
    }
    if (str_contains($role, 'customer')) {
        return 'customer';
    }
    return 'unknown';
}

/**
 * admin_is_admin() - Hubinta in isticmaaluhu yahay Admin
 * ──────────────────────────────────────────────────────
 * @return bool  true haddii uu Admin yahay
 */
function admin_is_admin(): bool {
    return admin_role_group() === 'admin';
}

/**
 * admin_is_driver() - Hubinta in isticmaaluhu yahay Driver
 * ────────────────────────────────────────────────────────
 * @return bool  true haddii uu Driver yahay
 */
function admin_is_driver(): bool {
    return admin_role_group() === 'driver';
}

/**
 * admin_is_staff_panel_user() - Hubinta in staff panel uu isticmaali karo
 * ──────────────────────────────────────────────────────────────────────
 * Staff panel waxaa isticmaali kara Admin iyo Driver kaliya
 * 
 * @return bool  true haddii Admin ama Driver uu yahay
 */
function admin_is_staff_panel_user(): bool {
    return in_array(admin_role_group(), ['admin', 'driver'], true);
}

/**
 * admin_require_admin() - Admin kaliya ku xiran
 * ─────────────────────────────────────────────
 * Haddii isticmaaluhu Admin ahayn, redirect admin dashboard
 * Isticmaal: bog-yada Admin-ka keliya u gaar ah
 */
function admin_require_admin(): void {
    if (!admin_is_admin()) {
        header('Location: /biyo-system/admin/index.php');
        exit();
    }
}

/**
 * admin_require_driver_or_admin() - Admin ama Driver ku xiran
 * ───────────────────────────────────────────────────────────
 * Haddii isticmaaluhu Admin ama Driver ahayn:
 * - Customer → redirect customer panel
 * - Wax kale → redirect landing page
 */
function admin_require_driver_or_admin(): void {
    if (!admin_is_staff_panel_user()) {
        if (admin_role_group() === 'customer') {
            header('Location: /biyo-system/customer/index.php');
            exit();
        }
        header('Location: /biyo-system/index.php');
        exit();
    }
}

// ── AUTOMATIC ACCESS CHECK ──
// Marka file-kan la include-gareeyo, toos ayuu hubiyaa in isticmaaluhu
// Admin ama Driver yahay. Haddii kale, redirect ayuu ku diraa.
admin_require_driver_or_admin();

// ── ROLE-BASED FOLDER REDIRECT ──
// Driver ma geli karo admin/ folder-ka, Admin-na ma geli karo driver/ folder-ka
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$isInAdminFolder = (strpos($requestUri, '/biyo-system/admin') !== false);
$isInDriverFolder = (strpos($requestUri, '/biyo-system/driver') !== false);

// Driver-ka haddii uu ku jiro admin/ → redirect driver/
if (admin_is_driver() && $isInAdminFolder) {
    header('Location: /biyo-system/driver/index.php');
    exit();
}
// Admin-ka haddii uu ku jiro driver/ → redirect admin/
if (admin_is_admin() && $isInDriverFolder) {
    header('Location: /biyo-system/admin/index.php');
    exit();
}

/**
 * admin_set_flash() - Kaydinata fariin flash (ku meel gaar ah)
 * ───────────────────────────────────────────────────────────
 * Flash messages waa fariimo hal mar la arko (success/error).
 * Waxay ku kaydsamaan session-ka, hal mar oo keliya ayay soo muuqdaan.
 * 
 * @param string $type     Nooca ('success', 'error', 'info', 'warning')
 * @param string $message  Fariinta la muujiyo
 * 
 * Tusaale: admin_set_flash('success', 'Customer waa la sameeyay!');
 */
function admin_set_flash(string $type, string $message): void {
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
}

/**
 * admin_get_flash() - Akhrinta iyo tirtiritaanka flash message
 * ───────────────────────────────────────────────────────────
 * Wuxuu soo celiyaa flash message-ka, ka dibna wuu tirtirayaa session-ka
 * si uusan mar kale u soo muuqan.
 * 
 * @return array|null  ['type' => ..., 'message' => ...] ama null
 */
function admin_get_flash(): ?array {
    if (!isset($_SESSION['admin_flash'])) {
        return null;
    }
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    return $flash;
}

function admin_upsert_customer_notification(
    PDO $pdo,
    int $customerId,
    int $orderId,
    string $title,
    string $message
): void {
    $existing = $pdo->prepare("
        SELECT notification_id
        FROM customer_notifications
        WHERE customer_id = ? AND order_id = ? AND title = ?
        LIMIT 1
    ");
    $existing->execute([$customerId, $orderId, $title]);
    $notificationId = (int)($existing->fetchColumn() ?: 0);
    if ($notificationId > 0) {
        $pdo->prepare("
            UPDATE customer_notifications
            SET message = ?, is_read = 0, created_at = CURRENT_TIMESTAMP
            WHERE notification_id = ?
        ")->execute([$message, $notificationId]);
        return;
    }
    $pdo->prepare("
        INSERT INTO customer_notifications (customer_id, order_id, title, message)
        VALUES (?, ?, ?, ?)
    ")->execute([$customerId, $orderId, $title, $message]);
}

// Strict server-side validation for the shared order fulfillment form.
// order_detail.php is intentionally kept compatible, while malformed numeric
// input is rejected here before its legacy int/float casts can truncate it.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_review'])) {
    $whole = static fn($value): bool => preg_match('/^[1-9][0-9]*$/', trim((string)$value)) === 1;
    $wholeOrZero = static fn($value): bool => preg_match('/^(?:0|[1-9][0-9]*)$/', trim((string)$value)) === 1;
    $positiveMoney = static function ($value): bool {
        $raw = trim((string)$value);
        return preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $raw) === 1 && (float)$raw > 0;
    };
    $error = '';
    $reviewOrderType = 'Well';
    $reviewOrderId = isset($_GET['order_id']) && ctype_digit((string)$_GET['order_id'])
        ? (int)$_GET['order_id']
        : 0;
    if ($reviewOrderId > 0) {
        $reviewTypeStmt = $pdo->prepare("SELECT order_type FROM orders WHERE order_id = ? LIMIT 1");
        $reviewTypeStmt->execute([$reviewOrderId]);
        $reviewOrderType = (string)($reviewTypeStmt->fetchColumn() ?: 'Well');
    }
    if (!$whole($_POST['requested_quantity_fuusto'] ?? '')) {
        $error = 'Requested quantity must be a whole number of 1 or greater.';
    } elseif ($reviewOrderType === 'Well' && !$positiveMoney($_POST['customer_unit_price'] ?? '')) {
        $error = 'Customer selling price must be greater than zero. Decimals are allowed.';
    } elseif (!$positiveMoney($_POST['delivery_charge_to_customer'] ?? '')) {
        $error = 'Delivery charge must be greater than zero. Decimals are allowed.';
    } elseif ($reviewOrderType === 'Well') {
        $mode = (string)($_POST['fulfillment_mode'] ?? 'mixed');
        $requested = (int)$_POST['requested_quantity_fuusto'];
        if (in_array($mode, ['purchase_only', 'mixed'], true) &&
            !$positiveMoney($_POST['purchase_unit_cost'] ?? '')) {
            $error = 'Supplier Cost must be greater than zero. Decimals are allowed.';
        } elseif ($mode === 'mixed') {
            $tankRaw = $_POST['fulfill_from_stock_fuusto'] ?? '';
            if (!$wholeOrZero($tankRaw) || (int)$tankRaw < 1 || (int)$tankRaw >= $requested) {
                $error = 'Mixed mode needs at least 1 fuusto from Tank Balance and at least 1 fuusto purchased.';
            }
        }
    }
    if ($error !== '') {
        admin_set_flash('error', $error);
        header('Location: ' . (string)($_SERVER['REQUEST_URI'] ?? '/biyo-system/admin/orders'));
        exit();
    }
}

function admin_notify_customer_on_delivery(PDO $pdo, int $orderId): void {
    $stmt = $pdo->prepare("
        SELECT o.customer_id, o.order_no,
               e.full_name AS driver_name,
               u.phone AS driver_phone,
               v.plate_no,
               o.delivery_address, o.delivery_to
        FROM orders o
        LEFT JOIN employees e ON e.employee_id = o.assigned_driver_employee_id
        LEFT JOIN users u ON u.user_id = e.user_id
        LEFT JOIN vehicles v ON v.vehicle_id = o.vehicle_id
        WHERE o.order_id = ?
        LIMIT 1
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        return;
    }

    $driverName = trim((string)($order['driver_name'] ?? '')) ?: 'Darawal';
    $plateNo = trim((string)($order['plate_no'] ?? ''));
    $driverPhone = trim((string)($order['driver_phone'] ?? ''));

    $title = 'Dalabkaaga waa la soo qaaday!';
    $message = 'Order #' . $order['order_no'] . ' wuxuu ku jiraa delivery. Driver: ' . $driverName;
    if ($plateNo !== '') {
        $message .= ' | Plate: ' . $plateNo;
    }
    if ($driverPhone !== '') {
        $message .= ' | Phone: ' . $driverPhone;
    }
    $message .= '. Faahfaahinta route-ka ka eeg order details.';

    $existsStmt = $pdo->prepare("
        SELECT notification_id
        FROM customer_notifications
        WHERE order_id = ? AND title = ?
        LIMIT 1
    ");
    $existsStmt->execute([$orderId, $title]);
    if ($existsStmt->fetch()) {
        $update = $pdo->prepare("
            UPDATE customer_notifications
            SET customer_id = ?, message = ?, is_read = 0, created_at = CURRENT_TIMESTAMP
            WHERE order_id = ? AND title = ?
        ");
        $update->execute([(int)$order['customer_id'], $message, $orderId, $title]);
        return;
    }

    $insert = $pdo->prepare("
        INSERT INTO customer_notifications (customer_id, order_id, title, message)
        VALUES (?, ?, ?, ?)
    ");
    $insert->execute([(int)$order['customer_id'], $orderId, $title, $message]);
}
?>
