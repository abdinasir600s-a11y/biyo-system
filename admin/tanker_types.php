<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Tanker Types (admin/tanker_types.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa noocyada gaadiidka biyaha qaada (tanker configuration).
 * Nooc kasta wuxuu qeexayaa:
 * - tanker_name: Magaca nooca (e.g., "Small Tanker", "Big Tanker")
 * - capacity_fuusto: Tirada fuusto-yada uu qaadi karo
 * 
 * SHAQADA:
 * 1. CRUD: Create, Read, Update, Delete tanker types
 * 2. Capacity: Tirada fuusto (fuusto = biyo barrel)
 * 3. Summary: Active/Inactive counts, Max capacity
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

function tanker_type_duplicate(PDO $pdo, string $name, int $capacity, ?int $excludeId = null): ?string {
    $name = trim($name);
    if ($excludeId) {
        $stmt = $pdo->prepare("
            SELECT tanker_name, capacity_fuusto
            FROM tanker_types
            WHERE tanker_type_id <> ?
              AND (LOWER(TRIM(tanker_name)) = LOWER(TRIM(?)) OR capacity_fuusto = ?)
            LIMIT 1
        ");
        $stmt->execute([$excludeId, $name, $capacity]);
    } else {
        $stmt = $pdo->prepare("
            SELECT tanker_name, capacity_fuusto
            FROM tanker_types
            WHERE LOWER(TRIM(tanker_name)) = LOWER(TRIM(?)) OR capacity_fuusto = ?
            LIMIT 1
        ");
        $stmt->execute([$name, $capacity]);
    }
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    if (strcasecmp(trim((string)$row['tanker_name']), $name) === 0) {
        return 'Tanker type name already exists.';
    }
    return 'A tanker type with this capacity already exists.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_type']) && ctype_digit($_POST['tanker_type_id'] ?? '')) {
    try {
        $name = trim((string)($_POST['tanker_name'] ?? ''));
        $capacityRaw = trim((string)($_POST['capacity_fuusto'] ?? ''));
        if (!preg_match('/^[1-9][0-9]*$/', $capacityRaw) || (int)$capacityRaw < 5) {
            throw new RuntimeException('Capacity must be a whole number of 5 or greater.');
        }
        $capacity = (int)$capacityRaw;
        if ($name === '') { throw new RuntimeException('Tanker name is required.'); }
        $duplicateMessage = tanker_type_duplicate($pdo, $name, $capacity, (int)$_POST['tanker_type_id']);
        if ($duplicateMessage) {
            throw new RuntimeException($duplicateMessage);
        }
        $status = in_array(($_POST['status'] ?? 'Active'), ['Active', 'Inactive'], true) ? $_POST['status'] : 'Active';
        $stmt = $pdo->prepare("UPDATE tanker_types SET tanker_name=?, capacity_fuusto=?, status=? WHERE tanker_type_id=?");
        $stmt->execute([$name, $capacity, $status, (int)$_POST['tanker_type_id']]);
        admin_set_flash('success', 'Tanker type updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/tanker_types');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM tanker_types WHERE tanker_type_id = ?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'Tanker type deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/tanker_types');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_type'])) {
    try {
        $name = trim((string)($_POST['tanker_name'] ?? ''));
        $capacityRaw = trim((string)($_POST['capacity_fuusto'] ?? ''));
        if (!preg_match('/^[1-9][0-9]*$/', $capacityRaw) || (int)$capacityRaw < 5) {
            throw new RuntimeException('Capacity must be a whole number of 5 or greater.');
        }
        $capacity = (int)$capacityRaw;
        if ($name === '') { throw new RuntimeException('Tanker name is required.'); }
        $duplicateMessage = tanker_type_duplicate($pdo, $name, $capacity);
        if ($duplicateMessage) {
            throw new RuntimeException($duplicateMessage);
        }
        $stmt = $pdo->prepare("INSERT INTO tanker_types (tanker_name, capacity_fuusto, default_driver_fee, status) VALUES (?, ?, 0, 'Active')");
        $stmt->execute([$name, $capacity]);
        admin_set_flash('success', 'Tanker type created.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/tanker_types');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') { $where[] = "tanker_name LIKE ?"; $params[] = '%' . $search . '%'; }
if ($statusFilter !== '') { $where[] = "status = ?"; $params[] = $statusFilter; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tanker_types $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$rowsStmt = $pdo->prepare("SELECT tanker_type_id, tanker_name, capacity_fuusto, status FROM tanker_types $sqlWhere ORDER BY tanker_type_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM tanker_types WHERE status='Active'")->fetchColumn();
$inactiveCount = (int)$pdo->query("SELECT COUNT(*) FROM tanker_types WHERE status='Inactive'")->fetchColumn();
$maxCapacity = (int)$pdo->query("SELECT COALESCE(MAX(capacity_fuusto),0) FROM tanker_types")->fetchColumn();
$allTypes = $pdo->query("SELECT tanker_type_id, tanker_name, capacity_fuusto FROM tanker_types")->fetchAll();

$viewType = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM tanker_types WHERE tanker_type_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewType = $s->fetch();
}
$editType = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM tanker_types WHERE tanker_type_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editType = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-truck-side', 'value' => count($rows), 'label' => 'Tanker Types', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $activeCount, 'label' => 'Active', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $inactiveCount, 'label' => 'Inactive', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-resize', 'value' => $maxCapacity, 'label' => 'Max Capacity', 'color' => 'c4'],
]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="typeModal">New Type</button></div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_input('search','Search','text',$search,'name',false); ?>
<?php echo ui_select('status','Status',[''=>'All','Active'=>'Active','Inactive'=>'Inactive'],$statusFilter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form></section>
<?php if ($viewType): ?>
<section class="card"><h3>Tanker Type Details</h3><table><tbody>
<tr><th>Name</th><td><?php echo htmlspecialchars($viewType['tanker_name']); ?></td><th>Status</th><td><?php echo htmlspecialchars($viewType['status']); ?></td></tr>
<tr><th>Capacity</th><td><?php echo (int)$viewType['capacity_fuusto']; ?></td><th>Status</th><td><?php echo htmlspecialchars((string)$viewType['status']); ?></td></tr>
</tbody></table></section>
<?php endif; ?>
<?php if ($editType): ?>
<section class="card"><h3>Edit Tanker Type</h3><form class="ui-form tanker-type-form" method="POST" data-current-tanker-type-id="<?php echo (int)$editType['tanker_type_id']; ?>">
<input type="hidden" name="tanker_type_id" value="<?php echo (int)$editType['tanker_type_id']; ?>">
<?php echo ui_input('tanker_name', 'Tanker Name', 'text', $editType['tanker_name']); ?>
<?php echo ui_input('capacity_fuusto', 'Capacity (Fuusto)', 'text', (string)$editType['capacity_fuusto'], '5 or greater', true, 'js-tanker-capacity', ['inputmode' => 'numeric', 'pattern' => '(?:[5-9]|[1-9][0-9]+)']); ?>
<?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $editType['status'] ?? 'Active'); ?>
<div class="ui-full"><?php echo ui_button('Update Type', 'update_type'); ?></div>
</form></section>
<?php endif; ?>
<div id="typeModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head"><h3>New Tanker Type</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
        <form class="ui-form tanker-type-form" method="POST" data-current-tanker-type-id="">
            <?php echo ui_input('tanker_name', 'Tanker Name'); ?>
            <?php echo ui_input('capacity_fuusto', 'Capacity (Fuusto)', 'text', '', '5 or greater', true, 'js-tanker-capacity', ['inputmode' => 'numeric', 'pattern' => '(?:[5-9]|[1-9][0-9]+)']); ?>
            <div class="ui-full"><?php echo ui_button('Save Type', 'create_type'); ?></div>
        </form>
    </div>
</div>
<div id="tankerValidationDialog" class="validation-dialog-backdrop" aria-hidden="true">
    <div class="validation-dialog-card" role="dialog" aria-modal="true" aria-labelledby="tankerValidationTitle">
        <div class="validation-dialog-icon"><i class="fi fi-rr-triangle-warning"></i></div>
        <div class="validation-dialog-body">
            <h3 id="tankerValidationTitle">Duplicate Tanker Type</h3>
            <p id="tankerValidationMessage">This tanker type already exists.</p>
        </div>
        <div class="validation-dialog-actions">
            <button type="button" class="ui-btn" id="tankerValidationOk">OK</button>
        </div>
    </div>
</div>
<section class="card">
    <h3>Tanker Types</h3>
    <table>
        <thead><tr><th>Name</th><th>Capacity</th><th>Status</th><th>Action</th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?><tr>
            <td><?php echo htmlspecialchars($r['tanker_name']); ?></td>
            <td><?php echo (int)$r['capacity_fuusto']; ?></td>
            <td><?php echo ui_status_badge((string)$r['status']); ?></td>
            <td>
                <?php 
                echo ui_action_icons(
                    '',
                    '/biyo-system/admin/tanker_types?edit=' . (int)$r['tanker_type_id'],
                    '/biyo-system/admin/tanker_types?view=' . (int)$r['tanker_type_id']
                ); 
                ?>
            </td>
        </tr><?php endforeach; ?></tbody>
    </table>
</section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Tanker Types';
$activePage = 'tanker_types';
require __DIR__ . '/../includes/admin_layout.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const tankerTypes = <?php echo json_encode(array_map(static function ($type) {
        return [
            'id' => (int)$type['tanker_type_id'],
            'name' => strtolower(trim((string)$type['tanker_name'])),
            'capacity' => (int)$type['capacity_fuusto'],
        ];
    }, $allTypes), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const dialog = document.getElementById('tankerValidationDialog');
    const message = document.getElementById('tankerValidationMessage');
    const ok = document.getElementById('tankerValidationOk');
    let focusTarget = null;

    const showDialog = (text, target = null) => {
        if (!dialog || !message) return;
        message.textContent = text;
        focusTarget = target;
        dialog.classList.add('show');
        dialog.setAttribute('aria-hidden', 'false');
        if (ok) ok.focus();
    };

    const closeDialog = () => {
        if (!dialog) return;
        dialog.classList.remove('show');
        dialog.setAttribute('aria-hidden', 'true');
        if (focusTarget) {
            focusTarget.focus();
            focusTarget = null;
        }
    };

    if (ok) ok.addEventListener('click', closeDialog);
    if (dialog) {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeDialog();
        });
    }

    document.querySelectorAll('.tanker-type-form').forEach((form) => {
        const liveCapacityInput = form.querySelector('input[name="capacity_fuusto"]');
        liveCapacityInput?.addEventListener('input', () => {
            liveCapacityInput.value = liveCapacityInput.value.replace(/[^0-9]/g, '');
            const valid = /^[1-9][0-9]*$/.test(liveCapacityInput.value) && Number(liveCapacityInput.value) >= 5;
            liveCapacityInput.setCustomValidity(
                liveCapacityInput.value !== '' && !valid
                    ? 'Enter a whole capacity of 5 or greater.'
                    : ''
            );
        });
        form.addEventListener('submit', (event) => {
            const currentId = Number(form.dataset.currentTankerTypeId || 0);
            const nameInput = form.querySelector('input[name="tanker_name"]');
            const capacityInput = form.querySelector('input[name="capacity_fuusto"]');
            const name = (nameInput?.value || '').trim().toLowerCase();
            const capacity = Number(capacityInput?.value || 0);
            if (!/^[1-9][0-9]*$/.test(capacityInput?.value || '') || capacity < 5) {
                event.preventDefault();
                capacityInput.setCustomValidity('Enter a whole capacity of 5 or greater.');
                capacityInput.reportValidity();
                capacityInput.focus();
                return;
            }
            capacityInput.setCustomValidity('');
            const duplicate = tankerTypes.find((type) => type.id !== currentId && (type.name === name || type.capacity === capacity));
            if (duplicate) {
                event.preventDefault();
                const text = duplicate.name === name
                    ? 'Tanker type name-kan hore ayuu u jiraa. Fadlan dooro magac kale.'
                    : 'Capacity-gaas hore ayuu u jiraa. Fadlan dooro capacity kale.';
                showDialog(text, duplicate.name === name ? nameInput : capacityInput);
            }
        });
    });
});
</script>

