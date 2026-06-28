<?php
require_once __DIR__ . '/config.php';

try {
    $db = db_connect();
    
    echo "Running database migrations...\n";
    
    // Add first_received_date column if it doesn't exist
    $firstReceivedCheck = $db->query("SHOW COLUMNS FROM products LIKE 'first_received_date'")->fetch();
    if (!$firstReceivedCheck) {
        echo "Adding first_received_date column...\n";
        $db->exec("ALTER TABLE products ADD COLUMN first_received_date DATE NULL AFTER discontinued_at");
        echo "✓ first_received_date column added\n";
    } else {
        echo "✓ first_received_date column already exists\n";
    }
    
    // Add category column if it doesn't exist
    $categoryCheck = $db->query("SHOW COLUMNS FROM products LIKE 'category'")->fetch();
    if (!$categoryCheck) {
        echo "Adding category column...\n";
        $db->exec("ALTER TABLE products ADD COLUMN category VARCHAR(64) NULL AFTER first_received_date");
        echo "✓ category column added\n";
    } else {
        echo "✓ category column already exists\n";
    }
    
    echo "\n✓ All database migrations completed successfully!\n";
    echo "You can now use the stock rotation features.\n";
    
} catch (Exception $e) {
    echo "✗ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>
