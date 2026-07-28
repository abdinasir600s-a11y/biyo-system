<?php
require_once __DIR__ . '/includes/admin_bootstrap.php';
$stmt = $pdo->query("SELECT v.vehicle_id, v.plate_no, v.status, tt.capacity_fuusto 
                     FROM vehicles v 
                     JOIN tanker_types tt ON v.tanker_type_id = tt.tanker_type_id");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($rows, JSON_PRETTY_PRINT);
