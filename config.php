<?php
// Central database configuration and helper functions.
$dbHost = '127.0.0.1';
$dbName = 'trifter_inventory';
$dbUser = 'root';
$dbPass = '';

function db_connect() {
    global $dbHost, $dbName, $dbUser, $dbPass;
    $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    return new PDO($dsn, $dbUser, $dbPass, $options);
}

function ensure_database() {
    global $dbHost, $dbName, $dbUser, $dbPass;
    $dsn = "mysql:host=$dbHost;charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}

function json_response($payload) {
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

function get_stock_status($stock, $reorder_level) {
    if ($stock <= 0) {
        return 'out-of-stock';
    }
    if ($stock <= $reorder_level) {
        return 'low-stock';
    }
    return 'normal';
}

function sanitize($value) {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
