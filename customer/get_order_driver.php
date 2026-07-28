<?php
require_once __DIR__ . '/../includes/customer_bootstrap.php';
header('Content-Type: application/json');

$orderId = (int)($_GET['order_id'] ?? 0);
$profile = customer_profile($pdo);
$customerId = $profile ? (int)$profile['customer_id'] : 0;

if ($orderId <= 0 || $customerId <= 0) {
    echo json_encode(['error' => 'Invalid order or customer session']);
    exit();
}

$stmt = $pdo->prepare("SELECT assigned_driver_employee_id as driver_id FROM orders WHERE order_id = ? AND customer_id = ? LIMIT 1");
$stmt->execute([$orderId, $customerId]);
$res = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode($res ?: ['error' => 'Order not found or no driver assigned']);
