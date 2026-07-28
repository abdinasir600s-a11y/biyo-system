<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Driver Expense Requests (driver/expenses.php)
 * ============================================================================
 * 
 * Boggan wuxuu u oggolaanayaa driver-ka in uu codsiyo kharash (expense request).
 * Admin-ka ayaa oggolaan kara ama diidi kara codsiga.
 * 
 * DRIVER ACTIONS:
 * 1. CREATE: Codsiga kharash cusub (Fuel, Tax, Maintenance, Repair, Other)
 * 2. VIEW: Arkida status-ka codsiyadiisa
 * 3. FILTER: Status (Pending, Approved, Rejected, Paid)
 * 
 * EXPENSE TYPES: Fuel, Tax, Maintenance, Repair, Other
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
// Ensure we are a driver
if (!admin_is_driver()) {
    header('Location: /biyo-system/admin/expenses');
    exit();
}

$driverEmployeeId = admin_current_employee_id($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_expense'])) {
    try {
        $stmt = $pdo->prepare("INSERT INTO driver_expenses (employee_id, order_id, expense_type, amount_requested, approved_amount, paid_amount, description, status, notes) VALUES (?, NULL, ?, ?, 0, 0, ?, 'Pending', ?)");
        if ($driverEmployeeId <= 0) {
            throw new RuntimeException('Employee record not found.');
        }
        $requestedAmount = (float)($_POST['amount_requested'] ?? 0);
        if ($requestedAmount <= 0) {
            throw new RuntimeException('Amount Requested must be greater than 0.');
        }
        $stmt->execute([
            $driverEmployeeId,
            $_POST['expense_type'],
            $requestedAmount,
            $_POST['description'] ?: null,
            $_POST['notes'] ?: null
        ]);
        admin_set_flash('success', 'Expense request submitted.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Submission failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/driver/expenses');
    exit();
}

$statusFilter = $_GET['status'] ?? '';
$where = ["de.employee_id = ?"];
$params = [$driverEmployeeId ?: 0];

if ($statusFilter !== '') { $where[] = "de.status = ?"; $params[] = $statusFilter; }

$sqlWhere = 'WHERE ' . implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM driver_expenses de $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$rowsStmt = $pdo->prepare("
    SELECT de.* 
    FROM driver_expenses de 
    $sqlWhere 
    ORDER BY de.expense_id DESC 
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=" . ($driverEmployeeId ?: 0) . " AND status='Pending'")->fetchColumn();
$approvedCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=" . ($driverEmployeeId ?: 0) . " AND status='Approved'")->fetchColumn();
$paidCount = (int)$pdo->query("SELECT COUNT(*) FROM driver_expenses WHERE employee_id=" . ($driverEmployeeId ?: 0) . " AND status='Paid'")->fetchColumn();

$viewExpense = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT * FROM driver_expenses WHERE expense_id=? AND employee_id=?");
    $s->execute([(int)$_GET['view'], $driverEmployeeId ?: 0]);
    $viewExpense = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    // Request count cards (existing)
    ['icon' => 'fi fi-rr-gas-pump', 'value' => count($rows), 'label' => 'Total Requests', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $pendingCount, 'label' => 'Pending', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-check-circle', 'value' => $approvedCount, 'label' => 'Approved', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-money-check', 'value' => $paidCount, 'label' => 'Paid', 'color' => 'c4'],

]);
?>
<div class="page-actions"><button class="toggle-form-btn" type="button" data-open-modal="expenseModal">Request New Expense</button></div>

<section class="card">
<form class="ui-form" method="GET">
<?php echo ui_select('status','Filter Status',[''=>'All','Pending'=>'Pending','Approved'=>'Approved','Rejected'=>'Rejected','Paid'=>'Paid'],$statusFilter,false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters','apply_filters'); ?></div>
</form>
</section>

<?php if ($viewExpense): ?>
<div class="modal-backdrop" style="display:flex;">
    <div class="modal-card">
        <div class="modal-head">
            <h3>Expense Details</h3>
            <a href="/biyo-system/driver/expenses" class="modal-close-btn" style="text-decoration:none;">x</a>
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

<div id="expenseModal" class="modal-backdrop"><div class="modal-card">
<div class="modal-head"><h3>Request Expense</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
<form class="ui-form" method="POST">
<?php echo ui_select('expense_type','Expense Type',['Fuel'=>'Fuel','Tax'=>'Tax','Maintenance'=>'Maintenance','Repair'=>'Repair','Other'=>'Other']); ?>
<?php echo ui_input('amount_requested','Amount Requested','number', '', '', true, '', ['min' => '0.01', 'step' => '0.01']); ?>
<?php echo ui_input('description','Description','text','','optional',false); ?>
<?php echo ui_input('notes','Notes','text','','optional',false); ?>
<div class="ui-full"><?php echo ui_button('Submit Request','create_expense'); ?></div>
</form></div></div>

<section class="card">
    <h3>My Expense Requests</h3>
    <table>
        <thead><tr><th>Type</th><th>Requested</th><th>Approved</th><th>Paid</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach($rows as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['expense_type']); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['amount_requested']); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['approved_amount']); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['paid_amount']); ?></td>
                    <td><?php echo ui_status_badge((string)$r['status']); ?></td>
                    <td><?php echo htmlspecialchars($r['submitted_date']); ?></td>
                    <td>
                        <?php 
                        echo ui_action_icons(
                            '', // No delete for drivers
                            '', // No edit for drivers
                            '/biyo-system/driver/expenses?view=' . (int)$r['expense_id']
                        ); 
                        ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="7">No expense requests found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
<?php
$content = ob_get_clean();
$pageTitle = 'My Expenses';
$activePage = 'expenses';
require __DIR__ . '/../includes/admin_layout.php';
?>
