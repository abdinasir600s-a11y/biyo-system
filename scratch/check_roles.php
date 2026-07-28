<?php
require_once __DIR__ . '/../config/database.php';
$roles = $pdo->query("SELECT * FROM roles")->fetchAll(PDO::FETCH_ASSOC);
print_r($roles);
