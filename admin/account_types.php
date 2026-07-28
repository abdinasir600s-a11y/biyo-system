<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Account Types (admin/account_types.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa noocyada account-yada (Bank, Cash, EVC-Plus, etc.)
 * 
 * SHAQADA:
 * 1. Table auto-create + column migration (created_at)
 * 2. Auto-import: Noocyada horey u jiray company_accounts oo ku dar
 * 3. CRUD: Create, Read, Update, Delete account types
 * 4. View Modal: Linked accounts (company_accounts isku nooc ah)
 * 5. Summary cards: Active, Inactive, Linked Accounts count
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

// Ã¢â€â‚¬Ã¢â€â‚¬ TABLE AUTO-CREATE (Haddii table-ku uusan jirin, abuuri) Ã¢â€â‚¬Ã¢â€â‚¬
$pdo->exec("CREATE TABLE IF NOT EXISTS account_types (
    type_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type_name VARCHAR(100) NOT NULL UNIQUE,
    status ENUM('Active','Inactive') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Ensure company_accounts has created_at (for the view details modal)
// AND ensure account_type is VARCHAR (to support dynamic types from this table)
try {
    $pdo->exec("ALTER TABLE company_accounts ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
} catch (Exception $e) {}

try {
    $pdo->exec("ALTER TABLE company_accounts MODIFY COLUMN account_type VARCHAR(100)");
} catch (Exception $e) {}

// Auto-import unique types from company_accounts if they don't exist
$pdo->exec("INSERT IGNORE INTO account_types (type_name, status) 
            SELECT DISTINCT account_type, 'Active' 
            FROM company_accounts 
            WHERE account_type IS NOT NULL AND account_type != ''");

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_type'])) {
    try {
        if (ctype_digit($_POST['type_id'] ?? '')) {
            $stmt = $pdo->prepare("UPDATE account_types SET type_name=?, status=? WHERE type_id=?");
            $stmt->execute([$_POST['type_name'], $_POST['status'], (int)$_POST['type_id']]);
            admin_set_flash('success', 'Account type updated.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO account_types (type_name, status) VALUES (?,?)");
            $stmt->execute([$_POST['type_name'], $_POST['status']]);
            admin_set_flash('success', 'Account type created.');
        }
    } catch (Throwable $e) {
        admin_set_flash('error', 'Save failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/account_types');
    exit();
}

// Handle Delete
if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    $typeId = (int)$_GET['delete'];
    try {
        $typeStmt = $pdo->prepare("SELECT type_name FROM account_types WHERE type_id=?");
        $typeStmt->execute([$typeId]);
        $typeName = $typeStmt->fetchColumn();

        if (!$typeName) {
            admin_set_flash('error', 'Account type not found.');
            header('Location: /biyo-system/admin/account_types');
            exit();
        }

        $linkedStmt = $pdo->prepare("SELECT COUNT(*) FROM company_accounts WHERE account_type=?");
        $linkedStmt->execute([$typeName]);
        $linkedCount = (int)$linkedStmt->fetchColumn();

        if ($linkedCount > 0) {
            admin_set_flash('error', 'Account type-kan waxaa ku xiran ' . $linkedCount . ' account(s), delete lama sameyn karo. Haddii aadan rabin isticmaalka, Edit ku geli oo Inactive ka dhig.');
            header('Location: /biyo-system/admin/account_types');
            exit();
        }

        $stmt = $pdo->prepare("DELETE FROM account_types WHERE type_id=?");
        $stmt->execute([$typeId]);
        admin_set_flash('success', 'Account type deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/account_types');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') { $where[] = "at.type_name LIKE ?"; $params[] = '%' . $search . '%'; }
if ($statusFilter !== '') { $where[] = "at.status = ?"; $params[] = $statusFilter; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM account_types at $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

// Modified query to count linked accounts
$rowsStmt = $pdo->prepare("
    SELECT at.*, COUNT(ca.account_id) as linked_count 
    FROM account_types at 
    LEFT JOIN company_accounts ca ON ca.account_type = at.type_name
    $sqlWhere 
    GROUP BY at.type_id 
    ORDER BY at.type_id ASC 
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$edit = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM account_types WHERE type_id=?");
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch();
}

$viewDetails = null;
$linkedAccounts = [];
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM account_types WHERE type_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewDetails = $s->fetch();
    if ($viewDetails) {
        $aStmt = $pdo->prepare("SELECT account_name, created_at, status FROM company_accounts WHERE account_type = ? ORDER BY account_id DESC");
        $aStmt->execute([$viewDetails['type_name']]);
        $linkedAccounts = $aStmt->fetchAll();
    }
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-list-check', 'value' => count($rows), 'label' => 'Account Types', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => count(array_filter($rows, fn($r) => $r['status'] === 'Active')), 'label' => 'Active', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => count(array_filter($rows, fn($r) => $r['status'] === 'Inactive')), 'label' => 'Inactive', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-link', 'value' => array_sum(array_column($rows, 'linked_count')), 'label' => 'Linked Accounts', 'color' => 'c4'],
]);
?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="typeModal"><?php echo $edit ? 'Edit Type' : 'New Type'; ?></button>
</div>

<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search', 'text', $search, 'account type name', false); ?>
        <?php echo ui_select('status', 'Status', ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'], $statusFilter, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<div id="typeModal" class="modal-backdrop <?php echo $edit ? 'show' : ''; ?>">
    <div class="modal-card">
        <div class="modal-head">
            <h3><?php echo $edit ? 'Edit' : 'New'; ?> Account Type</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <?php if ($edit): ?><input type="hidden" name="type_id" value="<?php echo (int)$edit['type_id']; ?>"><?php endif; ?>
            <?php echo ui_input('type_name', 'Type Name', 'text', $edit['type_name'] ?? '', 'e.g. Bank, Cash, EVC-Plus'); ?>
            <?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $edit['status'] ?? 'Active'); ?>
            <div class="ui-full"><?php echo ui_button('Save Type', 'save_type'); ?></div>
        </form>
    </div>
</div>

<?php if ($viewDetails): ?>
<div id="viewModal" class="modal-backdrop show">
    <div class="modal-card" style="width: min(700px, 95vw);">
        <div class="modal-head">
            <h3>Linked Accounts: <?php echo htmlspecialchars($viewDetails['type_name']); ?></h3>
            <a href="?" class="modal-close-btn">x</a>
        </div>
        <div class="card" style="padding: 0; overflow: hidden; border: 1px solid var(--line); margin-top: 15px;">
            <table class="ui-table">
                <thead>
                    <tr style="background: var(--bg-soft);">
                        <th>Account Name</th>
                        <th>Created Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($linkedAccounts as $la): ?>
                    <tr>
                        <td style="font-weight: 500;"><?php echo htmlspecialchars($la['account_name']); ?></td>
                        <td class="muted"><?php echo htmlspecialchars($la['created_at']); ?></td>
                        <td><?php echo ui_status_badge((string)$la['status']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$linkedAccounts): ?>
                    <tr><td colspan="3" style="text-align:center; padding: 20px;">No accounts linked to this type.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<section class="card">
    <h3>Account Types</h3>
    <table class="ui-table">
        <thead>
            <tr>
                <th style="width: 10%;">ID</th>
                <th style="width: 35%;">Name</th>
                <th style="width: 25%;">Linked Accounts</th>
                <th style="width: 15%;">Status</th>
                <th style="width: 15%;">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $rowIndex => $r): ?>
            <tr>
                <td><?php echo (int)$pagination['offset'] + (int)$rowIndex + 1; ?></td>
                <td style="font-weight: 500;"><?php echo htmlspecialchars($r['type_name']); ?></td>
                <td><span class="badge badge-info" style="background: var(--bg-soft); color: var(--primary); border: 1px solid var(--line); font-size: 0.8rem;"><?php echo (int)$r['linked_count']; ?> Accounts</span></td>
                <td><?php echo ui_status_badge((string)$r['status']); ?></td>
                <td>
                    <?php $isCoreEvc = strtolower((string)$r['type_name']) === 'evc-plus'; ?>
                    <div style="display: flex; gap: 10px;">
                        <a href="?view=<?php echo (int)$r['type_id']; ?>" class="action-btn-styled view" title="View"><i class="fi fi-rr-eye"></i></a>
                        <?php if (!$isCoreEvc): ?>
                            <a href="?edit=<?php echo (int)$r['type_id']; ?>" class="action-btn-styled edit" title="Edit"><i class="fi fi-rr-edit"></i></a>
                        <?php endif; ?>
                        <?php if (!$isCoreEvc && (int)$r['linked_count'] === 0): ?>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
            <tr><td colspan="5" style="text-align:center; padding: 30px;">No types found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<style>
    .action-btn-styled {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border-radius: 8px;
        text-decoration: none;
        transition: all 0.2s;
        border: 1px solid #eef2f7;
        background: transparent;
        font-size: 14px;
    }
    .action-btn-styled.view {
        color: #0ea5e9;
    }
    .action-btn-styled.view:hover {
        border-color: #0ea5e9;
        background: #f0f9ff;
    }
    .action-btn-styled.edit {
        color: #f59e0b;
    }
    .action-btn-styled.edit:hover {
        border-color: #f59e0b;
        background: #fffbeb;
    }
    .action-btn-styled.delete {
        color: #ef4444;
    }
    .action-btn-styled.delete:hover {
        border-color: #ef4444;
        background: #fef2f2;
    }
    .dark-mode .action-btn-styled { border-color: #334155; }
    .dark-mode .action-btn-styled:hover { background: rgba(255,255,255,0.05); }
</style>

<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>

<?php
$content = ob_get_clean();
$pageTitle = 'Account Types';
$activePage = 'account_types';
require __DIR__ . '/../includes/admin_layout.php';
?>



