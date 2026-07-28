<?php
require_once __DIR__ . '/includes/admin_bootstrap.php';
$stmt = $pdo->query("DESCRIBE payments");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($rows, JSON_PRETTY_PRINT);
echo "\n--- Payment Methods ---\n";
$stmt = $pdo->query("SELECT * FROM payment_methods");
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_PRETTY_PRINT);
echo "\n--- Company Accounts ---\n";
$stmt = $pdo->query("SELECT * FROM company_accounts");
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_PRETTY_PRINT);
