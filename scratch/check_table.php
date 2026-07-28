<?php
require_once dirname(__DIR__) . '/includes/admin_bootstrap.php';
$stmt = $pdo->query("DESCRIBE order_payment_requests");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
