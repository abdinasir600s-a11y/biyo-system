<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Vehicle Management (admin/vehicles.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa baabuurta/gawaariidda biyaha qaada (fleet).
 * Vehicle kasta wuxuu ku xiran yahay tanker_type (nooca gaari).
 * 
 * SHAQADA:
 * 1. CRUD: Create, Update, Delete vehicles
 * 2. Tanker Type Link: Vehicle kasta wuxuu leeyahay tanker type
 *    (capacity, driver fee, etc.)
 * 3. Driver Assignment: driver_details â†’ default_vehicle_id
 * 4. Status: Active, Maintenance, Inactive
 * 5. Search/Filter: Plate number, tanker type, status
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_vehicle']) && ctype_digit($_POST['vehicle_id'] ?? '')) {
    try {
        $vehicleId = (int)$_POST['vehicle_id'];
        $plateNo = trim((string)($_POST['plate_no'] ?? ''));
        if ($plateNo === '') {
            throw new RuntimeException('Plate number is required.');
        }
        $dup = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE LOWER(TRIM(plate_no)) = LOWER(TRIM(?)) AND vehicle_id <> ? LIMIT 1");
        $dup->execute([$plateNo, $vehicleId]);
        if ($dup->fetchColumn()) {
            throw new RuntimeException('Plate number already exists.');
        }
        $status = in_array(($_POST['status'] ?? 'Active'), ['Active', 'Maintenance', 'Inactive'], true) ? $_POST['status'] : 'Active';
        $stmt = $pdo->prepare("UPDATE vehicles SET plate_no=?, tanker_type_id=?, model=?, status=? WHERE vehicle_id=?");
        $stmt->execute([$plateNo, (int)$_POST['tanker_type_id'], $_POST['model'] ?: null, $status, $vehicleId]);
        admin_set_flash('success', 'Vehicle updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/vehicles');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM vehicles WHERE vehicle_id = ?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'Vehicle deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/vehicles');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_vehicle'])) {
    try {
        $plateNo = trim((string)($_POST['plate_no'] ?? ''));
        if ($plateNo === '') {
            throw new RuntimeException('Plate number is required.');
        }
        $dup = $pdo->prepare("SELECT vehicle_id FROM vehicles WHERE LOWER(TRIM(plate_no)) = LOWER(TRIM(?)) LIMIT 1");
        $dup->execute([$plateNo]);
        if ($dup->fetchColumn()) {
            throw new RuntimeException('Plate number already exists.');
        }
        $stmt = $pdo->prepare("INSERT INTO vehicles (plate_no, tanker_type_id, model, status) VALUES (?, ?, ?, 'Active')");
        $stmt->execute([$plateNo, (int)$_POST['tanker_type_id'], $_POST['model'] ?: null]);
        admin_set_flash('success', 'Vehicle created.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/vehicles');
    exit();
}

$types = $pdo->query("SELECT tanker_type_id, tanker_name FROM tanker_types ORDER BY tanker_name")->fetchAll();
$typeOptions = ['' => 'Select type']; foreach ($types as $t) { $typeOptions[$t['tanker_type_id']] = $t['tanker_name']; }
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') { $where[] = "(v.plate_no LIKE ? OR t.tanker_name LIKE ?)"; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
$busyCondition = "EXISTS (
    SELECT 1
    FROM orders bo
    WHERE bo.vehicle_id = v.vehicle_id
      AND bo.deleted_at IS NULL
      AND bo.order_status NOT IN ('Completed','Cancelled','Rejected')
)";
if ($statusFilter === 'Busy') {
    $where[] = $busyCondition;
} elseif ($statusFilter === 'Active') {
    $where[] = "v.status = 'Active' AND NOT {$busyCondition}";
} elseif ($statusFilter !== '') {
    $where[] = "v.status = ?";
    $params[] = $statusFilter;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles v JOIN tanker_types t ON t.tanker_type_id=v.tanker_type_id $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$rowsStmt = $pdo->prepare("
    SELECT v.vehicle_id, v.plate_no, v.model, v.status, t.tanker_name,
        (
            SELECT o.order_no
            FROM orders o
            WHERE o.vehicle_id = v.vehicle_id
              AND o.deleted_at IS NULL
              AND o.order_status NOT IN ('Completed','Cancelled','Rejected')
            ORDER BY o.order_id DESC
            LIMIT 1
        ) AS busy_order_no,
        (
            SELECT o.order_status
            FROM orders o
            WHERE o.vehicle_id = v.vehicle_id
              AND o.deleted_at IS NULL
              AND o.order_status NOT IN ('Completed','Cancelled','Rejected')
            ORDER BY o.order_id DESC
            LIMIT 1
        ) AS busy_order_status
    FROM vehicles v 
    JOIN tanker_types t ON t.tanker_type_id = v.tanker_type_id
    $sqlWhere 
    ORDER BY v.vehicle_id DESC 
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();
$activeCount = (int)$pdo->query("
    SELECT COUNT(*)
    FROM vehicles v
    WHERE v.status='Active'
      AND NOT {$busyCondition}
")->fetchColumn();
$maintCount = (int)$pdo->query("SELECT COUNT(*) FROM vehicles WHERE status='Maintenance'")->fetchColumn();
$inactiveCount = (int)$pdo->query("SELECT COUNT(*) FROM vehicles WHERE status='Inactive'")->fetchColumn();
$busyCount = (int)$pdo->query("
    SELECT COUNT(*)
    FROM vehicles v
    WHERE {$busyCondition}
")->fetchColumn();

$viewVehicle = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("
        SELECT v.*, t.tanker_name,
            (
                SELECT o.order_no
                FROM orders o
                WHERE o.vehicle_id = v.vehicle_id
                  AND o.deleted_at IS NULL
                  AND o.order_status NOT IN ('Completed','Cancelled','Rejected')
                ORDER BY o.order_id DESC
                LIMIT 1
            ) AS busy_order_no,
            (
                SELECT o.order_status
                FROM orders o
                WHERE o.vehicle_id = v.vehicle_id
                  AND o.deleted_at IS NULL
                  AND o.order_status NOT IN ('Completed','Cancelled','Rejected')
                ORDER BY o.order_id DESC
                LIMIT 1
            ) AS busy_order_status
        FROM vehicles v
        JOIN tanker_types t ON t.tanker_type_id = v.tanker_type_id
        WHERE v.vehicle_id = ?
    ");
    $s->execute([(int)$_GET['view']]);
    $viewVehicle = $s->fetch();
}
$editVehicle = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM vehicles WHERE vehicle_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editVehicle = $s->fetch();
}
$vehiclePlateRows = $pdo->query("SELECT vehicle_id, plate_no FROM vehicles ORDER BY plate_no")->fetchAll();
$vehiclePlateMap = [];
foreach ($vehiclePlateRows as $plateRow) {
    $vehiclePlateMap[] = [
        'vehicle_id' => (int)$plateRow['vehicle_id'],
        'plate_no' => (string)$plateRow['plate_no'],
        'plate_key' => strtolower(trim((string)$plateRow['plate_no'])),
    ];
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-badge-check', 'value' => $activeCount, 'label' => 'Active', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $inactiveCount, 'label' => 'Inactive', 'color' => 'c4'],
    ['icon' => 'fi fi-rr-settings-sliders', 'value' => $maintCount, 'label' => 'Maintenance', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-truck-moving', 'value' => $busyCount, 'label' => 'Busy', 'color' => 'c5'],
]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="vehicleModal">New Vehicle</button></div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_input('search','Search','text',$search,'plate/type',false); ?>
<?php echo ui_select('status','Status',[''=>'All','Active'=>'Active','Inactive'=>'Inactive','Maintenance'=>'Maintenance','Busy'=>'Busy'],$statusFilter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form></section>
<?php if ($viewVehicle): ?>
<section class="card"><h3>Vehicle Details</h3><table><tbody>
<tr><th>Plate</th><td><?php echo htmlspecialchars($viewVehicle['plate_no']); ?></td><th>Model</th><td><?php echo htmlspecialchars($viewVehicle['model'] ?? '-'); ?></td></tr>
<?php $viewIsBusy = !empty($viewVehicle['busy_order_no']); ?>
<tr><th>Status</th><td><?php echo ui_status_badge($viewIsBusy ? 'Busy' : (string)$viewVehicle['status']); ?></td><th>Tanker Type</th><td><?php echo htmlspecialchars($viewVehicle['tanker_name']); ?></td></tr>
<?php if ($viewIsBusy): ?>
<tr><th>Current Job</th><td colspan="3"><?php echo htmlspecialchars($viewVehicle['busy_order_no'] . ' / ' . $viewVehicle['busy_order_status']); ?></td></tr>
<?php endif; ?>
</tbody></table></section>
<?php endif; ?>
<?php if ($editVehicle): ?>
<section class="card"><h3>Edit Vehicle</h3><form class="ui-form vehicle-form" method="POST" data-current-vehicle-id="<?php echo (int)$editVehicle['vehicle_id']; ?>">
<input type="hidden" name="vehicle_id" value="<?php echo (int)$editVehicle['vehicle_id']; ?>">
<?php echo ui_input('plate_no', 'Plate Number', 'text', $editVehicle['plate_no']); ?>
<?php echo ui_select('tanker_type_id', 'Tanker Type', $typeOptions, (string)$editVehicle['tanker_type_id']); ?>
<?php echo ui_input('model', 'Model', 'text', $editVehicle['model'] ?? '', 'optional', false); ?>
<?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Maintenance' => 'Maintenance', 'Inactive' => 'Inactive'], $editVehicle['status'] ?? 'Active'); ?>
<div class="ui-full"><?php echo ui_button('Update Vehicle', 'update_vehicle'); ?></div>
</form></section>
<?php endif; ?>
<div id="vehicleModal" class="modal-backdrop"><div class="modal-card">
    <div class="modal-head"><h3>New Vehicle</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
    <form class="ui-form vehicle-form" method="POST" data-current-vehicle-id="">
        <?php echo ui_input('plate_no', 'Plate Number'); ?>
        <?php echo ui_select('tanker_type_id', 'Tanker Type', $typeOptions); ?>
        <?php echo ui_input('model', 'Model', 'text', '', 'optional', false); ?>
        <div class="ui-full"><?php echo ui_button('Save Vehicle', 'create_vehicle'); ?></div>
    </form>
</div></div>
<div id="vehicleValidationDialog" class="validation-dialog-backdrop" aria-hidden="true">
    <div class="validation-dialog-card" role="dialog" aria-modal="true" aria-labelledby="vehicleValidationTitle">
        <div class="validation-dialog-icon"><i class="fi fi-rr-triangle-warning"></i></div>
        <div class="validation-dialog-body">
            <h3 id="vehicleValidationTitle">Plate Number Warning</h3>
            <p id="vehicleValidationMessage">Plate number-kan hore ayuu u jiraa.</p>
        </div>
        <div class="validation-dialog-actions">
            <button type="button" class="ui-btn" id="vehicleValidationOk">OK</button>
        </div>
    </div>
</div>
<section class="card"><h3>Vehicles</h3>
<table><thead><tr><th>Plate</th><th>Type</th><th>Model</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<?php $isBusy = !empty($r['busy_order_no']); ?>
<td><?php echo htmlspecialchars($r['plate_no']); ?></td><td><?php echo htmlspecialchars($r['tanker_name']); ?></td><td><?php echo htmlspecialchars($r['model'] ?? '-'); ?></td><td><?php echo ui_status_badge($isBusy ? 'Busy' : (string)$r['status']); ?></td>
                <td>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/vehicles?edit=' . (int)$r['vehicle_id'],
                        '/biyo-system/admin/vehicles?view=' . (int)$r['vehicle_id']
                    ); 
                    ?>
                </td>
</tr><?php endforeach; ?>
</tbody></table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const vehiclePlates = <?php echo json_encode($vehiclePlateMap); ?>;
    const dialog = document.getElementById('vehicleValidationDialog');
    const message = document.getElementById('vehicleValidationMessage');
    const okButton = document.getElementById('vehicleValidationOk');
    let focusTarget = null;

    const normalizePlate = (value) => String(value || '').trim().toLowerCase();

    const showVehicleDialog = (text, target = null) => {
        if (!dialog || !message) return;
        message.textContent = text;
        focusTarget = target;
        dialog.classList.add('show');
        dialog.setAttribute('aria-hidden', 'false');
        okButton?.focus();
    };

    const closeVehicleDialog = () => {
        if (!dialog) return;
        dialog.classList.remove('show');
        dialog.setAttribute('aria-hidden', 'true');
        if (focusTarget) {
            focusTarget.focus();
            focusTarget = null;
        }
    };

    okButton?.addEventListener('click', closeVehicleDialog);
    dialog?.addEventListener('click', (event) => {
        if (event.target === dialog) closeVehicleDialog();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && dialog?.classList.contains('show')) closeVehicleDialog();
    });

    document.querySelectorAll('.vehicle-form').forEach((form) => {
        const plateInput = form.querySelector('input[name="plate_no"]');
        const currentId = String(form.dataset.currentVehicleId || '');
        if (!plateInput) return;

        const validatePlate = (showWarning = false) => {
            const plateKey = normalizePlate(plateInput.value);
            if (!plateKey) return true;
            const duplicate = vehiclePlates.find((item) => item.plate_key === plateKey && String(item.vehicle_id) !== currentId);
            if (duplicate) {
                if (showWarning) {
                    showVehicleDialog('Plate number "' + duplicate.plate_no + '" hore ayuu database-ka ugu jiraa. Fadlan geli plate number kale.', plateInput);
                }
                return false;
            }
            return true;
        };

        plateInput.addEventListener('change', () => validatePlate(true));
        form.addEventListener('submit', (event) => {
            if (!validatePlate(true)) {
                event.preventDefault();
            }
        });
    });
});
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Vehicles';
$activePage = 'vehicles';
require __DIR__ . '/../includes/admin_layout.php';
?>

