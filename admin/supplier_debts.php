<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Supplier Debts (admin/supplier_debts.php)
 * ============================================================================
 * 
 * Boggan wuxuu muujiyaa deynta supplier-yada biyaha (water sources).
 * Source kasta wuxuu leeyahay aggregate view (billed, paid, debt).
 * 
 * SHAQADA:
 * 1. Aggregate: GROUP BY water_source_id → SUM(original, paid, remaining)
 * 2. Summary: Total debt, total paid, debtor count, clear count
 * 3. Filter: Debtor (debt > 0) vs Clear (debt = 0)
 * 4. Search: Source name, contact, phone
 * 5. Action: Ledger link, View Source link
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(ws.source_name LIKE ? OR ws.owner_name LIKE ? OR ws.contact_phone LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$baseWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countSql = "
    SELECT COUNT(*) FROM (
        SELECT ws.water_source_id
        FROM water_sources ws
        LEFT JOIN supplier_payables sp ON sp.water_source_id = ws.water_source_id
        {$baseWhere}
        GROUP BY ws.water_source_id
    ) x
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$rowsSql = "
    SELECT
        ws.water_source_id,
        ws.source_name,
        ws.owner_name,
        ws.contact_phone,
        ws.source_type,
        ws.status AS source_status,
        COALESCE(SUM(sp.original_amount), 0) AS billed_total,
        COALESCE(SUM(sp.paid_amount), 0) AS paid_total,
        COALESCE(SUM(sp.remaining_amount), 0) AS debt_total
    FROM water_sources ws
    LEFT JOIN supplier_payables sp ON sp.water_source_id = ws.water_source_id
    {$baseWhere}
    GROUP BY ws.water_source_id, ws.source_name, ws.owner_name, ws.contact_phone, ws.source_type, ws.status
";

$having = '';
if ($statusFilter === 'Debtor') {
    $having = 'HAVING debt_total > 0';
} elseif ($statusFilter === 'Clear') {
    $having = 'HAVING debt_total <= 0';
}

$rowsSql .= " {$having} ORDER BY debt_total DESC, ws.water_source_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}";
$rowsStmt = $pdo->prepare($rowsSql);
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$totalDebt = (float)$pdo->query("SELECT COALESCE(SUM(remaining_amount),0) FROM supplier_payables")->fetchColumn();
$totalCredit = (float)$pdo->query("SELECT COALESCE(SUM(paid_amount),0) FROM supplier_payables")->fetchColumn();
$debtorCount = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT water_source_id FROM supplier_payables GROUP BY water_source_id HAVING SUM(remaining_amount) > 0) d")->fetchColumn();
$clearCount = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT ws.water_source_id FROM water_sources ws LEFT JOIN supplier_payables sp ON sp.water_source_id = ws.water_source_id GROUP BY ws.water_source_id HAVING COALESCE(SUM(sp.remaining_amount),0) <= 0) d")->fetchColumn();

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-wallet', 'value' => number_format($totalDebt, 2), 'label' => 'Total Supplier Debt', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-credit-card', 'value' => number_format($totalCredit, 2), 'label' => 'Total Supplier Paid', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => $debtorCount, 'label' => 'Debtor Suppliers', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $clearCount, 'label' => 'Clear Suppliers', 'color' => 'c4'],
]);
?>
<section class="card supplier-debt-filter-card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search', 'text', $search, 'name/owner/phone', false); ?>
        <?php echo ui_select('status', 'Debt Status', ['' => 'All', 'Debtor' => 'Debtor', 'Clear' => 'Clear'], $statusFilter, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<section class="card supplier-debt-table-card">
    <h3>Supplier Debt / Payables</h3>
    <table>
        <thead>
            <tr>
                <th>Source Name</th>
                <th>Owner Name</th>
                <th>Phone</th>
                <th>Total Billed</th>
                <th>Total Paid</th>
                <th>Total Debt</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php
                $debt = (float)$row['debt_total'];
                $debtStatus = $debt > 0 ? 'Active Debt' : 'Cleared';
            ?>
            <tr>
                <td><?php echo htmlspecialchars($row['source_name']); ?></td>
                <td><?php echo htmlspecialchars($row['owner_name'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars($row['contact_phone'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars(number_format((float)$row['billed_total'], 2)); ?></td>
                <td><?php echo htmlspecialchars(number_format((float)$row['paid_total'], 2)); ?></td>
                <td><?php echo htmlspecialchars(number_format($debt, 2)); ?></td>
                <td><?php echo ui_status_badge($debtStatus); ?></td>
                <td>
                    <?php if ($row['source_type'] !== 'Baraakad'): ?>
                        <a class="action-text-btn" href="/biyo-system/admin/supplier_ledger?source_id=<?php echo (int)$row['water_source_id']; ?>">Ledger</a>
                    <?php endif; ?>
                    <a class="action-text-btn" href="/biyo-system/admin/sources?view=<?php echo (int)$row['water_source_id']; ?>">View Source</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="8">No supplier records found for selected filters.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Supplier Debt';
$activePage = 'payables';
require __DIR__ . '/../includes/admin_layout.php';
?>
