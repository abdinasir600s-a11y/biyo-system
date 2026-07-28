<?php
require_once __DIR__ . '/../config/database.php';
try {
    $pdo->exec("ALTER TABLE payments MODIFY COLUMN reference_type VARCHAR(50)");
    echo "Migration successful: payments.reference_type is now VARCHAR(50)\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
