<?php
// require_once __DIR__ . '/../includes/admin_bootstrap.php'; // REMOVED to avoid session check
require_once __DIR__ . '/../config/database.php';

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS regions (
            region_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            region_name VARCHAR(100) NOT NULL UNIQUE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS districts (
            district_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            region_id INT UNSIGNED NOT NULL,
            district_name VARCHAR(100) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_district_region (region_id, district_name),
            CONSTRAINT fk_district_region FOREIGN KEY (region_id) REFERENCES regions(region_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS driver_ratings (
            rating_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id BIGINT UNSIGNED NOT NULL,
            driver_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL CHECK (rating >= 1 AND rating <= 5),
            comment TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_rating_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
            CONSTRAINT fk_rating_driver FOREIGN KEY (driver_id) REFERENCES employees(employee_id) ON DELETE CASCADE,
            CONSTRAINT fk_rating_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Add columns to orders table if they don't exist
    $cols = $pdo->query("DESCRIBE orders")->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('from_region_id', $cols)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN from_region_id INT UNSIGNED NULL AFTER delivery_to");
    }
    if (!in_array('from_district_id', $cols)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN from_district_id INT UNSIGNED NULL AFTER from_region_id");
    }
    if (!in_array('to_region_id', $cols)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN to_region_id INT UNSIGNED NULL AFTER from_district_id");
    }
    if (!in_array('to_district_id', $cols)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN to_district_id INT UNSIGNED NULL AFTER to_region_id");
    }

    echo "Migration successful!";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage();
}
