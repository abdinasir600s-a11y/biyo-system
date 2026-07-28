<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Water Purchases (admin/purchases.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa biyaha la iibsaday ceelasha (Well purchases).
 * Purchase kasta wuxuu ku daraa Global Tank Balance-ka.
 * 
 * SHAQADA:
 * 1. COLUMN CHECK: adds_to_inventory column jiraasey (backward compatible)
 * 2. UPDATE PURCHASE: Quantity/cost beddelka + optional supplier payment
 *    - Tank balance auto-adjust (old qty Ã¢â€ â€™ new qty)
 *    - Payable sync + payment recording
 * 3. DELETE PURCHASE: Purchase tirtiritaan + tank balance reversal
 * 4. CREATE PURCHASE: 
 *    - Source validation (Well keliya)
 *    - Auto payable creation (admin_sync_purchase_payable)
 *    - Optional pay-at-purchase (supplier lacag siinta)
 *    - Tank balance ku dar (admin_adjust_global_tank_balance)
 * 5. Supplier Payment Integration: Payment method + account auto-select
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

function purchase_parse_positive_integer($value, string $label): int {
    $raw = trim((string)$value);
    if (!preg_match('/^[1-9][0-9]*$/', $raw)) {
        throw new RuntimeException($label . ' must be a whole number of 1 or greater.');
    }
    return (int)$raw;
}

function purchase_parse_money($value, string $label, bool $allowZero = false): float {
    $raw = trim((string)$value);
    if (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $raw)) {
        throw new RuntimeException($label . ' must contain numbers and one decimal point only.');
    }
    $amount = round((float)$raw, 2);
    if ((!$allowZero && $amount <= 0) || ($allowZero && $amount < 0)) {
        throw new RuntimeException($label . ($allowZero ? ' cannot be negative.' : ' must be greater than zero.'));
    }
    return $amount;
}

$hasAddsToInventory = false;
try {
    $colStmt = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'water_purchases' AND COLUMN_NAME = 'adds_to_inventory'");
    $hasAddsToInventory = ((int)$colStmt->fetchColumn()) > 0;
} catch (Throwable $e) {
    $hasAddsToInventory = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_purchase']) && ctype_digit($_POST['purchase_id'] ?? '')) {
    try {
        $pdo->beginTransaction();
        $purchaseId = (int)$_POST['purchase_id'];
        $employeeId = admin_current_employee_id($pdo);
        if (!$employeeId) {
            throw new RuntimeException('Current admin is not linked to employee profile.');
        }

        $prevSelect = $hasAddsToInventory
            ? "SELECT quantity_fuusto, unit_cost, total_cost, paid_amount, water_source_id, adds_to_inventory FROM water_purchases WHERE purchase_id = ? FOR UPDATE"
            : "SELECT quantity_fuusto, unit_cost, total_cost, paid_amount, water_source_id, 0 AS adds_to_inventory FROM water_purchases WHERE purchase_id = ? FOR UPDATE";
        $prevStmt = $pdo->prepare($prevSelect);
        $prevStmt->execute([$purchaseId]);
        $prevRow = $prevStmt->fetch();
        if (!$prevRow) {
            throw new RuntimeException('Purchase not found.');
        }

        $sourceId = (int)($_POST['water_source_id'] ?? 0);
        $sourceCheck = $pdo->prepare("SELECT source_type FROM water_sources WHERE water_source_id = ? LIMIT 1");
        $sourceCheck->execute([$sourceId]);
        if ($sourceId <= 0 || $sourceCheck->fetchColumn() !== 'Well') {
            throw new RuntimeException('Please select a valid Well water source.');
        }
        $newQty = purchase_parse_positive_integer($_POST['quantity_fuusto'] ?? '', 'Quantity');
        $newUnitCost = purchase_parse_money($_POST['unit_cost'] ?? '', 'Unit Cost');
        $newTotal = round($newQty * $newUnitCost, 2);
        $oldPaid = round((float)$prevRow['paid_amount'], 2);
        $refundAmount = max(0, round($oldPaid - $newTotal, 2));
        $orderId = !isset($_POST['order_id']) || $_POST['order_id'] === '' ? null : (int)$_POST['order_id'];
        $stmt = $pdo->prepare("UPDATE water_purchases SET order_id=?, water_source_id=?, quantity_fuusto=?, unit_cost=?, notes=? WHERE purchase_id=?");
        $stmt->execute([
            $orderId,
            $sourceId,
            $newQty,
            $newUnitCost,
            $_POST['notes'] ?: null,
            $purchaseId
        ]);

        if ($refundAmount > 0) {
            $payableStmt = $pdo->prepare("SELECT supplier_payable_id FROM supplier_payables WHERE purchase_id = ? LIMIT 1 FOR UPDATE");
            $payableStmt->execute([$purchaseId]);
            $payableId = (int)($payableStmt->fetchColumn() ?: 0);
            if (!$payableId) {
                throw new RuntimeException('The supplier payable needed for this refund was not found.');
            }

            $paymentStmt = $pdo->prepare("
                SELECT payment_method_id, company_account_id, water_source_id, amount
                FROM payments
                WHERE reference_type = 'SupplierPayable'
                  AND reference_id = ?
                  AND direction = 'OUT'
                ORDER BY payment_id DESC
                FOR UPDATE
            ");
            $paymentStmt->execute([$payableId]);
            $remainingRefund = $refundAmount;
            $priorRefundStmt = $pdo->prepare("
                SELECT COALESCE(SUM(amount), 0)
                FROM payments
                WHERE reference_type = 'SupplierPayable'
                  AND reference_id = ?
                  AND direction = 'IN'
            ");
            $priorRefundStmt->execute([$payableId]);
            $priorRefundAllocated = (float)$priorRefundStmt->fetchColumn();
            foreach ($paymentStmt->fetchAll() as $originalPayment) {
                if ($remainingRefund <= 0) {
                    break;
                }
                $originalAmount = (float)$originalPayment['amount'];
                $alreadyReturnedHere = min($priorRefundAllocated, $originalAmount);
                $priorRefundAllocated = max(0, $priorRefundAllocated - $alreadyReturnedHere);
                $availableToReturn = max(0, $originalAmount - $alreadyReturnedHere);
                if ($availableToReturn <= 0) {
                    continue;
                }
                $returnNow = min($remainingRefund, $availableToReturn);
                $refundInsert = $pdo->prepare("
                    INSERT INTO payments
                        (reference_type, reference_id, customer_id, water_source_id, direction,
                         payment_method_id, company_account_id, amount, notes, recorded_by_employee_id)
                    VALUES ('SupplierPayable', ?, NULL, ?, 'IN', ?, ?, ?, ?, ?)
                ");
                $refundInsert->execute([
                    $payableId,
                    (int)($originalPayment['water_source_id'] ?: $_POST['water_source_id']),
                    (int)$originalPayment['payment_method_id'],
                    $originalPayment['company_account_id'] === null ? null : (int)$originalPayment['company_account_id'],
                    $returnNow,
                    'Automatic supplier refund after purchase total was reduced.',
                    $employeeId
                ]);
                if ($originalPayment['company_account_id'] !== null) {
                    admin_update_company_account_balance($pdo, (int)$originalPayment['company_account_id'], 'IN', $returnNow);
                }
                $remainingRefund = round($remainingRefund - $returnNow, 2);
            }
            if ($remainingRefund > 0) {
                throw new RuntimeException('Refund could not be matched completely to the original supplier payment account.');
            }
            $pdo->prepare("UPDATE water_purchases SET paid_amount = ? WHERE purchase_id = ?")
                ->execute([$newTotal, $purchaseId]);
        }
        $pdo->prepare("
            UPDATE water_purchases
            SET payment_status = CASE
                WHEN paid_amount <= 0 THEN 'Unpaid'
                WHEN balance_due <= 0 THEN 'Paid'
                ELSE 'Partially Paid'
            END
            WHERE purchase_id = ?
        ")->execute([$purchaseId]);
        admin_sync_purchase_payable($pdo, $purchaseId);

        $additionalPay = purchase_parse_money($_POST['purchase_additional_payment'] ?? '0', 'Amount Paying Now', true);
        $postedMethodId = (int)($_POST['purchase_payment_method_id'] ?? 0);
        if ($additionalPay > 0) {
            $methodId = $postedMethodId;
            $accountId = $_POST['purchase_company_account_id'] === '' || $_POST['purchase_company_account_id'] === null
                ? admin_payment_method_default_account($pdo, $methodId)
                : (int)$_POST['purchase_company_account_id'];
            if ($methodId <= 0) {
                throw new RuntimeException('Payment method is required when recording a supplier payment.');
            }
            $isMobileMoney = admin_is_mobile_money_method($pdo, $methodId);
            if ($isMobileMoney) {
                $accountId = null;
            }
            if (!$accountId && !$isMobileMoney) {
                throw new RuntimeException('Company account is required for this payment method.');
            }
            $balStmt = $pdo->prepare("SELECT balance_due, water_source_id FROM water_purchases WHERE purchase_id = ?");
            $balStmt->execute([$purchaseId]);
            $balRow = $balStmt->fetch();
            if (!$balRow) {
                throw new RuntimeException('Purchase not found.');
            }
            if ($additionalPay > (float)$balRow['balance_due']) {
                throw new RuntimeException('Payment cannot exceed purchase balance due.');
            }

            $payableStmt = $pdo->prepare("SELECT supplier_payable_id FROM supplier_payables WHERE purchase_id = ? LIMIT 1");
            $payableStmt->execute([$purchaseId]);
            $payableId = $payableStmt->fetchColumn();
            if (!$payableId) {
                throw new RuntimeException('No supplier payable linked to this purchase. Sync purchase first or pay from Payables page.');
            }
            $gatewayResult = null;
            $channelRef = null;
            if ($isMobileMoney) {
                $sourcePhone = trim((string)($_POST['purchase_payer_phone'] ?? ''));
                $gatewayResult = admin_charge_mobile_money_if_needed(
                    $pdo,
                    $methodId,
                    'OUT',
                    $sourcePhone,
                    'SupplierPayable',
                    (int)$payableId,
                    null,
                    (int)$balRow['water_source_id'],
                    $additionalPay,
                    $employeeId,
                    'Supplier purchase payment #' . $payableId
                );
                $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;
            }
            $payIns = $pdo->prepare("INSERT INTO payments (reference_type, reference_id, customer_id, water_source_id, direction, payment_method_id, company_account_id, amount, payment_channel_reference, notes, recorded_by_employee_id) VALUES ('SupplierPayable', ?, NULL, ?, 'OUT', ?, ?, ?, ?, ?, ?)");
            $payIns->execute([
                (int)$payableId,
                (int)$balRow['water_source_id'],
                $methodId,
                $accountId,
                $additionalPay,
                $channelRef,
                $_POST['purchase_payment_note'] ?: null,
                $employeeId
            ]);
            admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
            if (!$isMobileMoney) {
                admin_update_company_account_balance($pdo, $accountId, 'OUT', $additionalPay);
            }
            admin_apply_payment_side_effects($pdo, ['reference_type' => 'SupplierPayable', 'reference_id' => (int)$payableId, 'amount' => $additionalPay]);
            admin_sync_purchase_payable($pdo, $purchaseId);
        }

        if ((int)($prevRow['adds_to_inventory'] ?? 0) === 1) {
            $oldQty = (int)$prevRow['quantity_fuusto'];
            $oldSrc = (int)$prevRow['water_source_id'];
            $newQty = purchase_parse_positive_integer($_POST['quantity_fuusto'] ?? '', 'Quantity');
            $newSrc = (int)$_POST['water_source_id'];
            if ($oldSrc !== $newSrc) {
                admin_adjust_global_tank_balance($pdo, -$oldQty);
                admin_adjust_global_tank_balance($pdo, $newQty);
            } else {
                admin_adjust_global_tank_balance($pdo, $newQty - $oldQty);
            }
        }

        admin_log_audit($pdo, 'update_purchase', 'Purchase', $purchaseId, $prevRow, $_POST);
        $pdo->commit();
        admin_set_flash('success', 'Purchase updated.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/purchases');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $pdo->beginTransaction();
        $purchaseId = (int)$_GET['delete'];
        $prevSelect = $hasAddsToInventory
            ? "SELECT quantity_fuusto, water_source_id, adds_to_inventory FROM water_purchases WHERE purchase_id = ?"
            : "SELECT quantity_fuusto, water_source_id, 0 AS adds_to_inventory FROM water_purchases WHERE purchase_id = ?";
        $prevStmt = $pdo->prepare($prevSelect);
        $prevStmt->execute([$purchaseId]);
        $prevRow = $prevStmt->fetch();
        if ($prevRow && (int)($prevRow['adds_to_inventory'] ?? 0) === 1) {
            admin_adjust_global_tank_balance($pdo, -(int)$prevRow['quantity_fuusto']);
        }
        admin_soft_delete($pdo, 'water_purchases', 'purchase_id', $purchaseId, 'Purchase');
        $pdo->commit();
        admin_set_flash('success', 'Purchase archived.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/purchases');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_purchase'])) {
    try {
        $pdo->beginTransaction();
        $srcCheck = $pdo->prepare("SELECT source_type FROM water_sources WHERE water_source_id = ? LIMIT 1");
        $srcCheck->execute([(int)$_POST['water_source_id']]);
        if ($srcCheck->fetchColumn() !== 'Well') {
            throw new RuntimeException('Purchase source must be Well.');
        }

        $employeeId = admin_current_employee_id($pdo);
        if (!$employeeId) {
            throw new RuntimeException('Current admin is not linked to employee profile.');
        }

        $qty = purchase_parse_positive_integer($_POST['quantity_fuusto'] ?? '', 'Quantity');
        $unit = purchase_parse_money($_POST['unit_cost'] ?? '', 'Unit Cost');
        $total = $unit * $qty;
        $payNow = purchase_parse_money($_POST['paid_amount'] ?? '0', 'Amount Paying Now', true);
        if ($payNow > $total) {
            throw new RuntimeException('Amount Paying Now cannot exceed Total Cost: ' . number_format($total, 2) . '.');
        }

        if ($hasAddsToInventory) {
            $stmt = $pdo->prepare("INSERT INTO water_purchases (purchase_no,order_id,water_source_id,quantity_fuusto,unit_cost,paid_amount,payment_status,created_by_employee_id,notes,adds_to_inventory) VALUES (?,?,?,?,?,?,?,?,?,1)");
            $stmt->execute([
                'PUR-' . date('YmdHis'),
                null,
                (int)$_POST['water_source_id'],
                $qty,
                $unit,
                0,
                'Unpaid',
                $employeeId,
                $_POST['notes'] ?: null
            ]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO water_purchases (purchase_no,order_id,water_source_id,quantity_fuusto,unit_cost,paid_amount,payment_status,created_by_employee_id,notes) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                'PUR-' . date('YmdHis'),
                null,
                (int)$_POST['water_source_id'],
                $qty,
                $unit,
                0,
                'Unpaid',
                $employeeId,
                $_POST['notes'] ?: null
            ]);
        }
        $purchaseId = (int)$pdo->lastInsertId();
        admin_sync_purchase_payable($pdo, $purchaseId);

        $postedMethodId = (int)($_POST['purchase_payment_method_id'] ?? 0);
        if ($payNow > 0) {
            $methodId = $postedMethodId;
            $accountId = $_POST['purchase_company_account_id'] === '' || $_POST['purchase_company_account_id'] === null
                ? admin_payment_method_default_account($pdo, $methodId)
                : (int)$_POST['purchase_company_account_id'];
            if ($methodId <= 0) {
                throw new RuntimeException('Payment method is required when paying supplier at purchase time.');
            }
            $isMobileMoney = admin_is_mobile_money_method($pdo, $methodId);
            if ($isMobileMoney) {
                $accountId = null;
            }
            if (!$accountId && !$isMobileMoney) {
                throw new RuntimeException('Company account is required for this payment method.');
            }
            $payableStmt = $pdo->prepare("SELECT supplier_payable_id FROM supplier_payables WHERE purchase_id = ? LIMIT 1");
            $payableStmt->execute([$purchaseId]);
            $payableId = $payableStmt->fetchColumn();
            if (!$payableId) {
                throw new RuntimeException('Supplier payable was not created. Check purchase totals.');
            }

            $wsId = (int)$_POST['water_source_id'];
            $gatewayResult = null;
            $channelRef = null;
            if ($isMobileMoney) {
                $sourcePhone = trim((string)($_POST['purchase_payer_phone'] ?? ''));
                $gatewayResult = admin_charge_mobile_money_if_needed(
                    $pdo,
                    $methodId,
                    'OUT',
                    $sourcePhone,
                    'SupplierPayable',
                    (int)$payableId,
                    null,
                    $wsId,
                    $payNow,
                    $employeeId,
                    'Supplier purchase payment #' . $payableId
                );
                $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;
            }
            $payIns = $pdo->prepare("INSERT INTO payments (reference_type, reference_id, customer_id, water_source_id, direction, payment_method_id, company_account_id, amount, payment_channel_reference, notes, recorded_by_employee_id) VALUES ('SupplierPayable', ?, NULL, ?, 'OUT', ?, ?, ?, ?, ?, ?)");
            $payIns->execute([
                (int)$payableId,
                $wsId,
                $methodId,
                $accountId,
                $payNow,
                $channelRef,
                $_POST['purchase_payment_note'] ?: null,
                $employeeId
            ]);
            admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
            if (!$isMobileMoney) {
                admin_update_company_account_balance($pdo, $accountId, 'OUT', $payNow);
            }
            admin_apply_payment_side_effects($pdo, ['reference_type' => 'SupplierPayable', 'reference_id' => (int)$payableId, 'amount' => $payNow]);
            admin_sync_purchase_payable($pdo, $purchaseId);
        }

        admin_adjust_global_tank_balance($pdo, $qty);

        admin_log_audit($pdo, 'create_purchase', 'Purchase', $purchaseId, null, ['purchase_id' => $purchaseId, 'water_source_id' => (int)$_POST['water_source_id'], 'quantity_fuusto' => $qty, 'unit_cost' => $unit]);
        $pdo->commit();
        admin_set_flash('success', 'Purchase created.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/purchases');
    exit();
}

$orders = $pdo->query("SELECT order_id, order_no FROM orders WHERE order_type='Well' ORDER BY order_id DESC")->fetchAll();
$sources = $pdo->query("SELECT water_source_id, source_name, contact_phone FROM water_sources WHERE source_type='Well' ORDER BY source_name")->fetchAll();
$orderOptions = ['' => 'Select order']; foreach ($orders as $x) { $orderOptions[$x['order_id']] = $x['order_no']; }
$sourceOptions = ['' => 'Select source']; foreach ($sources as $x) { $sourceOptions[$x['water_source_id']] = $x['source_name']; }
$sourcePhoneMap = []; foreach ($sources as $x) { $sourcePhoneMap[(string)$x['water_source_id']] = (string)($x['contact_phone'] ?? ''); }

$payMethods = admin_active_payment_methods($pdo);
$payAccounts = $pdo->query("SELECT account_id, account_name FROM company_accounts WHERE status='Active' ORDER BY account_name")->fetchAll();
$purchaseMethodOptions = ['' => 'Select method (if paying now)'];
foreach ($payMethods as $m) {
    $purchaseMethodOptions[$m['payment_method_id']] = $m['method_name'];
}
$purchaseMethodDefaults = [];
foreach ($payMethods as $m) {
    $purchaseMethodDefaults[(string)$m['payment_method_id']] = (string)($m['default_account_id'] ?? '');
}
$purchaseAccountNameMap = [];
foreach ($payAccounts as $a) {
    $purchaseAccountNameMap[(string)$a['account_id']] = $a['account_name'];
}
$search = trim((string)($_GET['search'] ?? ''));
$filter = trim((string)($_GET['filter'] ?? ''));
$purchaseWhere = [
    "deleted_at IS NULL",
    "NOT EXISTS (
        SELECT 1
        FROM orders mixed_order
        WHERE mixed_order.order_id = water_purchases.order_id
          AND COALESCE(mixed_order.fulfill_from_stock_fuusto, 0) > 0
          AND COALESCE(mixed_order.purchase_quantity_fuusto, 0) > 0
    )"
];
$purchaseParams = [];
$orderWhere = ["deleted_at IS NULL", "COALESCE(fulfill_from_stock_fuusto, 0) > 0"];
$orderParams = [];
if ($search !== '') {
    $purchaseWhere[] = "purchase_no LIKE ?";
    $purchaseParams[] = '%' . $search . '%';
    $orderWhere[] = "order_no LIKE ?";
    $orderParams[] = '%' . $search . '%';
}
if (in_array($filter, ['Unpaid', 'Partially Paid', 'Paid'], true)) {
    $purchaseWhere[] = "payment_status = ?";
    $purchaseParams[] = $filter;
    $orderWhere[] = "1 = 0";
}
if ($hasAddsToInventory && $filter === 'stock_in') {
    $purchaseWhere[] = "adds_to_inventory = 1";
    $orderWhere[] = "1 = 0";
}
if ($hasAddsToInventory && $filter === 'direct_sold') {
    $purchaseWhere[] = "adds_to_inventory = 0 AND EXISTS (SELECT 1 FROM orders fo WHERE fo.order_id = water_purchases.order_id AND COALESCE(fo.fulfill_from_stock_fuusto, 0) = 0 AND COALESCE(fo.purchase_quantity_fuusto, 0) > 0)";
    $orderWhere[] = "1 = 0";
}
if ($filter === 'sold_from_tank') {
    $purchaseWhere[] = "1 = 0";
    $orderWhere[] = "COALESCE(purchase_quantity_fuusto, 0) = 0";
}
if ($filter === 'mixed') {
    $purchaseWhere[] = "1 = 0";
    $orderWhere[] = "COALESCE(purchase_quantity_fuusto, 0) > 0";
}
$purchaseSqlWhere = 'WHERE ' . implode(' AND ', $purchaseWhere);
$orderSqlWhere = 'WHERE ' . implode(' AND ', $orderWhere);
$movementParams = array_merge($purchaseParams, $orderParams);
$countSql = "
    SELECT COUNT(*) FROM (
        SELECT purchase_id AS record_id FROM water_purchases {$purchaseSqlWhere}
        UNION ALL
        SELECT order_id AS record_id FROM orders {$orderSqlWhere}
    ) inventory_movements
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($movementParams);
$movementCount = (int)$countStmt->fetchColumn();
$pagination = ui_paginate($movementCount, 20);
$addsSelect = $hasAddsToInventory ? "adds_to_inventory" : "0 AS adds_to_inventory";
$addsValueExpression = $hasAddsToInventory ? "adds_to_inventory" : "0";
$rowsSelect = "
    SELECT *
    FROM (
        SELECT
            CASE
                WHEN {$addsValueExpression} = 1 THEN 'stock_in'
                ELSE 'direct_sold'
            END AS source_type,
            purchase_id AS record_id,
            purchase_no AS movement_no,
            (
                SELECT COUNT(*)
                FROM water_purchases wp2
                WHERE wp2.purchase_id <= water_purchases.purchase_id
                  AND wp2.deleted_at IS NULL
                  AND NOT EXISTS (
                      SELECT 1
                      FROM orders mixed_order2
                      WHERE mixed_order2.order_id = wp2.order_id
                        AND COALESCE(mixed_order2.fulfill_from_stock_fuusto, 0) > 0
                        AND COALESCE(mixed_order2.purchase_quantity_fuusto, 0) > 0
                  )
            ) AS purchase_seq,
            quantity_fuusto AS quantity,
            unit_cost,
            payment_status AS status,
            {$addsSelect},
            NULL AS order_id,
            purchase_id AS sort_id,
            purchase_date AS sort_date
        FROM water_purchases
        {$purchaseSqlWhere}
        UNION ALL
        SELECT
            CASE WHEN COALESCE(purchase_quantity_fuusto, 0) > 0 THEN 'mixed' ELSE 'sold_from_tank' END AS source_type,
            order_id AS record_id,
            order_no AS movement_no,
            NULL AS purchase_seq,
            CASE
                WHEN COALESCE(purchase_quantity_fuusto, 0) > 0 THEN requested_quantity_fuusto
                ELSE fulfill_from_stock_fuusto
            END AS quantity,
            customer_unit_price AS unit_cost,
            order_status AS status,
            0 AS adds_to_inventory,
            order_id,
            order_id AS sort_id,
            COALESCE(completed_at, updated_at, created_at) AS sort_date
        FROM orders
        {$orderSqlWhere}
    ) inventory_movements
    ORDER BY sort_date DESC, sort_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
";
$rowsStmt = $pdo->prepare($rowsSelect);
$rowsStmt->execute($movementParams);
$rows = $rowsStmt->fetchAll();
$paidCount = (int)$pdo->query("SELECT COUNT(*) FROM water_purchases WHERE payment_status='Paid' AND deleted_at IS NULL")->fetchColumn();
$partialCount = (int)$pdo->query("SELECT COUNT(*) FROM water_purchases WHERE payment_status='Partially Paid' AND deleted_at IS NULL")->fetchColumn();
$unpaidCount = (int)$pdo->query("SELECT COUNT(*) FROM water_purchases WHERE payment_status='Unpaid' AND deleted_at IS NULL")->fetchColumn();
$tankStockPurchasedQty = $hasAddsToInventory
    ? (int)$pdo->query("SELECT COALESCE(SUM(quantity_fuusto), 0) FROM water_purchases WHERE adds_to_inventory = 1 AND deleted_at IS NULL")->fetchColumn()
    : (int)$pdo->query("SELECT COALESCE(SUM(quantity_fuusto), 0) FROM water_purchases WHERE deleted_at IS NULL")->fetchColumn();
$soldFromTankQty = (int)$pdo->query("
    SELECT COALESCE(SUM(fulfill_from_stock_fuusto), 0)
    FROM orders
    WHERE deleted_at IS NULL
      AND COALESCE(fulfill_from_stock_fuusto, 0) > 0
      AND COALESCE(purchase_quantity_fuusto, 0) = 0
")->fetchColumn();
$stockOnHand = admin_recalculate_global_tank_balance($pdo);
$passThroughSoldQty = $hasAddsToInventory
    ? (int)$pdo->query("SELECT COALESCE(SUM(wp.quantity_fuusto), 0) FROM water_purchases wp JOIN orders o ON o.order_id = wp.order_id WHERE wp.adds_to_inventory = 0 AND wp.deleted_at IS NULL AND COALESCE(o.fulfill_from_stock_fuusto, 0) = 0 AND COALESCE(o.purchase_quantity_fuusto, 0) > 0")->fetchColumn()
    : 0;
$mixedQty = (int)$pdo->query("SELECT COALESCE(SUM(requested_quantity_fuusto), 0) FROM orders WHERE deleted_at IS NULL AND COALESCE(fulfill_from_stock_fuusto, 0) > 0 AND COALESCE(purchase_quantity_fuusto, 0) > 0")->fetchColumn();
$soldQty = $passThroughSoldQty + $soldFromTankQty;
$lowStockThreshold = max(0, (int)admin_setting($pdo, 'low_tank_threshold', '100'));
$stockIsLow = $stockOnHand <= $lowStockThreshold;

$viewPurchase = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM water_purchases WHERE purchase_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewPurchase = $s->fetch();
}
$editPurchase = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("
        SELECT wp.*,
            (
                SELECT COUNT(*)
                FROM water_purchases wp2
                WHERE wp2.purchase_id <= wp.purchase_id
                  AND wp2.deleted_at IS NULL
                  AND NOT EXISTS (
                      SELECT 1
                      FROM orders mixed_order
                      WHERE mixed_order.order_id = wp2.order_id
                        AND COALESCE(mixed_order.fulfill_from_stock_fuusto, 0) > 0
                        AND COALESCE(mixed_order.purchase_quantity_fuusto, 0) > 0
                  )
            ) AS display_purchase_seq
        FROM water_purchases wp
        WHERE wp.purchase_id=?
    ");
    $s->execute([(int)$_GET['edit']]);
    $editPurchase = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-shopping-cart', 'value' => $movementCount, 'label' => 'Movements', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $paidCount, 'label' => 'Paid', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-time-quarter-to', 'value' => $partialCount, 'label' => 'Partial', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $unpaidCount, 'label' => 'Unpaid', 'color' => 'c4'],
    ['icon' => 'fi fi-rr-arrow-trend-up', 'value' => $tankStockPurchasedQty, 'display_value' => '+' . number_format($tankStockPurchasedQty), 'label' => 'Stock In', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-box-open', 'value' => $stockOnHand, 'display_value' => number_format($stockOnHand), 'label' => 'Stock On Hand', 'color' => $stockIsLow ? 'c4' : 'c1'],
    ['icon' => 'fi fi-rr-arrow-circle-down', 'value' => $soldFromTankQty, 'display_value' => '-' . number_format($soldFromTankQty), 'label' => 'Sold From Tank', 'color' => 'c5'],
    ['icon' => 'fi fi-rr-truck-loading', 'value' => $passThroughSoldQty, 'display_value' => '-' . number_format($passThroughSoldQty), 'label' => 'Direct Sold', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-shuffle', 'value' => $mixedQty, 'display_value' => number_format($mixedQty), 'label' => 'Mixed', 'color' => 'c5'],
]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="purchaseModal">New Purchase</button></div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_input('search','Search','text',$search,'purchase or order no',false); ?>
<?php echo ui_select('filter','Filter',[''=>'All','Unpaid'=>'Unpaid','Partially Paid'=>'Partially Paid','Paid'=>'Paid','stock_in'=>'Stock In','sold_from_tank'=>'Sold From Tank','direct_sold'=>'Direct Sold','mixed'=>'Mixed'],$filter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form></section>
<?php if ($viewPurchase): ?>
<section class="card"><h3>Purchase Details</h3><table><tbody>
<tr><th>No</th><td><?php echo htmlspecialchars($viewPurchase['purchase_no']); ?></td><th>Payment Status</th><td><?php echo ui_status_badge((string)$viewPurchase['payment_status']); ?></td></tr>
<tr><th>Quantity</th><td><?php echo (int)$viewPurchase['quantity_fuusto']; ?></td><th>Unit Cost</th><td><?php echo htmlspecialchars((string)$viewPurchase['unit_cost']); ?></td></tr>
<tr><th>Total Cost</th><td><?php echo htmlspecialchars((string)$viewPurchase['total_cost']); ?></td><th>Paid / Balance</th><td><?php echo htmlspecialchars((string)$viewPurchase['paid_amount']); ?> / <?php echo htmlspecialchars((string)$viewPurchase['balance_due']); ?></td></tr>
<tr><th>Tank Balance receipt</th><td colspan="3"><?php echo !empty($viewPurchase['adds_to_inventory']) ? 'Yes Ã¢â‚¬â€ increases Tank Balance at this ceel' : 'No Ã¢â‚¬â€ order/supplier passthrough'; ?></td></tr>
</tbody></table></section>
<?php endif; ?>
<?php if ($editPurchase): ?>
<section class="card"><h3>Edit Purchase</h3><form id="editPurchaseForm" class="ui-form" method="POST">
<input type="hidden" name="purchase_id" value="<?php echo (int)$editPurchase['purchase_id']; ?>">
<input type="hidden" id="purchasePaymentMethodDefaults" value="<?php echo htmlspecialchars(json_encode($purchaseMethodDefaults)); ?>">
<input type="hidden" id="purchasePaymentAccountNames" value="<?php echo htmlspecialchars(json_encode($purchaseAccountNameMap)); ?>">
<input type="hidden" class="js-evc-plus-phone-map" data-ref-name="water_source_id" value="<?php echo htmlspecialchars(json_encode($sourcePhoneMap)); ?>">
<?php
    $editOrderId = (string)($editPurchase['order_id'] ?? '');
    $editPurchaseDisplayNo = 'PUR-' . (int)($editPurchase['display_purchase_seq'] ?? $editPurchase['purchase_id']);
    $editPurchaseLinkLabel = $editOrderId !== ''
        ? $editPurchaseDisplayNo . ' — Linked to ' . (string)($orderOptions[$editOrderId] ?? ('Order #' . $editOrderId))
        : (!empty($editPurchase['adds_to_inventory'])
            ? $editPurchaseDisplayNo . ' — Standalone Stock In'
            : $editPurchaseDisplayNo . ' — Standalone Purchase');
?>
<input type="hidden" name="order_id" value="<?php echo htmlspecialchars($editOrderId); ?>">
<div class="ui-field">
    <label for="purchase_link_display">Purchase Link</label>
    <input class="ui-input" type="text" id="purchase_link_display" value="<?php echo htmlspecialchars($editPurchaseLinkLabel); ?>" readonly>
</div>
<?php echo ui_select('water_source_id','Water Source',$sourceOptions,(string)$editPurchase['water_source_id']); ?>
<?php echo ui_input('quantity_fuusto','Quantity (Fuusto)','text',(string)$editPurchase['quantity_fuusto'],'',true,'js-whole-quantity',['inputmode'=>'numeric','pattern'=>'[1-9][0-9]*']); ?>
<div class="ui-field">
    <label for="unit_cost_edit">Unit Cost</label>
    <input class="ui-input js-money-positive" type="text" inputmode="decimal" id="unit_cost_edit" name="unit_cost" value="<?php echo htmlspecialchars((string)$editPurchase['unit_cost']); ?>" required>
</div>
<div class="ui-field">
    <label>Total Cost (DB)</label>
    <input class="ui-input" type="text" id="purchase_edit_total_preview" value="<?php echo htmlspecialchars((string)$editPurchase['total_cost']); ?>" readonly>
</div>
<div class="ui-field">
    <label>Paid So Far (DB)</label>
    <input class="ui-input" type="text" id="purchase_edit_paid_db" value="<?php echo htmlspecialchars((string)$editPurchase['paid_amount']); ?>" readonly>
</div>
<div class="ui-field">
    <label>Balance Due (DB)</label>
    <input class="ui-input" type="text" id="purchase_edit_balance_preview" value="<?php echo htmlspecialchars((string)$editPurchase['balance_due']); ?>" readonly>
</div>
<?php echo ui_input('notes','Purchase Notes','text',$editPurchase['notes'] ?? '','optional',false); ?>
<hr class="purchase-section-divider ui-full">
<h4 class="purchase-payment-heading ui-full">Supplier payment</h4>
<?php echo ui_input('purchase_additional_payment','Amount Paying Now','text','0','0 if none',false,'js-money-zero',['inputmode'=>'decimal']); ?>
<?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-purchase-payment-method-wrap" style="display:none;"', ui_select('purchase_payment_method_id','Payment Method',$purchaseMethodOptions,'',false)); ?>
<input type="hidden" id="purchase_company_account_id_edit" name="purchase_company_account_id" value="">
<?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-evc-plus-phone-wrap" style="display:none;"', ui_input('purchase_payer_phone', 'EVC-Plus Phone', 'text', '', 'Enter EVC-Plus mobile number', false, '', ['inputmode' => 'tel', 'autocomplete' => 'tel', 'data-evc-plus-phone' => '1', 'data-evc-plus-optional' => '1'])); ?>
<?php echo ui_input('purchase_payment_note','Payment Notes','text','','Enter payment notes',false); ?>
<div class="ui-full"><?php echo ui_button('Update Purchase','update_purchase'); ?></div>
</form></section>
<?php endif; ?>
<div id="purchaseModal" class="modal-backdrop"><div class="modal-card">
  <div class="modal-head"><h3>New Purchase</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
  <form class="ui-form" method="POST">
    <input type="hidden" id="purchasePaymentMethodDefaultsModal" value="<?php echo htmlspecialchars(json_encode($purchaseMethodDefaults)); ?>">
    <input type="hidden" id="purchasePaymentAccountNamesModal" value="<?php echo htmlspecialchars(json_encode($purchaseAccountNameMap)); ?>">
    <input type="hidden" class="js-evc-plus-phone-map" data-ref-name="water_source_id" value="<?php echo htmlspecialchars(json_encode($sourcePhoneMap)); ?>">
    <?php echo ui_select('water_source_id','Water Source',$sourceOptions); ?>
    <?php echo ui_input('quantity_fuusto','Quantity (Fuusto)','text','','Whole number, 1 or greater',true,'js-whole-quantity',['inputmode'=>'numeric','pattern'=>'[1-9][0-9]*']); ?>
    <div class="ui-field">
        <label for="unit_cost">Unit Cost</label>
        <input class="ui-input js-money-positive" type="text" inputmode="decimal" id="unit_cost" name="unit_cost" value="" placeholder="Greater than 0" required>
    </div>
    <div class="ui-field">
        <label for="purchase_total_preview">Total Cost (auto)</label>
        <input class="ui-input" type="text" id="purchase_total_preview" value="0.00" readonly>
    </div>
    <div class="ui-field">
        <label for="purchase_balance_preview">Balance after payment (preview)</label>
        <input class="ui-input" type="text" id="purchase_balance_preview" value="0.00" readonly>
    </div>
    <?php echo ui_input('notes','Purchase Notes','text','','optional',false); ?>
    <hr class="purchase-section-divider ui-full">
    <h4 class="purchase-payment-heading ui-full">Supplier payment</h4>
    <?php echo ui_input('paid_amount','Amount Paying Now','text','0','0 = unpaid',false,'js-money-zero',['inputmode'=>'decimal','title'=>'Enter 0 for unpaid, or an amount up to Total Cost.']); ?>
    <?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-purchase-payment-method-wrap" style="display:none;"', ui_select('purchase_payment_method_id','Payment Method',$purchaseMethodOptions,'',false)); ?>
    <input type="hidden" id="purchase_company_account_id_modal" name="purchase_company_account_id" value="">
    <?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-evc-plus-phone-wrap" style="display:none;"', ui_input('purchase_payer_phone', 'EVC-Plus Phone', 'text', '', 'Enter EVC-Plus mobile number', false, '', ['inputmode' => 'tel', 'autocomplete' => 'tel', 'data-evc-plus-phone' => '1', 'data-evc-plus-optional' => '1'])); ?>
    <?php echo ui_input('purchase_payment_note','Payment Notes','text','','Enter payment notes',false); ?>
    <div class="ui-full"><?php echo ui_button('Save Purchase','create_purchase'); ?></div>
  </form>
</div></div>
<section class="card"><h3>Inventory Movements</h3>
<table><thead><tr><th>No</th><th>Qty</th><th>Movement</th><th>Unit Cost</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<?php
    $qty = (int)$r['quantity'];
    $sourceType = (string)$r['source_type'];
    if ($sourceType === 'sold_from_tank' || $sourceType === 'mixed') {
        $movementHtml = '<span class="movement-chip movement-tank-sold">Sold From Tank -' . $qty . '</span>';
        if ($sourceType === 'mixed') {
            $movementHtml = '<span class="movement-chip movement-mixed">Mixed ' . $qty . '</span>';
        }
        $unitCost = (float)$r['unit_cost'] > 0 ? number_format((float)$r['unit_cost'], 2) : '&mdash;';
        $actionsHtml = ui_action_icons('', '', '/biyo-system/admin/order_detail.php?order_id=' . (int)$r['order_id']);
    } else {
        if ($sourceType === 'stock_in') {
            $movementHtml = '<span class="movement-chip movement-stock-in">Stock In +' . $qty . '</span>';
        } else {
            $movementHtml = '<span class="movement-chip movement-direct-sold">Direct Sold -' . $qty . '</span>';
        }
        $unitCost = htmlspecialchars((string)$r['unit_cost']);
        $actionsHtml = ui_action_icons(
            '',
            '/biyo-system/admin/purchases?edit=' . (int)$r['record_id'],
            '/biyo-system/admin/purchases?view=' . (int)$r['record_id']
        );
    }
?>
<td><?php echo $r['purchase_seq'] !== null ? 'PUR-' . (int)$r['purchase_seq'] : htmlspecialchars($r['movement_no']); ?></td><td><?php echo $qty; ?></td><td><?php echo $movementHtml; ?></td><td><?php echo $unitCost; ?></td><td><?php echo ui_status_badge((string)$r['status']); ?></td>
                <td>
                    <?php echo $actionsHtml; ?>
                </td>
</tr><?php endforeach; ?></tbody>
</table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Purchases';
$activePage = 'purchases';
require __DIR__ . '/../includes/admin_layout.php';
?>




