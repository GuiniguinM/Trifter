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
    <title>Trifter - Dashboard</title>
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
        <section id="dashboard">
            <h2>Inventory lifecycle overview</h2>
            <p class="section-intro">Track stock from receiving through sales, monitor reorder needs, and keep the most active items flowing smoothly.</p>
            <div class="stock-status-lists">
                <div class="status-tile status-out-of-stock">
                    <h4>Out of stock</h4>
                    <ul id="dashboard-out-of-stock"><li>Loading…</li></ul>
                </div>
                <div class="status-tile status-low-stock">
                    <h4>Low stock</h4>
                    <ul id="dashboard-low-stock"><li>Loading…</li></ul>
                </div>
                <div class="status-tile status-high-stock">
                    <h4>High stock</h4>
                    <ul id="dashboard-high-stock"><li>Loading…</li></ul>
                </div>
                <div class="status-tile status-overstock">
                    <h4>Overstock</h4>
                    <ul id="dashboard-overstock"><li>Loading…</li></ul>
                </div>
                <div class="status-tile status-discontinued">
                    <h4>Discontinued</h4>
                    <ul id="dashboard-discontinued"><li>Loading…</li></ul>
                </div>
            </div>
            <div class="dashboard-summary-grid">
                <div class="panel">
                    <h3>Inventory snapshot</h3>
                    <p><strong>Units on hand:</strong> <span id="dashboardOnHand">—</span></p>
                    <p><strong>Reorder now:</strong> <span id="dashboardReorderNow">—</span></p>
                    <p><strong>Restocked this week:</strong> <span id="dashboardRestocked">—</span></p>
                </div>
                <div class="panel">
                    <h3>Reorder recommendations</h3>
                    <ul id="dashboard-reorder-list"><li>Loading…</li></ul>
                </div>
                <div class="panel">
                    <h3>Fast-moving items</h3>
                    <ul id="dashboard-fast-moving"><li>Loading…</li></ul>
                </div>
            </div>
            <div class="chart-box">
                <h3>Sales</h3>
                <label>View by
                    <select id="dashboardGranularity">
                        <option value="day">Days</option>
                        <option value="week">Weeks</option>
                        <option value="month">Months</option>
                    </select>
                </label>
                <canvas id="salesChart"></canvas>
            </div>
            <div class="stock-rotation-matrix">
                <h3>Stock rotation matrix — Color-coded by age</h3>
                <p class="section-intro">Manage inventory lifecycle to minimize waste and maximize freshness.</p>
                <div class="rotation-grid">
                    <div class="rotation-category" id="rotation-fresh">
                        <div class="rotation-header" style="background-color: #10b981;">Fresh (0-30 days)</div>
                        <ul id="rotation-fresh-list"><li>Loading…</li></ul>
                    </div>
                    <div class="rotation-category" id="rotation-aging">
                        <div class="rotation-header" style="background-color: #f59e0b;">Aging (31-90 days)</div>
                        <ul id="rotation-aging-list"><li>Loading…</li></ul>
                    </div>
                    <div class="rotation-category" id="rotation-aged">
                        <div class="rotation-header" style="background-color: #ef4444;">Aged (91-180 days)</div>
                        <ul id="rotation-aged-list"><li>Loading…</li></ul>
                    </div>
                    <div class="rotation-category" id="rotation-obsolete">
                        <div class="rotation-header" style="background-color: #7c3aed;">Obsolete (180+ days)</div>
                        <ul id="rotation-obsolete-list"><li>Loading…</li></ul>
                    </div>
                </div>
            </div>
            <div class="panel">
                <h3>Demand forecast clearance — Auto 20% off at day 15</h3>
                <p class="section-intro">Items approaching demand drop-off get automatic discounts to clear space for fresh inventory.</p>
                <ul id="dashboard-demand-drop"><li>No items at critical age with predicted demand drop</li></ul>
            </div>
            <div class="panel">
                <h3>Promotional opportunities — Aged stock discounts</h3>
                <ul id="dashboard-aged-promos"><li>No aged items with stock available</li></ul>
            </div>
        </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="assets/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
