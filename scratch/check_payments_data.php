<?php
require_once __DIR__ . '/../config/database.php';
echo "--- payments ---\n";
$stmt = $pdo->query("DESCRIBE payments");
print_r($stmt->fetchAll());
echo "\n--- problematic rows ---\n";
$stmt = $pdo->query("SELECT * FROM payments WHERE reference_type = '' OR reference_type IS NULL OR amount = 0");
print_r($stmt->fetchAll());
