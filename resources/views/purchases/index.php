<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Purchases</div><div class="stat-value text-primary" id="purCount">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Amount</div><div class="stat-value" id="purTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Paid</div><div class="stat-value text-success" id="purPaid">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Due</div><div class="stat-value text-danger" id="purDue">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="purSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search invoice or supplier...">
            <select id="purStatusFilter" class="form-select form-select-sm" style="width:auto">
                <option value="">All Status</option>
                <option value="paid">Paid</option>
                <option value="partial">Partial</option>
                <option value="unpaid">Unpaid</option>
            </select>
        </div>
        <?php if (\App\Services\AuthService::hasPermission('purchases.manage', $user)): ?>
        <button class="btn btn-sm btn-primary" onclick="openPurModal()"><i class="bi bi-plus-lg me-1"></i>New Purchase</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr><th>Invoice #</th><th>Date</th><th>Supplier</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Due</th><th>Status</th></tr>
            </thead>
            <tbody id="purBody"><tr><td colspan="7" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="purModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="purForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">New Purchase Invoice</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-md-5">
                    <label class="form-label small">Supplier *</label>
                    <select name="supplier_id" id="purSupplier" class="form-select form-select-sm" required></select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Purchase Date *</label>
                    <input type="date" name="purchase_date" id="purDate" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Supplier Inv #</label>
                    <input name="supplier_invoice_no" class="form-control form-control-sm" placeholder="Optional">
                </div>

                <div class="col-12 mt-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Items *</label>
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" onclick="addPurRow()"><i class="bi bi-plus"></i> Add Item</button>
                    </div>
                    <div id="purItemsWrap" class="border rounded p-2 bg-light"></div>
                </div>

                <div class="col-md-4">
                    <label class="form-label small">Paid Amount</label>
                    <input type="number" step="0.01" min="0" name="paid_amount" id="purPaidInput" class="form-control form-control-sm" value="0">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Payment Method</label>
                    <select name="payment_method" class="form-select form-select-sm">
                        <option value="Cash">Cash</option>
                        <option value="UPI">UPI</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Card">Card</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Estimated Total</label>
                    <input type="text" id="purEstTotal" class="form-control form-control-sm bg-light fw-bold" readonly value="₹0.00">
                </div>
                <div class="col-12">
                    <label class="form-label small">Notes</label>
                    <input name="notes" class="form-control form-control-sm">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-sm btn-primary">Confirm Purchase & Update Stock</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="purDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="purDetailTitle">Purchase Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="purDetailBody">Loading...</div>
        </div>
    </div>
</div>

<script>
let purCache = [];
let purProducts = [];
let purModal;

function renderPurchases() {
    const q = document.getElementById('purSearch').value.trim().toLowerCase();
    const st = document.getElementById('purStatusFilter').value;
    const filtered = purCache.filter(p => {
        const matchSt = !st || p.payment_status === st;
        const matchQ = !q || p.invoice_number.toLowerCase().includes(q) || (p.supplier_name || '').toLowerCase().includes(q);
        return matchSt && matchQ;
    });

    let sumTot = 0, sumPaid = 0, sumDue = 0;
    purCache.forEach(p => {
        sumTot += Number(p.grand_total || 0);
        sumPaid += Number(p.paid_amount || 0);
        sumDue += Number(p.due_amount || 0);
    });
    document.getElementById('purCount').textContent = purCache.length;
    document.getElementById('purTotal').textContent = fmtMoney(sumTot);
    document.getElementById('purPaid').textContent = fmtMoney(sumPaid);
    document.getElementById('purDue').textContent = fmtMoney(sumDue);

    document.getElementById('purBody').innerHTML = filtered.length ? filtered.map(p => `
        <tr style="cursor:pointer" onclick="viewPurchase(${p.id})">
            <td class="fw-semibold text-primary">${p.invoice_number}</td>
            <td>${p.purchase_date}</td>
            <td>${p.supplier_name}</td>
            <td class="text-end fw-semibold">${fmtMoney(p.grand_total)}</td>
            <td class="text-end text-success">${fmtMoney(p.paid_amount)}</td>
            <td class="text-end text-danger">${fmtMoney(p.due_amount)}</td>
            <td><span class="badge bg-${p.payment_status === 'paid' ? 'success' : (p.payment_status === 'partial' ? 'warning' : 'danger')}">${p.payment_status}</span></td>
        </tr>
    `).join('') : '<tr><td colspan="7" class="text-center py-4 text-muted">No purchases found.</td></tr>';
}

async function viewPurchase(id) {
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('purDetailModal'));
    document.getElementById('purDetailBody').innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
    modal.show();
    try {
        const { data: p } = await apiFetch('/api/v1/purchases/' + id);
        document.getElementById('purDetailTitle').textContent = `Purchase ${p.invoice_number}`;
        document.getElementById('purDetailBody').innerHTML = `
            <div class="row g-2 mb-2">
                <div class="col-6"><strong>Supplier:</strong> ${p.supplier_name}</div>
                <div class="col-6"><strong>Date:</strong> ${p.purchase_date}</div>
                <div class="col-6"><strong>Status:</strong> <span class="badge bg-${p.payment_status === 'paid' ? 'success' : 'warning'}">${p.payment_status}</span></div>
                <div class="col-6"><strong>Supplier Inv #:</strong> ${p.supplier_invoice_no || '—'}</div>
            </div>
            <div class="table-responsive mb-2">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Tax</th><th class="text-end">Total</th></tr></thead>
                    <tbody>${p.items.map(i => `<tr><td>${i.product_name} (${i.sku})</td><td class="text-end">${i.quantity}</td><td class="text-end">${fmtMoney(i.unit_price)}</td><td class="text-end">${fmtMoney(i.tax_amount)}</td><td class="text-end fw-semibold">${fmtMoney(i.line_total)}</td></tr>`).join('')}</tbody>
                </table>
            </div>
            <div class="row g-2 border-top pt-2 mt-1 fw-semibold">
                <div class="col-6 col-sm-4">Subtotal: ${fmtMoney(p.subtotal)}</div>
                <div class="col-6 col-sm-4">Tax: ${fmtMoney(p.tax_amount)}</div>
                <div class="col-6 col-sm-4 text-primary">Total: ${fmtMoney(p.grand_total)}</div>
                <div class="col-6 col-sm-4 text-success">Paid: ${fmtMoney(p.paid_amount)}</div>
                <div class="col-6 col-sm-4 text-danger">Due: ${fmtMoney(p.due_amount)}</div>
            </div>
        `;
    } catch (err) { toast('error', err.message); }
}

async function loadPurchases() {
    const { data } = await apiFetch('/api/v1/purchases');
    purCache = data;
    renderPurchases();
}

function addPurRow() {
    const opts = purProducts.map(p => `<option value="${p.id}" data-rate="${p.purchase_price}">${p.name} (${p.sku})</option>`).join('');
    const row = document.createElement('div');
    row.className = 'row g-1 align-items-center mb-1 pur-item-row';
    row.innerHTML = `
        <div class="col-5"><select class="form-select form-select-sm pur-prod" onchange="onPurProdChange(this)">${opts}</select></div>
        <div class="col-3"><input type="number" step="0.001" min="0.001" class="form-control form-control-sm pur-qty" value="1" oninput="calcPurTotal()" placeholder="Qty"></div>
        <div class="col-3"><input type="number" step="0.01" min="0" class="form-control form-control-sm pur-rate" value="${purProducts[0]?.purchase_price || 0}" oninput="calcPurTotal()" placeholder="Rate"></div>
        <div class="col-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="this.closest('.pur-item-row').remove();calcPurTotal()"><i class="bi bi-x"></i></button></div>
    `;
    document.getElementById('purItemsWrap').appendChild(row);
    calcPurTotal();
}

function onPurProdChange(sel) {
    const rate = sel.selectedOptions[0]?.dataset.rate || 0;
    sel.closest('.pur-item-row').querySelector('.pur-rate').value = rate;
    calcPurTotal();
}

function calcPurTotal() {
    let tot = 0;
    document.querySelectorAll('.pur-item-row').forEach(r => {
        const q = Number(r.querySelector('.pur-qty').value || 0);
        const rate = Number(r.querySelector('.pur-rate').value || 0);
        tot += q * rate;
    });
    document.getElementById('purEstTotal').value = fmtMoney(tot);
}

function openPurModal() {
    document.getElementById('purForm').reset();
    document.getElementById('purDate').value = new Date().toISOString().slice(0, 10);
    document.getElementById('purItemsWrap').innerHTML = '';
    addPurRow();
    purModal.show();
}

document.getElementById('purForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const items = [];
    document.querySelectorAll('.pur-item-row').forEach(r => {
        items.push({
            product_id: Number(r.querySelector('.pur-prod').value),
            quantity: Number(r.querySelector('.pur-qty').value),
            unit_price: Number(r.querySelector('.pur-rate').value),
        });
    });
    if (!items.length) return toast('warning', 'Add at least one item');
    try {
        await apiFetch('/api/v1/purchases', {
            method: 'POST',
            body: JSON.stringify({ ...fd, items }),
        });
        purModal.hide();
        toast('success', 'Purchase recorded & stock updated');
        loadPurchases();
    } catch (err) { toast('error', err.message); }
});

document.getElementById('purSearch').addEventListener('input', renderPurchases);
document.getElementById('purStatusFilter').addEventListener('change', renderPurchases);

document.addEventListener('DOMContentLoaded', async () => {
    purModal = new bootstrap.Modal(document.getElementById('purModal'));
    const [sRes, pRes] = await Promise.all([apiFetch('/api/v1/suppliers'), apiFetch('/api/v1/products?per_page=100&active=1')]);
    document.getElementById('purSupplier').innerHTML = sRes.data.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
    purProducts = pRes.data;
    loadPurchases();
});
</script>
