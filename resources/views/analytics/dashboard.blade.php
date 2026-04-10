<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f7fa; color: #333; }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.5rem 2rem; }
        .header-nav { display: flex; justify-content: space-between; align-items: center; max-width: 1400px; margin: 0 auto; }
        .role-badge { background: rgba(255,255,255,0.2); padding: 0.3rem 0.8rem; border-radius: 20px; font-size: 0.85rem; text-transform: uppercase; }
        .container { max-width: 1400px; margin: 0 auto; padding: 2rem; }
        .filters { background: white; padding: 1rem; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 1.5rem; display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; }
        .filters select, .filters input { padding: 0.5rem 1rem; border: 1px solid #ddd; border-radius: 6px; }
        .btn { padding: 0.5rem 1rem; border: none; border-radius: 6px; cursor: pointer; font-weight: 500; }
        .btn-primary { background: #667eea; color: white; }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        .metric-card { background: white; padding: 1.25rem; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .metric-label { font-size: 0.8rem; color: #666; text-transform: uppercase; margin-bottom: 0.5rem; }
        .metric-value { font-size: 1.75rem; font-weight: 700; color: #1a1a1a; }
        .charts-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; }
        .chart-card { background: white; padding: 1.25rem; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .chart-card h3 { font-size: 1rem; margin-bottom: 1rem; color: #333; }
        .chart-container { position: relative; height: 280px; width: 100%; }
        .table-card { background: white; padding: 1.25rem; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .table-card h3 { font-size: 1rem; margin-bottom: 1rem; color: #333; display: flex; justify-content: space-between; align-items: center; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { text-align: left; padding: 0.75rem; border-bottom: 1px solid #eee; }
        th { font-weight: 600; color: #666; font-size: 0.8rem; text-transform: uppercase; background: #f9fafb; }
        tr:hover { background: #f9fafb; }
        .text-right { text-align: right; }
        .loading-row { text-align: center; padding: 2rem; color: #667eea; }
        .load-btn { font-size: 0.8rem; padding: 0.4rem 0.8rem; background: #667eea; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .load-btn:hover { background: #5a6fd6; }
        .error-msg { color: #ef4444; padding: 1rem; text-align: center; }
    </style>
</head>
<body>
    <header class="header">
        <div class="header-nav">
            <h1>📊 Analytics Dashboard</h1>
            <div style="display: flex; align-items: center; gap: 1rem;">
                <span class="role-badge">{{ auth()->user()->role }}</span>
                <span>{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}" style="display: inline; margin: 0;">
                    @csrf
                    <button type="submit" style="color: white; background: rgba(255,255,255,0.2); border: none; padding: 0.3rem 0.8rem; border-radius: 20px; cursor: pointer; font-size: 0.9rem;">Logout</button>
                </form>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Access Level Indicator -->
        <div style="background: {{ auth()->user()->role === 'admin' ? '#dcfce7' : '#fef3c7' }}; border: 1px solid {{ auth()->user()->role === 'admin' ? '#86efac' : '#fcd34d' }}; padding: 0.75rem 1rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.9rem;">
            <strong>🔑 Access Level:</strong> 
            @if(auth()->user()->role === 'admin')
                <span style="color: #166534;">Administrator - Full Access (View + Export)</span>
            @else
                <span style="color: #92400e;">Manager - Read Only (View Dashboard Only)</span>
            @endif
        </div>

        <!-- Filters -->
        <div class="filters">
            <label>Period:</label>
            <select id="period" onchange="loadAll()">
                <option value="7">Last 7 Days</option>
                <option value="30" selected>Last 30 Days</option>
                <option value="90">Last 90 Days</option>
                <option value="365">Last Year</option>
            </select>
            <button class="btn btn-primary" id="refreshBtn" onclick="loadAll()">Refresh</button>
        </div>

        <!-- Export Section - ADMIN ONLY -->
        @if(auth()->user()->role === 'admin')
        <div class="filters" style="background: #f0f9ff; border: 1px solid #bae6fd;">
            <label><strong>📥 Export Reports (Admin Only):</strong></label>
            <input type="date" id="exportStart" value="{{ now()->subDays(30)->format('Y-m-d') }}">
            <span>to</span>
            <input type="date" id="exportEnd" value="{{ now()->format('Y-m-d') }}">
            <button class="btn btn-primary" onclick="exportRevenue()" style="background: #667eea;">💰 Revenue</button>
            <button class="btn btn-primary" onclick="exportCustomerLTV()" style="background: #764ba2;">👥 Customer LTV</button>
            <button class="btn btn-primary" onclick="exportProductSales()" style="background: #10b981;">📦 Product Sales</button>
        </div>
        @endif

        <!-- KPI Cards -->
        <div class="metrics-grid">
            <div class="metric-card">
                <div class="metric-label">Total Revenue</div>
                <div class="metric-value" id="kpiRevenue">-</div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Total Orders</div>
                <div class="metric-value" id="kpiOrders">-</div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Avg Order Value</div>
                <div class="metric-value" id="kpiAOV">-</div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Unique Customers</div>
                <div class="metric-value" id="kpiCustomers">-</div>
            </div>
        </div>

        <!-- Charts -->
        <div class="charts-grid">
            <div class="chart-card">
                <h3>📈 Revenue Over Time</h3>
                <div class="chart-container">
                    <canvas id="chartRevenue"></canvas>
                </div>
            </div>
            <div class="chart-card">
                <h3>📊 Category-wise Revenue</h3>
                <div class="chart-container">
                    <canvas id="chartCategory"></canvas>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card">
                <h3>🥧 Payment Method Split</h3>
                <div class="chart-container">
                    <canvas id="chartPayment"></canvas>
                </div>
            </div>
            <!--
            <div class="chart-card">
                <h3>📊 Monthly Revenue</h3>
                <div class="chart-container">
                    <canvas id="chartMonthly"></canvas>
                </div>
            </div> -->
        </div>

        <!-- Products Table 
        <div class="table-card">
            <h3>📦 Top 10 Products <button class="load-btn" onclick="loadProducts()">Load</button></h3>
            <table>
                <thead><tr><th>Product</th><th>Category</th><th class="text-right">Units</th><th class="text-right">Revenue</th></tr></thead>
                <tbody id="tableProducts"><tr><td colspan="4" class="loading-row">Click Load to see data</td></tr></tbody>
            </table>
        </div>-->

        <!-- Customers Table -->
        <div class="table-card">
            <h3>🏆 Top 10 Customers <button class="load-btn" onclick="loadCustomers()">Load</button></h3>
            <table>
                <thead><tr><th>Customer</th><th>Orders</th><th class="text-right">Revenue</th></tr></thead>
                <tbody id="tableCustomers"><tr><td colspan="3" class="loading-row">Click Load to see data</td></tr></tbody>
            </table>
        </div>

        <!-- ==================== CUSTOMER ANALYTICS ==================== -->
        <div style="background: linear-gradient(135deg, #764ba2 0%, #667eea 100%); color: white; padding: 1rem; border-radius: 8px; margin: 2rem 0 1rem 0;">
            <h2 style="margin: 0; font-size: 1.3rem;">👥 Customer Analytics</h2>
        </div>

        <div class="charts-grid">
            <!-- New vs Returning Customers -->
            <div class="chart-card">
                <h3>🔄 New vs Returning Customers</h3>
                <div class="chart-container">
                    <canvas id="chartNewVsReturning"></canvas>
                </div>
            </div>
            <!-- Top 10 Customers by LTV -->
            <div class="table-card">
                <h3>💎 Top 10 Customers by Lifetime Value <button class="load-btn" onclick="loadCustomerLTV()">Load</button></h3>
                <table>
                    <thead><tr><th>Customer</th><th>Type</th><th>Orders</th><th class="text-right">LTV</th></tr></thead>
                    <tbody id="tableCustomerLTV"><tr><td colspan="4" class="loading-row">Click Load to see data</td></tr></tbody>
                </table>
            </div>
        </div>

        <!-- Customer Retention Rate -->
        <div class="chart-card" style="margin-bottom: 1.5rem;">
            <h3>📈 Customer Retention Rate (Monthly)</h3>
            <div class="chart-container">
                <canvas id="chartRetention"></canvas>
            </div>
        </div>

        <!-- ==================== PRODUCT ANALYSIS ==================== -->
        <div style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; padding: 1rem; border-radius: 8px; margin: 2rem 0 1rem 0;">
            <h2 style="margin: 0; font-size: 1.3rem;">📦 Product Analysis</h2>
        </div>

        <div class="charts-grid">
            <!-- Top Selling Products -->
            <div class="table-card">
                <h3>🔥 Top Selling Products <button class="load-btn" onclick="loadTopSellingProducts()">Load</button></h3>
                <table>
                    <thead><tr><th>Product</th><th>Category</th><th class="text-right">Units Sold</th><th class="text-right">Revenue</th></tr></thead>
                    <tbody id="tableTopSelling"><tr><td colspan="4" class="loading-row">Click Load to see data</td></tr></tbody>
                </table>
            </div>
            <!-- Category Wise Revenue -->
            <div class="chart-card">
                <h3>📊 Category Wise Revenue Share</h3>
                <div class="chart-container">
                    <canvas id="chartCategoryShare"></canvas>
                </div>
            </div>
        </div>

        <!-- Products with Declining Sales -->
        <div class="table-card">
            <h3>📉 Products with Declining Sales (Last 3 Months) <button class="load-btn" onclick="loadDecliningProducts()">Load</button></h3>
            <table>
                <thead><tr><th>Product</th><th>Previous Sales</th><th>Current Sales</th><th class="text-right">Change %</th></tr></thead>
                <tbody id="tableDeclining"><tr><td colspan="4" class="loading-row">Click Load to see data</td></tr></tbody>
            </table>
        </div>
    </div>

    <script>
        const charts = {};
        const fmtCurrency = (v) => '₹' + new Intl.NumberFormat('en-IN').format(Math.round(v));
        const fmtNumber = (v) => new Intl.NumberFormat('en-IN').format(v);
        
        function getDays() { return document.getElementById('period').value; }
        
        function setBtnLoading(loading) {
            const btn = document.getElementById('refreshBtn');
            if (btn) {
                btn.disabled = loading;
                btn.textContent = loading ? 'Loading...' : 'Refresh';
            }
        }
        
        async function loadAll() {
            setBtnLoading(true);
            const days = getDays();
            
            try {
                // Load Summary
                const res1 = await fetch(`/analytics/data/summary?days=${days}`);
                const data1 = await res1.json();
                
                if (data1.success) {
                    const s = data1.data.summary;
                    document.getElementById('kpiRevenue').textContent = fmtCurrency(s.total_revenue);
                    document.getElementById('kpiOrders').textContent = fmtNumber(s.total_orders);
                    document.getElementById('kpiAOV').textContent = fmtCurrency(s.avg_order_value);
                    document.getElementById('kpiCustomers').textContent = fmtNumber(s.total_customers);
                    
                    // Revenue Chart
                    console.log('Daily trend data:', data1.data.daily_trend);
                    if (data1.data.daily_trend && data1.data.daily_trend.length > 0) {
                        const labels = data1.data.daily_trend.map(d => d.date);
                        const values = data1.data.daily_trend.map(d => parseFloat(d.revenue) || 0);
                        console.log('Chart labels:', labels);
                        console.log('Chart values:', values);
                        
                        newChart('chartRevenue', 'line', {
                            labels: labels,
                            datasets: [{
                                label: 'Revenue (₹)',
                                data: values,
                                borderColor: '#667eea',
                                backgroundColor: 'rgba(102,126,234,0.1)',
                                fill: true,
                                tension: 0.3,
                                pointRadius: 4,
                                pointBackgroundColor: '#667eea',
                                pointBorderColor: '#fff',
                                pointBorderWidth: 2
                            }]
                        });
                    } else {
                        console.log('No daily trend data available');
                    }
                }
                
                // Load Categories
                const res2 = await fetch(`/analytics/data/products?days=${days}&limit=8`);
                const data2 = await res2.json();
                
                if (data2.success) {
                    const cats = data2.data.category_share.slice(0, 8);
                    newChart('chartCategory', 'bar', {
                        labels: cats.map(c => c.category_name),
                        datasets: [{
                            label: 'Revenue',
                            data: cats.map(c => parseFloat(c.revenue) || 0),
                            backgroundColor: ['#667eea', '#764ba2', '#f093fb', '#f5576c', '#4facfe', '#00f2fe', '#43e97b', '#fa709a']
                        }]
                    });
                }
                
                // Load Payments
                const res3 = await fetch(`/analytics/data/revenue?days=${days}`);
                const data3 = await res3.json();
                
                if (data3.success && data3.data.payment_methods) {
                    const p = data3.data.payment_methods;
                    newChart('chartPayment', 'pie', {
                        labels: p.map(x => x.payment_method.replace('_', ' ').toUpperCase()),
                        datasets: [{
                            data: p.map(x => parseFloat(x.total_revenue) || 0),
                            backgroundColor: ['#667eea', '#764ba2', '#f093fb', '#f5576c', '#4facfe']
                        }]
                    });
                }
                
                // Load Monthly
                if (data1.success && data1.data.monthly_breakdown) {
                    const m = data1.data.monthly_breakdown;
                    newChart('chartMonthly', 'bar', {
                        labels: m.map(x => x.month),
                        datasets: [{
                            label: 'Revenue',
                            data: m.map(x => parseFloat(x.revenue) || 0),
                            backgroundColor: '#10b981'
                        }]
                    });
                }
                
            } catch (e) {
                console.error('Error:', e);
            } finally {
                setBtnLoading(false);
            }
            
            // Load Customer Analytics & Product Analysis (in background)
            loadCustomerAnalytics();
            loadProductAnalysis();
        }
        
        async function loadProducts() {
            try {
                const res = await fetch(`/analytics/data/products?days=${getDays()}&limit=10`);
                const data = await res.json();
                
                if (data.success) {
                    const rows = data.data.top_selling.slice(0, 10).map(p => 
                        `<tr><td>${p.product_name}</td><td>${p.category_name || '-'}</td><td class="text-right">${fmtNumber(p.units_sold)}</td><td class="text-right">${fmtCurrency(p.revenue)}</td></tr>`
                    ).join('');
                    document.getElementById('tableProducts').innerHTML = rows;
                }
            } catch (e) { console.error('Products error:', e); }
        }
        
        async function loadCustomers() {
            try {
                const res = await fetch(`/analytics/data/customers?days=${getDays()}&limit=10`);
                const data = await res.json();
                
                if (data.success) {
                    const rows = data.data.top_ltv_customers.slice(0, 10).map(c => 
                        `<tr><td>${c.first_name} ${c.last_name}</td><td>${fmtNumber(c.total_orders)}</td><td class="text-right">${fmtCurrency(c.lifetime_value)}</td></tr>`
                    ).join('');
                    document.getElementById('tableCustomers').innerHTML = rows;
                }
            } catch (e) { console.error('Customers error:', e); }
        }
        
        // ==================== CUSTOMER ANALYTICS FUNCTIONS ====================
        
        async function loadCustomerAnalytics() {
            const days = getDays();
            
            // Load New vs Returning
            try {
                const res = await fetch(`/analytics/data/customers?days=${days}`);
                const data = await res.json();
                
                if (data.success && data.data.new_vs_returning) {
                    const nvr = data.data.new_vs_returning;
                    newChart('chartNewVsReturning', 'doughnut', {
                        labels: ['New Customers', 'Returning Customers'],
                        datasets: [{
                            data: [nvr.new_customers, nvr.returning_customers],
                            backgroundColor: ['#10b981', '#667eea']
                        }]
                    });
                }
                
                // Load Retention Rate
                if (data.success && data.data.retention_rate) {
                    const ret = data.data.retention_rate;
                    newChart('chartRetention', 'line', {
                        labels: ret.map(r => r.month),
                        datasets: [{
                            label: 'Retention Rate %',
                            data: ret.map(r => r.retention_rate),
                            borderColor: '#764ba2',
                            backgroundColor: 'rgba(118,75,162,0.1)',
                            fill: true,
                            tension: 0.3
                        }]
                    });
                }
            } catch (e) { console.error('Customer analytics error:', e); }
        }
        
        async function loadCustomerLTV() {
            try {
                const res = await fetch(`/analytics/data/customers?days=${getDays()}&limit=10`);
                const data = await res.json();
                
                if (data.success && data.data.top_ltv_customers) {
                    const rows = data.data.top_ltv_customers.slice(0, 10).map(c => 
                        `<tr><td>${c.first_name} ${c.last_name}</td><td>${c.customer_type}</td><td>${fmtNumber(c.total_orders)}</td><td class="text-right">${fmtCurrency(c.lifetime_value)}</td></tr>`
                    ).join('');
                    document.getElementById('tableCustomerLTV').innerHTML = rows;
                }
            } catch (e) { console.error('Customer LTV error:', e); }
        }
        
        // ==================== PRODUCT ANALYSIS FUNCTIONS ====================
        
        async function loadProductAnalysis() {
            const days = getDays();
            
            // Load Category Share Pie Chart
            try {
                const res = await fetch(`/analytics/data/products?days=${days}`);
                const data = await res.json();
                
                if (data.success && data.data.category_share) {
                    const cats = data.data.category_share.slice(0, 10);
                    newChart('chartCategoryShare', 'pie', {
                        labels: cats.map(c => c.category_name),
                        datasets: [{
                            data: cats.map(c => parseFloat(c.revenue) || 0),
                            backgroundColor: ['#667eea', '#764ba2', '#f093fb', '#f5576c', '#4facfe', '#00f2fe', '#43e97b', '#fa709a', '#fbbf24', '#ef4444']
                        }]
                    });
                }
            } catch (e) { console.error('Product analysis error:', e); }
        }
        
        async function loadTopSellingProducts() {
            try {
                const res = await fetch(`/analytics/data/products?days=${getDays()}&limit=10`);
                const data = await res.json();
                
                if (data.success && data.data.top_selling) {
                    const rows = data.data.top_selling.slice(0, 10).map(p => 
                        `<tr><td>${p.product_name}</td><td>${p.category_name || '-'}</td><td class="text-right">${fmtNumber(p.units_sold)}</td><td class="text-right">${fmtCurrency(p.revenue)}</td></tr>`
                    ).join('');
                    document.getElementById('tableTopSelling').innerHTML = rows;
                }
            } catch (e) { console.error('Top selling error:', e); }
        }
        
        async function loadDecliningProducts() {
            try {
                const res = await fetch(`/analytics/data/products?days=${getDays()}`);
                const data = await res.json();
                
                if (data.success && data.data.declining_sales) {
                    const rows = data.data.declining_sales.slice(0, 10).map(p => 
                        `<tr><td>${p.product_name}</td><td>${fmtNumber(p.previous_units)}</td><td>${fmtNumber(p.current_units)}</td><td class="text-right" style="color:#ef4444;">${p.units_change_percent}%</td></tr>`
                    ).join('');
                    document.getElementById('tableDeclining').innerHTML = rows;
                } else {
                    document.getElementById('tableDeclining').innerHTML = '<tr><td colspan="4" class="loading-row">No declining products found</td></tr>';
                }
            } catch (e) { console.error('Declining products error:', e); }
        }
        
        function newChart(id, type, data) {
            const ctx = document.getElementById(id);
            if (!ctx) return;
            
            if (charts[id]) charts[id].destroy();
            
            charts[id] = new Chart(ctx, {
                type: type,
                data: data,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: type !== 'bar' && type !== 'line' } }
                }
            });
        }
        
        function exportRevenue() {
            const s = document.getElementById('exportStart').value;
            const e = document.getElementById('exportEnd').value;
            window.location.href = `/analytics/export?type=revenue&start_date=${s}&end_date=${e}`;
        }
        
        function exportCustomerLTV() {
            window.location.href = `/analytics/export?type=customer-ltv`;
        }
        
        function exportProductSales() {
            const s = document.getElementById('exportStart').value;
            const e = document.getElementById('exportEnd').value;
            window.location.href = `/analytics/export?type=product-sales&start_date=${s}&end_date=${e}`;
        }
        
        // Load on page load
        document.addEventListener('DOMContentLoaded', loadAll);
    </script>
</body>
</html>
