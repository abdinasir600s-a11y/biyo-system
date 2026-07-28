<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Admin Dashboard (admin/index.php)
 * ============================================================================
 * 
 * Boggan waa bogga koowaad ee admin panel-ka (Dashboard).
 * Wuxuu muujiyaa stats/tirooyinka muhiimka ah iyo charts.
 * 
 * ROLE-BASED VIEW:
 * - Admin: Dhammaan stats-ka (orders, revenue, expenses, tank balance)
 * - Driver: Kuwiisa keliya (my orders, my earnings, my expenses)
 * 
 * DATA AGGREGATION:
 * 1. Summary Cards: Key metrics (counts, totals)
 * 2. Revenue Chart: Monthly revenue data (Chart.js)
 * 3. Order Status Chart: Distribution of order statuses
 * 4. Recent Orders: Last 5 orders table
 * 5. Tank Balance: Global biyo inventory
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

if (admin_is_driver()) {
    $driverEmployeeId = admin_current_employee_id($pdo);
    $counts = [
        'orders' => 0,
        'customers' => 0,
        'employees' => 1,
        'payments' => 0,
    ];
    if ($driverEmployeeId) {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ?");
        $countStmt->execute([$driverEmployeeId]);
        $counts['orders'] = (int)$countStmt->fetchColumn();

        $paymentsStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses WHERE employee_id = ?");
        $paymentsStmt->execute([$driverEmployeeId]);
        $counts['payments'] = (int)$paymentsStmt->fetchColumn();
    }

    $statusMap = [];
    if ($driverEmployeeId) {
        $statusStmt = $pdo->prepare("SELECT order_status, COUNT(*) total FROM orders WHERE assigned_driver_employee_id = ? GROUP BY order_status");
        $statusStmt->execute([$driverEmployeeId]);
        foreach ($statusStmt->fetchAll() as $row) {
            $statusMap[$row['order_status']] = (int)$row['total'];
        }
    }
    $chartLabels = ['Assigned', 'Accepted', 'Completed', 'Cancelled'];
} else {
    $lowTankThreshold = max(0, (int)admin_setting($pdo, 'low_tank_threshold', '500'));
    $counts = [
        'orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL")->fetchColumn(),
        'customers' => (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn(),
        'employees' => (int)$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn(),
        'payments' => (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE deleted_at IS NULL")->fetchColumn(),
        'income' => (float)$pdo->query("SELECT SUM(amount) FROM payments WHERE direction='IN' AND deleted_at IS NULL")->fetchColumn(),
        'expense' => (float)$pdo->query("SELECT SUM(amount) FROM payments WHERE direction='OUT' AND deleted_at IS NULL")->fetchColumn(),
        'tank_stock' => admin_global_tank_balance_on_hand($pdo),
    ];

    $counts['net_income'] = (float)($counts['income'] - $counts['expense']);

    $statusRows = $pdo->query("SELECT order_status, COUNT(*) total FROM orders WHERE deleted_at IS NULL GROUP BY order_status")->fetchAll();
    $statusMap = [];
    foreach ($statusRows as $row) {
        $statusMap[$row['order_status']] = (int)$row['total'];
    }
    $chartLabels = ['Pending', 'Reviewed', 'SourceRecorded', 'Assigned', 'Accepted', 'On Delivery', 'Completed', 'Cancelled', 'Rejected'];

    $dailyLabels = [];
    $dailyMap = [];
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-{$i} days"));
        $dailyMap[$day] = 0;
        $dailyLabels[] = date('M d', strtotime($day));
    }
    $ordersDailyStmt = $pdo->query("
        SELECT DATE(order_date) AS order_day, COUNT(*) AS total
        FROM orders
        WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND deleted_at IS NULL
        GROUP BY DATE(order_date)
        ORDER BY order_day
    ");
    foreach ($ordersDailyStmt->fetchAll() as $row) {
        $day = (string)($row['order_day'] ?? '');
        if (isset($dailyMap[$day])) {
            $dailyMap[$day] = (int)$row['total'];
        }
    }
    $dailyOrderValues = array_values($dailyMap);

    $inMap = [];
    $outMap = [];
    foreach (array_keys($dailyMap) as $day) {
        $inMap[$day] = 0.0;
        $outMap[$day] = 0.0;
    }
    $cashflowStmt = $pdo->query("
        SELECT DATE(payment_date) AS payment_day, direction, SUM(amount) AS amount_total
        FROM payments
        WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND deleted_at IS NULL
        GROUP BY DATE(payment_date), direction
        ORDER BY payment_day
    ");
    foreach ($cashflowStmt->fetchAll() as $row) {
        $day = (string)($row['payment_day'] ?? '');
        $dir = (string)($row['direction'] ?? '');
        $amount = (float)($row['amount_total'] ?? 0);
        if (!isset($inMap[$day])) {
            continue;
        }
        if ($dir === 'IN') {
            $inMap[$day] = $amount;
        } elseif ($dir === 'OUT') {
            $outMap[$day] = $amount;
        }
    }
    $cashflowInValues = array_values($inMap);
    $cashflowOutValues = array_values($outMap);

    $methodRows = $pdo->query("
        SELECT pm.method_name, COUNT(p.payment_id) AS total
        FROM payment_methods pm
        LEFT JOIN payments p
          ON p.payment_method_id = pm.payment_method_id
         AND p.deleted_at IS NULL
        WHERE pm.status = 'Active'
        GROUP BY pm.payment_method_id, pm.method_name
        ORDER BY pm.method_name ASC
    ")->fetchAll();
    $paymentMethodLabels = [];
    $paymentMethodValues = [];
    foreach ($methodRows as $row) {
        $paymentMethodLabels[] = (string)$row['method_name'];
        $paymentMethodValues[] = (int)$row['total'];
    }

    $sourceRows = $pdo->query("
        SELECT COALESCE(ws.source_name, 'Unknown') AS source_name, SUM(wp.quantity_fuusto) AS total_fuusto
        FROM water_purchases wp
        LEFT JOIN water_sources ws ON ws.water_source_id = wp.water_source_id
        WHERE wp.deleted_at IS NULL
        GROUP BY wp.water_source_id, ws.source_name
        ORDER BY total_fuusto DESC
        LIMIT 5
    ")->fetchAll();
    $sourceLabels = [];
    $sourceValues = [];
    foreach ($sourceRows as $row) {
        $sourceLabels[] = (string)$row['source_name'];
        $sourceValues[] = (int)$row['total_fuusto'];
    }

    $customerPaymentRows = $pdo->query("
        SELECT COALESCE(c.full_name, 'Unknown') AS customer_name, SUM(p.amount) AS total_amount
        FROM payments p
        LEFT JOIN customers c ON c.customer_id = p.customer_id
        WHERE p.direction = 'IN' AND p.deleted_at IS NULL
        GROUP BY p.customer_id, c.full_name
        ORDER BY total_amount DESC
        LIMIT 5
    ")->fetchAll();
    $customerPaymentLabels = [];
    $customerPaymentValues = [];
    foreach ($customerPaymentRows as $row) {
        $customerPaymentLabels[] = (string)$row['customer_name'];
        $customerPaymentValues[] = (float)$row['total_amount'];
    }

}

$chartValues = [];
foreach ($chartLabels as $label) {
    $chartValues[] = $statusMap[$label] ?? 0;
}
$chartDisplayLabels = $chartLabels;
if (!admin_is_driver()) {
    $chartDisplayLabels = ['Pending', 'In Progress', 'Source', 'Assigned', 'Accepted', 'On Delivery', 'Completed', 'Cancelled', 'Rejected'];
}

ob_start();
?>
<?php
if (admin_is_driver()) {
    echo ui_summary_cards([
        ['icon' => 'fi fi-rr-file-invoice', 'value' => $counts['orders'], 'label' => 'My Orders', 'color' => 'c1'],
        ['icon' => 'fi fi-rr-hourglass-end', 'value' => $statusMap['Assigned'] ?? 0, 'label' => 'Assigned', 'color' => 'c2'],
        ['icon' => 'fi fi-rr-check', 'value' => $statusMap['Accepted'] ?? 0, 'label' => 'Accepted', 'color' => 'c3'],
        ['icon' => 'fi fi-rr-gas-pump', 'value' => $counts['payments'], 'label' => 'My Expenses', 'color' => 'c4'],
    ]);
} else {
    echo ui_summary_cards([
        ['icon' => 'fi fi-rr-file-invoice', 'value' => $counts['orders'], 'label' => 'Total Orders', 'color' => 'c1'],
        ['icon' => 'fi fi-rr-money-bill-wave', 'value' => $counts['income'], 'display_value' => '$' . number_format($counts['income'], 2), 'label' => 'Total Income', 'color' => 'c2'],
        ['icon' => 'fi fi-rr-chart-line-up', 'value' => $counts['net_income'], 'display_value' => '$' . number_format($counts['net_income'], 2), 'label' => 'Net Income', 'color' => 'c5'],
        ['icon' => 'fi fi-rr-credit-card', 'value' => $counts['expense'], 'display_value' => '$' . number_format($counts['expense'], 2), 'label' => 'Total Expenses', 'color' => 'c4'],
        ['icon' => 'fi fi-rr-users', 'value' => $counts['customers'], 'label' => 'Customers', 'color' => 'c7'],
        ['icon' => 'fi fi-rr-credit-card', 'value' => $counts['payments'], 'label' => 'Payments', 'color' => 'c8'],
        ['icon' => 'fi fi-rr-users', 'value' => $counts['employees'], 'label' => 'Employees', 'color' => 'c6'],
        ['icon' => 'fi fi-rr-box-open', 'value' => $counts['tank_stock'], 'display_value' => number_format($counts['tank_stock']), 'label' => 'Tank Stock', 'color' => 'c1'],
    ]);
    if ($lowTankThreshold > 0 && (int)$counts['tank_stock'] <= $lowTankThreshold) {
        echo '<section class="card low-stock-alert"><h3>Low Tank Alert</h3><p class="muted">Tank stock is below the configured threshold. Current stock: <strong>' . number_format((int)$counts['tank_stock']) . ' fuusto</strong>. Threshold: <strong>' . number_format($lowTankThreshold) . ' fuusto</strong>.</p><a class="ui-btn" href="/biyo-system/admin/purchases.php" style="text-decoration:none;">Open Purchases</a></section>';
    }
}
?>

<section class="dash-grid">
    <?php if (admin_is_driver()): ?>
        <div class="card">
            <h3>My Delivery Status</h3>
            <p class="muted">Orders assigned to you by current status.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="line"
                    data-labels='<?php echo json_encode($chartLabels); ?>'
                    data-values='<?php echo json_encode($chartValues); ?>'></canvas>
            </div>
        </div>
        <div class="card">
            <h3>My Task Summary</h3>
            <div class="mini-list">
                <div class="mini-item"><span class="muted">Assigned</span><span class="badge"><?php echo $statusMap['Assigned'] ?? 0; ?></span></div>
                <div class="mini-item"><span class="muted">Accepted</span><span class="badge"><?php echo $statusMap['Accepted'] ?? 0; ?></span></div>
                <div class="mini-item"><span class="muted">Completed</span><span class="badge"><?php echo $statusMap['Completed'] ?? 0; ?></span></div>
                <div class="mini-item"><span class="muted">Cancelled</span><span class="badge"><?php echo $statusMap['Cancelled'] ?? 0; ?></span></div>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <h3>Order Status Distribution</h3>
            <p class="muted">How all orders are spread by current workflow stage.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="doughnut"
                    data-labels='<?php echo json_encode($chartDisplayLabels); ?>'
                    data-values='<?php echo json_encode($chartValues); ?>'></canvas>
            </div>
        </div>
        <div class="card">
            <h3>Daily Orders (Last 7 Days)</h3>
            <p class="muted">Order creation trend over the past week.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="line"
                    data-labels='<?php echo json_encode($dailyLabels); ?>'
                    data-values='<?php echo json_encode($dailyOrderValues); ?>'></canvas>
            </div>
        </div>
        <div class="card">
            <h3>Cashflow IN vs OUT (Last 7 Days)</h3>
            <p class="muted">Incoming and outgoing payments per day.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="bar"
                    data-labels='<?php echo json_encode($dailyLabels); ?>'
                    data-series='<?php echo json_encode([
                        ['name' => 'IN', 'values' => $cashflowInValues, 'color' => '#16a34a'],
                        ['name' => 'OUT', 'values' => $cashflowOutValues, 'color' => '#dc2626'],
                    ]); ?>'></canvas>
            </div>
        </div>
        <div class="card">
            <h3>Payment Methods Usage</h3>
            <p class="muted">All active payment methods by transaction count.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="doughnut"
                    data-labels='<?php echo json_encode($paymentMethodLabels); ?>'
                    data-values='<?php echo json_encode($paymentMethodValues); ?>'></canvas>
            </div>
        </div>
        <div class="card">
            <h3>Top Supplier Sources (Fuusto)</h3>
            <p class="muted">Highest purchased quantities by source.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="bar"
                    data-labels='<?php echo json_encode($sourceLabels); ?>'
                    data-values='<?php echo json_encode($sourceValues); ?>'></canvas>
            </div>
        </div>
        <div class="card">
            <h3>Top Paying Customers</h3>
            <p class="muted">Highest customer payment totals.</p>
            <div class="chart-wrap">
                <canvas class="dash-chart" width="760" height="280"
                    data-chart-type="bar"
                    data-labels='<?php echo json_encode($customerPaymentLabels); ?>'
                    data-values='<?php echo json_encode($customerPaymentValues); ?>'></canvas>
            </div>
        </div>
    <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/../includes/admin_layout.php';
?>
