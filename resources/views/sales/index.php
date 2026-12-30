<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Invoices</div><div class="stat-value text-primary" id="slCount">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Sales</div><div class="stat-value" id="slTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Paid</div><div class="stat-value text-success" id="slPaid">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Due</div><div class="stat-value text-danger" id="slDue">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="salesSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search invoice or customer...">
            <select id="salesStatusFilter" class="form-select form-select-sm" style="width:auto">
                <option value="">All Status</option>
                <option value="paid">Paid</option>
                <option value="partial">Partial</option>
                <option value="unpaid">Unpaid</option>
            </select>
        </div>
        <?php if (\App\Services\AuthService::hasPermission('sales.create', $user)): ?>
        <a href="/pos" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>New Sale</a>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th>Invoice #</th><th>Date</th><th>Customer</th><th>Cashier</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Due</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody id="salesBody"><tr><td colspan="9" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>
<div class="modal fade" id="saleDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="saleDetailTitle">Sale Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="saleDetailBody">Loading...</div>
        </div>
    </div>
</div>

<script>
let salesCache = [];
function renderSales() {
    const st = document.getElementById('salesStatusFilter').value;
    const filtered = salesCache.filter(s => !st || s.payment_status === st);

    let sumTot = 0, sumPaid = 0, sumDue = 0;
    salesCache.forEach(s => {
        sumTot += Number(s.grand_total || 0);
        sumPaid += Number(s.paid_amount || 0);
        sumDue += Number(s.due_amount || 0);
    });
    document.getElementById('slCount').textContent = salesCache.length;
    document.getElementById('slTotal').textContent = fmtMoney(sumTot);
    document.getElementById('slPaid').textContent = fmtMoney(sumPaid);
    document.getElementById('slDue').textContent = fmtMoney(sumDue);

    document.getElementById('salesBody').innerHTML = filtered.length ? filtered.map(s => `
        <tr style="cursor:pointer" onclick="viewSale(${s.id})">
            <td class="fw-semibold text-primary">${s.invoice_number}</td>
            <td>${s.sale_date}</td>
            <td>${s.customer_name}</td>
            <td>${s.cashier_name || '—'}</td>
            <td class="text-end fw-semibold">${fmtMoney(s.grand_total)}</td>
            <td class="text-end text-success">${fmtMoney(s.paid_amount)}</td>
            <td class="text-end text-danger">${fmtMoney(s.due_amount)}</td>
            <td><span class="badge bg-${s.payment_status === 'paid' ? 'success' : (s.payment_status === 'partial' ? 'warning' : 'danger')}">${s.payment_status}</span></td>
            <td class="text-end" onclick="event.stopPropagation()">
                <a href="/sales/${s.id}/invoice?format=a4" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-2" title="Print A4"><i class="bi bi-printer"></i></a>
                <a href="/sales/${s.id}/invoice?format=80mm" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2" title="80mm">80mm</a>
            </td>
        </tr>
    `).join('') : '<tr><td colspan="9" class="text-center py-4 text-muted">No sales found.</td></tr>';
}
async function viewSale(id) {
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('saleDetailModal'));
    document.getElementById('saleDetailBody').innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
    modal.show();
    try {
        const { data: s } = await apiFetch('/api/v1/sales/' + id);
        document.getElementById('saleDetailTitle').textContent = `Invoice ${s.invoice_number}`;
        document.getElementById('saleDetailBody').innerHTML = `
            <div class="row g-2 mb-2">
                <div class="col-6"><strong>Customer:</strong> ${s.customer_name}</div>
                <div class="col-6"><strong>Date:</strong> ${s.sale_date}</div>
                <div class="col-6"><strong>Cashier:</strong> ${s.cashier_name || '—'}</div>
                <div class="col-6"><strong>Status:</strong> <span class="badge bg-${s.payment_status === 'paid' ? 'success' : 'warning'}">${s.payment_status}</span></div>
            </div>
            <div class="table-responsive mb-2">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Tax</th><th class="text-end">Total</th></tr></thead>
                    <tbody>${(s.items || []).map(i => `<tr><td>${i.product_name}</td><td class="text-end">${i.quantity}</td><td class="text-end">${fmtMoney(i.unit_price)}</td><td class="text-end">${fmtMoney(i.tax_amount)}</td><td class="text-end fw-semibold">${fmtMoney(i.line_total)}</td></tr>`).join('')}</tbody>
                </table>
            </div>
            <div class="row g-2 border-top pt-2 mt-1 fw-semibold">
                <div class="col-6 col-sm-4">Subtotal: ${fmtMoney(s.subtotal)}</div>
                <div class="col-6 col-sm-4">Tax: ${fmtMoney(s.tax_amount)}</div>
                <div class="col-6 col-sm-4 text-primary">Total: ${fmtMoney(s.grand_total)}</div>
                <div class="col-6 col-sm-4 text-success">Paid: ${fmtMoney(s.paid_amount)}</div>
                <div class="col-6 col-sm-4 text-danger">Due: ${fmtMoney(s.due_amount)}</div>
            </div>
        `;
    } catch (err) { toast('error', err.message); }
}

async function loadSales() {
    const q = document.getElementById('salesSearch').value.trim();
    const { data } = await apiFetch('/api/v1/sales?search=' + encodeURIComponent(q));
    salesCache = data;
    renderSales();
}
document.getElementById('salesSearch').addEventListener('input', loadSales);
document.getElementById('salesStatusFilter').addEventListener('change', renderSales);
document.addEventListener('DOMContentLoaded', loadSales);
</script>
