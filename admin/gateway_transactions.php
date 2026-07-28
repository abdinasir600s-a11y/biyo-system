<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Gateway Transactions (admin/gateway_transactions.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa payment gateway transactions-ka (EVC-Plus API).
 * Wuxuu la socodsiiyaa lacag bixinnadii mobile-ka loo sameeyay.
 * 
 * GATEWAY STATUS LIFECYCLE:
 * Pending â†’ PendingConfirmation â†’ Success/Failed/Timeout
 * 
 * SHAQADA:
 * 1. Mark Callback: Marka gateway-gu callback soo diro
 * 2. Retry Confirm: Dib u isku dayi xaqiijinta
 * 3. Link Payment: Ku xidh payment record
 * 4. Search/Filter: Status, provider, phone, reference type, date range
 * 5. View Details: Request/Response payload view
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_callback']) && ctype_digit($_POST['gateway_txn_id'] ?? '')) {
    try {
        $stmt = $pdo->prepare("UPDATE payment_gateway_transactions SET callback_received_at = NOW(), gateway_status = IF(gateway_status='Pending', 'PendingConfirmation', gateway_status) WHERE gateway_txn_id = ?");
        $stmt->execute([(int)$_POST['gateway_txn_id']]);
        admin_set_flash('success', 'Callback marked as received.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Callback update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/gateway_transactions');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['retry_confirm']) && ctype_digit($_POST['gateway_txn_id'] ?? '')) {
    try {
        $stmt = $pdo->prepare("UPDATE payment_gateway_transactions SET gateway_status='PendingConfirmation' WHERE gateway_txn_id=?");
        $stmt->execute([(int)$_POST['gateway_txn_id']]);
        admin_set_flash('success', 'Retry confirm queued.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Retry failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/gateway_transactions');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['link_payment']) && ctype_digit($_POST['gateway_txn_id'] ?? '')) {
    try {
        $stmt = $pdo->prepare("UPDATE payment_gateway_transactions SET final_payment_id=?, gateway_status=IF(gateway_status='PendingConfirmation','Success',gateway_status), confirmed_at=IF(confirmed_at IS NULL, NOW(), confirmed_at) WHERE gateway_txn_id=?");
        $stmt->execute([(int)$_POST['final_payment_id'], (int)$_POST['gateway_txn_id']]);
        admin_set_flash('success', 'Payment linked to gateway transaction.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Link failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/gateway_transactions');
    exit();
}

$status = $_GET['status'] ?? '';
$provider = trim((string)($_GET['provider'] ?? ''));
$phone = trim((string)($_GET['phone'] ?? ''));
$referenceType = $_GET['reference_type'] ?? '';
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$where = [];
$params = [];
if ($status !== '') { $where[] = "gt.gateway_status = ?"; $params[] = $status; }
if ($provider !== '') { $where[] = "gt.provider_name LIKE ?"; $params[] = '%' . $provider . '%'; }
if ($phone !== '') { $where[] = "gt.phone_number LIKE ?"; $params[] = '%' . $phone . '%'; }
if ($referenceType !== '') { $where[] = "gt.reference_type = ?"; $params[] = $referenceType; }
if ($from !== '') { $where[] = "DATE(gt.requested_at) >= ?"; $params[] = $from; }
if ($to !== '') { $where[] = "DATE(gt.requested_at) <= ?"; $params[] = $to; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM payment_gateway_transactions gt $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$rowsStmt = $pdo->prepare("SELECT gt.gateway_txn_id, gt.reference_type, gt.reference_id, gt.provider_name, gt.provider_reference, gt.phone_number, gt.amount, gt.gateway_status, gt.requested_at, gt.final_payment_id FROM payment_gateway_transactions gt $sqlWhere ORDER BY gt.gateway_txn_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();
$successCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_gateway_transactions WHERE gateway_status='Success'")->fetchColumn();
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_gateway_transactions WHERE gateway_status='Pending'")->fetchColumn();
$failedCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_gateway_transactions WHERE gateway_status='Failed'")->fetchColumn();
$payments = $pdo->query("SELECT payment_id FROM payments ORDER BY payment_id DESC LIMIT 200")->fetchAll();
$paymentOptions = ['' => 'Select payment']; foreach($payments as $p){$paymentOptions[$p['payment_id']] = 'Payment #' . $p['payment_id'];}

$viewGateway = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT gt.* FROM payment_gateway_transactions gt WHERE gt.gateway_txn_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewGateway = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-mobile-button', 'value' => count($rows), 'label' => 'Gateway Transactions', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $successCount, 'label' => 'Success', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $pendingCount, 'label' => 'Pending', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $failedCount, 'label' => 'Failed', 'color' => 'c4'],
]);
?>
<section class="card">
<h3>Gateway Filters</h3>
<form class="ui-form" method="GET">
<?php echo ui_select('status','Status',[''=>'All','Pending'=>'Pending','PendingConfirmation'=>'PendingConfirmation','Success'=>'Success','Failed'=>'Failed','Cancelled'=>'Cancelled','Timeout'=>'Timeout'],$status,false); ?>
<?php echo ui_input('provider','Provider','text',$provider,'provider name',false); ?>
<?php echo ui_input('phone','Phone','text',$phone,'phone',false); ?>
<?php echo ui_select('reference_type','Reference Type',[''=>'All','CustomerOrder'=>'CustomerOrder','SupplierPayable'=>'SupplierPayable'],$referenceType,false); ?>
<?php echo ui_input('from','From','date',$from,'',false); ?>
<?php echo ui_input('to','To','date',$to,'',false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form>
</section>
<?php if ($viewGateway): ?>
<section class="card"><h3>Gateway Details</h3><table><tbody>
<tr><th>Provider</th><td><?php echo htmlspecialchars($viewGateway['provider_name']); ?></td><th>Status</th><td><?php echo htmlspecialchars($viewGateway['gateway_status']); ?></td></tr>
<tr><th>Amount</th><td><?php echo htmlspecialchars((string)$viewGateway['amount']); ?></td><th>Phone</th><td><?php echo htmlspecialchars($viewGateway['phone_number'] ?? '-'); ?></td></tr>
<tr><th>Provider Ref</th><td><?php echo htmlspecialchars($viewGateway['provider_reference'] ?? '-'); ?></td><th>Payment</th><td><?php echo htmlspecialchars((string)($viewGateway['final_payment_id'] ?? '-')); ?></td></tr>
<tr><th>Request Payload</th><td colspan="3"><pre><?php echo htmlspecialchars($viewGateway['request_payload'] ?? '-'); ?></pre></td></tr>
<tr><th>Response Payload</th><td colspan="3"><pre><?php echo htmlspecialchars($viewGateway['response_payload'] ?? '-'); ?></pre></td></tr>
</tbody></table></section>
<?php endif; ?>
<section class="card"><h3>Gateway Transactions</h3>
<table><thead><tr><th>Provider</th><th>Phone</th><th>Reference</th><th>Amount</th><th>Status</th><th>Requested</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr>
<td><?php echo htmlspecialchars($r['provider_name']); ?></td><td><?php echo htmlspecialchars($r['phone_number'] ?? '-'); ?></td><td><?php echo htmlspecialchars($r['reference_type'] . ' #' . $r['reference_id']); ?></td><td><?php echo htmlspecialchars((string)$r['amount']); ?></td><td><?php echo ui_status_badge((string)$r['gateway_status']); ?></td><td><?php echo htmlspecialchars($r['requested_at']); ?></td>
<td>
<a class="action-btn view" href="/biyo-system/admin/gateway_transactions?view=<?php echo (int)$r['gateway_txn_id']; ?>"><i class="fi fi-rr-eye"></i></a>
<form method="POST" style="display:inline;"><input type="hidden" name="gateway_txn_id" value="<?php echo (int)$r['gateway_txn_id']; ?>"><button class="action-btn edit" name="retry_confirm" value="1" type="submit"><i class="fi fi-rr-refresh"></i></button></form>
<form method="POST" style="display:inline;"><input type="hidden" name="gateway_txn_id" value="<?php echo (int)$r['gateway_txn_id']; ?>"><button class="action-btn edit" name="mark_callback" value="1" type="submit"><i class="fi fi-rr-bell-ring"></i></button></form>
<form method="POST" style="display:inline;">
<input type="hidden" name="gateway_txn_id" value="<?php echo (int)$r['gateway_txn_id']; ?>">
<select class="ui-input" name="final_payment_id" style="width:140px;display:inline-block;"><?php foreach($paymentOptions as $pv=>$pt): ?><option value="<?php echo htmlspecialchars((string)$pv); ?>" <?php echo (string)$pv === (string)($r['final_payment_id'] ?? '') ? 'selected' : ''; ?>><?php echo htmlspecialchars($pt); ?></option><?php endforeach; ?></select>
<button class="action-btn edit" name="link_payment" value="1" type="submit"><i class="fi fi-rr-link"></i></button>
</form>
</td>
</tr><?php endforeach; ?></tbody></table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Gateway Transactions';
$activePage = 'gateway';
require __DIR__ . '/../includes/admin_layout.php';
?>

