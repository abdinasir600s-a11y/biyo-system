<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Company Accounts (admin/company_accounts.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa account-yada shirkadda (Bank, Cash Box, EVC, etc.)
 * Account kasta wuxuu leeyahay balance, type, iyo status.
 * 
 * SHAQADA:
 * 1. CRUD: Abuuritaanka, Akhrista, Update, Tirtiritaanka accounts
 * 2. Account Types: Dropdown-ku wuxuu ka imanayaa account_types table
 * 3. Balance Tracking: Lacagta account kasta ku jirta
 * 4. Search & Filter: Raadinta magaca, nooca, iyo status-ka
 * 5. Summary: Total Balance, Active/Inactive counts
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_ensure_mobile_money_standalone_schema($pdo);

// Ã¢â€â‚¬Ã¢â€â‚¬ POST HANDLER: Account Create/Update Ã¢â€â‚¬Ã¢â€â‚¬
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_account'])) {
    try {
        if (ctype_digit($_POST['account_id'] ?? '')) {
            $stmt = $pdo->prepare("UPDATE company_accounts SET account_name=?, account_type=?, balance=?, status=? WHERE account_id=?");
            $stmt->execute([$_POST['account_name'], $_POST['account_type'], (float)$_POST['balance'], $_POST['status'], (int)$_POST['account_id']]);
            admin_set_flash('success', 'Account updated.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO company_accounts (account_name, account_type, balance, status) VALUES (?,?,?,?)");
            $stmt->execute([$_POST['account_name'], $_POST['account_type'], (float)$_POST['balance'], $_POST['status']]);
            admin_set_flash('success', 'Account created.');
        }
    } catch (Throwable $e) {
        admin_set_flash('error', 'Save failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/company_accounts');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    $accountId = (int)$_GET['delete'];
    try {
        $usageStmt = $pdo->prepare("
            SELECT
                (SELECT COUNT(*) FROM payments WHERE company_account_id = ?) +
                (SELECT COUNT(*) FROM payment_methods WHERE default_account_id = ?) +
                (SELECT COUNT(*) FROM account_transfers WHERE from_account_id = ? OR to_account_id = ?)
        ");
        $usageStmt->execute([$accountId, $accountId, $accountId, $accountId]);
        if ((int)$usageStmt->fetchColumn() > 0) {
            admin_set_flash('error', 'Account-kan hore ayaa loo isticmaalay, delete lama sameyn karo. Haddii aadan rabin isticmaalka, Edit ku geli oo Inactive ka dhig.');
            header('Location: /biyo-system/admin/company_accounts');
            exit();
        }

        $stmt = $pdo->prepare("DELETE FROM company_accounts WHERE account_id=?");
        $stmt->execute([$accountId]);
        admin_set_flash('success', 'Account deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/company_accounts');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') { $where[] = "(ca.account_name LIKE ? OR ca.account_type LIKE ?)"; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
if ($statusFilter !== '') { $where[] = "ca.status = ?"; $params[] = $statusFilter; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM company_accounts ca $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$rowsStmt = $pdo->prepare("
    SELECT ca.*,
        (
            (SELECT COUNT(*) FROM payments p WHERE p.company_account_id = ca.account_id) +
            (SELECT COUNT(*) FROM payment_methods pm WHERE pm.default_account_id = ca.account_id) +
            (SELECT COUNT(*) FROM account_transfers at WHERE at.from_account_id = ca.account_id OR at.to_account_id = ca.account_id)
        ) AS usage_count
    FROM company_accounts ca
    $sqlWhere
    ORDER BY ca.account_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();
$edit = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM company_accounts WHERE account_id=?");
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch();
}
$view = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("
        SELECT ca.*,
            (
                (SELECT COUNT(*) FROM payments p WHERE p.company_account_id = ca.account_id) +
                (SELECT COUNT(*) FROM payment_methods pm WHERE pm.default_account_id = ca.account_id) +
                (SELECT COUNT(*) FROM account_transfers at WHERE at.from_account_id = ca.account_id OR at.to_account_id = ca.account_id)
            ) AS usage_count
        FROM company_accounts ca
        WHERE ca.account_id = ?
    ");
    $s->execute([(int)$_GET['view']]);
    $view = $s->fetch();
}
$totalAccounts = (int)$pdo->query("SELECT COUNT(*) FROM company_accounts")->fetchColumn();
$activeAccounts = (int)$pdo->query("SELECT COUNT(*) FROM company_accounts WHERE status='Active'")->fetchColumn();
$inactiveAccounts = (int)$pdo->query("SELECT COUNT(*) FROM company_accounts WHERE status='Inactive'")->fetchColumn();
$totalBalance = (float)$pdo->query("SELECT COALESCE(SUM(balance),0) FROM company_accounts WHERE status='Active'")->fetchColumn();

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-wallet', 'value' => $totalAccounts, 'label' => 'Company Accounts', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $activeAccounts, 'label' => 'Active', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $inactiveAccounts, 'label' => 'Inactive', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-coins', 'value' => $totalBalance, 'display_value' => number_format($totalBalance, 2), 'label' => 'Total Balance', 'color' => 'c4'],
]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="accountModal"><?php echo $edit ? 'Edit Account' : 'New Account'; ?></button></div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_input('search','Search','text',$search,'account/type',false); ?>
<?php echo ui_select('status','Status',[''=>'All','Active'=>'Active','Inactive'=>'Inactive'],$statusFilter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form></section>
<?php
$typesStmt = $pdo->query("SELECT type_name FROM account_types WHERE status = 'Active' ORDER BY type_name ASC");
$accountTypes = $typesStmt->fetchAll(PDO::FETCH_COLUMN);
$typeOptions = array_combine($accountTypes, $accountTypes);
if (!$typeOptions) { $typeOptions = ['Cash' => 'Cash', 'EVC-Plus' => 'EVC-Plus', 'Bank' => 'Bank']; }
?>
<div id="accountModal" class="modal-backdrop <?php echo $edit ? 'show' : ''; ?>"><div class="modal-card">
<div class="modal-head"><h3><?php echo $edit ? 'Edit' : 'New'; ?> Account</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
<form class="ui-form" method="POST">
<?php if ($edit): ?><input type="hidden" name="account_id" value="<?php echo (int)$edit['account_id']; ?>"><?php endif; ?>
<?php echo ui_input('account_name', 'Account Name', 'text', $edit['account_name'] ?? ''); ?>
<?php echo ui_select('account_type', 'Account Type', $typeOptions, $edit['account_type'] ?? ($accountTypes[0] ?? 'Cash')); ?>
<?php echo ui_input('balance', 'Balance', 'number', (string)($edit['balance'] ?? '0')); ?>
<?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $edit['status'] ?? 'Active'); ?>
<div class="ui-full"><?php echo ui_button('Save Account', 'save_account'); ?></div>
</form></div></div>
<?php if ($view): ?>
<div class="modal-backdrop show">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Company Account Details</h3>
            <a href="/biyo-system/admin/company_accounts" class="modal-close-btn" style="text-decoration:none;">x</a>
        </div>
        <div style="padding:1.5rem;">
            <table>
                <tbody>
                    <tr>
                        <th>Name</th>
                        <td><?php echo htmlspecialchars((string)$view['account_name']); ?></td>
                        <th>Type</th>
                        <td><?php echo htmlspecialchars((string)$view['account_type']); ?></td>
                    </tr>
                    <tr>
                        <th>Balance</th>
                        <td><?php echo htmlspecialchars(number_format((float)$view['balance'], 2)); ?></td>
                        <th>Status</th>
                        <td><?php echo ui_status_badge((string)$view['status']); ?></td>
                    </tr>
                    <tr>
                        <th>Linked Records</th>
                        <td><?php echo (int)($view['usage_count'] ?? 0); ?></td>
                        <th>Account ID</th>
                        <td><?php echo (int)$view['account_id']; ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
<section class="card"><h3>Accounts</h3>
<table><thead><tr><th>Name</th><th>Type</th><th>Balance</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr>
<td><?php echo htmlspecialchars($r['account_name']); ?></td><td><?php echo htmlspecialchars($r['account_type']); ?></td><td><?php echo htmlspecialchars(number_format((float)$r['balance'], 2)); ?></td><td><?php echo ui_status_badge((string)$r['status']); ?></td>
                <td>
                    <?php 
                    $deleteUrl = ((int)($r['usage_count'] ?? 0) === 0) ? '/biyo-system/admin/company_accounts?delete=' . (int)$r['account_id'] : '';
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/company_accounts?edit=' . (int)$r['account_id'],
                        '/biyo-system/admin/company_accounts?view=' . (int)$r['account_id']
                    ); 
                    ?>
                </td>
</tr><?php endforeach; ?><?php if(!$rows): ?><tr><td colspan="5">No accounts found.</td></tr><?php endif; ?></tbody></table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Company Accounts';
$activePage = 'company_accounts';
require __DIR__ . '/../includes/admin_layout.php';
?>



