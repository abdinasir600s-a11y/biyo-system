<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Authentication Service (includes/auth_service.php)
 * ============================================================================
 * 
 * Filekan wuxuu maamulaa dhammaan shaqooyinka authentication-ka (Login/Register):
 * - Login: Email + Password verification
 * - Login: Email + Password verification
 * - Register: Abuurista akoon cusub (Customer)
 * - Session: Maamulka session-ka isticmaalaha
 * - Role-Based Access: Kala soocidda Admin, Driver, Customer
 * 
 * CLASS: AuthService
 * ============================================================================
 */
session_start();
require_once __DIR__ . '/../config/database.php';

class AuthService {
    /** @var PDO  Database connection object-ka */
    private $pdo;

    /**
     * Constructor - Bilawga AuthService
     * ──────────────────────────────────
     * Wuxuu qaataa PDO connection-ka oo kaydinayaa
     * 
     * @param PDO $pdo  Database connection
     */
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * login() - Xaqiijinta isticmaalaha (Authentication)
     * ───────────────────────────────────────────────────
     * SHAQADA:
     * 1. Wuxuu ka raadiyaa email-ka database-ka
     * 2. Wuxuu hubiyaa password-ka (password_verify)
     * 3. Toos ayay session-ka u galayaan (Direct login for all)
     * 
     * @param  string $email     Email-ka isticmaalaha
     * @param  string $password  Password-ka isticmaalaha
     * @return array  ['status' => 'success'|'otp_required'|'error', ...]
     */
    public function login($email, $password) {
        // ── KA RAADI ISTICMAALAHA DATABASE-KA ──
        // JOIN: users + roles si loo helo role_name
        // WHERE: email-ka oo la helo + status Active
        $stmt = $this->pdo->prepare("
            SELECT u.*, r.role_name 
            FROM users u 
            JOIN roles r ON u.role_id = r.role_id 
            WHERE u.email = :email AND u.status = 'Active'
        ");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // ── XAQIIJINTA PASSWORD-KA ──
        // password_verify: wuxuu is barbar dhigaa password-ka la geliyay iyo hash-ka DB-ka
        if ($user && password_verify($password, $user['password_hash'])) {
            
            // ── LOGIN CAADI AH (Dhamaan Role-lada) ──
            // Toos ayay session-ka u galayaan
            $this->createSession($user);
            return ['status' => 'success', 'role' => $user['role_name']];
        }

        // ── KHALAD: Email ama Password waa khaldan ──
        return ['status' => 'error', 'message' => 'Email ama password-ka ayaa khaldan!'];
    }

    /**
     * getRolePath() - Helitaanka URL-ka role-ka ku habboon
     * ────────────────────────────────────────────────────
     * SHAQADA: Wuxuu soo celiyaa URL-ka bog ee role-ku u baahan yahay
     * - Admin + Driver → /biyo-system/admin
     * - Customer → /biyo-system/customer
     * - Default → /biyo-system/
     * 
     * @param  string $role  Role-ka isticmaalaha (Admin, Driver, Customer)
     * @return string        URL-ka redirect-ka
     */
    public function getRolePath($role) {
        $normalized = strtolower(trim((string)$role));
        if ($normalized === '') {
            return '/biyo-system/index.php';
        }
        if (str_contains($normalized, 'admin') || $normalized === 'dmin' || str_contains($normalized, 'cashier') || str_contains($normalized, 'driver')) {
            return '/biyo-system/admin/index.php';
        }
        if (str_contains($normalized, 'customer')) {
            return '/biyo-system/customer/index.php';
        }
        return '/biyo-system/index.php';
    }

    /**
     * registerCustomer() - Diiwaangelinta macmiil cusub
     * ─────────────────────────────────────────────────
     * SHAQADA:
     * 1. Hubinta in email-ku horey looma isticmaalin
     * 2. Password-ka hash-gareeynta (password_hash)
     * 3. Helitaanka Customer role_id
     * 4. Ku darista users table-ka
     * 
     * @param  array $data  Form data (username, email, phone, password)
     * @return array        ['status' => 'success'|'error', 'message' => '...']
     */
    public function registerCustomer($data) {
        $customerName = trim((string)($data['username'] ?? ''));
        $customerPhone = trim((string)($data['phone'] ?? ''));
        if ($customerName === '' || preg_match("/^[\p{L}]+(?:[ '\-][\p{L}]+)*$/u", $customerName) !== 1) {
            return ['status' => 'error', 'message' => 'Magaca waa xarfo kaliya. Number, dhibic, ama calaamado kale lama ogola.'];
        }
        if ($customerPhone !== '' && preg_match('/^\d{6,20}$/', $customerPhone) !== 1) {
            return ['status' => 'error', 'message' => 'Phone number waa number kaliya. Qoraal, xaraf, ama dhibic lama ogola.'];
        }
        $data['username'] = $customerName;
        $data['phone'] = $customerPhone;

        // ── HUBINTA EMAIL DUPLICATE ──
        // Haddii email-kan horey loo isticmaalay, khalad ayaa la soo celiyaa
        $stmt = $this->pdo->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->execute([$data['email']]);
        if ($stmt->fetch()) {
            return ['status' => 'error', 'message' => 'Email-kan mar hore ayaa la isticmaalay!'];
        }

        // ── HUBINTA PHONE DUPLICATE ──
        // Haddii nambarkan horey loo isticmaalay, khalad ayaa la soo celiyaa
        if (!empty($data['phone'])) {
            $stmt = $this->pdo->prepare("SELECT user_id FROM users WHERE phone = ?");
            $stmt->execute([$data['phone']]);
            if ($stmt->fetch()) {
                return ['status' => 'error', 'message' => 'Nambarka taleefanka mar hore ayaa la isticmaalay!'];
            }
        }

        // ── PASSWORD HASH ──
        $password_hash = password_hash($data['password'], PASSWORD_DEFAULT);
        
        // ── HELITAANKA CUSTOMER ROLE ID ──
        $stmt = $this->pdo->prepare("SELECT role_id FROM roles WHERE role_name = 'Customer'");
        $stmt->execute();
        $role = $stmt->fetch();

        if (!$role) {
            return ['status' => 'error', 'message' => 'Cillad dhinaca role-ka ah ayaa dhacday.'];
        }

        // ── BILAWGA TRANSACTION-KA ──
        try {
            $this->pdo->beginTransaction();

            // 1. KU DARISTA USERS TABLE-KA
            $sqlUser = "INSERT INTO users (username, email, phone, password_hash, role_id, status) 
                        VALUES (:username, :email, :phone, :password, :role_id, 'Active')";
            
            $stmtUser = $this->pdo->prepare($sqlUser);
            $stmtUser->execute([
                'username' => $data['username'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $password_hash,
                'role_id' => $role['role_id']
            ]);

            $userId = $this->pdo->lastInsertId();

            // 2. ABUURISTA CUSTOMER CODE
            $customerCode = '';
            $codeStmt = $this->pdo->prepare("SELECT 1 FROM customers WHERE customer_code = ? LIMIT 1");
            // Ensure customer_code uniqueness (avoid UNIQUE collisions).
            do {
                $customerCode = "CUS-" . date('His') . rand(10, 99);
                $codeStmt->execute([$customerCode]);
            } while ($codeStmt->fetch());

            // 3. KU DARISTA CUSTOMERS TABLE-KA
            $sqlCust = "INSERT INTO customers (user_id, customer_code, full_name, phone, status) 
                        VALUES (:user_id, :customer_code, :full_name, :phone, 'Active')";
            
            $stmtCust = $this->pdo->prepare($sqlCust);
            $stmtCust->execute([
                'user_id' => $userId,
                'customer_code' => $customerCode,
                'full_name' => $data['username'], // Username-ka ayaan full_name ka dhigaynaa register-ka
                'phone' => $data['phone'] ?? ''
            ]);

            $this->pdo->commit();
            return ['status' => 'success', 'message' => 'Akoon-kaaga waa la sameeyay! Fadlan gal (Login).'];

        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['status' => 'error', 'message' => 'Cillad ayaa dhacday: ' . $e->getMessage()];
        }

        return ['status' => 'error', 'message' => 'Cillad ayaa dhacday, fadlan mar kale isku day.'];
    }

    /**
     * createSession() - Abuurista session isticmaale
     * ──────────────────────────────────────────────
     * SHAQADA: Wuxuu kaydiyaa macluumaadka isticmaalaha session-ka gudihiisa
     * - user_id: ID-ga isticmaalaha
     * - username: Magaca isticmaalaha
     * - role: Role-ka (Admin, Driver, Customer)
     * - token: CSRF/security token (32 bytes random)
     * 
     * @param array $user  User data ka yimid database-ka
     */
    private function createSession($user) {
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role_name'];
        $_SESSION['token'] = bin2hex(random_bytes(32)); // Random security token
    }

    /**
     * isLoggedIn() - Hubinta in isticmaaluhu logged in yahay
     * ──────────────────────────────────────────────────────
     * Static function: Waa la isticmaali karaa AuthService::isLoggedIn()
     * 
     * @return bool  true haddii uu logged in yahay
     */
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }

    /**
     * logout() - Ka bixitaanka system-ka
     * ──────────────────────────────────
     * SHAQADA: Wuxuu burburiyaa session-ka oo redirect-gareynyaa login page-ka
     */
    public static function logout() {
        session_destroy();
        header("Location: login.php");
        exit();
    }
}

// ── GLOBAL INITIALIZATION ──
// AuthService waxaa si global ah loo abuurayaa si file kasta oo include-gareeya
// uu u isticmaali karo $auth object-ka
$auth = new AuthService($pdo);
?>
