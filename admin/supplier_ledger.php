<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Supplier Ledger (admin/supplier_ledger.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa faahfaahin buuxa ee supplier/source gaar ah.
 * Wuxuu leeyahay labo table: Purchase Payables + Payment History.
 * 
 * SHAQADA:
 * 1. Summary: Total billed, paid, outstanding debt, source location
 * 2. Record Debt Payment: FIFO distribution across payables
 *    - Payable oldest â†’ newest ayuu lacagta u qaybiyaa
 *    - Company account balance OUT update
 * 3. Purchase Payables Table: Per-purchase debt breakdown
 * 4. Payment History Table: All payments made to this supplier
 * 5. Source Info: Name, contact, phone, status
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
if (!ctype_digit($_GET['source_id'] ?? '')) {
    header('Location: /biyo-system/admin/supplier_debts');
    exit();
}
$sourceId = (int)$_GET['source_id'];

$sourceStmt = $pdo->prepare("SELECT * FROM water_sources WHERE water_source_id = ? LIMIT 1");
$sourceStmt->execute([$sourceId]);
$source = $sourceStmt->fetch();
if (!$source) {
    admin_set_flash('error', 'Supplier source not found.');
    header('Location: /biyo-system/admin/supplier_debts');
    exit();
}

// Summary Data
$summaryStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(original_amount), 0) AS billed_total,
        COALESCE(SUM(paid_amount), 0) AS paid_total,
        COALESCE(SUM(remaining_amount), 0) AS debt_total
    FROM supplier_payables
    WHERE water_source_id = ?
");
$summaryStmt->execute([$sourceId]);
$summary = $summaryStmt->fetch();

// Handle Payment Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'record_payable_payment') {
    try {
        $pdo->beginTransaction();
        
        $payAmount = (float)$_POST['amount'];
        $methodId = (int)$_POST['payment_method_id'];
        $accountId = !empty($_POST['company_account_id']) ? (int)$_POST['company_account_id'] : admin_payment_method_default_account($pdo, $methodId);
        $notes = $_POST['notes'] ?? '';
        
        $isMobileMoney = admin_is_mobile_money_method($pdo, $methodId);
        if ($isMobileMoney) {
            $accountId = null;
        }
        if (!$accountId && !$isMobileMoney) throw new Exception("No account selected or linked to this payment method.");
        if ($payAmount <= 0) throw new Exception("Invalid payment amount.");
        if ($payAmount > (float)$summary['debt_total'] + 0.01) throw new Exception("Payment exceeds total debt owed.");
        
        $employeeId = admin_current_employee_id($pdo);
        $gatewayResult = null;
        $channelRef = null;
        if ($isMobileMoney) {
            $payerPhone = trim((string)($_POST['payer_phone'] ?? ''));
            if ($payerPhone === '') {
                throw new RuntimeException('Please enter the supplier mobile money phone number.');
            }
            $gatewayResult = admin_charge_mobile_money_if_needed(
                $pdo,
                $methodId,
                'OUT',
                $payerPhone,
                'SupplierPayable',
                $sourceId,
                null,
                $sourceId,
                $payAmount,
                $employeeId,
                'Supplier debt payment for ' . (string)$source['source_name']
            );
            $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;
        }
        
        // 1. Record the general debt payment
        $payStmt = $pdo->prepare("INSERT INTO payments (water_source_id, amount, payment_method_id, company_account_id, payment_date, reference_type, direction, payment_channel_reference, notes, recorded_by_employee_id) VALUES (?, ?, ?, ?, NOW(), 'SupplierDebtPay', 'OUT', ?, ?, ?)");
        $payStmt->execute([$sourceId, $payAmount, $methodId, $accountId, $channelRef, $notes, $employeeId]);
        admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
        
        // 2. Distribute payment to payables (FIFO)
        $remaining = $payAmount;
        $payableQuery = $pdo->prepare("SELECT supplier_payable_id, remaining_amount, paid_amount FROM supplier_payables WHERE water_source_id = ? AND remaining_amount > 0 ORDER BY supplier_payable_id ASC");
        $payableQuery->execute([$sourceId]);
        
        while ($remaining > 0 && $row = $payableQuery->fetch()) {
            $pid = $row['supplier_payable_id'];
            $rem = (float)$row['remaining_amount'];
            $paid = (float)$row['paid_amount'];
            
            $toApply = min($remaining, $rem);
            $newPaid = $paid + $toApply;
            $newRem = $rem - $toApply;
            $newStatus = $newRem <= 0 ? 'Cleared' : 'Active';
            
            $upd = $pdo->prepare("UPDATE supplier_payables SET paid_amount = ?, remaining_amount = ?, payable_status = ? WHERE supplier_payable_id = ?");
            $upd->execute([$newPaid, $newRem, $newStatus, $pid]);
            
            $remaining -= $toApply;
        }
        
        // 3. Update Account Balance (OUT)
        if (!$isMobileMoney) {
            admin_update_company_account_balance($pdo, $accountId, 'OUT', $payAmount);
        }
        
        $pdo->commit();
        admin_set_flash('success', 'Debt payment of $' . number_format($payAmount, 2) . ' to ' . $source['source_name'] . ' recorded.');
        header("Location: supplier_ledger.php?source_id=" . $sourceId);
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        admin_set_flash('error', 'Error: ' . $e->getMessage());
    }
}

// Fetch Records
$payablesStmt = $pdo->prepare("
    SELECT sp.*, wp.purchase_no 
    FROM supplier_payables sp
    JOIN water_purchases wp ON wp.purchase_id = sp.purchase_id
    WHERE sp.water_source_id = ?
    ORDER BY sp.supplier_payable_id DESC
");
$payablesStmt->execute([$sourceId]);
$payables = $payablesStmt->fetchAll();

$paymentsStmt = $pdo->prepare("
    SELECT p.*, pm.method_name, ca.account_name
    FROM payments p
    JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
    LEFT JOIN company_accounts ca ON ca.account_id = p.company_account_id
    WHERE p.water_source_id = ? AND p.reference_type IN ('SupplierPayable', 'SupplierDebtPay')
    ORDER BY p.payment_date DESC, p.payment_id DESC
");
$paymentsStmt->execute([$sourceId]);
$payments = $paymentsStmt->fetchAll();

ob_start();
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
    <h2 style="margin:0;">Supplier Ledger: <?php echo htmlspecialchars($source['source_name']); ?></h2>
    <button class="ui-btn" type="button" data-open-modal="paymentModal">Record Debt Payment</button>
</div>

<?php
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-shopping-cart', 'value' => number_format((float)$summary['billed_total'], 2), 'label' => 'Total Purchases', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-credit-card', 'value' => number_format((float)$summary['paid_total'], 2), 'label' => 'Total Paid', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-money-bill-wave', 'value' => number_format((float)$summary['debt_total'], 2), 'label' => 'Outstanding Debt', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-map-marker', 'value' => htmlspecialchars($source['location'] ?? 'N/A'), 'label' => 'Source Location', 'color' => 'c4'],
]);
?>

<!-- Supplier Debt Payment Modal -->
<div id="paymentModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Record Supplier Debt Payment</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        
        <form class="ui-form" method="POST">
            <input type="hidden" name="action" value="record_payable_payment">
            
            <div class="ui-field">
                <label>Current Total Debt</label>
                <input class="ui-input" type="text" value="<?php echo number_format((float)$summary['debt_total'], 2); ?>" readonly style="background:var(--panel-2); font-weight:bold; color:var(--primary);">
            </div>
            
            <?php echo ui_input('amount', 'Amount Paying Now', 'number', '0.00', 'Enter amount to pay', true, '', ['step' => '0.01', 'min' => '0.01', 'max' => (float)$summary['debt_total']]); ?>
            
            <div class="ui-field">
                <label for="payment_method_id">Payment Method</label>
                <select class="ui-input" name="payment_method_id" required>
                    <?php
                    $methods = admin_active_payment_methods($pdo);
                    foreach ($methods as $m) {
                        echo '<option value="'.$m['payment_method_id'].'">'.htmlspecialchars($m['method_name']).'</option>';
                    }
                    ?>
                </select>
            </div>

            <input type="hidden" name="company_account_id" value="">
            <?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-evc-plus-phone-wrap" style="display:none;"', ui_input('payer_phone', 'EVC-Plus Phone', 'text', '', 'Enter EVC-Plus phone number', false, '', ['data-evc-plus-phone' => '1', 'autocomplete' => 'off'])); ?>
            
            <?php echo ui_input('notes', 'Notes / Description', 'text', '', 'e.g. Payment for water purchases debt', false, 'ui-full'); ?>
            
            <div class="ui-full"><?php echo ui_button('Pay Supplier', 'submit_payment'); ?></div>
        </form>
    </div>
</div>

<section class="card supplier-ledger-card">
    <h3>Source Information</h3>
    <div class="info-grid" style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; padding: 1rem;">
        <div class="info-item">
            <span class="muted" style="display:block; font-size:0.85rem; margin-bottom:0.25rem; color: #7f8c8d;">Source Name</span>
            <strong style="font-size:1rem; color: var(--text);"><?php echo htmlspecialchars($source['source_name']); ?></strong>
        </div>
        <div class="info-item">
            <span class="muted" style="display:block; font-size:0.85rem; margin-bottom:0.25rem; color: #7f8c8d;">Owner</span>
            <strong style="font-size:1rem; color: var(--text);"><?php echo htmlspecialchars($source['owner_name'] ?: '-'); ?></strong>
        </div>
        <div class="info-item">
            <span class="muted" style="display:block; font-size:0.85rem; margin-bottom:0.25rem; color: #7f8c8d;">Phone</span>
            <strong style="font-size:1rem; color: var(--text);"><?php echo htmlspecialchars($source['contact_phone'] ?? '-'); ?></strong>
        </div>
        <div class="info-item">
            <span class="muted" style="display:block; font-size:0.85rem; margin-bottom:0.25rem; color: #7f8c8d;">Status</span>
            <div style="margin-top: 0.2rem;"><?php echo ui_status_badge((string)$source['status']); ?></div>
        </div>
    </div>
</section>

<section class="card supplier-ledger-card">
    <h3>Purchase Payables</h3>
    <table>
        <thead><tr><th>Purchase No</th><th>Original</th><th>Paid</th><th>Debt</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
            <?php foreach ($payables as $p): ?>
                <tr>
                    <td><?php echo htmlspecialchars($p['purchase_no']); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$p['original_amount'], 2)); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$p['paid_amount'], 2)); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$p['remaining_amount'], 2)); ?></td>
                    <td><?php echo ui_status_badge((string)$p['payable_status']); ?></td>
                    <td><?php echo htmlspecialchars($p['created_date']); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$payables): ?>
                <tr><td colspan="6">No payables found for this supplier.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card supplier-ledger-card">
    <h3>Payment History (To Supplier)</h3>
    <table>
        <thead><tr><th>ID</th><th>Purchase No</th><th>Method</th><th>Amount</th><th>Date</th><th>Note</th></tr></thead>
        <tbody>
            <?php foreach ($payments as $pay): ?>
                <tr>
                    <td><?php echo (int)$pay['payment_id']; ?></td>
                    <td>
                        <?php 
                        if ($pay['reference_type'] === 'SupplierDebtPay') {
                            echo '<span style="color:#e67e22; font-weight:bold;">Supplier Debt Pay</span>';
                        } else {
                            $stmt = $pdo->prepare("SELECT wp.purchase_no FROM water_purchases wp JOIN supplier_payables sp ON sp.purchase_id = wp.purchase_id WHERE sp.supplier_payable_id = ?");
                            $stmt->execute([$pay['reference_id']]);
                            echo htmlspecialchars($stmt->fetchColumn() ?: '-');
                        }
                        ?>
                    </td>
                    <td><?php echo htmlspecialchars($pay['method_name']); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$pay['amount'], 2)); ?></td>
                    <td><?php echo htmlspecialchars($pay['payment_date']); ?></td>
                    <td><?php echo htmlspecialchars($pay['notes'] ?? '-'); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$payments): ?>
                <tr><td colspan="6">No payments recorded to this supplier yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>


<?php
$content = ob_get_clean();
$pageTitle = 'Supplier Ledger';
$activePage = 'payables';
require __DIR__ . '/../includes/admin_layout.php';
?>



