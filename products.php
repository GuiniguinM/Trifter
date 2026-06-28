<?php
require_once __DIR__ . '/config.php';
$current = basename($_SERVER['PHP_SELF']);
$activeDashboard = $current === 'dashboard.php' ? 'active' : '';
$activeProducts = $current === 'products.php' ? 'active' : '';
$activeSales = $current === 'sales.php' ? 'active' : '';
$activeAnalytics = $current === 'analytics.php' ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trifter - Products</title>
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
        <section id="products">
            <h2>Product Inventory</h2>
            <div class="form-card">
                <h3>Add / Update Product</h3>
                <form id="productForm">
                    <input type="hidden" name="id" id="product-id">
                    <label>SKU<input type="text" name="sku" id="product-sku" autocomplete="off" placeholder="Auto-generated on save" readonly></label>
                    <label>Barcode<input type="text" name="barcode_value" id="product-barcode" autocomplete="off" placeholder="Auto-generated on save" readonly></label>
                    <label>Name<input type="text" name="name" id="product-name" autocomplete="off" required></label>
                    <label>Description<textarea name="description" id="product-description" autocomplete="off"></textarea></label>
                    <label>Price<input type="number" name="price" id="product-price" autocomplete="off" step="0.01" min="0" required></label>
                    <label>Stock<input type="number" name="stock" id="product-stock" autocomplete="off" min="0" required></label>
                    <label>Reorder Level<input type="number" name="reorder_level" id="product-reorder" autocomplete="off" min="0" required></label>
                    <label>Date Received<input type="date" name="first_received_date" id="product-received" autocomplete="off"></label>
                    <label>Category<input type="text" name="category" id="product-category" autocomplete="off" placeholder="e.g., Electronics, Consumables"></label>
                    <div class="form-actions">
                        <button type="submit">Save product</button>
                        <button type="button" id="product-clear">Clear</button>
                    </div>
                </form>
            </div>
            <div class="list-card">
                <div class="list-card-header">
                    <h3>Inventory List</h3>
                    <label class="inline-filter">Category
                        <select id="productCategoryFilter">
                            <option value="all">All categories</option>
                        </select>
                    </label>
                </div>
                <div class="table-scroll">
                    <table id="productsTable">
                        <thead>
                            <tr>
                                <th class="sortable" data-sort-key="sku">SKU</th>
                                <th class="sortable" data-sort-key="barcode">Barcode</th>
                                <th class="sortable" data-sort-key="name">Name</th>
                                <th class="sortable" data-sort-key="stock">Stock</th>
                                <th class="sortable" data-sort-key="price">Price</th>
                                <th class="sortable" data-sort-key="status">Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div id="barcodePrintArea" class="barcode-print-area"></div>
        </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="assets/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
