<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Driver Earnings (driver/earnings.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa lacagta uu driver-ku ka helay delivery-yadii.
 * 
 * SHAQADA:
 * 1. Earnings Summary: Total deliveries count + total earned ($)
 * 2. Breakdown Table: Per-delivery details (order_no, date, type, fee)
 * 3. Data Source: orders WHERE status='Completed' AND driver=current
 * 
 * CALCULATION: driver_fee field-ka order kasta ayaa la isku daraa
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
// Ensure we are a driver
if (!admin_is_driver()) {
    header('Location: /biyo-system/admin');
    exit();
}

$employeeId = admin_current_employee_id($pdo);
if (!$employeeId) {
    admin_set_flash('error', 'Employee record not found.');
    header('Location: /biyo-system/driver');
    exit();
}

$employeeStmt = $pdo->prepare("SELECT full_name, salary_type, basic_salary FROM employees WHERE employee_id = ? LIMIT 1");
$employeeStmt->execute([$employeeId]);
$employee = $employeeStmt->fetch();
$salaryType = (string)($employee['salary_type'] ?? 'Per Delivery');
$isMonthly = $salaryType === 'Monthly';
$monthStart = date('Y-m-01 00:00:00');
$monthEnd = date('Y-m-t 23:59:59');

$summaryStmt = $pdo->prepare("
    SELECT 
        COUNT(*) AS total_deliveries,
        COALESCE(SUM(o.driver_fee), 0) AS delivery_earnings
    FROM orders o
    WHERE o.assigned_driver_employee_id = ?
        AND o.order_status = 'Completed'
");
$summaryStmt->execute([$employeeId]);
$summary = $summaryStmt->fetch() ?: ['total_deliveries' => 0, 'delivery_earnings' => 0];

$salaryPaidStmt = $pdo->prepare("
    SELECT COALESCE(SUM(CASE WHEN direction = 'OUT' THEN amount WHEN direction = 'IN' THEN -amount ELSE 0 END), 0)
    FROM payments
    WHERE reference_type = 'EmployeeSalary'
        AND deleted_at IS NULL
        AND (employee_id = ? OR reference_id = ?)
        AND payment_date BETWEEN ? AND ?
");
$salaryPaidStmt->execute([$employeeId, $employeeId, $monthStart, $monthEnd]);
$salaryPaid = max(0, (float)$salaryPaidStmt->fetchColumn());
$monthlySalary = (float)($employee['basic_salary'] ?? 0);
$salaryRemaining = max(0, $monthlySalary - $salaryPaid);

$salaryPaymentsStmt = $pdo->prepare("
    SELECT p.amount, p.direction, p.payment_date, p.notes, pm.method_name
    FROM payments p
    LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
    WHERE p.reference_type = 'EmployeeSalary'
        AND p.deleted_at IS NULL
        AND (p.employee_id = ? OR p.reference_id = ?)
        AND p.payment_date BETWEEN ? AND ?
    ORDER BY p.payment_date DESC
");
$salaryPaymentsStmt->execute([$employeeId, $employeeId, $monthStart, $monthEnd]);
$salaryPayments = $salaryPaymentsStmt->fetchAll();

// Fetch delivery list
$deliveriesStmt = $pdo->prepare("
    SELECT o.order_no, o.customer_id, o.order_type,
           o.driver_fee,
           o.completed_at,
           o.order_id
    FROM orders o
    WHERE o.assigned_driver_employee_id = ? 
    AND o.order_status = 'Completed'
    ORDER BY o.completed_at DESC
");
$deliveriesStmt->execute([$employeeId]);
$deliveries = $deliveriesStmt->fetchAll();

ob_start();
?>
<section class="summary-grid">
    <?php if ($isMonthly): ?>
    <article class="summary-card">
        <span class="summary-icon c3"><i class="fi fi-rr-money-bill-wave"></i></span>
        <div class="summary-meta"><strong>$<?php echo number_format($monthlySalary, 2); ?></strong><span>Monthly Salary</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c2"><i class="fi fi-rr-credit-card"></i></span>
        <div class="summary-meta"><strong>$<?php echo number_format($salaryPaid, 2); ?></strong><span>Paid This Month</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c4"><i class="fi fi-rr-wallet"></i></span>
        <div class="summary-meta"><strong>$<?php echo number_format($salaryRemaining, 2); ?></strong><span>Remaining</span></div>
    </article>
    <?php else: ?>
    <article class="summary-card">
        <span class="summary-icon c1"><i class="fi fi-rr-truck-side"></i></span>
        <div class="summary-meta"><strong><?php echo (int)($summary['total_deliveries'] ?? 0); ?></strong><span>Deliveries</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c3"><i class="fi fi-rr-money-bill-wave"></i></span>
        <div class="summary-meta"><strong>$<?php echo number_format((float)($summary['delivery_earnings'] ?? 0), 2); ?></strong><span>Total Earnings</span></div>
    </article>
    <?php endif; ?>
</section>

<?php if ($isMonthly): ?>
<section class="card">
    <h3>Salary Payment History</h3>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Payment Method</th>
                <th>Amount Paid</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($salaryPayments as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$row['payment_date']); ?></td>
                    <td><?php echo htmlspecialchars((string)($row['method_name'] ?? '-')); ?></td>
                    <td>
                        <?php $isReversal = (string)$row['direction'] === 'IN'; ?>
                        <strong style="color:var(<?php echo $isReversal ? '--danger' : '--success'; ?>);">
                            <?php echo $isReversal ? '-' : ''; ?>$<?php echo number_format((float)$row['amount'], 2); ?>
                        </strong>
                    </td>
                    <td><?php echo htmlspecialchars((string)($row['notes'] ?: '-')); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$salaryPayments): ?>
                <tr><td colspan="4">No salary payment has been recorded yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
<?php else: ?>
<section class="card">
    <h3>Earnings Breakdown</h3>
    <table>
        <thead>
            <tr>
                <th>Order No</th>
                <th>Date</th>
                <th>Type</th>
                <th>Fee Earned</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($deliveries as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['order_no']); ?></td>
                    <td><?php echo htmlspecialchars($row['completed_at']); ?></td>
                    <td><?php echo htmlspecialchars($row['order_type'] === 'Well' ? 'Ceel' : $row['order_type']); ?></td>
                    <td>
                        <strong style="color:var(--success);">$<?php echo number_format((float)$row['driver_fee'], 2); ?></strong>
                    </td>
                    <td><a class="action-text-btn" href="/biyo-system/driver/order_detail?order_id=<?php echo (int)$row['order_id']; ?>">Details</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$deliveries): ?>
                <tr><td colspan="5">No completed deliveries found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
<?php
$content = ob_get_clean();
$pageTitle = 'My Earnings';
$activePage = 'earnings';
require __DIR__ . '/../includes/admin_layout.php';
?>
