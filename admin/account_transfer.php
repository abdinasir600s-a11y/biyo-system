<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Account Transfer (admin/account_transfer.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa lacag wareejinta (transfer) laba company account 
 * oo kala duwan dhexdooda. Tusaale: Cash Box → Bank Account.
 * 
 * SHAQADA:
 * 1. Table abuuritaanka (auto-create account_transfers)
 * 2. POST Handler: Transfer cusub diiwaangelinta
 *    - Validation: same account check, amount > 0, balance check
 *    - Transaction: debit source, credit destination, record transfer
 * 3. Search & Filter: Raadinta transfers
 * 4. Pagination: 20 transfer per page
 * 5. UI: Summary cards, modal form, transfer history table
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

// ── TABLE AUTO-CREATE (Haddii table-ku uusan jirin, abuuri) ──
// account_transfers: Diiwaanka lacag wareejinta accounts dhexdooda
$pdo->exec("CREATE TABLE IF NOT EXISTS account_transfers (
    transfer_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_account_id BIGINT UNSIGNED NOT NULL,
    to_account_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_transfer_from FOREIGN KEY (from_account_id) REFERENCES company_accounts(account_id),
    CONSTRAINT fk_transfer_to FOREIGN KEY (to_account_id) REFERENCES company_accounts(account_id)
)");

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_transfer'])) {
    $fromId = (int)$_POST['from_account_id'];
    $toId = (int)$_POST['to_account_id'];
    $amountRaw = trim((string)($_POST['amount'] ?? ''));
    $amount = preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/', $amountRaw)
        ? round((float)$amountRaw, 2)
        : -1;
    $notes = $_POST['notes'] ?? '';

    if ($fromId === $toId) {
        admin_set_flash('error', 'Cannot transfer to the same account.');
    } elseif ($amount <= 0) {
        admin_set_flash('error', 'Amount must be greater than zero. Decimals are allowed.');
    } else {
        try {
            $pdo->beginTransaction();

            // Check balance
            $stmt = $pdo->prepare("SELECT balance FROM company_accounts WHERE account_id = ? FOR UPDATE");
            $stmt->execute([$fromId]);
            $fromBalance = (float)$stmt->fetchColumn();

            if ($fromBalance < $amount) {
                throw new Exception("Insufficient balance in the source account.");
            }

            // Deduct from source
            $pdo->prepare("UPDATE company_accounts SET balance = balance - ? WHERE account_id = ?")->execute([$amount, $fromId]);
            
            // Add to destination
            $pdo->prepare("UPDATE company_accounts SET balance = balance + ? WHERE account_id = ?")->execute([$amount, $toId]);

            // Record transfer
            $pdo->prepare("INSERT INTO account_transfers (from_account_id, to_account_id, amount, notes) VALUES (?, ?, ?, ?)")
                ->execute([$fromId, $toId, $amount, $notes]);

            $pdo->commit();
            admin_set_flash('success', 'Transfer completed successfully.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            admin_set_flash('error', 'Transfer failed: ' . $e->getMessage());
        }
    }
    header('Location: /biyo-system/admin/account_transfer');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(fa.account_name LIKE ? OR ta.account_name LIKE ? OR at.notes LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM account_transfers at 
    JOIN company_accounts fa ON at.from_account_id = fa.account_id
    JOIN company_accounts ta ON at.to_account_id = ta.account_id 
    $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$rowsStmt = $pdo->prepare("
    SELECT at.*, fa.account_name as from_name, ta.account_name as to_name 
    FROM account_transfers at 
    JOIN company_accounts fa ON at.from_account_id = fa.account_id
    JOIN company_accounts ta ON at.to_account_id = ta.account_id 
    $sqlWhere 
    ORDER BY at.transfer_id DESC 
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

// Fetch accounts for the dropdown
$accountsStmt = $pdo->query("SELECT account_id, account_name, balance FROM company_accounts WHERE status = 'Active' ORDER BY account_name ASC");
$accounts = $accountsStmt->fetchAll();
$accountOptions = [];
foreach ($accounts as $acc) {
    $accountOptions[$acc['account_id']] = $acc['account_name'] . " ($" . number_format($acc['balance'], 2) . ")";
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-redo', 'value' => count($rows), 'label' => 'Total Transfers', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-coins', 'value' => '$' . number_format(array_sum(array_column($rows, 'amount')), 2), 'label' => 'Total Value', 'color' => 'c4'],
]);
?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="transferModal">New Transfer</button>
</div>

<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_input('search', 'Search', 'text', $search, 'Search transfers...', false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<div id="transferModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head">
            <h3>New Account Transfer</h3>
            <button class="modal-close-btn" type="button" data-close-modal>x</button>
        </div>
        <form class="ui-form" method="POST">
            <?php echo ui_select('from_account_id', 'From Account', $accountOptions, ''); ?>
            <?php echo ui_select('to_account_id', 'To Account', $accountOptions, ''); ?>
            <?php echo ui_input('amount', 'Amount ($)', 'text', '0', 'e.g. 10.50', true, 'js-money-positive', ['inputmode' => 'decimal']); ?>
            <div class="ui-field transfer-notes-field">
                <label class="ui-label">Notes</label>
                <textarea name="notes" class="ui-input" rows="1" placeholder="Reason for transfer..."></textarea>
            </div>
            <div class="ui-full"><?php echo ui_button('Transfer Money', 'save_transfer'); ?></div>
        </form>
    </div>
</div>

<section class="card transfer-history-card">
    <h3>Transfer History</h3>
    <table class="ui-table transfer-history-table">
        <thead>
            <tr>
                <th class="transfer-col-id">ID</th>
                <th class="transfer-col-account">From Account</th>
                <th class="transfer-col-account">To Account</th>
                <th class="transfer-col-amount">Amount</th>
                <th class="transfer-col-date">Date</th>
                <th class="transfer-col-notes">Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td data-label="ID"><?php echo (int)$r['transfer_id']; ?></td>
                <td data-label="From Account" style="font-weight: 500; color: #ef4444;">- <?php echo htmlspecialchars($r['from_name']); ?></td>
                <td data-label="To Account" style="font-weight: 500; color: #10b981;">+ <?php echo htmlspecialchars($r['to_name']); ?></td>
                <td data-label="Amount" style="font-weight: 600;">$<?php echo number_format($r['amount'], 2); ?></td>
                <td data-label="Date" class="muted"><?php echo date('Y-m-d H:i', strtotime($r['created_at'])); ?></td>
                <td data-label="Notes" title="<?php echo htmlspecialchars($r['notes']); ?>"><?php echo htmlspecialchars(substr($r['notes'], 0, 20)) . (strlen($r['notes']) > 20 ? '...' : ''); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
            <tr><td colspan="6" style="text-align:center; padding: 30px;">No transfers found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>

<?php
$content = ob_get_clean();
$pageTitle = 'Account Transfer';
$activePage = 'account_transfer';
require __DIR__ . '/../includes/admin_layout.php';
?>
