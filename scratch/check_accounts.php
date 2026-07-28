<?php
require_once __DIR__ . '/../includes/admin_bootstrap.php';
$stmt = $pdo->query("DESCRIBE company_accounts");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($rows, JSON_PRETTY_PRINT);
