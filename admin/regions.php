<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Regions Management (admin/regions.php)
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_region'])) {
    try {
        $name = trim($_POST['region_name']);
        if ($name === '') throw new RuntimeException('Region name is required.');
        if (preg_match('/[0-9]/', $name)) throw new RuntimeException('Region name must not contain numbers.');
        $stmt = $pdo->prepare("INSERT INTO regions (region_name) VALUES (?)");
        $stmt->execute([$name]);
        admin_set_flash('success', 'Region created.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/regions');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_region'])) {
    try {
        $id = (int)$_POST['region_id'];
        $name = trim($_POST['region_name']);
        if ($name === '') throw new RuntimeException('Region name is required.');
        if (preg_match('/[0-9]/', $name)) throw new RuntimeException('Region name must not contain numbers.');
        $stmt = $pdo->prepare("UPDATE regions SET region_name=? WHERE region_id=?");
        $stmt->execute([$name, $id]);
        admin_set_flash('success', 'Region updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/regions');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM regions WHERE region_id = ?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'Region deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/regions');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$regionFilter = (int)($_GET['region_id'] ?? 0);
$districtFilter = (int)($_GET['district_id'] ?? 0);

$where = [];
$params = [];
$join = "";

if ($search !== '') { 
    $where[] = "r.region_name LIKE ?"; 
    $params[] = '%' . $search . '%'; 
}

if ($districtFilter > 0) {
    $join = "JOIN districts d ON r.region_id = d.region_id";
    $where[] = "d.district_id = ?";
    $params[] = $districtFilter;
} elseif ($regionFilter > 0) {
    $where[] = "r.region_id = ?";
    $params[] = $regionFilter;
}

$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(DISTINCT r.region_id) FROM regions r $join $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$rowsStmt = $pdo->prepare("SELECT DISTINCT r.* FROM regions r $join $sqlWhere ORDER BY r.region_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$regions = $pdo->query("SELECT * FROM regions ORDER BY region_name ASC")->fetchAll();
$regionOptions = ['' => 'Select Region'];
foreach ($regions as $reg) { $regionOptions[$reg['region_id']] = $reg['region_name']; }

$districts = $pdo->query("SELECT * FROM districts ORDER BY district_name ASC")->fetchAll();
$districtsByRegion = [];
foreach ($districts as $d) {
    $districtsByRegion[(string)$d['region_id']][] = [
        'district_id' => $d['district_id'],
        'district_name' => $d['district_name']
    ];
}

$editRegion = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM regions WHERE region_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editRegion = $s->fetch();
}

$viewRegion = null;
$regionDistricts = [];
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM regions WHERE region_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewRegion = $s->fetch();
    if ($viewRegion) {
        $ds = $pdo->prepare("SELECT * FROM districts WHERE region_id=? ORDER BY district_name");
        $ds->execute([$viewRegion['region_id']]);
        $regionDistricts = $ds->fetchAll();
    }
}

ob_start();
?>
<?php
$totalRegions = $pdo->query("SELECT COUNT(*) FROM regions")->fetchColumn();
$totalDistricts = $pdo->query("SELECT COUNT(*) FROM districts")->fetchColumn();
$emptyRegions = $pdo->query("SELECT COUNT(*) FROM regions r LEFT JOIN districts d ON r.region_id = d.region_id WHERE d.district_id IS NULL")->fetchColumn();
$recentRegions = $pdo->query("SELECT COUNT(*) FROM regions WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
?>

<div class="summary-grid">
    <div class="summary-card">
        <div class="summary-icon c1"><i class="fi fi-rr-map"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$totalRegions); ?></strong>
            <span>Total Regions</span>
        </div>
    </div>
    <div class="summary-card">
        <div class="summary-icon c2"><i class="fi fi-rr-map-marker"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$totalDistricts); ?></strong>
            <span>Total Districts</span>
        </div>
    </div>
    <div class="summary-card">
        <div class="summary-icon c3"><i class="fi fi-rr-folder-minus"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$emptyRegions); ?></strong>
            <span>Empty Regions</span>
        </div>
    </div>
    <div class="summary-card">
        <div class="summary-icon c4"><i class="fi fi-rr-time-forward"></i></div>
        <div class="summary-meta">
            <strong><?php echo number_format((int)$recentRegions); ?></strong>
            <span>Recent Added</span>
        </div>
    </div>
</div>

<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="regionModal">New Region</button>
</div>

<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search Regions', 'text', $search, 'region name', false); ?>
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

<?php if ($viewRegion): ?>
<section class="card">
    <h3>Region Details</h3>
    <table>
        <tbody>
            <tr>
                <th>Region Name</th>
                <td><?php echo htmlspecialchars($viewRegion['region_name']); ?></td>
                <th>Created At</th>
                <td><?php echo htmlspecialchars($viewRegion['created_at']); ?></td>
            </tr>
            <tr>
                <th>Districts Count</th>
                <td colspan="3"><?php echo count($regionDistricts); ?> districts found</td>
            </tr>
        </tbody>
    </table>
</section>
<?php endif; ?>

<?php if ($editRegion): ?>
<section class="card">
    <h3>Edit Region</h3>
    <form class="ui-form" method="POST">
        <input type="hidden" name="region_id" value="<?php echo (int)$editRegion['region_id']; ?>">
        <?php echo ui_input('region_name', 'Region Name', 'text', $editRegion['region_name'], '', true, 'text-only-input', ['pattern' => '[^0-9]+', 'title' => 'Numbers are not allowed']); ?>
        <div class="ui-full">
            <?php echo ui_button('Update Region', 'update_region'); ?>
            <a href="/biyo-system/admin/regions" class="ui-button secondary">Cancel</a>
        </div>
    </form>
</section>
<?php endif; ?>

<div id="regionModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>New Region</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <?php echo ui_input('region_name', 'Region Name', 'text', '', '', true, 'text-only-input', ['pattern' => '[^0-9]+', 'title' => 'Numbers are not allowed']); ?>
            <div class="ui-full"><?php echo ui_button('Save Region', 'create_region'); ?></div>
        </form>
    </div>
</div>

<section class="card">
    <h3>Regions List</h3>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Region Name</th>
                <th>Districts Count</th>
                <th>Created At</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r): 
                $dCount = $pdo->prepare("SELECT COUNT(*) FROM districts WHERE region_id=?");
                $dCount->execute([$r['region_id']]);
                $count = $dCount->fetchColumn();
            ?>
            <tr>
                <td><?php echo (int)$r['region_id']; ?></td>
                <td><?php echo htmlspecialchars($r['region_name']); ?></td>
                <td><?php echo (int)$count; ?></td>
                <td><?php echo htmlspecialchars($r['created_at']); ?></td>
                <td>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/regions?edit=' . (int)$r['region_id'],
                        '/biyo-system/admin/regions?view=' . (int)$r['region_id']
                    ); 
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5">No regions found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>

<script type="application/json" id="districtsMap"><?php echo json_encode($districtsByRegion, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>

<?php
$content = ob_get_clean();
$pageTitle = 'Manage Regions';
$activePage = 'regions';
require __DIR__ . '/../includes/admin_layout.php';
?>

