<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Database Configuration (config/database.php)
 * ============================================================================
 * 
 * Filekan wuxuu maamulaa isku xirka database-ka (Database Connection).
 * Wuxuu isticmaalaa PDO (PHP Data Objects) si loo helo isku xir ammaan ah.
 * 
 * SHAQADA GUUD:
 * 1. Wuxuu qeexaa database credentials-ka (host, user, password, db name)
 * 2. Wuxuu sameeyaa PDO connection oo UTF-8 ah
 * 3. Haddii database-ku uusan jirin, wuu abuurayaa
 * 4. Wuxuu bixiyaa getDB() function oo meel kasta laga isticmaali karo
 * ============================================================================
 */

// ── DATABASE CREDENTIALS (Macluumaadka Database-ka) ──
// Halkan ayaad ku bedeshaa haddii server-kaagu kala duwan yahay
define('DB_HOST', 'localhost');       // Server-ka database-ku ku jiro
define('DB_USER', 'root');            // Username-ka MySQL
define('DB_PASS', '');               // Password-ka MySQL (inta badan maran XAMPP)
define('DB_NAME', 'biyo_tanker_system'); // Magaca database-ka

try {
    // ── ABUURISTA ISku XIRKA PDO (PDO Connection) ──
    // Marka hore, waxaan ku xirnaynaa MySQL-ka BIDOON database gaar ah
    // si aan u hubiyo in database-ku jiro
    $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS);
    
    // ── PDO SETTINGS ──
    // ERRMODE_EXCEPTION: Haddii khalad dhaco, wuxuu tuuraa Exception (si loo qabto)
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // FETCH_ASSOC: Natiijooyinku waxay noqdaan associative array (magac => qiime)
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // ── DATABASE ABUURIS (Auto-Create) ──
    // Haddii database-ku uusan jirin, halkan ayuu ku abuurmayaa
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    // Ka dib database-ka loo isticmaalayo
    $pdo->exec("USE `" . DB_NAME . "`");
    
    // ── DYNAMIC MIGRATIONS FOR CONFIRMATION ──
    try {
        $cols = $pdo->query("DESCRIBE orders")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('customer_delivery_confirmation', $cols)) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN customer_delivery_confirmation VARCHAR(50) DEFAULT 'Pending' AFTER order_status");
        }
        if (!in_array('customer_delivery_confirmed_at', $cols)) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN customer_delivery_confirmed_at DATETIME DEFAULT NULL AFTER customer_delivery_confirmation");
        }
        if (!in_array('customer_delivery_notes', $cols)) {
            $pdo->exec("ALTER TABLE orders ADD COLUMN customer_delivery_notes TEXT DEFAULT NULL AFTER customer_delivery_confirmed_at");
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `customer_notifications` (
                `notification_id` INT AUTO_INCREMENT PRIMARY KEY,
                `customer_id` INT NOT NULL,
                `order_id` INT NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `message` TEXT NOT NULL,
                `is_read` TINYINT(1) DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Exception $e) {}
    
} catch (PDOException $e) {
    // Haddii isku xirku guuldareeysto, fariin khalad ah ayaa la soo bandhigayaa
    die("Database Connection Error: " . $e->getMessage());
}

/**
 * getDB() - Waxay soo celisaa PDO instance-ka
 * ─────────────────────────────────────────────
 * Function-kan waxaa laga isticmaalaa meel kasta oo code-ka ah
 * si loo helo database connection-ka.
 * 
 * @return PDO  PDO connection object-ka
 * 
 * Tusaale isticmaal: $db = getDB();
 */
function getDB() {
    global $pdo;
    return $pdo;
}
?>
