<?php
require_once __DIR__ . '/../includes/customer_bootstrap.php';

header('Content-Type: application/json');

$customer = customer_profile($pdo);
if (!$customer) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit();
}

$stmt = $pdo->prepare("UPDATE customer_notifications SET is_read = 1 WHERE customer_id = ?");
$stmt->execute([(int)$customer['customer_id']]);

echo json_encode(['ok' => true]);
?>
