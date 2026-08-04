<?php
/**
 * Sahal Water Delivery - Database connection
 *
 * Create the database from the hosting control panel, then import
 * database/migration_001_clean.sql before opening the application.
 *
 * Production credentials can be supplied through DB_HOST, DB_USER, DB_PASS,
 * and DB_NAME environment variables. The fallback values support local XAMPP.
 */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_NAME', getenv('DB_NAME') ?: 'biyo_tanker_system');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';charset=utf8mb4',
        DB_USER,
        DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');
} catch (PDOException $e) {
    die('Database Connection Error: ' . $e->getMessage());
}

function getDB(): PDO {
    global $pdo;
    return $pdo;
}
