<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Gross Sales</div><div class="stat-value text-primary" id="rpSales">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Cost of Goods Sold</div><div class="stat-value" id="rpCogs">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Gross Profit</div><div class="stat-value text-success" id="rpGross">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Estimated Net Profit</div><div class="stat-value text-info" id="rpNet">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select id="rpModule" class="form-select form-select-sm" style="width:auto">
                <option value="profit">Profit & Loss</option>
                <option value="sales">Sales</option>
                <option value="purchases">Purchases</option>
                <option value="inventory">Inventory</option>
                <option value="expenses">Expenses</option>
                <option value="payments">Payments</option>
                <option value="customers">Customers</option>
                <option value="suppliers">Suppliers</option>
            </select>
            <input type="date" id="rpFrom" class="form-control form-control-sm" style="width:auto">
            <input type="date" id="rpTo" class="form-control form-control-sm" style="width:auto">
            <button class="btn btn-sm btn-primary" onclick="loadModuleReport()"><i class="bi bi-funnel me-1"></i>Apply</button>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-danger" onclick="exportReport('pdf')"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</button>
            <button class="btn btn-sm btn-outline-success" onclick="exportReport('excel')"><i class="bi bi-file-earmark-excel me-1"></i>Excel</button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light" id="rpHead"></thead>
            <tbody id="rpBody"><tr><td class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<script>
function initDates() {
    const now = new Date();
    const first = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().slice(0, 10);
    const today = now.toISOString().slice(0, 10);
    document.getElementById('rpFrom').value = first;
    document.getElementById('rpTo').value = today;
}

async function loadProfitCards() {
    const from = document.getElementById('rpFrom').value;
    const to = document.getElementById('rpTo').value;
    const { data } = await apiFetch(`/api/v1/reports/profit?from=${from}&to=${to}`);
    document.getElementById('rpSales').textContent = fmtMoney(data.gross_sales);
    document.getElementById('rpCogs').textContent = fmtMoney(data.cost_of_goods_sold);
    document.getElementById('rpGross').textContent = fmtMoney(data.gross_profit);
    document.getElementById('rpNet').textContent = fmtMoney(data.estimated_net_profit);
}

async function loadModuleReport() {
    const mod = document.getElementById('rpModule').value;
    const from = document.getElementById('rpFrom').value;
    const to = document.getElementById('rpTo').value;
    loadProfitCards();
    const { data } = await apiFetch(`/api/v1/reports/module?module=${mod}&from=${from}&to=${to}`);
    document.getElementById('rpHead').innerHTML = '<tr>' + data.columns.map(c => `<th>${c}</th>`).join('') + '</tr>';
    document.getElementById('rpBody').innerHTML = data.rows.length
        ? data.rows.map(r => '<tr>' + r.map(v => `<td>${v ?? '—'}</td>`).join('') + '</tr>').join('')
        : `<tr><td colspan="${data.columns.length}" class="text-center py-4 text-muted">No records found for this period.</td></tr>`;
}

function exportReport(format) {
    const mod = document.getElementById('rpModule').value;
    const from = document.getElementById('rpFrom').value;
    const to = document.getElementById('rpTo').value;
    window.open(`/api/v1/reports/export?module=${mod}&format=${format}&from=${from}&to=${to}`, '_blank');
}

document.getElementById('rpModule').addEventListener('change', loadModuleReport);
document.addEventListener('DOMContentLoaded', () => {
    initDates();
    loadModuleReport();
});
</script>
