<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Orders Management (admin/orders.php)
 * ============================================================================
 * 
 * Boggan waa xarunta order-yada oo dhan. Wuxuu maamulaa nolol-mareenkii
 * oo dhan ee order-ka (full lifecycle).
 * 
 * ORDER LIFECYCLE (Marxaladaha):
 * Pending â†’ Reviewed â†’ SourceRecorded â†’ Assigned â†’ Accepted â†’ Completed
 *                                                  â†˜ Rejected
 *          â†˜ Cancelled
 * 
 * ORDER TYPES:
 * - Well: Biyaha ceelka laga keenayo (requires purchase)
 * - Baraakad: Biyaha barkadda laga qaadayo (no purchase needed)
 * 
 * SHAQADA:
 * 1. CREATE: Order cusub + customer_total_charge auto-calc
 * 2. UPDATE: Order details beddelka
 * 3. DELETE: Order tirtiritaan
 * 4. FULFILLMENT: Driver assignment, vehicle assignment, status transition
 * 5. PAYMENT: Lacag bixin diiwaan gelinta + account balance update
 * 6. Search/Filter/Pagination: Status, type, customer, date range
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

if (!admin_is_driver() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    $createRedirectUrl = '/biyo-system/admin/orders';
    try {
        if (empty($_POST['from_region_id']) || empty($_POST['from_district_id']) || empty($_POST['to_region_id']) || empty($_POST['to_district_id'])) {
            throw new RuntimeException('From/To Region and District are required.');
        }
        $orderType = $_POST['order_type'];
        $qty = 0;
        $vehicleId = null;
        if ($orderType === 'Well') {
            if (!ctype_digit($_POST['requested_tanker_type_id'] ?? '')) {
                throw new RuntimeException('Please select a tanker type.');
            }
            $tankerStmt = $pdo->prepare("
                SELECT tt.capacity_fuusto
                FROM tanker_types tt
                WHERE tt.tanker_type_id = ?
                LIMIT 1
            ");
            $tankerStmt->execute([(int)$_POST['requested_tanker_type_id']]);
            $tankerData = $tankerStmt->fetch();
            if (!$tankerData) {
                throw new RuntimeException('Selected tanker type was not found.');
            }
            $qty = max(1, (int)$tankerData['capacity_fuusto']);
        }
        $stmt = $pdo->prepare("INSERT INTO orders (order_no, customer_id, order_type, requested_quantity_fuusto, requested_source_name, requested_source_owner_name, delivery_address, landmark, customer_note, vehicle_id, created_by_user_id, from_region_id, from_district_id, to_region_id, to_district_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            admin_next_order_no($pdo),
            (int)$_POST['customer_id'],
            $orderType,
            $qty,
            $orderType === 'Baraakad' ? ($_POST['requested_source_name'] ?: null) : null,
            $orderType === 'Baraakad' ? ($_POST['requested_source_owner_name'] ?: null) : null,
            '',
            $_POST['landmark'] ?: null,
            $_POST['customer_note'] ?: null,
            $vehicleId,
            (int)$_SESSION['user_id'],
            (int)($_POST['from_region_id'] ?? 0) ?: null,
            (int)($_POST['from_district_id'] ?? 0) ?: null,
            (int)($_POST['to_region_id'] ?? 0) ?: null,
            (int)($_POST['to_district_id'] ?? 0) ?: null
        ]);
        $newOrderId = (int)$pdo->lastInsertId();
        admin_log_order_status($pdo, $newOrderId, 'Pending', 'Order created');
        admin_log_audit($pdo, 'create_order', 'Order', $newOrderId, null, ['customer_id' => (int)$_POST['customer_id'], 'order_type' => $orderType, 'quantity' => $qty]);
        $createdOrderNoStmt = $pdo->prepare("SELECT order_no FROM orders WHERE order_id = ? LIMIT 1");
        $createdOrderNoStmt->execute([$newOrderId]);
        $createdOrderNo = (string)($createdOrderNoStmt->fetchColumn() ?: ('#' . $newOrderId));
        admin_upsert_customer_notification(
            $pdo,
            (int)$_POST['customer_id'],
            $newOrderId,
            'Admin created a new order',
            'Order ' . $createdOrderNo . ' was created for you by admin. Open My Orders to review its details and status.'
        );
        admin_set_flash('success', 'Order request created.');
        $createRedirectUrl = '/biyo-system/admin/order_detail?order_id=' . $newOrderId . '&flow=1&step=2';
    } catch (Throwable $e) {
        admin_set_flash('error', 'Failed to create order: ' . $e->getMessage());
    }
    header('Location: ' . $createRedirectUrl);
    exit();
}

if (!admin_is_driver() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    try {
        if (empty($_POST['from_region_id']) || empty($_POST['from_district_id']) || empty($_POST['to_region_id']) || empty($_POST['to_district_id'])) {
            throw new RuntimeException('From/To Region and District are required.');
        }
        if (!ctype_digit((string)($_POST['order_id'] ?? ''))) {
            throw new RuntimeException('Invalid order selected for edit.');
        }
        $orderIdForEdit = (int)$_POST['order_id'];
        $orderType = (string)($_POST['order_type'] ?? 'Well');
        if (!in_array($orderType, ['Well', 'Baraakad'], true)) {
            $orderType = 'Well';
        }

        $qty = 0;
        $vehicleId = null;
        $requestedSourceName = null;
        $requestedSourceOwnerName = null;

        if ($orderType === 'Well') {
            if (!ctype_digit((string)($_POST['requested_tanker_type_id'] ?? ''))) {
                throw new RuntimeException('Please select a tanker type.');
            }
            $tankerStmt = $pdo->prepare("
                SELECT tt.capacity_fuusto
                FROM tanker_types tt
                WHERE tt.tanker_type_id = ?
                LIMIT 1
            ");
            $tankerStmt->execute([(int)$_POST['requested_tanker_type_id']]);
            $tankerData = $tankerStmt->fetch();
            if (!$tankerData) {
                throw new RuntimeException('Selected tanker type was not found.');
            }
            $qty = max(1, (int)$tankerData['capacity_fuusto']);
        } else {
            $requestedSourceName = trim((string)($_POST['requested_source_name'] ?? ''));
            if ($requestedSourceName === '') {
                throw new RuntimeException('Baraakad name is required.');
            }
            $requestedSourceOwnerName = trim((string)($_POST['requested_source_owner_name'] ?? ''));
        }

        $oldStmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = ? LIMIT 1");
        $oldStmt->execute([$orderIdForEdit]);
        $oldOrder = $oldStmt->fetch();
        $update = $pdo->prepare("
            UPDATE orders
            SET customer_id = ?,
                order_type = ?,
                requested_quantity_fuusto = ?,
                requested_source_name = ?,
                requested_source_owner_name = ?,
                landmark = ?,
                customer_note = ?,
                vehicle_id = ?,
                from_region_id = ?,
                from_district_id = ?,
                to_region_id = ?,
                to_district_id = ?,
                updated_at = NOW()
            WHERE order_id = ?
        ");
        $update->execute([
            (int)$_POST['customer_id'],
            $orderType,
            $qty,
            $requestedSourceName,
            $requestedSourceOwnerName,
            trim((string)($_POST['landmark'] ?? '')) ?: null,
            trim((string)($_POST['customer_note'] ?? '')) ?: null,
            $vehicleId,
            (int)($_POST['from_region_id'] ?? 0) ?: null,
            (int)($_POST['from_district_id'] ?? 0) ?: null,
            (int)($_POST['to_region_id'] ?? 0) ?: null,
            (int)($_POST['to_district_id'] ?? 0) ?: null,
            $orderIdForEdit
        ]);

        admin_log_audit($pdo, 'update_order', 'Order', $orderIdForEdit, $oldOrder, $_POST);
        admin_set_flash('success', 'Order updated successfully.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Failed to update order: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/orders');
    exit();
}

if (!admin_is_driver() && isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        admin_soft_delete($pdo, 'orders', 'order_id', (int)$_GET['delete'], 'Order');
        admin_set_flash('success', 'Order archived.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/orders');
    exit();
}

$driverEmployeeId = admin_current_employee_id($pdo);
$customers = $pdo->query("SELECT customer_id, full_name FROM customers ORDER BY full_name")->fetchAll();
$customerOptions = ['' => 'Select customer'];
foreach ($customers as $row) {
    $customerOptions[$row['customer_id']] = $row['full_name'];
}
$tankerTypes = $pdo->query("SELECT tanker_type_id, tanker_name, capacity_fuusto FROM tanker_types WHERE status='Active' ORDER BY capacity_fuusto")->fetchAll();
$tankerOptions = ['' => 'Select tanker type'];
$vehiclesByTankerType = [];
$tankerVehicles = $pdo->query("
    SELECT v.vehicle_id, v.plate_no, v.model, v.tanker_type_id
    FROM vehicles v
    WHERE v.status = 'Active'
    ORDER BY v.tanker_type_id, v.vehicle_id
")->fetchAll();
foreach ($tankerVehicles as $vehicle) {
    $typeId = (string)$vehicle['tanker_type_id'];
    if (($vehiclesByTankerType[$typeId]['vehicle_id'] ?? '') !== '') {
        continue;
    }
    $vehiclesByTankerType[$typeId] = [
        'vehicle_id' => (string)$vehicle['vehicle_id'],
        'vehicle_label' => trim($vehicle['plate_no'] . ($vehicle['model'] ? ' - ' . $vehicle['model'] : ''))
    ];
}
foreach ($tankerTypes as $tankerType) {
    $typeId = (string)$tankerType['tanker_type_id'];
    if (!isset($vehiclesByTankerType[$typeId])) {
        continue;
    }
    $tankerOptions[$tankerType['tanker_type_id']] = $tankerType['tanker_name'] . ' (' . (int)$tankerType['capacity_fuusto'] . ' Fuusto)';
}

$regions = $pdo->query("SELECT * FROM regions ORDER BY region_name ASC")->fetchAll();
$regionOptions = ['' => 'Select Region'];
foreach ($regions as $r) {
    $regionOptions[$r['region_id']] = $r['region_name'];
}
$districts = $pdo->query("SELECT * FROM districts ORDER BY district_name ASC")->fetchAll();
$districtsByRegion = [];
foreach ($districts as $d) {
    $districtsByRegion[(string)$d['region_id']][] = [
        'district_id' => $d['district_id'],
        'district_name' => $d['district_name']
    ];
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$regionFilter = (int)($_GET['region_id'] ?? 0);
$districtFilter = (int)($_GET['district_id'] ?? 0);

$where = ["o.deleted_at IS NULL"];
$params = [];
if ($search !== '') {
    $where[] = "(o.order_no LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ? OR c.customer_code LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $where[] = "o.order_status = ?";
    $params[] = $statusFilter;
}
if ($regionFilter > 0) {
    $where[] = "o.to_region_id = ?";
    $params[] = $regionFilter;
}
if ($districtFilter > 0) {
    $where[] = "o.to_district_id = ?";
    $params[] = $districtFilter;
}
if (admin_is_driver()) {
    $where[] = "o.assigned_driver_employee_id = ?";
    $params[] = $driverEmployeeId ?: 0;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN customers c ON c.customer_id=o.customer_id $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$ordersStmt = $pdo->prepare(
    "SELECT o.order_id, o.order_no, c.full_name AS customer_name, o.order_type, o.order_status, o.payment_status, o.balance_due, o.created_at, v.plate_no,
            r_creator.role_name AS creator_role
    FROM orders o
    JOIN customers c ON c.customer_id = o.customer_id
    LEFT JOIN vehicles v ON v.vehicle_id = o.vehicle_id
    LEFT JOIN users u_creator ON u_creator.user_id = o.created_by_user_id
    LEFT JOIN roles r_creator ON r_creator.role_id = u_creator.role_id
    $sqlWhere
    ORDER BY o.order_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}"
);
$ordersStmt->execute($params);
$orders = $ordersStmt->fetchAll();
$viewOrder = null;
$viewLogs = [];
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $sql = "SELECT o.*, c.full_name AS customer_name, v.plate_no, e.full_name AS driver_name,
                   tt.tanker_name AS tanker_type,
                   fr.region_name as from_region, fd.district_name as from_district,
                   tr.region_name as to_region, td.district_name as to_district,
                   r_creator.role_name AS creator_role
            FROM orders o 
            JOIN customers c ON c.customer_id = o.customer_id 
            LEFT JOIN vehicles v ON v.vehicle_id = o.vehicle_id
            LEFT JOIN tanker_types tt ON tt.tanker_type_id = v.tanker_type_id
            LEFT JOIN employees e ON e.employee_id = o.assigned_driver_employee_id
            LEFT JOIN regions fr ON fr.region_id = o.from_region_id
            LEFT JOIN districts fd ON fd.district_id = o.from_district_id
            LEFT JOIN regions tr ON tr.region_id = o.to_region_id
            LEFT JOIN districts td ON td.district_id = o.to_district_id
            LEFT JOIN users u_creator ON u_creator.user_id = o.created_by_user_id
            LEFT JOIN roles r_creator ON r_creator.role_id = u_creator.role_id
            WHERE o.order_id = ?";
    $viewParams = [(int)$_GET['view']];
    if (admin_is_driver()) {
        $sql .= " AND o.assigned_driver_employee_id = ?";
        $viewParams[] = $driverEmployeeId ?: 0;
    }
    $v = $pdo->prepare($sql);
    $v->execute($viewParams);
    $viewOrder = $v->fetch();
    if ($viewOrder) {
        $logsStmt = $pdo->prepare("SELECT status, notes, updated_at FROM order_status_logs WHERE order_id = ? ORDER BY log_id DESC LIMIT 20");
        $logsStmt->execute([(int)$viewOrder['order_id']]);
        $viewLogs = $logsStmt->fetchAll();
    }
}
$editOrder = null;
if (!admin_is_driver() && isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $e = $pdo->prepare("SELECT * FROM orders WHERE order_id=? LIMIT 1");
    $e->execute([(int)$_GET['edit']]);
    $editOrder = $e->fetch() ?: null;
}

if (admin_is_driver()) {
    $orderCountStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ? AND deleted_at IS NULL");
    $orderCountStmt->execute([$driverEmployeeId ?: 0]);
    $orderCount = (int)$orderCountStmt->fetchColumn();

    $assignedStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ? AND order_status='Assigned' AND deleted_at IS NULL");
    $assignedStmt->execute([$driverEmployeeId ?: 0]);
    $pendingCount = (int)$assignedStmt->fetchColumn();

    $acceptedStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ? AND order_status='Accepted' AND deleted_at IS NULL");
    $acceptedStmt->execute([$driverEmployeeId ?: 0]);
    $completedCount = (int)$acceptedStmt->fetchColumn();

    $doneStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_driver_employee_id = ? AND order_status='Completed' AND deleted_at IS NULL");
    $doneStmt->execute([$driverEmployeeId ?: 0]);
    $cancelledCount = (int)$doneStmt->fetchColumn();
} else {
    $orderCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL")->fetchColumn();
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='Pending' AND deleted_at IS NULL")->fetchColumn();
    $reviewedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='Reviewed' AND deleted_at IS NULL")->fetchColumn();
    $sourceRecordedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='SourceRecorded' AND deleted_at IS NULL")->fetchColumn();
    $assignedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='Assigned' AND deleted_at IS NULL")->fetchColumn();
    $onDeliveryCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='On Delivery' AND deleted_at IS NULL")->fetchColumn();
    $completedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='Completed' AND deleted_at IS NULL")->fetchColumn();
    $cancelledCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='Cancelled' AND deleted_at IS NULL")->fetchColumn();
    $rejectedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='Rejected' AND deleted_at IS NULL")->fetchColumn();
}

ob_start(); 
ui_location_map($districtsByRegion ?? [], $vehiclesByTankerType ?? []);
?>
<?php
if (admin_is_driver()) {
    echo ui_summary_cards([
        ['icon' => 'fi fi-rr-file-invoice', 'value' => $orderCount, 'label' => 'My Orders', 'color' => 'c1'],
        ['icon' => 'fi fi-rr-hourglass-end', 'value' => $pendingCount, 'label' => 'Assigned', 'color' => 'c2'],
        ['icon' => 'fi fi-rr-badge-check', 'value' => $completedCount, 'label' => 'Completed', 'color' => 'c3'],
        ['icon' => 'fi fi-rr-ban', 'value' => $cancelledCount, 'label' => 'Cancelled', 'color' => 'c4'],
    ]);
} else {
    echo ui_summary_cards([
        ['icon' => 'fi fi-rr-file-invoice', 'value' => $orderCount, 'label' => 'Total Orders', 'color' => 'c1'],
        ['icon' => 'fi fi-rr-hourglass-end', 'value' => $pendingCount, 'label' => 'Pending', 'color' => 'c2'],
        ['icon' => 'fi fi-rr-search-alt', 'value' => $reviewedCount, 'label' => 'In Progress', 'color' => 'c5'],
        ['icon' => 'fi fi-rr-database', 'value' => $sourceRecordedCount, 'label' => 'SourceRecorded', 'color' => 'c6'],
        ['icon' => 'fi fi-rr-truck-moving', 'value' => $assignedCount, 'label' => 'Assigned', 'color' => 'c5'],
        ['icon' => 'fi fi-rr-truck-side', 'value' => $onDeliveryCount, 'label' => 'On Delivery', 'color' => 'c7'],
        ['icon' => 'fi fi-rr-badge-check', 'value' => $completedCount, 'label' => 'Delivered (Completed)', 'color' => 'c3'],
        ['icon' => 'fi fi-rr-ban', 'value' => $cancelledCount, 'label' => 'Cancelled', 'color' => 'c4'],
        ['icon' => 'fi fi-rr-cross-circle', 'value' => $rejectedCount, 'label' => 'Rejected', 'color' => 'c8'],
    ]);
}
?>
<?php if (!admin_is_driver()): ?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="orderModal">New Order</button>
</div>
<?php endif; ?>
<section class="card">
<form class="ui-form" method="GET">
<?php echo ui_input('search', 'Search', 'text', $search, 'order/customer', false); ?>
<?php echo ui_select('status', 'Order Status', ['' => 'All', 'Pending' => 'Pending', 'Reviewed' => 'In Progress', 'SourceRecorded' => 'SourceRecorded', 'Assigned' => 'Assigned', 'On Delivery' => 'On Delivery', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled', 'Rejected' => 'Rejected'], $statusFilter, false); ?>
<div class="ui-field">
    <?php echo ui_select('region_id', 'Filter Region', $regionOptions, (string)$regionFilter, false, 'region-select', ['data-target' => 'filter_district_id']); ?>
</div>
<div class="ui-field">
    <label>Filter District</label>
    <select name="district_id" id="filter_district_id" class="ui-input district-select" data-selected="<?php echo $districtFilter; ?>">
        <option value="">Select Region First</option>
    </select>
</div>
<div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
</form>
</section>

<?php if (!admin_is_driver()): ?>
<div id="orderModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>New Order Request</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <div class="ui-grid-2">
                <?php echo ui_select('customer_id', 'Customer', $customerOptions); ?>
                <?php echo ui_select('order_type', 'Order Type', ['Well' => 'Ceel', 'Baraakad' => 'Baraakad'], 'Well'); ?>
            </div>

            <div class="ui-grid-2 order-well-only">
                <?php echo ui_select('requested_tanker_type_id', 'Tanker Type', $tankerOptions, '', false); ?>
                <div class="ui-field">
                    <label for="requested_vehicle_display">Assigned Vehicle</label>
                    <input class="ui-input" type="text" id="requested_vehicle_display" value="" placeholder="Auto selected from tanker type" readonly>
                </div>
            </div>
            <div class="ui-grid-2 order-baraakad-only" style="display:none;">
                <?php echo ui_input('requested_source_name', 'Baraakad Name', 'text', '', 'e.g. Baraakada Kulmiye', false, 'text-only-input'); ?>
                <?php echo ui_input('requested_source_owner_name', 'Baraakad Owner Name', 'text', '', 'e.g. Maxamed Cali', false, 'text-only-input'); ?>
            </div>

            <div class="ui-grid-2">
                <?php echo ui_select('from_region_id', 'From Region', $regionOptions, '', true, 'region-select', ['data-target' => 'from_district_id']); ?>
                <?php echo ui_select('to_region_id', 'To Region', $regionOptions, '', true, 'region-select', ['data-target' => 'to_district_id']); ?>
            </div>

            <div class="ui-grid-2">
                <div class="ui-field">
                    <label>From District</label>
                    <select name="from_district_id" id="from_district_id" class="ui-input district-select" required>
                        <option value="">Select Region First</option>
                    </select>
                </div>
                <div class="ui-field">
                    <label>To District</label>
                    <select name="to_district_id" id="to_district_id" class="ui-input district-select" required>
                        <option value="">Select Region First</option>
                    </select>
                </div>
            </div>

            <div class="ui-grid-2">
                <?php echo ui_input('landmark', 'Landmark', 'text', '', 'optional', false); ?>
                <?php echo ui_input('customer_note', 'Customer Note', 'text', '', 'optional', false); ?>
            </div>

            <div class="ui-full"><?php echo ui_button('Save Order Request', 'create_order'); ?></div>
        </form>
    </div>
</div>

<div id="editOrderModal" class="modal-backdrop <?php echo $editOrder ? 'show' : ''; ?>">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Edit Order</h3>
            <a class="modal-close-btn" href="/biyo-system/admin/orders">x</a>
        </div>
        <form class="ui-form" method="POST">
            <input type="hidden" name="order_id" value="<?php echo (int)($editOrder['order_id'] ?? 0); ?>">
            <div class="ui-grid-2">
                <?php echo ui_select('customer_id', 'Customer', $customerOptions, (string)($editOrder['customer_id'] ?? '')); ?>
                <?php echo ui_select('order_type', 'Order Type', ['Well' => 'Ceel', 'Baraakad' => 'Baraakad'], (string)($editOrder['order_type'] ?? 'Well')); ?>
            </div>

            <?php
                $selectedTankerTypeId = '';
                if (($editOrder['order_type'] ?? '') === 'Well' && !empty($editOrder['requested_quantity_fuusto'])) {
                    $findTanker = $pdo->prepare("SELECT tanker_type_id FROM tanker_types WHERE capacity_fuusto = ? LIMIT 1");
                    $findTanker->execute([(int)$editOrder['requested_quantity_fuusto']]);
                    $selectedTankerTypeId = (string)($findTanker->fetchColumn() ?: '');
                }
            ?>
            <div class="ui-grid-2 order-well-only" style="<?php echo (($editOrder['order_type'] ?? 'Well') === 'Well') ? '' : 'display:none;'; ?>">
                <?php echo ui_select('requested_tanker_type_id', 'Tanker Type', $tankerOptions, $selectedTankerTypeId, false); ?>
                <div class="ui-field">
                    <label for="requested_vehicle_display_edit">Assigned Vehicle</label>
                    <input class="ui-input" type="text" id="requested_vehicle_display_edit" value="" placeholder="Auto selected from tanker type" readonly>
                </div>
            </div>
             <div class="ui-grid-2 order-baraakad-only" style="<?php echo (($editOrder['order_type'] ?? 'Well') === 'Baraakad') ? '' : 'display:none;'; ?>">
                <?php echo ui_input('requested_source_name', 'Baraakad Name', 'text', (string)($editOrder['requested_source_name'] ?? ''), 'e.g. Baraakada Kulmiye', false, 'text-only-input'); ?>
                <?php echo ui_input('requested_source_owner_name', 'Baraakad Owner Name', 'text', (string)($editOrder['requested_source_owner_name'] ?? ''), 'e.g. Maxamed Cali', false, 'text-only-input'); ?>
            </div>
            
            <div class="ui-grid-2">
                <?php echo ui_select('from_region_id', 'From Region', $regionOptions, (string)($editOrder['from_region_id'] ?? ''), true, 'region-select', ['data-target' => 'edit_from_district_id']); ?>
                <?php echo ui_select('to_region_id', 'To Region', $regionOptions, (string)($editOrder['to_region_id'] ?? ''), true, 'region-select', ['data-target' => 'edit_to_district_id']); ?>
            </div>

            <div class="ui-grid-2">
                <div class="ui-field">
                    <label>From District</label>
                    <select name="from_district_id" id="edit_from_district_id" class="ui-input district-select" data-selected="<?php echo (int)($editOrder['from_district_id'] ?? 0); ?>" required>
                        <option value="">Select Region First</option>
                    </select>
                </div>
                <div class="ui-field">
                    <label>To District</label>
                    <select name="to_district_id" id="edit_to_district_id" class="ui-input district-select" data-selected="<?php echo (int)($editOrder['to_district_id'] ?? 0); ?>" required>
                        <option value="">Select Region First</option>
                    </select>
                </div>
            </div>

            <div class="ui-grid-2">
                <?php echo ui_input('landmark', 'Landmark', 'text', (string)($editOrder['landmark'] ?? ''), 'optional', false); ?>
                <?php echo ui_input('customer_note', 'Customer Note', 'text', (string)($editOrder['customer_note'] ?? ''), 'optional', false); ?>
            </div>

            <div class="ui-full"><?php echo ui_button('Save Order Changes', 'update_order'); ?></div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($viewOrder): ?>
<section class="card">
    <h3>Order Full Details</h3>
    <?php
    $isBaraakadOrder = (string)($viewOrder['order_type'] ?? '') === 'Baraakad';
    $isTankOnly = ($viewOrder['order_type'] === 'Well' && (int)($viewOrder['purchase_quantity_fuusto'] ?? 0) === 0);
    $sourceLabel = $isTankOnly ? 'Stock Tank' : 'Purchased Stock';
    $vehicleText = trim((string)($viewOrder['plate_no'] ?? '-'));
    if (!empty($viewOrder['tanker_type'])) {
        $vehicleText .= ' (' . (string)$viewOrder['tanker_type'] . ')';
    }
    $detailItem = function (string $label, $value) {
        echo '<div class="order-full-detail-item"><span>' . htmlspecialchars($label) . '</span><strong>' . $value . '</strong></div>';
    };
    ?>
    <div class="order-full-detail-grid">
        <div class="order-full-detail-panel">
            <h4>Overview</h4>
            <?php $detailItem('Order No', htmlspecialchars($viewOrder['order_no']) . ' [' . (($viewOrder['creator_role'] ?? 'Customer') === 'Customer' ? 'App' : 'Admin') . ']'); ?>
            <?php $detailItem('Customer', htmlspecialchars($viewOrder['customer_name'])); ?>
            <?php $detailItem('Order Type', $viewOrder['order_type'] === 'Well' ? 'Ceel' : htmlspecialchars($viewOrder['order_type'])); ?>
            <?php $detailItem('Current Status', ui_status_badge((string)$viewOrder['order_status'])); ?>
            <?php $detailItem('Created At', htmlspecialchars((string)($viewOrder['created_at'] ?? '-'))); ?>
            <?php $detailItem('Completed At', htmlspecialchars((string)($viewOrder['completed_at'] ?? '-'))); ?>
        </div>
        <div class="order-full-detail-panel">
            <h4>Fulfillment</h4>
            <?php $detailItem('Vehicle / Type', htmlspecialchars($vehicleText ?: '-')); ?>
            <?php if ($isBaraakadOrder): ?>
                <?php $detailItem('Delivery Qty', (int)($viewOrder['requested_quantity_fuusto'] ?? 0) . ' fuusto'); ?>
            <?php else: ?>
                <?php $detailItem('Requested Qty', (int)($viewOrder['requested_quantity_fuusto'] ?? 0) . ' fuusto'); ?>
                <?php $detailItem('From Tank Balance', (int)($viewOrder['fulfill_from_stock_fuusto'] ?? 0) . ' fuusto'); ?>
                <?php if ((int)($viewOrder['purchase_quantity_fuusto'] ?? 0) > 0): ?>
                    <?php $detailItem($sourceLabel . ' Qty', (int)($viewOrder['purchase_quantity_fuusto'] ?? 0) . ' fuusto'); ?>
                <?php endif; ?>
                <?php $detailItem('Customer Price', number_format((float)($viewOrder['customer_unit_price'] ?? 0), 2) . ' / fuusto'); ?>
                <?php if (!$isTankOnly): ?>
                    <?php $detailItem('Supplier Price / Fuusto', number_format((float)($viewOrder['purchase_unit_cost'] ?? 0), 2)); ?>
                    <?php $detailItem('Source Name', htmlspecialchars((string)($viewOrder['requested_source_name'] ?? '-'))); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="order-full-detail-panel">
            <h4>Money</h4>
            <?php $detailItem('Payment Status', ui_status_badge((string)$viewOrder['payment_status'])); ?>
            <?php $detailItem('Paid / Balance', number_format((float)($viewOrder['paid_amount'] ?? 0), 2) . ' / ' . number_format((float)($viewOrder['balance_due'] ?? 0), 2)); ?>
            <?php if (!$isBaraakadOrder): ?>
                <?php $detailItem('Water Charge', number_format((float)($viewOrder['water_charge_to_customer'] ?? 0), 2)); ?>
            <?php endif; ?>
            <?php $detailItem('Delivery Charge', number_format((float)($viewOrder['delivery_charge_to_customer'] ?? 0), 2)); ?>
            <?php $detailItem('Total Charge', number_format((float)($viewOrder['customer_total_charge'] ?? 0), 2)); ?>
        </div>
        <div class="order-full-detail-panel">
            <h4>Address & Notes</h4>
            <?php $detailItem('Address From', htmlspecialchars(ui_clean_address($viewOrder['from_region'], $viewOrder['from_district'], $viewOrder['delivery_address']))); ?>
            <?php $detailItem('Address To', htmlspecialchars(ui_clean_address($viewOrder['to_region'], $viewOrder['to_district'], $viewOrder['delivery_to']))); ?>
            <?php $detailItem('Landmark', htmlspecialchars((string)($viewOrder['landmark'] ?? '-'))); ?>
            <?php $detailItem('Customer Note', htmlspecialchars((string)($viewOrder['customer_note'] ?? '-'))); ?>
            <?php $detailItem('Admin Note', htmlspecialchars((string)($viewOrder['admin_note'] ?? '-'))); ?>
        </div>
    </div>
    <div class="order-full-detail-table-section">
        <h4>Driver Payout</h4>
        <table>
            <thead><tr><th>Assigned Driver</th><th>Driver Pay</th><th>Note</th></tr></thead>
            <tbody><tr>
                <td><?php echo htmlspecialchars((string)($viewOrder['driver_name'] ?? '-')); ?></td>
                <td><?php echo number_format((float)($viewOrder['driver_fee'] ?? 0), 2); ?></td>
                <td><span class="muted">Not included in customer total.</span></td>
            </tr></tbody>
        </table>
    </div>
    <?php if ($viewLogs): ?>
        <h4 class="order-full-timeline-title">Status Timeline</h4>
        <table>
            <thead><tr><th>Status</th><th>Note</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($viewLogs as $log): ?>
                    <tr>
                        <td><?php echo ui_status_badge((string)$log['status']); ?></td>
                        <td><?php echo htmlspecialchars((string)($log['notes'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars((string)$log['updated_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <h3><?php echo admin_is_driver() ? 'My Assigned Orders' : 'Recent Orders'; ?></h3>
    <table>
        <thead><tr><th>No</th><th>Customer</th><th>Created By</th><th>Type</th><th>Status</th><?php if (!admin_is_driver()): ?><th>Payment</th><th>Balance</th><?php endif; ?><th>Date</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach ($orders as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['order_no']); ?></td>
                    <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                    <td>
                        <?php if (($row['creator_role'] ?? 'Customer') === 'Customer'): ?>
                            <span class="status-badge info">Customer</span>
                        <?php else: ?>
                            <span class="status-badge success">Admin</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $row['order_type'] === 'Well' ? 'Ceel' : htmlspecialchars($row['order_type']); ?></td>
                    <td><?php echo ui_status_badge((string)$row['order_status']); ?></td>
                    <?php if (!admin_is_driver()): ?>
                        <td><?php echo ui_status_badge((string)$row['payment_status']); ?></td>
                        <td><?php echo htmlspecialchars((string)$row['balance_due']); ?></td>
                    <?php endif; ?>
                    <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                    <td>
                        <?php if (admin_is_driver()): ?>
                            <a class="action-text-btn" href="/biyo-system/admin/order_detail?order_id=<?php echo (int)$row['order_id']; ?>">Open Task</a>
                        <?php else: ?>
                            <?php
                            $isRejected = ($row['order_status'] === 'Rejected');
                            $isCancelled = ($row['order_status'] === 'Cancelled');
                            $isFlowReadOnly = in_array($row['order_status'], ['On Delivery', 'Completed'], true);
                            $flowUrl = '/biyo-system/admin/order_detail?order_id=' . (int)$row['order_id'] . ($isCancelled ? '&flow=1&step=2' : ($isFlowReadOnly ? '' : '&flow=1'));
                            $flowTitle = $isCancelled ? 'Reassign Driver' : ($isFlowReadOnly ? 'View Flow' : 'Complete Order');
                            $flowIcon = $isCancelled ? 'fi fi-rr-user-add' : ($isFlowReadOnly ? 'fi fi-rr-route' : 'fi fi-rr-checkbox');
                            ?>
                            <?php if (!$isRejected): ?>
                                <a class="action-btn pay order-flow-action" href="<?php echo htmlspecialchars($flowUrl); ?>" title="<?php echo htmlspecialchars($flowTitle); ?>" aria-label="<?php echo htmlspecialchars($flowTitle); ?>">
                                    <i class="<?php echo htmlspecialchars($flowIcon); ?>"></i>
                                </a>
                            <?php endif; ?>
                            <?php 
                            echo ui_action_icons(
                                '',
                                (!in_array($row['order_status'], ['Completed', 'Rejected', 'Cancelled'], true) ? '/biyo-system/admin/orders?edit=' . (int)$row['order_id'] : ''),
                                '/biyo-system/admin/orders?view=' . (int)$row['order_id']
                            );
                            ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?><tr><td colspan="<?php echo admin_is_driver() ? '8' : '10'; ?>">No orders found for selected filters.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>

<?php
$content = ob_get_clean();
$pageTitle = 'Orders';
$activePage = 'orders';
require __DIR__ . '/../includes/admin_layout.php';
?>





