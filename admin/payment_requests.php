<?php
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_require_admin();

if (isset($_GET['cancel']) && ctype_digit($_GET['cancel'])) {
    try {
        $stmt = $pdo->prepare("UPDATE order_payment_requests SET status='Cancelled', resolved_at=NOW(), resolved_note='Cancelled by admin.' WHERE request_id=? AND status='Pending'");
        $stmt->execute([(int)$_GET['cancel']]);
        admin_log_audit($pdo, 'cancel_payment_request', 'PaymentRequest', (int)$_GET['cancel']);
        admin_set_flash('success', 'Payment request cancelled.');
    } catch (Throwable $e) {
        admin_set_flash('error', 'Cancel failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/payment_requests');
    exit();
}

$status = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($status !== '') { $where[] = 'opr.status = ?'; $params[] = $status; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM order_payment_requests opr $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);

$stmt = $pdo->prepare("
    SELECT opr.*, o.order_no, c.full_name customer_name
    FROM order_payment_requests opr
    JOIN orders o ON o.order_id = opr.order_id
    JOIN customers c ON c.customer_id = opr.customer_id
    $sqlWhere
    ORDER BY opr.request_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$stmt->execute($params);
$requests = $stmt->fetchAll();

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-hourglass-end', 'value' => (int)$pdo->query("SELECT COUNT(*) FROM order_payment_requests WHERE status='Pending'")->fetchColumn(), 'label' => 'Pending', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => (int)$pdo->query("SELECT COUNT(*) FROM order_payment_requests WHERE status='Paid'")->fetchColumn(), 'label' => 'Paid', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => (int)$pdo->query("SELECT COUNT(*) FROM order_payment_requests WHERE status='Cancelled'")->fetchColumn(), 'label' => 'Cancelled', 'color' => 'c4'],
    ['icon' => 'fi fi-rr-money-bill-wave', 'value' => number_format((float)$pdo->query("SELECT COALESCE(SUM(requested_amount),0) FROM order_payment_requests WHERE status='Pending'")->fetchColumn(), 2), 'label' => 'Pending Amount', 'color' => 'c1'],
]);
?>
<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_select('status', 'Status', ['' => 'All', 'Pending' => 'Pending', 'Paid' => 'Paid', 'Cancelled' => 'Cancelled'], $status, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>
<section class="card">
    <h3>Customer Payment Requests</h3>
    <table>
        <thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Status</th><th>Requested</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($requests as $r): ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$r['order_no']); ?></td>
                <td><?php echo htmlspecialchars((string)$r['customer_name']); ?></td>
                <td><?php echo htmlspecialchars(number_format((float)$r['requested_amount'], 2)); ?></td>
                <td><?php echo ui_status_badge((string)$r['status']); ?></td>
                <td><?php echo htmlspecialchars((string)$r['requested_at']); ?></td>
                <td>
                    <a class="action-btn view" href="/biyo-system/admin/order_detail?order_id=<?php echo (int)$r['order_id']; ?>" title="Open Order"><i class="fi fi-rr-eye"></i></a>
                    <?php if ($r['status'] === 'Pending'): ?>
                        <a class="action-btn delete" href="/biyo-system/admin/payment_requests?cancel=<?php echo (int)$r['request_id']; ?>" title="Cancel"><i class="fi fi-rr-cross-circle"></i></a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$requests): ?><tr><td colspan="6">No payment requests found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Payment Requests';
$activePage = 'payment_requests';
require __DIR__ . '/../includes/admin_layout.php';
?>
