<?php
require_once __DIR__ . '/../integrations/waafipay/WaafiPayClient.php';

function admin_ensure_operational_schema(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    if ($pdo->inTransaction()) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_logs (
            audit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NULL,
            employee_id BIGINT UNSIGNED NULL,
            action VARCHAR(80) NOT NULL,
            entity_type VARCHAR(80) NOT NULL,
            entity_id BIGINT UNSIGNED NULL,
            old_values LONGTEXT NULL,
            new_values LONGTEXT NULL,
            ip_address VARCHAR(64) NULL,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (audit_id),
            KEY idx_audit_entity (entity_type, entity_id),
            KEY idx_audit_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS system_settings (
            setting_key VARCHAR(120) NOT NULL,
            setting_value TEXT NULL,
            updated_by_user_id BIGINT UNSIGNED NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_reversals (
            reversal_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            original_payment_id BIGINT UNSIGNED NOT NULL,
            reversal_payment_id BIGINT UNSIGNED NOT NULL,
            reason TEXT NULL,
            reversed_by_employee_id BIGINT UNSIGNED NULL,
            reversed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (reversal_id),
            UNIQUE KEY uq_payment_reversal_original (original_payment_id),
            KEY idx_payment_reversal_reversal (reversal_payment_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    foreach ([
        "ALTER TABLE orders ADD COLUMN deleted_at DATETIME NULL",
        "ALTER TABLE orders ADD COLUMN deleted_by_user_id BIGINT UNSIGNED NULL",
        "ALTER TABLE water_purchases ADD COLUMN deleted_at DATETIME NULL",
        "ALTER TABLE water_purchases ADD COLUMN deleted_by_user_id BIGINT UNSIGNED NULL",
        "ALTER TABLE payments ADD COLUMN deleted_at DATETIME NULL",
        "ALTER TABLE payments ADD COLUMN deleted_by_user_id BIGINT UNSIGNED NULL",
        "ALTER TABLE payments ADD COLUMN reversed_at DATETIME NULL",
        "ALTER TABLE payments ADD COLUMN reversed_by_payment_id BIGINT UNSIGNED NULL",
        "ALTER TABLE orders ADD COLUMN customer_unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER purchase_unit_cost",
    ] as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            // Column already exists on upgraded databases.
        }
    }

    $defaults = [
        'company_name' => 'Sahal Water Delivery',
        'support_email' => 'info@sahalwater.com',
        'support_phone' => '',
        'company_address' => '',
        'low_tank_threshold' => '500',
        'critical_tank_threshold' => '100',
        'default_delivery_fee' => '0.00',
        'default_payment_method_id' => '',
        'receipt_footer_text' => 'Thank you for choosing Sahal Water Delivery.',
    ];
    $stmt = $pdo->prepare("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaults as $key => $value) {
        $stmt->execute([$key, $value]);
    }

    $done = true;
}

function admin_setting(PDO $pdo, string $key, $default = ''): string {
    admin_ensure_operational_schema($pdo);
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false || $value === null ? (string)$default : (string)$value;
}

function admin_update_setting(PDO $pdo, string $key, string $value): void {
    admin_ensure_operational_schema($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO system_settings (setting_key, setting_value, updated_by_user_id)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by_user_id = VALUES(updated_by_user_id)
    ");
    $stmt->execute([$key, $value, (int)($_SESSION['user_id'] ?? 0)]);
}

function admin_format_order_no(int $sequence, ?int $width = null): string {
    $width = max(2, $width ?? strlen((string)$sequence));
    return 'ORD-' . str_pad((string)$sequence, $width, '0', STR_PAD_LEFT);
}

function admin_next_order_no(PDO $pdo): string {
    $stmt = $pdo->query("
        SELECT MAX(CAST(SUBSTRING(order_no, 5) AS UNSIGNED)) AS max_seq
        FROM orders
        WHERE order_no REGEXP '^ORD-[0-9]+$'
    ");
    $maxSeq = (int)($stmt->fetchColumn() ?: 0);
    if ($maxSeq <= 0) {
        $maxSeq = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    }
    return admin_format_order_no($maxSeq + 1);
}

function admin_log_audit(PDO $pdo, string $action, string $entityType, ?int $entityId = null, $oldValues = null, $newValues = null): void {
    admin_ensure_operational_schema($pdo);
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (user_id, employee_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            (int)($_SESSION['user_id'] ?? 0) ?: null,
            admin_current_employee_id($pdo),
            $action,
            $entityType,
            $entityId,
            $oldValues === null ? null : json_encode($oldValues, JSON_UNESCAPED_UNICODE),
            $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? null,
            substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    } catch (Throwable $e) {
        // Audit logging must never break the main workflow.
    }
}

function admin_soft_delete(PDO $pdo, string $table, string $idColumn, int $id, string $entityType): void {
    admin_ensure_operational_schema($pdo);
    $allowed = [
        'orders' => 'order_id',
        'water_purchases' => 'purchase_id',
        'payments' => 'payment_id',
    ];
    if (($allowed[$table] ?? '') !== $idColumn) {
        throw new RuntimeException('Soft delete is not configured for this record type.');
    }
    $oldStmt = $pdo->prepare("SELECT * FROM {$table} WHERE {$idColumn} = ? LIMIT 1");
    $oldStmt->execute([$id]);
    $old = $oldStmt->fetch();
    if (!$old) {
        throw new RuntimeException('Record not found.');
    }
    $stmt = $pdo->prepare("UPDATE {$table} SET deleted_at = NOW(), deleted_by_user_id = ? WHERE {$idColumn} = ? AND deleted_at IS NULL");
    $stmt->execute([(int)($_SESSION['user_id'] ?? 0), $id]);
    admin_log_audit($pdo, 'soft_delete', $entityType, $id, $old, ['deleted_at' => date('Y-m-d H:i:s')]);
}

function admin_apply_payment_reversal_side_effects(PDO $pdo, array $payment): void {
    $amount = (float)$payment['amount'];
    $referenceType = (string)$payment['reference_type'];
    $referenceId = (int)$payment['reference_id'];

    if ($referenceType === 'CustomerOrder') {
        $pdo->prepare("UPDATE orders SET paid_amount = GREATEST(0, paid_amount - ?) WHERE order_id = ?")->execute([$amount, $referenceId]);
        $pdo->prepare("UPDATE orders SET payment_status = CASE WHEN paid_amount <= 0 THEN 'Unpaid' WHEN balance_due <= 0 THEN 'Paid' ELSE 'Partially Paid' END WHERE order_id = ?")->execute([$referenceId]);
        return;
    }
    if ($referenceType === 'SupplierPayable') {
        $pdo->prepare("UPDATE supplier_payables SET paid_amount = GREATEST(0, paid_amount - ?) WHERE supplier_payable_id = ?")->execute([$amount, $referenceId]);
        $pdo->prepare("UPDATE supplier_payables SET payable_status = CASE WHEN remaining_amount <= 0 THEN 'Cleared' ELSE 'Active' END, cleared_date = CASE WHEN remaining_amount <= 0 THEN NOW() ELSE NULL END WHERE supplier_payable_id = ?")->execute([$referenceId]);
        $purchaseStmt = $pdo->prepare("SELECT purchase_id FROM supplier_payables WHERE supplier_payable_id = ?");
        $purchaseStmt->execute([$referenceId]);
        $purchaseId = (int)($purchaseStmt->fetchColumn() ?: 0);
        if ($purchaseId > 0) {
            $paidStmt = $pdo->prepare("SELECT COALESCE(SUM(paid_amount), 0) FROM supplier_payables WHERE purchase_id = ?");
            $paidStmt->execute([$purchaseId]);
            $paid = (float)$paidStmt->fetchColumn();
            $pdo->prepare("UPDATE water_purchases SET paid_amount = ?, payment_status = CASE WHEN ? <= 0 THEN 'Unpaid' WHEN balance_due <= 0 THEN 'Paid' ELSE 'Partially Paid' END WHERE purchase_id = ?")->execute([$paid, $paid, $purchaseId]);
        }
        return;
    }
    if ($referenceType === 'DriverExpense') {
        $pdo->prepare("UPDATE driver_expenses SET paid_amount = GREATEST(0, paid_amount - ?), status = CASE WHEN status = 'Paid' THEN 'Approved' ELSE status END WHERE expense_id = ?")->execute([$amount, $referenceId]);
    }
}

function admin_reverse_payment(PDO $pdo, int $paymentId, string $reason): int {
    admin_ensure_operational_schema($pdo);
    $paymentStmt = $pdo->prepare("SELECT * FROM payments WHERE payment_id = ? AND deleted_at IS NULL LIMIT 1");
    $paymentStmt->execute([$paymentId]);
    $payment = $paymentStmt->fetch();
    if (!$payment) {
        throw new RuntimeException('Payment not found.');
    }
    if (!empty($payment['reversed_at'])) {
        throw new RuntimeException('Payment is already reversed.');
    }
    $exists = $pdo->prepare("SELECT reversal_id FROM payment_reversals WHERE original_payment_id = ? LIMIT 1");
    $exists->execute([$paymentId]);
    if ($exists->fetch()) {
        throw new RuntimeException('Payment is already reversed.');
    }

    $reverseDirection = $payment['direction'] === 'IN' ? 'OUT' : 'IN';
    $employeeId = admin_current_employee_id($pdo);
    $insert = $pdo->prepare("
        INSERT INTO payments (reference_type, reference_id, customer_id, water_source_id, employee_id, direction, payment_method_id, company_account_id, amount, payment_channel_reference, notes, recorded_by_employee_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $payment['reference_type'],
        (int)$payment['reference_id'],
        $payment['customer_id'] ? (int)$payment['customer_id'] : null,
        $payment['water_source_id'] ? (int)$payment['water_source_id'] : null,
        $payment['employee_id'] ? (int)$payment['employee_id'] : null,
        $reverseDirection,
        (int)$payment['payment_method_id'],
        $payment['company_account_id'] ? (int)$payment['company_account_id'] : null,
        (float)$payment['amount'],
        'REVERSAL-' . $paymentId,
        'Reversal for payment #' . $paymentId . ($reason !== '' ? ': ' . $reason : ''),
        $employeeId,
    ]);
    $reversalPaymentId = (int)$pdo->lastInsertId();
    admin_update_company_account_balance($pdo, $payment['company_account_id'] ? (int)$payment['company_account_id'] : null, $reverseDirection, (float)$payment['amount']);
    admin_apply_payment_reversal_side_effects($pdo, $payment);
    $pdo->prepare("UPDATE payments SET reversed_at = NOW(), reversed_by_payment_id = ? WHERE payment_id = ?")->execute([$reversalPaymentId, $paymentId]);
    $pdo->prepare("INSERT INTO payment_reversals (original_payment_id, reversal_payment_id, reason, reversed_by_employee_id) VALUES (?, ?, ?, ?)")->execute([$paymentId, $reversalPaymentId, $reason ?: null, $employeeId]);
    admin_log_audit($pdo, 'reverse_payment', 'Payment', $paymentId, $payment, ['reversal_payment_id' => $reversalPaymentId, 'reason' => $reason]);
    return $reversalPaymentId;
}

/**
 * ============================================================================
 * BIYO SYSTEM - Admin Domain Logic (includes/admin_domain.php)
 * ============================================================================
 * 
 * Filekan wuxuu ka kooban yahay dhammaan business logic functions-ka
 * ee admin panel-ka. Function-yadan waxaa laga isticmaalaa bog-yada kala duwan.
 * 
 * FUNCTIONS:
 * - admin_current_employee_id(): Employee ID isticmaalaha hadda
 * - admin_log_order_status(): Order status log-ga
 * - admin_sync_purchase_payable(): Isku xidhka purchase iyo payable
 * - admin_update_company_account_balance(): Balance update
 * - admin_apply_payment_side_effects(): Payment side effects
 * - admin_payment_method_default_account(): Default account helitaanka
 * - admin_ensure_water_source_stock_row(): Stock row abuuritaanka
 * - admin_adjust_water_source_stock(): Stock adjustment
 * - admin_water_source_stock_on_hand(): Stock on hand
 * - admin_ensure_global_tank_balance_row(): Tank balance row
 * - admin_adjust_global_tank_balance(): Tank balance adjustment
 * - admin_global_tank_balance_on_hand(): Tank balance on hand
 * ============================================================================
 */

/**
 * admin_current_employee_id() - Helitaanka employee_id isticmaalaha hadda
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Session-ka user_id-ga ayaa laga isticmaalaa si loo helo
 * employee_id-ga ku xiran. Admin/Driver waxay leeyihiin employee record.
 * 
 * @param  PDO $pdo    Database connection
 * @return int|null    Employee ID ama null haddii laga waayo
 */
function admin_current_employee_id(PDO $pdo): ?int {
    $stmt = $pdo->prepare("SELECT employee_id FROM employees WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

/**
 * admin_log_order_status() - Diiwaangelinta isbedelka status-ka order-ka
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Mar kasta oo order-ka status-kiisu isbedelo (Pending Ã¢â€ â€™ Reviewed, etc.)
 * waxaa la diiwaan geliyaa order_status_logs table-ka.
 * Tani waxay u fududeysaa in la raaco taariikhda order-ka.
 * 
 * @param PDO    $pdo      Database connection
 * @param int    $orderId  Order-ka la diiwaangelinayo
 * @param string $status   Status-ka cusub (Pending, Reviewed, Assigned, etc.)
 * @param string|null $notes  Faah faahin dheeraad ah (optional)
 */
function admin_log_order_status(PDO $pdo, int $orderId, string $status, ?string $notes = null): void {
    $stmt = $pdo->prepare("INSERT INTO order_status_logs (order_id, status, updated_by_user_id, notes) VALUES (?, ?, ?, ?)");
    $stmt->execute([$orderId, $status, (int)$_SESSION['user_id'], $notes]);
}

/**
 * admin_sync_purchase_payable() - Isku xidhka Purchase iyo Supplier Payable
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Marka purchase la sameeyo ama la update-gareeyo, function-kan
 * wuxuu hubiyaa in supplier_payables table-ku uu la mid yahay purchase-ka.
 * 
 * LOGIC:
 * 1. Haddii balance_due <= 0 Ã¢â€ â€™ payable-ka la tirtiro (fully paid)
 * 2. Haddii payable uu horey u jiray Ã¢â€ â€™ update
 * 3. Haddii payable uusan jirin Ã¢â€ â€™ cusub abuur
 * 
 * @param PDO $pdo         Database connection
 * @param int $purchaseId  Purchase-ka la sync-gareeyo
 */
function admin_sync_purchase_payable(PDO $pdo, int $purchaseId): void {
    // Ã¢â€â‚¬Ã¢â€â‚¬ KA SOO AKHRI PURCHASE-KA Ã¢â€â‚¬Ã¢â€â‚¬
    $p = $pdo->prepare("SELECT purchase_id, water_source_id, total_cost, paid_amount, balance_due FROM water_purchases WHERE purchase_id = ?");
    $p->execute([$purchaseId]);
    $purchase = $p->fetch();
    if (!$purchase) {
        return; // Purchase lama helin
    }

    // Ã¢â€â‚¬Ã¢â€â‚¬ HADDII LACAG LA BIXIN KARO (balance <= 0) Ã¢â€ â€™ TIRTIR PAYABLE Ã¢â€â‚¬Ã¢â€â‚¬
    // Ã¢â€â‚¬Ã¢â€â‚¬ HUBINTA IN PAYABLE HOREY U JIRTAY Ã¢â€â‚¬Ã¢â€â‚¬
    $exists = $pdo->prepare("SELECT supplier_payable_id FROM supplier_payables WHERE purchase_id = ? LIMIT 1");
    $exists->execute([$purchaseId]);
    $payableId = $exists->fetchColumn();
    // Qiimeynta status-ka: Cleared haddii la bixiyay, Active haddii weli jiro
    $status = ((float)$purchase['balance_due'] <= 0) ? 'Cleared' : 'Active';

    if ($payableId) {
        // Ã¢â€â‚¬Ã¢â€â‚¬ UPDATE PAYABLE JIRTA Ã¢â€â‚¬Ã¢â€â‚¬
        $u = $pdo->prepare("UPDATE supplier_payables SET water_source_id=?, original_amount=?, paid_amount=?, payable_status=?, cleared_date=IF(?='Cleared', NOW(), NULL) WHERE supplier_payable_id=?");
        $u->execute([
            (int)$purchase['water_source_id'],
            (float)$purchase['total_cost'],
            (float)$purchase['paid_amount'],
            $status,
            $status,
            (int)$payableId
        ]);
    } else {
        // Ã¢â€â‚¬Ã¢â€â‚¬ ABUUR PAYABLE CUSUB Ã¢â€â‚¬Ã¢â€â‚¬
        $i = $pdo->prepare("INSERT INTO supplier_payables (purchase_id, water_source_id, original_amount, paid_amount, payable_status, notes) VALUES (?, ?, ?, ?, ?, ?)");
        $i->execute([
            (int)$purchase['purchase_id'],
            (int)$purchase['water_source_id'],
            (float)$purchase['total_cost'],
            (float)$purchase['paid_amount'],
            $status,
            'Auto-created from purchase'
        ]);
    }
}

/**
 * admin_update_company_account_balance() - Update-gareyinta balance-ka account-ka
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Marka lacag la bixiyo (OUT) ama la qaato (IN), 
 * company account-ka balance-kiisa ayaa la update-gareynyaa.
 * 
 * @param PDO    $pdo        Database connection
 * @param int    $accountId  Account-ka la update-gareeyo
 * @param string $direction  'IN' (lacag soo gal) ama 'OUT' (lacag bixis)
 * @param float  $amount     Lacagta
 */
function admin_update_company_account_balance(PDO $pdo, ?int $accountId, string $direction, float $amount): void {
    if (!$accountId) {
        return;
    }
    // IN = +1 (lacag ku dar), OUT = -1 (lacag ka jar)
    $multiplier = strtoupper($direction) === 'IN' ? 1 : -1;
    $stmt = $pdo->prepare("UPDATE company_accounts SET balance = balance + (? * ?) WHERE account_id = ?");
    $stmt->execute([$multiplier, $amount, $accountId]);
}

/**
 * admin_apply_payment_side_effects() - Payment-ka saameyntiisa dheeraadka ah
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Marka payment la diiwaangeliyo, waxaa dhici kara:
 * 
 * 1. CustomerOrder Ã¢â€ â€™ Order-ka paid_amount & payment_status update
 * 2. SupplierPayable Ã¢â€ â€™ Payable paid_amount update + purchase sync
 * 3. DriverExpense Ã¢â€ â€™ Expense paid_amount & status update
 * 
 * @param PDO   $pdo      Database connection
 * @param array $payment  ['reference_type', 'reference_id', 'amount']
 */
function admin_apply_payment_side_effects(PDO $pdo, array $payment): void {
    $referenceType = $payment['reference_type'];
    $referenceId = (int)$payment['reference_id'];
    $amount = (float)$payment['amount'];

    // Ã¢â€â‚¬Ã¢â€â‚¬ CUSTOMER ORDER PAYMENT Ã¢â€â‚¬Ã¢â€â‚¬
    // Marka macmiilku lacag bixiyo order-ka
    if ($referenceType === 'CustomerOrder') {
        // paid_amount ku dar
        $stmt = $pdo->prepare("UPDATE orders SET paid_amount = paid_amount + ? WHERE order_id = ?");
        $stmt->execute([$amount, $referenceId]);
        // payment_status auto-update: Unpaid Ã¢â€ â€™ Partially Paid Ã¢â€ â€™ Paid
        $sync = $pdo->prepare("UPDATE orders SET payment_status = CASE WHEN paid_amount <= 0 THEN 'Unpaid' WHEN balance_due <= 0 THEN 'Paid' ELSE 'Partially Paid' END WHERE order_id = ?");
        $sync->execute([$referenceId]);
        return;
    }

    // Ã¢â€â‚¬Ã¢â€â‚¬ SUPPLIER PAYABLE PAYMENT Ã¢â€â‚¬Ã¢â€â‚¬
    // Marka biyaha keenaha (supplier) la bixiyo
    if ($referenceType === 'SupplierPayable') {
        // Payable paid_amount ku dar
        $stmt = $pdo->prepare("UPDATE supplier_payables SET paid_amount = paid_amount + ? WHERE supplier_payable_id = ?");
        $stmt->execute([$amount, $referenceId]);
        // Status auto-update: Active Ã¢â€ â€™ Cleared
        $sync = $pdo->prepare("UPDATE supplier_payables SET payable_status = CASE WHEN remaining_amount <= 0 THEN 'Cleared' ELSE 'Active' END, cleared_date = CASE WHEN remaining_amount <= 0 THEN NOW() ELSE NULL END WHERE supplier_payable_id = ?");
        $sync->execute([$referenceId]);

        // Ã¢â€â‚¬Ã¢â€â‚¬ PURCHASE SYNC Ã¢â€â‚¬Ã¢â€â‚¬
        // Purchase-ka la xidhiidha ayaa sidoo kale la update-gareynyaa
        $purchaseStmt = $pdo->prepare("SELECT purchase_id FROM supplier_payables WHERE supplier_payable_id = ?");
        $purchaseStmt->execute([$referenceId]);
        $purchaseId = $purchaseStmt->fetchColumn();
        if ($purchaseId) {
            // Isku dar dhammaan lacagaha la bixiyay
            $sumPaid = $pdo->prepare("SELECT COALESCE(SUM(p.paid_amount), 0) FROM supplier_payables p WHERE p.purchase_id = ?");
            $sumPaid->execute([(int)$purchaseId]);
            $paid = (float)$sumPaid->fetchColumn();
            // Purchase paid_amount update
            $uPurchase = $pdo->prepare("UPDATE water_purchases SET paid_amount = ? WHERE purchase_id = ?");
            $uPurchase->execute([$paid, (int)$purchaseId]);
            // Purchase payment_status auto-update
            $uStatus = $pdo->prepare("UPDATE water_purchases SET payment_status = CASE WHEN paid_amount <= 0 THEN 'Unpaid' WHEN balance_due <= 0 THEN 'Paid' ELSE 'Partially Paid' END WHERE purchase_id = ?");
            $uStatus->execute([(int)$purchaseId]);
        }
        return;
    }

    // Ã¢â€â‚¬Ã¢â€â‚¬ DRIVER EXPENSE PAYMENT Ã¢â€â‚¬Ã¢â€â‚¬
    // Marka driver-ka kharashkiisa la bixiyo
    if ($referenceType === 'DriverExpense') {
        // paid_amount ku dar
        $stmt = $pdo->prepare("UPDATE driver_expenses SET paid_amount = paid_amount + ? WHERE expense_id = ?");
        $stmt->execute([$amount, $referenceId]);
        // Status auto-update: haddii la bixiyay dhammaantii Ã¢â€ â€™ Paid
        $sync = $pdo->prepare("UPDATE driver_expenses SET status = CASE WHEN paid_amount >= approved_amount AND approved_amount > 0 THEN 'Paid' WHEN status = 'Rejected' THEN 'Rejected' ELSE status END, paid_at = CASE WHEN paid_amount >= approved_amount AND approved_amount > 0 THEN NOW() ELSE paid_at END WHERE expense_id = ?");
        $sync->execute([$referenceId]);
    }
}

/**
 * admin_payment_method_default_account() - Default account-ka payment method-ka
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Payment method kasta wuxuu leeyahay default company account.
 * Tusaale: "Cash" Ã¢â€ â€™ "Cash Box Account", "EVC Plus" Ã¢â€ â€™ "EVC Account"
 * 
 * @param  PDO $pdo       Database connection
 * @param  int $methodId  Payment method ID
 * @return int|null       Account ID ama null
 */
function admin_payment_method_default_account(PDO $pdo, int $methodId): ?int {
    admin_ensure_mobile_money_standalone_schema($pdo);
    $stmt = $pdo->prepare("
        SELECT pm.default_account_id
        FROM payment_methods pm
        JOIN company_accounts ca ON ca.account_id = pm.default_account_id
        WHERE pm.payment_method_id = ? AND pm.status = 'Active' AND ca.status = 'Active'
        LIMIT 1
    ");
    $stmt->execute([$methodId]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function admin_active_payment_methods(PDO $pdo): array {
    admin_ensure_mobile_money_standalone_schema($pdo);
    return $pdo->query("
        SELECT pm.payment_method_id, pm.method_name, pm.default_account_id, COALESCE(ca.account_name, '-') AS account_name
        FROM payment_methods pm
        LEFT JOIN company_accounts ca ON ca.account_id = pm.default_account_id
        WHERE pm.status = 'Active'
          AND (pm.default_account_id IS NULL OR ca.status = 'Active')
        ORDER BY pm.method_name ASC
    ")->fetchAll();
}

function admin_ensure_mobile_money_standalone_schema(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }
    if ($pdo->inTransaction()) {
        return;
    }

    try {
        $pdo->exec("ALTER TABLE payment_methods MODIFY default_account_id BIGINT UNSIGNED NULL");
    } catch (Throwable $e) {}
    try {
        $pdo->exec("ALTER TABLE payments MODIFY company_account_id BIGINT UNSIGNED NULL");
    } catch (Throwable $e) {}

    $evcAccountId = null;

    try {
        $typeId = null;
        $stmt = $pdo->query("SELECT type_id FROM account_types WHERE LOWER(type_name) = 'evc-plus' LIMIT 1");
        $typeId = $stmt ? $stmt->fetchColumn() : null;
        if (!$typeId) {
            $stmt = $pdo->query("SELECT type_id FROM account_types WHERE LOWER(type_name) IN ('mobile money', 'mobile-money') LIMIT 1");
            $legacyTypeId = $stmt ? $stmt->fetchColumn() : null;
            if ($legacyTypeId) {
                $upd = $pdo->prepare("UPDATE account_types SET type_name = 'EVC-Plus', status = 'Active' WHERE type_id = ?");
                $upd->execute([(int)$legacyTypeId]);
                $typeId = $legacyTypeId;
            } else {
                $pdo->exec("INSERT INTO account_types (type_name, status) VALUES ('EVC-Plus', 'Active')");
            }
        } else {
            $pdo->exec("UPDATE account_types SET type_name = 'EVC-Plus', status = 'Active' WHERE LOWER(type_name) = 'evc-plus'");
        }
    } catch (Throwable $e) {}

    try {
        $stmt = $pdo->query("SELECT account_id FROM company_accounts WHERE LOWER(account_name) = 'evc-plus' OR LOWER(account_type) = 'evc-plus' ORDER BY account_id ASC LIMIT 1");
        $evcAccountId = $stmt ? $stmt->fetchColumn() : null;
        if (!$evcAccountId) {
            $stmt = $pdo->query("SELECT account_id FROM company_accounts WHERE LOWER(account_name) IN ('mobile money', 'mobile-money', 'mobile-money api') OR LOWER(account_type) IN ('mobile money', 'mobile-money') ORDER BY account_id ASC LIMIT 1");
            $legacyAccountId = $stmt ? $stmt->fetchColumn() : null;
            if ($legacyAccountId) {
                $upd = $pdo->prepare("UPDATE company_accounts SET account_name = 'EVC-Plus', account_type = 'EVC-Plus', status = 'Active' WHERE account_id = ?");
                $upd->execute([(int)$legacyAccountId]);
                $evcAccountId = $legacyAccountId;
            } else {
                $pdo->exec("INSERT INTO company_accounts (account_name, account_type, balance, status) VALUES ('EVC-Plus', 'EVC-Plus', 0, 'Active')");
                $evcAccountId = $pdo->lastInsertId();
            }
        } else {
            $upd = $pdo->prepare("UPDATE company_accounts SET account_name = 'EVC-Plus', account_type = 'EVC-Plus', status = 'Active' WHERE account_id = ?");
            $upd->execute([(int)$evcAccountId]);
        }
    } catch (Throwable $e) {}

    try {
        $stmt = $pdo->query("SELECT payment_method_id FROM payment_methods WHERE LOWER(method_name) = 'evc-plus' ORDER BY payment_method_id ASC LIMIT 1");
        $evcMethodId = $stmt ? $stmt->fetchColumn() : null;
        $stmt = $pdo->query("SELECT payment_method_id FROM payment_methods WHERE LOWER(method_name) = 'mobile-money' ORDER BY payment_method_id ASC LIMIT 1");
        $legacyMethodId = $stmt ? $stmt->fetchColumn() : null;

        if (!$evcMethodId && $legacyMethodId) {
            $upd = $pdo->prepare("UPDATE payment_methods SET method_name = 'EVC-Plus', default_account_id = ?, status = 'Active' WHERE payment_method_id = ?");
            $upd->execute([$evcAccountId ? (int)$evcAccountId : null, (int)$legacyMethodId]);
            $evcMethodId = $legacyMethodId;
        } elseif (!$evcMethodId) {
            $ins = $pdo->prepare("INSERT INTO payment_methods (method_name, default_account_id, status) VALUES ('EVC-Plus', ?, 'Active')");
            $ins->execute([$evcAccountId ? (int)$evcAccountId : null]);
            $evcMethodId = $pdo->lastInsertId();
        } else {
            $upd = $pdo->prepare("UPDATE payment_methods SET method_name = 'EVC-Plus', default_account_id = ?, status = 'Active' WHERE payment_method_id = ?");
            $upd->execute([$evcAccountId ? (int)$evcAccountId : null, (int)$evcMethodId]);
        }

        if ($legacyMethodId && $evcMethodId && (int)$legacyMethodId !== (int)$evcMethodId) {
            $pdo->prepare("UPDATE payments SET payment_method_id = ? WHERE payment_method_id = ?")->execute([(int)$evcMethodId, (int)$legacyMethodId]);
            try {
                $pdo->prepare("DELETE FROM payment_methods WHERE payment_method_id = ?")->execute([(int)$legacyMethodId]);
            } catch (Throwable $ignored) {
                $pdo->prepare("UPDATE payment_methods SET method_name = 'EVC-Plus Legacy', status = 'Inactive' WHERE payment_method_id = ?")->execute([(int)$legacyMethodId]);
            }
        }
    } catch (Throwable $e) {}

    $done = true;
}

function admin_payment_method_options(PDO $pdo, string $emptyLabel = 'Select method'): array {
    $options = ['' => $emptyLabel];
    foreach (admin_active_payment_methods($pdo) as $method) {
        $options[$method['payment_method_id']] = $method['method_name'];
    }
    return $options;
}

function admin_payment_method_defaults(PDO $pdo): array {
    $defaults = [];
    foreach (admin_active_payment_methods($pdo) as $method) {
        $defaults[(string)$method['payment_method_id']] = (string)($method['default_account_id'] ?? '');
    }
    return $defaults;
}

function admin_is_mobile_money_method(PDO $pdo, int $methodId): bool {
    if ($methodId <= 0) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT method_name FROM payment_methods WHERE payment_method_id = ? AND status = 'Active' LIMIT 1");
    $stmt->execute([$methodId]);
    $name = strtolower(trim((string)$stmt->fetchColumn()));
    return in_array($name, ['evc-plus', 'mobile-money'], true);
}

function admin_mobile_money_method_ids(PDO $pdo): array {
    admin_ensure_mobile_money_standalone_schema($pdo);
    $stmt = $pdo->query("SELECT payment_method_id FROM payment_methods WHERE LOWER(method_name) IN ('evc-plus', 'mobile-money') AND status = 'Active'");
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function admin_mobile_money_system_phone(): string {
    $config = require __DIR__ . '/../integrations/waafipay/config.php';
    return trim((string)($config['system_phone'] ?? ''));
}

function admin_charge_mobile_money_if_needed(
    PDO $pdo,
    int $methodId,
    string $direction,
    string $phone,
    string $referenceType,
    int $referenceId,
    ?int $customerId,
    ?int $waterSourceId,
    float $amount,
    ?int $employeeId,
    string $description
): ?array {
    if (!admin_is_mobile_money_method($pdo, $methodId)) {
        return null;
    }
    if (strtoupper($direction) === 'OUT' && trim($phone) === '') {
        $phone = admin_mobile_money_system_phone();
    }
    if (trim($phone) === '') {
        throw new RuntimeException(strtoupper($direction) === 'OUT'
            ? 'System EVC-Plus phone number is required. Set WAAFIPAY_SYSTEM_PHONE or enter it in the form.'
            : 'EVC-Plus phone number is required.');
    }

    $client = new WaafiPayClient();
    $reference = $referenceType . '-' . $referenceId . '-' . time();
    $result = null;
    try {
        $result = $client->purchase($phone, $amount, $reference, $reference, $description);
        $gatewayId = admin_save_mobile_money_gateway_transaction(
            $pdo,
            $referenceType,
            $referenceId,
            $customerId,
            $waterSourceId,
            $result['phone'],
            $amount,
            'Success',
            $result['transaction_id'] ?: $result['issuer_transaction_id'],
            $result['reference_id'],
            $result['message'],
            $result['payload'],
            $result['response'],
            $employeeId
        );
        $result['gateway_txn_id'] = $gatewayId;
        return $result;
    } catch (Throwable $e) {
        $phoneNumber = $phone;
        $requestPayload = is_array($result) ? ($result['payload'] ?? null) : null;
        $responsePayload = is_array($result) ? ($result['response'] ?? null) : null;
        try {
            $phoneNumber = WaafiPayClient::normalizePhone($phone);
        } catch (Throwable $ignored) {}
        admin_save_mobile_money_gateway_transaction(
            $pdo,
            $referenceType,
            $referenceId,
            $customerId,
            $waterSourceId,
            $phoneNumber,
            $amount,
            'Failed',
            null,
            $reference,
            $e->getMessage(),
            $requestPayload,
            $responsePayload,
            $employeeId
        );
        throw $e;
    }
}

function admin_mobile_money_phone_reference(PDO $pdo, int $methodId, string $phone, bool $required = false): ?string {
    if (!admin_is_mobile_money_method($pdo, $methodId)) {
        return null;
    }
    if (trim($phone) === '') {
        return null;
    }
    return WaafiPayClient::normalizePhone($phone);
}
function admin_save_mobile_money_gateway_transaction(
    PDO $pdo,
    string $referenceType,
    int $referenceId,
    ?int $customerId,
    ?int $waterSourceId,
    string $phone,
    float $amount,
    string $status,
    ?string $providerTransactionId,
    ?string $providerReference,
    ?string $message,
    ?array $requestPayload,
    ?array $responsePayload,
    ?int $employeeId
): int {
    if (!in_array($referenceType, ['CustomerOrder', 'SupplierPayable'], true)) {
        return 0;
    }
    $stmt = $pdo->prepare("
        INSERT INTO payment_gateway_transactions
            (reference_type, reference_id, customer_id, water_source_id, provider_name, phone_number, amount, gateway_status, provider_transaction_id, provider_reference, provider_message, request_payload, response_payload, recorded_by_employee_id, confirmed_at)
        VALUES
            (?, ?, ?, ?, 'WaafiPay', ?, ?, ?, ?, ?, ?, ?, ?, ?, IF(?='Success', NOW(), NULL))
    ");
    $stmt->execute([
        $referenceType,
        $referenceId,
        $customerId,
        $waterSourceId,
        $phone,
        $amount,
        $status,
        $providerTransactionId,
        $providerReference,
        $message,
        $requestPayload ? json_encode($requestPayload, JSON_UNESCAPED_SLASHES) : null,
        $responsePayload ? json_encode($responsePayload, JSON_UNESCAPED_SLASHES) : null,
        $employeeId,
        $status,
    ]);
    return (int)$pdo->lastInsertId();
}

function admin_link_gateway_payment(PDO $pdo, ?int $gatewayTxnId, int $paymentId): void {
    if (!$gatewayTxnId) {
        return;
    }
    $stmt = $pdo->prepare("UPDATE payment_gateway_transactions SET final_payment_id = ? WHERE gateway_txn_id = ?");
    $stmt->execute([$paymentId, $gatewayTxnId]);
}

/**
 * admin_ensure_water_source_stock_row() - Hubinta in stock row uu jiro
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Haddii water source-ku stock row uusan laheyn, mid cusub 
 * oo 0 ah ayaa loo abuuraa. ON DUPLICATE KEY wuu iska daayaa haddii jiro.
 * 
 * @param PDO $pdo           Database connection
 * @param int $waterSourceId  Water source ID
 */
function admin_ensure_water_source_stock_row(PDO $pdo, int $waterSourceId): void {
    $stmt = $pdo->prepare("INSERT INTO water_source_stock (water_source_id, stock_fuusto) VALUES (?, 0) ON DUPLICATE KEY UPDATE water_source_id = water_source_id");
    $stmt->execute([$waterSourceId]);
}

/**
 * admin_adjust_water_source_stock() - Isbedelka stock-ka water source
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Stock-ka kor u qaadista ama hoos u dhigista.
 * Haddii stock-ku negative noqdo Ã¢â€ â€™ RuntimeException
 * 
 * @param PDO $pdo           Database connection
 * @param int $waterSourceId  Water source ID
 * @param int $delta          +tiro (ku dar) ama -tiro (ka jar)
 * @throws RuntimeException  Haddii stock-ku negative noqdo
 */
function admin_adjust_water_source_stock(PDO $pdo, int $waterSourceId, int $delta): void {
    if ($delta === 0) {
        return; // Wax isbedel ah ma jiro
    }
    // Hubinta in row uu jiro
    admin_ensure_water_source_stock_row($pdo, $waterSourceId);
    // Stock update
    $stmt = $pdo->prepare("UPDATE water_source_stock SET stock_fuusto = stock_fuusto + ? WHERE water_source_id = ?");
    $stmt->execute([$delta, $waterSourceId]);
    // Hubinta in negative ahayn
    $check = $pdo->prepare("SELECT stock_fuusto FROM water_source_stock WHERE water_source_id = ?");
    $check->execute([$waterSourceId]);
    $onHand = (int)$check->fetchColumn();
    if ($onHand < 0) {
        throw new RuntimeException('Stock for this source cannot go negative.');
    }
}

/**
 * admin_water_source_stock_on_hand() - Tirada stock-ka hadda jira
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * @param  PDO $pdo           Database connection
 * @param  int $waterSourceId  Water source ID
 * @return int                 Stock-ka hadda jira (fuusto)
 */
function admin_water_source_stock_on_hand(PDO $pdo, int $waterSourceId): int {
    $stmt = $pdo->prepare("SELECT stock_fuusto FROM water_source_stock WHERE water_source_id = ?");
    $stmt->execute([$waterSourceId]);
    $v = $stmt->fetchColumn();
    return $v === false ? 0 : (int)$v;
}

/**
 * admin_ensure_global_tank_balance_row() - Hubinta in global tank balance row uu jiro
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Global Tank Balance waa hal row oo keliya (balance_id = 1).
 * Wuxuu tilmaamaa tirada guud ee fuusto-yada shirkadda.
 */
function admin_ensure_global_tank_balance_row(PDO $pdo): void {
    $stmt = $pdo->prepare("INSERT INTO global_tank_balance (balance_id, balance_fuusto) VALUES (1, 0) ON DUPLICATE KEY UPDATE balance_id = balance_id");
    $stmt->execute();
}

/**
 * admin_adjust_global_tank_balance() - Isbedelka Tank Balance guud
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA: Tank Balance waa tirada guud ee biyaha (fuusto) ee 
 * shirkaddu haysato. Marka biyo la iibsado (purchase), kor buu u baxayaa.
 * Marka biyo la gaadho macaamiisha (delivery), hoos buu u dhacayaa.
 * 
 * @param PDO $pdo    Database connection
 * @param int $delta  +tiro (purchase/soo gal) ama -tiro (delivery/bixis)
 * @throws RuntimeException  Haddii balance-ku negative noqdo
 */
function admin_adjust_global_tank_balance(PDO $pdo, int $delta): void {
    if ($delta === 0) {
        return;
    }
    admin_ensure_global_tank_balance_row($pdo);
    $stmt = $pdo->prepare("UPDATE global_tank_balance SET balance_fuusto = balance_fuusto + ? WHERE balance_id = 1");
    $stmt->execute([$delta]);
    // Hubinta in negative ahayn
    $check = $pdo->query("SELECT balance_fuusto FROM global_tank_balance WHERE balance_id = 1");
    $onHand = (int)$check->fetchColumn();
    if ($onHand < 0) {
        throw new RuntimeException('Global Tank Balance cannot go negative.');
    }
}

function admin_global_tank_balance_on_hand(PDO $pdo): int {
    admin_ensure_global_tank_balance_row($pdo);
    $stmt = $pdo->query("SELECT balance_fuusto FROM global_tank_balance WHERE balance_id = 1");
    $v = $stmt->fetchColumn();
    return $v === false ? 0 : (int)$v;
}

function admin_recalculate_global_tank_balance(PDO $pdo): int {
    admin_ensure_global_tank_balance_row($pdo);
    admin_ensure_operational_schema($pdo);

    $hasAdds = false;
    try {
        $colStmt = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'water_purchases' AND COLUMN_NAME = 'adds_to_inventory'");
        $hasAdds = ((int)$colStmt->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $hasAdds = false;
    }

    $purchaseWhere = $hasAdds ? "adds_to_inventory = 1 AND deleted_at IS NULL" : "deleted_at IS NULL";
    $yesQty = (int)$pdo->query("SELECT COALESCE(SUM(quantity_fuusto), 0) FROM water_purchases WHERE {$purchaseWhere}")->fetchColumn();
    $soldFromTank = (int)$pdo->query("
        SELECT COALESCE(SUM(fulfill_from_stock_fuusto), 0)
        FROM orders
        WHERE deleted_at IS NULL
          AND COALESCE(fulfill_from_stock_fuusto, 0) > 0
    ")->fetchColumn();
    $onHand = max(0, $yesQty - $soldFromTank);

    $stmt = $pdo->prepare("UPDATE global_tank_balance SET balance_fuusto = ? WHERE balance_id = 1");
    $stmt->execute([$onHand]);
    return $onHand;
}

/**
 * process_order_per_delivery_payouts() - Automatically process Driver & Admin commission payouts
 * Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬Ã¢â€â‚¬
 * SHAQADA:
 * Marka uu dalabku dhamaado (Completed), haddii Driver-ku ama Admin-ku uu ku diiwaangashan yahay
 * Salary Type 'Per Delivery':
 * 1. Waxaa la ogaanayaa Account-ka lacagta laga jarayo:
 *    - Haddii uu macaamiilku bixiyay lacagta: Waxaa laga jarayaa account-kii uu macaamiilku ku bixiyay.
 *    - Haddii uusan macaamiilku bixin lacagta: Waxaa laga jarayaa account-ka active-ka ah ee ugu lacagta badan (balance DESC).
 * 2. Waxaa la hubinayaa inaan horey loo siinin (payout double-spend protection).
 * 3. Waxaa loo qorayaa payment record OUT ah oo ah 'EmployeeSalary'.
 */
function process_order_per_delivery_payouts(PDO $pdo, int $orderId): void {
    // 1. Fetch order details
    $orderStmt = $pdo->prepare("
        SELECT o.order_no, o.assigned_driver_employee_id, o.reviewed_by_employee_id, o.driver_fee, o.order_status
        FROM orders o
        WHERE o.order_id = ?
    ");
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch();
    if (!$order || $order['order_status'] !== 'Completed') {
        return;
    }

    $driverId = $order['assigned_driver_employee_id'] ? (int)$order['assigned_driver_employee_id'] : null;
    $adminId = $order['reviewed_by_employee_id'] ? (int)$order['reviewed_by_employee_id'] : null;
    $driverFee = (float)$order['driver_fee'];

    if (!$driverId && !$adminId) {
        return;
    }

    // 2. Determine payment account and method
    $accountId = null;
    $methodId = null;

    // Check if customer made a payment for this order
    $custPaymentStmt = $pdo->prepare("
        SELECT company_account_id, payment_method_id 
        FROM payments 
        WHERE reference_type = 'CustomerOrder' 
        AND reference_id = ? 
        AND direction = 'IN' 
        LIMIT 1
    ");
    $custPaymentStmt->execute([$orderId]);
    $custPayment = $custPaymentStmt->fetch();

    if ($custPayment) {
        $accountId = (int)$custPayment['company_account_id'];
        $methodId = (int)$custPayment['payment_method_id'];
    } else {
        $defaultMethods = admin_active_payment_methods($pdo);
        $defaultMethod = $defaultMethods[0] ?? null;
        $methodId = $defaultMethod ? (int)$defaultMethod['payment_method_id'] : null;
        $accountId = $defaultMethod ? (int)$defaultMethod['default_account_id'] : null;
    }

    // If no account or method is found, we cannot proceed
    if (!$accountId || !$methodId) {
        return;
    }

    // 3. Process DRIVER payout
    if ($driverId) {
        // Check if driver is Per Delivery
        $drvStmt = $pdo->prepare("SELECT salary_type FROM employees WHERE employee_id = ?");
        $drvStmt->execute([$driverId]);
        if ($drvStmt->fetchColumn() === 'Per Delivery' && $driverFee > 0) {
            // Check if already paid for this order to prevent double payouts
            $chkStmt = $pdo->prepare("
                SELECT COUNT(*) 
                FROM payments 
                WHERE reference_type = 'EmployeeSalary' 
                AND reference_id = ? 
                AND employee_id = ? 
                AND direction = 'OUT'
            ");
            $chkStmt->execute([$orderId, $driverId]);
            if ((int)$chkStmt->fetchColumn() === 0) {
                // Record the OUT payment
                $ins = $pdo->prepare("
                    INSERT INTO payments (
                        reference_type, reference_id, employee_id, direction, 
                        payment_method_id, company_account_id, amount, notes
                    ) VALUES ('EmployeeSalary', ?, ?, 'OUT', ?, ?, ?, ?)
                ");
                $notes = "Driver delivery commission for Order #" . $order['order_no'];
                $ins->execute([$orderId, $driverId, $methodId, $accountId, $driverFee, $notes]);

                // Update account balance
                admin_update_company_account_balance($pdo, $accountId, 'OUT', $driverFee);
            }
        }
    }

    // 4. Process ADMIN payout
    if ($adminId) {
        // Check if admin is Per Delivery
        $admStmt = $pdo->prepare("SELECT salary_type, basic_salary FROM employees WHERE employee_id = ?");
        $admStmt->execute([$adminId]);
        $adm = $admStmt->fetch();
        if ($adm && $adm['salary_type'] === 'Per Delivery') {
            $adminFee = (float)$adm['basic_salary']; // Repurposed column for commission rate
            if ($adminFee > 0) {
                // Check if already paid for this order to prevent double payouts
                $chkStmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM payments 
                    WHERE reference_type = 'EmployeeSalary' 
                    AND reference_id = ? 
                    AND employee_id = ? 
                    AND direction = 'OUT'
                ");
                $chkStmt->execute([$orderId, $adminId]);
                if ((int)$chkStmt->fetchColumn() === 0) {
                    // Record the OUT payment
                    $ins = $pdo->prepare("
                        INSERT INTO payments (
                            reference_type, reference_id, employee_id, direction, 
                            payment_method_id, company_account_id, amount, notes
                        ) VALUES ('EmployeeSalary', ?, ?, 'OUT', ?, ?, ?, ?)
                    ");
                    $notes = "Admin delivery/review commission for Order #" . $order['order_no'];
                    $ins->execute([$orderId, $adminId, $methodId, $accountId, $adminFee, $notes]);

                    // Update account balance
                    admin_update_company_account_balance($pdo, $accountId, 'OUT', $adminFee);
                }
            }
        }
    }
}
