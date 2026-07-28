<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Debts (admin/customer_debts.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa macaamiisha deynta ku leeyihiin (debt tracker).
 * Wuxuu isku daraa dhammaan orders-ka customer kasta, oo muujiyaa:
 * - Billed Total: Wadarta lacagta la dalacay
 * - Paid Total: Lacagta la bixiyay (credit)
 * - Debt Total: Lacagta weli la bixin (balance_due)
 * 
 * SHAQADA:
 * 1. Aggregate Query: SUM(customer_total_charge, paid_amount, balance_due)
 * 2. HAVING Filter: Debtor (debt > 0) vs Clear (debt = 0)
 * 3. Summary Cards: Total debt, total credit, debtor/clear counts
 * 4. Actions: View Ledger, View Customer profile
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

// ── SEARCH & FILTER PARAMETERS ──
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(c.customer_code LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$baseWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countSql = "
    SELECT COUNT(*) FROM (
        SELECT c.customer_id
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.customer_id AND o.order_status NOT IN ('Cancelled','Rejected')
        {$baseWhere}
        GROUP BY c.customer_id
    ) x
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$rowsSql = "
    SELECT
        c.customer_id,
        c.customer_code,
        c.full_name,
        c.phone,
        c.status AS customer_status,
        COALESCE(SUM(CASE WHEN o.order_status NOT IN ('Cancelled','Rejected') THEN o.customer_total_charge ELSE 0 END), 0) AS billed_total,
        COALESCE(SUM(CASE WHEN o.order_status NOT IN ('Cancelled','Rejected') THEN o.paid_amount ELSE 0 END), 0) AS paid_total,
        COALESCE(SUM(CASE WHEN o.order_status NOT IN ('Cancelled','Rejected') THEN o.balance_due ELSE 0 END), 0) AS debt_total
    FROM customers c
    LEFT JOIN orders o ON o.customer_id = c.customer_id
    {$baseWhere}
    GROUP BY c.customer_id, c.customer_code, c.full_name, c.phone, c.status
";

$having = '';
if ($statusFilter === 'Debtor') {
    $having = 'HAVING debt_total > 0';
} elseif ($statusFilter === 'Clear') {
    $having = 'HAVING debt_total <= 0';
}

$rowsSql .= " {$having} ORDER BY debt_total DESC, c.customer_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}";
$rowsStmt = $pdo->prepare($rowsSql);
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$totalDebt = (float)$pdo->query("
    SELECT COALESCE(SUM(balance_due),0)
    FROM orders
    WHERE order_status NOT IN ('Cancelled','Rejected')
")->fetchColumn();
$totalCredit = (float)$pdo->query("
    SELECT COALESCE(SUM(paid_amount),0)
    FROM orders
    WHERE order_status NOT IN ('Cancelled','Rejected')
")->fetchColumn();
$debtorCount = (int)$pdo->query("
    SELECT COUNT(*) FROM (
        SELECT c.customer_id
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.customer_id AND o.order_status NOT IN ('Cancelled','Rejected')
        GROUP BY c.customer_id
        HAVING COALESCE(SUM(o.balance_due),0) > 0
    ) d
")->fetchColumn();
$clearCount = (int)$pdo->query("
    SELECT COUNT(*) FROM (
        SELECT c.customer_id
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.customer_id AND o.order_status NOT IN ('Cancelled','Rejected')
        GROUP BY c.customer_id
        HAVING COALESCE(SUM(o.balance_due),0) <= 0
    ) d
")->fetchColumn();

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-wallet', 'value' => $totalDebt, 'display_value' => number_format($totalDebt, 2), 'label' => 'Total Customer Debt', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-credit-card', 'value' => $totalCredit, 'display_value' => number_format($totalCredit, 2), 'label' => 'Total Paid on Orders', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $debtorCount, 'label' => 'Debtor Customers', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $clearCount, 'label' => 'Clear Customers', 'color' => 'c4'],
]);
?>
<section class="card customer-debt-filter-card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search', 'text', $search, 'name/code/phone', false); ?>
        <?php echo ui_select('status', 'Debt Status', ['' => 'All', 'Debtor' => 'Debtor', 'Clear' => 'Clear'], $statusFilter, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<section class="card customer-debt-list-card">
    <h3>Customer Debt / Credit</h3>
    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Customer</th>
                <th>Phone</th>
                <th>Billed</th>
                <th>Paid on Orders</th>
                <th>Debt (Due)</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php
                $debt = (float)$row['debt_total'];
                $debtStatus = $debt > 0 ? 'Partially Paid' : 'Paid';
            ?>
            <tr>
                <td><?php echo htmlspecialchars($row['customer_code']); ?></td>
                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                <td><?php echo htmlspecialchars($row['phone'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars(number_format((float)$row['billed_total'], 2)); ?></td>
                <td><?php echo htmlspecialchars(number_format((float)$row['paid_total'], 2)); ?></td>
                <td><?php echo htmlspecialchars(number_format($debt, 2)); ?></td>
                <td><?php echo ui_status_badge($debtStatus); ?></td>
                <td>
                    <a class="action-text-btn" href="/biyo-system/admin/customer_ledger?customer_id=<?php echo (int)$row['customer_id']; ?>">Ledger</a>
                    <a class="action-text-btn" href="/biyo-system/admin/customers?view=<?php echo (int)$row['customer_id']; ?>">View Customer</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="8">No customer debt records found for selected filters.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Customer Debt';
$activePage = 'customer_debt';
require __DIR__ . '/../includes/admin_layout.php';
?>
