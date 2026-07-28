<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Debts & Statement (customer/debts.php)
 * ============================================================================
 * 
 * Boggan wuxuu macmiilka u muujiyaa:
 * 1. Total Debt: Wadarta lacagta lagu leeyahay dhammaan orders-ka.
 * 2. Unpaid Orders: Liiska dalabyada aan weli lacagtooda la bixin.
 * 3. Recent Payments: Lacagihii u dambeeyay ee uu bixiyay.
 * 
 * ACCESS: Customer keliya.
 * ============================================================================
 */
require_once __DIR__ . '/../includes/customer_bootstrap.php';
$customer = customer_profile($pdo);
if (!$customer) {
    session_destroy();
    header('Location: /biyo-system/login');
    exit();
}
$customerId = (int)$customer['customer_id'];

// 1. Get unpaid orders
$unpaidStmt = $pdo->prepare("
    SELECT order_id, order_no, order_type, order_status, customer_total_charge, paid_amount, balance_due, created_at
    FROM orders
    WHERE customer_id = ? AND balance_due > 0
    ORDER BY order_id DESC
");
$unpaidStmt->execute([$customerId]);
$unpaidOrders = $unpaidStmt->fetchAll();

// 2. Get total debt
$totalDebt = 0;
foreach ($unpaidOrders as $o) {
    $totalDebt += (float)$o['balance_due'];
}

// 3. Get recent payments
$paymentsStmt = $pdo->prepare("
    SELECT p.amount, p.payment_date, p.notes, p.direction, m.method_name, o.order_no
    FROM payments p
    LEFT JOIN payment_methods m ON m.payment_method_id = p.payment_method_id
    LEFT JOIN orders o ON o.order_id = p.reference_id AND p.reference_type = 'CustomerOrder'
    WHERE p.customer_id = ?
    ORDER BY p.payment_id DESC
    LIMIT 15
");
$paymentsStmt->execute([$customerId]);
$payments = $paymentsStmt->fetchAll();

ob_start();
?>
<div class="debt-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; background: var(--panel); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--border);">
    <div>
        <h2 style="margin:0; font-size: 1.1em; color: var(--text-muted);">Total Unpaid Balance</h2>
        <div style="font-size: 2.5em; font-weight: 800; color: var(--danger);">$<?php echo number_format($totalDebt, 2); ?></div>
    </div>
    <div style="text-align: right;">
        <span class="status-badge <?php echo $totalDebt > 0 ? 'danger' : 'success'; ?>" style="font-size: 1em; padding: 0.5rem 1rem;">
            <?php echo $totalDebt > 0 ? 'Has Outstanding Debt' : 'Clear Account'; ?>
        </span>
    </div>
</div>

<section class="card customer-debt-card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
        <h3>Unpaid Orders (Daymaha Taagan)</h3>
        <span class="muted"><?php echo count($unpaidOrders); ?> orders with balance</span>
    </div>
    <table>
        <thead>
            <tr>
                <th>Order No</th>
                <th>Type</th>
                <th>Status</th>
                <th>Total Charge</th>
                <th>Paid</th>
                <th>Balance Due</th>
                <th>Date</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($unpaidOrders as $row): ?>
                <?php 
                    // Check if there is a pending request for this order to show the pay button
                    $payReqStmt = $pdo->prepare("SELECT status FROM order_payment_requests WHERE order_id = ? AND status = 'Pending'");
                    $payReqStmt->execute([$row['order_id']]);
                    $hasPendingRequest = (bool)$payReqStmt->fetch();
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($row['order_no']); ?></strong></td>
                    <td><?php echo htmlspecialchars($row['order_type'] === 'Well' ? 'Ceel' : $row['order_type']); ?></td>
                    <td><?php echo ui_status_badge((string)$row['order_status']); ?></td>
                    <td>$<?php echo number_format((float)$row['customer_total_charge'], 2); ?></td>
                    <td style="color: var(--success);">$<?php echo number_format((float)$row['paid_amount'], 2); ?></td>
                    <td style="color: var(--danger); font-weight: bold;">$<?php echo number_format((float)$row['balance_due'], 2); ?></td>
                    <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                    <td>
                        <?php if ($hasPendingRequest): ?>
                            <a class="ui-btn" href="/biyo-system/customer/orders?pay=<?php echo (int)$row['order_id']; ?>" style="padding: 0.4rem 0.8rem; font-size: 0.85em; text-decoration: none;">Pay Now</a>
                        <?php else: ?>
                            <span class="muted" style="font-size: 0.8em;">No Request</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$unpaidOrders): ?>
                <tr><td colspan="7" style="text-align:center; padding: 2rem;" class="muted">Hambalyo! Ma jiraan dalabyo dayn ah oo lagugu leeyahay.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="card customer-debt-card">
    <h3>Payment History (Taariikhda Lacag Bixinta)</h3>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Order Ref</th>
                <th>Method</th>
                <th>Amount</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments as $p): ?>
                <tr>
                    <td><?php echo date('M d, Y H:i', strtotime($p['payment_date'])); ?></td>
                    <td><?php echo htmlspecialchars($p['order_no'] ?: 'Direct'); ?></td>
                    <td><span class="status-badge info"><?php echo htmlspecialchars($p['method_name'] ?: 'Manual'); ?></span></td>
                    <td style="color: var(--success); font-weight: bold;">$<?php echo number_format((float)$p['amount'], 2); ?></td>
                    <td class="muted"><?php echo htmlspecialchars($p['notes'] ?: '-'); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$payments): ?>
                <tr><td colspan="5" style="text-align:center; padding: 2rem;" class="muted">Ma jiraan lacag bixinno weli la diiwaangeliyay.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php
$content = ob_get_clean();
$pageTitle = 'My Debts & Statements';
$activePage = 'debts';
require __DIR__ . '/../includes/customer_layout.php';
?>
