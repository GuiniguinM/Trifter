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
    <title>Trifter - Analytics</title>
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
        <section id="analytics">
            <h2>Inventory Analytics</h2>
            <div class="analytics-controls">
                <label>View by
                    <select id="analyticsGranularity">
                        <option value="day">Days</option>
                        <option value="week">Weeks</option>
                        <option value="month">Months</option>
                    </select>
                </label>
            </div>
            <div class="analytics-grid">
                <div class="report-card">
                    <h3>Valuation & analytics</h3>
                    <p><strong>FIFO stock value:</strong> <span id="fifoValue">—</span></p>
                    <p><strong>Weighted avg. stock value:</strong> <span id="wacValue">—</span></p>
                    <p><strong>Units on hand:</strong> <span id="valuationUnits">—</span></p>
                </div>
                <div class="report-card">
                    <h3>Top selling products</h3>
                    <ol id="topSelling"></ol>
                </div>
                <div class="report-card">
                    <h3>Stock warnings</h3>
                    <ul id="stockWarnings"></ul>
                </div>
                <div class="report-card">
                    <h3>Discontinued products</h3>
                    <ul id="discontinuedList"></ul>
                </div>
                <div class="report-card">
                    <h3>Demand forecast</h3>
                    <ul id="forecastList"></ul>
                </div>
            </div>
            <div class="chart-box">
                <h3>Most in-demand items</h3>
                <canvas id="demandChart"></canvas>
            </div>
            <div class="chart-box">
                <h3>Inventory stock movement</h3>
                <canvas id="stockMovementChart"></canvas>
            </div>
            <div class="chart-box">
                <h3>Predictive stock movement</h3>
                <canvas id="forecastChart"></canvas>
            </div>
        </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="assets/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
