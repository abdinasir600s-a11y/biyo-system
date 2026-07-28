<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Payments Hub (admin/payments.php)
 * ============================================================================
 * 
 * Boggan waa xarunta lacag bixinnada oo dhan (Central Payment Hub).
 * Wuxuu maamulaa dhammaan noocyada lacag bixinnada system-ka.
 * 
 * REFERENCE TYPES (Noocyada Lacag Bixinta):
 * - CustomerOrder (IN): Macmiilka lacag bixinta order-kiisa
 * - DebtPayment (IN): Macmiilka deyntiisa bixinta
 * - SupplierPayable (OUT): Supplier-ka lacag siinta
 * - DriverExpense (OUT): Driver-ka kharash bixinta
 * - EmployeeSalary (OUT): Shaqaalaha mushaharka
 * 
 * DIRECTION RULES:
 * - IN: CustomerOrder, DebtPayment (lacag soo gal)
 * - OUT: SupplierPayable, DriverExpense, EmployeeSalary (lacag bixis)
 * 
 * SIDE EFFECTS: Payment recording waxay trigger-garaysaa:
 * - Order paid_amount update
 * - Payable paid_amount update
 * - Expense paid_amount update
 * - Company account balance adjustment
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        admin_soft_delete($pdo, 'payments', 'payment_id', (int)$_GET['delete'], 'Payment');
        admin_set_flash('success', 'Payment archived.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Delete failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payments');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reverse_payment']) && ctype_digit($_POST['payment_id'] ?? '')) {
    try {
        $pdo->beginTransaction();
        $reversalId = admin_reverse_payment($pdo, (int)$_POST['payment_id'], trim((string)($_POST['reason'] ?? '')));
        $pdo->commit();
        admin_set_flash('success', 'Payment reversed. Reversal payment #' . $reversalId . ' created.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Reverse failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payments');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payment'])) {
    try {
        $pdo->beginTransaction();
        $employeeId = admin_current_employee_id($pdo);
        $referenceType = $_POST['reference_type'];
        $referenceId = (int)$_POST['reference_id'];
        if ($referenceType === 'SupplierPayable' && ctype_digit($_POST['payable_reference_id'] ?? '')) {
            $referenceId = (int)$_POST['payable_reference_id'];
        } elseif ($referenceType === 'DriverExpense' && ctype_digit($_POST['expense_reference_id'] ?? '')) {
            $referenceId = (int)$_POST['expense_reference_id'];
        } elseif ($referenceType === 'DebtPayment' && ctype_digit($_POST['payment_customer_id'] ?? '')) {
            $referenceId = (int)$_POST['payment_customer_id'];
        } elseif ($referenceType === 'EmployeeSalary' && ctype_digit($_POST['employee_id'] ?? '')) {
            $referenceId = (int)$_POST['employee_id'];
        }
        $amount = (float)$_POST['amount'];
        if ($amount <= 0) {
            throw new RuntimeException('Amount must be greater than zero.');
        }

        $direction = $_POST['direction'];
        if (in_array($referenceType, ['CustomerOrder', 'DebtPayment'], true) && $direction !== 'IN') {
            throw new RuntimeException($referenceType . ' payment direction must be IN.');
        }
        if (in_array($referenceType, ['SupplierPayable', 'DriverExpense', 'EmployeeSalary'], true) && $direction !== 'OUT') {
            throw new RuntimeException($referenceType . ' payment direction must be OUT.');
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
        $payerPhone = trim((string)($_POST['payer_phone'] ?? ''));

        $customerId = null;
        $waterSourceId = null;
        $employeeReferenceId = null;

        if ($referenceType === 'CustomerOrder') {
            $r = $pdo->prepare("SELECT customer_id, balance_due FROM orders WHERE order_id = ?");
            $r->execute([$referenceId]);
            $row = $r->fetch();
            if (!$row) { throw new RuntimeException('Order not found.'); }
            if ($amount > (float)$row['balance_due']) { throw new RuntimeException('Overpayment not allowed for order.'); }
            $customerId = (int)$row['customer_id'];
        } elseif ($referenceType === 'DebtPayment') {
            $customerId = $referenceId;
            $r = $pdo->prepare("
                SELECT c.phone, COALESCE(SUM(o.balance_due), 0) AS debt_total
                FROM customers c
                LEFT JOIN orders o
                    ON o.customer_id = c.customer_id
                    AND o.balance_due > 0
                    AND o.order_status NOT IN ('Cancelled','Rejected')
                WHERE c.customer_id = ?
                GROUP BY c.customer_id, c.phone
            ");
            $r->execute([$customerId]);
            $row = $r->fetch();
            if (!$row) { throw new RuntimeException('Customer not found.'); }
            if ((float)$row['debt_total'] <= 0) { throw new RuntimeException('Customer has no outstanding debt.'); }
            if ($amount > (float)$row['debt_total'] + 0.01) { throw new RuntimeException('Payment exceeds total customer debt.'); }
            if (admin_is_mobile_money_method($pdo, $methodId) && $payerPhone === '') {
                $payerPhone = trim((string)($row['phone'] ?? ''));
            }
        } elseif ($referenceType === 'SupplierPayable') {
            $r = $pdo->prepare("
                SELECT sp.water_source_id, sp.remaining_amount
                FROM supplier_payables sp
                WHERE sp.supplier_payable_id = ?
            ");
            $r->execute([$referenceId]);
            $row = $r->fetch();
            if (!$row) { throw new RuntimeException('Payable not found.'); }
            if ($amount > (float)$row['remaining_amount']) { throw new RuntimeException('Overpayment not allowed for payable.'); }
            $waterSourceId = (int)$row['water_source_id'];
        } elseif ($referenceType === 'DriverExpense') {
            $r = $pdo->prepare("SELECT employee_id, (approved_amount - paid_amount) AS remaining FROM driver_expenses WHERE expense_id = ?");
            $r->execute([$referenceId]);
            $row = $r->fetch();
            if (!$row) { throw new RuntimeException('Expense not found.'); }
            if ($amount > (float)$row['remaining']) { throw new RuntimeException('Overpayment not allowed for expense.'); }
            $employeeReferenceId = (int)$row['employee_id'];
        } elseif ($referenceType === 'EmployeeSalary') {
            $r = $pdo->prepare("SELECT employee_id, salary_type, basic_salary FROM employees WHERE employee_id = ? AND status = 'Active'");
            $r->execute([$referenceId]);
            $row = $r->fetch();
            if (!$row) { throw new RuntimeException('Employee not found.'); }
            if (($row['salary_type'] ?? '') !== 'Monthly') { throw new RuntimeException('Only monthly employees can be paid from Employee Salary.'); }
            if ($amount > (float)$row['basic_salary']) { throw new RuntimeException('Salary payment cannot exceed the employee monthly salary.'); }
            $employeeReferenceId = (int)$row['employee_id'];
        }

        if ($isMobileMoney && $payerPhone === '') {
            throw new RuntimeException('Please enter the mobile money phone number.');
        }

        $gatewayResult = admin_charge_mobile_money_if_needed(
            $pdo,
            $methodId,
            $direction,
            $payerPhone,
            $referenceType,
            $referenceId,
            $customerId,
            $waterSourceId,
            $amount,
            $employeeId,
            $referenceType . ' payment #' . $referenceId
        );
        $channelRef = $gatewayResult ? ($gatewayResult['transaction_id'] ?: $gatewayResult['issuer_transaction_id'] ?: $gatewayResult['reference_id']) : null;
        if (!$channelRef) {
            $channelRef = admin_mobile_money_phone_reference($pdo, $methodId, $payerPhone, $direction === 'OUT');
        }

        $stmt = $pdo->prepare("INSERT INTO payments (reference_type, reference_id, customer_id, water_source_id, employee_id, direction, payment_method_id, company_account_id, amount, payment_channel_reference, notes, recorded_by_employee_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$referenceType, $referenceId, $customerId, $waterSourceId, $employeeReferenceId, $direction, $methodId, $accountId, $amount, $channelRef, $_POST['notes'] ?: null, $employeeId]);
        $newPaymentId = (int)$pdo->lastInsertId();
        admin_link_gateway_payment($pdo, (int)($gatewayResult['gateway_txn_id'] ?? 0), (int)$pdo->lastInsertId());
        if (!$isMobileMoney) {
            admin_update_company_account_balance($pdo, $accountId, $direction, $amount);
        }
        if ($referenceType === 'DebtPayment') {
            $remaining = $amount;
            $orderQuery = $pdo->prepare("
                SELECT order_id, balance_due
                FROM orders
                WHERE customer_id = ?
                    AND balance_due > 0
                    AND order_status NOT IN ('Cancelled','Rejected')
                ORDER BY order_id ASC
            ");
            $orderQuery->execute([$customerId]);
            while ($remaining > 0 && ($orderRow = $orderQuery->fetch())) {
                $toApply = min($remaining, (float)$orderRow['balance_due']);
                $pdo->prepare("UPDATE orders SET paid_amount = paid_amount + ?, balance_due = GREATEST(0, balance_due - ?) WHERE order_id = ?")
                    ->execute([$toApply, $toApply, (int)$orderRow['order_id']]);
                $pdo->prepare("UPDATE orders SET payment_status = CASE WHEN balance_due <= 0 THEN 'Paid' WHEN paid_amount > 0 THEN 'Partially Paid' ELSE 'Unpaid' END WHERE order_id = ?")
                    ->execute([(int)$orderRow['order_id']]);
                $remaining -= $toApply;
            }
        } else {
            admin_apply_payment_side_effects($pdo, ['reference_type' => $referenceType, 'reference_id' => $referenceId, 'amount' => $amount]);
        }
        admin_log_audit($pdo, 'record_payment', 'Payment', $newPaymentId, null, ['reference_type' => $referenceType, 'reference_id' => $referenceId, 'amount' => $amount, 'direction' => $direction]);
        $pdo->commit();
        admin_set_flash('success', 'Payment recorded.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Payment failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payments');
    exit();
}

$methods = admin_active_payment_methods($pdo);
$accounts = $pdo->query("SELECT account_id, account_name FROM company_accounts ORDER BY account_name")->fetchAll();
$customers = $pdo->query("SELECT customer_id, full_name, phone FROM customers ORDER BY full_name")->fetchAll();
$customerOrders = $pdo->query("
    SELECT o.order_id, o.order_no, o.customer_id, o.balance_due, o.created_at, c.full_name, c.phone
    FROM orders o
    JOIN customers c ON c.customer_id = o.customer_id
    WHERE o.balance_due > 0
    ORDER BY o.order_id DESC
")->fetchAll();
$supplierPayables = $pdo->query("
    SELECT sp.supplier_payable_id, sp.purchase_id, sp.remaining_amount, ws.source_name, ws.contact_phone
    FROM supplier_payables sp
    LEFT JOIN water_sources ws ON ws.water_source_id = sp.water_source_id
    WHERE sp.remaining_amount > 0
    ORDER BY sp.supplier_payable_id DESC
")->fetchAll();
$driverExpenses = $pdo->query("
    SELECT de.expense_id, de.employee_id, de.approved_amount, de.paid_amount, e.full_name
    FROM driver_expenses de
    LEFT JOIN employees e ON e.employee_id = de.employee_id
    WHERE de.status IN ('Approved','Paid')
      AND COALESCE(de.approved_amount, 0) > COALESCE(de.paid_amount, 0)
    ORDER BY de.expense_id DESC
")->fetchAll();
$employees = $pdo->query("SELECT employee_id, full_name, basic_salary FROM employees WHERE status='Active' AND salary_type='Monthly' ORDER BY full_name")->fetchAll();
$customerDebtRows = $pdo->query("
    SELECT c.customer_id, c.phone, COALESCE(SUM(o.balance_due), 0) AS debt_total
    FROM customers c
    LEFT JOIN orders o
        ON o.customer_id = c.customer_id
        AND o.balance_due > 0
        AND o.order_status NOT IN ('Cancelled','Rejected')
    GROUP BY c.customer_id, c.phone
")->fetchAll();
$search = trim((string)($_GET['search'] ?? ''));
$typeFilter = trim((string)($_GET['type'] ?? ''));
$where = [];
$params = [];
$where[] = "p.deleted_at IS NULL";
if ($search !== '') { $where[] = "(p.reference_id LIKE ?)"; $params[] = '%' . $search . '%'; }
if ($typeFilter !== '') { $where[] = "p.reference_type = ?"; $params[] = $typeFilter; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM payments p $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$paymentsStmt = $pdo->prepare("
    SELECT p.payment_id, p.payment_date, p.reference_type, p.reference_id, p.amount, p.direction, p.reversed_at, pm.method_name, ca.account_name, c.full_name AS customer_name
    FROM payments p 
    JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
    LEFT JOIN company_accounts ca ON ca.account_id = p.company_account_id
    LEFT JOIN customers c ON c.customer_id = p.customer_id
    $sqlWhere
    ORDER BY p.payment_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$paymentsStmt->execute($params);
$payments = $paymentsStmt->fetchAll();

$paymentCount = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE deleted_at IS NULL")->fetchColumn();
$inCount = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE direction='IN' AND deleted_at IS NULL")->fetchColumn();
$outCount = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE direction='OUT' AND deleted_at IS NULL")->fetchColumn();
$customerOrderCount = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE reference_type='CustomerOrder' AND deleted_at IS NULL")->fetchColumn();

$methodOptions = ['' => 'Select method'];
foreach ($methods as $m) { $methodOptions[$m['payment_method_id']] = $m['method_name']; }
$methodDefaults = [];
foreach ($methods as $m) { $methodDefaults[(string)$m['payment_method_id']] = (string)$m['default_account_id']; }
$accountOptions = ['' => 'Select account'];
foreach ($accounts as $a) { $accountOptions[$a['account_id']] = $a['account_name']; }
$customerOptions = ['' => 'Select customer']; foreach ($customers as $c) { $customerOptions[$c['customer_id']] = $c['full_name']; }
$orderOptions = ['' => 'Select order'];
$paymentReferenceMeta = [];
foreach ($customerDebtRows as $debtRow) {
    $paymentReferenceMeta['DebtPayment'][(string)$debtRow['customer_id']] = [
        'amount' => number_format((float)$debtRow['debt_total'], 2, '.', ''),
        'phone' => (string)($debtRow['phone'] ?? ''),
    ];
}
foreach ($customerOrders as $o) {
    $due = (float)$o['balance_due'];
    $orderOptions[$o['order_id']] = $o['order_no'] . ' | ' . $o['full_name'] . ' | Due: ' . number_format($due, 2) . ' | ' . date('Y-m-d', strtotime((string)$o['created_at']));
    $paymentReferenceMeta['CustomerOrder'][(string)$o['order_id']] = [
        'amount' => number_format($due, 2, '.', ''),
        'customer_id' => (string)$o['customer_id'],
        'phone' => (string)($o['phone'] ?? ''),
    ];
}
$payableOptions = ['' => 'Select payable'];
foreach ($supplierPayables as $p) {
    $due = (float)$p['remaining_amount'];
    $payableOptions[$p['supplier_payable_id']] = ($p['source_name'] ?: 'Supplier') . ' | Payable #' . $p['supplier_payable_id'] . ' | Due: ' . number_format($due, 2);
    $paymentReferenceMeta['SupplierPayable'][(string)$p['supplier_payable_id']] = [
        'amount' => number_format($due, 2, '.', ''),
        'phone' => '',
    ];
}
$expenseOptions = ['' => 'Select expense'];
foreach ($driverExpenses as $e) {
    $due = max(0, (float)$e['approved_amount'] - (float)$e['paid_amount']);
    if ($due <= 0) { continue; }
    $expenseOptions[$e['expense_id']] = ($e['full_name'] ?: 'Driver') . ' | Expense #' . $e['expense_id'] . ' | Due: ' . number_format($due, 2);
    $paymentReferenceMeta['DriverExpense'][(string)$e['expense_id']] = ['amount' => number_format($due, 2, '.', '')];
}
$employeeOptions = ['' => 'Select employee'];
foreach ($employees as $e) {
    $employeeOptions[$e['employee_id']] = $e['full_name'] . ' | Salary: ' . number_format((float)$e['basic_salary'], 2);
    $paymentReferenceMeta['EmployeeSalary'][(string)$e['employee_id']] = [
        'amount' => number_format((float)$e['basic_salary'], 2, '.', ''),
    ];
}

$viewPayment = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM payments WHERE payment_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewPayment = $s->fetch();
}
$editPayment = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM payments WHERE payment_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editPayment = $s->fetch();
}
$reversePayment = null;
if (isset($_GET['reverse']) && ctype_digit($_GET['reverse'])) {
    $s = $pdo->prepare("SELECT * FROM payments WHERE payment_id=? AND deleted_at IS NULL");
    $s->execute([(int)$_GET['reverse']]);
    $reversePayment = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-credit-card', 'value' => $paymentCount, 'label' => 'Total Payments', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-arrow-circle-up', 'value' => $inCount, 'label' => 'IN Payments', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-arrow-circle-down', 'value' => $outCount, 'label' => 'OUT Payments', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-file-invoice-dollar', 'value' => $customerOrderCount, 'label' => 'Customer Orders', 'color' => 'c4'],
]);
?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="paymentModal">New Payment</button>
</div>
<section class="card"><form class="ui-form" method="GET">
<?php echo ui_input('search', 'Search Ref', 'text', $search, 'reference id', false); ?>
<?php echo ui_select('type', 'Reference Type', ['' => 'All', 'CustomerOrder' => 'CustomerOrder', 'DebtPayment' => 'DebtPayment', 'SupplierPayable' => 'SupplierPayable', 'EmployeeSalary' => 'EmployeeSalary', 'DriverExpense' => 'Fuel and Maintenance Expense'], $typeFilter, false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
</form></section>
<?php if ($viewPayment): ?>
<section class="card"><h3>Payment Details</h3><table><tbody>
<tr><th>ID</th><td><?php echo (int)$viewPayment['payment_id']; ?></td><th>Type</th><td><?php echo htmlspecialchars($viewPayment['reference_type']); ?></td></tr>
<tr><th>Reference</th><td><?php echo (int)$viewPayment['reference_id']; ?></td><th>Direction</th><td><?php echo htmlspecialchars($viewPayment['direction']); ?></td></tr>
<tr><th>Amount</th><td><?php echo htmlspecialchars((string)$viewPayment['amount']); ?></td><th>Date</th><td><?php echo htmlspecialchars($viewPayment['payment_date']); ?></td></tr>
</tbody></table></section>
<?php endif; ?>
<?php if ($reversePayment): ?>
<section class="card">
    <h3>Reverse Payment #<?php echo (int)$reversePayment['payment_id']; ?></h3>
    <form class="ui-form" method="POST">
        <input type="hidden" name="payment_id" value="<?php echo (int)$reversePayment['payment_id']; ?>">
        <div class="ui-field"><label>Amount</label><input class="ui-input" type="text" value="<?php echo htmlspecialchars(number_format((float)$reversePayment['amount'], 2)); ?>" readonly></div>
        <div class="ui-field"><label>Direction</label><input class="ui-input" type="text" value="<?php echo htmlspecialchars((string)$reversePayment['direction']); ?>" readonly></div>
        <?php echo ui_input('reason', 'Reason', 'text', '', 'e.g. wrong amount or duplicate payment', true); ?>
        <div class="ui-full"><?php echo ui_button('Reverse Payment', 'reverse_payment'); ?></div>
    </form>
</section>
<?php endif; ?>
<div id="paymentModal" class="modal-backdrop">
    <div class="modal-card payment-modal-card">
        <div class="modal-head">
            <h3>New Payment</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <input type="hidden" id="methodDefaultsData" value="<?php echo htmlspecialchars(json_encode($methodDefaults)); ?>">
            <input type="hidden" id="paymentReferenceMeta" value="<?php echo htmlspecialchars(json_encode($paymentReferenceMeta), ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo ui_select('reference_type', 'Payment For', [
                'CustomerOrder' => 'Customer Order Payment',
                'DebtPayment' => 'Customer Debt Payment',
                'SupplierPayable' => 'Supplier Payable',
                'DriverExpense' => 'Fuel and Maintenance Expense',
                'EmployeeSalary' => 'Employee Salary',
            ]); ?>
            <div class="payment-customer-wrap">
                <?php echo ui_select('payment_customer_id', 'Customer', $customerOptions, '', false); ?>
            </div>
            <?php echo str_replace('<select class="ui-input"', '<select class="ui-input payment-reference-select"', ui_select('reference_id', 'Customer Order', $orderOptions, '', false)); ?>
            <div class="payment-payable-wrap" style="display:none;"><?php echo ui_select('payable_reference_id', 'Supplier Payable', $payableOptions, '', false); ?></div>
            <div class="payment-expense-wrap" style="display:none;"><?php echo ui_select('expense_reference_id', 'Fuel and Maintenance Expense', $expenseOptions, '', false); ?></div>
            <div class="payment-salary-wrap" style="display:none;"><?php echo ui_select('employee_id', 'Employee', $employeeOptions, '', false); ?></div>
            <input type="hidden" name="direction" value="IN">
            <?php echo ui_select('payment_method_id', 'Payment Method', $methodOptions); ?>
            <input type="hidden" name="company_account_id" value="">
            <?php echo str_replace('<div class="ui-field"', '<div class="ui-field js-evc-plus-phone-wrap" style="display:none;"', ui_input('payer_phone', 'Mobile Money Phone', 'text', '', 'Enter phone no', false, '', ['data-evc-plus-phone' => '1', 'autocomplete' => 'off'])); ?>
            <?php echo ui_input('amount', 'Amount', 'number', '', 'Auto-filled from selected reference', true, '', ['min' => '0.01', 'step' => 'any']); ?>
            <?php echo ui_input('notes', 'Notes', 'text', '', 'optional', false); ?>
            <div class="ui-full"><?php echo ui_button('Save Payment', 'record_payment'); ?></div>
        </form>
    </div>
</div>

<section class="card">
    <h3>Recent Payments</h3>
    <table>
        <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Direction</th><th>Method</th><th>Amount</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $paymentRowIndex => $row): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['payment_date']); ?></td>
                <td>
                    <?php 
                    if ($row['reference_type'] === 'DebtPayment') {
                        echo '<span style="color:#27ae60; font-weight:bold;">Cust Debt Pay</span>';
                    } elseif ($row['reference_type'] === 'SupplierDebtPay') {
                        echo '<span style="color:#e67e22; font-weight:bold;">Supp Debt Pay</span>';
                    } else {
                        echo htmlspecialchars($row['reference_type']); 
                    }
                    ?>
                </td>
                <td>
                    <?php 
                    $displayReferenceNo = (int)$pagination['offset'] + (int)$paymentRowIndex + 1;
                    if ($row['reference_type'] === 'DebtPayment') {
                        echo $displayReferenceNo . ' — Customer: ' . htmlspecialchars($row['customer_name'] ?? 'Unknown');
                    } elseif ($row['reference_type'] === 'SupplierDebtPay') {
                        echo $displayReferenceNo . ' — Source: ' . htmlspecialchars($row['water_source_name'] ?? 'Unknown');
                    } else {
                        echo $displayReferenceNo;
                    }
                    ?>
                </td>
                <td><?php echo ui_status_badge((string)$row['direction']); ?></td>
                <td><?php echo htmlspecialchars($row['method_name']); ?></td>
                <td><?php echo htmlspecialchars(number_format((float)$row['amount'], 2)); ?></td>
                <td>
                    <?php if (empty($row['reversed_at'])): ?>
                        <a class="action-btn warning" href="/biyo-system/admin/payments?reverse=<?php echo (int)$row['payment_id']; ?>" title="Reverse"><i class="fi fi-rr-undo"></i></a>
                    <?php else: ?>
                        <span class="action-btn warning action-state-icon" title="Reversed"><i class="fi fi-rr-undo"></i></span>
                    <?php endif; ?>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/payments?edit=' . (int)$row['payment_id'],
                        '/biyo-system/admin/payments?view=' . (int)$row['payment_id']
                    ); 
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?><tr><td colspan="8">No payments found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Payments';
$activePage = 'payments';
require __DIR__ . '/../includes/admin_layout.php';
?>






