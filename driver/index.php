<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Driver Dashboard (driver/index.php)
 * ============================================================================
 * 
 * Boggan waa dashboard-ka driver-ka. Wuxuu muujiyaa:
 * - Summary Cards: My Orders count, Assigned, On Delivery, Expenses
 * - Delivery Status Chart: Chart.js line chart (Assigned → Delivered)
 * - Task Summary: Mini list ee status-yada driver-ka
 * 
 * ACCESS: Driver keliya (admin_is_driver() check)
 * DATA: employee_id-ka driver-ka ayaa la isticmaalaa filter-ka
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
// Ensure we are a driver (bootstrap already handles redirect if staff, but let's be sure)
if (!admin_is_driver()) {
    header('Location: /biyo-system/admin');
    exit();
}

$driverEmployeeId = admin_current_employee_id($pdo);
$counts = [
    'orders' => 0,
    'expenses' => 0,
];

if ($driverEmployeeId) {
    $expensesStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses WHERE employee_id = ?");
    $expensesStmt->execute([$driverEmployeeId]);
    $counts['expenses'] = (int)$expensesStmt->fetchColumn();
}

$statusMap = [
    'Assigned' => 0,
    'On Delivery' => 0,
    'Completed' => 0,
    'Cancelled' => 0,
];
if ($driverEmployeeId) {
    $statusStmt = $pdo->prepare("SELECT order_status, COUNT(*) total FROM orders WHERE assigned_driver_employee_id = ? GROUP BY order_status");
    $statusStmt->execute([$driverEmployeeId]);
    foreach ($statusStmt->fetchAll() as $row) {
        $status = (string)$row['order_status'];
        if ($status === 'Accepted') {
            $statusMap['Assigned'] += (int)$row['total'];
        } elseif (isset($statusMap[$status])) {
            $statusMap[$status] = (int)$row['total'];
        }
    }

    $cancelledStmt = $pdo->prepare("
        SELECT COUNT(DISTINCT osl.order_id)
        FROM order_status_logs osl
        JOIN employees e ON e.user_id = osl.updated_by_user_id
        WHERE e.employee_id = ? AND osl.status = 'Cancelled'
    ");
    $cancelledStmt->execute([$driverEmployeeId]);
    $statusMap['Cancelled'] = (int)$cancelledStmt->fetchColumn();
    $counts['orders'] = array_sum($statusMap);
}
$chartLabels = ['Assigned', 'On Delivery', 'Delivered', 'Cancelled'];
$chartValues = [
    $statusMap['Assigned'] ?? 0,
    $statusMap['On Delivery'] ?? 0,
    $statusMap['Completed'] ?? 0,
    $statusMap['Cancelled'] ?? 0,
];

ob_start();
?>
<section class="summary-grid">
    <article class="summary-card">
        <span class="summary-icon c1"><i class="fi fi-rr-file-invoice"></i></span>
        <div class="summary-meta"><strong><?php echo $counts['orders']; ?></strong><span>My Orders</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c2"><i class="fi fi-rr-hourglass-end"></i></span>
        <div class="summary-meta"><strong><?php echo $statusMap['Assigned'] ?? 0; ?></strong><span>Assigned</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c3"><i class="fi fi-rr-truck-side"></i></span>
        <div class="summary-meta"><strong><?php echo $statusMap['On Delivery'] ?? 0; ?></strong><span>On Delivery</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c4"><i class="fi fi-rr-badge-check"></i></span>
        <div class="summary-meta"><strong><?php echo $statusMap['Completed'] ?? 0; ?></strong><span>Delivered</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c5"><i class="fi fi-rr-ban"></i></span>
        <div class="summary-meta"><strong><?php echo $statusMap['Cancelled'] ?? 0; ?></strong><span>Cancelled</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c6"><i class="fi fi-rr-gas-pump"></i></span>
        <div class="summary-meta"><strong><?php echo $counts['expenses']; ?></strong><span>Request Expenses</span></div>
    </article>
</section>

<section class="dash-grid">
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
            <div class="mini-item"><span class="muted">On Delivery</span><span class="badge"><?php echo $statusMap['On Delivery'] ?? 0; ?></span></div>
            <div class="mini-item"><span class="muted">Delivered</span><span class="badge"><?php echo $statusMap['Completed'] ?? 0; ?></span></div>
            <div class="mini-item"><span class="muted">Cancelled</span><span class="badge"><?php echo $statusMap['Cancelled'] ?? 0; ?></span></div>
        </div>
    </div>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Driver Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/../includes/admin_layout.php';
?>
