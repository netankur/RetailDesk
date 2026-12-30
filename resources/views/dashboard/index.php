<div class="kpi-scroll-row mb-2" id="kpiCards">
    <div><div class="stat-card"><div class="stat-label">Today's Sales</div><div class="stat-value text-primary" id="kpiSales">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Today's Invoices</div><div class="stat-value" id="kpiInvoices">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Gross Profit (Today)</div><div class="stat-value text-success" id="kpiProfit">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Today's Purchases</div><div class="stat-value" id="kpiPurchases">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Low Stock</div><div class="stat-value text-warning" id="kpiLowStock">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Out of Stock</div><div class="stat-value text-danger" id="kpiOutStock">—</div></div></div>
</div>

<div class="row g-2 mb-2">
    <div class="col-lg-8">
        <div class="card-clean p-2 h-100">
            <h6 class="fw-semibold mb-2 small">Sales Trend (Last 14 Days)</h6>
            <canvas id="salesChart" height="95"></canvas>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card-clean p-2 h-100">
            <h6 class="fw-semibold mb-2 small">Business Overview</h6>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item d-flex justify-content-between px-0"><span>Total Products</span><strong id="ovProducts">—</strong></li>
                <li class="list-group-item d-flex justify-content-between px-0"><span>Total Stock Qty</span><strong id="ovStock">—</strong></li>
                <li class="list-group-item d-flex justify-content-between px-0"><span>Total Customers</span><strong id="ovCustomers">—</strong></li>
                <li class="list-group-item d-flex justify-content-between px-0"><span>Total Expenses</span><strong class="text-danger" id="ovExpenses">—</strong></li>
                <li class="list-group-item d-flex justify-content-between px-0"><span>Customer Outstanding</span><strong class="text-warning" id="ovCustDue">—</strong></li>
                <li class="list-group-item d-flex justify-content-between px-0"><span>Supplier Outstanding</span><strong class="text-danger" id="ovSupDue">—</strong></li>
            </ul>
        </div>
    </div>
</div>

<div class="row g-2">
    <div class="col-lg-7">
        <div class="card-clean p-2">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-semibold mb-0 small">Recent Sales</h6>
                <a href="/sales" class="small text-decoration-none">View all</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Invoice</th><th>Customer</th><th>Total</th><th>Status</th><th></th></tr></thead>
                    <tbody id="recentSalesBody"><tr><td colspan="5" class="text-muted text-center py-3">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card-clean p-2">
            <h6 class="fw-semibold mb-2 small">Low & Out-of-Stock Alerts</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Product</th><th>SKU</th><th class="text-end">Stock</th></tr></thead>
                    <tbody id="lowStockBody"><tr><td colspan="3" class="text-muted text-center py-3">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', async () => {
    try {
        const { data } = await apiFetch('/api/v1/dashboard');
        document.getElementById('kpiSales').textContent = fmtMoney(data.today_sales);
        document.getElementById('kpiInvoices').textContent = data.today_invoices;
        document.getElementById('kpiProfit').textContent = fmtMoney(data.estimated_gross_profit);
        document.getElementById('kpiPurchases').textContent = fmtMoney(data.today_purchases);
        document.getElementById('kpiLowStock').textContent = data.low_stock_count;
        document.getElementById('kpiOutStock').textContent = data.out_of_stock_count;

        document.getElementById('ovProducts').textContent = data.total_products;
        document.getElementById('ovStock').textContent = data.total_stock_qty;
        document.getElementById('ovCustomers').textContent = data.total_customers;
        document.getElementById('ovExpenses').textContent = fmtMoney(data.total_expenses);
        document.getElementById('ovCustDue').textContent = fmtMoney(data.customer_outstanding);
        document.getElementById('ovSupDue').textContent = fmtMoney(data.supplier_outstanding);

        const rsBody = document.getElementById('recentSalesBody');
        rsBody.innerHTML = data.recent_sales.length
            ? data.recent_sales.map(s => `<tr>
                <td class="fw-medium">${s.invoice_number}</td>
                <td>${s.customer_name}</td>
                <td>${fmtMoney(s.grand_total)}</td>
                <td><span class="badge bg-${s.payment_status === 'paid' ? 'success' : (s.payment_status === 'partial' ? 'warning' : 'danger')}">${s.payment_status}</span></td>
                <td><a href="/sales/${s.id}/invoice" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2"><i class="bi bi-printer"></i></a></td>
            </tr>`).join('')
            : '<tr><td colspan="5" class="text-muted text-center py-3">No sales yet. Create your first bill in POS!</td></tr>';

        const lsBody = document.getElementById('lowStockBody');
        lsBody.innerHTML = data.low_stock_items.length
            ? data.low_stock_items.map(p => `<tr>
                <td>${p.name}</td>
                <td class="text-muted">${p.sku}</td>
                <td class="text-end"><span class="badge bg-${Number(p.stock_qty) <= 0 ? 'danger' : 'warning'}">${p.stock_qty}</span></td>
            </tr>`).join('')
            : '<tr><td colspan="3" class="text-success text-center py-3">All products are well stocked!</td></tr>';

        const ctx = document.getElementById('salesChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: data.sales_chart.map(r => r.day),
                datasets: [{
                    label: 'Sales',
                    data: data.sales_chart.map(r => r.total),
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37,99,235,0.1)',
                    fill: true,
                    tension: 0.3,
                }],
            },
            options: { responsive: true, plugins: { legend: { display: false } } },
        });
    } catch (err) {
        toast('error', err.message);
    }
});
</script>
