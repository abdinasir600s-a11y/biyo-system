<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Supplier Payables (admin/payables.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa lacagaha loo bixin la'yahay supplier-yada biyaha (wells).
 * Payable kasta wuxuu ku xiran yahay purchase gaar ah.
 * 
 * LIFECYCLE: Active Ã¢â€ â€™ Cleared (marka la bixiyo oo dhan)
 * 
 * SHAQADA:
 * 1. UPDATE: Payable details beddelka
 * 2. DELETE: Payable tirtiritaan
 * 3. RECORD PAYMENT: Lacag bixinta supplier-ka
 *    - Payment record abuuritaan
 *    - Company account balance ka jarida (OUT)
 *    - Side effects: payable + purchase status sync
 * 4. Search/Filter: Status (Active/Cleared)
 * 5. Linked pages: Supplier Ledger, Supplier Debts
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_payable']) && ctype_digit($_POST['supplier_payable_id'] ?? '')) {
    try {
        $paid = (float)$_POST['paid_amount'];
        $orig = (float)$_POST['original_amount'];
        $status = $paid >= $orig ? 'Cleared' : 'Active';
        $stmt = $pdo->prepare("UPDATE supplier_payables SET purchase_id=?, water_source_id=?, original_amount=?, paid_amount=?, payable_status=?, notes=? WHERE supplier_payable_id=?");
        $stmt->execute([(int)$_POST['purchase_id'], (int)$_POST['water_source_id'], $orig, $paid, $status, $_POST['notes'] ?: null, (int)$_POST['supplier_payable_id']]);
        admin_set_flash('success', 'Payable updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payables');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM supplier_payables WHERE supplier_payable_id=?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'Payable deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payables');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payable_payment']) && ctype_digit($_POST['supplier_payable_id'] ?? '')) {
    try {
        $pdo->beginTransaction();
        $payableId = (int)$_POST['supplier_payable_id'];
        $payableStmt = $pdo->prepare("SELECT * FROM supplier_payables WHERE supplier_payable_id = ?");
        $payableStmt->execute([$payableId]);
        $payable = $payableStmt->fetch();
        if (!$payable) {
            throw new RuntimeException('Payable not found');
        }

        $amount = (float)$_POST['amount'];
        if ($amount <= 0 || $amount > (float)$payable['remaining_amount']) {
            throw new RuntimeException('Invalid payment amount.');
        }
        $methodId = (int)$_POST['payment_method_id'];
        $accountId = $_POST['company_account_id'] === '' ? admin_payment_method_default_account($pdo, $methodId) : (int)$_POST['company_account_id'];
        $isMobileMoney = admin_is_mobile_money_method($pdo, $methodId);
        if ($isMobileMoney) {
            $accountId = null;
        }
        if (!$accountId && !$isMobileMoney) {
            throw new RuntimeException('Company account is required.');
        }
        $employeeId = admin_current_employee_id($pdo);
        $gatewayResult = null;
        $channelRef = null;
        if ($isMobileMoney) {
            $sourcePhone = trim((string)($_POST['payer_phone'] ?? ''));
            $gatewayResult = admin_charge_mobile_money_if_needed(
                $pdo,
                $methodId,
                'OUT',
                $sourcePhone,
                'SupplierPayable',
                $payableId,
                null,
                (int)$payable['water_source_id'],
                $amount,
                $employeeId,
                'Supplier payable payment #' . $payableId
            );
            $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;
        }

        $p = $pdo->prepare("INSERT INTO payments (reference_type, reference_id, water_source_id, direction, payment_method_id, company_account_id, amount, payment_channel_reference, recorded_by_employee_id, notes) VALUES ('SupplierPayable', ?, ?, 'OUT', ?, ?, ?, ?, ?, ?)");
        $p->execute([
            $payableId,
            (int)$payable['water_source_id'],
            $methodId,
            $accountId,
            $amount,
            $channelRef,
            $employeeId,
            $_POST['notes'] ?: null
        ]);
        admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
        if (!$isMobileMoney) {
            admin_update_company_account_balance($pdo, $accountId, 'OUT', $amount);
        }
        admin_apply_payment_side_effects($pdo, ['reference_type' => 'SupplierPayable', 'reference_id' => $payableId, 'amount' => $amount]);
        $pdo->commit();
        admin_set_flash('success', 'Payable payment recorded.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Payment failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payables');
    exit();
}

$purchases = $pdo->query("
    SELECT wp.purchase_id,
           CONCAT('PUR-', (SELECT COUNT(*) FROM water_purchases wp2 WHERE wp2.purchase_id <= wp.purchase_id)) AS purchase_no
    FROM water_purchases wp
    ORDER BY wp.purchase_id DESC
")->fetchAll();
$sources = $pdo->query("SELECT water_source_id,source_name FROM water_sources ORDER BY source_name")->fetchAll();
$methods = admin_active_payment_methods($pdo);
$accounts = $pdo->query("SELECT account_id, account_name FROM company_accounts WHERE status='Active' ORDER BY account_name")->fetchAll();
$purchaseOptions=[''=>'Select purchase'];
foreach($purchases as $x){$purchaseOptions[$x['purchase_id']]=$x['purchase_no'];}
$payableOptions=[''=>'Select payable'];
$sOptions=[''=>'Select source']; foreach($sources as $x){$sOptions[$x['water_source_id']]=$x['source_name'];}
$mOptions=[''=>'Select method'];
$methodDefaults = [];
foreach($methods as $x){
    $mOptions[$x['payment_method_id']]=$x['method_name'];
    $methodDefaults[(string)$x['payment_method_id']] = (string)($x['default_account_id'] ?? '');
}
$aOptions=[''=>'Select account']; foreach($accounts as $x){$aOptions[$x['account_id']]=$x['account_name'];}
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($statusFilter !== '') { $where[] = "sp.payable_status = ?"; $params[] = $statusFilter; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM supplier_payables sp $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$rowsStmt = $pdo->prepare("SELECT sp.supplier_payable_id, sp.purchase_id, sp.water_source_id, sp.original_amount, sp.paid_amount, sp.remaining_amount, sp.payable_status, sp.created_date, CONCAT('PUR-', (SELECT COUNT(*) FROM water_purchases wp2 WHERE wp2.purchase_id <= wp.purchase_id)) AS purchase_no, ws.source_name FROM supplier_payables sp JOIN water_purchases wp ON wp.purchase_id=sp.purchase_id JOIN water_sources ws ON ws.water_source_id=sp.water_source_id $sqlWhere ORDER BY supplier_payable_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();
$payableRemainingMap = [];
$payablePhoneMap = [];
$payableOptionsStmt = $pdo->query("SELECT sp.supplier_payable_id, sp.remaining_amount, CONCAT('PUR-', (SELECT COUNT(*) FROM water_purchases wp2 WHERE wp2.purchase_id <= wp.purchase_id)) AS purchase_no, ws.source_name, ws.contact_phone FROM supplier_payables sp JOIN water_purchases wp ON wp.purchase_id=sp.purchase_id JOIN water_sources ws ON ws.water_source_id=sp.water_source_id WHERE sp.remaining_amount > 0 AND sp.payable_status = 'Active' ORDER BY sp.supplier_payable_id DESC");
foreach($payableOptionsStmt->fetchAll() as $rowPayable){
    $remainingAmount = (float)$rowPayable['remaining_amount'];
    $payableOptions[$rowPayable['supplier_payable_id']] = $rowPayable['purchase_no'] . ' | ' . $rowPayable['source_name'] . ' | Rem: ' . number_format($remainingAmount, 2);
    $payableRemainingMap[(string)$rowPayable['supplier_payable_id']] = number_format($remainingAmount, 2, '.', '');
    $payablePhoneMap[(string)$rowPayable['supplier_payable_id']] = '';
}
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM supplier_payables WHERE payable_status='Active'")->fetchColumn();
$clearedCount = (int)$pdo->query("SELECT COUNT(*) FROM supplier_payables WHERE payable_status='Cleared'")->fetchColumn();
$totalAmount = (float)$pdo->query("SELECT COALESCE(SUM(original_amount),0) FROM supplier_payables")->fetchColumn();

$viewPayable = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM supplier_payables WHERE supplier_payable_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewPayable = $s->fetch();
}
$editPayable = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM supplier_payables WHERE supplier_payable_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editPayable = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-money-bill-wave', 'value' => count($rows), 'label' => 'Supplier Payables', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $activeCount, 'label' => 'Active', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $clearedCount, 'label' => 'Cleared', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-coins', 'value' => number_format($totalAmount, 2), 'label' => 'Total Amount', 'color' => 'c4'],
]);
?>
<div class="page-actions" style="display: flex; gap: 10px; justify-content: flex-end;">
    <a href="/biyo-system/admin/supplier_debts" class="ui-btn secondary-btn payable-summary-btn" style="text-decoration:none;">Supplier Debt Summary</a>
    <button class="toggle-form-btn" type="button" data-open-modal="payableModal">Record Payable Payment</button>
</div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_select('status','Status',[''=>'All','Active'=>'Active','Cleared'=>'Cleared'],$statusFilter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form></section>
<?php if ($viewPayable): ?>
<section class="card"><h3>Payable Details</h3><table><tbody>
<tr><th>Original</th><td><?php echo htmlspecialchars((string)$viewPayable['original_amount']); ?></td><th>Paid</th><td><?php echo htmlspecialchars((string)$viewPayable['paid_amount']); ?></td></tr>
<tr><th>Status</th><td><?php echo htmlspecialchars($viewPayable['payable_status']); ?></td><th>Date</th><td><?php echo htmlspecialchars($viewPayable['created_date']); ?></td></tr>
</tbody></table></section>
<?php endif; ?>
<?php if ($editPayable): ?>
<section class="card"><h3>Edit Payable</h3><form class="ui-form" method="POST">
<input type="hidden" name="supplier_payable_id" value="<?php echo (int)$editPayable['supplier_payable_id']; ?>">
<?php echo ui_select('purchase_id','Purchase',$purchaseOptions,(string)$editPayable['purchase_id']); ?>
<?php echo ui_select('water_source_id','Source',$sOptions,(string)$editPayable['water_source_id']); ?>
<?php echo ui_input('original_amount','Original Amount','number',(string)$editPayable['original_amount']); ?>
<?php echo ui_input('paid_amount','Paid Amount','number',(string)$editPayable['paid_amount']); ?>
<?php echo ui_input('notes','Notes','text',$editPayable['notes'] ?? '','optional',false); ?>
<div class="ui-full"><?php echo ui_button('Update Payable','update_payable'); ?></div>
</form></section>
<?php endif; ?>
<div id="payableModal" class="modal-backdrop"><div class="modal-card">
<div class="modal-head"><h3>Record Payable Payment</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
<form class="ui-form" method="POST">
<?php echo ui_select('supplier_payable_id','Payable',$payableOptions); ?>
<input type="hidden" id="payablePaymentMethodDefaults" value="<?php echo htmlspecialchars(json_encode($methodDefaults)); ?>">
<input type="hidden" id="payableRemainingAmounts" value="<?php echo htmlspecialchars(json_encode($payableRemainingMap)); ?>">
<input type="hidden" class="js-evc-plus-phone-map" data-ref-name="supplier_payable_id" value="<?php echo htmlspecialchars(json_encode($payablePhoneMap)); ?>">
<?php echo ui_select('payment_method_id','Payment Method',$mOptions); ?>
<input type="hidden" name="company_account_id" value="">
<?php echo ui_input('amount','Amount Paying','number','', 'Select payable first', true, '', ['min' => '0.01', 'step' => '0.01']); ?>
<?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-evc-plus-phone-wrap" style="display:none;"', ui_input('payer_phone', 'EVC-Plus Phone', 'text', '', 'empty = system API phone', false, '', ['data-evc-plus-phone' => '1', 'data-evc-plus-optional' => '1'])); ?>
<?php echo ui_input('notes','Notes','text','','optional',false); ?>
<div class="ui-full"><?php echo ui_button('Record Payment','record_payable_payment'); ?></div>
</form></div></div>
<section class="card"><h3>Supplier Payables</h3>
<table><thead><tr><th>Purchase</th><th>Source</th><th>Original</th><th>Paid</th><th>Remaining</th><th>Status</th><th>Date</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $payableRowIndex => $r): ?><tr>
<td><?php echo 'PUR-' . ((int)$pagination['offset'] + (int)$payableRowIndex + 1); ?></td><td><?php echo htmlspecialchars($r['source_name']); ?></td><td><?php echo htmlspecialchars((string)$r['original_amount']); ?></td><td><?php echo htmlspecialchars((string)$r['paid_amount']); ?></td><td><?php echo htmlspecialchars((string)$r['remaining_amount']); ?></td><td><?php echo ui_status_badge((string)$r['payable_status']); ?></td><td><?php echo htmlspecialchars($r['created_date']); ?></td>
<td>
    <a class="action-text-btn" href="/biyo-system/admin/supplier_ledger?source_id=<?php echo (int)$r['water_source_id']; ?>">Ledger</a>
    <?php 
    echo ui_action_icons(
        '',
        '/biyo-system/admin/payables?edit=' . (int)$r['supplier_payable_id'],
        '/biyo-system/admin/payables?view=' . (int)$r['supplier_payable_id']
    ); 
    ?>
</td>
</tr><?php endforeach; ?></tbody></table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Payables';
$activePage = 'payables';
require __DIR__ . '/../includes/admin_layout.php';
?>




