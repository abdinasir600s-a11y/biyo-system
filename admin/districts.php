<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Districts Management (admin/districts.php)
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_district'])) {
    try {
        $name = trim($_POST['district_name']);
        $regionId = (int)$_POST['region_id'];
        if ($name === '') throw new RuntimeException('District name is required.');
        if (preg_match('/[0-9]/', $name)) throw new RuntimeException('District name must not contain numbers.');
        if ($regionId <= 0) throw new RuntimeException('Please select a region.');
        
        $stmt = $pdo->prepare("INSERT INTO districts (region_id, district_name) VALUES (?, ?)");
        $stmt->execute([$regionId, $name]);
        admin_set_flash('success', 'District created.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/districts');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_district'])) {
    try {
        $id = (int)$_POST['district_id'];
        $name = trim($_POST['district_name']);
        $regionId = (int)$_POST['region_id'];
        if ($name === '') throw new RuntimeException('District name is required.');
        if (preg_match('/[0-9]/', $name)) throw new RuntimeException('District name must not contain numbers.');
        if ($regionId <= 0) throw new RuntimeException('Please select a region.');

        $stmt = $pdo->prepare("UPDATE districts SET region_id=?, district_name=? WHERE district_id=?");
        $stmt->execute([$regionId, $name, $id]);
        admin_set_flash('success', 'District updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/districts');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM districts WHERE district_id = ?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'District deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/districts');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$regionFilter = (int)($_GET['region_id'] ?? 0);
$districtFilter = (int)($_GET['district_id'] ?? 0);

$where = [];
$params = [];
if ($search !== '') { $where[] = "d.district_name LIKE ?"; $params[] = '%' . $search . '%'; }
if ($districtFilter > 0) {
    $where[] = "d.district_id = ?";
    $params[] = $districtFilter;
} elseif ($regionFilter > 0) {
    $where[] = "d.region_id = ?";
    $params[] = $regionFilter;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM districts d $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$allDistricts = $pdo->query("SELECT * FROM districts ORDER BY district_name ASC")->fetchAll();
$districtsByRegion = [];
foreach ($allDistricts as $ad) {
    $districtsByRegion[(string)$ad['region_id']][] = [
        'district_id' => $ad['district_id'],
        'district_name' => $ad['district_name']
    ];
}

$rowsStmt = $pdo->prepare("
    SELECT d.*, r.region_name 
    FROM districts d 
    JOIN regions r ON r.region_id = d.region_id 
    $sqlWhere 
    ORDER BY d.district_id DESC 
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$regions = $pdo->query("SELECT * FROM regions ORDER BY region_name")->fetchAll();
$regionOptions = ['' => 'Select Region'];
foreach ($regions as $reg) {
    $regionOptions[$reg['region_id']] = $reg['region_name'];
}

$editDistrict = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM districts WHERE district_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editDistrict = $s->fetch();
}

$viewDistrict = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT d.*, r.region_name FROM districts d JOIN regions r ON r.region_id=d.region_id WHERE d.district_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewDistrict = $s->fetch();
}

ob_start(); 
ui_location_map($districtsByRegion ?? []);
?>
<?php
$totalRegions = $pdo->query("SELECT COUNT(*) FROM regions")->fetchColumn();
$totalDistricts = $pdo->query("SELECT COUNT(*) FROM districts")->fetchColumn();
$avgDistricts = $totalRegions > 0 ? ($totalDistricts / $totalRegions) : 0;
$recentDistricts = $pdo->query("SELECT COUNT(*) FROM districts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
?>

<div class="summary-grid">
    <div class="summary-card">
        <div class="summary-icon c1"><i class="fi fi-rr-map-marker"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$totalDistricts); ?></strong>
            <span>Total Districts</span>
        </div>
    </div>
    <div class="summary-card">
        <div class="summary-icon c2"><i class="fi fi-rr-map"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$totalRegions); ?></strong>
            <span>Total Regions</span>
        </div>
    </div>
    <div class="summary-card">
        <div class="summary-icon c3"><i class="fi fi-rr-calculator"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format($avgDistricts, 1); ?></strong>
            <span>Avg Per Region</span>
        </div>
    </div>
    <div class="summary-card">
        <div class="summary-icon c4"><i class="fi fi-rr-time-forward"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$recentDistricts); ?></strong>
            <span>Recent Added</span>
        </div>
    </div>
</div>

<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="districtModal">New District</button>
</div>

<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search Districts', 'text', $search, 'district name', false); ?>
        <div class="ui-field">
            <?php echo ui_select('region_id', 'Filter Region', $regionOptions, (string)$regionFilter, false, 'region-select', ['data-target' => 'filter_district_id']); ?>
        </div>
        <div class="ui-field">
            <label>Filter District</label>
            <select name="district_id" id="filter_district_id" class="ui-input district-select" data-selected="<?php echo $districtFilter; ?>">
                <option value="">Select Region First</option>
            </select>
        </div>
        <div class="ui-full"><?php echo ui_button('Search', 'apply_filters'); ?></div>
    </form>
</section>

<?php if ($viewDistrict): ?>
<section class="card">
    <h3>District Details</h3>
    <table>
        <tbody>
            <tr>
                <th>District Name</th>
                <td><?php echo htmlspecialchars($viewDistrict['district_name']); ?></td>
                <th>Parent Region</th>
                <td><i class="fi fi-rr-map" style="margin-right:5px; color:var(--primary);"></i> <?php echo htmlspecialchars($viewDistrict['region_name']); ?></td>
            </tr>
            <tr>
                <th>Created At</th>
                <td colspan="3"><?php echo htmlspecialchars($viewDistrict['created_at']); ?></td>
            </tr>
        </tbody>
    </table>
</section>
<?php endif; ?>

<?php if ($editDistrict): ?>
<section class="card">
    <h3>Edit District</h3>
    <form class="ui-form" method="POST">
        <input type="hidden" name="district_id" value="<?php echo (int)$editDistrict['district_id']; ?>">
        <?php echo ui_select('region_id', 'Region', $regionOptions, (string)$editDistrict['region_id']); ?>
        <?php echo ui_input('district_name', 'District Name', 'text', $editDistrict['district_name'], '', true, 'text-only-input', ['pattern' => '[^0-9]+', 'title' => 'Numbers are not allowed']); ?>
        <div class="ui-full">
            <?php echo ui_button('Update District', 'update_district'); ?>
            <a href="/biyo-system/admin/districts" class="ui-button secondary">Cancel</a>
        </div>
    </form>
</section>
<?php endif; ?>

<div id="districtModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>New District</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <?php echo ui_select('region_id', 'Region', $regionOptions); ?>
            <?php echo ui_input('district_name', 'District Name', 'text', '', '', true, 'text-only-input', ['pattern' => '[^0-9]+', 'title' => 'Numbers are not allowed']); ?>
            <div class="ui-full"><?php echo ui_button('Save District', 'create_district'); ?></div>
        </form>
    </div>
</div>

<section class="card">
    <h3>Districts List</h3>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>District Name</th>
                <th>Region</th>
                <th>Created At</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?php echo (int)$r['district_id']; ?></td>
                <td><?php echo htmlspecialchars($r['district_name']); ?></td>
                <td><?php echo htmlspecialchars($r['region_name']); ?></td>
                <td><?php echo htmlspecialchars($r['created_at']); ?></td>
                <td>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/districts?edit=' . (int)$r['district_id'],
                        '/biyo-system/admin/districts?view=' . (int)$r['district_id']
                    ); 
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5">No districts found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>

<?php
$content = ob_get_clean();
$pageTitle = 'Manage Districts';
$activePage = 'districts';
require __DIR__ . '/../includes/admin_layout.php';
?>

