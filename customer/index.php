<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Dashboard (customer/index.php)
 * ============================================================================
 * 
 * Boggan waa dashboard-ka macmiilka. Wuxuu muujiyaa:
 * - Summary Cards: Total orders, Pending, Completed, Balance Due
 * - My Profile: Magaca, phone, address, status
 * - Recent Orders: 8-da order ee ugu dambeeyay (status, payment, balance)
 * - Payment Notifications: 3-da lacag bixin ee ugu dambeeyay
 * 
 * ACCESS: Customer keliya (customer_bootstrap.php check)
 * DATA: customer_id ayaa laga helaa customer_profile() function
 * AUTO-LOGOUT: Haddii customer record la waayo → session destroy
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
$countsStmt = $pdo->prepare("
    SELECT
      COUNT(*) AS total_orders,
      SUM(CASE WHEN order_status = 'Pending' THEN 1 ELSE 0 END) AS pending_orders,
      SUM(CASE WHEN order_status = 'Completed' THEN 1 ELSE 0 END) AS completed_orders,
      COALESCE(SUM(balance_due), 0) AS total_due
    FROM orders
    WHERE customer_id = ?
");
$countsStmt->execute([$customerId]);
$counts = $countsStmt->fetch() ?: ['total_orders' => 0, 'pending_orders' => 0, 'completed_orders' => 0, 'total_due' => 0];

$recentStmt = $pdo->prepare("
    SELECT order_no, order_type, order_status, payment_status, customer_total_charge, paid_amount, balance_due, created_at
    FROM orders
    WHERE customer_id = ?
    ORDER BY order_id DESC
    LIMIT 8
");
$recentStmt->execute([$customerId]);
$recentOrders = $recentStmt->fetchAll();

$paymentAlertStmt = $pdo->prepare("
    SELECT p.amount, p.payment_date, p.notes, o.order_no
    FROM payments p
    JOIN orders o ON o.order_id = p.reference_id
    WHERE p.reference_type = 'CustomerOrder' AND p.customer_id = ?
    ORDER BY p.payment_id DESC
    LIMIT 3
");
$paymentAlertStmt->execute([$customerId]);
$dashboardAlerts = $paymentAlertStmt->fetchAll();

$statusRowsStmt = $pdo->prepare("
    SELECT order_status, COUNT(*) AS total
    FROM orders
    WHERE customer_id = ?
    GROUP BY order_status
");
$statusRowsStmt->execute([$customerId]);
$statusMap = [];
foreach ($statusRowsStmt->fetchAll() as $row) {
    $statusMap[(string)$row['order_status']] = (int)$row['total'];
}
$chartLabels = ['Pending', 'Reviewed', 'SourceRecorded', 'Assigned', 'Accepted', 'On Delivery', 'Completed', 'Cancelled', 'Rejected'];
$chartDisplayLabels = ['Pending', 'In Progress', 'Source', 'Assigned', 'Accepted', 'Delivery', 'Completed', 'Cancelled', 'Rejected'];
$chartValues = [];
foreach ($chartLabels as $label) {
    $chartValues[] = $statusMap[$label] ?? 0;
}

$dailyLabels = [];
$dailyMap = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-{$i} days"));
    $dailyMap[$day] = 0;
    $dailyLabels[] = date('M d', strtotime($day));
}
$ordersDailyStmt = $pdo->prepare("
    SELECT DATE(created_at) AS order_day, COUNT(*) AS total
    FROM orders
    WHERE customer_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
    ORDER BY order_day
");
$ordersDailyStmt->execute([$customerId]);
foreach ($ordersDailyStmt->fetchAll() as $row) {
    $day = (string)($row['order_day'] ?? '');
    if (isset($dailyMap[$day])) {
        $dailyMap[$day] = (int)$row['total'];
    }
}
$dailyOrderValues = array_values($dailyMap);

ob_start();
?>
<?php
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-file-invoice', 'value' => (int)$counts['total_orders'], 'label' => 'My Orders', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => (int)$counts['pending_orders'], 'label' => 'Pending', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => (int)$counts['completed_orders'], 'label' => 'Completed', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-wallet', 'value' => (float)$counts['total_due'], 'display_value' => '$' . number_format((float)$counts['total_due'], 2), 'label' => 'Total Balance Due', 'color' => 'c4'],
]);
?>

<section class="dash-grid">
    <div class="card">
        <h3>My Order Status</h3>
        <p class="muted">All my orders by current status.</p>
        <div class="chart-wrap">
            <canvas class="dash-chart" width="760" height="280"
                data-chart-type="doughnut"
                data-labels='<?php echo json_encode($chartDisplayLabels); ?>'
                data-values='<?php echo json_encode($chartValues); ?>'></canvas>
        </div>
    </div>
    <div class="card">
        <h3>Orders Last 7 Days</h3>
        <p class="muted">My order request trend per day.</p>
        <div class="chart-wrap">
            <canvas class="dash-chart" width="760" height="280"
                data-chart-type="line"
                data-labels='<?php echo json_encode($dailyLabels); ?>'
                data-values='<?php echo json_encode($dailyOrderValues); ?>'></canvas>
        </div>
    </div>
    <div class="card">
        <h3>Quick Profile</h3>
        <div class="mini-list">
            <div class="mini-item"><span class="muted">Name</span><span class="badge"><?php echo htmlspecialchars((string)$customer['full_name']); ?></span></div>
            <div class="mini-item"><span class="muted">Phone</span><span class="badge"><?php echo htmlspecialchars((string)$customer['phone']); ?></span></div>
            <div class="mini-item"><span class="muted">Status</span><span class="badge"><?php echo htmlspecialchars((string)$customer['status']); ?></span></div>
            <div class="mini-item"><span class="muted">Address</span><span class="badge"><?php echo htmlspecialchars((string)($customer['address'] ?? '-')); ?></span></div>
        </div>
    </div>
    <div class="card customer-notifications-card">
        <h3>Latest Notifications</h3>
        <div class="mini-list customer-notifications-list">
            <?php foreach ($dashboardAlerts as $alert): ?>
                <div class="mini-item customer-notification-item">
                    <div class="customer-notification-main">
                        <strong><?php echo htmlspecialchars((string)$alert['order_no']); ?></strong>
                        <span class="muted">$<?php echo number_format((float)$alert['amount'], 2); ?></span>
                    </div>
                    <span class="badge customer-notification-date"><?php echo htmlspecialchars((string)$alert['payment_date']); ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$dashboardAlerts): ?>
                <div class="mini-item customer-notification-item"><span class="muted">No payment notifications yet.</span><span class="badge customer-notification-date">-</span></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Customer Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/../includes/customer_layout.php';
?>
