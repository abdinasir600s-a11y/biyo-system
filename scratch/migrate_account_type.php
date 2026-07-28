<?php
require_once __DIR__ . '/../config/database.php';
try {
    $pdo->exec("ALTER TABLE company_accounts MODIFY COLUMN account_type VARCHAR(100)");
    echo "Migration successful: company_accounts.account_type is now VARCHAR(100)\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
