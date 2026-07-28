<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Ledger (admin/customer_ledger.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa faah faahin buuxda oo ku saabsan macmiil gaar ah:
 * - Order Balances: Kharashka, lacagta la bixiyay, deynta
 * - Credit Source: Dhammaan lacag bixinnadii macmiilkan
 * - Debt Payment Modal: Diiwaangelinta lacag bixin cusub
 * 
 * DEBT PAYMENT LOGIC (FIFO):
 * Marka macmiilku lacag bixiyo, waxay u qaybsantaa order-yada
 * sida First-In-First-Out (FIFO) - order-ka ugu horeeyay oo deyn
 * leh ayuu marka hore ka bixiyaa, ka dibna kan ku xiga, iwm.
 * 
 * SHAQADA:
 * 1. Customer lookup + validation (customer_id)
 * 2. Order balances query (billed, paid, debt)
 * 3. Payment history query
 * 4. Debt Payment recording with FIFO distribution
 * 5. Company account balance update
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

// â”€â”€ CUSTOMER ID VALIDATION â”€â”€
if (!ctype_digit($_GET['customer_id'] ?? '')) {
    header('Location: /biyo-system/admin/customer_debts');
    exit();
}
$customerId = (int)$_GET['customer_id'];

$customerStmt = $pdo->prepare("SELECT customer_id, customer_code, full_name, phone, status FROM customers WHERE customer_id = ? LIMIT 1");
$customerStmt->execute([$customerId]);
$customer = $customerStmt->fetch();
if (!$customer) {
    admin_set_flash('error', 'Customer not found.');
    header('Location: /biyo-system/admin/customer_debts');
    exit();
}

$orderStmt = $pdo->prepare("
    SELECT order_id, order_no, order_type, order_status, order_date, customer_total_charge, paid_amount, balance_due
    FROM orders
    WHERE customer_id = ?
    ORDER BY order_id DESC
");
$orderStmt->execute([$customerId]);
$orders = $orderStmt->fetchAll();

$paymentStmt = $pdo->prepare("
    SELECT p.payment_id, p.payment_date, p.reference_id AS order_id, p.amount, p.notes, pm.method_name, p.reference_type
    FROM payments p
    JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
    WHERE p.direction = 'IN'
      AND p.customer_id = ?
      AND p.deleted_at IS NULL
    ORDER BY p.payment_date DESC, p.payment_id DESC
");
$paymentStmt->execute([$customerId]);
$payments = $paymentStmt->fetchAll();

$summaryStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(customer_total_charge), 0) AS billed_total,
        COALESCE(SUM(paid_amount), 0) AS paid_total,
        COALESCE(SUM(balance_due), 0) AS debt_total,
        COUNT(*) AS order_count
    FROM orders
    WHERE customer_id = ? AND order_status NOT IN ('Cancelled','Rejected')
");
$summaryStmt->execute([$customerId]);
$summary = $summaryStmt->fetch() ?: ['billed_total' => 0, 'paid_total' => 0, 'debt_total' => 0, 'order_count' => 0];

// Handle Modal Submissions (Payment or Request)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // 1. Handle Debt Payment
    if ($action === 'record_payment') {
        try {
            $pdo->beginTransaction();
            $payAmount = (float)$_POST['amount'];
            $methodId = (int)$_POST['payment_method_id'];
            $accountId = admin_payment_method_default_account($pdo, $methodId);
            $notes = $_POST['notes'] ?? '';
            $payerPhone = trim((string)($_POST['payer_phone'] ?? ''));
            if ($payerPhone === '') {
                $payerPhone = trim((string)($customer['phone'] ?? ''));
            }
            
            $isMobileMoney = admin_is_mobile_money_method($pdo, $methodId);
            if ($isMobileMoney) {
                $accountId = null;
            }
            if (!$accountId && !$isMobileMoney) throw new Exception("No default account linked to this payment method.");
            if ($payAmount <= 0) throw new Exception("Invalid payment amount.");
            if ($payAmount > (float)$summary['debt_total'] + 0.01) throw new Exception("Payment exceeds total debt.");
            
            $gatewayResult = admin_charge_mobile_money_if_needed(
                $pdo,
                $methodId,
                'IN',
                $payerPhone,
                'DebtPayment',
                $customerId,
                $customerId,
                null,
                $payAmount,
                admin_current_employee_id($pdo),
                'Customer debt payment #' . $customerId
            );
            $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;

            $payStmt = $pdo->prepare("INSERT INTO payments (customer_id, amount, payment_method_id, company_account_id, payment_date, reference_type, payment_channel_reference, notes) VALUES (?, ?, ?, ?, NOW(), 'DebtPayment', ?, ?)");
            $payStmt->execute([$customerId, $payAmount, $methodId, $accountId, $channelRef, $notes]);
            admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
            
            $remaining = $payAmount;
            $orderQuery = $pdo->prepare("SELECT order_id, balance_due, paid_amount FROM orders WHERE customer_id = ? AND balance_due > 0 AND order_status NOT IN ('Cancelled','Rejected') ORDER BY order_id ASC");
            $orderQuery->execute([$customerId]);
            while ($remaining > 0 && $orderRow = $orderQuery->fetch()) {
                $orderId = $orderRow['order_id'];
                $balance = (float)$orderRow['balance_due'];
                $currentPaid = (float)$orderRow['paid_amount'];
                $toApply = min($remaining, $balance);
                $pdo->prepare("UPDATE orders SET paid_amount = paid_amount + ?, balance_due = GREATEST(0, balance_due - ?) WHERE order_id = ?")->execute([$toApply, $toApply, $orderId]);
                $pdo->prepare("UPDATE orders SET payment_status = CASE WHEN balance_due <= 0 THEN 'Paid' WHEN paid_amount > 0 THEN 'Partially Paid' ELSE 'Unpaid' END WHERE order_id = ?")->execute([$orderId]);
                $remaining -= $toApply;
            }
            
            if (!$isMobileMoney) {
                admin_update_company_account_balance($pdo, $accountId, 'IN', $payAmount);
            }
            $pdo->commit();
            admin_set_flash('success', 'Debt payment of $' . number_format($payAmount, 2) . ' recorded successfully.');
            header("Location: customer_ledger.php?customer_id=" . $customerId);
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            admin_set_flash('error', 'Error: ' . $e->getMessage());
        }
    }
    
    // 2. Handle Payment Request
    if ($action === 'send_payment_request') {
        try {
            $employeeId = admin_current_employee_id($pdo);
            $oldestOrder = $pdo->prepare("SELECT order_id FROM orders WHERE customer_id = ? AND balance_due > 0 AND order_status NOT IN ('Cancelled','Rejected') ORDER BY order_id ASC LIMIT 1");
            $oldestOrder->execute([$customerId]);
            $order = $oldestOrder->fetch();
            if (!$order) throw new Exception("No outstanding debt found.");
            
            $orderId = (int)$order['order_id'];
            // Check for ANY existing request for this order (regardless of status)
            $check = $pdo->prepare("SELECT request_id, status FROM order_payment_requests WHERE order_id = ?");
            $check->execute([$orderId]);
            $existing = $check->fetch();
            
            if ($existing) {
                // If it exists but is not Pending, reset it to Pending
                if ($existing['status'] !== 'Pending') {
                    $upd = $pdo->prepare("UPDATE order_payment_requests SET status = 'Pending', requested_amount = ?, requested_at = NOW(), requested_by_employee_id = ? WHERE request_id = ?");
                    $upd->execute([(float)$summary['debt_total'], $employeeId, (int)$existing['request_id']]);
                    admin_set_flash('success', 'Existing payment request reactivated and sent to customer app.');
                } else {
                    admin_set_flash('info', 'A payment request is already pending for this customer.');
                }
            } else {
                // Create new one if none exists
                $pdo->prepare("INSERT INTO order_payment_requests (order_id, customer_id, requested_amount, status, requested_by_employee_id, requested_at) VALUES (?, ?, ?, 'Pending', ?, NOW())")
                    ->execute([$orderId, $customerId, (float)$summary['debt_total'], $employeeId]);
                admin_set_flash('success', 'Payment request sent to customer app.');
            }
            admin_upsert_customer_notification(
                $pdo,
                $customerId,
                $orderId,
                'Payment requested',
                'Admin requested payment of $' . number_format((float)$summary['debt_total'], 2) . '. Open My Orders to review and pay the request.'
            );
            header("Location: customer_ledger.php?customer_id=" . $customerId);
            exit();
        } catch (Exception $e) {
            admin_set_flash('error', 'Error: ' . $e->getMessage());
        }
    }
}

// Refresh summary after potential post
$summaryStmt->execute([$customerId]);
$summary = $summaryStmt->fetch();


ob_start();
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
    <h2 style="margin:0;">Customer Ledger: <?php echo htmlspecialchars($customer['full_name']); ?></h2>
    <button class="ui-btn" type="button" data-open-modal="paymentModal">Record Payment</button>
</div>
<?php
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-file-invoice', 'value' => (float)$summary['billed_total'], 'display_value' => number_format((float)$summary['billed_total'], 2), 'label' => 'Total Billed', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-credit-card', 'value' => (float)$summary['paid_total'], 'display_value' => number_format((float)$summary['paid_total'], 2), 'label' => 'Total Paid on Orders', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-wallet', 'value' => (float)$summary['debt_total'], 'display_value' => number_format((float)$summary['debt_total'], 2), 'label' => 'Total Debt', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-shopping-cart', 'value' => (int)($summary['order_count'] ?? 0), 'label' => 'Customer Orders', 'color' => 'c4'],
]);
?>

<!-- Debt Payment Modal (Customer Paying Admin) -->
<div id="paymentModal" class="modal-backdrop">
    <div class="modal-card customer-debt-payment-modal">
        <div class="modal-head">
            <h3>Customer Debt Payment</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        
        <form class="ui-form customer-debt-payment-form" method="POST" action="">
            <div class="ui-full debt-payment-summary">
                <div>
                    <span>Customer</span>
                    <strong><?php echo htmlspecialchars($customer['full_name']); ?></strong>
                </div>
                <div>
                    <span>Outstanding Debt</span>
                    <strong class="debt-amount"><?php echo number_format((float)$summary['debt_total'], 2); ?></strong>
                </div>
                <div>
                    <span>Allocation</span>
                    <strong>Oldest unpaid orders first</strong>
                </div>
            </div>
            <!-- Payment Fields -->
            <div id="paymentFields" class="ui-full customer-debt-payment-fields">
                <div class="ui-form customer-debt-payment-grid">
                    <div class="ui-field">
                        <label>Customer Payment Action</label>
                        <select class="ui-input" id="modalActionSelect" name="action" required>
                            <option value="record_payment">Collect now</option>
                            <option value="send_payment_request">Send payment request</option>
                        </select>
                    </div>
                    <div class="ui-field collect-only">
                        <label for="paid_amount">Amount Paying</label>
                        <input class="ui-input" type="number" id="paid_amount" name="amount" step="0.01" min="0.01" max="<?php echo (float)$summary['debt_total']; ?>" value="<?php echo htmlspecialchars(number_format((float)$summary['debt_total'], 2, '.', '')); ?>" placeholder="0.00">
                    </div>
                    <div class="ui-field collect-only">
                        <label for="payment_method_id">Payment Method</label>
                        <select class="ui-input" name="payment_method_id">
                            <?php
                            $methods = admin_active_payment_methods($pdo);
                            foreach ($methods as $m) {
                                echo '<option value="'.$m['payment_method_id'].'">'.htmlspecialchars($m['method_name']).'</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <?php echo str_replace('<div class="ui-field"', '<div class="ui-field collect-only js-evc-plus-phone-wrap" style="display:none;"', ui_input('payer_phone', 'EVC-Plus Phone', 'text', (string)($customer['phone'] ?? ''), 'e.g. 061xxxxxxx', false, '', ['data-evc-plus-phone' => '1', 'data-default-phone' => (string)($customer['phone'] ?? '')])); ?>
                    <?php echo str_replace('<div class="ui-field"', '<div class="ui-field collect-only"', ui_input('notes', 'Notes / Description', 'text', '', 'optional payment note', false)); ?>
                </div>
            </div>

            <div class="ui-full submit-area">
                <?php echo ui_button('Record Payment', 'submit', '', ['id' => 'submitBtn']); ?>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const openBtn = document.querySelector('[data-open-modal="paymentModal"]');
    const paymentModal = document.getElementById('paymentModal');
    const closeBtns = paymentModal.querySelectorAll('[data-close-modal]');
    
    const modalActionSelect = document.getElementById('modalActionSelect');
    const paymentFields = document.getElementById('paymentFields');
    const collectOnlyFields = paymentFields ? paymentFields.querySelectorAll('.collect-only') : [];
    const submitBtn = document.getElementById('submitBtn');
    const paidAmountInput = document.getElementById('paid_amount');
    const methodSelect = paymentModal ? paymentModal.querySelector("select[name='payment_method_id']") : null;
    const isMobileMoney = () => (methodSelect?.selectedOptions[0]?.textContent || '').trim().toLowerCase() === 'evc-plus';

    if (openBtn && paymentModal) {
        openBtn.addEventListener('click', () => paymentModal.classList.add('show'));
        closeBtns.forEach(btn => {
            btn.addEventListener('click', () => paymentModal.classList.remove('show'));
        });
        window.addEventListener('click', (e) => {
            if (e.target === paymentModal) paymentModal.classList.remove('show');
        });
    }

    if (modalActionSelect) {
        modalActionSelect.addEventListener('change', function() {
            if (this.value === 'send_payment_request') {
                collectOnlyFields.forEach(field => field.style.display = 'none');
                submitBtn.textContent = 'Send Payment Request';
                paidAmountInput.required = false;
            } else {
                collectOnlyFields.forEach(field => {
                    field.style.display = field.classList.contains('js-evc-plus-phone-wrap') && !isMobileMoney() ? 'none' : '';
                });
                submitBtn.textContent = 'Record Payment';
                paidAmountInput.required = true;
            }
        });
    }
});
</script>

<section class="card customer-ledger-info-card">
    <h3>Customer Ledger</h3>
    <table>
        <tbody>
            <tr><th>Customer</th><td><?php echo htmlspecialchars($customer['full_name']); ?></td><th>Code</th><td><?php echo htmlspecialchars($customer['customer_code']); ?></td></tr>
            <tr><th>Phone</th><td><?php echo htmlspecialchars($customer['phone'] ?? '-'); ?></td><th>Status</th><td><?php echo ui_status_badge((string)$customer['status']); ?></td></tr>
        </tbody>
    </table>
</section>

<section class="card customer-ledger-orders-card">
    <h3>Order Balances</h3>
    <table>
        <thead><tr><th>Order No</th><th>Type</th><th>Status</th><th>Total</th><th>Paid</th><th>Debt</th><th>Date</th></tr></thead>
        <tbody>
            <?php foreach ($orders as $order): ?>
                <tr>
                    <td><?php echo htmlspecialchars($order['order_no']); ?></td>
                    <td><?php echo htmlspecialchars($order['order_type']); ?></td>
                    <td><?php echo ui_status_badge((string)$order['order_status']); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$order['customer_total_charge'], 2)); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$order['paid_amount'], 2)); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$order['balance_due'], 2)); ?></td>
                    <td><?php echo htmlspecialchars($order['order_date']); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?>
                <tr><td colspan="7">No orders found for this customer.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card customer-ledger-credit-card">
    <h3>Credit Source (Payments)</h3>
    <table>
        <thead><tr><th>Payment ID</th><th>Order ID</th><th>Method</th><th>Amount</th><th>Date</th><th>Note</th></tr></thead>
        <tbody>
            <?php foreach ($payments as $payment): ?>
                <tr>
                    <td><?php echo (int)$payment['payment_id']; ?></td>
                    <td>
                        <?php 
                        if ($payment['reference_type'] === 'DebtPayment') {
                            echo '<span style="color: var(--success); font-weight:bold;">General Debt Pay</span>';
                        } else {
                            echo (int)$payment['order_id']; 
                        }
                        ?>
                    </td>
                    <td><?php echo htmlspecialchars($payment['method_name']); ?></td>
                    <td><?php echo htmlspecialchars(number_format((float)$payment['amount'], 2)); ?></td>
                    <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
                    <td><?php echo htmlspecialchars($payment['notes'] ?? '-'); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$payments): ?>
                <tr><td colspan="6">No customer payments found yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<!-- Removed Back to Customer Debt button -->
<?php
$content = ob_get_clean();
$pageTitle = 'Customer Ledger';
$activePage = 'customer_debt';
require __DIR__ . '/../includes/admin_layout.php';
?>

