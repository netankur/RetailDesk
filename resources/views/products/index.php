<div class="kpi-scroll-row mb-2">
    <div><div class="stat-card"><div class="stat-label">Total Products</div><div class="stat-value text-primary" id="prTotal">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Active</div><div class="stat-value text-success" id="prActive">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Low Stock</div><div class="stat-value text-warning" id="prLow">—</div></div></div>
    <div><div class="stat-card"><div class="stat-label">Out of Stock</div><div class="stat-value text-danger" id="prOut">—</div></div></div>
</div>

<div class="card-clean p-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex gap-2">
            <input type="text" id="prodSearch" class="form-control form-control-sm" style="max-width:220px" placeholder="Search name, SKU or barcode...">
            <select id="prodCatFilter" class="form-select form-select-sm" style="width:auto">
                <option value="0">All Categories</option>
            </select>
        </div>
        <?php if (\App\Services\AuthService::hasPermission('products.create', $user)): ?>
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#prodModal" onclick="document.getElementById('prodForm').reset();document.getElementById('prodId').value='';document.getElementById('prodModalTitle').textContent='Add Product';"><i class="bi bi-plus-lg me-1"></i>Add Product</button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th>Product</th><th>SKU / Barcode</th><th>Category</th><th class="text-end">Purchase</th><th class="text-end">Selling</th><th class="text-end">Stock</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody id="prodBody"><tr><td colspan="8" class="text-center py-4 text-muted">Loading...</td></tr></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="prodModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="prodForm">
            <div class="modal-header"><h6 class="modal-title fw-bold" id="prodModalTitle">Add Product</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <input type="hidden" name="id" id="prodId">
                <div class="col-md-6"><label class="form-label small">Product Name *</label><input name="name" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><label class="form-label small">SKU *</label><input name="sku" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><label class="form-label small">Barcode (auto if blank)</label><input name="barcode" class="form-control form-control-sm"></div>
                <div class="col-md-4"><label class="form-label small">Category *</label><select name="category_id" id="prodCatSelect" class="form-select form-select-sm" required></select></div>
                <div class="col-md-4"><label class="form-label small">Unit</label><select name="unit" class="form-select form-select-sm"><option>Piece</option><option>Kg</option><option>Gram</option><option>Litre</option><option>Ml</option><option>Packet</option><option>Box</option><option>Meter</option><option>Dozen</option></select></div>
                <div class="col-md-4"><label class="form-label small">Brand</label><input name="brand" class="form-control form-control-sm"></div>
                <div class="col-md-3"><label class="form-label small">Purchase Price</label><input name="purchase_price" type="number" step="0.01" class="form-control form-control-sm" value="0"></div>
                <div class="col-md-3"><label class="form-label small">Selling Price *</label><input name="selling_price" type="number" step="0.01" class="form-control form-control-sm" required></div>
                <div class="col-md-3"><label class="form-label small">GST %</label><input name="tax_rate" type="number" step="0.01" class="form-control form-control-sm" value="0"></div>
                <div class="col-md-3"><label class="form-label small">Opening Stock</label><input name="opening_stock" type="number" step="0.001" class="form-control form-control-sm" value="0"></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-sm btn-primary">Save Product</button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="prodDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold" id="prodDetailTitle">Product Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="prodDetailBody">Loading...</div>
        </div>
    </div>
</div>

<script>
let prodsCache = [];
function renderProductsTable() {
    const catId = Number(document.getElementById('prodCatFilter').value);
    const list = prodsCache.filter(p => catId === 0 || Number(p.category_id) === catId);

    document.getElementById('prTotal').textContent = prodsCache.length;
    document.getElementById('prActive').textContent = prodsCache.filter(p => Number(p.is_active) === 1).length;
    document.getElementById('prLow').textContent = prodsCache.filter(p => Number(p.stock_qty) > 0 && Number(p.stock_qty) <= Number(p.min_stock_alert || 5)).length;
    document.getElementById('prOut').textContent = prodsCache.filter(p => Number(p.stock_qty) <= 0).length;

    document.getElementById('prodBody').innerHTML = list.length ? list.map(p => `
        <tr style="cursor:pointer" onclick="viewProduct(${p.id})">
            <td class="fw-semibold text-primary">${p.name}</td>
            <td class="text-muted">${p.sku}<br><span style="font-size:0.75rem">${p.barcode || ''}</span></td>
            <td>${p.category_name || '—'}</td>
            <td class="text-end">${fmtMoney(p.purchase_price)}</td>
            <td class="text-end fw-semibold">${fmtMoney(p.selling_price)}</td>
            <td class="text-end"><span class="badge bg-${Number(p.stock_qty) <= 0 ? 'danger' : (Number(p.stock_qty) <= Number(p.min_stock_alert) ? 'warning' : 'success')}">${p.stock_qty} ${p.unit}</span></td>
            <td>${Number(p.is_active) === 1 ? '<span class="badge bg-success-subtle text-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'}</td>
            <td class="text-end" onclick="event.stopPropagation()">
                ${can('products.edit') ? `<button class="btn btn-sm btn-outline-primary py-0 px-2" onclick="editProduct(${p.id})"><i class="bi bi-pencil"></i></button>` : ''}
                ${can('products.delete') ? `<button class="btn btn-sm btn-outline-danger py-0 px-2" onclick="delProduct(${p.id})"><i class="bi bi-trash"></i></button>` : ''}
            </td>
        </tr>
    `).join('') : '<tr><td colspan="8" class="text-center py-4 text-muted">No products found.</td></tr>';
}
async function loadProducts() {
    const q = document.getElementById('prodSearch').value.trim();
    const { data } = await apiFetch('/api/v1/products?per_page=100&search=' + encodeURIComponent(q));
    prodsCache = data;
    renderProductsTable();
}
async function viewProduct(id) {
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('prodDetailModal'));
    document.getElementById('prodDetailBody').innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
    modal.show();
    try {
        const { data: p } = await apiFetch('/api/v1/products/' + id);
        document.getElementById('prodDetailTitle').textContent = p.name;
        const extra = (p.extra_barcodes || []).map(b => b.barcode).join(', ');
        document.getElementById('prodDetailBody').innerHTML = `
            <div class="row g-2">
                <div class="col-6"><strong>SKU:</strong> ${p.sku}</div>
                <div class="col-6"><strong>Barcode:</strong> ${p.barcode || '—'}</div>
                <div class="col-6"><strong>Category:</strong> ${p.category_name || '—'}</div>
                <div class="col-6"><strong>Brand:</strong> ${p.brand || '—'}</div>
                <div class="col-6"><strong>Purchase Price:</strong> ${fmtMoney(p.purchase_price)}</div>
                <div class="col-6"><strong>Selling Price:</strong> ${fmtMoney(p.selling_price)}</div>
                <div class="col-6"><strong>MRP:</strong> ${fmtMoney(p.mrp)}</div>
                <div class="col-6"><strong>GST %:</strong> ${p.tax_rate}%</div>
                <div class="col-6"><strong>Current Stock:</strong> ${p.stock_qty} ${p.unit}</div>
                <div class="col-6"><strong>Min Alert:</strong> ${p.min_stock_alert}</div>
                ${extra ? `<div class="col-12"><strong>Extra Barcodes:</strong> ${extra}</div>` : ''}
                ${p.description ? `<div class="col-12"><strong>Description:</strong> ${p.description}</div>` : ''}
            </div>
            <hr class="my-2">
            <h6 class="fw-semibold small mb-1">Purchase History</h6>
            <div class="table-responsive mb-2">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Invoice</th><th>Date</th><th>Supplier</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Total</th></tr></thead>
                    <tbody>${(p.purchase_history || []).length ? p.purchase_history.map(h => `<tr><td>${h.invoice_number}</td><td>${h.purchase_date}</td><td>${h.supplier_name}</td><td class="text-end">${h.quantity}</td><td class="text-end">${fmtMoney(h.unit_price)}</td><td class="text-end">${fmtMoney(h.line_total)}</td></tr>`).join('') : '<tr><td colspan="6" class="text-center text-muted">No purchase history</td></tr>'}</tbody>
                </table>
            </div>
            <h6 class="fw-semibold small mb-1">Stock & Add History</h6>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Type</th><th class="text-end">Qty</th><th class="text-end">Before → After</th><th>Notes</th></tr></thead>
                    <tbody>${(p.stock_history || []).length ? p.stock_history.map(s => `<tr><td>${s.created_at}</td><td><span class="badge bg-light text-dark border">${s.movement_type}</span></td><td class="text-end">${s.quantity}</td><td class="text-end">${s.before_quantity} → ${s.after_quantity}</td><td>${s.notes || '—'}</td></tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted">No stock history</td></tr>'}</tbody>
                </table>
            </div>
        `;
    } catch (err) { toast('error', err.message); }
}

function editProduct(id) {
    const p = prodsCache.find(x => Number(x.id) === Number(id));
    if (!p) return;
    const f = document.getElementById('prodForm');
    document.getElementById('prodModalTitle').textContent = 'Edit Product';
    f.elements['id'].value = p.id;
    f.elements['name'].value = p.name;
    f.elements['sku'].value = p.sku;
    f.elements['barcode'].value = p.barcode || '';
    f.elements['category_id'].value = p.category_id;
    f.elements['unit'].value = p.unit;
    f.elements['brand'].value = p.brand || '';
    f.elements['purchase_price'].value = p.purchase_price;
    f.elements['selling_price'].value = p.selling_price;
    f.elements['tax_rate'].value = p.tax_rate;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('prodModal')).show();
}
async function delProduct(id) {
    const r = await Swal.fire({ title: 'Delete product?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' });
    if (!r.isConfirmed) return;
    try { await apiFetch('/api/v1/products/' + id, { method: 'DELETE' }); toast('success', 'Product deleted'); loadProducts(); }
    catch (err) { toast('error', err.message); }
}
document.getElementById('prodSearch').addEventListener('input', loadProducts);
document.getElementById('prodForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.target).entries());
    const id = fd.id; delete fd.id;
    try {
        if (id) {
            await apiFetch('/api/v1/products/' + id, { method: 'PUT', body: JSON.stringify(fd) });
            toast('success', 'Product updated');
        } else {
            await apiFetch('/api/v1/products', { method: 'POST', body: JSON.stringify(fd) });
            toast('success', 'Product created');
        }
        bootstrap.Modal.getInstance(document.getElementById('prodModal')).hide();
        e.target.reset();
        document.getElementById('prodModalTitle').textContent = 'Add Product';
        loadProducts();
    } catch (err) { toast('error', err.message); }
});
document.getElementById('prodCatFilter').addEventListener('change', renderProductsTable);
document.addEventListener('DOMContentLoaded', async () => {
    const c = await apiFetch('/api/v1/categories');
    document.getElementById('prodCatSelect').innerHTML = c.data.map(x => `<option value="${x.id}">${x.name}</option>`).join('');
    document.getElementById('prodCatFilter').innerHTML = '<option value="0">All Categories</option>' + c.data.map(x => `<option value="${x.id}">${x.name}</option>`).join('');
    loadProducts();
});
</script>
