<?php
require_once __DIR__ . '/../config/database.php';
echo "--- company_accounts ---\n";
$stmt = $pdo->query("DESCRIBE company_accounts");
print_r($stmt->fetchAll());
echo "\n--- account_types ---\n";
$stmt = $pdo->query("DESCRIBE account_types");
print_r($stmt->fetchAll());
echo "\n--- existing accounts ---\n";
$stmt = $pdo->query("SELECT * FROM company_accounts");
print_r($stmt->fetchAll());
echo "\n--- existing types ---\n";
$stmt = $pdo->query("SELECT * FROM account_types");
print_r($stmt->fetchAll());
