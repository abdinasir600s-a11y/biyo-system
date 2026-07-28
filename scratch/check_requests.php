<?php
require_once dirname(__DIR__) . '/includes/admin_bootstrap.php';
$stmt = $pdo->query("SELECT * FROM order_payment_requests WHERE status = 'Pending'");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
