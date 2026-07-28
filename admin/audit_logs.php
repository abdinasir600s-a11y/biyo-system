<?php
require_once __DIR__ . '/../includes/admin_bootstrap.php';
admin_require_admin();

$action = trim((string)($_GET['action'] ?? ''));
$entity = trim((string)($_GET['entity'] ?? ''));
$where = [];
$params = [];
if ($action !== '') { $where[] = 'al.action = ?'; $params[] = $action; }
if ($entity !== '') { $where[] = 'al.entity_type = ?'; $params[] = $entity; }
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs al $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 25);

$stmt = $pdo->prepare("
    SELECT al.*, u.username, e.full_name employee_name
    FROM audit_logs al
    LEFT JOIN users u ON u.user_id = al.user_id
    LEFT JOIN employees e ON e.employee_id = al.employee_id
    $sqlWhere
    ORDER BY al.audit_id DESC
    LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actions = ['' => 'All Actions'];
foreach ($pdo->query("SELECT DISTINCT action FROM audit_logs ORDER BY action")->fetchAll() as $row) {
    $actions[$row['action']] = $row['action'];
}
$entities = ['' => 'All Records'];
foreach ($pdo->query("SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type")->fetchAll() as $row) {
    $entities[$row['entity_type']] = $row['entity_type'];
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-time-past', 'value' => (int)$pdo->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn(), 'label' => 'Audit Events', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-user', 'value' => (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM audit_logs")->fetchColumn(), 'label' => 'Users', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-edit', 'value' => (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE '%update%' OR action LIKE '%edit%'")->fetchColumn(), 'label' => 'Changes', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-trash', 'value' => (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE '%delete%'")->fetchColumn(), 'label' => 'Deletes', 'color' => 'c4'],
]);
?>
<section class="card">
    <form class="ui-form" method="GET">
        <?php echo ui_select('action', 'Action', $actions, $action, false); ?>
        <?php echo ui_select('entity', 'Record Type', $entities, $entity, false); ?>
        <div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
    </form>
</section>

<section class="card">
    <h3>Audit Logs</h3>
    <table>
        <thead><tr><th>Date</th><th>User</th><th>Action</th><th>Record</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$log['created_at']); ?></td>
                <td><?php echo htmlspecialchars((string)($log['employee_name'] ?: $log['username'] ?: '-')); ?></td>
                <td><?php echo htmlspecialchars((string)$log['action']); ?></td>
                <td><?php echo htmlspecialchars((string)$log['entity_type']); ?> #<?php echo htmlspecialchars((string)($log['entity_id'] ?? '-')); ?></td>
                <td><?php echo htmlspecialchars((string)($log['ip_address'] ?? '-')); ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="5">No audit logs found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Audit Logs';
$activePage = 'audit_logs';
require __DIR__ . '/../includes/admin_layout.php';
?>
