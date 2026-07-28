<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Management (admin/customers.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa macaamiisha nidaamka (Customer CRUD).
 * Customer kasta wuxuu leeyahay labo record:
 * 1. users table: username, email, password (authentication)
 * 2. customers table: customer_code, full_name, phone, address, landmark
 * 
 * SHAQADA:
 * 1. UPDATE: Customer + User update (transaction)
 * 2. DELETE: User tirtiritaan (CASCADE → customer auto-delete)
 * 3. CREATE: User abuuritaan + Customer abuuritaan (transaction)
 * 4. Search/Filter: Code, name, phone, status
 * 5. View/Edit Details: Customer + User data
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

function next_customer_code(PDO $pdo): string {
    $stmt = $pdo->query("SELECT customer_code FROM customers WHERE customer_code LIKE 'CUS-%' ORDER BY customer_id DESC LIMIT 100");
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $max = 0;
    foreach ($rows as $code) {
        if (preg_match('/^CUS-(\d{1,10})$/', (string)$code, $m)) {
            $n = (int)$m[1];
            if ($n > $max) {
                $max = $n;
            }
        }
    }
    return 'CUS-' . str_pad((string)($max + 1), 5, '0', STR_PAD_LEFT);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_customer']) && ctype_digit($_POST['customer_id'] ?? '')) {
    try {
        $pdo->beginTransaction();
        $customerId = (int)$_POST['customer_id'];
        $s = $pdo->prepare("SELECT user_id FROM customers WHERE customer_id=?");
        $s->execute([$customerId]);
        $userId = (int)$s->fetchColumn();
        $u = $pdo->prepare("UPDATE users SET username=?, email=?, phone=? WHERE user_id=?");
        $u->execute([$_POST['username'], $_POST['email'], $_POST['phone'], $userId]);
        if (!empty($_POST['password'])) {
            $p = $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=?");
            $p->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), $userId]);
        }
        $status = $_POST['status'] ?? 'Active';
        $c = $pdo->prepare("UPDATE customers SET full_name=?, phone=?, address=?, landmark=?, status=? WHERE customer_id=?");
        $c->execute([$_POST['full_name'], $_POST['phone'], $_POST['address'] ?: null, $_POST['landmark'] ?: null, $status, $customerId]);
        $us = $pdo->prepare("UPDATE users SET status=? WHERE user_id=?");
        $us->execute([$status, $userId]);
        $pdo->commit();
        admin_set_flash('success', 'Customer updated.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Update failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/customers');
    exit();
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM customers WHERE customer_id = ?");
        $stmt->execute([(int)$_GET['delete']]);
        $userId = $stmt->fetchColumn();
        if ($userId) {
            $pdo->beginTransaction();
            $cust = $pdo->prepare("UPDATE customers SET status='Inactive' WHERE customer_id = ?");
            $cust->execute([(int)$_GET['delete']]);
            $usr = $pdo->prepare("UPDATE users SET status='Inactive' WHERE user_id = ?");
            $usr->execute([(int)$userId]);
            $pdo->commit();
            admin_set_flash('success', 'Customer marked inactive.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Deactivate failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/customers');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_customer'])) {
    try {
        $pdo->beginTransaction();
        $roleId = (int)$pdo->query("SELECT role_id FROM roles WHERE role_name='Customer' LIMIT 1")->fetchColumn();
        $stmt = $pdo->prepare("INSERT INTO users (username,email,phone,password_hash,role_id,status) VALUES (?,?,?,?,?,'Active')");
        $stmt->execute([$_POST['username'], $_POST['email'], $_POST['phone'] ?: null, password_hash($_POST['password'], PASSWORD_DEFAULT), $roleId]);
        $userId = (int)$pdo->lastInsertId();
        $customerCode = next_customer_code($pdo);
        $c = $pdo->prepare("INSERT INTO customers (user_id,customer_code,full_name,phone,address,landmark,status) VALUES (?,?,?,?,?,?,'Active')");
        $c->execute([$userId, $customerCode, $_POST['full_name'], $_POST['phone'], $_POST['address'] ?: null, $_POST['landmark'] ?: null]);
        $pdo->commit();
        admin_set_flash('success', 'Customer created with code: ' . $customerCode);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        admin_set_flash('error', 'Create failed: ' . $e->getMessage());
    }
    header('Location: /biyo-system/admin/customers');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = [];
$params = [];
if ($search !== '') {
    $where[] = "(customer_code LIKE ? OR full_name LIKE ? OR phone LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $where[] = "status = ?";
    $params[] = $statusFilter;
}
$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM customers $sqlWhere");
$countStmt->execute($params);
$pagination = ui_paginate((int)$countStmt->fetchColumn(), 20);
$listStmt = $pdo->prepare("SELECT customer_id, customer_code, full_name, phone, status FROM customers $sqlWhere ORDER BY customer_id DESC LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}");
$listStmt->execute($params);
$rows = $listStmt->fetchAll();

$customerCount = (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
$activeCustomerCount = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE status='Active'")->fetchColumn();
$inactiveCustomerCount = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE status='Inactive'")->fetchColumn();
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

$viewCustomer = null;
if (isset($_GET['view']) && ctype_digit($_GET['view'])) {
    $s = $pdo->prepare("SELECT c.*, u.username, u.email FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=?");
    $s->execute([(int)$_GET['view']]);
    $viewCustomer = $s->fetch();
}
$editCustomer = null;
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $s = $pdo->prepare("SELECT c.*, u.username, u.email FROM customers c JOIN users u ON u.user_id=c.user_id WHERE c.customer_id=?");
    $s->execute([(int)$_GET['edit']]);
    $editCustomer = $s->fetch();
}

ob_start();
echo ui_summary_cards([
    ['icon' => 'fi fi-rr-user', 'value' => $customerCount, 'label' => 'Total Customers', 'color' => 'c1'],
    ['icon' => 'fi fi-rr-badge-check', 'value' => $activeCustomerCount, 'label' => 'Active Customers', 'color' => 'c2'],
    ['icon' => 'fi fi-rr-cross-circle', 'value' => $inactiveCustomerCount, 'label' => 'Inactive Customers', 'color' => 'c3'],
    ['icon' => 'fi fi-rr-users', 'value' => $userCount, 'label' => 'All Users', 'color' => 'c4'],
]);
?>
<div class="page-actions">
    <button class="toggle-form-btn" type="button" data-open-modal="customerModal">New Customer</button>
</div>
<section class="card">
<form class="ui-form" method="GET">
<?php echo ui_input('search', 'Search', 'text', $search, 'name/code/phone', false); ?>
<?php echo ui_select('status', 'Status', ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'], $statusFilter, false); ?>
<div class="ui-full"><?php echo ui_button('Apply Filters', 'apply_filters'); ?></div>
</form>
</section>
<?php if ($viewCustomer): ?>
<section class="card"><h3>Customer Details</h3><table><tbody>
<tr><th>Code</th><td><?php echo htmlspecialchars($viewCustomer['customer_code']); ?></td><th>Name</th><td><?php echo htmlspecialchars($viewCustomer['full_name']); ?></td></tr>
<tr><th>Username</th><td><?php echo htmlspecialchars($viewCustomer['username']); ?></td><th>Email</th><td><?php echo htmlspecialchars($viewCustomer['email']); ?></td></tr>
<tr><th>Phone</th><td><?php echo htmlspecialchars($viewCustomer['phone']); ?></td><th>Status</th><td><?php echo htmlspecialchars($viewCustomer['status']); ?></td></tr>
</tbody></table></section>
<?php endif; ?>
<?php if ($editCustomer): ?>
<section class="card"><h3>Edit Customer</h3><form class="ui-form" method="POST">
<input type="hidden" name="customer_id" value="<?php echo (int)$editCustomer['customer_id']; ?>">
<?php echo ui_input('full_name', 'Full Name', 'text', $editCustomer['full_name']); ?>
<?php echo ui_input('username', 'Username', 'text', $editCustomer['username']); ?>
<?php echo ui_input('email', 'Email', 'email', $editCustomer['email']); ?>
<?php echo ui_input('phone', 'Phone', 'text', $editCustomer['phone']); ?>
<?php echo ui_input('password', 'New Password (optional)', 'password', '', '', false); ?>
<?php echo ui_input('address', 'Address', 'text', $editCustomer['address'] ?? '', 'optional', false); ?>
<?php echo ui_input('landmark', 'Landmark', 'text', $editCustomer['landmark'] ?? '', 'optional', false); ?>
<?php echo ui_select('status', 'Status', ['Active' => 'Active', 'Inactive' => 'Inactive'], $editCustomer['status'] ?? 'Active'); ?>
<div class="ui-full"><?php echo ui_button('Update Customer', 'update_customer'); ?></div>
</form></section>
<?php endif; ?>

<div id="customerModal" class="modal-backdrop">
    <div class="modal-card">
        <div class="modal-head"><h3>New Customer</h3><button class="modal-close-btn" type="button" data-close-modal>x</button></div>
        <form class="ui-form" method="POST">
            <?php echo ui_input('full_name', 'Full Name'); ?>
            <?php echo ui_input('username', 'Username'); ?>
            <?php echo ui_input('email', 'Email', 'email'); ?>
            <?php echo ui_input('phone', 'Phone'); ?>
            <?php echo ui_input('password', 'Password', 'password'); ?>
            <?php echo ui_input('address', 'Address', 'text', '', 'optional', false); ?>
            <?php echo ui_input('landmark', 'Landmark', 'text', '', 'optional', false); ?>
            <div class="ui-full"><?php echo ui_button('Save Customer', 'create_customer'); ?></div>
        </form>
    </div>
</div>

<section class="card">
    <h3>Customers</h3>
    <table>
        <thead><tr><th>Code</th><th>Name</th><th>Phone</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?php echo htmlspecialchars($r['customer_code']); ?></td>
                <td><?php echo htmlspecialchars($r['full_name']); ?></td>
                <td><?php echo htmlspecialchars($r['phone']); ?></td>
                <td><?php echo ui_status_badge((string)$r['status']); ?></td>
                <td>
                    <?php 
                    echo ui_action_icons(
                        '',
                        '/biyo-system/admin/customers?edit=' . (int)$r['customer_id'],
                        '/biyo-system/admin/customers?view=' . (int)$r['customer_id']
                    ); 
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="5">No customers found for selected filters.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php echo ui_pagination_links($pagination['page'], $pagination['total_pages']); ?>
</section>
<?php
$content = ob_get_clean();
$pageTitle = 'Customers';
$activePage = 'customers';
require __DIR__ . '/../includes/admin_layout.php';
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const numericInputs = document.querySelectorAll('input[name="phone"]');
    numericInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            const val = e.target.value;
            const cleaned = val.replace(/[^0-9]/g, ''); // Only digits
            if (val !== cleaned) {
                e.target.value = cleaned;
            }
        });
    });

    const nameInputs = document.querySelectorAll('input[name="full_name"]');
    nameInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            const val = e.target.value;
            const cleaned = val.replace(/[0-9]/g, ''); // Remove numbers
            if (val !== cleaned) {
                e.target.value = cleaned;
            }
        });
    });
});
</script>
