<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Fuel and Maintenance Expenses (admin/expenses.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa kharashyada driver-yada (fuel, maintenance, tax, etc.)
 * 
 * LIFECYCLE (Marxaladaha):
 * Pending Ã¢â€ â€™ Approved/Rejected Ã¢â€ â€™ Paid
 * 
 * ROLE-BASED ACCESS:
 * - Driver: Codsi kaliya (request expense), arki karaa kuwa uu diray
 * - Admin: Approve, Reject, Pay, Delete dhammaan expenses
 * 
 * SHAQADA:
 * 1. DELETE: Admin-ka keliya, expense tirtiritaan
 * 2. CREATE: Abuuritaanka expense cusub (driver ama admin)
 * 3. APPROVE/REJECT: Admin-ka keliya, go'aan gaarinta
 * 4. PAY: Admin-ka keliya, lacag bixinta expense-ka
 *    - Records payment, updates company account, triggers side effects
 * 5. Search/Filter/Pagination: Status, employee, expense type
 * 6. Summary Cards: Pending, Approved, Paid, Rejected counts
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
$driverEmployeeId = admin_current_employee_id($pdo);

if (!admin_is_driver() && isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM driver_expenses WHERE expense_id=?");
        $stmt->execute([(int)$_GET['delete']]);
        admin_set_flash('success', 'Expense deleted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/expenses');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_expense'])) {
    try {
        $stmt = $pdo->prepare("INSERT INTO driver_expenses (employee_id, order_id, expense_type, amount_requested, approved_amount, paid_amount, description, status, notes) VALUES (?, NULL, ?, ?, 0, 0, ?, 'Pending', ?)");
        $employeeId = admin_is_driver() ? ($driverEmployeeId ?: 0) : (int)$_POST['employee_id'];
        if ($employeeId <= 0) {
            throw new RuntimeException('Employee is required.');
        }
        $requestedAmount = (float)($_POST['amount_requested'] ?? 0);
        if ($requestedAmount <= 0) {
            throw new RuntimeException('Amount Requested must be greater than 0.');
        }
        $stmt->execute([
            $employeeId,
            $_POST['expense_type'],
            $requestedAmount,
            $_POST['description'] ?: null,
            $_POST['notes'] ?: null
        ]);
        admin_set_flash('success', 'Expense created.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/expenses');
    exit();
}

if (!admin_is_driver() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_expense'])) {
    try {
        $expenseId = (int)$_POST['expense_id'];
        $requestedAmount = (float)($_POST['amount_requested'] ?? 0);
        $approvedAmount = (float)($_POST['approved_amount'] ?? 0);
        $paidAmount = (float)($_POST['paid_amount'] ?? 0);
        if ($requestedAmount <= 0) {
            throw new RuntimeException('Amount Requested must be greater than 0.');
        }
        if ($approvedAmount < 0 || $paidAmount < 0) {
            throw new RuntimeException('Approved and paid amounts cannot be negative.');
        }
        $stmt = $pdo->prepare("UPDATE driver_expenses SET employee_id=?, order_id=NULL, expense_type=?, amount_requested=?, approved_amount=?, paid_amount=?, description=?, status=?, notes=? WHERE expense_id=?");
        $stmt->execute([
            (int)$_POST['employee_id'],
            $_POST['expense_type'],
            $requestedAmount,
            $approvedAmount,
            $paidAmount,
            $_POST['description'] ?: null,
            $_POST['status'],
            $_POST['notes'] ?: null,
            $expenseId
        ]);
        admin_set_flash('success', 'Expense updated.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/expenses');
    exit();
}

if (!admin_is_driver() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_expense']) && ctype_digit($_POST['expense_id'] ?? '')) {
    try {
        $expenseId = (int)$_POST['expense_id'];
        $approvedStatus = $_POST['approval_status'] === 'Rejected' ? 'Rejected' : 'Approved';
        $employeeId = admin_current_employee_id($pdo);
        $approvedAmount = $approvedStatus === 'Approved' ? (float)($_POST['approved_amount'] ?? 0) : 0;
        if ($approvedStatus === 'Approved' && $approvedAmount <= 0) {
            throw new RuntimeException('Approved Amount must be greater than 0.');
        }
        $stmt = $pdo->prepare("UPDATE driver_expenses SET approved_amount=?, approved_by_employee_id=?, approved_at=NOW(), status=?, notes=CONCAT(COALESCE(notes,''), IF(COALESCE(notes,'')='', '', '\n'), ?) WHERE expense_id=?");
        $stmt->execute([
            $approvedAmount,
            $employeeId,
            $approvedStatus,
            'Approval: ' . ($_POST['approval_note'] ?: '-'),
            $expenseId
        ]);
        admin_set_flash('success', 'Expense ' . strtolower($approvedStatus) . '.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Approval failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/expenses');
    exit();
}

if (!admin_is_driver() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_expense']) && ctype_digit($_POST['expense_id'] ?? '')) {
    try {
        $pdo->beginTransaction();
        $expenseId = (int)$_POST['expense_id'];
        $expenseStmt = $pdo->prepare("
            SELECT de.employee_id, de.approved_amount, de.paid_amount, de.status, u.phone AS employee_phone
            FROM driver_expenses de
            JOIN employees e ON e.employee_id = de.employee_id
            JOIN users u ON u.user_id = e.user_id
            WHERE de.expense_id=?
        ");
        $expenseStmt->execute([$expenseId]);
        $expense = $expenseStmt->fetch();
        if (!$expense) {
            throw new RuntimeException('Expense not found.');
        }
        if ($expense['status'] !== 'Approved' && $expense['status'] !== 'Paid') {
            throw new RuntimeException('Only approved expenses can be paid.');
        }
        $remaining = (float)$expense['approved_amount'] - (float)$expense['paid_amount'];
        $amount = (float)$_POST['pay_amount'];
        if ($amount <= 0 || $amount > $remaining) {
            throw new RuntimeException('Invalid pay amount. Remaining: ' . $remaining);
        }
        $methodId = (int)$_POST['payment_method_id'];
        $accountId = $_POST['company_account_id'] === '' ? admin_payment_method_default_account($pdo, $methodId) : (int)$_POST['company_account_id'];
        $isMobileMoney = admin_is_mobile_money_method($pdo, $methodId);
        if ($isMobileMoney) {
            $accountId = null;
        }
        if (!$accountId && !$isMobileMoney) {
            throw new RuntimeException('Company account required.');
        }
        $payerPhone = trim((string)($_POST['payer_phone'] ?? ''));
        $recordedBy = admin_current_employee_id($pdo);
        $gatewayResult = admin_charge_mobile_money_if_needed(
            $pdo,
            $methodId,
            'OUT',
            $payerPhone,
            'DriverExpense',
            $expenseId,
            null,
            null,
            $amount,
            $recordedBy,
            'Driver expense payment #' . $expenseId
        );
        $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;
        if (!$channelRef) {
            $channelRef = admin_mobile_money_phone_reference($pdo, $methodId, $payerPhone, true);
        }
        $payment = $pdo->prepare("INSERT INTO payments (reference_type, reference_id, employee_id, direction, payment_method_id, company_account_id, amount, payment_channel_reference, recorded_by_employee_id, notes) VALUES ('DriverExpense', ?, ?, 'OUT', ?, ?, ?, ?, ?, ?)");
        $payment->execute([
            $expenseId,
            (int)$expense['employee_id'],
            $methodId,
            $accountId,
            $amount,
            $channelRef,
            $recordedBy,
            $_POST['payment_note'] ?: null
        ]);
        admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
        if (!$isMobileMoney) {
            admin_update_company_account_balance($pdo, $accountId, 'OUT', $amount);
        }
        admin_apply_payment_side_effects($pdo, ['reference_type' => 'DriverExpense', 'reference_id' => $expenseId, 'amount' => $amount]);
        $pdo->commit();
        admin_set_flash('success', 'Expense payment recorded.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Payment failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/expenses');
    exit();
}

$emps = [];
if (admin_is_driver() && $driverEmployeeId) {
    $empStmt = $pdo->prepare("SELECT employee_id, full_name FROM employees WHERE employee_id = ? ORDER BY full_name");
    $empStmt->execute([$driverEmployeeId]);
    $emps = $empStmt->fetchAll();
} else {
    $emps = $pdo->query("SELECT employee_id, full_name FROM employees ORDER BY full_name")->fetchAll();
}

$methods = admin_active_payment_methods($pdo);
$accounts = $pdo->query("SELECT account_id, account_name FROM company_accounts WHERE status='Active' ORDER BY account_name")->fetchAll();
$eOptions=[''=>'Select employee']; foreach($emps as $x){$eOptions[$x['employee_id']]=$x['full_name'];}
$mOptions=[''=>'Select method']; foreach($methods as $x){$mOptions[$x['payment_method_id']]=$x['method_name'];}
$aOptions=[''=>'Select account']; foreach($accounts as $x){$aOptions[$x['account_id']]=$x['account_name'];}
$statusFilter = $_GET['status'] ?? '';
$search = trim((string)($_GET['search'] ?? ''));
$where = [];
$params = [];
if ($statusFilter !== '') { $where[] = "de.status = ?"; $params[] = $statusFilter; }
if ($search !== '') { $where[] = "(e.full_name LIKE ? OR de.expense_type LIKE ?)"; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
if (admin_is_driver()) { $where[] = "de.employee_id = ?"; $params[] = $driverEmployeeId ?: 0; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses de JOIN employees e ON e.employee_id=de.employee_id $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$rowsStmt = $pdo->prepare("SELECT de.expense_id, de.employee_id, e.full_name, de.order_id, de.expense_type, de.amount_requested, de.approved_amount, de.paid_amount, de.status, de.submitted_date FROM driver_expenses de JOIN employees e ON e.employee_id=de.employee_id $sqlWhere ORDER BY de.expense_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();
if (admin_is_driver()) {
    $pendingStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=? AND status='Pending'");
    $pendingStmt->execute([$driverEmployeeId ?: 0]);
    $pendingCount = (int)$pendingStmt->fetchColumn();
    $approvedStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=? AND status='Approved'");
    $approvedStmt->execute([$driverEmployeeId ?: 0]);
    $approvedCount = (int)$approvedStmt->fetchColumn();
    $rejectedStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=? AND status='Rejected'");
    $rejectedStmt->execute([$driverEmployeeId ?: 0]);
    $rejectedCount = (int)$rejectedStmt->fetchColumn();
    $paidStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=? AND status='Paid'");
    $paidStmt->execute([$driverEmployeeId ?: 0]);
    $paidCount = (int)$paidStmt->fetchColumn();
} else {
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE status='Pending'")->fetchColumn();
    $approvedCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE status='Approved'")->fetchColumn();
    $rejectedCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE status='Rejected'")->fetchColumn();
    $paidCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE status='Paid'")->fetchColumn();
}

$viewExpense = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $sql = "SELECT * FROM driver_expenses WHERE expense_id=?";
    $viewParams = [(int)$_GET['view']];
    if (admin_is_driver()) {
        $sql .= " AND employee_id=?";
        $viewParams[] = $driverEmployeeId ?: 0;
    }
    $s = $pdo->prepare($sql);
    $s->execute($viewParams);
    $viewExpense = $s->fetch();
}
$approveExpense = null;
if (!admin_is_driver() && isset($_GET['approve']) && ctype_digit($_GET['approve'])) {
    $s = $pdo->prepare("SELECT * FROM driver_expenses WHERE expense_id=?");
    $s->execute([(int)$_GET['approve']]);
    $approveExpense = $s->fetch();
}
$payExpense = null;
if (!admin_is_driver() && isset($_GET['pay']) && ctype_digit($_GET['pay'])) {
    $s = $pdo->prepare("SELECT * FROM driver_expenses WHERE expense_id=?");
    $s->execute([(int)$_GET['pay']]);
    $payExpense = $s->fetch();
}

if (!admin_is_driver() && isset($_GET['reject']) && ctype_digit($_GET['reject'])) {
    $_GET['approve'] = $_GET['reject'];
    $s = $pdo->prepare("SELECT * FROM driver_expenses WHERE expense_id=?");
    $s->execute([(int)$_GET['reject']]);
    $approveExpense = $s->fetch();
}

$editExpense = null;
if (!admin_is_driver() && isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM driver_expenses WHERE expense_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editExpense = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-gas-pump', 'value' => count($rows), 'label' => admin_is_driver() ? 'My Expenses' : 'Fuel and Maintenance Expenses', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $pendingCount, 'label' => 'Pending', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-check-circle', 'value' => $approvedCount, 'label' => 'Approved', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-money-check', 'value' => $paidCount . ' / ' . $rejectedCount, 'label' => 'Paid / Rejected', 'color' => 'c4'],
]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="expenseModal"><?php echo admin_is_driver() ? 'Request Expense' : 'New Expense'; ?></button></div>
<section class="card">
<form class="ui-form" method="GET">
<?php echo ui_select('status','Filter Status',[''=>'All','Pending'=>'Pending','Approved'=>'Approved','Rejected'=>'Rejected','Paid'=>'Paid'],$statusFilter,false); ?>
<?php echo ui_input('search','Search','text',$search,'employee/type',false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form>
</section>
<?php if ($viewExpense): ?>
<div class="modal-backdrop" style="display:flex;">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Expense Details</h3>
            <a href="/biyo-system/admin/expenses" class="modal-close-btn" style="text-decoration:none;">x</a>
        </div>
        <div style="padding:1.5rem;">
            <table><tbody>
            <tr><th>Type</th><td><?php echo htmlspecialchars($viewExpense['expense_type']); ?></td><th>Status</th><td><?php echo ui_status_badge((string)$viewExpense['status']); ?></td></tr>
            <tr><th>Requested</th><td><?php echo htmlspecialchars((string)$viewExpense['amount_requested']); ?></td><th>Approved</th><td><?php echo htmlspecialchars((string)$viewExpense['approved_amount']); ?></td></tr>
            <tr><th>Paid</th><td><?php echo htmlspecialchars((string)$viewExpense['paid_amount']); ?></td><th>Remaining</th><td><?php echo htmlspecialchars((string)((float)$viewExpense['approved_amount'] - (float)$viewExpense['paid_amount'])); ?></td></tr>
            <?php if (!empty($viewExpense['description'])): ?>
                <tr><th>Driver Note</th><td colspan="3"><?php echo htmlspecialchars($viewExpense['description']); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($viewExpense['notes'])): ?>
                <?php 
                $noteLines = explode("\n", $viewExpense['notes']);
                foreach ($noteLines as $index => $line):
                    if (trim($line) === '') continue;
                ?>
                <tr>
                    <th><?php echo $index === 0 ? 'Admin Note' : 'Log Entry'; ?></th>
                    <td colspan="3"><?php echo htmlspecialchars($line); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody></table>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if ($approveExpense): ?>
<div class="modal-backdrop" style="display:flex;">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Approve / Reject Expense</h3>
            <a href="/biyo-system/admin/expenses" class="modal-close-btn" style="text-decoration:none;">x</a>
        </div>
        <form class="ui-form" method="POST" style="padding:1.5rem;">
            <input type="hidden" name="expense_id" value="<?php echo (int)$approveExpense['expense_id']; ?>">
            <?php echo ui_input('approved_amount','Approved Amount','number',(string)$approveExpense['amount_requested'], '', true, '', ['min' => '0.01', 'step' => '0.01']); ?>
            <?php echo ui_select('approval_status','Decision',['Approved'=>'Approve','Rejected'=>'Reject'], isset($_GET['reject']) ? 'Rejected' : 'Approved'); ?>
            <div class="ui-full">
                <?php echo ui_input('approval_note','Approval Note','text','', 'optional', false); ?>
            </div>
            <div class="ui-full"><?php echo ui_button('Save Decision','approve_expense'); ?></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php if ($payExpense): ?>
<div class="modal-backdrop" style="display:flex;">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Pay Expense</h3>
            <a href="/biyo-system/admin/expenses" class="modal-close-btn" style="text-decoration:none;">x</a>
        </div>
        <form class="ui-form" method="POST" style="padding:1.5rem;">
            <input type="hidden" name="expense_id" value="<?php echo (int)$payExpense['expense_id']; ?>">
            <?php 
            $rem = max(0, (float)$payExpense['approved_amount'] - (float)$payExpense['paid_amount']);
            echo ui_input('pay_amount','Pay Amount','number', (string)$rem, 'Amount to pay', true, '', ['min' => '0.01', 'step' => '0.01', 'max' => $rem]); 
            ?>
            <?php echo ui_select('payment_method_id','Payment Method',$mOptions); ?>
            <input type="hidden" name="company_account_id" value="">
            <?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-evc-plus-phone-wrap" style="display:none;"', ui_input('payer_phone', 'EVC-Plus Phone', 'text', '', 'empty = system API phone', false, '', ['data-evc-plus-phone' => '1', 'data-evc-plus-optional' => '1'])); ?>
            <?php echo ui_input('payment_note','Notes','text','', 'optional', false); ?>
            <div class="ui-full"><?php echo ui_button('Record Expense Payment','pay_expense'); ?></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php if ($editExpense): ?>
<div class="modal-backdrop show" data-static-backdrop="1">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Edit Expense</h3>
            <a href="/biyo-system/admin/expenses" class="modal-close-btn" style="text-decoration:none;">x</a>
        </div>
        <form class="ui-form" method="POST" style="padding:1.5rem;">
            <input type="hidden" name="expense_id" value="<?php echo (int)$editExpense['expense_id']; ?>">
            <?php echo ui_select('employee_id','Employee',$eOptions, (string)$editExpense['employee_id']); ?>
            <?php echo ui_select('expense_type','Expense Type',['Fuel'=>'Fuel','Tax'=>'Tax','Maintenance'=>'Maintenance','Repair'=>'Repair','Other'=>'Other'], (string)$editExpense['expense_type']); ?>
            <?php echo ui_input('amount_requested','Amount Requested','number', (string)$editExpense['amount_requested'], '', true, '', ['min' => '0.01', 'step' => '0.01']); ?>
            <?php echo ui_input('approved_amount','Approved Amount','number', (string)$editExpense['approved_amount'], '', true, '', ['min' => '0', 'step' => '0.01']); ?>
            <?php echo ui_input('paid_amount','Paid Amount','number', (string)$editExpense['paid_amount'], '', true, '', ['min' => '0', 'step' => '0.01']); ?>
            <?php echo ui_select('status','Status',['Pending'=>'Pending','Approved'=>'Approved','Rejected'=>'Rejected','Paid'=>'Paid'], (string)$editExpense['status']); ?>
            <div class="ui-full">
                <?php echo ui_input('description','Description','text', (string)$editExpense['description'], 'optional', false); ?>
                <?php echo ui_input('notes','Notes','text', (string)$editExpense['notes'], 'optional', false); ?>
            </div>
            <div class="ui-full"><?php echo ui_button('Update Expense','update_expense'); ?></div>
        </form>
    </div>
</div>
<?php endif; ?>
<div id="expenseModal" class="modal-backdrop"><div class="modal-card">
<div class="modal-head"><h3><?php echo admin_is_driver() ? 'Request Expense' : 'New Expense'; ?></h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
<form class="ui-form" method="POST">
<?php if (!admin_is_driver()): ?>
<?php echo ui_select('employee_id','Employee',$eOptions); ?>
<?php endif; ?>
<?php echo ui_select('expense_type','Expense Type',['Fuel'=>'Fuel','Tax'=>'Tax','Maintenance'=>'Maintenance','Repair'=>'Repair','Other'=>'Other']); ?>
<?php echo ui_input('amount_requested','Amount Requested','number', '', '', true, '', ['min' => '0.01', 'step' => '0.01']); ?>
<?php echo ui_input('description','Description','text','','optional',false); ?>
<?php echo ui_input('notes','Notes','text','','optional',false); ?>
<div class="ui-full"><?php echo ui_button('Save Expense','create_expense'); ?></div>
</form></div></div>
<section class="card"><h3><?php echo admin_is_driver() ? 'My Expense Requests' : 'Fuel and Maintenance Expenses'; ?></h3>
<table><thead><tr><th>Driver</th><th>Type</th><th>Requested</th><th>Approved</th><th>Paid</th><th>Status</th><th>Date</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr>
<td><?php echo htmlspecialchars($r['full_name']); ?></td><td><?php echo htmlspecialchars($r['expense_type']); ?></td><td><?php echo htmlspecialchars((string)$r['amount_requested']); ?></td><td><?php echo htmlspecialchars((string)$r['approved_amount']); ?></td><td><?php echo htmlspecialchars((string)$r['paid_amount']); ?></td><td><?php echo ui_status_badge((string)$r['status']); ?></td><td><?php echo htmlspecialchars($r['submitted_date']); ?></td>
<td>
    <?php 
    $editUrl = '';
    if (!admin_is_driver()) {
        if ($r['status'] === 'Pending') $editUrl = '/biyo-system/admin/expenses?approve=' . (int)$r['expense_id'];
        elseif ($r['status'] === 'Approved') $editUrl = '/biyo-system/admin/expenses?pay=' . (int)$r['expense_id'];
        else $editUrl = '/biyo-system/admin/expenses?edit=' . (int)$r['expense_id'];
    }
    echo ui_action_icons(
        '',
        $editUrl,
        '/biyo-system/admin/expenses?view=' . (int)$r['expense_id']
    ); 
    ?>
</td>
</tr><?php endforeach; ?></tbody></table></section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = admin_is_driver() ? 'My Expenses' : 'Fuel and Maintenance Expenses';
$activePage = 'expenses';
require __DIR__ . '/../includes/admin_layout.php';
?>




