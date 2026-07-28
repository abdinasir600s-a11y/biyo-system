<?php
require_once __DIR__ . '/../includes/admin_bootstrap.php';
$districts = $pdo->query("SELECT * FROM districts ORDER BY district_name ASC")->fetchAll();
$districtsByRegion = [];
foreach ($districts as $d) {
    $districtsByRegion[(string)$d['region_id']][] = [
        'district_id' => $d['district_id'],
        'district_name' => $d['district_name']
    ];
}
header('Content-Type: application/json');
echo json_encode($districtsByRegion, JSON_PRETTY_PRINT);
