<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Water Sources (admin/sources.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa ilaha biyaha (water sources).
 * Labo nooc ayaa jira:
 * - Well (Ceel): Biyaha ceelka laga soo qaado (purchase source)
 * - Baraakad: Kayd/barkadda biyaha (storage/distribution)
 * 
 * SHAQADA:
 * 1. UPDATE: Source details beddelka
 * 2. DELETE: Source tirtiritaan (fails if used by orders)
 * 3. CREATE: Source cusub + water_source_stock row auto-create
 * 4. Validation: Baraakad waxay u baahan tahay owner_name
 * 5. Search/Filter: name, owner, location, status
 * 6. Summary: Wells count, Baraakad count, Inactive count
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_source']) && ctype_digit($_POST['water_source_id'] ?? '')) {
    try {
        foreach (['source_type', 'source_name', 'owner_name', 'location', 'contact_phone'] as $requiredField) {
            if (trim((string)($_POST[$requiredField] ?? '')) === '') {
                throw new RuntimeException('Source type, source name, owner, location, and contact phone are required.');
            }
        }
        $status = in_array(($_POST['status'] ?? 'Active'), ['Active', 'Inactive'], true) ? $_POST['status'] : 'Active';
        $stmt = $pdo->prepare("UPDATE water_sources SET source_type=?, source_name=?, owner_name=?, location=?, contact_phone=?, notes=?, status=? WHERE water_source_id=?");
        $stmt->execute([
            $_POST['source_type'],
            $_POST['source_name'],
            $_POST['owner_name'],
            $_POST['location'],
            $_POST['contact_phone'],
            $_POST['notes'] ?: null,
            $status,
            (int)$_POST['water_source_id']
        ]);
        admin_set_flash('success', 'Source updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/sources');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM water_sources WHERE water_source_id = ?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'Source deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: source may be used by orders.');
    }
    header('Location: /biyo-system/admin/sources');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_source'])) {
    try {
        foreach (['source_type', 'source_name', 'owner_name', 'location', 'contact_phone'] as $requiredField) {
            if (trim((string)($_POST[$requiredField] ?? '')) === '') {
                throw new RuntimeException('Source type, source name, owner, location, and contact phone are required.');
            }
        }
        $stmt = $pdo->prepare("
            INSERT INTO water_sources (source_type, source_name, owner_name, location, contact_phone, notes)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $_POST['source_type'],
            $_POST['source_name'],
            $_POST['owner_name'],
            $_POST['location'],
            $_POST['contact_phone'],
            $_POST['notes'] ?: null
        ]);
        $newSourceId = (int)$pdo->lastInsertId();
        try {
            admin_ensure_water_source_stock_row($pdo, $newSourceId);
        } catch (Throwable $e) {
            // water_source_stock table may not exist if unified migration was not run yet
        }
        admin_set_flash('success', 'Water source created.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Water source failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/sources');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(ws.source_name LIKE ? OR ws.owner_name LIKE ? OR ws.location LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $where[] = "ws.status = ?";
    $params[] = $statusFilter;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM water_sources ws $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$sourcesStmt = $pdo->prepare("SELECT ws.water_source_id, ws.source_type, ws.source_name, ws.owner_name, ws.location, ws.status FROM water_sources ws $sqlWhere ORDER BY ws.water_source_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$sourcesStmt->execute($params);
$sources = $sourcesStmt->fetchAll();

$sourceCount = (int)$pdo->query("SELECT COUNT(*) FROM water_sources")->fetchColumn();
$wellCount = (int)$pdo->query("SELECT COUNT(*) FROM water_sources WHERE source_type='Well'")->fetchColumn();
$baraakadCount = (int)$pdo->query("SELECT COUNT(*) FROM water_sources WHERE source_type='Baraakad'")->fetchColumn();
$inactiveCount = (int)$pdo->query("SELECT COUNT(*) FROM water_sources WHERE status='Inactive'")->fetchColumn();

$viewSource = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM water_sources WHERE water_source_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewSource = $s->fetch();
}
$editSource = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM water_sources WHERE water_source_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editSource = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-water', 'value' => $sourceCount, 'label' => 'Total Sources', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-droplet', 'value' => $wellCount, 'label' => 'Ceelal', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-reservoir', 'value' => $baraakadCount, 'label' => 'Baraakad', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $inactiveCount, 'label' => 'Inactive', 'color' => 'c4'],
]);
?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="sourceModal">New Source</button>
</div>
<section class="card">
<form class="ui-form" method="GET">
<?php echo ui_input('search', 'Search', 'text', $search, 'name/owner/location', false); ?>
<?php echo ui_select('status', 'Status', ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'], $statusFilter, false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
</form>
</section>
<?php if ($viewSource): ?>
<section class="card"><h3>Source Details</h3><table><tbody>
<tr><th>Name</th><td><?php echo htmlspecialchars($viewSource['source_name']); ?></td><th>Type</th><td><?php echo $viewSource['source_type'] === 'Well' ? 'Ceel' : htmlspecialchars($viewSource['source_type']); ?></td></tr>
<tr><th>Owner</th><td><?php echo htmlspecialchars($viewSource['owner_name'] ?? '-'); ?></td><th>Phone</th><td><?php echo htmlspecialchars($viewSource['contact_phone'] ?? '-'); ?></td></tr>
<tr><th>Location</th><td colspan="3"><?php echo htmlspecialchars($viewSource['location'] ?? '-'); ?></td></tr>
</tbody></table></section>
<?php endif; ?>
<?php if ($editSource): ?>
<section class="card"><h3>Edit Source</h3><form class="ui-form" method="POST">
<input type="hidden" name="water_source_id" value="<?php echo (int)$editSource['water_source_id']; ?>">
<?php echo ui_select('source_type', 'Source Type', ['Well' => 'Ceel', 'Baraakad' => 'Baraakad'], $editSource['source_type']); ?>
<?php echo ui_input('source_name', 'Source Name', 'text', $editSource['source_name'], 'e.g. Ceelka Wardhiigley'); ?>
<?php echo ui_input('owner_name', 'Owner Name', 'text', $editSource['owner_name'] ?? '', 'owner/contact person'); ?>
<?php echo ui_input('location', 'Location', 'text', $editSource['location'] ?? '', 'source location'); ?>
<?php echo ui_input('contact_phone', 'Contact Phone', 'text', $editSource['contact_phone'] ?? '', '061xxxxxxx'); ?>
<?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $editSource['status'] ?? 'Active'); ?>
<?php echo ui_input('notes', 'Notes', 'text', $editSource['notes'] ?? '', 'optional', false); ?>
<div class="ui-full"><?php echo ui_button('Update Source', 'update_source'); ?></div>
</form></section>
<?php endif; ?>

<div id="sourceModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>New Source</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <?php echo ui_select('source_type', 'Source Type', ['Well' => 'Ceel', 'Baraakad' => 'Baraakad'], 'Well'); ?>
            <?php echo ui_input('source_name', 'Source Name', 'text', '', 'e.g. Ceelka Wardhiigley'); ?>
            <?php echo ui_input('owner_name', 'Owner Name', 'text', '', 'owner/contact person'); ?>
            <?php echo ui_input('location', 'Location', 'text', '', 'source location'); ?>
            <?php echo ui_input('contact_phone', 'Contact Phone', 'text', '', '061xxxxxxx'); ?>
            <?php echo ui_input('notes', 'Notes', 'text', '', 'optional', false); ?>
            <div class="ui-full"><?php echo ui_button('Save Source', 'create_source'); ?></div>
        </form>
    </div>
</div>

<section class="card">
    <h3>Water Sources</h3>
    <table>
        <thead><tr><th>Type</th><th>Name</th><th>Owner</th><th>Location</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($sources as $row): ?>
            <tr>
                <td><?php echo $row['source_type'] === 'Well' ? 'Ceel' : htmlspecialchars($row['source_type']); ?></td>
                <td><?php echo htmlspecialchars($row['source_name']); ?></td>
                <td><?php echo htmlspecialchars($row['owner_name'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars($row['location'] ?? '-'); ?></td>
                <td><?php echo ui_status_badge((string)$row['status']); ?></td>
                <td>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/sources?edit=' . (int)$row['water_source_id'],
                        '/biyo-system/admin/sources?view=' . (int)$row['water_source_id']
                    ); 
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$sources): ?>
            <tr><td colspan="6">No sources found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Water Sources';
$activePage = 'sources';
require __DIR__ . '/../includes/admin_layout.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const numericInputs = document.querySelectorAll('input[name="contact_phone"]');
    numericInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            const val = e.target.value;
            const cleaned = val.replace(/[^0-9]/g, '');
            if (val !== cleaned) {
                e.target.value = cleaned;
            }
        });
    });
});
</script>

