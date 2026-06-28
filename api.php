<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = $_GET['endpoint'] ?? '';

function get_request_body() {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    return $data;
}

function generate_barcode_value($sku) {
    $cleanSku = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($sku));
    if ($cleanSku === '') {
        $cleanSku = 'PRD';
    }
    return $cleanSku . '-' . substr(md5($sku . uniqid('', true)), 0, 2);
}

function sku_exists($db, $sku) {
    $stmt = $db->prepare('SELECT COUNT(*) FROM products WHERE sku = ?');
    $stmt->execute([$sku]);
    return $stmt->fetchColumn() > 0;
}

function generate_sku($db, $name = '') {
    $base = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($name));
    if ($base === '') {
        $base = 'PRD';
    }
    $base = substr($base, 0, 3);
    do {
        $sku = $base . '-' . strtoupper(substr(md5(uniqid((string) rand(), true)), 0, 2));
    } while (sku_exists($db, $sku));
    return $sku;
}

function ensure_barcode_column_exists($db) {
    $columnCheck = $db->query("SHOW COLUMNS FROM products LIKE 'barcode_value'")->fetch();
    if (!$columnCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN barcode_value VARCHAR(128) UNIQUE NULL AFTER sku");
        $db->exec("UPDATE products SET barcode_value = sku WHERE barcode_value IS NULL OR barcode_value = ''");
        $db->exec("ALTER TABLE products MODIFY COLUMN barcode_value VARCHAR(128) UNIQUE NOT NULL");
    }
}

function ensure_discontinued_column_exists($db) {
    $columnCheck = $db->query("SHOW COLUMNS FROM products LIKE 'is_discontinued'")->fetch();
    if (!$columnCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN is_discontinued BOOLEAN NOT NULL DEFAULT 0 AFTER reorder_level");
        $db->exec("ALTER TABLE products ADD COLUMN discontinued_at TIMESTAMP NULL AFTER is_discontinued");
    }
}

function ensure_rotation_columns_exist($db) {
    $firstReceivedCheck = $db->query("SHOW COLUMNS FROM products LIKE 'first_received_date'")->fetch();
    if (!$firstReceivedCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN first_received_date DATE NULL AFTER discontinued_at");
    }
    $categoryCheck = $db->query("SHOW COLUMNS FROM products LIKE 'category'")->fetch();
    if (!$categoryCheck) {
        $db->exec("ALTER TABLE products ADD COLUMN category VARCHAR(64) NULL AFTER first_received_date");
    }
}

function ensure_search_history_table_exists($db) {
    $tableCheck = $db->query("SHOW TABLES LIKE 'search_history'")->fetch();
    if (!$tableCheck) {
        $db->exec("CREATE TABLE IF NOT EXISTS search_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            search_term VARCHAR(128) NOT NULL,
            matched_product_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (matched_product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

function ensure_stock_movement_unit_cost_exists($db) {
    $columnCheck = $db->query("SHOW COLUMNS FROM stock_movements LIKE 'unit_cost'")->fetch();
    if (!$columnCheck) {
        $db->exec("ALTER TABLE stock_movements ADD COLUMN unit_cost DECIMAL(10,2) NULL AFTER change_amount");
    }
}

function ensure_ledger_table_exists($db) {
    $tableCheck = $db->query("SHOW TABLES LIKE 'ledger_entries'")->fetch();
    if (!$tableCheck) {
        $db->exec("CREATE TABLE IF NOT EXISTS ledger_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_type ENUM('revenue','expense','adjustment') NOT NULL,
            category VARCHAR(64) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            note VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

function predict_demand_drop($db, $productId, $daysOld) {
    // Predict if demand will drop based on historical sales velocity and age
    if ($daysOld <= 7) {
        return ['predicted_drop' => false, 'confidence' => 0, 'reason' => 'Item too new to predict demand drop'];
    }
    
    // Get sales velocity in first 7 days vs last 7 days
    $stmt = $db->prepare('
        SELECT 
            COALESCE(SUM(CASE WHEN sold_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN quantity ELSE 0 END), 0) as recent_sales,
            COALESCE(SUM(CASE WHEN sold_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND sold_at < DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN quantity ELSE 0 END), 0) as previous_sales
        FROM sales WHERE product_id = ?
    ');
    $stmt->execute([$productId]);
    $velocityData = $stmt->fetch();
    
    $recentVelocity = floatval($velocityData['recent_sales'] ?? 0) / 7;
    $previousVelocity = floatval($velocityData['previous_sales'] ?? 0) / 7;
    
    // If sales velocity has dropped significantly, predict demand drop
    if ($previousVelocity > 0) {
        $velocityDropRate = ($previousVelocity - $recentVelocity) / $previousVelocity;
        if ($velocityDropRate >= 0.3) {
            return ['predicted_drop' => true, 'confidence' => min(100, $velocityDropRate * 100), 'reason' => 'Sales velocity declining'];
        }
    }
    
    // If low recent sales at day 14+, predict demand drop
    if ($daysOld >= 14 && $recentVelocity < 0.5) {
        return ['predicted_drop' => true, 'confidence' => 75, 'reason' => 'Low velocity at age ' . $daysOld . ' days'];
    }
    
    return ['predicted_drop' => false, 'confidence' => 0, 'reason' => 'Healthy sales velocity'];
}

function get_stock_rotation_category($daysOld, $predictedDrop = false) {
    // Trigger automatic 20% discount on day 15 if demand is predicted to drop
    if ($daysOld >= 14 && $daysOld <= 16 && $predictedDrop) {
        return ['category' => 'demand-drop', 'color' => '#f59e0b', 'discount' => 20, 'trigger' => 'day-15-auto-discount'];
    }
    
    if ($daysOld <= 30) return ['category' => 'fresh', 'color' => '#10b981', 'discount' => 0];
    if ($daysOld <= 90) return ['category' => 'aging', 'color' => '#f59e0b', 'discount' => 10];
    if ($daysOld <= 180) return ['category' => 'aged', 'color' => '#ef4444', 'discount' => 20];
    return ['category' => 'obsolete', 'color' => '#7c3aed', 'discount' => 30];
}

function get_product_stock_age($product) {
    if (!isset($product['first_received_date']) || $product['first_received_date'] === null) {
        return null;
    }
    $received = strtotime($product['first_received_date']);
    $today = strtotime(date('Y-m-d'));
    $daysOld = max(0, intdiv($today - $received, 86400));
    return $daysOld;
}

function get_product_rotation_data($db, $product) {
    $daysOld = get_product_stock_age($product);
    if ($daysOld === null) {
        return ['rotation_category' => 'untracked', 'color' => '#9ca3af', 'discount_suggested' => 0, 'days_old' => 0, 'demand_forecast' => null];
    }
    
    $demandForecast = predict_demand_drop($db, $product['id'], $daysOld);
    $rotation = get_stock_rotation_category($daysOld, $demandForecast['predicted_drop']);
    
    return [
        'rotation_category' => $rotation['category'],
        'color' => $rotation['color'],
        'discount_suggested' => $rotation['discount'],
        'days_old' => $daysOld,
        'demand_forecast' => $demandForecast,
    ];
}

function ensure_supplier_orders_table_exists($db) {
    $tableCheck = $db->query("SHOW TABLES LIKE 'supplier_orders'")->fetch();
    if (!$tableCheck) {
        $db->exec("CREATE TABLE IF NOT EXISTS supplier_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            supplier_name VARCHAR(128) NOT NULL,
            supplier_contact VARCHAR(255) NULL,
            product_id INT NOT NULL,
            quantity INT NOT NULL,
            unit_cost DECIMAL(10,2) NOT NULL,
            total_cost DECIMAL(12,2) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

function get_sales_velocity($db, $productId, $days = 30) {
    $stmt = $db->prepare('SELECT COALESCE(SUM(quantity), 0) FROM sales WHERE product_id = ? AND sold_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)');
    $stmt->execute([$productId, $days]);
    $totalQty = (int)$stmt->fetchColumn();
    return $days > 0 ? round($totalQty / $days, 2) : 0.0;
}

function get_inventory_guidance($db, $product) {
    $productId = (int)($product['id'] ?? 0);
    $stock = max(0, (int)($product['stock'] ?? 0));
    $reorderLevel = max(0, (int)($product['reorder_level'] ?? 0));
    $dailyVelocity = get_sales_velocity($db, $productId);
    $safetyStock = max($reorderLevel, (int)ceil($dailyVelocity * 7));
    $targetStock = max($safetyStock, (int)ceil($dailyVelocity * 14));
    $recommendedOrderQty = max($targetStock - $stock, 0);

    if (!empty($product['is_discontinued'])) {
        $status = 'discontinued';
    } elseif ($stock <= 0) {
        $status = 'out-of-stock';
    } elseif ($recommendedOrderQty > 0) {
        $status = 'reorder-needed';
    } elseif ($stock <= $reorderLevel) {
        $status = 'low-stock';
    } elseif ($stock > 100) {
        $status = 'overstock';
    } else {
        $status = 'healthy';
    }

    return [
        'daily_sales_velocity' => $dailyVelocity,
        'reorder_point' => $safetyStock,
        'target_stock' => $targetStock,
        'recommended_order_qty' => $recommendedOrderQty,
        'stock_status' => $status,
    ];
}

try {
    $db = db_connect();
    ensure_barcode_column_exists($db);
    ensure_discontinued_column_exists($db);
    ensure_rotation_columns_exist($db);
    ensure_search_history_table_exists($db);
    ensure_stock_movement_unit_cost_exists($db);
    ensure_ledger_table_exists($db);
    ensure_supplier_orders_table_exists($db);
    if ($path === 'products' && $method === 'GET') {
        $db = db_connect();
        $products = $db->query('SELECT * FROM products ORDER BY name ASC')->fetchAll();
        foreach ($products as &$product) {
            $product = array_merge($product, get_inventory_guidance($db, $product));
            $product = array_merge($product, get_product_rotation_data($db, $product));
        }
        json_response(['success' => true, 'products' => $products]);
    }

    if ($path === 'product' && $method === 'POST') {
        $data = get_request_body();
        $sku = trim($data['sku'] ?? '');
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $price = isset($data['price']) ? floatval($data['price']) : 0.0;
        $stock = isset($data['stock']) ? intval($data['stock']) : 0;
        $reorder_level = isset($data['reorder_level']) ? intval($data['reorder_level']) : 0;
        $barcode_value = trim($data['barcode_value'] ?? '');
        $first_received_date = isset($data['first_received_date']) && $data['first_received_date'] !== '' ? $data['first_received_date'] : null;
        $category = isset($data['category']) && $data['category'] !== '' ? trim($data['category']) : null;

        if ($name === '') {
            throw new Exception('Name is required.');
        }

        if (!empty($data['id'])) {
            $db = db_connect();
            if ($sku === '') {
                $current = $db->prepare('SELECT sku FROM products WHERE id = ?');
                $current->execute([$data['id']]);
                $existing = $current->fetch();
                $sku = $existing['sku'] ?? generate_sku($db, $name);
            }
        } else {
            $db = db_connect();
            if ($sku === '') {
                $sku = generate_sku($db, $name);
            }
        }

        if ($barcode_value === '') {
            $barcode_value = generate_barcode_value($sku);
        }

        if (!empty($data['id'])) {
            $stmt = $db->prepare('UPDATE products SET sku = ?, barcode_value = ?, name = ?, description = ?, price = ?, stock = ?, reorder_level = ?, first_received_date = ?, category = ? WHERE id = ?');
            $stmt->execute([$sku, $barcode_value, $name, $description, $price, $stock, $reorder_level, $first_received_date, $category, $data['id']]);
            $productId = $data['id'];
        } else {
            $stmt = $db->prepare('INSERT INTO products (sku, barcode_value, name, description, price, stock, reorder_level, first_received_date, category) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$sku, $barcode_value, $name, $description, $price, $stock, $reorder_level, $first_received_date, $category]);
            $productId = $db->lastInsertId();
        }

        $savedProduct = $db->prepare('SELECT * FROM products WHERE id = ?');
        $savedProduct->execute([$productId]);
        json_response(['success' => true, 'product' => $savedProduct->fetch()]);
    }

    if ($path === 'product' && $method === 'DELETE') {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = db_connect();
        $stmt = $db->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$data['id']]);
        json_response(['success' => true]);
    }

    if ($path === 'product-discontinue' && $method === 'POST') {
        $data = get_request_body();
        $db = db_connect();
        $id = $data['id'];
        $discontinued = isset($data['discontinued']) ? (bool)$data['discontinued'] : true;
        
        if ($discontinued) {
            $stmt = $db->prepare('UPDATE products SET is_discontinued = 1, discontinued_at = NOW() WHERE id = ?');
        } else {
            $stmt = $db->prepare('UPDATE products SET is_discontinued = 0, discontinued_at = NULL WHERE id = ?');
        }
        $stmt->execute([$id]);
        
        $product = $db->prepare('SELECT * FROM products WHERE id = ?');
        $product->execute([$id]);
        json_response(['success' => true, 'product' => $product->fetch()]);
    }

    if ($path === 'sales' && $method === 'GET') {
        $db = db_connect();
        $granularity = $_GET['granularity'] ?? 'day';
        $validGranularities = ['day', 'week', 'month'];
        if (!in_array($granularity, $validGranularities, true)) {
            $granularity = 'day';
        }
        if ($granularity === 'day') {
            $sales = $db->query('SELECT s.*, p.name FROM sales s JOIN products p ON s.product_id = p.id WHERE s.sold_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY s.sold_at DESC')->fetchAll();
        } elseif ($granularity === 'week') {
            $sales = $db->query('SELECT s.*, p.name FROM sales s JOIN products p ON s.product_id = p.id WHERE s.sold_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY s.sold_at DESC')->fetchAll();
        } else {
            $sales = $db->query('SELECT s.*, p.name FROM sales s JOIN products p ON s.product_id = p.id WHERE s.sold_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY s.sold_at DESC')->fetchAll();
        }
        json_response(['success' => true, 'sales' => $sales]);
    }

    if ($path === 'sale' && $method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        $db = db_connect();
        $product = $db->prepare('SELECT * FROM products WHERE id = ?');
        $product->execute([$data['product_id']]);
        $product = $product->fetch();
        if (!$product) {
            throw new Exception('Product not found.');
        }
        if ($product['stock'] < $data['quantity']) {
            throw new Exception('Insufficient stock for this sale.');
        }
        $total = $product['price'] * $data['quantity'];
        $stmt = $db->prepare('INSERT INTO sales (product_id, quantity, sale_price, total_amount) VALUES (?, ?, ?, ?)');
        $stmt->execute([$data['product_id'], $data['quantity'], $product['price'], $total]);
        $stmt = $db->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
        $stmt->execute([$data['quantity'], $data['product_id']]);
        $stmt = $db->prepare('INSERT INTO stock_movements (product_id, change_amount, movement_type, note, unit_cost) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$data['product_id'], -$data['quantity'], 'sale', 'Sale recorded', null]);
        $stmt = $db->prepare('INSERT INTO ledger_entries (entry_type, category, amount, note) VALUES (?, ?, ?, ?)');
        $stmt->execute(['revenue', 'sale', $total, 'Sale of ' . $product['name']]);
        json_response(['success' => true]);
    }

    if ($path === 'supplier-order' && $method === 'POST') {
        $data = get_request_body();
        $supplierName = trim($data['supplier_name'] ?? '');
        $supplierContact = trim($data['supplier_contact'] ?? '');
        $productId = isset($data['product_id']) ? intval($data['product_id']) : 0;
        $quantity = isset($data['quantity']) ? intval($data['quantity']) : 0;
        $totalCost = isset($data['total_cost']) ? floatval($data['total_cost']) : 0.0;

        if ($supplierName === '') {
            throw new Exception('Supplier name is required.');
        }
        if ($productId <= 0) {
            throw new Exception('Please select a valid product.');
        }
        if ($quantity <= 0) {
            throw new Exception('Quantity must be at least 1.');
        }
        if ($totalCost < 0) {
            throw new Exception('Total cost must be zero or greater.');
        }

        $stmt = $db->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product) {
            throw new Exception('Product not found.');
        }

        $unitCost = $quantity > 0 ? round($totalCost / $quantity, 2) : 0.0;
        $amountLost = round(max(0, $unitCost - floatval($product['price'])) * $quantity, 2);

        $stmt = $db->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
        $stmt->execute([$quantity, $productId]);
        $stmt = $db->prepare('INSERT INTO stock_movements (product_id, change_amount, movement_type, note, unit_cost) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$productId, $quantity, 'restock', 'Supplier order from ' . $supplierName, $unitCost]);
        $stmt = $db->prepare('INSERT INTO ledger_entries (entry_type, category, amount, note) VALUES (?, ?, ?, ?)');
        $stmt->execute(['expense', 'restock', $totalCost, 'Restock ' . $product['name'] . ' from ' . $supplierName]);
        $stmt = $db->prepare('INSERT INTO supplier_orders (supplier_name, supplier_contact, product_id, quantity, unit_cost, total_cost) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$supplierName, $supplierContact, $productId, $quantity, $unitCost, $totalCost]);

        json_response([
            'success' => true,
            'summary' => [
                'supplier_name' => $supplierName,
                'supplier_contact' => $supplierContact,
                'product_id' => $productId,
                'product_name' => $product['name'],
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'total_cost' => round($totalCost, 2),
                'amount_lost' => $amountLost,
                'stock_after' => intval($product['stock']) + $quantity,
            ],
        ]);
    }

    if ($path === 'supplier-orders' && $method === 'GET') {
        $db = db_connect();
        $orders = $db->query('SELECT so.*, p.name as product_name FROM supplier_orders so JOIN products p ON so.product_id = p.id ORDER BY so.created_at DESC LIMIT 20')->fetchAll();
        json_response(['success' => true, 'orders' => $orders]);
    }

    if ($path === 'accounting' && $method === 'GET') {
        $db = db_connect();
        $granularity = $_GET['granularity'] ?? 'day';
        $granularity = in_array($granularity, ['day', 'week', 'month']) ? $granularity : 'day';

        if ($granularity === 'day') {
            $entries = $db->query('SELECT * FROM ledger_entries ORDER BY created_at DESC')->fetchAll();
        } elseif ($granularity === 'week') {
            $entries = $db->query('SELECT
                    DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY) AS label,
                    entry_type,
                    category,
                    SUM(amount) AS amount,
                    GROUP_CONCAT(note ORDER BY created_at DESC SEPARATOR "; ") AS note
                FROM ledger_entries
                GROUP BY label, entry_type, category
                ORDER BY label DESC')->fetchAll();
        } else {
            $entries = $db->query('SELECT
                    DATE_FORMAT(created_at, "%Y-%m") AS label,
                    entry_type,
                    category,
                    SUM(amount) AS amount,
                    GROUP_CONCAT(note ORDER BY created_at DESC SEPARATOR "; ") AS note
                FROM ledger_entries
                GROUP BY label, entry_type, category
                ORDER BY label DESC')->fetchAll();
        }

        $summary = $db->query('SELECT
            COALESCE(SUM(CASE WHEN entry_type = "revenue" THEN amount ELSE 0 END), 0) AS total_revenue,
            COALESCE(SUM(CASE WHEN entry_type = "expense" THEN amount ELSE 0 END), 0) AS total_expense,
            COALESCE(SUM(CASE WHEN entry_type = "revenue" THEN amount WHEN entry_type = "expense" THEN -amount ELSE 0 END), 0) AS net_balance
            FROM ledger_entries')->fetch();
        json_response(['success' => true, 'entries' => $entries, 'summary' => $summary]);
    }

    if ($path === 'search-history' && $method === 'POST') {
        $data = get_request_body();
        $db = db_connect();
        $stmt = $db->prepare('INSERT INTO search_history (search_term, matched_product_id) VALUES (?, ?)');
        $stmt->execute([$data['search_term'], $data['matched_product_id']]);
        json_response(['success' => true, 'id' => $db->lastInsertId()]);
    }

    if ($path === 'search-history' && $method === 'GET') {
        $db = db_connect();
        if (!isset($_GET['id'])) {
            throw new Exception('Search history id is required.');
        }
        $stmt = $db->prepare('SELECT sh.*, p.name, p.sku, p.barcode_value FROM search_history sh JOIN products p ON sh.matched_product_id = p.id WHERE sh.id = ?');
        $stmt->execute([$_GET['id']]);
        $history = $stmt->fetch();
        if (!$history) {
            throw new Exception('Search history not found.');
        }
        json_response(['success' => true, 'history' => $history]);
    }

    if ($path === 'analytics' && $method === 'GET') {
        $db = db_connect();
        $granularity = $_GET['granularity'] ?? 'day';
        $granularity = in_array($granularity, ['day', 'week', 'month']) ? $granularity : 'day';
        $lowStock = $db->prepare('SELECT * FROM products WHERE stock <= reorder_level AND is_discontinued = 0 ORDER BY stock ASC');
        $lowStock->execute();
        $discontinuedProducts = $db->query('SELECT id, name, sku, discontinued_at FROM products WHERE is_discontinued = 1 ORDER BY discontinued_at DESC')->fetchAll();
        $discontinuedCount = count($discontinuedProducts);
        $topProducts = $db->query('SELECT p.name, SUM(s.quantity) total_qty, SUM(s.total_amount) total_revenue FROM sales s JOIN products p ON s.product_id = p.id GROUP BY p.name ORDER BY total_qty DESC LIMIT 5')->fetchAll();

        // stockMovements aggregation by granularity
        if ($granularity === 'day') {
            $stockMovements = $db->query('SELECT DATE(created_at) label, SUM(CASE WHEN movement_type IN ("restock", "sale") THEN ABS(change_amount) ELSE 0 END) total FROM stock_movements GROUP BY DATE(created_at) ORDER BY label DESC LIMIT 14')->fetchAll();
        } elseif ($granularity === 'week') {
            $stockMovements = $db->query('SELECT DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY) label, SUM(CASE WHEN movement_type IN ("restock", "sale") THEN ABS(change_amount) ELSE 0 END) total FROM stock_movements GROUP BY label ORDER BY label DESC LIMIT 12')->fetchAll();
        } else {
            $stockMovements = $db->query('SELECT DATE_FORMAT(created_at, "%Y-%m") label, SUM(CASE WHEN movement_type IN ("restock", "sale") THEN ABS(change_amount) ELSE 0 END) total FROM stock_movements GROUP BY label ORDER BY label DESC LIMIT 12')->fetchAll();
        }
        $summary = $db->query('SELECT COUNT(*) products, SUM(stock) total_units, SUM(stock * price) total_stock_value FROM products WHERE is_discontinued = 0')->fetch();

        // Forecast stock movement from the same historical movement pattern used by the stock movement chart.
        if ($granularity === 'day') {
            $salesTrend = $db->query('SELECT DATE(created_at) label, SUM(CASE WHEN movement_type IN ("restock", "sale") THEN ABS(change_amount) ELSE 0 END) total_qty FROM stock_movements GROUP BY DATE(created_at) ORDER BY label ASC LIMIT 14')->fetchAll();
        } elseif ($granularity === 'week') {
            $salesTrend = $db->query('SELECT DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY) label, SUM(CASE WHEN movement_type IN ("restock", "sale") THEN ABS(change_amount) ELSE 0 END) total_qty FROM stock_movements GROUP BY label ORDER BY label ASC LIMIT 12')->fetchAll();
        } else {
            $salesTrend = $db->query('SELECT DATE_FORMAT(created_at, "%Y-%m") label, SUM(CASE WHEN movement_type IN ("restock", "sale") THEN ABS(change_amount) ELSE 0 END) total_qty FROM stock_movements GROUP BY label ORDER BY label ASC LIMIT 12')->fetchAll();
        }
        $dailyTotals = array_map(fn($row) => floatval($row['total_qty']), $salesTrend);
        $labels = array_map(fn($row) => $row['label'], $salesTrend);
        $forecast = [];
        $avg = count($dailyTotals) ? array_sum($dailyTotals) / count($dailyTotals) : 0;
        $slope = 0;
        if (count($dailyTotals) >= 2) {
            $first = $dailyTotals[0];
            $last = end($dailyTotals);
            $slope = ($last - $first) / (count($dailyTotals) - 1);
        }
        $smoothedBaseline = $avg;
        $trendFactor = 0.35;
        for ($i = 1; $i <= 7; $i++) {
            $forecastValue = max(0, $smoothedBaseline + ($slope * $trendFactor * $i));
            $forecast[] = ['label' => date('Y-m-d', strtotime("+{$i} days")), 'value' => round($forecastValue, 2)];
        }

        $valuation = ['fifo' => 0, 'weightedAverage' => 0, 'unitsOnHand' => 0];
        $valuationProducts = $db->query('SELECT id, name, stock, price FROM products WHERE is_discontinued = 0')->fetchAll();
        foreach ($valuationProducts as $product) {
            $unitsOnHand = intval($product['stock']);
            $valuation['unitsOnHand'] += $unitsOnHand;
            $moves = $db->prepare('SELECT change_amount, movement_type, unit_cost FROM stock_movements WHERE product_id = ? ORDER BY created_at ASC');
            $moves->execute([$product['id']]);
            $inventoryBatches = [];
            foreach ($moves->fetchAll() as $move) {
                $quantity = intval($move['change_amount']);
                if ($move['movement_type'] === 'restock' && $quantity > 0) {
                    $inventoryBatches[] = ['quantity' => $quantity, 'cost' => floatval($move['unit_cost'] ?? $product['price'])];
                } elseif ($move['movement_type'] === 'sale' && $quantity < 0) {
                    $inventoryBatches[] = ['quantity' => $quantity, 'cost' => 0];
                }
            }

            $fifoBatches = [];
            $weightedTotalCost = 0;
            $weightedTotalUnits = 0;
            foreach ($inventoryBatches as $batch) {
                if ($batch['quantity'] > 0) {
                    $weightedTotalUnits += $batch['quantity'];
                    $weightedTotalCost += $batch['quantity'] * $batch['cost'];
                    $fifoBatches[] = ['quantity' => $batch['quantity'], 'cost' => $batch['cost']];
                } else {
                    $remainingQty = abs($batch['quantity']);
                    while ($remainingQty > 0 && count($fifoBatches) > 0) {
                        $batchEntry = &$fifoBatches[0];
                        $consume = min($remainingQty, $batchEntry['quantity']);
                        $batchEntry['quantity'] -= $consume;
                        $remainingQty -= $consume;
                        if ($batchEntry['quantity'] <= 0) {
                            array_shift($fifoBatches);
                        }
                    }
                }
            }

            $fifoValue = 0;
            foreach ($fifoBatches as $batch) {
                $fifoValue += $batch['quantity'] * $batch['cost'];
            }
            if ($weightedTotalUnits > 0) {
                $weightedAverageCost = $weightedTotalCost / $weightedTotalUnits;
                $valuation['weightedAverage'] += $unitsOnHand * $weightedAverageCost;
            }
            $valuation['fifo'] += $fifoValue > 0 ? $fifoValue : ($unitsOnHand * floatval($product['price']));
        }

        $depletionPredictions = [];
        $products = $db->query('SELECT id, name, stock FROM products')->fetchAll();
        foreach ($products as $product) {
            $stmt = $db->prepare('SELECT COALESCE(SUM(quantity),0) total_qty FROM sales WHERE product_id = ? AND sold_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)');
            $stmt->execute([$product['id']]);
            $totalQty = $stmt->fetchColumn();
            $dailyRate = $totalQty / 30;
            $daysToDeplete = $dailyRate > 0 ? round($product['stock'] / $dailyRate, 1) : null;
            if ($daysToDeplete !== null) {
                $depletionPredictions[] = [
                    'name' => $product['name'],
                    'stock' => intval($product['stock']),
                    'daily_rate' => round($dailyRate, 2),
                    'days_to_deplete' => round($daysToDeplete, 1),
                ];
            }
        }
        usort($depletionPredictions, fn($a, $b) => $a['days_to_deplete'] <=> $b['days_to_deplete']);
        $depletionPredictions = array_slice($depletionPredictions, 0, 5);

        json_response([
            'success' => true,
            'lowStock' => $lowStock->fetchAll(),
            'discontinuedProducts' => $discontinuedProducts,
            'discontinuedCount' => $discontinuedCount,
            'topProducts' => $topProducts,
            'stockMovements' => $stockMovements,
            'summary' => $summary,
            'forecast' => $forecast,
            'depletionPredictions' => $depletionPredictions,
            'valuation' => $valuation,
        ]);
    }

    if ($path === 'dashboard' && $method === 'GET') {
        $db = db_connect();
        $granularity = $_GET['granularity'] ?? 'day';
        $granularity = in_array($granularity, ['day', 'week', 'month']) ? $granularity : 'day';
        $totalProducts = $db->query('SELECT COUNT(*) FROM products')->fetchColumn();
        $lowStockCount = $db->query('SELECT COUNT(*) FROM products WHERE is_discontinued = 0 AND stock > 0 AND stock < 10')->fetchColumn();
        $outOfStockCount = $db->query('SELECT COUNT(*) FROM products WHERE is_discontinued = 0 AND stock = 0')->fetchColumn();
        $highStockCount = $db->query('SELECT COUNT(*) FROM products WHERE is_discontinued = 0 AND ((reorder_level > 0 AND stock > reorder_level * 2) OR (reorder_level = 0 AND stock >= 20)) AND stock <= 100')->fetchColumn();
        $overstockCount = $db->query('SELECT COUNT(*) FROM products WHERE is_discontinued = 0 AND stock > 100')->fetchColumn();
        $discontinuedCount = $db->query('SELECT COUNT(*) FROM products WHERE is_discontinued = 1')->fetchColumn();
        $outOfStockItems = $db->query('SELECT id, name, sku FROM products WHERE is_discontinued = 0 AND stock = 0 ORDER BY name ASC LIMIT 10')->fetchAll();
        $lowStockItems = $db->query('SELECT id, name, sku, stock, reorder_level FROM products WHERE is_discontinued = 0 AND stock > 0 AND stock < 10 ORDER BY stock ASC LIMIT 10')->fetchAll();
        $highStockItems = $db->query('SELECT id, name, sku, stock, reorder_level FROM products WHERE is_discontinued = 0 AND ((reorder_level > 0 AND stock > reorder_level * 2) OR (reorder_level = 0 AND stock >= 20)) AND stock <= 100 ORDER BY stock DESC LIMIT 10')->fetchAll();
        $overstockItems = $db->query('SELECT id, name, sku, stock FROM products WHERE is_discontinued = 0 AND stock > 100 ORDER BY stock DESC LIMIT 10')->fetchAll();
        $discontinuedItems = $db->query('SELECT id, name, sku, stock FROM products WHERE is_discontinued = 1 ORDER BY discontinued_at DESC LIMIT 10')->fetchAll();
        $todaySales = $db->query("SELECT COUNT(*) FROM sales WHERE DATE(sold_at) = CURDATE()")->fetchColumn();
        $todayRevenue = $db->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(sold_at) = CURDATE()")->fetchColumn();
        $onHandUnits = $db->query('SELECT COALESCE(SUM(stock), 0) FROM products WHERE is_discontinued = 0')->fetchColumn();
        $restockedThisWeek = $db->query("SELECT COUNT(*) FROM stock_movements WHERE movement_type = 'restock' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
        $productPool = $db->query('SELECT id, name, sku, stock, reorder_level, is_discontinued FROM products WHERE is_discontinued = 0 ORDER BY name ASC')->fetchAll();
        $reorderRecommendations = [];
        $fastMovingItems = [];
        foreach ($productPool as $product) {
            $guidance = get_inventory_guidance($db, $product);
            if ($guidance['recommended_order_qty'] > 0) {
                $reorderRecommendations[] = [
                    'id' => $product['id'],
                    'name' => $product['name'],
                    'sku' => $product['sku'],
                    'stock' => (int)$product['stock'],
                    'reorder_point' => $guidance['reorder_point'],
                    'recommended_order_qty' => $guidance['recommended_order_qty'],
                ];
            }
            if ($guidance['daily_sales_velocity'] > 0) {
                $fastMovingItems[] = [
                    'id' => $product['id'],
                    'name' => $product['name'],
                    'sku' => $product['sku'],
                    'stock' => (int)$product['stock'],
                    'daily_sales_velocity' => $guidance['daily_sales_velocity'],
                ];
            }
        }
        usort($fastMovingItems, fn($a, $b) => $b['daily_sales_velocity'] <=> $a['daily_sales_velocity']);
        $fastMovingItems = array_slice($fastMovingItems, 0, 5);

        $rotationMatrix = ['fresh' => [], 'aging' => [], 'aged' => [], 'obsolete' => [], 'demand-drop' => []];
        $allProducts = $db->query('SELECT id, name, sku, stock, price, first_received_date, is_discontinued FROM products WHERE is_discontinued = 0')->fetchAll();
        $demandDropItems = [];
        foreach ($allProducts as $product) {
            $rotationData = get_product_rotation_data($db, $product);
            if ($rotationData['rotation_category'] !== 'untracked') {
                $item = [
                    'id' => $product['id'],
                    'name' => $product['name'],
                    'sku' => $product['sku'],
                    'stock' => (int)$product['stock'],
                    'price' => (float)$product['price'],
                    'days_old' => $rotationData['days_old'],
                    'discount_suggested' => $rotationData['discount_suggested'],
                    'color' => $rotationData['color'],
                ];
                
                if ($rotationData['rotation_category'] === 'demand-drop') {
                    $item['demand_forecast'] = $rotationData['demand_forecast'];
                    $demandDropItems[] = $item;
                } else {
                    $rotationMatrix[$rotationData['rotation_category']][] = $item;
                }
            }
        }
        $agedItemsWithStock = array_merge($rotationMatrix['aged'], $rotationMatrix['obsolete']);
        usort($agedItemsWithStock, fn($a, $b) => $b['stock'] <=> $a['stock']);
        $agedItemsWithStock = array_slice($agedItemsWithStock, 0, 5);

        if ($granularity === 'day') {
            $salesTrend = $db->query('SELECT DATE(sold_at) label, SUM(total_amount) value FROM sales WHERE sold_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) GROUP BY DATE(sold_at) ORDER BY label ASC')->fetchAll();
        } elseif ($granularity === 'week') {
            $salesTrend = $db->query('SELECT DATE_SUB(DATE(sold_at), INTERVAL WEEKDAY(sold_at) DAY) label, SUM(total_amount) value FROM sales WHERE sold_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK) GROUP BY label ORDER BY label ASC')->fetchAll();
        } else {
            $salesTrend = $db->query('SELECT DATE_FORMAT(sold_at, "%Y-%m") label, SUM(total_amount) value FROM sales WHERE sold_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY label ORDER BY label ASC')->fetchAll();
        }

        json_response([
            'success' => true,
            'totalProducts' => $totalProducts,
            'lowStock' => $lowStockCount,
            'outOfStock' => $outOfStockCount,
            'highStock' => $highStockCount,
            'overstock' => $overstockCount,
            'discontinued' => $discontinuedCount,
            'outOfStockItems' => $outOfStockItems,
            'lowStockItems' => $lowStockItems,
            'highStockItems' => $highStockItems,
            'overstockItems' => $overstockItems,
            'discontinuedItems' => $discontinuedItems,
            'todaySales' => $todaySales,
            'todayRevenue' => $todayRevenue,
            'overview' => [
                'onHandUnits' => (int)$onHandUnits,
                'reorderNow' => count($reorderRecommendations),
                'restockedThisWeek' => (int)$restockedThisWeek,
                'soldToday' => (int)$todaySales,
            ],
            'reorderRecommendations' => $reorderRecommendations,
            'fastMovingItems' => $fastMovingItems,
            'rotationMatrix' => $rotationMatrix,
            'demandDropItems' => $demandDropItems,
            'agedItemsForPromo' => $agedItemsWithStock,
            'salesTrend' => $salesTrend
        ]);
    }

    throw new Exception('Endpoint not found.');
} catch (Exception $e) {
    http_response_code(400);
    json_response(['success' => false, 'message' => $e->getMessage()]);
}
