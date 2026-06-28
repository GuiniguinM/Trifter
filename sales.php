<?php
require_once __DIR__ . '/config.php';
$current = basename($_SERVER['PHP_SELF']);
$activeDashboard = $current === 'dashboard.php' ? 'active' : '';
$activeProducts = $current === 'products.php' ? 'active' : '';
$activeSales = $current === 'sales.php' ? 'active' : '';
$activeAnalytics = $current === 'analytics.php' ? 'active' : '';
// load products server-side so the sales select shows even if JS is blocked
$salesProducts = [];
try {
    $db = db_connect();
    $salesProducts = $db->query('SELECT id, name, sku, stock, is_discontinued FROM products ORDER BY name ASC')->fetchAll();
} catch (Exception $e) {
    // ignore DB errors here; JS will still try to populate
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trifter - Sales</title>
    <?php $cssv = file_exists('assets/css/styles.css') ? filemtime('assets/css/styles.css') : time(); $v = file_exists('assets/js/app.js') ? filemtime('assets/js/app.js') : time(); ?>
    <link rel="stylesheet" href="assets/css/styles.css?v=<?= $cssv ?>">
</head>
<body>
    <header>
        <h1>Trifter Inventory</h1>
        <nav>
            <a href="dashboard.php" class="<?= $activeDashboard ?>">Dashboard</a>
            <a href="products.php" class="<?= $activeProducts ?>">Products</a>
            <a href="sales.php" class="<?= $activeSales ?>">Sales</a>
            <a href="analytics.php" class="<?= $activeAnalytics ?>">Analytics</a>
        </nav>
    </header>
    <main>
        <section id="sales">
            <h2>Sales Monitoring</h2>
            <div class="form-card">
                <h3>Register Sale</h3>
                <form id="saleForm">
                    <label>Scan barcode<input type="text" id="barcodeScan" placeholder="Scan barcode here"></label>
                    <label>Product
                        <input type="text" id="saleProductInput" list="saleProductList" placeholder="Type product name or SKU" autocomplete="off" required>
                        <datalist id="saleProductList">
                            <?php foreach ($salesProducts as $p): ?>
                                <?php $labelText = $p['name'] . ' (' . $p['sku'] . ')'; ?>
                                <option value="<?= htmlspecialchars($labelText) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <input type="hidden" id="sale-product" name="product_id">
                    </label>
                    <label>Quantity<input type="number" name="quantity" id="sale-quantity" min="1" value="1" required></label>
                    <div class="form-actions">
                        <button type="submit">Record sale</button>
                    </div>
                </form>
            </div>
            <div class="list-card">
                <div class="list-card-header">
                    <h3>Recent Sales</h3>
                    <label class="inline-filter">Show by
                        <select id="salesGranularity">
                            <option value="day">Days</option>
                            <option value="week">Weeks</option>
                            <option value="month">Months</option>
                        </select>
                    </label>
                </div>
                <div class="table-scroll">
                    <table id="salesTable">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Price per quantity</th>
                                <th>Total</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="assets/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
