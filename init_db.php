<?php
require_once __DIR__ . '/config.php';

try {
    ensure_database();
    $db = db_connect();

    $db->exec("CREATE TABLE IF NOT EXISTS products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sku VARCHAR(64) UNIQUE NOT NULL,
        barcode_value VARCHAR(128) UNIQUE NOT NULL,
        name VARCHAR(128) NOT NULL,
        description TEXT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        stock INT NOT NULL DEFAULT 0,
        reorder_level INT NOT NULL DEFAULT 5,
        is_discontinued BOOLEAN NOT NULL DEFAULT 0,
        discontinued_at TIMESTAMP NULL,
        first_received_date DATE NULL,
        category VARCHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $firstReceivedCheck = $db->query("SHOW COLUMNS FROM products LIKE 'first_received_date'")->fetch();
    if (!$firstReceivedCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN first_received_date DATE NULL AFTER discontinued_at");
        $db->exec("ALTER TABLE products ADD COLUMN category VARCHAR(64) NULL AFTER first_received_date");
    }

    $columnCheck = $db->query("SHOW COLUMNS FROM products LIKE 'barcode_value'")->fetch();
    if (!$columnCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN barcode_value VARCHAR(128) UNIQUE NULL AFTER sku");
        $db->exec("UPDATE products SET barcode_value = sku WHERE barcode_value IS NULL OR barcode_value = ''");
        $db->exec("ALTER TABLE products MODIFY COLUMN barcode_value VARCHAR(128) UNIQUE NOT NULL");
    }

    $discontinuedCheck = $db->query("SHOW COLUMNS FROM products LIKE 'is_discontinued'")->fetch();
    if (!$discontinuedCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN is_discontinued BOOLEAN NOT NULL DEFAULT 0 AFTER reorder_level");
        $db->exec("ALTER TABLE products ADD COLUMN discontinued_at TIMESTAMP NULL AFTER is_discontinued");
    }

    $db->exec("CREATE TABLE IF NOT EXISTS sales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        quantity INT NOT NULL,
        sale_price DECIMAL(10,2) NOT NULL,
        total_amount DECIMAL(10,2) NOT NULL,
        sold_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS stock_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        change_amount INT NOT NULL,
        movement_type ENUM('sale','adjustment','restock') NOT NULL,
        note VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS search_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        search_term VARCHAR(128) NOT NULL,
        matched_product_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (matched_product_id) REFERENCES products(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS ledger_entries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        entry_type ENUM('revenue','expense','adjustment') NOT NULL,
        category VARCHAR(64) NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        note VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $sampleCheck = $db->query("SELECT COUNT(*) FROM products")->fetchColumn();
    if ($sampleCheck == 0) {
        $products = [
            ['TRF-001', 'Wireless Mouse', 'Ergonomic wireless mouse with fast scrolling.', 19.99, 45, 10],
            ['TRF-002', 'Keyboard', 'Compact mechanical keyboard suitable for sales counters.', 39.99, 18, 8],
            ['TRF-003', 'USB-C Cable', 'Durable 1-meter cable for modern devices.', 7.49, 120, 15],
            ['TRF-004', 'Bluetooth Speaker', 'Portable speaker with 12-hour battery life.', 49.99, 9, 6],
            ['TRF-005', 'Receipt Paper Roll', 'Thermal receipt paper for POS printers.', 4.50, 60, 20],
        ];
        $stmt = $db->prepare('INSERT INTO products (sku, barcode_value, name, description, price, stock, reorder_level) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($products as $row) {
            $stmt->execute([$row[0], $row[0], $row[1], $row[2], $row[3], $row[4], $row[5]]);
        }
    }

    header('Location: index.php');
    exit;
} catch (Exception $e) {
    echo '<h2>Initialization failed</h2>';
    echo '<pre>' . sanitize($e->getMessage()) . '</pre>';
}
