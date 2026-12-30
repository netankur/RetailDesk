<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Stock Valuation</div><div class="stat-value text-primary" id="stockVal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Total Products</div><div class="stat-value" id="invTotalProd">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Low Stock</div><div class="stat-value text-warning" id="invLow">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Out of Stock</div><div class="stat-value text-danger" id="invOut">—</div></div></div>
</div>

<div class="row g-2">
    <div class="col-12">
        <div class="card-clean p-2">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="d-flex gap-2">
                    <input type="text" id="invSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search product or SKU...">
                    <select id="invFilter" class="form-select form-select-sm" style="width:auto">
                        <option value="all">All Stock</option>
                        <option value="low">Low Stock</option>
                        <option value="out">Out of Stock</option>
                    </select>
                </div>
                <?php if (\App\Services\AuthService::hasPermission('inventory.adjust', $user)): ?>
                <button class="btn btn-sm btn-primary" onclick="openAdjModal()"><i class="bi bi-sliders me-1"></i>Adjust Stock</button>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Product</th><th>SKU</th><th>Category</th><th class="text-end">Stock</th><th class="text-end">Cost Price</th><th class="text-end">Value</th></tr></thead>
                    <tbody id="invBody"><tr><td colspan="6" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card-clean p-2">
            <h6 class="fw-semibold mb-2 small">Recent Stock Movements</h6>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Time</th><th>Product</th><th>Type</th><th class="text-end">Qty</th><th class="text-end">Before → After</th><th>Notes</th></tr></thead>
                    <tbody id="movBody"><tr><td colspan="6" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="adjModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="adjForm">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Manual Stock Adjustment</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small">Product *</label><select name="product_id" id="adjProd" class="form-select form-select-sm" required></select></div>
                <div class="col-md-6"><label class="form-label small">Adjustment Type *</label><select name="type" class="form-select form-select-sm"><option value="in">Stock In (+)</option><option value="out">Stock Out (-)</option></select></div>
                <div class="col-md-6"><label class="form-label small">Quantity *</label><input type="number" step="0.001" min="0.001" name="quantity" class="form-control form-control-sm" required></div>
                <div class="col-12"><label class="form-label small">Notes</label><input name="notes" class="form-control form-control-sm" placeholder="Reason for adjustment"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-sm btn-primary">Save Adjustment</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="invDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="invDetailTitle">Inventory Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="invDetailBody">Loading...</div>
        </div>
    </div>
</div>

<script>
let invItems = [];
let adjModal;

function renderInv() {
    const q = document.getElementById('invSearch').value.trim().toLowerCase();
    const f = document.getElementById('invFilter').value;
    const filtered = invItems.filter(i => {
        const qty = Number(i.quantity);
        const min = Number(i.min_stock_alert || 5);
        const matchF = f === 'all' || (f === 'out' && qty <= 0) || (f === 'low' && qty > 0 && qty <= min);
        const matchQ = !q || i.name.toLowerCase().includes(q) || i.sku.toLowerCase().includes(q);
        return matchF && matchQ;
    });

    document.getElementById('invBody').innerHTML = filtered.length ? filtered.map(i => {
        const qty = Number(i.quantity);
        const min = Number(i.min_stock_alert || 5);
        const badge = qty <= 0 ? 'danger' : (qty <= min ? 'warning' : 'success');
        return `<tr style="cursor:pointer" onclick="viewInvItem(${i.id})">
            <td class="fw-medium text-primary">${i.name}</td>
            <td class="text-muted">${i.sku}</td>
            <td>${i.category_name || '—'}</td>
            <td class="text-end"><span class="badge bg-${badge}">${i.quantity} ${i.unit}</span></td>
            <td class="text-end">${fmtMoney(i.purchase_price)}</td>
            <td class="text-end fw-semibold">${fmtMoney(i.stock_value)}</td>
        </tr>`;
    }).join('') : '<tr><td colspan="6" class="text-center py-4 text-muted">No matching items.</td></tr>';
}

async function viewInvItem(id) {
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('invDetailModal'));
    document.getElementById('invDetailBody').innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
    modal.show();
    try {
        const { data: p } = await apiFetch('/api/v1/products/' + id);
        document.getElementById('invDetailTitle').textContent = p.name;
        document.getElementById('invDetailBody').innerHTML = `
            <div class="row g-2 mb-2">
                <div class="col-6 col-sm-4"><strong>SKU:</strong> ${p.sku}</div>
                <div class="col-6 col-sm-4"><strong>Category:</strong> ${p.category_name || '—'}</div>
                <div class="col-6 col-sm-4"><strong>Current Stock:</strong> ${p.stock_qty} ${p.unit}</div>
                <div class="col-6 col-sm-4"><strong>Cost Price:</strong> ${fmtMoney(p.purchase_price)}</div>
                <div class="col-6 col-sm-4"><strong>Selling Price:</strong> ${fmtMoney(p.selling_price)}</div>
                <div class="col-6 col-sm-4"><strong>Min Alert:</strong> ${p.min_stock_alert}</div>
            </div>
            <hr class="my-2">
            <h6 class="fw-semibold small mb-1">Stock Movements</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Type</th><th class="text-end">Qty</th><th class="text-end">Before → After</th><th>Notes</th></tr></thead>
                    <tbody>${(p.stock_history || []).length ? p.stock_history.map(s => `<tr><td>${s.created_at}</td><td><span class="badge bg-light text-dark border">${s.movement_type}</span></td><td class="text-end">${s.quantity}</td><td class="text-end">${s.before_quantity} → ${s.after_quantity}</td><td>${s.notes || '—'}</td></tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted">No stock movements</td></tr>'}</tbody>
                </table>
            </div>
        `;
    } catch (err) { toast('error', err.message); }
}

async function loadInventory() {
    const [inv, mov] = await Promise.all([apiFetch('/api/v1/inventory'), apiFetch('/api/v1/inventory/movements')]);
    invItems = inv.data.items;
    document.getElementById('stockVal').textContent = fmtMoney(inv.data.total_valuation);
    document.getElementById('invTotalProd').textContent = invItems.length;
    document.getElementById('invLow').textContent = invItems.filter(i => Number(i.quantity) > 0 && Number(i.quantity) <= Number(i.min_stock_alert || 5)).length;
    document.getElementById('invOut').textContent = invItems.filter(i => Number(i.quantity) <= 0).length;
    document.getElementById('adjProd').innerHTML = invItems.map(i => `<option value="${i.id}">${i.name} (${i.quantity} ${i.unit})</option>`).join('');
    renderInv();

    document.getElementById('movBody').innerHTML = mov.data.slice(0, 30).map(m => `
        <tr><td>${m.created_at}</td><td>${m.product_name}</td><td><span class="badge bg-light text-dark border">${m.movement_type}</span></td>
        <td class="text-end">${m.quantity}</td><td class="text-end">${m.before_quantity} → ${m.after_quantity}</td><td>${m.notes || ''}</td></tr>
    `).join('');
}

function openAdjModal() {
    document.getElementById('adjForm').reset();
    adjModal.show();
}

document.getElementById('adjForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    try {
        await apiFetch('/api/v1/inventory/adjustment', { method: 'POST', body: JSON.stringify(fd) });
        adjModal.hide();
        toast('success', 'Stock adjusted');
        loadInventory();
    } catch (err) { toast('error', err.message); }
});

document.getElementById('invSearch').addEventListener('input', renderInv);
document.getElementById('invFilter').addEventListener('change', renderInv);
document.addEventListener('DOMContentLoaded', () => {
    adjModal = new bootstrap.Modal(document.getElementById('adjModal'));
    loadInventory();
});
</script>
