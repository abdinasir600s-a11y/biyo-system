<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/admin_domain.php';

$orders = $pdo->query("SELECT order_id FROM orders ORDER BY order_id ASC")->fetchAll(PDO::FETCH_COLUMN);
$total = count($orders);
$width = max(2, strlen((string)$total));

$pdo->beginTransaction();
try {
    $tmpStmt = $pdo->prepare("UPDATE orders SET order_no = ? WHERE order_id = ?");
    foreach ($orders as $orderId) {
        $tmpStmt->execute(['ORD-TMP-' . (int)$orderId, (int)$orderId]);
    }

    $seq = 1;
    $updStmt = $pdo->prepare("UPDATE orders SET order_no = ? WHERE order_id = ?");
    foreach ($orders as $orderId) {
        $updStmt->execute([admin_format_order_no($seq, $width), (int)$orderId]);
        $seq++;
    }

    $pdo->commit();
    echo "Renumbered {$total} orders using width {$width}.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Failed: " . $e->getMessage() . "\n");
    exit(1);
}
