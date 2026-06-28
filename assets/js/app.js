console.log('app.js loaded', new Date().toISOString());
const $ = selector => document.querySelector(selector);
const $$ = selector => Array.from(document.querySelectorAll(selector));

// Simple chart registry to avoid Chart.js "canvas already in use" errors.
window.charts = window.charts || {};
function createOrReplaceChart(canvasRefOrId, config) {
    const el = typeof canvasRefOrId === 'string' ? document.getElementById(canvasRefOrId) : canvasRefOrId;
    if (!el) return null;
    const id = el.id || null;
    if (id && window.charts[id]) {
        try { window.charts[id].destroy(); } catch (e) { /* ignore */ }
        window.charts[id] = null;
    }
    const chart = new Chart(el, config);
    if (id) window.charts[id] = chart;
    return chart;
}

function handleError(err) {
    console.error(err);
    alert(err.message || 'An unexpected error occurred.');
}

function formatCurrency(value) {
    const numericValue = Number(value || 0);
    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(numericValue);
}

function toSentenceCase(value) {
    if (value === null || value === undefined) return '';
    return String(value)
        .trim()
        .replace(/\s+/g, ' ')
        .replace(/\b([A-Za-z])/g, (match) => match.toUpperCase())
        .replace(/\s([A-Za-z])/g, (match) => match.toLowerCase())
        .replace(/\b([A-Za-z])([A-Za-z]*)/g, (full, first, rest) => first.toUpperCase() + rest.toLowerCase());
}

function getProductStatus(product) {
    const stock = Number(product.stock);
    const reorderLevel = Number(product.reorder_level);
    if (product.is_discontinued) return 'Discontinued';
    if (stock <= 0) return 'Out of stock';
    if (stock < 10 || stock <= reorderLevel) return 'Low stock';
    if (stock > 100) return 'Overstock';
    return 'OK';
}

function getStatusClass(statusText) {
    return statusText === 'Discontinued' ? 'discontinued'
        : statusText === 'Out of stock' ? 'out-of-stock'
        : statusText === 'Low stock' ? 'low-stock'
        : statusText === 'Overstock' ? 'overstock'
        : '';
}

function getProductSortValue(product, key) {
    if (key === 'name') return (product.name || '').toString().toLowerCase();
    if (key === 'sku') return (product.sku || '').toString().toLowerCase();
    if (key === 'barcode') return (product.barcode_value || '').toString().toLowerCase();
    if (key === 'stock') return Number(product.stock);
    if (key === 'price') return Number(product.price);
    if (key === 'status') return getProductStatus(product).toLowerCase();
    return (product[key] || '').toString().toLowerCase();
}

function sortProductList(products) {
    if (!window.productSortState || !window.productSortState.key) return products;
    const { key, direction } = window.productSortState;
    return [...products].sort((a, b) => {
        const aValue = getProductSortValue(a, key);
        const bValue = getProductSortValue(b, key);
        let compare = 0;
        if (typeof aValue === 'number' && typeof bValue === 'number') {
            compare = aValue - bValue;
        } else {
            compare = aValue.localeCompare(bValue, undefined, { numeric: true, sensitivity: 'base' });
        }
        return direction === 'desc' ? -compare : compare;
    });
}

function updateProductSortHeaderStates(table) {
    const headers = Array.from(table.querySelectorAll('th.sortable'));
    headers.forEach(th => {
        th.classList.remove('sorted-asc', 'sorted-desc');
        th.removeAttribute('aria-sort');
        const sortKey = th.dataset.sortKey;
        if (window.productSortState && window.productSortState.key === sortKey) {
            const direction = window.productSortState.direction;
            th.classList.add(direction === 'asc' ? 'sorted-asc' : 'sorted-desc');
            th.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
        }
    });
}

function populateProductCategoryFilter(products) {
    const select = document.getElementById('productCategoryFilter');
    if (!select) return;

    const categories = [...new Set((products || [])
        .map(product => (product.category || '').toString().trim())
        .filter(Boolean))].sort();
    const currentValue = select.value || 'all';

    select.innerHTML = '';
    const allOption = document.createElement('option');
    allOption.value = 'all';
    allOption.textContent = 'All categories';
    select.appendChild(allOption);

    categories.forEach(category => {
        const option = document.createElement('option');
        option.value = category;
        option.textContent = category;
        select.appendChild(option);
    });

    select.value = categories.includes(currentValue) ? currentValue : 'all';
}

function renderProductsTable(products) {
    const tbody = document.querySelector('#productsTable tbody');
    if (!tbody) return;

    const filterSelect = document.getElementById('productCategoryFilter');
    const selectedCategory = filterSelect?.value || 'all';
    const filteredProducts = selectedCategory === 'all'
        ? (products || [])
        : (products || []).filter(product => (product.category || '').toString().trim() === selectedCategory);

    tbody.innerHTML = '';
    const sortedProducts = sortProductList(filteredProducts);
    sortedProducts.forEach(product => {
        const row = document.createElement('tr');
        const productPrice = Number(product.price);
        const productStock = Number(product.stock);
        const statusText = getProductStatus(product);
        const statusClass = getStatusClass(statusText);
        const barcodeText = product.barcode_value || '';
        row.innerHTML = `
                <td>${product.sku}</td>
                <td>${barcodeText}</td>
                <td>${product.name}</td>
                <td>${productStock}</td>
                <td>${productPrice.toFixed(2)}</td>
                <td class="${statusClass}">${statusText}</td>
                <td>
                    <button class="small" data-id="${product.id}" data-action="edit">Edit</button>
                    <button class="small" data-id="${product.id}" data-action="print">Print</button>
                    <button class="small ${product.is_discontinued ? 'restore' : 'warning'}" data-id="${product.id}" data-action="${product.is_discontinued ? 'restore' : 'discontinue'}">${product.is_discontinued ? 'Restore' : 'Discontinue'}</button>
                    <button class="small danger" data-id="${product.id}" data-action="delete">Delete</button>
                </td>`;
        tbody.appendChild(row);
    });
}

function bindProductSortHeaders() {
    const table = document.getElementById('productsTable');
    if (!table) return;
    const headers = table.querySelectorAll('th.sortable');
    const categoryFilter = document.getElementById('productCategoryFilter');
    if (categoryFilter) {
        categoryFilter.addEventListener('change', () => {
            renderProductsTable(window.appProducts || []);
        });
    }
    headers.forEach(th => {
        th.addEventListener('click', () => {
            const key = th.dataset.sortKey;
            if (!key) return;
            const current = window.productSortState || { direction: 'asc' };
            if (current.key === key) {
                current.direction = current.direction === 'asc' ? 'desc' : 'asc';
            } else {
                current.key = key;
                current.direction = 'asc';
            }
            window.productSortState = current;
            updateProductSortHeaderStates(table);
            renderProductsTable(window.appProducts || []);
        });
    });
    updateProductSortHeaderStates(table);
}

async function api(endpoint, method = 'GET', body = null) {
    const options = { method, headers: {} };
    if (body) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }
    const response = await fetch(`api.php?endpoint=${endpoint}`, options);
    const result = await response.json();
    if (!result.success) throw new Error(result.message || 'API error');
    return result;
}

async function loadProducts() {
    const { products } = await api('products');
    window.appProducts = products;
    window.saleOptions = products.map(product => ({
        id: product.id,
        sku: product.sku,
        name: product.name,
        stock: product.stock,
        is_discontinued: product.is_discontinued,
    }));
    console.log('Products loaded:', products.length, products);
    const tbody = document.querySelector('#productsTable tbody');

    if (tbody) {
        populateProductCategoryFilter(products);
        tbody.innerHTML = '';
        renderProductsTable(products);
        // removed population here to handle it globally below
    }
    // Populate the sales dropdown on any page so it mirrors the products view.
    const saleSelect = document.getElementById('saleProductSelect');
    if (saleSelect) {
        renderSaleOptions(window.saleOptions);
    }
    // Also refresh the datalists if they exist.
    renderSaleOptions(window.saleOptions);
    renderProductOptions(window.saleOptions, 'supplierProductList');
}

function renderProductOptions(list, datalistId) {
    const saleDataList = document.getElementById(datalistId);
    if (!saleDataList) return;
    saleDataList.innerHTML = '';
    (list || []).forEach(product => {
        const opt = document.createElement('option');
        const text = `${product.name} (${product.sku})`;
        opt.value = text;
        saleDataList.appendChild(opt);
    });
}

function renderSaleOptions(list) {
    renderProductOptions(list, 'saleProductList');
}

function getStockClass(stock, isDiscontinued) {
    if (isDiscontinued) return 'discontinued';
    if (stock <= 0) return 'out-of-stock';
    if (stock < 10) return 'low-stock';
    if (stock > 100) return 'overstock';
    return '';
}

async function loadSales() {
    const granularity = (window.salesGranularity || 'day');
    const { sales } = await api('sales&granularity=' + encodeURIComponent(granularity));
    const tbody = $('#salesTable tbody');
    tbody.innerHTML = '';
    sales.forEach(sale => {
        const row = document.createElement('tr');
        const saleAmount = Number(sale.total_amount);
        const unitPrice = sale.sale_price !== undefined && sale.sale_price !== null
            ? Number(sale.sale_price)
            : (sale.quantity ? saleAmount / Number(sale.quantity) : 0);
        row.innerHTML = `
            <td>${sale.name}</td>
            <td>${sale.quantity}</td>
            <td>${unitPrice.toFixed(2)}</td>
            <td>${saleAmount.toFixed(2)}</td>
            <td>${new Date(sale.sold_at).toLocaleString()}</td>`;
        tbody.appendChild(row);
    });
}

function bindSalesGranularitySelector() {
    const select = document.getElementById('salesGranularity');
    if (!select) return;
    window.salesGranularity = select.value;
    select.addEventListener('change', (event) => {
        window.salesGranularity = event.target.value;
        loadSales().catch(handleError);
    });
}


async function loadDashboard() {
    try {
        const granularity = (window.dashboardGranularity || 'day');
        const response = await api('dashboard&granularity=' + encodeURIComponent(granularity));
        const { outOfStockItems, lowStockItems, highStockItems, overstockItems, discontinuedItems, salesTrend, overview, reorderRecommendations, fastMovingItems, demandDropItems } = response;
        
        console.log('Dashboard data loaded:', response);

        function renderStatusList(id, items, formatter) {
            const container = document.getElementById(id);
            if (!container) {
                console.warn(`Container with id "${id}" not found`);
                return;
            }
            container.innerHTML = '';
            if (!items || items.length === 0) {
                container.innerHTML = '<li>None</li>';
                return;
            }
            items.forEach(item => {
                const li = document.createElement('li');
                li.textContent = formatter(item);
                container.appendChild(li);
            });
        }

        renderStatusList('dashboard-out-of-stock', outOfStockItems, item => `${item.name} (${item.sku})`);
        renderStatusList('dashboard-low-stock', lowStockItems, item => `${item.name} (${item.sku}) — ${item.stock} left`);
        renderStatusList('dashboard-high-stock', highStockItems, item => `${item.name} (${item.sku}) — ${item.stock} in stock`);
        renderStatusList('dashboard-overstock', overstockItems, item => `${item.name} (${item.sku}) — ${item.stock} in stock`);
        renderStatusList('dashboard-discontinued', discontinuedItems, item => `${item.name} (${item.sku}) — stock ${item.stock}`);

        const onHand = document.getElementById('dashboardOnHand');
        if (onHand) onHand.textContent = overview?.onHandUnits ?? '—';
        const reorderNow = document.getElementById('dashboardReorderNow');
        if (reorderNow) reorderNow.textContent = overview?.reorderNow ?? '—';
        const restocked = document.getElementById('dashboardRestocked');
        if (restocked) restocked.textContent = overview?.restockedThisWeek ?? '—';

        const reorderList = document.getElementById('dashboard-reorder-list');
        if (reorderList) {
            reorderList.innerHTML = '';
            if (!reorderRecommendations || reorderRecommendations.length === 0) {
                reorderList.innerHTML = '<li>No reorder actions needed</li>';
            } else {
                reorderRecommendations.forEach(item => {
                    const li = document.createElement('li');
                    li.textContent = `${item.name} (${item.sku}) — order ${item.recommended_order_qty} units`; 
                    reorderList.appendChild(li);
                });
            }
        }

        const fastMovingList = document.getElementById('dashboard-fast-moving');
        if (fastMovingList) {
            fastMovingList.innerHTML = '';
            if (!fastMovingItems || fastMovingItems.length === 0) {
                fastMovingList.innerHTML = '<li>No recent demand data</li>';
            } else {
                fastMovingItems.forEach(item => {
                    const li = document.createElement('li');
                    li.textContent = `${item.name} (${item.sku}) — ${item.daily_sales_velocity} units/day`;
                    fastMovingList.appendChild(li);
                });
            }
        }

        const labels = (salesTrend || []).map(item => item.label);
        const data = (salesTrend || []).map(item => parseFloat(item.value));
        const ctx = document.getElementById('salesChart');
        if (ctx) {
            createOrReplaceChart('salesChart', {
                type: 'line',
                data: { labels, datasets: [{ label: 'Revenue', data, borderColor: '#3a8dff', backgroundColor: 'rgba(58,141,255,0.15)', fill: true }] },
                options: { responsive: true, scales: { y: { beginAtZero: true } } }
            });
        }

        const categories = ['fresh', 'aging', 'aged', 'obsolete'];
        categories.forEach(cat => {
            const catList = document.getElementById(`rotation-${cat}-list`);
            if (catList && response.rotationMatrix && response.rotationMatrix[cat]) {
                catList.innerHTML = '';
                const items = response.rotationMatrix[cat];
                if (items.length === 0) {
                    catList.innerHTML = `<li>No ${cat} items</li>`;
                } else {
                    items.forEach(item => {
                        const li = document.createElement('li');
                        li.style.borderLeft = `4px solid ${item.color}`;
                        li.style.paddingLeft = '12px';
                        li.innerHTML = `<strong>${item.name}</strong> (${item.sku}): ${item.stock} units, ${item.days_old} days old`;
                        catList.appendChild(li);
                    });
                }
            }
        });

        const agedPromosList = document.getElementById('dashboard-aged-promos');
        const demandDropList = document.getElementById('dashboard-demand-drop');
        
        // Render demand drop items with automatic day-15 discount
        if (demandDropList) {
            demandDropList.innerHTML = '';
            const dropItems = demandDropItems || [];
            if (dropItems.length === 0) {
                demandDropList.innerHTML = '<li>No items at critical age with predicted demand drop</li>';
            } else {
                dropItems.forEach(item => {
                    const li = document.createElement('li');
                    const discountedPrice = (item.price * (1 - item.discount_suggested / 100)).toFixed(2);
                    const forecast = item.demand_forecast || {};
                    li.style.borderLeft = `4px solid ${item.color}`;
                    li.style.paddingLeft = '12px';
                    li.innerHTML = `<strong>${item.name}</strong> (${item.sku}): <strong>AUTO 20% OFF</strong> — Day ${item.days_old} | $${item.price.toFixed(2)} → $${discountedPrice} | ${item.stock} units | ${forecast.reason || 'Demand drop predicted'}`;
                    demandDropList.appendChild(li);
                });
            }
        }
        
        if (agedPromosList) {
            agedPromosList.innerHTML = '';
            const agedItems = response.agedItemsForPromo || [];
            if (agedItems.length === 0) {
                agedPromosList.innerHTML = '<li>No aged items with stock available</li>';
            } else {
                agedItems.forEach(item => {
                    const li = document.createElement('li');
                    const discountedPrice = (item.price * (1 - item.discount_suggested / 100)).toFixed(2);
                    li.style.borderLeft = `4px solid ${item.color}`;
                    li.style.paddingLeft = '12px';
                    li.innerHTML = `<strong>${item.name}</strong> (${item.sku}): <strong>${item.discount_suggested}% discount</strong> suggested — $${item.price.toFixed(2)} → $${discountedPrice} | ${item.stock} units in stock`;
                    agedPromosList.appendChild(li);
                });
            }
        }
    } catch (error) {
        console.error('Error loading dashboard:', error);
        throw error;
    }
}

async function loadAnalytics() {
    const granularity = (window.analyticsGranularity || 'day');
    const { topProducts, lowStock, stockMovements, forecast, depletionPredictions, discontinuedProducts, discontinuedCount, valuation } = await api('analytics&granularity=' + encodeURIComponent(granularity));
    const topSelling = $('#topSelling');
    const fifoValue = $('#fifoValue');
    const wacValue = $('#wacValue');
    const valuationUnits = $('#valuationUnits');
    if (fifoValue) fifoValue.textContent = formatCurrency(valuation?.fifo || 0);
    if (wacValue) wacValue.textContent = formatCurrency(valuation?.weightedAverage || 0);
    if (valuationUnits) valuationUnits.textContent = valuation?.unitsOnHand ?? 0;

    topSelling.innerHTML = '';
    topProducts.forEach(product => {
        const item = document.createElement('li');
        item.textContent = `${product.name} — ${product.total_qty} sold (${parseFloat(product.total_revenue).toFixed(2)} revenue)`;
        topSelling.appendChild(item);
    });
    const warnings = $('#stockWarnings');
    warnings.innerHTML = '';
    lowStock.forEach(product => {
        const item = document.createElement('li');
        item.textContent = `${product.name} — stock ${product.stock} (reorder ${product.reorder_level})`;
        warnings.appendChild(item);
    });
    const discontinuedList = $('#discontinuedList');
    if (discontinuedList) {
        discontinuedList.innerHTML = '';
        discontinuedProducts.forEach(product => {
            const item = document.createElement('li');
            const discDate = new Date(product.discontinued_at).toLocaleDateString();
            item.textContent = `${product.name} (${product.sku}) - Discontinued: ${discDate}`;
            discontinuedList.appendChild(item);
        });
        if (discontinuedCount === 0) {
            discontinuedList.innerHTML = '<li>No discontinued products</li>';
        }
    }
    const forecastList = $('#forecastList');
    forecastList.innerHTML = '';
    depletionPredictions.forEach(prediction => {
        const item = document.createElement('li');
        item.textContent = `${prediction.name}: ${prediction.daily_rate} units/day, depletes in ${prediction.days_to_deplete} days`;
        forecastList.appendChild(item);
    });
    const demandCtx = document.getElementById('demandChart');
    if (demandCtx) {
        const labels = (topProducts || []).map(item => item.name);
        const data = (topProducts || []).map(item => parseInt(item.total_qty, 10) || 0);
        createOrReplaceChart('demandChart', {
            type: 'bar',
            data: { labels, datasets: [{ label: 'Units sold', data, backgroundColor: '#3a8dff' }] },
            options: { responsive: true, scales: { y: { beginAtZero: true } } }
        });
    }
    const movementCtx = document.getElementById('stockMovementChart');
    if (movementCtx) {
        const labels = (stockMovements || []).map(item => item.label);
        const data = (stockMovements || []).map(item => Math.abs(parseFloat(item.total)) || 0);
        createOrReplaceChart('stockMovementChart', {
            type: 'line',
            data: { labels, datasets: [{ label: 'Stock movement', data, borderColor: '#37b24d', backgroundColor: 'rgba(55,178,77,0.15)', fill: true }] },
            options: { responsive: true, scales: { y: { beginAtZero: true } } }
        });
    }
    const forecastCtx = document.getElementById('forecastChart');
    if (forecastCtx) {
        const labels = (forecast || []).map(item => item.label);
        const data = (forecast || []).map(item => parseFloat(item.value));
        createOrReplaceChart('forecastChart', {
            type: 'line',
            data: { labels, datasets: [{ label: 'Predicted stock movement', data, borderColor: '#f97316', backgroundColor: 'rgba(249,115,22,0.16)', fill: true }] },
            options: { responsive: true, scales: { y: { beginAtZero: true } } }
        });
    }
}

// Wire granularity selectors
function bindGranularitySelectors() {
    const aSel = document.getElementById('analyticsGranularity');
    if (aSel) {
        window.analyticsGranularity = aSel.value;
        aSel.addEventListener('change', (e) => {
            window.analyticsGranularity = e.target.value;
            loadAnalytics().catch(handleError);
        });
    }
    const dSel = document.getElementById('dashboardGranularity');
    if (dSel) {
        window.dashboardGranularity = dSel.value;
        dSel.addEventListener('change', (e) => {
            window.dashboardGranularity = e.target.value;
            loadDashboard().catch(handleError);
        });
    }
    const cSel = document.getElementById('accountingGranularity');
    if (cSel) {
        window.accountingGranularity = cSel.value;
        cSel.addEventListener('change', (e) => {
            window.accountingGranularity = e.target.value;
            loadAccounting().catch(handleError);
        });
    }
}

function bindProductForm() {
    const form = $('#productForm');
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const payload = {
            id: $('#product-id').value || null,
            sku: $('#product-sku').value.trim(),
            barcode_value: $('#product-barcode').value.trim(),
            name: toSentenceCase($('#product-name').value.trim()),
            description: toSentenceCase($('#product-description').value.trim()),
            price: $('#product-price').value ? parseFloat($('#product-price').value) : 0,
            stock: $('#product-stock').value ? parseInt($('#product-stock').value, 10) : 0,
            reorder_level: $('#product-reorder').value ? parseInt($('#product-reorder').value, 10) : 0,
            first_received_date: $('#product-received').value || null,
            category: toSentenceCase($('#product-category').value.trim()) || null,
        };
        const result = await api('product', 'POST', payload);
        await loadProducts();
        if (result.product) {
            $('#product-id').value = '';
            form.reset();
            $('#product-sku').value = '';
            $('#product-barcode').value = '';
            $('#product-name').focus();
        }
    });
    $('#product-clear').addEventListener('click', () => form.reset());
    $('#productsTable').addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const id = button.dataset.id;
        const action = button.dataset.action;
        if (action === 'edit') {
            const response = await api('products');
            const product = response.products.find(item => item.id == id);
            if (!product) return;
            $('#product-id').value = product.id;
            $('#product-sku').value = product.sku;
            $('#product-barcode').value = product.barcode_value || '';
            $('#product-name').value = product.name;
            $('#product-description').value = product.description;
            $('#product-price').value = product.price;
            $('#product-stock').value = product.stock;
            $('#product-reorder').value = product.reorder_level;
            $('#product-received').value = product.first_received_date || '';
            $('#product-category').value = product.category || '';
            document.querySelector('.form-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            $('#product-name').focus();
        }
        if (action === 'print') {
            const product = window.appProducts?.find(item => item.id == id);
            if (product) {
                printBarcodeLabel(product);
            }
        }
        if (action === 'discontinue') {
            if (confirm('Mark this product as discontinued?')) {
                await api('product-discontinue', 'POST', { id, discontinued: true });
                await loadProducts();
            }
        }
        if (action === 'restore') {
            if (confirm('Restore this product?')) {
                await api('product-discontinue', 'POST', { id, discontinued: false });
                await loadProducts();
            }
        }
        if (action === 'delete' && confirm('Delete this product?')) {
            await api('product', 'DELETE', { id });
            await loadProducts();
        }
    });
}

function bindSaleForm() {
    const form = $('#saleForm');
    let selectedSaleProductId = null;
    const barcodeScan = $('#barcodeScan');
    const saleInput = $('#saleProductInput');
    const saleHidden = $('#sale-product');
    const saleSelect = $('#saleProductSelect');

    function findMatchingProductId(value) {
        const q = value.trim().toLowerCase();
        if (!q) return null;
        const exactMatch = (window.saleOptions || []).find(product => {
            const text = `${product.name} (${product.sku})`;
            return text.toLowerCase() === q;
        });
        if (exactMatch) return exactMatch.id;
        const startsMatch = (window.saleOptions || []).find(product => {
            return product.name.toLowerCase().startsWith(q) || product.sku.toLowerCase().startsWith(q);
        });
        return startsMatch ? startsMatch.id : null;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const hiddenValue = saleHidden ? saleHidden.value : null;
        const selectedValue = selectedSaleProductId || hiddenValue || (saleSelect ? saleSelect.value : null);
        if (!selectedValue) {
            alert('Please select a product.');
            return;
        }
        try {
            const productIdNum = parseInt(selectedValue, 10);
            const quantityNum = parseInt($('#sale-quantity').value, 10);

            if (isNaN(productIdNum) || productIdNum <= 0) {
                alert('Invalid product selected.');
                return;
            }
            if (isNaN(quantityNum) || quantityNum <= 0) {
                alert('Please enter a valid quantity.');
                return;
            }

            await api('sale', 'POST', {
                product_id: productIdNum,
                quantity: quantityNum,
            });

            const productName = window.appProducts?.find(p => p.id == productIdNum)?.name || '';
            if (productName) {
                await api('search-history', 'POST', {
                    search_term: productName,
                    matched_product_id: productIdNum,
                });
            }

            form.reset();
            selectedSaleProductId = null;
            if (saleSelect) saleSelect.value = '';
            if (saleInput) saleInput.value = '';
            if (saleHidden) saleHidden.value = '';
            await loadProducts();
            await loadSales();
        } catch (err) {
            handleError(err);
        }
    });

    if (barcodeScan) {
        barcodeScan.addEventListener('change', () => {
            const code = barcodeScan.value.trim();
            if (!code) return;
            const product = window.appProducts?.find(item => item.barcode_value === code || item.sku === code);
            if (product) {
                selectedSaleProductId = product.id;
                if (saleInput) saleInput.value = `${product.name} (${product.sku})`;
                if (saleHidden) saleHidden.value = product.id;
                barcodeScan.value = '';
            } else {
                alert('No product found for barcode: ' + code);
            }
        });
    }

    function updateSaleHidden() {
        if (!saleInput || !saleHidden) return;
        const matchId = findMatchingProductId(saleInput.value);
        saleHidden.value = matchId || '';
    }

    function applySaleFilter() {
        if (!saleInput) return;
        const q = saleInput.value.trim().toLowerCase();
        const matches = (window.saleOptions || []).filter(product => {
            return product.name.toLowerCase().startsWith(q) || product.sku.toLowerCase().startsWith(q);
        });
        renderSaleOptions(matches.length ? matches : window.saleOptions);
        updateSaleHidden();
    }

    if (saleInput) {
        saleInput.addEventListener('input', applySaleFilter);
        saleInput.addEventListener('change', updateSaleHidden);
        saleInput.addEventListener('blur', updateSaleHidden);
    }

    if (saleSelect) {
        saleSelect.addEventListener('change', (e) => {
            selectedSaleProductId = e.target.value || null;
        });
    }
}

function bindSupplierForm() {
    const form = $('#supplierForm');
    if (!form) return;
    let selectedSupplierProductId = null;
    const supplierProductInput = $('#supplierProductInput');
    const supplierHidden = $('#supplier-product');
    const supplierTotalCost = $('#supplier-total-cost');
    const supplierResult = $('#supplierResult');

    function findMatchingProductId(value) {
        const q = value.trim().toLowerCase();
        if (!q) return null;
        const exactMatch = (window.saleOptions || []).find(product => {
            const text = `${product.name} (${product.sku})`;
            return text.toLowerCase() === q;
        });
        if (exactMatch) return exactMatch.id;
        const startsMatch = (window.saleOptions || []).find(product => {
            return product.name.toLowerCase().startsWith(q) || product.sku.toLowerCase().startsWith(q);
        });
        return startsMatch ? startsMatch.id : null;
    }

    function updateSupplierProduct() {
        if (!supplierProductInput || !supplierHidden) return;
        const match = findMatchingProductId(supplierProductInput.value);
        selectedSupplierProductId = match;
        supplierHidden.value = match || '';
        const product = window.saleOptions?.find(item => item.id == match);
        if (product && supplierTotalCost && !supplierTotalCost.value) {
            supplierTotalCost.value = '';
        }
    }

    function renderSupplierResult(data) {
        if (!supplierResult) return;
        const summary = `
            <div class="supplier-summary">
                <h4>Latest Supplier Order</h4>
                <p><strong>Supplier:</strong> ${data.supplier_name}</p>
                <p><strong>Contact:</strong> ${data.supplier_contact || 'Not provided'}</p>
                <p><strong>Item:</strong> ${data.product_name}</p>
                <p><strong>Quantity:</strong> ${data.quantity}</p>
                <p><strong>Unit cost:</strong> $${data.unit_cost.toFixed(2)}</p>
                <p><strong>Total restock cost:</strong> $${data.total_cost.toFixed(2)}</p>
                <p><strong>Amount lost:</strong> $${data.amount_lost.toFixed(2)}</p>
                <p><strong>Stock after restock:</strong> ${data.stock_after}</p>
            </div>`;
        
        // Load past orders
        loadSupplierOrderHistory(summary);
    }

    async function loadSupplierOrderHistory(currentSummary) {
        try {
            const result = await api('supplier-orders', 'GET');
            const orders = result.orders || [];
            
            let html = currentSummary;
            
            if (orders.length > 0) {
                html += '<h4>Past Supplier Orders</h4>';
                html += '<table class="supplier-history-table">';
                html += '<tr><th>Supplier</th><th>Product</th><th>Qty</th><th>Unit Cost</th><th>Total Cost</th><th>Date</th></tr>';
                
                for (const order of orders) {
                    const date = new Date(order.created_at).toLocaleDateString();
                    html += `<tr>
                        <td>${order.supplier_name}</td>
                        <td>${order.product_name}</td>
                        <td>${order.quantity}</td>
                        <td>$${order.unit_cost.toFixed(2)}</td>
                        <td>$${order.total_cost.toFixed(2)}</td>
                        <td>${date}</td>
                    </tr>`;
                }
                html += '</table>';
            }
            
            if (supplierResult) {
                supplierResult.innerHTML = html;
            }
        } catch (err) {
            console.error('Failed to load supplier order history:', err);
            if (supplierResult) {
                supplierResult.innerHTML = currentSummary + '<p><em>Could not load past orders</em></p>';
            }
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        updateSupplierProduct();
        const productId = supplierHidden.value ? parseInt(supplierHidden.value, 10) : null;
        const quantity = $('#supplier-quantity').value ? parseInt($('#supplier-quantity').value, 10) : 0;
        const totalCost = supplierTotalCost.value ? parseFloat(supplierTotalCost.value) : 0;

        if (!productId) {
            alert('Please select a valid product from the list.');
            return;
        }
        if (quantity <= 0) {
            alert('Please enter a quantity of at least 1.');
            return;
        }
        if (totalCost < 0) {
            alert('Please enter a valid total restock cost.');
            return;
        }

        try {
            const result = await api('supplier-order', 'POST', {
                supplier_name: $('#supplier-name').value.trim(),
                supplier_contact: $('#supplier-contact').value.trim(),
                product_id: productId,
                quantity,
                total_cost: totalCost,
            });
            renderSupplierResult(result.summary);
            form.reset();
            selectedSupplierProductId = null;
            if (supplierTotalCost) supplierTotalCost.value = '';
            await loadProducts();
        } catch (err) {
            handleError(err);
        }
    });

    const clearButton = $('#supplier-clear');
    if (clearButton) {
        clearButton.addEventListener('click', async () => {
            form.reset();
            selectedSupplierProductId = null;
            if (supplierResult) {
                try {
                    const result = await api('supplier-orders', 'GET');
                    const orders = result.orders || [];
                    
                    if (orders.length === 0) {
                        supplierResult.innerHTML = '<p>No supplier orders submitted yet.</p>';
                    } else {
                        let html = '<h4>Supplier Order History</h4>';
                        html += '<table class="supplier-history-table">';
                        html += '<tr><th>Supplier</th><th>Product</th><th>Qty</th><th>Unit Cost</th><th>Total Cost</th><th>Date</th></tr>';
                        
                        for (const order of orders) {
                            const date = new Date(order.created_at).toLocaleDateString();
                            html += `<tr>
                                <td>${order.supplier_name}</td>
                                <td>${order.product_name}</td>
                                <td>${order.quantity}</td>
                                <td>$${order.unit_cost.toFixed(2)}</td>
                                <td>$${order.total_cost.toFixed(2)}</td>
                                <td>${date}</td>
                            </tr>`;
                        }
                        html += '</table>';
                        supplierResult.innerHTML = html;
                    }
                } catch (err) {
                    console.error('Failed to load supplier order history:', err);
                    supplierResult.innerHTML = '<p>Error loading order history.</p>';
                }
            }
        });
    }

    if (supplierProductInput) {
        supplierProductInput.addEventListener('input', updateSupplierProduct);
        supplierProductInput.addEventListener('change', updateSupplierProduct);
        supplierProductInput.addEventListener('blur', updateSupplierProduct);
    }
}

function fillBarcodePrintArea(product) {
    const printArea = $('#barcodePrintArea');
    if (!printArea) return;
    printArea.innerHTML = `
        <div class="barcode-label">
            <h2>${product.name}</h2>
            <p>SKU: ${product.sku}</p>
            <p>Barcode: ${product.barcode_value || product.sku}</p>
            <svg id="barcodeSvg"></svg>
        </div>`;
    const svg = printArea.querySelector('#barcodeSvg');
    if (svg && typeof JsBarcode === 'function') {
        JsBarcode(svg, product.barcode_value || product.sku, {
            format: 'CODE128',
            lineColor: '#000',
            width: 2,
            height: 80,
            displayValue: true,
        });
    }
}

function printBarcodeLabel(product) {
    fillBarcodePrintArea(product);
    window.print();
}

function init() {
    // bind selectors first so initial loads use selected granularity
    bindGranularitySelectors();
    if ($('#productsTable')) {
        loadProducts().catch(handleError);
        bindProductForm();
        bindProductSortHeaders();
    }
    if ($('#salesTable')) {
        loadProducts().catch(handleError);
        loadSales().catch(handleError);
        bindSaleForm();
        bindSalesGranularitySelector();
    }
    if ($('#dashboard')) {
        loadDashboard().catch(handleError);
    }
    if ($('#analytics')) {
        loadAnalytics().catch(handleError);
    }
    if ($('#supplier')) {
        loadProducts().catch(handleError);
        bindSupplierForm();
    }
    if ($('#accounting')) {
        loadAccounting().catch(handleError);
    }
}

async function loadAccounting() {
    const granularity = window.accountingGranularity || 'day';
    const { entries, summary } = await api('accounting&granularity=' + encodeURIComponent(granularity));
    const ledgerRevenue = $('#ledgerRevenue');
    const ledgerExpenses = $('#ledgerExpenses');
    const ledgerBalance = $('#ledgerBalance');
    const tbody = $('#ledgerTable tbody');
    if (ledgerRevenue) ledgerRevenue.textContent = formatCurrency(summary.total_revenue || 0);
    if (ledgerExpenses) ledgerExpenses.textContent = formatCurrency(summary.total_expense || 0);
    if (ledgerBalance) ledgerBalance.textContent = formatCurrency(summary.net_balance || 0);
    if (tbody) {
        tbody.innerHTML = '';
        entries.forEach(entry => {
            const row = document.createElement('tr');
            const amount = parseFloat(entry.amount);
            const dateText = entry.label ? entry.label : (entry.created_at ? new Date(entry.created_at).toLocaleString() : '—');
            row.innerHTML = `
                <td>${dateText}</td>
                <td class="${entry.entry_type}">${entry.entry_type}</td>
                <td>${entry.category}</td>
                <td>${formatCurrency(amount)}</td>
                <td>${entry.note || ''}</td>
            `;
            tbody.appendChild(row);
        });
        if (entries.length === 0) {
            const emptyRow = document.createElement('tr');
            emptyRow.innerHTML = '<td colspan="5">No ledger entries yet.</td>';
            tbody.appendChild(emptyRow);
        }
    }
}

window.addEventListener('DOMContentLoaded', init);
