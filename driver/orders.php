<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Driver Orders (driver/orders.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa order-yada driver-kan loo xilsaaray (assigned orders).
 * Driver-ku waxa uu arki karaa kuwiisa keliya.
 * 
 * SHAQADA:
 * 1. Filter: assigned_driver_employee_id = current driver
 * 2. Search: Order no, customer name
 * 3. Status Filter: Assigned, On Delivery, Completed, Cancelled
 * 4. Summary: Total, Assigned, On Delivery, Delivered counts
 * 5. Action: "Open Task" â†’ driver/order_detail page
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
// Ensure we are a driver
if (!admin_is_driver()) {
    header('Location: /biyo-system/admin/orders');
    exit();
}

$driverEmployeeId = admin_current_employee_id($pdo);

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = ["o.assigned_driver_employee_id = ?"];
$params = [$driverEmployeeId ?: 0];

if ($search !== '') {
    $where[] = "(o.order_no LIKE ? OR c.full_name LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $where[] = "o.order_status = ?";
    $params[] = $statusFilter;
}

$sqlWhere = 'WHERE ' . implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN customers c ON c.customer_id=o.customer_id $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$ordersStmt = $pdo->prepare("
    SELECT o.order_id, o.order_no, c.full_name AS customer_name, o.order_type, o.order_status, o.created_at,
           v.plate_no
    FROM orders o
    JOIN customers c ON c.customer_id = o.customer_id
    LEFT JOIN vehicles v ON v.vehicle_id = o.vehicle_id
    $sqlWhere
    ORDER BY o.order_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$ordersStmt->execute($params);
$orders = $ordersStmt->fetchAll();

// Summary stats for driver
$assignedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ".($driverEmployeeId ?: 0)." AND order_status IN ('Assigned','Accepted')")->fetchColumn();
$onDeliveryCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ".($driverEmployeeId ?: 0)." AND order_status='On Delivery'")->fetchColumn();
$completedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ".($driverEmployeeId ?: 0)." AND order_status='Completed'")->fetchColumn();
$cancelledStmt = $pdo->prepare("SELECT COUNT(DISTINCT osl.order_id) FROM order_status_logs osl JOIN employees e ON e.user_id = osl.updated_by_user_id WHERE e.employee_id = ? AND osl.status = 'Cancelled'");
$cancelledStmt->execute([$driverEmployeeId ?: 0]);
$cancelledCount = (int)$cancelledStmt->fetchColumn();
$orderCount = $assignedCount + $onDeliveryCount + $completedCount + $cancelledCount;

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-file-invoice', 'value' => $orderCount, 'label' => 'Total Orders', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $assignedCount, 'label' => 'Assigned', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-truck-side', 'value' => $onDeliveryCount, 'label' => 'On Delivery', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $completedCount, 'label' => 'Delivered', 'color' => 'c4'],
    ['icon' => 'fi fi-rr-ban', 'value' => $cancelledCount, 'label' => 'Cancelled', 'color' => 'c5'],
]);
?>

<section class="card">
<form class="ui-form" method="GET">
<?php echo ui_input('search', 'Search', 'text', $search, 'order/customer', false); ?>
<?php echo ui_select('status', 'Order Status', ['' => 'All', 'Assigned' => 'Assigned', 'On Delivery' => 'On Delivery', 'Completed' => 'Delivered', 'Cancelled' => 'Cancelled'], $statusFilter, false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
</form>
</section>

<section class="card">
    <h3>My Assigned Orders</h3>
    <table>
        <thead><tr><th>No</th><th>Customer</th><th>Type</th><th>Vehicle</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach ($orders as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['order_no']); ?></td>
                    <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['order_type'] === 'Well' ? 'Ceel' : $row['order_type']); ?></td>
                    <td><strong><?php echo htmlspecialchars((string)($row['plate_no'] ?: 'Not set')); ?></strong></td>
                    <td><?php echo ui_status_badge((string)$row['order_status']); ?></td>
                    <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                    <td>
                        <a class="action-text-btn" href="/biyo-system/driver/order_detail?order_id=<?php echo (int)$row['order_id']; ?>">Open Task</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?><tr><td colspan="7">No orders found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'My Orders';
$activePage = 'orders';
require __DIR__ . '/../includes/admin_layout.php';
?>

