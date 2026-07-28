<?php
/**
 * BIYO SYSTEM - Payment Methods
 *
 * Payment method kasta wuxuu ku xiran yahay default company account.
 * EVC-Plus waa core gateway method: lacagta IN API ayay martaa, lacagta OUT API ma marto.
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_ensure_mobile_money_standalone_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_method'])) {
    try {
        $methodName = trim((string)$_POST['method_name']);
        $defaultAccountId = ($_POST['default_account_id'] ?? '') === '' ? null : (int)$_POST['default_account_id'];

        if (ctype_digit($_POST['payment_method_id'] ?? '')) {
            $methodId = (int)$_POST['payment_method_id'];
            $currentStmt = $pdo->prepare("SELECT method_name FROM payment_methods WHERE payment_method_id = ? LIMIT 1");
            $currentStmt->execute([$methodId]);
            $currentName = strtolower(trim((string)$currentStmt->fetchColumn()));
            if ($currentName === 'evc-plus') {
                throw new RuntimeException('EVC-Plus is a core gateway method and cannot be edited here.');
            }
            $stmt = $pdo->prepare("UPDATE payment_methods SET method_name=?, default_account_id=?, status=? WHERE payment_method_id=?");
            $stmt->execute([$methodName, $defaultAccountId, $_POST['status'], $methodId]);
            admin_set_flash('success', 'Payment method updated.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO payment_methods (method_name, default_account_id, status) VALUES (?,?,?)");
            $stmt->execute([$methodName, $defaultAccountId, $_POST['status']]);
            admin_set_flash('success', 'Payment method created.');
        }
    } catch (Throwable $e) {
        admin_set_flash('error', 'Save failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payment_methods');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    $methodId = (int)$_GET['delete'];
    try {
        $nameStmt = $pdo->prepare("SELECT method_name FROM payment_methods WHERE payment_method_id=? LIMIT 1");
        $nameStmt->execute([$methodId]);
        if (strtolower(trim((string)$nameStmt->fetchColumn())) === 'evc-plus') {
            throw new RuntimeException('EVC-Plus is a core gateway method and cannot be deleted.');
        }

        $usageStmt = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE payment_method_id=?");
        $usageStmt->execute([$methodId]);
        if ((int)$usageStmt->fetchColumn() > 0) {
            admin_set_flash('error', 'Payment method-kan hore ayaa loo isticmaalay, delete lama sameyn karo. Haddii aadan rabin isticmaalka, Edit ku geli oo Inactive ka dhig.');
            header('Location: /biyo-system/admin/payment_methods');
            exit();
        }

        $stmt = $pdo->prepare("DELETE FROM payment_methods WHERE payment_method_id=?");
        $stmt->execute([$methodId]);
        admin_set_flash('success', 'Method deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payment_methods');
    exit();
}

$accounts = $pdo->query("SELECT account_id, account_name FROM company_accounts WHERE status='Active' ORDER BY account_name")->fetchAll();
$accountOptions = ['' => 'Select account'];
foreach ($accounts as $a) {
    $accountOptions[$a['account_id']] = $a['account_name'];
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(pm.method_name LIKE ? OR ca.account_name LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $where[] = "pm.status = ?";
    $params[] = $statusFilter;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM payment_methods pm LEFT JOIN company_accounts ca ON ca.account_id=pm.default_account_id $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$rowsStmt = $pdo->prepare("
    SELECT pm.*, COALESCE(ca.account_name, '-') AS account_name,
        (SELECT COUNT(*) FROM payments p WHERE p.payment_method_id = pm.payment_method_id) AS usage_count
    FROM payment_methods pm
    LEFT JOIN company_accounts ca ON ca.account_id=pm.default_account_id
    $sqlWhere
    ORDER BY pm.payment_method_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$edit = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM payment_methods WHERE payment_method_id=?");
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch();
    if ($edit && strtolower((string)$edit['method_name']) === 'evc-plus') {
        admin_set_flash('error', 'EVC-Plus is protected and cannot be edited.');
        header('Location: /biyo-system/admin/payment_methods');
        exit();
    }
}

$view = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("
        SELECT pm.*, COALESCE(ca.account_name, '-') AS account_name,
            (SELECT COUNT(*) FROM payments p WHERE p.payment_method_id = pm.payment_method_id) AS usage_count
        FROM payment_methods pm
        LEFT JOIN company_accounts ca ON ca.account_id = pm.default_account_id
        WHERE pm.payment_method_id = ?
    ");
    $s->execute([(int)$_GET['view']]);
    $view = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-credit-card', 'value' => count($rows), 'label' => 'Payment Methods', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => count(array_filter($rows, fn($r) => $r['status'] === 'Active')), 'label' => 'Active', 'color' => 'c2'],
]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="methodModal"><?php echo $edit ? 'Edit Method' : 'New Method'; ?></button></div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_input('search','Search','text',$search,'method/account',false); ?>
<?php echo ui_select('status','Status',[''=>'All','Active'=>'Active','Inactive'=>'Inactive'],$statusFilter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form></section>
<div id="methodModal" class="modal-backdrop <?php echo $edit ? 'show' : ''; ?>"><div class="modal-card">
<div class="modal-head"><h3><?php echo $edit ? 'Edit' : 'New'; ?> Payment Method</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
<form class="ui-form" method="POST">
<?php if ($edit): ?><input type="hidden" name="payment_method_id" value="<?php echo (int)$edit['payment_method_id']; ?>"><?php endif; ?>
<?php echo ui_input('method_name', 'Method Name', 'text', $edit['method_name'] ?? ''); ?>
<?php echo ui_select('default_account_id', 'Default Account', $accountOptions, (string)($edit['default_account_id'] ?? ''), false); ?>
<?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $edit['status'] ?? 'Active'); ?>
<div class="ui-full"><?php echo ui_button('Save Method', 'save_method'); ?></div>
</form></div></div>
<?php if ($view): ?>
<div class="modal-backdrop show">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Payment Method Details</h3>
            <a href="/biyo-system/admin/payment_methods" class="modal-close-btn" style="text-decoration:none;">x</a>
        </div>
        <div style="padding:1.5rem;">
            <table>
                <tbody>
                    <tr>
                        <th>Name</th>
                        <td><?php echo htmlspecialchars((string)$view['method_name']); ?></td>
                        <th>Status</th>
                        <td><?php echo ui_status_badge((string)$view['status']); ?></td>
                    </tr>
                    <tr>
                        <th>Default Account</th>
                        <td><?php echo htmlspecialchars((string)$view['account_name']); ?></td>
                        <th>Payments Used</th>
                        <td><?php echo (int)($view['usage_count'] ?? 0); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
<section class="card"><h3>Methods</h3>
<table><thead><tr><th>Name</th><th>Default Account</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr>
<td><?php echo htmlspecialchars($r['method_name']); ?></td><td><?php echo htmlspecialchars($r['account_name']); ?></td><td><?php echo ui_status_badge((string)$r['status']); ?></td>
<td>
<?php
$isCoreEvc = strtolower((string)$r['method_name']) === 'evc-plus';
$deleteUrl = (!$isCoreEvc && (int)($r['usage_count'] ?? 0) === 0) ? '/biyo-system/admin/payment_methods?delete=' . (int)$r['payment_method_id'] : '';
$editUrl = $isCoreEvc ? '' : '/biyo-system/admin/payment_methods?edit=' . (int)$r['payment_method_id'];
echo ui_action_icons('', $editUrl, '/biyo-system/admin/payment_methods?view=' . (int)$r['payment_method_id']);
?>
</td>
</tr><?php endforeach; ?><?php if(!$rows): ?><tr><td colspan="4">No payment methods found.</td></tr><?php endif; ?></tbody></table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Payment Methods';
$activePage = 'payment_methods';
require __DIR__ . '/../includes/admin_layout.php';
?>

