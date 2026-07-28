<?php
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_require_admin();

$search = trim((string)($_GET['search'] ?? ''));
$where = ["role_row.role_name = 'Driver'"];
$params = [];
if ($search !== '') {
    $where[] = "(e.full_name LIKE ? OR e.employee_code LIKE ? OR CAST(e.employee_id AS CHAR) LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)";
    for ($i = 0; $i < 5; $i++) {
        $params[] = '%' . $search . '%';
    }
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT e.employee_id, e.employee_code, e.full_name, u.phone,
           COALESCE(o.assigned_orders, 0) AS assigned_orders,
           COALESCE(o.completed_orders, 0) AS completed_orders,
           COALESCE(cancellations.cancelled_orders, 0) AS cancelled_orders,
           COALESCE(o.driver_earnings, 0) AS driver_earnings,
           COALESCE(ratings.avg_rating, 0) AS avg_rating,
           COALESCE(ratings.review_count, 0) AS review_count,
           COALESCE(expenses.expense_paid, 0) AS expense_paid
    FROM employees e
    JOIN users u ON u.user_id = e.user_id
    JOIN roles role_row ON role_row.role_id = u.role_id
    LEFT JOIN (
        SELECT o.assigned_driver_employee_id AS employee_id,
               SUM(CASE WHEN o.order_status IN ('Assigned', 'Accepted', 'On Delivery') THEN 1 ELSE 0 END) AS assigned_orders,
               SUM(CASE WHEN o.order_status IN ('Delivered', 'Completed') THEN 1 ELSE 0 END) AS completed_orders,
               SUM(CASE WHEN o.order_status IN ('Delivered', 'Completed') AND emp.salary_type = 'Per Delivery' THEN o.driver_fee ELSE 0 END) AS driver_earnings
        FROM orders o
        JOIN employees emp ON emp.employee_id = o.assigned_driver_employee_id
        WHERE o.deleted_at IS NULL
          AND o.assigned_driver_employee_id IS NOT NULL
        GROUP BY o.assigned_driver_employee_id
    ) o ON o.employee_id = e.employee_id
    LEFT JOIN (
        SELECT cancelled_by.employee_id,
               COUNT(DISTINCT osl.order_id) AS cancelled_orders
        FROM order_status_logs osl
        JOIN employees cancelled_by ON cancelled_by.user_id = osl.updated_by_user_id
        JOIN users cancelled_user ON cancelled_user.user_id = cancelled_by.user_id
        JOIN roles cancelled_role ON cancelled_role.role_id = cancelled_user.role_id
        WHERE osl.status = 'Cancelled'
          AND cancelled_role.role_name = 'Driver'
        GROUP BY cancelled_by.employee_id
    ) cancellations ON cancellations.employee_id = e.employee_id
    LEFT JOIN (
        SELECT driver_id AS employee_id,
               AVG(rating) AS avg_rating,
               COUNT(*) AS review_count
        FROM driver_ratings
        GROUP BY driver_id
    ) ratings ON ratings.employee_id = e.employee_id
    LEFT JOIN (
        SELECT employee_id,
               SUM(paid_amount) AS expense_paid
        FROM driver_expenses
        GROUP BY employee_id
    ) expenses ON expenses.employee_id = e.employee_id
    {$whereSql}
    GROUP BY e.employee_id, e.employee_code, e.full_name, u.phone, o.assigned_orders, o.completed_orders, cancellations.cancelled_orders, o.driver_earnings, ratings.avg_rating, ratings.review_count, expenses.expense_paid
    ORDER BY completed_orders DESC, avg_rating DESC
");
$stmt->execute($params);
$drivers = $stmt->fetchAll();

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-users', 'value' => count($drivers), 'label' => 'Drivers', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => array_sum(array_map(fn($d) => (int)$d['completed_orders'], $drivers)), 'label' => 'Completed', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-money-bill-wave', 'value' => number_format(array_sum(array_map(fn($d) => (float)$d['driver_earnings'], $drivers)), 2), 'label' => 'Driver Earnings', 'color' => 'c5'],
    ['icon' => 'fi fi-rr-gas-pump', 'value' => number_format(array_sum(array_map(fn($d) => (float)$d['expense_paid'], $drivers)), 2), 'label' => 'Expense Paid', 'color' => 'c4'],
]);
?>
<section class="card driver-performance-filter-card">
    <form class="ui-form driver-performance-filter-form" method="GET">
        <?php echo ui_input('search', 'Search Driver', 'text', $search, 'name, code, ID, username, or phone', false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<section class="card driver-performance-table-card">
    <h3>Driver Performance</h3>
    <table>
        <thead><tr><th>Driver</th><th>Assigned</th><th>Completed</th><th>Cancelled</th><th>Rating</th><th>Reviews</th><th>Driver Earnings</th><th>Expenses Paid</th></tr></thead>
        <tbody>
        <?php foreach ($drivers as $d): ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$d['full_name']); ?></td>
                <td><?php echo (int)$d['assigned_orders']; ?></td>
                <td><?php echo (int)$d['completed_orders']; ?></td>
                <td><?php echo (int)$d['cancelled_orders']; ?></td>
                <td><?php echo number_format((float)$d['avg_rating'], 1); ?></td>
                <td><?php echo (int)$d['review_count']; ?></td>
                <td><?php echo number_format((float)$d['driver_earnings'], 2); ?></td>
                <td><?php echo number_format((float)$d['expense_paid'], 2); ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$drivers): ?><tr><td colspan="8">No drivers found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Driver Performance';
$activePage = 'driver_performance';
require __DIR__ . '/../includes/admin_layout.php';
?>

