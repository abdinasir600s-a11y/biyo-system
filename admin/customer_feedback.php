<?php
require_once __DIR__ . '/../includes/admin_bootstrap.php';

$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = ["o.customer_delivery_confirmation IN ('Confirmed', 'Not Received')"];
$params = [];
if ($statusFilter !== '') {
    $where[] = 'o.customer_delivery_confirmation = ?';
    $params[] = $statusFilter;
}
$sqlWhere = 'WHERE ' . implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 15);

$feedbackStmt = $pdo->prepare("
    SELECT o.order_id, o.order_no, o.customer_delivery_confirmation, o.customer_delivery_confirmed_at,
           o.customer_delivery_notes, o.order_status,
           c.full_name AS customer_name, c.phone AS customer_phone,
           e.full_name AS driver_name,
           v.plate_no
    FROM orders o
    JOIN customers c ON c.customer_id = o.customer_id
    LEFT JOIN employees e ON e.employee_id = o.assigned_driver_employee_id
    LEFT JOIN vehicles v ON v.vehicle_id = o.vehicle_id
    $sqlWhere
    ORDER BY o.customer_delivery_confirmed_at DESC, o.order_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$feedbackStmt->execute($params);
$feedbackRows = $feedbackStmt->fetchAll();

$confirmedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE customer_delivery_confirmation = 'Confirmed'")->fetchColumn();
$notReceivedCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE customer_delivery_confirmation = 'Not Received'")->fetchColumn();
$totalFeedback = $confirmedCount + $notReceivedCount;

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-comment-alt', 'value' => $totalFeedback, 'label' => 'Total Feedback', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-check-circle', 'value' => $confirmedCount, 'label' => 'Delivered Confirmed', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $notReceivedCount, 'label' => 'Not Received', 'color' => 'c4'],
]);
?>

<section class="card customer-feedback-filter-card">
    <form class="ui-form" method="GET">
        <?php echo ui_select('status', 'Feedback Status', ['' => 'All', 'Confirmed' => 'Waa lay keenay', 'Not Received' => 'Layma keenin'], $statusFilter, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filter', 'submit'); ?></div>
    </form>
</section>

<section class="card customer-feedback-list-card">
    <h3>Customer Delivery Feedback</h3>
    <?php if (!$feedbackRows): ?>
        <div class="empty-reviews">
            <i class="fi fi-rr-comment-alt" style="font-size: 2.5rem; color: var(--muted); display: block; margin-bottom: 0.75rem;"></i>
            <p style="color: var(--muted); font-size: 0.95rem;">No delivery feedback yet.</p>
        </div>
    <?php else: ?>
        <div class="reviews-list">
            <?php foreach ($feedbackRows as $row): ?>
                <?php
                $isConfirmed = $row['customer_delivery_confirmation'] === 'Confirmed';
                $customerName = trim((string)($row['customer_name'] ?? 'Customer'));
                $initial = strtoupper(mb_substr($customerName !== '' ? $customerName : 'C', 0, 1));
                ?>
                <div class="review-item customer-feedback-review">
                    <div class="review-user-row customer-feedback-user-row">
                        <div class="review-avatar"><?php echo htmlspecialchars($initial); ?></div>
                        <span class="review-name"><?php echo htmlspecialchars($customerName !== '' ? $customerName : 'Customer'); ?></span>
                        <div class="review-order-badge"><?php echo htmlspecialchars((string)$row['order_no']); ?></div>
                    </div>
                    <div class="review-stars-date-row customer-feedback-status-row">
                        <span class="status-badge <?php echo $isConfirmed ? 'success' : 'danger'; ?>">
                            <?php echo $isConfirmed ? 'Waa lay keenay' : 'Layma keenin'; ?>
                        </span>
                        <span class="review-date"><?php echo htmlspecialchars(date('F j, Y', strtotime((string)$row['customer_delivery_confirmed_at']))); ?></span>
                    </div>
                    <p class="review-comment">
                        <?php echo nl2br(htmlspecialchars((string)($row['customer_delivery_notes'] ?: 'No note provided.'))); ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
    <?php endif; ?>
</section>
<style>
.reviews-list {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    padding-top: 0.5rem;
}
.customer-feedback-filter-card {
    margin-bottom: 1.5rem;
}
.customer-feedback-list-card {
    padding-top: 1.25rem;
}
.customer-feedback-list-card h3 {
    margin-bottom: 1.25rem;
}
.review-item {
    padding-bottom: 1.5rem;
    border-bottom: 1px solid var(--line);
}
.review-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}
.review-user-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 0.5rem;
}
.customer-feedback-user-row {
    display: grid !important;
    grid-template-columns: 32px minmax(0, max-content) minmax(96px, 1fr);
    align-items: center;
    column-gap: 12px;
}
.review-avatar {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #0097a7;
    color: #fff;
    font-weight: 600;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    text-transform: uppercase;
}
.review-name {
    font-weight: 500;
    font-size: 0.95rem;
    color: var(--text);
}
.review-order-badge {
    margin-left: auto;
    justify-self: end;
    font-size: 0.72rem;
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--panel);
    border: 1px solid var(--line);
    color: var(--muted);
    font-weight: 500;
}
.review-stars-date-row {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 0.6rem;
    margin-left: 44px;
}
.customer-feedback-status-row .status-badge {
    min-width: 0;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 0.78rem;
}
.review-date {
    font-size: 0.78rem;
    color: var(--muted);
}
.review-comment {
    margin: 0 0 0 44px;
    font-size: 0.9rem;
    line-height: 1.6;
    color: var(--text);
}
@media (max-width: 600px) {
    .customer-feedback-user-row {
        grid-template-columns: 32px minmax(0, 1fr);
    }
    .customer-feedback-user-row .review-order-badge {
        grid-column: 2;
        justify-self: start;
        margin-left: 0;
        margin-top: 2px;
    }
}
</style>
<?php
$content = ob_get_clean();
$pageTitle = 'Customer Feedback';
$activePage = 'customer_feedback';
require __DIR__ . '/../includes/admin_layout.php';
?>
