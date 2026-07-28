<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Driver Order Detail (driver/order_detail.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa faahfaahin buuxa ee order driver-ka loo xilsaaray.
 * 
 * DRIVER ACTIONS:
 * - Assigned â†’ "Deliver" (On Delivery)
 * - On Delivery â†’ "Delivered" (Completed)
 * 
 * DISPLAY:
 * - Task Summary: Order no, customer, vehicle, type, from/to, quantity
 * - Customer Note: Haddii customer note la qoray
 * - Status Actions: Driver buttons (Deliver, Delivered)
 * - Status History: Timeline of all status changes
 * 
 * SECURITY: Driver keliya + assigned to THIS driver only
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
// Ensure we are a driver
if (!admin_is_driver()) {
    header('Location: /biyo-system/admin/orders');
    exit();
}

if (!ctype_digit($_GET['order_id'] ?? '')) {
    header('Location: /biyo-system/driver/orders');
    exit();
}
$orderId = (int)$_GET['order_id'];
$driverEmployeeId = admin_current_employee_id($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_status'])) {
    try {
        $pdo->beginTransaction();
        $currentStmt = $pdo->prepare("SELECT order_type, order_status, assigned_driver_employee_id FROM orders WHERE order_id = ? FOR UPDATE");
        $currentStmt->execute([$orderId]);
        $current = $currentStmt->fetch();
        if (!$current) { throw new RuntimeException('Order not found.'); }
        
        if ((int)$current['assigned_driver_employee_id'] !== $driverEmployeeId) {
            throw new RuntimeException('You can only update your own assigned orders.');
        }

        $status = $_POST['new_status'] ?? '';
        if (empty($status)) {
            throw new RuntimeException('Please select a valid action.');
        }

        $allowedMap = [
            'Reviewed' => ['Accepted', 'On Delivery', 'Cancelled'],
            'Assigned' => ['Accepted', 'On Delivery', 'Cancelled'],
            'Accepted' => ['On Delivery', 'Completed', 'Cancelled'],
            'On Delivery' => ['Completed', 'Cancelled'],
            'Completed' => [],
            'Cancelled' => [],
            'Rejected' => []
        ];
        
        $currentStatus = $current['order_status'] ?? 'Pending';
        if (!in_array($status, $allowedMap[$currentStatus] ?? [], true)) {
            throw new RuntimeException("Invalid transition from {$currentStatus} to {$status}");
        }

        $stmt = $pdo->prepare("UPDATE orders SET order_status=?, accepted_at=IF(? IN ('On Delivery','Accepted'), NOW(), accepted_at), completed_at=IF(?='Completed', NOW(), completed_at), cancelled_at=IF(?='Cancelled', NOW(), cancelled_at) WHERE order_id=?");
        $stmt->execute([$status, $status, $status, $status, $orderId]);
        admin_log_order_status($pdo, $orderId, $status, $_POST['status_note'] ?: 'Driver update');
        if ($status === 'On Delivery') {
            admin_notify_customer_on_delivery($pdo, $orderId);
        }
        if ($status === 'Completed') {
            process_order_per_delivery_payouts($pdo, $orderId);
        }
        $pdo->commit();
        admin_set_flash('success', 'Order status updated.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        admin_set_flash('error', 'Status update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/driver/order_detail?order_id=' . $orderId);
    exit();
}

$orderStmt = $pdo->prepare("
    SELECT o.*, c.full_name customer_name, v.plate_no, e.salary_type AS driver_salary_type,
           fr.region_name as from_region_name, fd.district_name as from_district_name,
           tr.region_name as to_region_name, td.district_name as to_district_name
    FROM orders o 
    JOIN customers c ON c.customer_id = o.customer_id 
    JOIN employees e ON e.employee_id = o.assigned_driver_employee_id
    LEFT JOIN vehicles v ON v.vehicle_id = o.vehicle_id
    LEFT JOIN regions fr ON fr.region_id = o.from_region_id
    LEFT JOIN districts fd ON fd.district_id = o.from_district_id
    LEFT JOIN regions tr ON tr.region_id = o.to_region_id
    LEFT JOIN districts td ON td.district_id = o.to_district_id
    WHERE o.order_id = ? AND o.assigned_driver_employee_id = ?
");
$orderStmt->execute([$orderId, $driverEmployeeId]);
$order = $orderStmt->fetch();
if (!$order) {
    admin_set_flash('error', 'Order not found or not assigned to you.');
    header('Location: /biyo-system/driver/orders');
    exit();
}

$logsStmt = $pdo->prepare("SELECT status, notes, updated_at FROM order_status_logs WHERE order_id = ? ORDER BY log_id DESC LIMIT 10");
$logsStmt->execute([$orderId]);
$logs = $logsStmt->fetchAll();

$driverActionOptions = [];
$currentStatus = (string)$order['order_status'];
$allowedMap = [
    'Reviewed' => ['Accepted', 'On Delivery', 'Cancelled'],
    'Assigned' => ['Accepted', 'On Delivery', 'Cancelled'],
    'Accepted' => ['On Delivery', 'Completed', 'Cancelled'],
    'On Delivery' => ['Completed', 'Cancelled'],
];
foreach (($allowedMap[$currentStatus] ?? []) as $nextStatus) {
    $label = $nextStatus;
    if ($nextStatus === 'Accepted') $label = 'Accept Task';
    if ($nextStatus === 'On Delivery') $label = 'Start Delivery';
    if ($nextStatus === 'Completed') $label = 'Waan dhameeyay (Delivered)';
    $driverActionOptions[$nextStatus] = $label;
}

ob_start();
?>
<section class="card driver-detail-spaced-card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
        <h3>My Delivery Task</h3>
        <?php echo ui_status_badge($currentStatus); ?>
    </div>
    <div class="summary-grid" style="grid-template-columns: 1fr 1fr; gap: 15px;">
        <div class="mini-item"><span class="muted">Order No</span><strong><?php echo htmlspecialchars($order['order_no']); ?></strong></div>
        <div class="mini-item"><span class="muted">Customer</span><strong><?php echo htmlspecialchars($order['customer_name']); ?></strong></div>
        <div class="mini-item"><span class="muted">Vehicle</span><strong><?php echo htmlspecialchars($order['plate_no'] ?: 'None'); ?></strong></div>
        <div class="mini-item"><span class="muted">Type</span><strong><?php echo htmlspecialchars($order['order_type'] === 'Well' ? 'Ceel' : $order['order_type']); ?></strong></div>
        <div class="mini-item">
            <span class="muted">Driver Pay</span>
            <strong>
                <?php if (($order['driver_salary_type'] ?? '') === 'Per Delivery'): ?>
                    <?php echo (float)$order['driver_fee'] > 0 ? ('$' . number_format((float)$order['driver_fee'], 2)) : 'Pay not set'; ?>
                <?php else: ?>
                    Included in monthly salary
                <?php endif; ?>
            </strong>
        </div>
        <div class="mini-item">
            <span class="muted">From</span>
            <strong><?php echo htmlspecialchars(ui_clean_address($order['from_region_name'], $order['from_district_name'], $order['delivery_address'])); ?></strong>
        </div>
        <div class="mini-item">
            <span class="muted">To</span>
            <strong><?php echo htmlspecialchars(ui_clean_address($order['to_region_name'], $order['to_district_name'], $order['delivery_to'])); ?></strong>
        </div>
        <div class="mini-item"><span class="muted">Landmark</span><strong><?php echo htmlspecialchars($order['landmark'] ?: '-'); ?></strong></div>
        <div class="mini-item"><span class="muted">Quantity</span><strong><?php echo (int)$order['requested_quantity_fuusto']; ?> Fuusto</strong></div>
    </div>
    <?php if (!empty($order['customer_note'])): ?>
        <div style="margin-top:15px; padding:10px; background:var(--panel-2); border-radius:8px;">
            <span class="muted" style="display:block; font-size:0.8em; margin-bottom:4px;">Customer Note:</span>
            <?php echo htmlspecialchars($order['customer_note']); ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($driverActionOptions): ?>
<section class="card driver-detail-spaced-card">
    <h3>Driver Actions</h3>
    <form class="ui-form" method="POST" style="margin-top:10px;">
        <?php if (in_array($currentStatus, ['Assigned', 'Reviewed'])): ?>
            <!-- Step 1: Dropdown for Accept/Cancel -->
            <div class="ui-field">
                <label>Choose Action</label>
                <select class="ui-input" name="new_status" required>
                    <option value="Accepted">Accepted (Aqbal)</option>
                    <option value="Cancelled">Cancelled (Iska jooji)</option>
                </select>
            </div>
            <?php echo ui_input('status_note', 'Delivery Note', 'text', '', 'optional', false); ?>
            <div class="ui-full" style="margin-top:10px;"><?php echo ui_button('Confirm Action', 'change_status'); ?></div>
        <?php elseif ($currentStatus === 'Accepted'): ?>
            <!-- Step 2: Start Delivery Button -->
            <input type="hidden" name="new_status" value="On Delivery">
            <?php echo ui_input('status_note', 'Delivery Note', 'text', '', 'optional', false); ?>
            <div class="ui-full" style="margin-top:10px;"><?php echo ui_button('Start Delivery (Bilaaw)', 'change_status'); ?></div>
        <?php elseif ($currentStatus === 'On Delivery'): ?>
            <!-- Step 3: Complete Button -->
            <input type="hidden" name="new_status" value="Completed">
            <?php echo ui_input('status_note', 'Delivery Note', 'text', '', 'optional', false); ?>
            <div class="ui-full" style="margin-top:10px;"><?php echo ui_button('Waan dhameeyay (Completed)', 'change_status'); ?></div>
        <?php else: ?>
            <!-- Default Dropdown for any other unexpected status -->
            <?php echo ui_select('new_status', 'Action', $driverActionOptions, array_key_first($driverActionOptions)); ?>
            <?php echo ui_input('status_note', 'Delivery Note', 'text', '', 'optional', false); ?>
            <div class="ui-full" style="margin-top:10px;"><?php echo ui_button('Update Order Status', 'change_status'); ?></div>
        <?php endif; ?>
    </form>
</section>
<?php else: ?>
<section class="card driver-detail-spaced-card">
    <h3>Driver Actions</h3>
    <p class="muted">No action is available for status: <?php echo htmlspecialchars($currentStatus); ?></p>
</section>
<?php endif; ?>

<section class="card driver-detail-spaced-card">
    <h3>Status History</h3>
    <table>
        <thead><tr><th>Status</th><th>Note</th><th>Date</th></tr></thead>
        <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td><?php echo ui_status_badge((string)$log['status']); ?></td>
                    <td><?php echo htmlspecialchars((string)$log['notes']); ?></td>
                    <td><?php echo htmlspecialchars($log['updated_at']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php
$content = ob_get_clean();
$pageTitle = 'Order Details';
$activePage = 'orders';
require __DIR__ . '/../includes/admin_layout.php';
?>

