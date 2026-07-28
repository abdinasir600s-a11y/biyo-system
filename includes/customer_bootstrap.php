<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Bootstrap (includes/customer_bootstrap.php)
 * ============================================================================
 * 
 * Filekan waa "gatekeeper"-ka customer panel-ka. File kasta oo customer/
 * folder-ka ku jira wuxuu marka hore include-gareynyaa filekan.
 * 
 * SHAQADA:
 * 1. Session bilowga
 * 2. Dependencies soo dejinta
 * 3. Authentication hubinta (logged in?)
 * 4. Role check (Customer keliya)
 * 5. Customer profile helper
 * 6. Flash message functions
 * 7. Customer notifications (lacag bixinno cusub)
 * ============================================================================
 */

// ── SESSION BILOWGA ──
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── DEPENDENCIES ──
require_once __DIR__ . '/../config/database.php';     // Database connection
require_once __DIR__ . '/ui_components.php';           // UI helper functions
require_once __DIR__ . '/admin_domain.php';            // Shared business logic
admin_ensure_operational_schema($pdo);
admin_ensure_mobile_money_standalone_schema($pdo);

// ── AUTHENTICATION CHECK ──
// Haddii isticmaaluhu logged in ahayn → redirect login
if (!isset($_SESSION['user_id'])) {
    header('Location: /biyo-system/auth/login.php');
    exit();
}

// ── ROLE CHECK: CUSTOMER KELIYA ──
// Haddii role-ku Customer ahayn → redirect homepage
if (strtolower((string)($_SESSION['role'] ?? '')) !== 'customer') {
    header('Location: /biyo-system/index.php');
    exit();
}

/**
 * customer_profile() - Helitaanka profile-ka macmiilka
 * ───────────────────────────────────────────────────
 * SHAQADA: Wuxuu ka raadiyaa customers table-ka macluumaadka
 * isticmaalaha hadda (user_id → customer record).
 * 
 * Static caching: Hal mar keliya ayuu database-ka ka akhriyaa,
 * ka dibna result-ka ayuu kaydinayaa (si loo yareeyo queries).
 * 
 * @param  PDO $pdo  Database connection
 * @return array|null  Customer data ama null
 */
function customer_profile(PDO $pdo): ?array {
    static $profile = null;  // Static cache: hal mar keliya ka akhri
    if ($profile !== null) {
        return $profile;
    }
    $stmt = $pdo->prepare("SELECT customer_id, full_name, phone, address, landmark, status FROM customers WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $profile = $stmt->fetch() ?: null;
    return $profile;
}

/**
 * customer_set_flash() - Kaydinata fariin flash customer panel-ka
 * ─────────────────────────────────────────────────────────────
 * @param string $type     Nooca ('success', 'error')
 * @param string $message  Fariinta
 */
function customer_set_flash(string $type, string $message): void {
    $_SESSION['customer_flash'] = ['type' => $type, 'message' => $message];
}

/**
 * customer_get_flash() - Akhrinta iyo tirtiritaanka flash message
 * ─────────────────────────────────────────────────────────────
 * @return array|null  ['type' => ..., 'message' => ...] ama null
 */
function customer_get_flash(): ?array {
    if (!isset($_SESSION['customer_flash'])) {
        return null;
    }
    $flash = $_SESSION['customer_flash'];
    unset($_SESSION['customer_flash']);
    return $flash;
}

/**
 * customer_notifications() - Ogeysiisyada macmiilka (lacag bixinno)
 * ────────────────────────────────────────────────────────────────
 * SHAQADA: Wuxuu soo celiyaa 5-da lacag bixin ee ugu dambeeyay
 * ee macmiilkan la xidhiidhaa. Customer dashboard-ka notification
 * bell-ka ayaa isticmaala.
 * 
 * @param  PDO $pdo         Database connection
 * @param  int $customerId  Customer ID
 * @return array            Array of payment notifications
 */
function customer_notifications(PDO $pdo, int $customerId): array {
    // Ensure payment requests created from every admin workflow appear in the
    // customer bell, including order_detail's request-customer action.
    $pendingRequests = $pdo->prepare("
        SELECT opr.order_id, opr.requested_amount, COALESCE(opr.request_note, '') AS request_note
        FROM order_payment_requests opr
        WHERE opr.customer_id = ? AND opr.status = 'Pending'
    ");
    $pendingRequests->execute([$customerId]);
    foreach ($pendingRequests->fetchAll() as $request) {
        $title = 'Payment requested';
        $message = 'Admin requested payment of $' . number_format((float)$request['requested_amount'], 2) . '.';
        if (trim((string)$request['request_note']) !== '') {
            $message .= ' ' . trim((string)$request['request_note']);
        }
        $exists = $pdo->prepare("
            SELECT notification_id
            FROM customer_notifications
            WHERE customer_id = ? AND order_id = ? AND title = ?
            LIMIT 1
        ");
        $exists->execute([$customerId, (int)$request['order_id'], $title]);
        if (!$exists->fetchColumn()) {
            $pdo->prepare("
                INSERT INTO customer_notifications (customer_id, order_id, title, message)
                VALUES (?, ?, ?, ?)
            ")->execute([$customerId, (int)$request['order_id'], $title, $message]);
        }
    }
    $stmt = $pdo->prepare("
        (SELECT 'payment' AS source_type, 1 AS is_read, 'Lacag Bixin' AS type, CONCAT('Lacag Bixin: $', p.amount) AS title, p.notes AS message, p.payment_date AS created_at, o.order_no
         FROM payments p
         JOIN orders o ON o.order_id = p.reference_id
         WHERE p.reference_type = 'CustomerOrder' AND p.customer_id = ?)
        UNION ALL
        (SELECT 'customer' AS source_type, cn.is_read, 'Ogeysiis' AS type, cn.title, cn.message, cn.created_at, o.order_no
         FROM customer_notifications cn
         JOIN orders o ON o.order_id = cn.order_id
         WHERE cn.customer_id = ?)
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$customerId, $customerId]);
    return $stmt->fetchAll();
}

function customer_unread_notification_count(PDO $pdo, int $customerId): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM customer_notifications WHERE customer_id = ? AND is_read = 0");
    $stmt->execute([$customerId]);
    return (int)$stmt->fetchColumn();
}

function customer_notification_display_message(array $notification): string {
    $title = (string)($notification['title'] ?? '');
    $message = trim((string)($notification['message'] ?? ''));
    if ($message === '') {
        return 'Order update';
    }

    if ($title === 'Dalabkaaga waa la soo qaaday!') {
        $message = preg_replace('/\s*\|\s*From:.*$/u', '', $message) ?? $message;
        $message = str_replace('waxaa kuu soo qaaday', 'wuxuu ku jiraa delivery. Driver:', $message);
        if (!str_contains($message, 'Faahfaahinta route-ka')) {
            $message .= '. Faahfaahinta route-ka ka eeg order details.';
        }
    }

    return $message;
}
?>
